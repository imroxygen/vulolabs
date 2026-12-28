<?php
/**
 * VuloReset installer: sets up a downloaded site. Unzip into an empty folder of a web server and
 * open install.php. It removes itself and the database file when done.
 */

error_reporting( E_ALL & ~E_DEPRECATED );
ini_set( 'display_errors', '0' );
set_time_limit( 0 );
ini_set( 'memory_limit', '512M' );
mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );

function h( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/** Replaces inside a value, keeping the lengths of PHP serialized strings right. */
function replace_value( $value, array $pairs ) {
	if ( ! preg_match( '/s:\d+:"/', $value ) ) {
		return strtr( $value, $pairs );
	}

	$out = '';
	$at  = 0;

	while ( preg_match( '/s:(\d+):"/', $value, $found, PREG_OFFSET_CAPTURE, $at ) ) {
		$start  = $found[0][1];
		$begin  = $start + strlen( $found[0][0] );
		$length = (int) $found[1][0];

		// Not really a serialized string: keep the text and look further on.
		if ( '";' !== substr( $value, $begin + $length, 2 ) ) {
			$out .= strtr( substr( $value, $at, $begin - $at ), $pairs );
			$at   = $begin;
			continue;
		}

		$inner = replace_value( substr( $value, $begin, $length ), $pairs );
		$out  .= strtr( substr( $value, $at, $start - $at ), $pairs ) . 's:' . strlen( $inner ) . ':"' . $inner . '";';
		$at    = $begin + $length + 2;
	}

	return $out . strtr( substr( $value, $at ), $pairs );
}

function install( array $input, $data, $url ) {
	$db     = new mysqli( $input['host'], $input['user'], $input['password'], $input['name'] );
	$handle = fopen( $data, 'r' );
	$site   = json_decode( fgets( $handle ), true )['site'];
	$prefix = $site['prefix'];

	$db->set_charset( 'utf8mb4' );

	$like   = $db->real_escape_string( addcslashes( $prefix, '_%\\' ) ) . '%';
	$exists = $db->query( "SHOW TABLES LIKE '{$like}'" )->num_rows;

	if ( $exists && empty( $input['overwrite'] ) ) {
		throw new RuntimeException( 'This database already has WordPress tables. Use an empty database, or tick the box to replace them.' );
	}

	$db->query( "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO'" );
	$db->query( 'SET FOREIGN_KEY_CHECKS = 0' );

	$pairs = array();

	foreach ( array(
		$site['siteurl'] => $url . substr( $site['siteurl'], strlen( rtrim( $site['home'], '/' ) ) ),
		$site['home']    => $url,
		$site['path']    => str_replace( '\\', '/', __DIR__ ),
	) as $from => $to ) {
		if ( '' !== $from && $from !== $to ) {
			$pairs[ $from ]                               = $to;
			$pairs[ str_replace( '/', '\\/', $from ) ] = str_replace( '/', '\\/', $to );
		}
	}

	// Many rows per statement and one commit at the end: far faster than a row at a time.
	$limit = min( 1048576, (int) ( $db->query( 'SELECT @@max_allowed_packet' )->fetch_row()[0] / 2 ) );
	$rows  = array();
	$size  = 0;
	$head  = '';
	$flush = function () use ( $db, &$rows, &$size, &$head ) {
		if ( $rows ) {
			$db->query( $head . implode( ', ', $rows ) );
			$rows = array();
			$size = 0;
		}
	};

	$db->autocommit( false );

	while ( false !== ( $line = fgets( $handle ) ) ) {
		$line = json_decode( $line, true );

		if ( isset( $line['table'] ) ) {
			$flush();
			$table   = str_replace( '`', '``', $line['table'] );
			$columns = '`' . implode( '`, `', $line['columns'] ) . '`';

			$db->query( "DROP TABLE IF EXISTS `{$table}`" );
			$db->query( $line['create'] );
			$head = "INSERT INTO `{$table}` ({$columns}) VALUES ";
			continue;
		}

		$values = array();

		foreach ( $line['row'] as $value ) {
			if ( null === $value ) {
				$values[] = 'NULL';
				continue;
			}

			$value = base64_decode( $value );

			if ( preg_match( '//u', $value ) ) {
				$values[] = "'" . $db->real_escape_string( $pairs ? replace_value( $value, $pairs ) : $value ) . "'";
			} else {
				$values[] = "X'" . bin2hex( $value ) . "'";
			}
		}

		$row = '(' . implode( ', ', $values ) . ')';

		if ( $size + strlen( $row ) > $limit ) {
			$flush();
		}

		$rows[] = $row;
		$size  += strlen( $row );
	}

	$flush();
	$db->commit();

	fclose( $handle );
	write_config( $input, $prefix );
	write_htaccess( $url );
}

function write_config( array $input, $prefix ) {
	$lines = array( '<?php' );

	foreach ( array( 'DB_NAME' => 'name', 'DB_USER' => 'user', 'DB_PASSWORD' => 'password', 'DB_HOST' => 'host' ) as $constant => $key ) {
		$lines[] = "define( '{$constant}', " . var_export( (string) $input[ $key ], true ) . ' );';
	}

	$lines[] = "define( 'DB_CHARSET', 'utf8mb4' );";
	$lines[] = "define( 'DB_COLLATE', '' );";

	foreach ( array( 'AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE' ) as $name ) {
		foreach ( array( 'KEY', 'SALT' ) as $kind ) {
			$lines[] = "define( '{$name}_{$kind}', '" . bin2hex( random_bytes( 32 ) ) . "' );";
		}
	}

	$lines[] = '$table_prefix = ' . var_export( $prefix, true ) . ';';
	$lines[] = "if ( ! defined( 'ABSPATH' ) ) {\n\tdefine( 'ABSPATH', __DIR__ . '/' );\n}";
	$lines[] = "require_once ABSPATH . 'wp-settings.php';";

	if ( false === file_put_contents( __DIR__ . '/wp-config.php', implode( "\n", $lines ) . "\n" ) ) {
		throw new RuntimeException( 'wp-config.php could not be written. Make this folder writable.' );
	}
}

/** Pretty links must point at this folder, not the old server's. */
function write_htaccess( $url ) {
	$base = rtrim( (string) parse_url( $url, PHP_URL_PATH ), '/' ) . '/';

	file_put_contents(
		__DIR__ . '/.htaccess',
		"# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteBase {$base}\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME} !-d\nRewriteRule . {$base}index.php [L]\n</IfModule>\n# END WordPress\n"
	);
}

// Never over a site that is already installed.
if ( file_exists( __DIR__ . '/wp-config.php' ) ) {
	exit( 'This folder already has a wp-config.php, so nothing was done.' );
}

$found = glob( __DIR__ . '/vuloreset-install-*/database.jsonl' );

if ( ! $found ) {
	exit( 'The database file is missing. Unzip the whole download into this folder.' );
}

$https = ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'];
$url   = ( $https ? 'https://' : 'http://' ) . $_SERVER['HTTP_HOST'] . rtrim( str_replace( '\\', '/', dirname( $_SERVER['SCRIPT_NAME'] ) ), '/' );
$error = '';
$done  = false;
$input = array(
	'host'     => 'localhost',
	'name'     => '',
	'user'     => '',
	'password' => '',
);

if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
	$input = array_merge( $input, array_map( 'strval', $_POST ) );

	try {
		install( $input, $found[0], $url );
		$done = true;

		unlink( $found[0] );
		is_file( dirname( $found[0] ) . '/.htaccess' ) && unlink( dirname( $found[0] ) . '/.htaccess' );
		rmdir( dirname( $found[0] ) );
		unlink( __FILE__ );
	} catch ( Throwable $failure ) {
		$error = $failure->getMessage();
	}
}
?>
<!DOCTYPE html>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Set up your site</title>
<style>body{font:15px system-ui,sans-serif;max-width:420px;margin:60px auto;padding:0 16px}label{display:block;margin:12px 0}input:not([type=checkbox]){display:block;width:100%;padding:8px;box-sizing:border-box}button{padding:10px 18px}.error{color:#b00}</style>
<?php if ( $done ) : ?>
	<h1>Your site is ready</h1>
	<p>Log in with the same username and password as before.</p>
	<p><a href="<?php echo h( $url ); ?>/">Open the site</a> · <a href="<?php echo h( $url ); ?>/wp-login.php">Log in</a></p>
<?php else : ?>
	<h1>Set up your site</h1>
	<p>Create an empty database, then fill in its details.</p>
	<p class="error"><?php echo h( $error ); ?></p>
	<form method="post">
		<label>Database host<input name="host" value="<?php echo h( $input['host'] ); ?>" required></label>
		<label>Database name<input name="name" value="<?php echo h( $input['name'] ); ?>" required></label>
		<label>Database user<input name="user" value="<?php echo h( $input['user'] ); ?>" required></label>
		<label>Database password<input name="password" type="password"></label>
		<label><input type="checkbox" name="overwrite" value="1"> Replace WordPress tables already in this database</label>
		<button>Install</button>
	</form>
<?php endif; ?>
