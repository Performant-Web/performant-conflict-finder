<?php
/**
 * The admin-post handlers of the manual test: start by hand, switch from the search, turn one plugin off or on.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Admin;

use Performant\ConflictFinder\Checks\Preflight;
use Performant\ConflictFinder\Manual\ManualSet;
use Performant\ConflictFinder\Plugins\Dependencies;
use Performant\ConflictFinder\Plugins\Inventory;
use Performant\ConflictFinder\Report\ManualNote;
use Performant\ConflictFinder\Session\Cookie;
use Performant\ConflictFinder\Session\SessionStore;

/**
 * Same checks as Actions: who may act, then the nonce. The browser sends one plugin file and a direction,
 * never a list (SPEC §6.5). Nothing here writes the saved list of active plugins (SPEC §6.1).
 */
final class ManualActions {

	private const ACTIONS = array( 'manual', 'toggle', 'mark' );

	/**
	 * Add the handlers. Never the nopriv hooks.
	 */
	public static function register(): void {
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_perfconflict_' . $action, array( self::class, 'handle_' . $action ) );
		}
	}

	/**
	 * Start a manual test, or switch the live search to manual.
	 */
	public static function handle_manual(): void {
		Actions::authorize( 'manual' );
		Preflight::end_tests_if_stale();
		$session = SessionStore::for_user( get_current_user_id() );

		if ( null !== $session ) {
			if ( 'search' === $session['mode'] ) {
				// Whatever is off in the current step stays off (SPEC F7).
				SessionStore::update(
					$session['token'],
					array(
						'mode'     => 'manual',
						'step_key' => bin2hex( random_bytes( 8 ) ),
					)
				);
				Actions::finish( 'switched' );
			}
			Actions::finish( 'started' );
		}

		if ( array() !== Preflight::reasons() ) {
			Actions::finish( 'not_safe' );
		}

		$plan = Dependencies::plan( Inventory::active(), array() );
		delete_option( 'perfconflict_last_result' ); // Kept only until the next test starts (SPEC F5, F8).
		add_option( 'perfconflict_secret', bin2hex( random_bytes( 32 ) ), '', false );

		$user_id = get_current_user_id();
		$blog_id = get_current_blog_id();
		$token   = SessionStore::create(
			array(
				'user_id'     => $user_id,
				'blog_id'     => $blog_id,
				'kept'        => $plan['kept'],
				'units'       => $plan['units'],
				'off'         => array(),
				'off_network' => array(),
				'mode'        => 'manual',
			)
		);
		$stored  = SessionStore::get( $token );
		$expires = (int) ( $stored['expires'] ?? time() + HOUR_IN_SECONDS );
		Cookie::set( Cookie::issue( $token, $user_id, $blog_id, $expires ), $expires );
		Actions::finish( 'started' );
	}

	/**
	 * Turn one plugin, with the plugins tied to it, off or on.
	 */
	public static function handle_toggle(): void {
		Actions::authorize( 'toggle' );
		Preflight::end_tests_if_stale();
		$session = SessionStore::for_user( get_current_user_id() );
		if ( null === $session ) {
			Actions::finish( 'ended' );
		}

		$step_key = isset( $_POST['step_key'] ) ? sanitize_text_field( wp_unslash( $_POST['step_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		if ( 'manual' !== $session['mode'] || ! hash_equals( (string) $session['step_key'], $step_key ) ) {
			Actions::finish( 'old_view' ); // Another tab already used this view (SPEC F7).
		}

		$file = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		$to   = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		if ( '' === $file || ! in_array( $to, array( 'on', 'off' ), true ) ) {
			Actions::finish( 'unknown_plugin' );
		}

		$inventory = Inventory::active();
		$current   = ManualSet::prune( $inventory, array_merge( $session['off'], $session['off_network'] ) );
		$result    = ManualSet::toggle( $inventory, $session['kept'], $current['off'], $file, $to );
		if ( '' !== $result['error'] ) {
			$codes = array(
				'unknown' => 'unknown_plugin',
				'kept'    => 'kept_on',
			);
			Actions::finish( $codes[ $result['error'] ] ?? $result['error'] );
		}

		SessionStore::update(
			$session['token'],
			array_merge(
				Actions::off_fields( $result['off'], $inventory ),
				array( 'step_key' => bin2hex( random_bytes( 8 ) ) )
			)
		);
		SessionStore::add_toggle( $session['token'], $file, $to, $result['moved'] );
		Actions::finish( 'toggled' );
	}

	/**
	 * "Fixed" in a manual test: store the result. One plugin off ends the test; otherwise it stays on.
	 */
	public static function handle_mark(): void {
		Actions::authorize( 'mark' );
		Preflight::end_tests_if_stale();
		$session = SessionStore::for_user( get_current_user_id() );
		if ( null === $session ) {
			Actions::finish( 'ended' );
		}

		$step_key = isset( $_POST['step_key'] ) ? sanitize_text_field( wp_unslash( $_POST['step_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in authorize().
		if ( 'manual' !== $session['mode'] || ! hash_equals( (string) $session['step_key'], $step_key ) ) {
			Actions::finish( 'old_view' );
		}

		$inventory = Inventory::active();
		$current   = ManualSet::prune( $inventory, array_merge( $session['off'], $session['off_network'] ) );
		$record    = ManualNote::record( array_merge( $session, Actions::off_fields( $current['off'], $inventory ) ), $inventory );
		update_option( 'perfconflict_last_result', $record, false );

		if ( 'manual_one' === $record['type'] ) {
			Actions::end_session( $session['token'] );
			Actions::finish( 'result' );
		}
		SessionStore::update( $session['token'], array( 'step_key' => bin2hex( random_bytes( 8 ) ) ) );
		Actions::finish( 'marked' );
	}
}
