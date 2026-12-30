<?php
/**
 * Registration class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Customer;

use VuloCart\Notifications\Html;
use VuloCart\Notifications\Mailer;
use VuloCart\RestAPI\Routes;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Lets a shopper create an account on the account page (`POST /customer/register`), while Settings → Checkout →
 * "Let shoppers create an account" is on.
 *
 * Signing up never signs anyone in. A signed-in customer sees every order placed with their email, so the account
 * gets a random password and the address a link to set one: only whoever reads that inbox can sign in. An address
 * that already has an account gets a link to set a new password instead, and the answer is the same either way, so
 * the form does not tell who has an account.
 *
 * @class       Registration class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Registration {

    use Routes;

    /**
     * User meta on an account made here: signing in takes it to the account page rather than wp-admin.
     */
    const META = 'vulocart_signed_up';

    /**
     * Registration constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
        add_filter( 'login_redirect', array( $this, 'to_account_page' ), 10, 3 );
    }

    /**
     * Registers the sign-up route.
     *
     * @return void
     */
    public function register_routes(): void {
        $this->add_routes(
            array(
                array( \WP_REST_Server::CREATABLE, '/customer/register', 'register', '__return_true' ),
            )
        );
    }

    /**
     * Whether shoppers may create an account.
     *
     * @return bool
     */
    public static function is_enabled(): bool {
        return ! empty( Utill::settings()['account_registration_enabled'] );
    }

    /**
     * Creates an account for an email address and sends it the link to set a password. Public.
     *
     * @param \WP_REST_Request $request Full request object: `email`, `name`.
     * @return \WP_REST_Response|\WP_Error
     */
    public function register( $request ) {
        if ( ! self::is_enabled() ) {
            return new \WP_Error( 'vulocart_registration_disabled', esc_html__( 'This store does not take new accounts here.', 'vulocart' ), array( 'status' => 403 ) );
        }

        if ( is_user_logged_in() ) {
            return new \WP_Error( 'vulocart_already_signed_in', esc_html__( 'You are already signed in.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $email = sanitize_email( (string) $request->get_param( 'email' ) );
        $name  = sanitize_text_field( (string) $request->get_param( 'name' ) );

        if ( ! is_email( $email ) ) {
            return new \WP_Error( 'vulocart_invalid_email', esc_html__( 'Enter a valid email address.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $answer = rest_ensure_response( array( 'sent' => true ) );

        // A hidden field people never fill: a bot that does gets the same answer, and nothing happens.
        if ( '' !== (string) $request->get_param( 'website' ) ) {
            return $answer;
        }

        // At most five tries an hour from one address, as each sends an email.
        $address = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as an IP address. filter_input( INPUT_SERVER ) returns nothing on some FastCGI hosts, which would put every visitor in one bucket.
        $limit   = 'vulocart_signup_' . md5( $address ? $address : 'unknown' );
        $tries   = (int) get_transient( $limit );

        if ( $tries >= 5 ) {
            return new \WP_Error( 'vulocart_registration_throttled', esc_html__( 'Too many accounts were asked for. Please try again later.', 'vulocart' ), array( 'status' => 429 ) );
        }

        set_transient( $limit, $tries + 1, HOUR_IN_SECONDS );

        $login = $this->new_login( $email );

        // WordPress's own registration checks, as register_new_user() runs them, so security and anti-spam plugins
        // that refuse a sign-up there refuse this one too. Before the account lookup, so a refusal looks the same
        // whether or not the address has an account.
        $errors = new \WP_Error();
        do_action( 'register_post', $login, $email, $errors ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
        $errors = apply_filters( 'registration_errors', $errors, $login, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.

        if ( is_wp_error( $errors ) && $errors->has_errors() ) {
            return new \WP_Error( 'vulocart_registration_refused', wp_strip_all_tags( $errors->get_error_message() ), array( 'status' => 400 ) );
        }

        $user = get_user_by( 'email', $email );

        if ( $user ) {
            $this->send_link( $user, 'account_exists' );

            return $answer;
        }

        $user_id = wp_insert_user(
            array(
                'user_login'   => $login,
                'user_email'   => $email,
                'user_pass'    => wp_generate_password( 32, true, true ),
                'display_name' => $name,
                'role'         => 'subscriber',
            )
        );

        if ( is_wp_error( $user_id ) ) {
            return new \WP_Error( 'vulocart_registration_failed', esc_html( $user_id->get_error_message() ), array( 'status' => 400 ) );
        }

        update_user_meta( $user_id, self::META, 1 );

        $user = get_user_by( 'id', $user_id );

        if ( $user ) {
            $this->send_link( $user, 'account_created' );
        }

        return $answer;
    }

    /**
     * A username from the email's name part, with a number added while it is taken.
     *
     * @param string $email Email address.
     * @return string
     */
    private function new_login( string $email ): string {
        $base   = substr( sanitize_user( (string) strstr( $email, '@', true ), true ), 0, 50 );
        $base   = '' === $base ? 'customer' : $base;
        $login  = $base;
        $number = 1;

        while ( username_exists( $login ) ) {
            ++$number;
            $login = $base . $number;
        }

        return $login;
    }

    /**
     * Emails an account the link to set its password: a welcome for a new one, a note for one that already existed.
     *
     * @param \WP_User $user The account.
     * @param string   $id   `account_created` or `account_exists`.
     * @return void
     */
    private function send_link( \WP_User $user, string $id ): void {
        $key = get_password_reset_key( $user );

        if ( is_wp_error( $key ) ) {
            return;
        }

        $link  = network_site_url( 'wp-login.php?action=rp&key=' . $key . '&login=' . rawurlencode( $user->user_login ), 'login' );
        $store = Html::store_name();
        $name  = '' !== $user->display_name ? $user->display_name : __( 'there', 'vulocart' );

        if ( 'account_created' === $id ) {
            /* translators: %s: store name. */
            $subject = sprintf( __( 'Your account at %s', 'vulocart' ), $store );
            $text    = sprintf(
                /* translators: 1: customer name, 2: store name, 3: link to set the password. */
                __( "Hi %1\$s,\n\nThanks for creating an account at %2\$s. Set a password to sign in and see your orders, downloads and saved addresses.\n\nSet your password: %3\$s\n\n%2\$s", 'vulocart' ),
                $name,
                $store,
                $link
            );
        } else {
            /* translators: %s: store name. */
            $subject = sprintf( __( 'Sign in to your account at %s', 'vulocart' ), $store );
            $text    = sprintf(
                /* translators: 1: customer name, 2: store name, 3: link to set a new password. */
                __( "Hi %1\$s,\n\nSomebody asked to create an account at %2\$s with this email address, and you already have one. To sign in, set a new password.\n\nSet a new password: %3\$s\n\nIf it was not you, ignore this email: your password stays as it is.\n\n%2\$s", 'vulocart' ),
                $name,
                $store,
                $link
            );
        }

        Mailer::send(
            $id,
            (string) $user->user_email,
            $subject,
            $text,
            array(
                'name' => $name,
                'link' => $link,
            )
        );
    }

    /**
     * After signing in with no page asked for, an account made here goes to the account page, not to wp-admin.
     *
     * @param string             $redirect_to Where WordPress is sending them.
     * @param string             $requested   The page they asked for, if any.
     * @param \WP_User|\WP_Error $user        Who signed in.
     * @return string
     */
    public function to_account_page( $redirect_to, $requested, $user ) {
        if ( '' !== (string) $requested || ! $user instanceof \WP_User || ! get_user_meta( $user->ID, self::META, true ) || $user->has_cap( 'edit_posts' ) || ! isset( VuloCart()->storefront ) ) {
            return $redirect_to;
        }

        $account = (string) VuloCart()->storefront->url_for_block( 'vulocart/account' );

        return '' === $account ? $redirect_to : $account;
    }
}
