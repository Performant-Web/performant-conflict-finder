<?php
/**
 * Covers the by-hand result: record, summary, note and fatal hint (SPEC F8, §12).
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Report;

use Performant\ConflictFinder\Report\ManualNote;
use PHPUnit\Framework\TestCase;

/**
 * The note must never hold an email, a path, a URL past the host, or an option value.
 */
class ManualNoteTest extends TestCase {

	/**
	 * Active plugins Alpha, Beta and Gamma.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function inventory(): array {
		$plugin = static fn ( string $name, string $version ): array => array(
			'name'     => $name,
			'version'  => $version,
			'requires' => array(),
			'network'  => false,
			'self'     => false,
		);
		return array(
			'a/a.php' => $plugin( 'Alpha', '1.0' ),
			'b/b.php' => $plugin( 'Beta', '2.1' ),
			'c/c.php' => $plugin( 'Gamma', '1.0' ),
		);
	}

	/**
	 * A fixed environment.
	 *
	 * @return array<string, mixed>
	 */
	private function environment(): array {
		return array(
			'site'      => 'http://example.org',
			'wp'        => '6.9',
			'php'       => '8.3',
			'plugin'    => '0.2.0',
			'multisite' => false,
		);
	}

	/**
	 * A toggle entry.
	 *
	 * @param int      $n     Running number.
	 * @param string   $file  Plugin file.
	 * @param string   $to    on or off.
	 * @param string[] $moved Plugins that moved too.
	 * @return array<string, mixed>
	 */
	private function toggle( int $n, string $file, string $to, array $moved = array() ): array {
		return array(
			'n'     => $n,
			'file'  => $file,
			'to'    => $to,
			'moved' => $moved,
			'time'  => 1,
		);
	}

	public function test_one_plugin_off_is_named_with_its_version(): void {
		$record = ManualNote::record( array( 'off' => array( 'b/b.php' ) ), $this->inventory() );
		$this->assertSame( 'manual_one', $record['type'] );
		$this->assertSame( 'manual', $record['mode'] );
		$this->assertSame(
			'With this plugin off the problem was fixed: Beta 2.1. You found it by hand. Nothing was changed on the site.',
			ManualNote::summary( $record )
		);
	}

	public function test_two_off_name_none_in_the_summary_but_list_them_sorted(): void {
		$record = ManualNote::record(
			array(
				'off'         => array( 'c/c.php' ),
				'off_network' => array( 'a/a.php' ),
			),
			$this->inventory()
		);
		$this->assertSame( 'manual_many', $record['type'] );
		$this->assertSame( array( 'a/a.php', 'c/c.php' ), array_column( $record['plugins'], 'file' ) );
		$this->assertSame(
			'The problem was fixed with these plugins off: Alpha 1.0, Gamma 1.0. The cause is one of them, or a combination, so no single plugin is named.',
			ManualNote::summary( $record )
		);
	}

	public function test_none_off_says_no_plugin_can_be_named(): void {
		$record = ManualNote::record( array( 'off' => array() ), $this->inventory() );
		$this->assertSame( 'manual_none', $record['type'] );
		$this->assertSame( 'The problem is gone with every plugin on, so no plugin can be named.', ManualNote::summary( $record ) );
	}

	public function test_a_record_of_another_type_gives_no_summary(): void {
		$this->assertSame( '', ManualNote::summary( array( 'type' => 'culprit' ) ) );
	}

	public function test_toggles_are_ordered_by_n(): void {
		$record = ManualNote::record(
			array(
				'off'     => array(),
				'toggles' => array( $this->toggle( 2, 'a/a.php', 'on' ), $this->toggle( 1, 'a/a.php', 'off' ) ),
			),
			$this->inventory()
		);
		$this->assertSame( array( 1, 2 ), array_column( $record['toggles'], 'n' ) );
	}

	public function test_note_lists_toggles_with_moved_plugins(): void {
		$record = ManualNote::record(
			array(
				'off'     => array( 'a/a.php', 'b/b.php' ),
				'toggles' => array( $this->toggle( 1, 'a/a.php', 'off', array( 'b/b.php' ) ), $this->toggle( 2, 'c/c.php', 'on' ) ),
			),
			$this->inventory()
		);
		$note   = ManualNote::text( $record, $this->environment() );
		$this->assertStringContainsString( "Toggles (by hand):\n1. Turned off Alpha (also: Beta)\n2. Turned on c\n", $note );
		$this->assertStringNotContainsString( 'Earlier toggles omitted.', $note );
		$this->assertStringContainsString( 'WordPress 6.9, PHP 8.3, Performant Plugin Conflict Finder 0.2.0', $note );
	}

	public function test_note_says_earlier_toggles_were_omitted(): void {
		$toggles = array();
		for ( $n = 101; $n >= 2; $n-- ) {
			$toggles[] = $this->toggle( $n, 'a/a.php', 0 === $n % 2 ? 'on' : 'off' );
		}
		$record = ManualNote::record( array( 'toggles' => $toggles ), $this->inventory() );
		$lines  = explode( "\n", ManualNote::text( $record, $this->environment() ) );
		$start  = array_search( 'Toggles (by hand):', $lines, true );
		$this->assertSame( 'Earlier toggles omitted.', $lines[ $start + 1 ] );
		$this->assertStringStartsWith( '2. ', $lines[ $start + 2 ] );
		$this->assertStringStartsWith( '101. ', $lines[ $start + 101 ] );
	}

	public function test_note_holds_no_email_path_url_past_host_or_option_value(): void {
		$inventory                       = $this->inventory();
		$inventory['a/a.php']['name']    = 'Alpha me@example.com https://example.com/secret?x=1';
		$inventory['a/a.php']['version'] = '1.0 http://evil.test/p';
		$record                          = ManualNote::record(
			array(
				'off'     => array( 'a/a.php' ),
				'toggles' => array( $this->toggle( 1, 'a/a.php', 'off' ) ),
			),
			$inventory
		);
		update_option( 'perfconflict_secret', 'SECRET-VALUE-123' );
		$note = ManualNote::text( $record, $this->environment() );
		delete_option( 'perfconflict_secret' );

		$this->assertStringNotContainsString( '@', $note );
		$this->assertStringNotContainsString( 'secret?x', $note );
		$this->assertStringNotContainsString( 'evil.test', $note );
		$this->assertStringContainsString( '[email]', $note );
		$this->assertMatchesRegularExpression( '#^Site: https?://[^/\s]+$#m', $note );
		$this->assertStringNotContainsString( 'wp-content', $note );
		$this->assertStringNotContainsString( 'SECRET-VALUE-123', $note );
		$this->assertStringNotContainsString( '.php', $note );
	}

	public function test_fatal_hint_names_the_latest_on_entry(): void {
		$record = array(
			'type'    => 'fatal',
			'mode'    => 'manual',
			'toggles' => array(
				$this->toggle( 3, 'c/c.php', 'off' ),
				$this->toggle( 2, 'b/b.php', 'on' ),
				$this->toggle( 1, 'a/a.php', 'on' ),
			),
		);
		$this->assertSame( 'The last plugin you turned on was b. This is a hint, not a finding.', ManualNote::fatal_hint( $record ) );
	}

	public function test_fatal_hint_is_empty_without_mode_or_an_on_entry(): void {
		$toggles = array( $this->toggle( 1, 'a/a.php', 'on' ) );
		$this->assertSame( '', ManualNote::fatal_hint( array( 'toggles' => $toggles ) ) );
		$this->assertSame(
			'',
			ManualNote::fatal_hint(
				array(
					'mode'    => 'search',
					'toggles' => $toggles,
				)
			)
		);
		$this->assertSame(
			'',
			ManualNote::fatal_hint(
				array(
					'mode'    => 'manual',
					'toggles' => array( $this->toggle( 1, 'a/a.php', 'off' ) ),
				)
			)
		);
	}
}
