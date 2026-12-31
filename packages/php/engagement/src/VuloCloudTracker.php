<?php
/**
 * VuloCloudTracker class file.
 *
 * @package VuloLabs\Engagement
 */

namespace VuloLabs\Engagement;

defined( 'ABSPATH' ) || exit;

/**
 * Generic opt-in usage tracking for any consuming plugin, gated entirely on the shared
 * Engagement Framework's telemetry consent. One instance per plugin, configured via $config -
 * also owns the VuloCloud HTTP transport (register, report, disconnect, encrypt/decrypt secret).
 *
 * Required $config keys: plugin_id, plugin_version, vulocloud_url, vulocloud_org_id,
 * rest_namespace, plugin_label.
 * Optional: pro_version, plugin_base + vendor_script_handle + admin_script_handle +
 * admin_style_handle (all four enable the deactivation popup).
 *
 * @package VuloLabs\Engagement
 */
class VuloCloudTracker {

    /** @var array<string, string> */
    private $config;

    /** Current user at construction time, used to resolve owner email/name. @var \WP_User */
    private $user;

    /**
     * @param array $config See class docblock for required/optional keys.
     */
    public function __construct( array $config ) {
        $this->config = wp_parse_args(
            $config,
            array(
                'plugin_id'            => '',
                'plugin_version'       => '',
                'vulocloud_url'        => '',
                'vulocloud_org_id'     => '',
                'rest_namespace'       => '',
                'plugin_label'         => '',
                'pro_version'          => '',
                'plugin_base'          => '',
                'vendor_script_handle' => '',
                'admin_script_handle'  => '',
                'admin_style_handle'   => '',
            )
        );

        if ( class_exists( Engagement::class ) ) {
            add_action( 'multivendorx_engagement_telemetry_consent_changed', array( $this, 'handle_shared_consent_changed' ) );
        }

        add_action( 'admin_init', array( $this, 'maybe_retry_registration' ) );
        add_action( 'admin_notices', array( $this, 'render_registration_error_notice' ) );
        add_action( 'admin_post_' . $this->config['plugin_id'] . '_dismiss_telemetry_error', array( $this, 'handle_dismiss_registration_error_notice' ) );

        add_action( 'rest_api_init', array( $this, 'register_verification_route' ) );

        if ( $this->deactivation_popup_configured() ) {
            add_filter( 'plugin_action_links_' . $this->config['plugin_base'], array( $this, 'wrap_deactivate_link' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_deactivation_assets' ) );
            add_action( 'wp_ajax_' . $this->config['plugin_id'] . '_deactivation_report', array( $this, 'handle_deactivation_report_request' ) );
        }

        $this->user = wp_get_current_user();
    }

    /** Whether tracking may run right now, per the shared framework's consent record. */
    private function is_tracking_enabled(): bool {
        return class_exists( Engagement::class ) && Engagement::instance()->telemetry->has_valid_consent();
    }

    /** Shared-consent reaction: start/stop the VuloCloud registration/report cycle. */
    public function handle_shared_consent_changed( $status ): void {
        if ( 'accepted' === $status ) {
            $this->start_tracking();
            return;
        }

        if ( in_array( $status, array( 'declined', 'revoked' ), true ) ) {
            $this->stop_tracking();
        }
    }

    /** Whether this build is configured to reach VuloCloud at all. */
    private function is_configured(): bool {
        return '' !== $this->config['vulocloud_url'] && '' !== $this->config['vulocloud_org_id'];
    }

    /** Whether this site already holds a VuloCloud ConnectedSite credential. */
    public function is_connected(): bool {
        $connection = $this->get_connection();
        return '' !== $connection['site_id'] && '' !== $connection['secret_enc'];
    }

    /** The decrypted site credential, or null when not connected / undecryptable. */
    private function get_site_credential() {
        $connection = $this->get_connection();
        if ( '' === $connection['site_id'] || '' === $connection['secret_enc'] ) {
            return null;
        }

        $secret = $this->decrypt_secret( $connection['secret_enc'] );
        if ( null === $secret ) {
            return null;
        }

        return array(
            'site_id' => $connection['site_id'],
            'secret'  => $secret,
        );
    }

    /** Register (first snapshot travels with it) or, if already registered, send a fresh snapshot. */
    private function start_tracking(): void {
        if ( ! $this->is_configured() ) {
            return;
        }

        $credential = $this->get_site_credential();
        if ( null === $credential ) {
            $this->register_site();
            return;
        }

        $this->report( $credential['site_id'], $credential['secret'], $this->get_tracking_payload() );
    }

    /** Opt-out: best-effort revoke request, then forget the credential locally either way. */
    private function stop_tracking(): void {
        $credential = $this->get_site_credential();
        if ( null !== $credential && $this->is_configured() ) {
            $this->disconnect( $credential['site_id'], $credential['secret'] );
        }
    }

    /** Retry a failed registration quietly on a later admin visit (once per day at most). */
    public function maybe_retry_registration(): void {
        if ( ! $this->is_tracking_enabled() || ! $this->is_configured() || wp_doing_ajax() ) {
            return;
        }

        $connection = $this->get_connection();

        if ( $this->is_connected() && $connection['owner_link_synced'] ) {
            return;
        }

        $last_attempt   = (int) $connection['last_register_attempt'];
        $retry_interval = (int) apply_filters( $this->config['plugin_id'] . '_tracking_register_retry_interval', DAY_IN_SECONDS );

        if ( $last_attempt && ( time() - $last_attempt ) < $retry_interval ) {
            return;
        }

        $this->register_site();
    }

    /** Public REST route exposing the in-flight verification token - single-use, lives 10 minutes. */
    public function register_verification_route(): void {
        register_rest_route(
            $this->config['rest_namespace'],
            '/tracking/verification',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_verification_token' ),
                'permission_callback' => '__return_true',
            )
        );
    }

    /** REST callback for the verification route registered above. */
    public function get_verification_token() {
        $token = get_transient( $this->verification_transient_key() );
        if ( ! is_string( $token ) || '' === $token ) {
            return new \WP_Error(
                'vulocloud_no_pending_verification',
                __( 'No registration is in progress.', $this->config['plugin_id'] ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
                array( 'status' => 404 )
            );
        }

        $response = new \WP_REST_Response(
            array(
                'token'            => $token,
                'plugin'           => $this->config['plugin_id'],
                'pluginActive'     => true,
                'pluginVersion'    => $this->config['plugin_version'],
                'wordpressVersion' => get_bloginfo( 'version' ),
            )
        );
        $response->header( 'Cache-Control', 'no-store' );
        return $response;
    }

    /** Register with VuloCloud and store the returned credential. False only when skipped outright (AJAX). */
    private function register_site() {
        if ( wp_doing_ajax() ) {
            return false;
        }

        $this->save_connection( array( 'last_register_attempt' => time() ) );

        $response = $this->post( '/connected-sites/register', $this->registration_body( $this->get_tracking_payload() ), true );

        $log_context = 'vulocloud_register_' . $this->config['plugin_id'];
        $body        = $this->parse_response( $response, array( 'siteId', 'siteSecret' ), $log_context );
        if ( null === $body ) {
            $this->save_connection( array( 'last_register_error' => $this->describe_response_failure( $response ) ) );

            return new \WP_Error(
                'vulocloud_register_failed',
                __( 'VuloCloud site registration failed.', $this->config['plugin_id'] ) // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
            );
        }

        $this->save_connection( array( 'last_register_error' => '' ) );

        $secret_enc = $this->encrypt_secret( (string) $body['siteSecret'] );
        if ( null === $secret_enc ) {
            return new \WP_Error(
                'vulocloud_encryption_unavailable',
                __( 'This server cannot encrypt the VuloCloud credential (OpenSSL is unavailable).', $this->config['plugin_id'] ) // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
            );
        }

        $this->save_connection(
            array(
                'site_id'               => sanitize_text_field( (string) $body['siteId'] ),
                'secret_enc'            => $secret_enc,
                'connected_at'          => current_time( 'mysql' ),
                'last_reported_at'      => current_time( 'mysql' ),
                'last_register_attempt' => 0,
                'owner_link_synced'     => true,
            )
        );

        return true;
    }

    /** Generic site/environment fields every tracking payload needs, plus this plugin's own identity fields. */
    public function get_tracking_payload(): array {
        global $wpdb;

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins    = array_keys( get_plugins() );
        $active_plugins = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $network_plugins = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
            $active_plugins   = array_merge( $active_plugins, $network_plugins );
        }
        $active_plugins = array_values( array_unique( $active_plugins ) );

        $theme = wp_get_theme();

        $payload = array(
            'Site Name'          => get_bloginfo( 'name' ),
            'Site Version'       => get_bloginfo( 'version' ),
            'Site Language'      => get_bloginfo( 'language' ),
            'Charset'            => get_bloginfo( 'charset' ),
            'Php Version'        => phpversion(),
            'Multisite'          => is_multisite(),
            'File Location'      => ABSPATH,
            'Email'              => $this->user->exists() && $this->user->user_email ? $this->user->user_email : get_bloginfo( 'admin_email' ),
            'Site Email'         => sanitize_email( get_bloginfo( 'admin_email' ) ),
            'Server'             => sanitize_text_field( (string) ( filter_input( INPUT_SERVER, 'SERVER_SOFTWARE', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ?? getenv( 'SERVER_SOFTWARE' ) ) ),
            'Text Direction'     => is_rtl() ? 'rtl' : 'ltr',
            'Theme'              => sanitize_text_field( (string) $theme->get( 'Name' ) ),
            'Theme Version'      => sanitize_text_field( (string) $theme->get( 'Version' ) ),
            'Platform'           => 'WordPress',
            'Database'           => $wpdb->db_version(),
            'Environment'        => wp_get_environment_type(),
            'Hosting Type'       => $this->detect_hosting_type(),
            'Commerce Platform'  => defined( 'WC_VERSION' ) ? 'WooCommerce ' . WC_VERSION : '',
            'Site URL'           => home_url(),
            'Active Plugins'     => $active_plugins,
            'Inactive Plugins'   => array_values( array_diff( $all_plugins, $active_plugins ) ),
            'Plugin'             => $this->config['plugin_label'],
            'Version'            => $this->config['plugin_version'],
            'Status'             => 'active',
            'Pro Version'        => $this->config['pro_version'],
        );

        return apply_filters( $this->config['plugin_id'] . '_tracking_payload', $payload );
    }

    /** Best-effort recognition of hosts via a well-known constant/function. */
    private function detect_hosting_type(): string {
        if ( defined( 'WPE_APIKEY' ) ) {
            return 'WP Engine';
        }
        if ( defined( 'KINSTAMYSQLTUNNEL' ) || function_exists( 'kinsta_cache_purge' ) ) {
            return 'Kinsta';
        }
        if ( defined( 'PANTHEON_ENVIRONMENT' ) ) {
            return 'Pantheon';
        }
        if ( defined( 'IS_PRESSABLE' ) && IS_PRESSABLE ) {
            return 'Pressable';
        }
        if ( defined( 'FLYWHEEL_CONFIG_DIR' ) ) {
            return 'Flywheel';
        }
        if ( defined( 'GD_SYSTEM_PLUGIN_DIR' ) ) {
            return 'GoDaddy';
        }
        if ( defined( 'WPCOMSH__FILE__' ) ) {
            return 'WordPress.com';
        }
        return '';
    }

    /** POST one snapshot to VuloCloud for the already-registered connection. A 401/403/404 drops the connection. */
    private function report( string $site_id, string $secret, array $payload, bool $blocking = false, bool $allow_during_ajax = false ): bool {
        if ( ! $this->is_configured() || ! $this->is_tracking_enabled() ) {
            return false;
        }

        if ( wp_doing_ajax() && ! $allow_during_ajax ) {
            return false;
        }

        $response = $this->post(
            '/connected-sites/ingest',
            array(
                'siteId'  => $site_id,
                'secret'  => $secret,
                'payload' => $payload,
            ),
            $blocking
        );

        if ( ! $blocking || is_wp_error( $response ) ) {
            return false;
        }

        $status = (int) wp_remote_retrieve_response_code( $response );

        if ( in_array( $status, array( 401, 403, 404 ), true ) ) {
            $this->clear_connection();
            return false;
        }

        if ( $status >= 200 && $status < 300 ) {
            $this->save_connection( array( 'last_reported_at' => current_time( 'mysql' ) ) );
            return true;
        }

        return false;
    }

    /** Best-effort opt-out request, then forget the credential locally either way. */
    private function disconnect( string $site_id, string $secret ): void {
        $this->post(
            '/connected-sites/disconnect',
            array(
                'siteId' => $site_id,
                'secret' => $secret,
            ),
            false,
            10
        );
        $this->clear_connection();
    }

    /** One-time report for a site with no ongoing credential. Never stores anything locally. */
    private function send_one_time_report( array $payload, string $purpose = 'one_time_report' ): bool {
        $response = $this->post( '/connected-sites/register', $this->registration_body( $payload, $purpose ), true );

        $log_context = 'vulocloud_one_time_register_' . $this->config['plugin_id'];
        $body        = $this->parse_response( $response, array( 'siteId', 'reportToken' ), $log_context );
        if ( null === $body ) {
            return false;
        }

        $response = $this->post(
            '/connected-sites/ingest',
            array(
                'siteId'      => sanitize_text_field( (string) $body['siteId'] ),
                'reportToken' => (string) $body['reportToken'],
                'payload'     => $payload,
            ),
            true
        );

        return ! is_wp_error( $response ) && (int) wp_remote_retrieve_response_code( $response ) < 300;
    }

    /** Build the /connected-sites/register request body. */
    private function registration_body( array $payload, $purpose = null ): array {
        $body = array(
            'organizationId'    => $this->config['vulocloud_org_id'],
            'pluginId'          => $this->config['plugin_id'],
            'domain'            => home_url(),
            'verificationToken' => $this->publish_verification_token(),
        );

        if ( null !== $purpose ) {
            $body['purpose'] = $purpose;
        }

        $body['ownerEmail']     = $this->user->user_email;
        $body['ownerFirstName'] = $this->user->first_name;
        $body['ownerLastName']  = $this->user->last_name;
        $body['payload']        = $payload;

        return $body;
    }

    /** POST JSON to a VuloCloud endpoint. */
    private function post( string $path, array $body, bool $blocking = false, int $timeout = 15 ) {
        return wp_remote_post(
            $this->config['vulocloud_url'] . $path,
            array(
                'timeout'    => $timeout,
                'blocking'   => $blocking,
                'headers'    => array( 'Content-Type' => 'application/json' ),
                'user-agent' => $this->config['plugin_id'] . ' Tracker/' . $this->config['plugin_version'] . '; ' . md5( esc_url_raw( home_url( '/' ) ) ),
                'body'       => wp_json_encode( $body ),
            )
        );
    }

    /** Decode a wp_remote_post() response and check required keys; null on any failure. */
    private function parse_response( $response, array $required_keys, string $log_context ) {
        if ( is_wp_error( $response ) ) {
            $this->log( $log_context, array( 'error' => $response->get_error_message() ) );
            return null;
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        $body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );

        $has_required_keys = is_array( $body );
        foreach ( $required_keys as $key ) {
            if ( empty( $body[ $key ] ) ) {
                $has_required_keys = false;
                break;
            }
        }

        if ( $status < 200 || $status >= 300 || ! $has_required_keys ) {
            $this->log(
                $log_context,
                array(
                    'status' => $status,
                    'body'   => wp_remote_retrieve_body( $response ),
                )
            );
            return null;
        }

        return $body;
    }

    /** Log a failure to WP's own debug log. */
    private function log( string $context, array $data ): void {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional debug-only diagnostic, no plugin-specific logger to depend on from a shared package.
            error_log( sprintf( '[%s] %s', $context, wp_json_encode( $data ) ) );
        }
    }

    /** Publish a fresh one-time verification token for an in-flight registration. */
    private function publish_verification_token(): string {
        $token = wp_generate_password( 48, false, false );
        set_transient( $this->verification_transient_key(), $token, 10 * MINUTE_IN_SECONDS );
        return $token;
    }

    /** Transient key for this plugin's in-flight verification token. */
    private function verification_transient_key(): string {
        return $this->config['plugin_id'] . '_vulocloud_verification_token';
    }

    /** Option key for this plugin's stored VuloCloud connection. */
    private function connection_option_key(): string {
        return $this->config['plugin_id'] . '_vulocloud_connection';
    }

    /** The stored connection merged with defaults. */
    private function get_connection(): array {
        return wp_parse_args(
            get_option( $this->connection_option_key(), array() ),
            array(
                'site_id'                       => '',
                'secret_enc'                    => '',
                'connected_at'                  => '',
                'last_reported_at'              => '',
                'last_register_attempt'         => 0,
                'last_register_error'           => '',
                'last_register_error_dismissed' => '',
                'owner_link_synced'             => false,
            )
        );
    }

    /** Human-readable reason a register_site() call failed, for render_registration_error_notice(). */
    private function describe_response_failure( $response ): string {
        if ( is_wp_error( $response ) ) {
            return $response->get_error_message();
        }

        $body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

        if ( is_array( $body ) && ! empty( $body['message'] ) ) {
            return is_array( $body['message'] ) ? implode( ' ', $body['message'] ) : (string) $body['message'];
        }

        return sprintf(
            /* translators: %d: HTTP status code. */
            __( 'VuloCloud responded with HTTP %d.', $this->config['plugin_id'] ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
            (int) wp_remote_retrieve_response_code( $response )
        );
    }

    /** Dismissible notice naming the actual reason registration is still failing. */
    public function render_registration_error_notice(): void {
        if ( ! $this->is_tracking_enabled() || $this->is_connected() || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $connection = $this->get_connection();
        $reason     = $connection['last_register_error'];

        if ( '' === $reason || hash( 'sha256', $reason ) === $connection['last_register_error_dismissed'] ) {
            return;
        }
        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <?php
                printf(
                    /* translators: 1: plugin label, 2: reason the registration request was rejected/failed. */
                    esc_html__( '%1$s could not connect to VuloCloud for usage telemetry: %2$s', $this->config['plugin_id'] ), // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
                    esc_html( $this->config['plugin_label'] ),
                    esc_html( $reason )
                );
                ?>
                <a class="button button-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . $this->config['plugin_id'] . '_dismiss_telemetry_error' ), $this->config['plugin_id'] . '_dismiss_telemetry_error_nonce' ) ); ?>">
                    <?php esc_html_e( 'Dismiss', $this->config['plugin_id'] ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain ?>
                </a>
            </p>
        </div>
        <?php
    }

    /** Persist the dismissal, keyed by a hash of the current error message so a new reason still surfaces. */
    public function handle_dismiss_registration_error_notice(): void {
        check_admin_referer( $this->config['plugin_id'] . '_dismiss_telemetry_error_nonce' );
        $reason = $this->get_connection()['last_register_error'];
        if ( '' !== $reason ) {
            $this->save_connection( array( 'last_register_error_dismissed' => hash( 'sha256', $reason ) ) );
        }

        wp_safe_redirect( wp_get_referer() ?: admin_url() );
        exit;
    }

    /** Merge partial fields into the stored connection. */
    private function save_connection( array $fields ): void {
        update_option( $this->connection_option_key(), array_merge( $this->get_connection(), $fields ), false );
    }

    /** Forget the stored credential. */
    private function clear_connection(): void {
        delete_option( $this->connection_option_key() );
    }

    /** 32 raw key bytes derived from this site's auth salt. */
    private function get_encryption_key(): string {
        return hash( 'sha256', wp_salt( 'auth' ), true );
    }

    /** Encrypt the site secret for storage. Null when OpenSSL is unavailable. */
    private function encrypt_secret( string $plaintext ) {
        if ( ! function_exists( 'openssl_encrypt' ) ) {
            return null;
        }

        $iv         = random_bytes( openssl_cipher_iv_length( 'aes-256-cbc' ) );
        $ciphertext = openssl_encrypt( $plaintext, 'aes-256-cbc', $this->get_encryption_key(), OPENSSL_RAW_DATA, $iv );
        if ( false === $ciphertext ) {
            return null;
        }

        return base64_encode( $iv . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary-to-text encoding of AES ciphertext, not obfuscation.
    }

    /** Decrypt a value produced by encrypt_secret(). Null if malformed/undecryptable. */
    private function decrypt_secret( string $encoded ) {
        if ( ! function_exists( 'openssl_decrypt' ) ) {
            return null;
        }

        $raw       = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- reversing encrypt_secret()'s binary-to-text encoding, not obfuscation.
        $iv_length = openssl_cipher_iv_length( 'aes-256-cbc' );

        if ( false === $raw || strlen( $raw ) <= $iv_length ) {
            return null;
        }

        $plaintext = openssl_decrypt(
            substr( $raw, $iv_length ),
            'aes-256-cbc',
            $this->get_encryption_key(),
            OPENSSL_RAW_DATA,
            substr( $raw, 0, $iv_length )
        );

        return false === $plaintext ? null : $plaintext;
    }

    /*
    |--------------------------------------------------------------------------
    | Deactivation popup - only wired up if plugin_base + the three script handles were given.
    |--------------------------------------------------------------------------
    */

    /** Whether enough config was given to wire up the deactivation popup. */
    private function deactivation_popup_configured(): bool {
        return (bool) ( $this->config['plugin_base'] && $this->config['vendor_script_handle'] && $this->config['admin_script_handle'] && $this->config['admin_style_handle'] );
    }

    /** Wrap the Plugins-screen "Deactivate" link with the React popup. */
    public function wrap_deactivate_link( array $links ): array {
        if ( ! isset( $links['deactivate'] ) || ! preg_match( '/href="([^"]+)"/', $links['deactivate'], $matches ) ) {
            return $links;
        }

        $deactivate_url = html_entity_decode( $matches[1], ENT_QUOTES );

        $links['deactivate'] = str_replace( '<a ', '<a id="' . esc_attr( $this->config['plugin_id'] . '-deactivate-link' ) . '" ', $links['deactivate'] )
            . '<div id="' . esc_attr( $this->config['plugin_id'] . '-deactivation-popup' ) . '"'
            . ' data-deactivate-url="' . esc_attr( $deactivate_url ) . '"'
            . ' data-action="' . esc_attr( $this->config['plugin_id'] . '_deactivation_report' ) . '"'
            . ' data-nonce="' . esc_attr( wp_create_nonce( $this->config['plugin_id'] . '_deactivation_nonce' ) ) . '"'
            . '></div>';

        return $links;
    }

    /** Enqueue the plugin's own admin React bundle on the Plugins screen only. */
    public function enqueue_deactivation_assets( string $hook_suffix ): void {
        if ( 'plugins.php' !== $hook_suffix ) {
            return;
        }

        wp_enqueue_script( 'wp-element' );
        wp_enqueue_script( $this->config['vendor_script_handle'] );
        wp_enqueue_script( $this->config['admin_script_handle'] );
        wp_enqueue_style( $this->config['admin_style_handle'] );
    }

    /** AJAX handler behind the popup's "Send report & Deactivate" button. Always responds success. */
    public function handle_deactivation_report_request(): void {
        check_ajax_referer( $this->config['plugin_id'] . '_deactivation_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( null, 403 );
        }

        if ( $this->is_configured() && $this->is_tracking_enabled() ) {
            $payload                     = $this->get_tracking_payload();
            $payload['Status']           = 'Deactivated';
            $payload['Deactivated Date'] = time();

            $credential = $this->is_connected() ? $this->get_site_credential() : null;

            if ( null !== $credential ) {
                $this->report( $credential['site_id'], $credential['secret'], $payload, true, true );
            } else {
                $this->send_one_time_report( $payload, 'deactivation_report' );
            }
        }

        wp_send_json_success();
    }
}
