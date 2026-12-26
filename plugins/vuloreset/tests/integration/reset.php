<?php
/**
 * End-to-end test on a real site: save, change everything, reset, compare.
 *
 * Run with `wp eval-file tests/integration/reset.php` on a THROWAWAY site: it rewrites the database
 * and the uploads folder.
 *
 * @package VuloReset
 */

// phpcs:disable

defined( 'WP_CLI' ) || exit;

if ( ! defined( 'WP_ENVIRONMENT_TYPE' ) || ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
	WP_CLI::error( 'Refusing to run: set WP_ENVIRONMENT_TYPE to local or development.' );
}

$check = function ( $ok, $what ) {
	$ok ? WP_CLI::log( "ok   $what" ) : WP_CLI::error( "FAIL $what" );
};

$run = function ( $type ) use ( $check ) {
	$check( true === ( 'setup' === $type ? VuloReset()->runner->setup() : VuloReset()->runner->restore() ), "$type runs" );

	return VuloReset()->store->read();
};

global $wpdb;

$owner = get_users( array( 'role' => 'administrator', 'number' => 1 ) )[0]->ID;
wp_set_current_user( $owner );
VuloReset()->store->update( array( 'owner' => $owner ) );

$uploads = wp_get_upload_dir()['basedir'];
wp_mkdir_p( "$uploads/demo/deep" );
file_put_contents( "$uploads/demo/keep.txt", 'original' );
file_put_contents( "$uploads/demo/deep/two.txt", 'two' );

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}vr_child, {$wpdb->prefix}vr_parent, {$wpdb->prefix}vr_extra, other_options, {$wpdb->prefix}shop_options, {$wpdb->prefix}shop_posts" );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}vr_parent (id INT PRIMARY KEY) ENGINE=InnoDB" );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}vr_child (id INT PRIMARY KEY, parent INT, twice INT AS (parent * 2) STORED, FOREIGN KEY (parent) REFERENCES {$wpdb->prefix}vr_parent (id) ON DELETE CASCADE) ENGINE=InnoDB" );
$wpdb->query( "INSERT INTO {$wpdb->prefix}vr_parent VALUES (0), (5)" );
$wpdb->query( "INSERT INTO {$wpdb->prefix}vr_child (id, parent) VALUES (1, 5)" );
// Another WordPress sharing the database.
$wpdb->query( "CREATE TABLE {$wpdb->prefix}shop_options (v INT)" );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}shop_posts (v INT)" );

update_option( 'blogname', 'Golden demo' );
$post = wp_insert_post( array( 'post_title' => 'Original post', 'post_status' => 'publish' ) );

add_role( 'demo_role', 'Demo role', array( 'read' => true ) );

$state = $run( 'setup' );
$check( ! empty( $state['snapshot'] ) && $state['last']['ok'], 'copy saved' );
$check( ! in_array( "{$wpdb->prefix}shop_posts", $state['snapshot']['tables'], true ), 'other install left out of the copy' );
$token = $state['snapshot']['token'];

// Demo users make a mess.
update_option( 'blogname', 'Hacked' );
wp_update_post( array( 'ID' => $post, 'post_title' => 'Changed' ) );
$junk = wp_insert_post( array( 'post_title' => 'Junk', 'post_status' => 'publish' ) );
$user = wp_create_user( 'junkuser' . wp_rand(), 'x', wp_rand() . '@example.test' );
$wpdb->query( "DELETE FROM {$wpdb->prefix}vr_parent" );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}vr_extra (v INT)" );
$wpdb->query( "INSERT INTO {$wpdb->prefix}shop_posts VALUES (7)" );
file_put_contents( "$uploads/demo/keep.txt", 'vandalised' );
unlink( "$uploads/demo/deep/two.txt" );
file_put_contents( "$uploads/demo/junk.txt", 'junk' );
WP_Session_Tokens::get_instance( $owner )->create( time() + 3600 );

$state = $run( 'reset' );
wp_cache_flush();
$check( ! empty( $state['last']['ok'] ), 'reset succeeded: ' . ( $state['last']['message'] ?? '' ) );
$check( 'Golden demo' === get_option( 'blogname' ), 'option restored' );
$check( $state['reset_time'] > 0, 'reset time recorded' );
$check( 'Original post' === get_post( $post )->post_title, 'post restored' );
$check( null === get_post( $junk ), 'junk post gone' );
$check( false === get_userdata( $user ), 'junk user gone' );
$check( '2' === $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}vr_parent" ), 'rows restored, zero id kept' );
$check( '10' === $wpdb->get_var( "SELECT twice FROM {$wpdb->prefix}vr_child WHERE id = 1" ), 'generated column restored' );
$wpdb->query( "DELETE FROM {$wpdb->prefix}vr_parent WHERE id = 5" );
$check( '0' === $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}vr_child" ), 'foreign key restored' );
$check( ! $wpdb->get_var( "SHOW TABLES LIKE '{$wpdb->prefix}vr_extra'" ), 'added table gone' );
$check( '1' === $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}shop_posts" ), 'other install untouched' );
$check( 'original' === file_get_contents( "$uploads/demo/keep.txt" ), 'file restored' );
$check( file_exists( "$uploads/demo/deep/two.txt" ), 'deleted file back' );
$check( ! file_exists( "$uploads/demo/junk.txt" ), 'junk file gone' );
$check( ! file_exists( "$uploads.vuloreset-old" ) && ! file_exists( "$uploads.vuloreset-new" ), 'no leftover folders' );
$check( is_plugin_active( VuloReset()->plugin_base ), 'plugin still active' );
$check( (bool) get_user_meta( $owner, 'session_tokens', true ), 'owner stays logged in' );
$check( ! $wpdb->get_col( "SHOW TABLES LIKE '\\_vr_{$state['snapshot']['token']}%'" ) === false, 'saved tables kept' );

// A second reset works from the same copy.
update_option( 'blogname', 'Again' );
$state = $run( 'reset' );
wp_cache_flush();
$check( ! empty( $state['last']['ok'] ) && 'Golden demo' === get_option( 'blogname' ), 'second reset' );

// A damaged copy changes nothing.
update_option( 'blogname', 'Untouched' );
file_put_contents( VULORESET_DATA_DIR . "/copy-$token/demo/extra.txt", 'x' );
$state = $run( 'reset' );
wp_cache_flush();
$check( empty( $state['last']['ok'] ) && 'Untouched' === get_option( 'blogname' ), 'damaged copy refused' );
unlink( VULORESET_DATA_DIR . "/copy-$token/demo/extra.txt" );

// Updating the setup replaces the old copy.
$state = $run( 'setup' );
$check( $state['last']['ok'], 'a successful save replaces the old error' );
$check( $token !== $state['snapshot']['token'] && ! is_dir( VULORESET_DATA_DIR . "/copy-$token" ), 'old copy removed' );
$check( ! $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( "_vrs{$token}_" ) . '%' ) ), 'old copy tables removed' );

// Schedule.
VuloReset()->settings->save( array( 'auto_reset' => true, 'interval' => 'hourly' ) );
$check( abs( VuloReset()->store->read()['next'] - time() - 3600 ) < 5, 'next reset planned' );
VuloReset()->store->update( array( 'next' => time() - 1 ) );
update_option( 'blogname', 'Due' );
VuloReset()->scheduler->check();
wp_cache_flush();
$check( 'Untouched' === get_option( 'blogname' ) && 'schedule' === VuloReset()->store->read()['last']['trigger'], 'due reset ran by itself' );

$at = ( new DateTime( '2026-12-26 10:00', wp_timezone() ) )->getTimestamp(); // A Saturday.
$next = function ( $interval, $day = 1 ) use ( $at ) {
	return wp_date( 'Y-m-d H:i', VuloReset\Scheduler::next_run( array( 'interval' => $interval, 'time' => '03:00', 'weekday' => $day, 'custom_hours' => 2 ), $at ) );
};
$check( '2026-12-27 03:00' === $next( 'daily' ), 'daily time' );
$check( '2026-12-28 03:00' === $next( 'weekly' ), 'weekly time' );

// Another administrator cannot manage or remove VuloReset.
$other = wp_create_user( 'demoadmin' . wp_rand(), 'x', wp_rand() . '@example.test' );
( new WP_User( $other ) )->set_role( 'administrator' );
wp_set_current_user( $other );
$check( ! VuloReset()->access->can_manage(), 'other admin refused' );
$check( ! current_user_can( 'deactivate_plugin', VuloReset()->plugin_base ), 'other admin cannot deactivate' );
$check( 403 === rest_do_request( new WP_REST_Request( 'POST', '/vuloreset/v1/reset' ) )->get_status(), 'REST refused' );
$check( ! current_user_can( 'edit_user', $owner ) && ! current_user_can( 'delete_user', $owner ) && ! current_user_can( 'promote_user', $owner ), 'other admin cannot touch the owner account' );
$check( current_user_can( 'edit_user', $other ), 'other admin can still edit other accounts' );
$address = get_option( 'siteurl' );
update_option( 'siteurl', 'http://elsewhere.test' );
update_option( 'upload_path', '/tmp/elsewhere' );
update_option( 'active_plugins', '' );
$check( get_option( 'siteurl' ) === $address && ! get_option( 'upload_path' ), 'other admin cannot change the address or uploads path' );
$check( in_array( VuloReset()->plugin_base, (array) get_option( 'active_plugins' ), true ), 'other admin cannot switch VuloReset off' );
wp_set_current_user( $owner );

// A tampered uploads setting must not be what gets replaced.
$victim = WP_CONTENT_DIR . '/vr-victim';
wp_mkdir_p( $victim );
file_put_contents( "$victim/precious.txt", 'keep me' );
wp_set_current_user( 0 );
update_option( 'upload_path', $victim );
$state = $run( 'reset' );
wp_cache_flush();
$check( $state['last']['ok'] && file_exists( "$victim/precious.txt" ) && file_exists( "$uploads/demo/keep.txt" ), 'restore ignores a tampered uploads path: ' . $state['last']['message'] );
unlink( "$victim/precious.txt" );
rmdir( $victim );

foreach ( array( ABSPATH, WP_CONTENT_DIR, WP_PLUGIN_DIR . '/x', ABSPATH . 'wp-includes', dirname( ABSPATH ) . '/neighbour', "$uploads/../.." ) as $bad ) {
	try {
		VuloReset\Snapshot\Files::replaceable( $bad );
		$check( false, "unsafe folder accepted: $bad" );
	} catch ( RuntimeException $e ) {
		$check( true, "unsafe folder refused: $bad" );
	}
}

VuloReset()->store->update( array( 'owner' => 0 ) );
wp_set_current_user( $other );
$check( ! VuloReset()->access->can_manage(), 'no owner recorded: a later admin cannot claim it' );
VuloReset()->store->update( array( 'owner' => $owner ) );
wp_set_current_user( $owner );
$check( 200 === rest_do_request( new WP_REST_Request( 'GET', '/vuloreset/v1/status' ) )->get_status(), 'owner REST works' );

// Reset Site: a fresh install that keeps the login and the saved setup.
VuloReset()->settings->save( array( 'auto_reset' => true ) );
$run( 'setup' );
$before  = get_userdata( $owner );
$saved   = VuloReset()->store->read()['snapshot'];
$done    = ( new VuloReset\Site() )->run();
wp_cache_flush();
$fresh = get_user_by( 'login', $before->user_login );
$check( true === $done, 'site reset ran' );
$check( $fresh && $fresh->user_pass === $before->user_pass && user_can( $fresh, 'manage_options' ), 'same admin login' );
$check( 1 === count( get_users() ), 'other users gone' );
$check( null === get_role( 'demo_role' ) && get_role( 'administrator' ) && get_role( 'editor' ), 'default roles only' );
$check( null === get_post( $post ) || 'Original post' !== get_post( $post )->post_title, 'content gone' );
$check( array( VuloReset()->plugin_base ) === array_values( get_option( 'active_plugins' ) ), 'only VuloReset active' );
$check( VuloReset()->access->owner() === $fresh->ID, 'still the owner' );
$check( false === VuloReset()->settings->all()['auto_reset'] && 0 === VuloReset()->store->read()['next'], 'auto restore off' );
$check( VuloReset\Snapshot\Database::exists( VuloReset\Snapshot\Database::name( 's', $saved['token'], 0 ) ), 'saved setup kept' );
$check( file_exists( "$uploads/demo/keep.txt" ), 'files kept' );
$state = $run( 'reset' );
wp_cache_flush();
$check( $state['last']['ok'] && get_post( $post ) && get_option( 'blogname' ), 'Restore Setup brings the demo back: ' . $state['last']['message'] );
$check( VuloReset()->access->owner() === $owner, 'owner restored with it' );

WP_CLI::success( 'All checks passed.' );
