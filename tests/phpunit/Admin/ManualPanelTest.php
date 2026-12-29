<?php
/**
 * Covers the by-hand panel: the list, the empty state, the notices and the query budget.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Admin;

use Performant\ConflictFinder\Admin\ManualPanel;
use Performant\ConflictFinder\Admin\Screen;
use Performant\ConflictFinder\Session\SessionStore;
use Performant\ConflictFinder\Tests\Lab\PluginFixtures;
use WP_UnitTestCase;

/**
 * The panel's output is captured and checked.
 */
class ManualPanelTest extends WP_UnitTestCase {

	private const MARKER = 'perfconflict-fixture-marker/perfconflict-fixture-marker.php';
	private const ADDON  = 'perfconflict-fixture-addon/perfconflict-fixture-addon.php';
	private const BASE   = 'perfconflict-fixture-base/perfconflict-fixture-base.php';

	/**
	 * The administrator.
	 *
	 * @var int
	 */
	private $admin;

	public function set_up() {
		parent::set_up();
		PluginFixtures::install( 'perfconflict-fixture-marker', 'perfconflict-fixture-base', 'perfconflict-fixture-addon' );
		PluginFixtures::activate( self::MARKER, self::BASE, plugin_basename( PERFCONFLICT_FILE ) );
		delete_option( 'perfconflict_sessions' );
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		if ( is_multisite() ) {
			grant_super_admin( $this->admin );
		}
		wp_set_current_user( $this->admin );
	}

	public function tear_down() {
		unset( $_GET['perfconflict_notice'] );
		delete_option( 'perfconflict_sessions' );
		PluginFixtures::remove_all();
		parent::tear_down();
	}

	private function session( array $extra = array() ): array {
		SessionStore::create(
			array_merge(
				array(
					'user_id' => $this->admin,
					'blog_id' => get_current_blog_id(),
					'mode'    => 'manual',
					'kept'    => array( plugin_basename( PERFCONFLICT_FILE ) ),
				),
				$extra
			)
		);
		return (array) SessionStore::for_user( $this->admin );
	}

	private function panel( array $session ): string {
		ob_start();
		ManualPanel::render( $session );
		return (string) ob_get_clean();
	}

	public function test_lists_every_plugin_by_name_with_the_right_buttons(): void {
		$session = $this->session( array( 'off' => array( self::MARKER ) ) );
		$html    = $this->panel( $session );

		$this->assertStringContainsString( 'Testing by hand: 2 of 3 plugins on', $html );
		$this->assertSame( 2, substr_count( $html, 'value="perfconflict_toggle"' ), 'no form for our own plugin' );
		$this->assertSame( 1, substr_count( $html, 'name="to" value="on"' ) );
		$this->assertSame( 1, substr_count( $html, 'name="to" value="off"' ) );
		$this->assertSame( 1, substr_count( $html, 'Kept on' ) );
		$this->assertLessThan( strpos( $html, 'Performant Conflict Finder' ), strpos( $html, 'Fixture: base' ) );
		$this->assertLessThan( strpos( $html, 'Fixture: marker' ), strpos( $html, 'Fixture: base' ) );
	}

	public function test_a_kept_plugin_shows_kept_on_and_no_form(): void {
		PluginFixtures::activate( self::MARKER, self::BASE, self::ADDON, plugin_basename( PERFCONFLICT_FILE ) );
		$html = $this->panel( $this->session( array( 'kept' => array( plugin_basename( PERFCONFLICT_FILE ), self::BASE ) ) ) );

		$this->assertSame( 2, substr_count( $html, 'Kept on' ) );
		$this->assertSame( 2, substr_count( $html, 'value="perfconflict_toggle"' ), 'marker and addon only' );
		$this->assertStringNotContainsString( 'value="' . self::BASE . '"', $html );
	}

	public function test_an_on_plugin_gets_turn_off_with_its_name_for_screen_readers(): void {
		$html = $this->panel( $this->session( array( 'kept' => array( plugin_basename( PERFCONFLICT_FILE ) ) ) ) );
		$this->assertStringContainsString( 'name="to" value="off"', $html );
		$this->assertMatchesRegularExpression( '/Turn off<span class="screen-reader-text"> Fixture: marker/', $html );
	}

	public function test_a_missing_file_is_left_out_and_nothing_is_stored(): void {
		$session = $this->session( array( 'off' => array( self::MARKER, 'gone/gone.php' ) ) );
		$before  = get_option( 'perfconflict_sessions' );
		$html    = $this->panel( $session );

		$this->assertStringNotContainsString( 'gone', $html );
		$this->assertStringContainsString( 'Testing by hand: 2 of 3 plugins on', $html );
		$this->assertSame( $before, get_option( 'perfconflict_sessions' ) );
	}

	public function test_with_one_optional_plugin_it_says_there_is_nothing_to_turn_off(): void {
		PluginFixtures::activate( self::MARKER, plugin_basename( PERFCONFLICT_FILE ) );
		$html = $this->panel( $this->session() );

		$this->assertStringContainsString( 'There is nothing to turn off by hand.', $html );
		$this->assertStringContainsString( 'End test', $html );
		$this->assertStringNotContainsString( 'perfconflict_toggle', $html );
	}

	public function test_the_toggled_notice_names_the_newest_entry_and_what_moved(): void {
		$session = $this->session();
		SessionStore::add_toggle( $session['token'], self::BASE, 'on', array() );
		SessionStore::add_toggle( $session['token'], self::BASE, 'off', array( self::MARKER ) );
		$text = ManualPanel::notice_text( 'toggled', SessionStore::for_user( $this->admin ) );

		$this->assertSame( 'Turned off: Fixture: base. Also off: Fixture: marker.', $text );
		SessionStore::add_toggle( $session['token'], self::MARKER, 'on', array() );
		$this->assertSame( 'Turned on: Fixture: marker.', ManualPanel::notice_text( 'toggled', SessionStore::for_user( $this->admin ) ) );
	}

	public function test_the_screen_shows_the_panel_and_the_notice_for_a_manual_test(): void {
		$_GET['perfconflict_notice'] = 'old_view';
		$this->session();
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Testing by hand', $html );
		$this->assertStringContainsString( 'That button was from an earlier view of the list, so it was not used.', $html );
		$this->assertStringNotContainsString( 'Still broken', $html );
	}

	public function test_the_panel_makes_the_same_queries_with_many_plugins_and_at_most_15(): void {
		global $wpdb;
		$session = $this->session();
		$this->panel( $session ); // Warm caches.

		$before = $wpdb->num_queries;
		$this->panel( $session );
		$few = $wpdb->num_queries - $before;

		PluginFixtures::activate( self::MARKER, self::BASE, plugin_basename( PERFCONFLICT_FILE ), ...PluginFixtures::generate( 150 ) );
		$this->panel( $session );
		$before = $wpdb->num_queries;
		$this->panel( $session );
		$many = $wpdb->num_queries - $before;

		$this->assertSame( $few, $many );
		$this->assertLessThanOrEqual( 15, $many );
	}
}
