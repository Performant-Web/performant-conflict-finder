<?php
/**
 * The server-side record of each test: who runs it, which plugins are suspects, the step and the answers.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Session;

/**
 * All records live in one option, not autoloaded, keyed by token. The loader reads the same option
 * without these classes, so the record shape below is the contract (SPEC §9, component 5).
 */
final class SessionStore {

	private const OPTION      = 'perfconflict_sessions';
	private const MAX_RECORDS = 5;
	private const MAX_TOGGLES = 100;
	private const MODES       = array( 'search', 'manual' );

	/**
	 * Start a record for a user. The user's earlier record is replaced: one test per user.
	 *
	 * @param array<string, mixed> $record Any of the shape's keys; token, expires and step_key are set here.
	 * @return string The new token (32 lowercase hexadecimal characters).
	 */
	public static function create( array $record ): string {
		self::purge_expired();
		$sessions = self::all();
		$user_id  = (int) ( $record['user_id'] ?? 0 );

		foreach ( $sessions as $token => $session ) {
			if ( (int) $session['user_id'] === $user_id ) {
				unset( $sessions[ $token ] );
			}
		}

		$token              = bin2hex( random_bytes( 16 ) );
		$new                = array_merge( self::shape(), array_intersect_key( $record, self::shape() ) );
		$new['token']       = $token;
		$new['expires']     = time() + HOUR_IN_SECONDS;
		$new['step_key']    = bin2hex( random_bytes( 8 ) );
		$sessions[ $token ] = $new;

		$excess = count( $sessions ) - self::MAX_RECORDS;
		for ( $i = 0; $i < $excess; $i++ ) {
			$sessions = self::without( $sessions, self::soonest_to_end( $sessions ) );
		}

		self::save( $sessions );
		return $token;
	}

	/**
	 * The record for a token, or null when it is missing or has expired.
	 *
	 * @param string $token The token.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $token ): ?array {
		$session = self::all()[ $token ] ?? null;
		return is_array( $session ) && self::is_live( $session ) ? self::with_shape( $session ) : null;
	}

	/**
	 * The live record of a user, or null when there is none.
	 *
	 * @param int $user_id The tester's user id.
	 * @return array<string, mixed>|null
	 */
	public static function for_user( int $user_id ): ?array {
		foreach ( self::all() as $session ) {
			if ( (int) $session['user_id'] === $user_id && self::is_live( $session ) ) {
				return self::with_shape( $session );
			}
		}
		return null;
	}

	/**
	 * Change the given keys of a record; the others stay as they are.
	 *
	 * @param string               $token   The token.
	 * @param array<string, mixed> $changes Keys from the shape. The token cannot be changed.
	 * @return bool False when there is no such record.
	 */
	public static function update( string $token, array $changes ): bool {
		$sessions = self::all();
		if ( ! isset( $sessions[ $token ] ) ) {
			return false;
		}

		unset( $changes['token'] );
		if ( isset( $changes['mode'] ) && ! in_array( $changes['mode'], self::MODES, true ) ) {
			unset( $changes['mode'] );
		}
		$sessions[ $token ] = array_merge( $sessions[ $token ], array_intersect_key( $changes, self::shape() ) );
		self::save( $sessions );
		return true;
	}

	/**
	 * Append one manual toggle to a live record. Keeps the newest MAX_TOGGLES; the running number n tells the
	 * report that earlier toggles were dropped (the first kept entry then has n above 1).
	 *
	 * @param string   $token The token.
	 * @param string   $file  The plugin file toggled.
	 * @param string   $to    'on' or 'off'.
	 * @param string[] $moved Every plugin file that moved with it (SPEC F7).
	 * @return bool False when the record is missing or expired, or the direction is not on or off.
	 */
	public static function add_toggle( string $token, string $file, string $to, array $moved ): bool {
		$sessions = self::all();
		if ( ! isset( $sessions[ $token ] ) || ! self::is_live( $sessions[ $token ] ) || ! in_array( $to, array( 'on', 'off' ), true ) ) {
			return false;
		}

		$toggles = self::with_shape( $sessions[ $token ] )['toggles'];
		$last    = $toggles ? end( $toggles ) : null;
		$number  = $last ? (int) $last['n'] + 1 : 1;

		$toggles[] = array(
			'n'     => $number,
			'file'  => $file,
			'to'    => $to,
			'moved' => array_values( $moved ),
			'time'  => time(),
		);

		$sessions[ $token ]['toggles'] = array_slice( $toggles, -self::MAX_TOGGLES );
		self::save( $sessions );
		return true;
	}

	/**
	 * Remove one record.
	 *
	 * @param string $token The token.
	 */
	public static function delete( string $token ): void {
		$sessions = self::all();
		if ( isset( $sessions[ $token ] ) ) {
			self::save( self::without( $sessions, $token ) );
		}
	}

	/**
	 * Remove every record by deleting the option.
	 */
	public static function delete_all(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Remove the records whose time is up.
	 *
	 * @return int How many were removed.
	 */
	public static function purge_expired(): int {
		$sessions = self::all();
		$live     = array_filter( $sessions, array( self::class, 'is_live' ) );
		$removed  = count( $sessions ) - count( $live );

		if ( $removed > 0 ) {
			self::save( $live );
		}
		return $removed;
	}

	/**
	 * Every record, keyed by token. Empty when the option is missing.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function all(): array {
		$sessions = get_option( self::OPTION, array() );
		return is_array( $sessions ) ? $sessions : array();
	}

	/**
	 * Write the records. Never autoloaded, so ordinary page loads do not read them.
	 *
	 * @param array<string, array<string, mixed>> $sessions The records, keyed by token.
	 */
	private static function save( array $sessions ): void {
		update_option( self::OPTION, $sessions, false );
	}

	/**
	 * The token of the record that ends first. On a tie the one added first goes, so the order is stable.
	 *
	 * @param array<string, array<string, mixed>> $sessions The records.
	 * @return string
	 */
	private static function soonest_to_end( array $sessions ): string {
		$soonest = null;
		foreach ( $sessions as $token => $session ) {
			if ( null === $soonest || (int) $session['expires'] < (int) $sessions[ $soonest ]['expires'] ) {
				$soonest = $token;
			}
		}
		return (string) $soonest;
	}

	/**
	 * The records without one token.
	 *
	 * @param array<string, array<string, mixed>> $sessions The records.
	 * @param string                              $token    The token to drop.
	 * @return array<string, array<string, mixed>>
	 */
	private static function without( array $sessions, string $token ): array {
		unset( $sessions[ $token ] );
		return $sessions;
	}

	/**
	 * Whether a record is still within its hour.
	 *
	 * @param array<string, mixed> $session One record.
	 * @return bool
	 */
	private static function is_live( array $session ): bool {
		return (int) $session['expires'] > time();
	}

	/**
	 * Every key of a record, with its starting value. Keys not listed here are dropped on create().
	 *
	 * @return array<string, mixed>
	 */
	private static function shape(): array {
		return array(
			'token'       => '',
			'user_id'     => 0,
			'blog_id'     => 0,
			'expires'     => 0,
			'kept'        => array(),
			'units'       => array(),
			'answers'     => array(),
			'step'        => 0,
			'step_key'    => '',
			'off'         => array(),
			'off_network' => array(),
			'history'     => array(),
			'mode'        => 'search',
			'toggles'     => array(),
		);
	}

	/**
	 * A stored record with the keys it may lack (a v0.1 record has no mode or toggles). Nothing is written back.
	 *
	 * @param array<string, mixed> $session One stored record.
	 * @return array<string, mixed>
	 */
	private static function with_shape( array $session ): array {
		return array_merge( self::shape(), $session );
	}
}
