<?php
/**
 * Telemetry class file.
 *
 * @package VuloLabs\Engagement
 */

namespace VuloLabs\Engagement;

defined( 'ABSPATH' ) || exit;

/**
 * Manages the shared telemetry-consent lifecycle and the optional-event queue. Declining or
 * never deciding never disables local event processing - only queue_event()/transmission are
 * consent-gated.
 *
 * Also renders the consent prompt (render_consent_prompt()) and applies decisions from its
 * action links (apply_consent_decision()), called by Notices, which owns the actual
 * admin_notices/admin_post hooks and the priority competition with its own notices.
 *
 * Transmission: transmit_queued_events() posts the queue to whatever endpoint the
 * `multivendorx_engagement_telemetry_endpoint` filter returns. If no endpoint is configured,
 * `multivendorx_engagement_telemetry_batch_ready` fires instead so a plugin with its own
 * transport (e.g. a plugin's own VuloCloudTracker instance) can send the batch itself.
 *
 * @package VuloLabs\Engagement
 */
class Telemetry {

    /** Current consent record. */
    public function get_consent() {
        return Engagement::instance()->storage->get_settings()['telemetry_consent'];
    }

    /** Whether the consent prompt is currently due (undecided, or a dismiss reminder elapsed). */
    public function should_prompt_for_consent() {
        $consent = $this->get_consent();

        if ( 'undecided' === $consent['status'] ) {
            return true;
        }

        if ( 'dismissed' === $consent['status'] ) {
            return empty( $consent['show_again_at'] ) || time() >= (int) $consent['show_again_at'];
        }

        return false;
    }

    /** Record acceptance. Enables optional telemetry; never prompts again while valid. */
    public function accept() {
        $this->set_consent_status(
            'accepted',
            array(
                'accepted_at'   => time(),
                'declined_at'   => null,
                'dismissed_at'  => null,
                'show_again_at' => null,
                'revoked_at'    => null,
            )
        );
    }

    /** Record decline. Disables optional telemetry transmission; never prompts again. */
    public function decline() {
        $this->set_consent_status(
            'declined',
            array(
                'declined_at'   => time(),
                'show_again_at' => null,
            )
        );
    }

    /** Record dismissal, with a 365-day reminder before prompting again. */
    public function dismiss() {
        $this->set_consent_status(
            'dismissed',
            array(
                'dismissed_at'  => time(),
                'show_again_at' => time() + ( 365 * DAY_IN_SECONDS ),
            )
        );
    }

    /** Revoke a previously accepted consent and discard any queued events. */
    public function revoke() {
        $this->set_consent_status(
            'revoked',
            array(
                'revoked_at' => time(),
            )
        );

        $storage             = Engagement::instance()->storage;
        $data                = $storage->get_data();
        $data['event_queue'] = array();
        $storage->save_data( $data );
    }

    /** Merge consent changes into settings and persist, then notify listeners. Idempotent - no-op if the status isn't changing. */
    private function set_consent_status( $status, array $changes ) {
        $storage         = Engagement::instance()->storage;
        $settings        = $storage->get_settings();
        $previous_status = $settings['telemetry_consent']['status'];

        if ( $previous_status === $status ) {
            return;
        }

        $settings['telemetry_consent']           = array_merge( $settings['telemetry_consent'], $changes );
        $settings['telemetry_consent']['status'] = $status;
        $storage->save_settings( $settings );

        do_action( 'multivendorx_engagement_telemetry_consent_changed', $status, $previous_status );
    }

    /** Whether optional telemetry may currently be collected/transmitted. */
    public function has_valid_consent() {
        return 'accepted' === $this->get_consent()['status'];
    }

    /**
     * Queue a minimized event as an optional-telemetry candidate. No-op without consent.
     *
     * @param string $payload Already expected to exclude PII by the caller.
     * @param string $source  Registered provider slug attributing this event, if any.
     */
    public function queue_event( $event, array $payload, $source = '' ) {
        if ( ! $this->has_valid_consent() ) {
            return;
        }

        $storage = Engagement::instance()->storage;
        $data    = $storage->get_data();

        $entry = array(
            'event'     => sanitize_key( $event ),
            'payload'   => $this->minimize_payload( $payload ),
            'queued_at' => time(),
        );

        if ( $source ) {
            $entry['product'] = sanitize_key( $source );
        }

        $data['event_queue'][] = $entry;

        // Keep the queue bounded - drop the oldest entries rather than growing unbounded.
        if ( count( $data['event_queue'] ) > 100 ) {
            $data['event_queue'] = array_slice( $data['event_queue'], -1 * 100 );
        }

        $storage->save_data( $data );
    }

    /** Strip anything resembling credentials or personal data from a payload. */
    private function minimize_payload( array $payload ) {
        $disallowed_keys = array( 'password', 'pass', 'api_key', 'apikey', 'secret', 'token', 'email', 'user_email' );

        foreach ( array_keys( $payload ) as $key ) {
            foreach ( $disallowed_keys as $needle ) {
                if ( false !== stripos( (string) $key, $needle ) ) {
                    unset( $payload[ $key ] );
                    break;
                }
            }
        }

        return $payload;
    }

    /** Remove queue entries older than a retention window (default 7 days). */
    public function clean_expired_queue( $max_age_seconds = WEEK_IN_SECONDS ) {
        $storage             = Engagement::instance()->storage;
        $data                = $storage->get_data();
        $now                 = time();
        $data['event_queue'] = array_values(
            array_filter(
                $data['event_queue'],
                static function ( $entry ) use ( $now, $max_age_seconds ) {
                    return ( $now - (int) $entry['queued_at'] ) < $max_age_seconds;
                }
            )
        );
        $storage->save_data( $data );
    }

    /**
     * Send the current queue and clear it once sent. Expired entries are pruned first.
     *
     * @return bool|null True if sent and cleared, false on transport failure, null if there
     *                    was nothing to send or consent doesn't currently allow it.
     */
    public function transmit_queued_events() {
        if ( ! $this->has_valid_consent() ) {
            return null;
        }

        $this->clean_expired_queue();

        $storage = Engagement::instance()->storage;
        $data    = $storage->get_data();
        if ( empty( $data['event_queue'] ) ) {
            return null;
        }

        $endpoint = apply_filters( 'multivendorx_engagement_telemetry_endpoint', '' );

        if ( ! $endpoint ) {
            // No endpoint configured - hand the batch to a plugin-owned transport instead.
            do_action( 'multivendorx_engagement_telemetry_batch_ready', $data['event_queue'] );
            return null;
        }

        $response = wp_remote_post(
            $endpoint,
            array(
                'timeout' => 10,
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => wp_json_encode(
                    array(
                        'site'   => home_url(),
                        'events' => $data['event_queue'],
                    )
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return false; // Leave queued - retried on the next scheduled run.
        }

        $status_code = wp_remote_retrieve_response_code( $response );
        if ( $status_code < 200 || $status_code >= 300 ) {
            return false;
        }

        $data['event_queue'] = array();
        $storage->save_data( $data );

        return true;
    }

    /**
     * Per-plugin consent copy, keyed by the provider slug register_provider() was given. A
     * provider not listed here (e.g. a new one not yet written up) falls back to GENERIC_COPY,
     * so render_consent_prompt() never has to know every plugin to stay correct.
     *
     * @var array<string, array{title: string, description: string}>
     */
    const PLUGIN_COPY = array(
        'multivendorx' => array(
            'title'       => 'Help us improve MultiVendorX',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, marketplace configuration, and server/theme details. This helps us improve marketplace functionality, troubleshoot compatibility issues, and provide better support. We never collect personal data belonging to your customers or store owners. Sharing this data is entirely optional, and MultiVendorX works the same either way.',
        ),
        'moowoodle'    => array(
            'title'       => 'Help us improve MooWoodle',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, WooCommerce and Moodle integration details, and server/theme information. This helps us troubleshoot connection issues, improve course synchronization, and provide better support. We never collect your students\' personal information or course activity data. Sharing this data is entirely optional, and MooWoodle works the same either way.',
        ),
        'notifima'     => array(
            'title'       => 'Help us improve Notifima',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, notification settings, and server/theme details. This helps us improve notification delivery, troubleshoot compatibility issues, and provide better support. We never collect your subscribers\' personal information or email addresses. Sharing this data is entirely optional, and Notifima works the same either way.',
        ),
        'catalogx'     => array(
            'title'       => 'Help us improve CatalogX',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, catalog and enquiry configuration, and server/theme details. This helps us improve catalog management, troubleshoot compatibility issues, and provide better support. We never collect personal data submitted by your customers through enquiry forms. Sharing this data is entirely optional, and CatalogX works the same either way.',
        ),
        'vuloform'     => array(
            'title'       => 'Help us improve VuloForm',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, form configuration, and server/theme details. This helps us improve form functionality, troubleshoot submission issues, and provide better support. We never collect information submitted by users through your forms. Sharing this data is entirely optional, and VuloForm works the same either way.',
        ),
        'vulomail'     => array(
            'title'       => 'Help us improve VuloMail',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, email delivery configuration, and server/theme details. This helps us improve email deliverability, troubleshoot sending issues, and provide better support. We never collect the content of your emails or your recipients\' personal information. Sharing this data is entirely optional, and VuloMail works the same either way.',
        ),
        'vulocart'     => array(
            'title'       => 'Help us improve VuloCart',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, and server/theme details. This helps us improve store functionality, troubleshoot compatibility issues, and provide better support. We never collect your customers\' personal information, orders or payment details. Sharing this data is entirely optional, and VuloCart works the same either way.',
        ),
        'vulopilot'    => array(
            'title'       => 'Help us improve VuloPilot',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, website health and configuration details, and server/theme information. This helps us improve website monitoring, troubleshoot compatibility issues, and provide better support. We never collect your visitors\' personal information or private website content. Sharing this data is entirely optional, and VuloPilot works the same either way.',
        ),
    );

    /** This provider's copy if listed in PLUGIN_COPY, else the generic one every other provider used to share. */
    private function consent_copy() {
        $source = Engagement::instance()->text_domain;

        if ( isset( self::PLUGIN_COPY[ $source ] ) ) {
            return self::PLUGIN_COPY[ $source ];
        }

        return array(
            'title'       => 'Help us improve',
            'description' => 'With your permission, we\'d like to collect some non-sensitive diagnostic data - your site URL, your name and admin email, active plugins, and server/theme details - to help us provide better support and improve this plugin. We never collect data about your store\'s own customers or visitors, and sharing this data is entirely optional - the plugin works the same either way.',
        );
    }

    /** Render the consent prompt - Accept/Decline/Not now, plain links. No JavaScript. */
    public function render_consent_prompt() {
        $text_domain = Engagement::instance()->text_domain;
        $copy        = $this->consent_copy();
        ?>
        <div class="notice notice-info multivendorx-engagement-consent">
            <p><strong><?php echo esc_html( __( $copy['title'], $text_domain ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain ?></strong></p>
            <p><?php echo esc_html( __( $copy['description'], $text_domain ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain ?></p>
            <p>
                <a class="button button-primary" style="margin-right: 6px;" href="<?php echo esc_url( Notices::build_action_url( 'consent', '', 'accept' ) ); ?>">
                    <?php echo esc_html( __( 'Accept', $text_domain ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain ?>
                </a>
                <a class="button button-secondary" style="margin-right: 6px;" href="<?php echo esc_url( Notices::build_action_url( 'consent', '', 'decline' ) ); ?>">
                    <?php echo esc_html( __( 'Decline', $text_domain ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain ?>
                </a>
                <a class="button button-link" href="<?php echo esc_url( Notices::build_action_url( 'consent', '', 'dismiss' ) ); ?>">
                    <?php echo esc_html( __( 'Not now', $text_domain ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Apply an accept/decline/dismiss/revoke consent decision.
     *
     * @return bool True if $decision was a known decision and was applied.
     */
    public function apply_consent_decision( $decision ) {
        switch ( $decision ) {
            case 'accept':
                $this->accept();
                break;
            case 'decline':
                $this->decline();
                break;
            case 'dismiss':
                $this->dismiss();
                break;
            case 'revoke':
                $this->revoke();
                break;
            default:
                return false;
        }

        return true;
    }
}
