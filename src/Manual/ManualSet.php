<?php
/**
 * Works out which plugins are off after one is turned off or on by hand.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Manual;

use Performant\ConflictFinder\Plugins\Inventory;

/**
 * Pure functions: no WordPress writes. A plugin and the plugins tied to it move together (SPEC F7).
 */
final class ManualSet {

	/**
	 * Turns one plugin off or on, with its dependency group.
	 *
	 * @param array<string, array{requires: string[], self?: bool}> $inventory Shape of Inventory::active().
	 * @param string[]                                              $kept      The session's kept list.
	 * @param string[]                                              $off       Plugin files that are off now.
	 * @param string                                                $file      The plugin to move.
	 * @param string                                                $to        'off' or 'on'.
	 * @return array{off: string[], moved: string[], error: string}
	 */
	public static function toggle( array $inventory, array $kept, array $off, string $file, string $to ): array {
		$off = self::sorted( $off );
		if ( ! isset( $inventory[ $file ] ) || ! in_array( $to, array( 'off', 'on' ), true ) ) {
			return self::refuse( $off, 'unknown' );
		}

		$is_off = in_array( $file, $off, true );
		if ( 'off' === $to ) {
			if ( in_array( $file, $kept, true ) || ! empty( $inventory[ $file ]['self'] ) ) {
				return self::refuse( $off, 'kept' );
			}
			if ( $is_off ) {
				return self::refuse( $off, 'unchanged' );
			}
			$group = self::reach( $inventory, $file, true );
			return self::result( array_merge( $off, $group['files'] ), $off, $file );
		}

		if ( ! $is_off ) {
			return self::refuse( $off, 'unchanged' );
		}
		$group = self::reach( $inventory, $file, false );
		if ( $group['missing'] ) {
			return self::refuse( $off, 'missing_requirement' );
		}
		return self::result( array_diff( $off, $group['files'] ), $off, $file );
	}

	/**
	 * Drops files that are no longer in the inventory.
	 *
	 * @param array<string, mixed> $inventory Shape of Inventory::active().
	 * @param string[]             $off       Plugin files that are off.
	 * @return array{off: string[], dropped: string[]}
	 */
	public static function prune( array $inventory, array $off ): array {
		$kept_off = array();
		$dropped  = array();
		foreach ( $off as $file ) {
			if ( isset( $inventory[ $file ] ) ) {
				$kept_off[] = $file;
			} else {
				$dropped[] = $file;
			}
		}
		return array(
			'off'     => self::sorted( $kept_off ),
			'dropped' => self::sorted( $dropped ),
		);
	}

	/**
	 * The plugin and everything tied to it in one direction, through any chain.
	 *
	 * @param array<string, array{requires: string[]}> $inventory  The inventory.
	 * @param string                                   $file       Start plugin.
	 * @param bool                                     $dependents True for plugins that require it, false for plugins it requires.
	 * @return array{files: string[], missing: bool}
	 */
	private static function reach( array $inventory, string $file, bool $dependents ): array {
		$by_slug = array();
		foreach ( array_keys( $inventory ) as $candidate ) {
			$by_slug[ Inventory::slug_of( (string) $candidate ) ][] = (string) $candidate;
		}

		$seen    = array( $file => true );
		$stack   = array( $file );
		$missing = false;
		while ( $stack ) {
			$current = array_pop( $stack );
			$next    = array();
			if ( $dependents ) {
				$slug = Inventory::slug_of( $current );
				foreach ( $inventory as $other => $plugin ) {
					if ( in_array( $slug, $plugin['requires'], true ) ) {
						$next[] = (string) $other;
					}
				}
			} else {
				foreach ( $inventory[ $current ]['requires'] as $slug ) {
					if ( empty( $by_slug[ $slug ] ) ) {
						$missing = true;
					}
					$next = array_merge( $next, $by_slug[ $slug ] ?? array() );
				}
			}
			foreach ( $next as $candidate ) {
				if ( ! isset( $seen[ $candidate ] ) ) {
					$seen[ $candidate ] = true;
					$stack[]            = $candidate;
				}
			}
		}
		return array(
			'files'   => array_map( 'strval', array_keys( $seen ) ),
			'missing' => $missing,
		);
	}

	/**
	 * Builds a success result; moved is what changed, apart from the chosen plugin.
	 *
	 * @param string[] $new_off New off list.
	 * @param string[] $old_off Off list before.
	 * @param string   $file    The chosen plugin.
	 * @return array{off: string[], moved: string[], error: string}
	 */
	private static function result( array $new_off, array $old_off, string $file ): array {
		$new_off = self::sorted( $new_off );
		$moved   = array_merge( array_diff( $new_off, $old_off ), array_diff( $old_off, $new_off ) );
		return array(
			'off'   => $new_off,
			'moved' => self::sorted( array_diff( $moved, array( $file ) ) ),
			'error' => '',
		);
	}

	/**
	 * A refusal keeps the set as it was.
	 *
	 * @param string[] $off   Off list.
	 * @param string   $error Error code.
	 * @return array{off: string[], moved: string[], error: string}
	 */
	private static function refuse( array $off, string $error ): array {
		return array(
			'off'   => $off,
			'moved' => array(),
			'error' => $error,
		);
	}

	/**
	 * Unique, sorted by file name.
	 *
	 * @param string[] $files Plugin files.
	 * @return string[]
	 */
	private static function sorted( array $files ): array {
		$files = array_values( array_unique( array_map( 'strval', $files ) ) );
		sort( $files, SORT_STRING );
		return $files;
	}
}
