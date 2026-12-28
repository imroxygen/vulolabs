<?php
/**
 * End-to-end test on a real site: save, change everything, reset, compare.
 *
 * Run with `wp eval-file tests/integration/reset.php` on a THROWAWAY site: it rewrites the database
 * and wp-content.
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
// Its copy name would be over 64 characters.
$long = $wpdb->prefix . 'vr_' . str_repeat( 'l', 55 );
$wpdb->query( "DROP TABLE IF EXISTS `$long`, _vrn_{$wpdb->prefix}shop_posts" );
$wpdb->query( "CREATE TABLE `$long` (v INT)" );
// Another WordPress sharing the database.
$wpdb->query( "CREATE TABLE {$wpdb->prefix}shop_options (v INT)" );
$wpdb->query( "CREATE TABLE {$wpdb->prefix}shop_posts (v INT)" );

update_option( 'blogname', 'Golden demo' );
$post = wp_insert_post( array( 'post_title' => 'Original post', 'post_status' => 'publish' ) );

add_role( 'demo_role', 'Demo role', array( 'read' => true ) );

$plugins = WP_PLUGIN_DIR;
$themes  = get_theme_root();
foreach ( array( "$plugins/vr-keep", "$plugins/vr-gone", "$themes/vr-theme", WPMU_PLUGIN_DIR ) as $folder ) {
	wp_mkdir_p( $folder );
}
file_put_contents( "$plugins/vr-keep/vr-keep.php", "<?php\n// v1\n" );
file_put_contents( "$plugins/vr-gone/vr-gone.php", "<?php\n// stays\n" );
file_put_contents( "$themes/vr-theme/style.css", '/* v1 */' );
file_put_contents( WP_CONTENT_DIR . '/vr-dropin.txt', 'v1' );
$untouched = fileinode( "$themes/vr-theme" );

$state = $run( 'setup' );
$check( ! empty( $state['snapshot'] ) && $state['last']['ok'], 'copy saved' );
$check( ! in_array( "{$wpdb->prefix}shop_posts", $state['snapshot']['tables'], true ), 'other install left out of the copy' );
$token = $state['snapshot']['token'];
$db    = VuloReset\Snapshot\Database::class;
$check( $db::exists( "_vrs_{$wpdb->posts}" ), 'copy carries the table name' );
$check( 64 === strlen( $db::name( 's', $long ) ) && $db::exists( $db::name( 's', $long ) ), 'long table name copied' );
// What a restore of the other install would have prepared.
$wpdb->query( "CREATE TABLE _vrn_{$wpdb->prefix}shop_posts (v INT)" );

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
// ...and with the code.
file_put_contents( "$plugins/vr-keep/vr-keep.php", "<?php\n// version two\n" );
VuloReset\Snapshot\Files::delete( "$plugins/vr-gone" );
wp_mkdir_p( "$plugins/vr-added" );
file_put_contents( "$plugins/vr-added/vr-added.php", "<?php\n" );
wp_mkdir_p( "$themes/vr-added-theme" );
file_put_contents( WPMU_PLUGIN_DIR . '/vr-backdoor.php', "<?php\n" );
file_put_contents( WP_CONTENT_DIR . '/vr-dropin.txt', 'changed' );
wp_mkdir_p( WP_CONTENT_DIR . '/cache' );
file_put_contents( WP_CONTENT_DIR . '/cache/vr-page.html', 'cached' );
file_put_contents( VuloReset()->plugin_path . 'vr-own.txt', 'mine' );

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
$check( $db::exists( "_vrs_{$wpdb->posts}" ), 'saved tables kept' );
$check( $db::exists( "_vrn_{$wpdb->prefix}shop_posts" ), 'copies of the other install left alone' );
$check( ! $db::exists( "_vrn_{$wpdb->posts}" ) && ! $db::exists( "_vro_{$wpdb->posts}" ), 'no working tables left over' );

$check( "<?php\n// v1\n" === file_get_contents( "$plugins/vr-keep/vr-keep.php" ), 'changed plugin restored' );
$check( file_exists( "$plugins/vr-gone/vr-gone.php" ), 'deleted plugin back' );
$check( ! file_exists( "$plugins/vr-added" ) && ! file_exists( "$themes/vr-added-theme" ), 'added plugin and theme gone' );
$check( ! file_exists( WPMU_PLUGIN_DIR . '/vr-backdoor.php' ), 'added must-use plugin gone' );
$check( 'v1' === file_get_contents( WP_CONTENT_DIR . '/vr-dropin.txt' ), 'wp-content file restored' );
clearstatcache();
$check( $untouched === fileinode( "$themes/vr-theme" ), 'unchanged theme not touched' );
$check( file_exists( WP_CONTENT_DIR . '/cache/vr-page.html' ) && file_exists( VuloReset()->plugin_path . 'vr-own.txt' ), 'cache and VuloReset left alone' );
$left = array_merge( glob( "$plugins/*.vuloreset-*" ), glob( "$themes/*.vuloreset-*" ), glob( WP_CONTENT_DIR . '/*.vuloreset-*' ), glob( WPMU_PLUGIN_DIR . '/*.vuloreset-*' ) );
$check( ! $left, 'no leftovers: ' . implode( ', ', $left ) );
unlink( VuloReset()->plugin_path . 'vr-own.txt' );

// A second reset works from the same copy.
update_option( 'blogname', 'Again' );
$state = $run( 'reset' );
wp_cache_flush();
$check( ! empty( $state['last']['ok'] ) && 'Golden demo' === get_option( 'blogname' ), 'second reset' );

// A damaged copy changes nothing.
update_option( 'blogname', 'Untouched' );
file_put_contents( VULORESET_DATA_DIR . "/copy-$token/uploads/demo/extra.txt", 'x' );
$state = $run( 'reset' );
wp_cache_flush();
$check( empty( $state['last']['ok'] ) && 'Untouched' === get_option( 'blogname' ), 'damaged copy refused' );
unlink( VULORESET_DATA_DIR . "/copy-$token/uploads/demo/extra.txt" );

// A table swap that fails puts the files back.
file_put_contents( "$plugins/vr-keep/vr-keep.php", "<?php\n// before failure\n" );
wp_mkdir_p( "$plugins/vr-late" );
$break = function ( $query ) {
	return 0 === strpos( $query, 'RENAME TABLE' ) ? 'RENAME TABLE vr_no_such TO vr_other' : $query;
};
add_filter( 'query', $break );
$wpdb->suppress_errors( true );
$state = $run( 'reset' );
$wpdb->suppress_errors( false );
remove_filter( 'query', $break );
wp_cache_flush();
$check( empty( $state['last']['ok'] ), 'failed swap reported' );
$check( "<?php\n// before failure\n" === file_get_contents( "$plugins/vr-keep/vr-keep.php" ) && is_dir( "$plugins/vr-late" ) && ! glob( "$plugins/*.vuloreset-*" ), 'failed swap leaves the files as they were' );

// A failed update keeps the previous copy.
$rows  = $wpdb->get_var( "SELECT option_value FROM _vrs_{$wpdb->options} WHERE option_name = 'blogname'" );
$break = function ( $query ) {
	return 0 === strpos( $query, 'RENAME TABLE' ) ? 'RENAME TABLE vr_no_such TO vr_other' : $query;
};
add_filter( 'query', $break );
$wpdb->suppress_errors( true );
$state = $run( 'setup' );
$wpdb->suppress_errors( false );
remove_filter( 'query', $break );
$check( empty( $state['last']['ok'] ) && $token === $state['snapshot']['token'] && empty( $state['snapshot']['unfinished'] ), 'failed update keeps the previous details' );
$check( $rows === $wpdb->get_var( "SELECT option_value FROM _vrs_{$wpdb->options} WHERE option_name = 'blogname'" ) && ! $db::copies( 't' ), 'failed update keeps the previous tables' );

// Updating the setup refreshes the same tables.
$wpdb->query( "DROP TABLE IF EXISTS `$long`" );
$state = $run( 'setup' );
$check( $state['last']['ok'], 'a successful save replaces the old error' );
$check( $token !== $state['snapshot']['token'] && ! is_dir( VULORESET_DATA_DIR . "/copy-$token" ), 'old files removed' );
$check( 'Untouched' === $wpdb->get_var( "SELECT option_value FROM _vrs_{$wpdb->options} WHERE option_name = 'blogname'" ), 'same table holds the new data' );
$check( count( $db::copies( 's' ) ) === count( $state['snapshot']['tables'] ) && ! $db::exists( $db::name( 's', $long ) ), 'one saved table for each site table' );
$check( ! $db::copies( 't' ) && ! $db::copies( 'o' ), 'no temporary tables after an update' );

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
$victim = WP_CONTENT_DIR . '/cache/vr-victim'; // Outside what a restore syncs.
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

// A site reset that fails leaves the site as it was.
update_option( 'blogname', 'Before failed reset' );
$users = count( get_users() );
$fail  = function () {
	throw new RuntimeException( 'broken on purpose' );
};
add_action( 'wp_install', $fail );
$done = ( new VuloReset\Site() )->run();
remove_action( 'wp_install', $fail );
wp_cache_flush();
$check( is_wp_error( $done ), 'failed site reset reported' );
$check( 'Before failed reset' === get_option( 'blogname' ) && count( get_users() ) === $users && get_role( 'demo_role' ), 'failed site reset undone' );
$check( ! $wpdb->get_col( "SHOW TABLES LIKE '\\_vrb%'" ), 'no tables left over' );
$check( false !== strpos( $wpdb->get_row( "SHOW CREATE TABLE {$wpdb->prefix}vr_child", ARRAY_N )[1], 'FOREIGN KEY' ), 'foreign key kept after failed site reset' );
$check( ! file_exists( ABSPATH . '.maintenance' ), 'maintenance page removed' );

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
$check( $db::exists( "_vrs_{$wpdb->posts}" ), 'saved setup kept' );
$check( file_exists( "$uploads/demo/keep.txt" ), 'files kept' );
$state = $run( 'reset' );
wp_cache_flush();
$check( $state['last']['ok'] && get_post( $post ) && get_option( 'blogname' ), 'Restore Setup brings the demo back: ' . $state['last']['message'] );
$check( VuloReset()->access->owner() === $owner, 'owner restored with it' );

// The full site download.
$file = VuloReset()->store->directory() . '/export-test.zip';
VuloReset()->export->build( $file );
$zip = new ZipArchive();
$zip->open( $file );
$names = array();
for ( $i = 0; $i < $zip->numFiles; $i++ ) {
	$names[] = $zip->getNameIndex( $i );
}
$zip->close();
unlink( $file );
$check( in_array( 'install.php', $names, true ) && in_array( 'index.php', $names, true ) && preg_grep( '#^vuloreset-install-[a-f0-9]+/database\.jsonl$#', $names ), 'download has the installer and database' );
$check( preg_grep( '#^vuloreset-install-[a-f0-9]+/\.htaccess$#', $names ), 'database file closed to the web' );
$check( ! in_array( 'wp-config.php', $names, true ) && ! preg_grep( '#^wp-content/vuloreset-data#', $names ), 'no passwords file or saved copy in the download' );

WP_CLI::success( 'All checks passed.' );
