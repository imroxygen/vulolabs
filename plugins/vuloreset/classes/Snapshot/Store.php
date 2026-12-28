<?php
/**
 * State store class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Snapshot;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are sent as JSON and escaped by React.

// phpcs:disable WordPress.WP.AlternativeFunctions -- private state files; WP_Filesystem may be FTP-backed and cannot lock or rename atomically.

/**
 * Everything VuloReset remembers: owner, settings, saved copy and last result.
 *
 * It is a file and not an option, because a reset replaces the database. The file starts with a
 * PHP exit so that a web server can never print it.
 */
class Store {

	const GUARD = "<?php exit; ?>\n";

	// Closes a folder to web requests on Apache.
	const DENY = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";

	/**
	 * Data directory.
	 *
	 * @var string
	 */
	private $directory;

	/**
	 * Held lock.
	 *
	 * @var resource|null
	 */
	private $lock = null;

	/**
	 * Constructor.
	 *
	 * @param string $directory Data directory.
	 */
	public function __construct( $directory ) {
		$this->directory = untrailingslashit( $directory );
	}

	/**
	 * The data directory, created and closed to web requests.
	 *
	 * @return string
	 * @throws \RuntimeException If it cannot be created.
	 */
	public function directory() {
		if ( ! is_dir( $this->directory ) && ! wp_mkdir_p( $this->directory ) ) {
			throw new \RuntimeException( __( 'The folder for the saved copy could not be created. Check that wp-content is writable.', 'vuloreset' ) );
		}

		if ( ! file_exists( $this->directory . '/index.php' ) ) {
			file_put_contents( $this->directory . '/index.php', "<?php\n// Silence is golden.\n" );
			file_put_contents( $this->directory . '/.htaccess', self::DENY );
		}

		return $this->directory;
	}

	/**
	 * Reads the state.
	 *
	 * @return array
	 */
	public function read() {
		$file  = $this->directory . '/state.php';
		$state = null;

		clearstatcache( true, $file );

		if ( is_readable( $file ) ) {
			$state = json_decode( substr( (string) file_get_contents( $file ), strlen( self::GUARD ) ), true );
		}

		return is_array( $state ) ? $state : array();
	}

	/**
	 * Replaces the given top-level keys.
	 *
	 * @param array $changes Keys to replace.
	 * @return void
	 * @throws \RuntimeException If it cannot be written.
	 */
	public function update( array $changes ) {
		$file      = $this->directory() . '/state.php';
		$temporary = $file . '.' . bin2hex( random_bytes( 4 ) ) . '.php';
		$state     = array_merge( $this->read(), $changes );

		if ( false === file_put_contents( $temporary, self::GUARD . wp_json_encode( $state ) ) || ! rename( $temporary, $file ) ) {
			throw new \RuntimeException( __( 'VuloReset could not save its settings. Check the disk space and permissions.', 'vuloreset' ) );
		}
	}

	/**
	 * Takes the job lock without waiting.
	 *
	 * @return bool
	 */
	public function lock() {
		$handle = fopen( $this->directory() . '/job.lock', 'c' );

		if ( ! $handle || ! flock( $handle, LOCK_EX | LOCK_NB ) ) {
			return false;
		}

		$this->lock = $handle;

		return true;
	}

	/**
	 * Releases the job lock.
	 *
	 * @return void
	 */
	public function unlock() {
		if ( $this->lock ) {
			flock( $this->lock, LOCK_UN );
			fclose( $this->lock );
			$this->lock = null;
		}
	}
}
