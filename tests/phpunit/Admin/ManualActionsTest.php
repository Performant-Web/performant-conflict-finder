<?php
/**
 * Covers the manual-test handlers: who may act, start by hand, switch, toggle and the refusals.
 *
 * @package Performant\ConflictFinder
 */

// phpcs:disable WordPress.Security.NonceVerification, WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- A test posts its own requests and works on temporary files.

namespace Performant\ConflictFinder\Tests\Admin;

use Performant\ConflictFinder\Admin\ManualActions;
use Performant\ConflictFinder\Loader\LoaderInstaller;
use Performant\ConflictFinder\Session\Cookie;
use Performant\ConflictFinder\Session\SessionStore;
use Performant\ConflictFinder\Tests\Lab\PluginFixtures;
use WP_UnitTestCase;

/**
 * A redirect or a wp_die() is turned into an exception so the handler's exit is never reached.
 */
class ManualActionsTest extends WP_UnitTestCase {

	private const MARKER = 'perfconflict-fixture-marker/perfconflict-fixture-marker.php';
	private const BASE   = 'perfconflict-fixture-base/perfconflict-fixture-base.php';
	private const ADDON  = 'perfconflict-fixture-addon/perfconflict-fixture-addon.php';

	/**
	 * The administrator running the handlers.
	 *
	 * @var int
	 */
	private $admin;

	public function set_up() {
		parent::set_up();
		$this->wipe_loader();
		PluginFixtures::install( 'perfconflict-fixture-marker', 'perfconflict-fixture-base', 'perfconflict-fixture-addon' );
		PluginFixtures::activate( self::MARKER, self::BASE, self::ADDON, plugin_basename( PERFCONFLICT_FILE ) );
		delete_option( 'perfconflict_sessions' );
		delete_option( 'perfconflict_last_result' );
		delete_option( 'perfconflict_secret' );
		delete_option( 'update_plugins' );
		delete_site_transient( 'update_plugins' );
		mkdir( WPMU_PLUGIN_DIR );
		LoaderInstaller::install();

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $this->admin );
		}
		wp_set_current_user( $this->admin );
		$_POST    = array();
		$_REQUEST = array();
		add_filter( 'wp_redirect', array( $this, 'catch_redirect' ), 1000 );
		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
	}

	public function tear_down() {
		Cookie::use_sender( null );
		$_POST    = array();
		$_REQUEST = array();
		PluginFixtures::remove_all();
		$this->wipe_loader();
		delete_option( 'perfconflict_sessions' );
		parent::tear_down();
	}

	public function catch_redirect( $location ) {
		throw new \RuntimeException( 'redirect:' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test code.
	}

	public function die_handler() {
		return static function ( $message, $title, $args ) {
			$args = is_array( $args ) ? $args : array();
			throw new \RuntimeException( 'die:' . (int) ( $args['response'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test code.
		};
	}

	private function wipe_loader() {
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			foreach ( glob( WPMU_PLUGIN_DIR . '/*' ) as $file ) {
				unlink( $file );
			}
			rmdir( WPMU_PLUGIN_DIR );
		}
	}

	private function call_handler( string $action, array $post = array(), bool $nonce = true ): string {
		$_POST = $post;
		if ( $nonce ) {
			$_REQUEST['_wpnonce'] = wp_create_nonce( 'perfconflict_' . $action );
		}
		set_error_handler( static fn ( $no, $message ) => false !== strpos( $message, 'headers already sent' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Test code.
		try {
			call_user_func( array( ManualActions::class, 'handle_' . $action ) );
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		} finally {
			restore_error_handler();
		}
		return 'no exit';
	}

	private function notice( string $result ): string {
		$this->assertStringStartsWith( 'redirect:', $result );
		parse_str( (string) wp_parse_url( $result, PHP_URL_QUERY ), $query );
		return (string) $query['perfconflict_notice'];
	}

	private function session(): ?array {
		return SessionStore::for_user( $this->admin );
	}

	private function raw( string $option ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $option ) );
	}

	private function manual_session(): array {
		SessionStore::create(
			array(
				'user_id' => $this->admin,
				'blog_id' => get_current_blog_id(),
				'mode'    => 'manual',
				'kept'    => array( plugin_basename( PERFCONFLICT_FILE ) ),
			)
		);
		return $this->session();
	}

	private function toggle_post( array $session, string $file, string $to ): array {
		return array(
			'plugin'   => $file,
			'to'       => $to,
			'step_key' => $session['step_key'],
		);
	}

	public function test_nobody_but_a_tester_may_act() {
		foreach ( array( 'editor', 'subscriber', '' ) as $role ) {
			wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
			foreach ( array( 'manual', 'toggle' ) as $action ) {
				$this->assertSame( 'die:403', $this->call_handler( $action ), $role . ' ' . $action );
			}
		}
		$this->assertNull( get_option( 'perfconflict_sessions', null ) );
	}

	public function test_a_missing_nonce_is_refused() {
		$this->assertSame( 'die:403', $this->call_handler( 'manual', array(), false ) );
		$this->assertSame( 'die:403', $this->call_handler( 'toggle', array(), false ) );
		$this->assertNull( $this->session() );
	}

	public function test_a_site_administrator_who_is_not_a_super_admin_is_refused() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: on single site an administrator passes activate_plugins and may act.' );
		}
		$site_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $site_admin );
		foreach ( array( 'manual', 'toggle' ) as $action ) {
			$this->assertSame( 'die:403', $this->call_handler( $action ), $action );
		}
		$this->assertNull( get_option( 'perfconflict_sessions', null ) );
	}

	public function test_no_nopriv_hook_is_added() {
		ManualActions::register();
		$this->assertFalse( has_action( 'admin_post_nopriv_perfconflict_manual' ) );
		$this->assertFalse( has_action( 'admin_post_nopriv_perfconflict_toggle' ) );
		$this->assertNotFalse( has_action( 'admin_post_perfconflict_toggle' ) );
	}

	public function test_start_by_hand_has_everything_on() {
		update_option( 'perfconflict_last_result', array( 'type' => 'culprit' ) );
		$before = $this->raw( 'active_plugins' );

		$this->assertSame( 'started', $this->notice( $this->call_handler( 'manual' ) ) );
		$session = $this->session();
		$this->assertSame( 'manual', $session['mode'] );
		$this->assertSame( array(), $session['off'] );
		$this->assertSame( array(), $session['off_network'] );
		$this->assertContains( plugin_basename( PERFCONFLICT_FILE ), $session['kept'] );
		$this->assertFalse( get_option( 'perfconflict_last_result' ) );
		$this->assertSame( $before, $this->raw( 'active_plugins' ) );
	}

	public function test_start_by_hand_is_refused_while_an_update_is_pending() {
		set_site_transient( 'update_plugins', (object) array( 'response' => array( self::BASE => (object) array() ) ) );
		$this->assertSame( 'not_safe', $this->notice( $this->call_handler( 'manual' ) ) );
		$this->assertNull( $this->session() );
	}

	public function test_switch_keeps_the_search_state() {
		$token  = SessionStore::create(
			array(
				'user_id'     => $this->admin,
				'blog_id'     => get_current_blog_id(),
				'step'        => 2,
				'off'         => array( self::MARKER ),
				'off_network' => array(),
				'answers'     => array( 'broken', 'fixed' ),
				'history'     => array( array( 'step' => 0 ) ),
			)
		);
		$before = SessionStore::get( $token );

		$this->assertSame( 'switched', $this->notice( $this->call_handler( 'manual' ) ) );
		$after = SessionStore::get( $token );
		$this->assertSame( 'manual', $after['mode'] );
		$this->assertNotSame( $before['step_key'], $after['step_key'] );
		foreach ( array( 'off', 'off_network', 'history', 'kept', 'answers' ) as $key ) {
			$this->assertSame( $before[ $key ], $after[ $key ], $key );
		}
	}

	public function test_starting_again_in_a_manual_test_changes_nothing() {
		$before = $this->manual_session();
		$this->assertSame( 'started', $this->notice( $this->call_handler( 'manual' ) ) );
		$this->assertSame( $before, $this->session() );
	}

	public function test_turning_off_the_base_turns_off_the_addon_and_the_view_is_used_once() {
		$session = $this->manual_session();
		$post    = $this->toggle_post( $session, self::BASE, 'off' );
		$active  = $this->raw( 'active_plugins' );

		$this->assertSame( 'toggled', $this->notice( $this->call_handler( 'toggle', $post ) ) );
		$after = $this->session();
		$this->assertEqualsCanonicalizing( array( self::BASE, self::ADDON ), $after['off'] );
		$this->assertNotSame( $session['step_key'], $after['step_key'] );
		$this->assertSame( 'off', $after['toggles'][0]['to'] );
		$this->assertSame( array( self::ADDON ), $after['toggles'][0]['moved'] );

		$this->assertSame( 'old_view', $this->notice( $this->call_handler( 'toggle', $post ) ) );
		$this->assertSame( $after, $this->session() );
		$this->assertSame( $active, $this->raw( 'active_plugins' ) );
	}

	public function test_toggle_without_a_session_or_in_a_search_is_refused() {
		$this->assertSame( 'ended', $this->notice( $this->call_handler( 'toggle', array( 'plugin' => self::MARKER ) ) ) );

		$token   = SessionStore::create( array( 'user_id' => $this->admin ) );
		$session = SessionStore::get( $token );
		$this->assertSame( 'old_view', $this->notice( $this->call_handler( 'toggle', $this->toggle_post( $session, self::MARKER, 'off' ) ) ) );
		$this->assertSame( $session, SessionStore::get( $token ) );
	}

	public function test_refusals_change_nothing() {
		$session = $this->manual_session();
		$own     = plugin_basename( PERFCONFLICT_FILE );
		$cases   = array(
			'unknown_plugin' => array( 'not-active/not-active.php', 'off' ),
			'kept_on'        => array( $own, 'off' ),
			'unchanged'      => array( self::MARKER, 'on' ),
			'bad direction'  => array( self::MARKER, 'sideways' ),
		);
		foreach ( $cases as $name => $case ) {
			$result = $this->notice( $this->call_handler( 'toggle', $this->toggle_post( $session, $case[0], $case[1] ) ) );
			$this->assertSame( 'bad direction' === $name ? 'unknown_plugin' : $name, $result, $name );
			$this->assertSame( $session, $this->session(), $name );
		}

		$post            = $this->toggle_post( $session, '', 'off' );
		$post['off']     = array( self::MARKER );
		$post['plugins'] = array( self::MARKER );
		$this->assertSame( 'unknown_plugin', $this->notice( $this->call_handler( 'toggle', $post ) ) );
		$this->assertSame( $session, $this->session() );
	}

	public function test_a_posted_list_is_ignored() {
		$session         = $this->manual_session();
		$post            = $this->toggle_post( $session, self::MARKER, 'off' );
		$post['off']     = array( self::BASE, self::ADDON );
		$post['plugins'] = array( self::BASE );
		$this->call_handler( 'toggle', $post );
		$this->assertSame( array( self::MARKER ), $this->session()['off'] );
	}

	private function mark_post( array $session ): array {
		return array( 'step_key' => $session['step_key'] );
	}

	private function turn_off( array $files ): array {
		$session = $this->manual_session();
		foreach ( $files as $file ) {
			$session = $this->session();
			$this->assertSame( 'toggled', $this->notice( $this->call_handler( 'toggle', $this->toggle_post( $session, $file, 'off' ) ) ) );
		}
		return $this->session();
	}

	public function test_fixed_with_one_plugin_off_stores_manual_one_and_ends_the_test() {
		$session = $this->turn_off( array( self::MARKER ) );
		$this->assertSame( 'result', $this->notice( $this->call_handler( 'mark', $this->mark_post( $session ) ) ) );
		$record = get_option( 'perfconflict_last_result' );
		$this->assertSame( 'manual_one', $record['type'] );
		$this->assertSame( 'manual', $record['mode'] );
		$this->assertSame( self::MARKER, $record['plugins'][0]['file'] );
		$this->assertNull( $this->session() );
	}

	public function test_fixed_with_several_off_keeps_the_test_and_rotates_the_key() {
		$session = $this->turn_off( array( self::BASE ) ); // The add-on moves with the base.
		$this->assertSame( 'marked', $this->notice( $this->call_handler( 'mark', $this->mark_post( $session ) ) ) );
		$this->assertSame( 'manual_many', get_option( 'perfconflict_last_result' )['type'] );
		$after = $this->session();
		$this->assertNotNull( $after );
		$this->assertNotSame( $session['step_key'], $after['step_key'] );
	}

	public function test_fixed_with_none_off_keeps_the_test() {
		$session = $this->manual_session();
		$this->assertSame( 'marked', $this->notice( $this->call_handler( 'mark', $this->mark_post( $session ) ) ) );
		$this->assertSame( 'manual_none', get_option( 'perfconflict_last_result' )['type'] );
		$this->assertNotNull( $this->session() );
	}

	public function test_mark_is_refused_for_the_wrong_people_and_requests_and_changes_nothing() {
		$session = $this->manual_session();
		foreach ( array( 'editor', 'subscriber' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertSame( 'die:403', $this->call_handler( 'mark', $this->mark_post( $session ) ), $role );
		}
		wp_set_current_user( $this->admin );
		$this->assertSame( 'die:403', $this->call_handler( 'mark', $this->mark_post( $session ), false ) );
		$this->assertSame( 'old_view', $this->notice( $this->call_handler( 'mark', array( 'step_key' => 'stale' ) ) ) );
		$this->assertSame( $session, $this->session() );
		$this->assertFalse( get_option( 'perfconflict_last_result' ) );
	}

	public function test_mark_on_a_search_or_without_a_test_changes_nothing() {
		$this->assertSame( 'ended', $this->notice( $this->call_handler( 'mark', array( 'step_key' => 'x' ) ) ) );
		$token   = SessionStore::create( array( 'user_id' => $this->admin ) );
		$session = SessionStore::get( $token );
		$this->assertSame( 'old_view', $this->notice( $this->call_handler( 'mark', $this->mark_post( $session ) ) ) );
		$this->assertSame( $session, SessionStore::get( $token ) );
		$this->assertFalse( get_option( 'perfconflict_last_result' ) );
	}
}
