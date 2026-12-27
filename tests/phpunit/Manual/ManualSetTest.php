<?php
/**
 * Covers turning one plugin off or on with its dependency group.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Tests\Manual;

use Performant\ConflictFinder\Manual\ManualSet;
use WP_UnitTestCase;

/**
 * Pure-function checks on arrays built in the test.
 */
class ManualSetTest extends WP_UnitTestCase {

	/**
	 * Builds an inventory from specs like "b/b.php>a" (file, then required slugs); "*" marks ourselves.
	 *
	 * @param string ...$specs One per plugin.
	 * @return array<string, array<string, mixed>>
	 */
	private function inventory( string ...$specs ): array {
		$inventory = array();
		foreach ( $specs as $spec ) {
			$parts                  = explode( '>', ltrim( $spec, '*' ) . '>' );
			$inventory[ $parts[0] ] = array(
				'name'     => $parts[0],
				'version'  => '1',
				'requires' => array_values( array_filter( explode( ',', $parts[1] ) ) ),
				'network'  => false,
				'self'     => str_starts_with( $spec, '*' ),
			);
		}
		return $inventory;
	}

	/**
	 * Lab-like shapes: a chain, a diamond, and an orphan whose required slug is not installed.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private function shapes(): array {
		return array(
			'chain'   => $this->inventory( 'a/a.php', 'b/b.php>a', 'c/c.php>b' ),
			'diamond' => $this->inventory( 'top/top.php', 'l/l.php>top', 'r/r.php>top', 'bot/bot.php>l,r' ),
			'orphan'  => $this->inventory( 'o/o.php>gone', 'p/p.php>o' ),
		);
	}

	/**
	 * No accepted toggle leaves a plugin on while one it requires is off; off then on restores the set.
	 */
	public function test_toggles_keep_dependencies_together_and_round_trip(): void {
		foreach ( $this->shapes() as $inventory ) {
			foreach ( array_keys( $inventory ) as $file ) {
				$this->assert_round_trip( $inventory, $file );
			}
		}
	}

	/**
	 * Turning a plugin off, then turning on it and each plugin in its moved list, returns the starting set (SPEC §12).
	 * The planner's reading: On pulls in requirements only, so the tester brings each moved plugin back by hand.
	 * A plugin whose required slug is not installed cannot be turned on; that refusal is asserted instead.
	 *
	 * @param array<string, array<string, mixed>> $inventory Inventory.
	 * @param string                              $file      Plugin to turn off and back on.
	 */
	private function assert_round_trip( array $inventory, string $file ): void {
		$off = ManualSet::toggle( $inventory, array(), array(), $file, 'off' );
		$this->assertSame( '', $off['error'] );
		$this->assert_closed( $inventory, $off['off'] );

		$on = ManualSet::toggle( $inventory, array(), $off['off'], $file, 'on' );
		if ( 'missing_requirement' === $on['error'] ) {
			$this->assertSame( $off['off'], $on['off'], "$file: a refused On keeps the set" );
			return;
		}
		$this->assertSame( '', $on['error'], "$file: turning on" );
		$this->assert_closed( $inventory, $on['off'] );

		$current = $on['off'];
		foreach ( $off['moved'] as $member ) {
			if ( ! in_array( $member, $current, true ) ) {
				continue; // An earlier On already pulled it back.
			}
			$step = ManualSet::toggle( $inventory, array(), $current, $member, 'on' );
			$this->assertSame( '', $step['error'], "$member: turning on after $file" );
			$this->assert_closed( $inventory, $step['off'] );
			$current = $step['off'];
		}
		$this->assertSame( array(), $current, "$file: off then on did not return the starting set" );
	}

	/**
	 * Asserts no plugin that is on requires a plugin that is off.
	 *
	 * @param array<string, array<string, mixed>> $inventory Inventory.
	 * @param string[]                            $off       Off files.
	 */
	private function assert_closed( array $inventory, array $off ): void {
		foreach ( $inventory as $file => $plugin ) {
			if ( in_array( $file, $off, true ) ) {
				continue;
			}
			foreach ( $plugin['requires'] as $slug ) {
				$this->assertNotContains( $slug . '/' . $slug . '.php', $off, "$file is on but $slug is off" );
			}
		}
	}

	/**
	 * Turning off the bottom of a group of three lists the other two, sorted.
	 */
	public function test_off_from_the_last_member_lists_the_others(): void {
		$inventory = $this->shapes()['chain'];
		$result    = ManualSet::toggle( $inventory, array(), array(), 'a/a.php', 'off' );
		$this->assertSame( array( 'a/a.php', 'b/b.php', 'c/c.php' ), $result['off'] );
		$this->assertSame( array( 'b/b.php', 'c/c.php' ), $result['moved'] );
	}

	/**
	 * Turning on lists the plugins it pulled on, not ones already on.
	 */
	public function test_on_lists_the_plugins_it_pulled_on(): void {
		$inventory = $this->shapes()['chain'];
		$result    = ManualSet::toggle( $inventory, array(), array( 'b/b.php', 'c/c.php' ), 'c/c.php', 'on' );
		$this->assertSame( array(), $result['off'] );
		$this->assertSame( array( 'b/b.php' ), $result['moved'] );
	}

	/**
	 * A dependent already off is not listed as moved.
	 */
	public function test_off_does_not_list_plugins_already_off(): void {
		$inventory = $this->shapes()['chain'];
		$result    = ManualSet::toggle( $inventory, array(), array( 'c/c.php' ), 'a/a.php', 'off' );
		$this->assertSame( array( 'b/b.php' ), $result['moved'] );
	}

	/**
	 * Each refusal keeps the off list and gives a code.
	 */
	public function test_refusals(): void {
		$inventory = $this->inventory( '*us/us.php', 'a/a.php', 'b/b.php>a', 'o/o.php>gone' );
		$off       = array( 'b/b.php', 'o/o.php' );

		$cases = array(
			array( 'nope/nope.php', 'off', array(), 'unknown' ),
			array( 'a/a.php', 'off', array( 'a/a.php' ), 'kept' ),
			array( 'us/us.php', 'off', array(), 'kept' ),
			array( 'o/o.php', 'on', array(), 'missing_requirement' ),
			array( 'b/b.php', 'off', array(), 'unchanged' ),
			array( 'a/a.php', 'on', array(), 'unchanged' ),
		);
		foreach ( $cases as $case ) {
			$result = ManualSet::toggle( $inventory, $case[2], $off, $case[0], $case[1] );
			$this->assertSame( $case[3], $result['error'] );
			$this->assertSame( $off, $result['off'] );
		}
	}

	/**
	 * The kept list covers the whole group, so turning off its bottom plugin is refused as kept.
	 */
	public function test_kept_on_bottom_plugin_cannot_go_off(): void {
		$inventory = $this->shapes()['chain'];
		$result    = ManualSet::toggle( $inventory, array( 'a/a.php', 'b/b.php', 'c/c.php' ), array(), 'a/a.php', 'off' );
		$this->assertSame( 'kept', $result['error'] );
	}

	/**
	 * Files no longer in the inventory are dropped.
	 */
	public function test_prune_drops_missing_files(): void {
		$inventory = $this->shapes()['chain'];
		$result    = ManualSet::prune( $inventory, array( 'c/c.php', 'gone/gone.php', 'a/a.php' ) );
		$this->assertSame( array( 'a/a.php', 'c/c.php' ), $result['off'] );
		$this->assertSame( array( 'gone/gone.php' ), $result['dropped'] );
	}
}
