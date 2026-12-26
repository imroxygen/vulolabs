<?php
/**
 * Scheduler class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Schedule;

defined( 'ABSPATH' ) || exit;

/**
 * Starts a reset when it is due.
 *
 * The due time is kept by VuloReset, and WP-Cron only looks at it every five minutes. A reset puts
 * back the cron list of the saved copy, so a single event at the due time would not survive.
 */
class Scheduler {

	const HOOK  = 'vuloreset_check';
	const EVERY = 'vuloreset_five_minutes';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( self::HOOK, array( $this, 'check' ) );
		add_action( 'init', array( $this, 'ensure' ), 20 );
	}

	/**
	 * Adds the five-minute interval.
	 *
	 * @param array $schedules Schedules.
	 * @return array
	 */
	public static function intervals( $schedules ) {
		$schedules[ self::EVERY ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => 'VuloReset (5 minutes)',
		);

		return $schedules;
	}

	/**
	 * Keeps the check scheduled.
	 *
	 * @return void
	 */
	public function ensure() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::EVERY, self::HOOK );
		}
	}

	/**
	 * Removes the check.
	 *
	 * @return void
	 */
	public static function clear() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Continues a running job, or starts a due reset.
	 *
	 * @return void
	 */
	public function check() {
		$state = VuloReset()->store->read();

		if ( empty( $state['job'] ) ) {
			if ( empty( $state['next'] ) || time() < $state['next'] ) {
				return;
			}

			if ( true !== VuloReset()->runner->start( 'reset', 'schedule' ) ) {
				return;
			}
		}

		VuloReset()->runner->tick( 20 );
	}

	/**
	 * Stores when the next reset is due; 0 when there is none.
	 *
	 * @return void
	 */
	public function plan() {
		$settings = VuloReset()->settings->all();
		$active   = $settings['auto_reset'] && ! empty( VuloReset()->store->read()['snapshot'] );

		VuloReset()->store->update( array( 'next' => $active ? self::next_run( $settings, time() ) : 0 ) );
	}

	/**
	 * The first due time after a moment. Daily and weekly use the site's timezone.
	 *
	 * @param array $settings Settings.
	 * @param int   $from     Unix time.
	 * @return int
	 */
	public static function next_run( array $settings, $from ) {
		$hours = array(
			'hourly'    => 1,
			'six_hours' => 6,
			'custom'    => (int) $settings['custom_hours'],
		);

		if ( isset( $hours[ $settings['interval'] ] ) ) {
			return $from + $hours[ $settings['interval'] ] * HOUR_IN_SECONDS;
		}

		list( $hour, $minute ) = array_map( 'intval', explode( ':', $settings['time'] ) );

		$run = ( new \DateTimeImmutable( '@' . $from ) )->setTimezone( wp_timezone() )->setTime( $hour, $minute );

		while ( $run->getTimestamp() <= $from || ( 'weekly' === $settings['interval'] && (int) $run->format( 'w' ) !== (int) $settings['weekday'] ) ) {
			$run = $run->modify( '+1 day' )->setTime( $hour, $minute );
		}

		return $run->getTimestamp();
	}
}
