<?php
/**
 * Notices class file.
 *
 * @package VuloLabs\Engagement
 */

namespace VuloLabs\Engagement;

defined( 'ABSPATH' ) || exit;

/**
 * Single entry point for direct notices and trigger-based campaigns. Also owns rendering
 * (admin_notices/admin_post, plain markup, no JS) and competes the top notice against
 * Telemetry's consent prompt - see render().
 *
 * @package VuloLabs\Engagement
 */
class Notices {

    /** Admin-post.php action name for every dismiss/consent-decision link this class renders. */
    const ACTION = 'multivendorx_engagement_action';

    /** Notice type => default priority. Also doubles as the list of valid types. */
    const DEFAULT_PRIORITIES = array(
        'system'                    => 100,
        'operational'               => 90,
        'onboarding'                => 70,
        'feature_announcement'      => 65,
        'product_education'         => 60,
        'contextual_recommendation' => 50,
        'product_discovery'         => 40,
        'feedback_request'          => 30,
        'review_request'            => 20,
    );

    /** Default per-type CSS, overridable per notice via content['css'] - see enqueue_custom_css(). */
    const TYPE_STYLES = array(
        'product_discovery' => '
            .multivendorx-engagement-notice-%1$s { border-left-color: #5007aa; }
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:first-of-type {
                border-color: #5007aa; background: #5007aa; color: #fff; font-weight: 600;
            }
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:first-of-type:hover,
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:first-of-type:focus {
                border-color: #3f0588; background: #3f0588; color: #fff;
            }
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:nth-of-type(2) {
                border: none; background: none; box-shadow: none; color: #5007aa; font-weight: 600; text-decoration: none;
            }
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:nth-of-type(2):hover {
                text-decoration: underline;
            }
        ',
        'onboarding'         => '
            .multivendorx-engagement-notice-%1$s { border-left-color: #2271b1; }
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:first-of-type {
                border-color: #2271b1; background: #2271b1; color: #fff; font-weight: 600;
            }
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:first-of-type:hover,
            .multivendorx-engagement-notice-%1$s p:last-of-type a.button-secondary:first-of-type:focus {
                border-color: #135e96; background: #135e96; color: #fff;
            }
        ',
    );

    /** In-memory, registered-but-not-yet-persisted notices from this request only. */
    private $queue = array();

    /** Registered campaign definitions, keyed by id. */
    private $campaigns = array();

    public function __construct() {
        add_action( 'admin_notices', array( $this, 'render' ) );
        add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_action' ) );
    }

    /**
     * Entry point for both a direct notice and a campaign - `$definition['kind']` picks which.
     *
     * @param array $definition Notice or campaign definition.
     * @return bool|\WP_Error
     */
    public function request( array $definition ) {
        $kind = isset( $definition['kind'] ) ? sanitize_key( $definition['kind'] ) : '';

        if ( ! in_array( $kind, array( 'notice', 'campaign' ), true ) ) {
            return new \WP_Error( 'engagement_invalid_kind', "Request requires 'kind' to be 'notice' or 'campaign'." );
        }

        return $this->{"register_$kind"}( $definition );
    }

    /** Validate a notice definition and add it to the queue if eligible. */
    private function register_notice( array $notice ) {
        $normalized = $this->normalize( $notice );

        if ( is_wp_error( $normalized ) ) {
            return $normalized;
        }

        $this->add_to_queue( $normalized );

        return true;
    }

    /** Register a campaign definition, evaluated once its trigger event fires (see evaluate()). */
    private function register_campaign( array $campaign ) {
        if ( empty( $campaign['id'] ) || empty( $campaign['trigger']['event'] ) || empty( $campaign['content']['title'] ) ) {
            return new \WP_Error( 'engagement_invalid_campaign', 'Campaign requires id, trigger.event and content.title.' );
        }

        $id = sanitize_key( $campaign['id'] );

        if ( isset( $this->campaigns[ $id ] ) ) {
            return new \WP_Error( 'engagement_duplicate_campaign', 'Campaign id already registered.' );
        }

        $campaign['id']         = $id;
        $this->campaigns[ $id ] = $campaign;

        Engagement::instance()->listen(
            $campaign['trigger']['event'],
            function () use ( $id ) {
                $this->evaluate( $id );
            }
        );

        return true;
    }

    /** Evaluate one campaign's eligibility and queue it as a notice if eligible. */
    private function evaluate( $campaign_id ) {
        $campaign = $this->campaigns[ $campaign_id ] ?? null;
        if ( ! $campaign ) {
            return;
        }

        $minimum_days = isset( $campaign['trigger']['minimum_usage_days'] ) ? (int) $campaign['trigger']['minimum_usage_days'] : 0;
        if ( $minimum_days > 0 && ! $this->meets_minimum_usage_days( $campaign, $minimum_days ) ) {
            return;
        }

        $frequency = (array) ( $campaign['frequency'] ?? array() );
        $storage   = Engagement::instance()->storage;

        if ( ! $storage->is_notice_eligible( $campaign_id, $frequency, false ) ) {
            return;
        }

        $this->register_notice(
            array(
                'id'        => $campaign_id,
                'type'      => $campaign['type'] ?? 'product_discovery',
                'source'    => $campaign['source'] ?? '',
                'priority'  => $campaign['priority'] ?? null,
                'content'   => $campaign['content'],
                'actions'   => $campaign['actions'] ?? array(),
                'frequency' => $frequency,
            )
        );

        $storage->record_campaign_impression( $campaign_id, $campaign['source'] ?? '' );
    }

    /** Whether the plugin has been active at least $minimum_days. */
    private function meets_minimum_usage_days( array $campaign, $minimum_days ) {
        $source       = $campaign['source'] ?? '';
        $activated_at = $source ? get_option( $source . '_engagement_activated_at', 0 ) : 0;

        return $activated_at && ( time() - (int) $activated_at ) >= ( $minimum_days * DAY_IN_SECONDS );
    }

    /**
     * Validate and normalize a notice definition, filling in defaults. A `priority` of
     * `'immediate'` is kept as that literal string rather than cast to int, so later code
     * (immediate_notice(), get_eligible_notices(), render()) can check for it directly.
     *
     * @param array $notice Raw notice definition.
     * @return array|\WP_Error
     */
    private function normalize( array $notice ) {
        if ( empty( $notice['id'] ) || ! is_string( $notice['id'] ) ) {
            return new \WP_Error( 'engagement_invalid_notice', 'Notice id is required.' );
        }

        if ( empty( $notice['type'] ) || ! array_key_exists( $notice['type'], self::DEFAULT_PRIORITIES ) ) {
            return new \WP_Error( 'engagement_invalid_notice', 'Notice type is invalid.' );
        }

        if ( empty( $notice['content']['title'] ) || empty( $notice['content']['description'] ) ) {
            return new \WP_Error( 'engagement_invalid_notice', 'Notice content requires a title and description.' );
        }

        $layout = isset( $notice['content']['layout'] ) ? $notice['content']['layout'] : 'card';
        if ( ! in_array( $layout, array( 'banner', 'card', 'inline' ), true ) ) {
            return new \WP_Error( 'engagement_invalid_notice', 'Notice layout is invalid.' );
        }

        $actions      = (array) ( $notice['actions'] ?? array() );
        $action_types = array( 'url', 'dismiss', 'event' );
        foreach ( $actions as $action ) {
            if ( empty( $action['id'] ) || empty( $action['type'] ) || ! in_array( $action['type'], $action_types, true ) ) {
                return new \WP_Error( 'engagement_invalid_notice', 'Notice action is invalid.' );
            }
            if ( 'url' === $action['type'] && empty( $action['url'] ) ) {
                return new \WP_Error( 'engagement_invalid_notice', 'URL action requires a url.' );
            }
        }

        $priority = 'immediate' === ( $notice['priority'] ?? null )
            ? 'immediate'
            : ( isset( $notice['priority'] ) ? (int) $notice['priority'] : self::DEFAULT_PRIORITIES[ $notice['type'] ] );

        $frequency = array_filter(
            array(
                'max_impressions' => isset( $notice['frequency']['max_impressions'] ) ? (int) $notice['frequency']['max_impressions'] : null,
                'cooldown_days'   => isset( $notice['frequency']['cooldown_days'] ) ? (int) $notice['frequency']['cooldown_days'] : null,
            ),
            static fn( $value ) => null !== $value
        );

        return array(
            'id'        => sanitize_key( $notice['id'] ),
            'type'      => $notice['type'],
            'source'    => isset( $notice['source'] ) ? sanitize_key( $notice['source'] ) : '',
            'priority'  => $priority,
            'content'   => array(
                'title'       => wp_strip_all_tags( $notice['content']['title'] ),
                'description' => wp_strip_all_tags( $notice['content']['description'] ),
                // Optional bullet list/closing line, rendered between the description and actions.
                'items'       => array_map( 'wp_strip_all_tags', (array) ( $notice['content']['items'] ?? array() ) ),
                'closing'     => isset( $notice['content']['closing'] ) ? wp_strip_all_tags( $notice['content']['closing'] ) : '',
                'layout'      => $layout,
                // Raw CSS, not sanitized as text - caller is trusted plugin code, not end-user input.
                'css'         => isset( $notice['content']['css'] ) ? (string) $notice['content']['css'] : '',
            ),
            'actions'   => array_map(
                static function ( $action ) {
                    return array(
                        'id'    => sanitize_key( $action['id'] ),
                        'label' => isset( $action['label'] ) ? wp_strip_all_tags( $action['label'] ) : '',
                        'type'  => $action['type'],
                        'url'   => isset( $action['url'] ) ? esc_url_raw( $action['url'] ) : '',
                    );
                },
                $actions
            ),
            'frequency' => $frequency,
        );
    }

    /** Add a normalized notice to the in-request queue if eligible and not a duplicate. */
    private function add_to_queue( array $notice ) {
        if ( isset( $this->queue[ $notice['id'] ] ) ) {
            return;
        }

        if ( ! Engagement::instance()->storage->is_notice_eligible( $notice['id'], $notice['frequency'], $this->immediate_notice( $notice ) ) ) {
            return;
        }

        $this->queue[ $notice['id'] ] = $notice;
    }

    /** Current queue, sorted by priority, capped to one promotional notice at a time. */
    public function get_eligible_notices() {
        $queue = array_values( $this->queue );

        // 'immediate' isn't numeric - sort it as the highest possible priority instead.
        $sort_value = static fn( $notice ) => 'immediate' === $notice['priority'] ? PHP_INT_MAX : $notice['priority'];

        usort( $queue, static fn( $a, $b ) => $sort_value( $b ) - $sort_value( $a ) );

        $urgent_notices   = array();
        $top_promotional = null;
        foreach ( $queue as $notice ) {
            if ( $this->immediate_notice( $notice ) ) {
                $urgent_notices[] = $notice;
            } elseif ( null === $top_promotional ) {
                $top_promotional = $notice; // Highest priority wins - $queue is already sorted.
            }
        }

        return null === $top_promotional ? $urgent_notices : array_merge( $urgent_notices, array( $top_promotional ) );
    }

    /**
     * Handle a reported user interaction.
     *
     * @param string $notice_id   Notice id.
     * @param string $interaction One of impression|dismiss|snooze|action.
     * @param array  $payload     Extra interaction data (e.g. snooze_days, action_id).
     * @return bool|\WP_Error
     */
    public function handle_interaction( $notice_id, $interaction, array $payload = array() ) {
        $notice_id = sanitize_key( $notice_id );

        switch ( $interaction ) {
            case 'impression':
                Engagement::instance()->storage->record_notice_impression( $notice_id, $payload['source'] ?? '' );
                return true;

            case 'dismiss':
                Engagement::instance()->storage->dismiss_notice( $notice_id );
                return true;

            case 'snooze':
                $days = isset( $payload['snooze_days'] ) ? (int) $payload['snooze_days'] : 7;
                Engagement::instance()->storage->snooze_notice( $notice_id, time() + ( $days * DAY_IN_SECONDS ) );
                return true;

            case 'action':
                return true; // No separate state bucket for action clicks.

            default:
                return new \WP_Error( 'engagement_invalid_interaction', 'Unknown interaction type.' );
        }
    }

    /** Render every eligible notice, or the telemetry consent prompt - whichever outranks the other. */
    public function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $telemetry   = Engagement::instance()->telemetry;
        $consent_due = $telemetry->should_prompt_for_consent();

        $notices    = $this->get_eligible_notices();
        $top_notice = $notices[0] ?? null;
        $outranks_consent = $top_notice && ( 'immediate' === $top_notice['priority'] || $top_notice['priority'] > 90 );

        if ( $top_notice && ( ! $consent_due || $outranks_consent ) ) {
            foreach ( $notices as $notice ) {
                $this->render_notice( $notice );
            }
            return;
        }

        if ( $consent_due ) {
            $telemetry->render_consent_prompt();
        }
    }

    /** Render one notice and record its impression synchronously. */
    private function render_notice( array $notice ) {
        $this->handle_interaction( $notice['id'], 'impression', array( 'source' => $notice['source'] ) );

        $this->enqueue_custom_css( $notice );
        ?>
        <div class="notice <?php echo esc_attr( in_array( $notice['type'], array( 'system', 'operational' ), true ) ? 'notice-warning' : 'notice-info' ); ?> multivendorx-engagement-notice <?php echo esc_attr( 'multivendorx-engagement-notice-' . $notice['id'] ); ?>">
            <p><strong><?php echo esc_html( $notice['content']['title'] ); ?></strong></p>
            <p><?php echo esc_html( $notice['content']['description'] ); ?></p>
            <?php if ( ! empty( $notice['content']['items'] ) ) : ?>
                <ul style="list-style: disc; margin-left: 1.5em;">
                    <?php foreach ( $notice['content']['items'] as $item ) : ?>
                        <li><?php echo esc_html( $item ); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ( ! empty( $notice['content']['closing'] ) ) : ?>
                <p><?php echo esc_html( $notice['content']['closing'] ); ?></p>
            <?php endif; ?>
            <p>
                <?php foreach ( $notice['actions'] as $action ) : ?>
                    <?php if ( 'url' === $action['type'] ) : ?>
                        <a
                            class="button button-secondary"
                            style="margin-right: 6px;"
                            href="<?php echo esc_url( $action['url'] ); ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <?php echo esc_html( $action['label'] ); ?>
                        </a>
                    <?php elseif ( 'dismiss' === $action['type'] ) : ?>
                        <a class="button button-link" href="<?php echo esc_url( self::build_action_url( 'notice', $notice['id'], 'dismiss' ) ); ?>">
                            <?php echo esc_html( $action['label'] ); ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </p>
        </div>
        <?php
    }

    /** Enqueue this notice's CSS - its own content['css'] override, or else its type's default. */
    private function enqueue_custom_css( array $notice ) {
        $css = $notice['content']['css'];

        if ( '' === $css && isset( self::TYPE_STYLES[ $notice['type'] ] ) ) {
            $css = sprintf( self::TYPE_STYLES[ $notice['type'] ], $notice['id'] );
        }

        if ( '' === $css ) {
            return;
        }

        $handle = 'multivendorx-engagement-notice-' . $notice['id'];

        if ( ! wp_style_is( $handle, 'registered' ) ) {
            wp_register_style( $handle, false, array(), false );
        }

        wp_enqueue_style( $handle );
        wp_add_inline_style( $handle, $css );
    }

    /** Whether a notice skips the frequency cap and the one-promotional-notice display cap. */
    private function immediate_notice( array $notice ) {
        return 'immediate' === $notice['priority'] || in_array( $notice['type'], array( 'system', 'operational' ), true );
    }

    /** Build a nonced admin-post.php URL for a dismiss/consent decision. */
    public static function build_action_url( $kind, $notice_id, $decision ) {
        return wp_nonce_url(
            add_query_arg(
                array(
                    'action'    => self::ACTION,
                    'kind'      => $kind,
                    'notice_id' => $notice_id,
                    'decision'  => $decision,
                ),
                admin_url( 'admin-post.php' )
            ),
            self::ACTION
        );
    }

    /** Admin-post.php handler for every link render_notice()/Telemetry's consent prompt render. */
    public function handle_action() {
        check_admin_referer( self::ACTION );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to do this.', Engagement::instance()->text_domain ) ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralDomain
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified above via check_admin_referer().
        $kind      = sanitize_key( (string) filter_input( INPUT_GET, 'kind', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
        $decision  = sanitize_key( (string) filter_input( INPUT_GET, 'decision', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
        $notice_id = sanitize_key( (string) filter_input( INPUT_GET, 'notice_id', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
        // phpcs:enable

        if ( 'consent' === $kind ) {
            Engagement::instance()->telemetry->apply_consent_decision( $decision );
        } elseif ( 'notice' === $kind && 'dismiss' === $decision && $notice_id ) {
            $this->handle_interaction( $notice_id, 'dismiss' );
        }

        wp_safe_redirect( wp_get_referer() ?: admin_url() ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
        exit;
    }
}
