<?php
/**
 * Plugin Name: Fixture: writer
 * Description: Fixture plugin for the Plugin Conflict Finder tests. Test code only.
 * Version: 1.0.0
 *
 * @package Performant\ConflictFinder\Fixtures
 */

add_action(
	'init',
	static function () {
		// Armed only for requests that carry a test cookie. Without this, the wp-cron loopback a tester's request
		// spawns (no cookies, so it loads the saved set) would empty the saved list for real, and the specs would
		// see a write that no test request made (#138).
		if ( '1' === (string) get_option( 'perfconflict_fixture_writer' ) && isset( $_COOKIE[ 'perfconflict_' . COOKIEHASH ] ) ) {
			update_option( 'active_plugins', array() );
			update_option( 'template', 'twentytwentyfour' );
			update_option( 'stylesheet', 'twentytwentyfour' );
		}
	}
);
