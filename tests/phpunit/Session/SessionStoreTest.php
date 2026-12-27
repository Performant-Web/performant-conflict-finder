<?php
/**
 * Covers the server-side test record: its shape, expiry, the five-record limit and the autoload setting.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Session;

use Performant\ConflictFinder\Session\SessionStore;
use WP_UnitTestCase;

/**
 * Every test starts with no records, so the option is the only state these tests depend on.
 */
class SessionStoreTest extends WP_UnitTestCase {

	private const OPTION = 'perfconflict_sessions';

	public function set_up() {
		parent::set_up();
		SessionStore::delete_all();
	}

	public function tear_down() {
		SessionStore::delete_all();
		parent::tear_down();
	}

	private function record_for( int $user_id ): array {
		return array(
			'user_id' => $user_id,
			'blog_id' => 1,
			'kept'    => array( 'a/a.php' ),
		);
	}

	private function count_records(): int {
		return count( get_option( self::OPTION, array() ) );
	}

	public function test_create_then_get_returns_every_key_of_the_shape() {
		$token  = SessionStore::create( $this->record_for( 7 ) );
		$record = SessionStore::get( $token );

		$this->assertSame(
			array( 'token', 'user_id', 'blog_id', 'expires', 'kept', 'units', 'answers', 'step', 'step_key', 'off', 'off_network', 'history', 'mode', 'toggles' ),
			array_keys( $record )
		);
		$this->assertSame( 'search', $record['mode'] );
		$this->assertSame( array(), $record['toggles'] );
		$this->assertSame( $token, $record['token'] );
		$this->assertSame( 7, $record['user_id'] );
		$this->assertSame( 1, $record['blog_id'] );
		$this->assertSame( array( 'a/a.php' ), $record['kept'] );
		$this->assertSame( 0, $record['step'] );
		$this->assertSame( array(), $record['history'] );
	}

	public function test_token_is_32_hexadecimal_characters_and_step_key_is_16() {
		$token  = SessionStore::create( $this->record_for( 7 ) );
		$record = SessionStore::get( $token );

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', $token );
		$this->assertSame( 16, strlen( $record['step_key'] ) );
	}

	public function test_expires_is_one_hour_from_now() {
		$before = time();
		$token  = SessionStore::create( $this->record_for( 7 ) );
		$after  = time();

		$expires = SessionStore::get( $token )['expires'];
		$this->assertGreaterThanOrEqual( $before + HOUR_IN_SECONDS, $expires );
		$this->assertLessThanOrEqual( $after + HOUR_IN_SECONDS, $expires );
	}

	public function test_option_is_not_autoloaded() {
		SessionStore::create( $this->record_for( 7 ) );

		$this->assertArrayNotHasKey( self::OPTION, wp_load_alloptions( true ) );
	}

	public function test_get_returns_null_for_an_unknown_token() {
		$this->assertNull( SessionStore::get( str_repeat( 'a', 32 ) ) );
	}

	public function test_expired_record_is_null_and_purge_expired_removes_it() {
		$token = SessionStore::create( $this->record_for( 7 ) );
		SessionStore::update( $token, array( 'expires' => time() - 1 ) );

		$this->assertNull( SessionStore::get( $token ) );
		$this->assertSame( 1, SessionStore::purge_expired() );
		$this->assertSame( 0, $this->count_records() );
	}

	public function test_sixth_record_drops_the_one_with_the_smallest_expires() {
		$first = SessionStore::create( $this->record_for( 1 ) );
		// The first record ends soonest, so it is the one the limit removes.
		SessionStore::update( $first, array( 'expires' => time() + 60 ) );
		for ( $user = 2; $user <= 5; $user++ ) {
			SessionStore::create( $this->record_for( $user ) );
		}
		$this->assertSame( 5, $this->count_records() );

		SessionStore::create( $this->record_for( 6 ) );

		$this->assertSame( 5, $this->count_records() );
		$this->assertNull( SessionStore::get( $first ) );
		$this->assertNotNull( SessionStore::for_user( 6 ) );
	}

	public function test_second_create_for_the_same_user_leaves_one_record_for_that_user() {
		SessionStore::create( $this->record_for( 7 ) );
		$second = SessionStore::create( $this->record_for( 7 ) );

		$this->assertSame( 1, $this->count_records() );
		$this->assertSame( $second, SessionStore::for_user( 7 )['token'] );
	}

	public function test_for_user_returns_null_when_the_user_has_no_record() {
		SessionStore::create( $this->record_for( 7 ) );

		$this->assertNull( SessionStore::for_user( 8 ) );
	}

	public function test_update_changes_only_the_given_keys() {
		$token = SessionStore::create( $this->record_for( 7 ) );

		$changes = array(
			'step'    => 2,
			'answers' => array( 'broken' ),
		);
		$this->assertTrue( SessionStore::update( $token, $changes ) );

		$record = SessionStore::get( $token );
		$this->assertSame( 2, $record['step'] );
		$this->assertSame( array( 'broken' ), $record['answers'] );
		$this->assertSame( 7, $record['user_id'] );
		$this->assertSame( array( 'a/a.php' ), $record['kept'] );
	}

	public function test_update_returns_false_for_an_unknown_token() {
		$this->assertFalse( SessionStore::update( str_repeat( 'b', 32 ), array( 'step' => 1 ) ) );
	}

	public function test_delete_removes_one_record_and_delete_all_removes_the_option() {
		$token = SessionStore::create( $this->record_for( 7 ) );
		SessionStore::create( $this->record_for( 8 ) );

		SessionStore::delete( $token );
		$this->assertNull( SessionStore::get( $token ) );
		$this->assertSame( 1, $this->count_records() );

		SessionStore::delete_all();
		$this->assertFalse( get_option( self::OPTION ) );
	}

	public function test_get_with_the_option_loaded_runs_no_query_and_a_cold_get_runs_one() {
		global $wpdb;
		$token = SessionStore::create( $this->record_for( 7 ) );

		$before = $wpdb->num_queries;
		SessionStore::get( $token );
		$this->assertSame( 0, $wpdb->num_queries - $before );

		wp_cache_delete( self::OPTION, 'options' );
		$before = $wpdb->num_queries;
		SessionStore::get( $token );
		$this->assertSame( 1, $wpdb->num_queries - $before );
	}

	/**
	 * A record stored before v0.2 has no mode or toggles. It reads as a search, and nothing is rewritten.
	 */
	public function test_a_v01_record_without_mode_or_toggles_reads_as_search_and_is_not_rewritten() {
		$token = str_repeat( 'c', 32 );
		$v01   = array(
			'token'       => $token,
			'user_id'     => 7,
			'blog_id'     => 1,
			'expires'     => time() + HOUR_IN_SECONDS,
			'kept'        => array( 'a/a.php' ),
			'units'       => array(),
			'answers'     => array(),
			'step'        => 0,
			'step_key'    => str_repeat( 'd', 16 ),
			'off'         => array(),
			'off_network' => array(),
			'history'     => array(),
		);
		update_option( self::OPTION, array( $token => $v01 ), false );

		$record = SessionStore::get( $token );
		$this->assertSame( 'search', $record['mode'] );
		$this->assertSame( array(), $record['toggles'] );
		$this->assertSame( 'search', SessionStore::for_user( 7 )['mode'] );
		$this->assertSame( array( $token => $v01 ), get_option( self::OPTION ) );
	}

	public function test_add_toggle_keeps_the_last_100_numbered_from_2_to_101() {
		$token = SessionStore::create( $this->record_for( 7 ) );
		for ( $i = 1; $i <= 101; $i++ ) {
			$this->assertTrue( SessionStore::add_toggle( $token, "a/p{$i}.php", 'off', array( "a/p{$i}.php", 'b/q.php' ) ) );
		}
		$toggles = SessionStore::get( $token )['toggles'];

		$this->assertCount( 100, $toggles );
		$this->assertSame( range( 2, 101 ), array_column( $toggles, 'n' ) );
		$this->assertSame( 'a/p2.php', $toggles[0]['file'] );
		$this->assertSame( array( 'a/p101.php', 'b/q.php' ), $toggles[99]['moved'] );
	}

	public function test_add_toggle_refuses_a_bad_direction_an_expired_record_or_a_missing_token_and_writes_nothing() {
		$token = SessionStore::create( $this->record_for( 7 ) );
		$this->assertFalse( SessionStore::add_toggle( $token, 'a/a.php', 'maybe', array( 'a/a.php' ) ) );

		SessionStore::update( $token, array( 'expires' => time() - 1 ) );
		$before = get_option( self::OPTION );

		$this->assertFalse( SessionStore::add_toggle( $token, 'a/a.php', 'off', array( 'a/a.php' ) ) );
		$this->assertFalse( SessionStore::add_toggle( str_repeat( 'e', 32 ), 'a/a.php', 'off', array( 'a/a.php' ) ) );
		$this->assertSame( $before, get_option( self::OPTION ) );
	}

	public function test_update_refuses_a_mode_other_than_search_or_manual() {
		$token = SessionStore::create( $this->record_for( 7 ) );
		$this->assertTrue( SessionStore::update( $token, array( 'mode' => 'manual' ) ) );
		$this->assertTrue( SessionStore::update( $token, array( 'mode' => 'by hand' ) ) );

		$this->assertSame( 'manual', SessionStore::get( $token )['mode'] );
	}
}
