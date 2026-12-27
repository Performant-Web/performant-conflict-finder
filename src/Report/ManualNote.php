<?php
/**
 * The result of a by-hand test: the stored record, its one-line summary and the plain-text note.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Report;

use Performant\ConflictFinder\Plugins\Inventory;

/**
 * Pure: no writes. The cleaning rules are Note's (SPEC F5, CORE C8); this class adds the URL rule, because a
 * plugin's name or version can hold one. It never guesses a cause (SPEC §6.8).
 *
 * @phpstan-type Plugin array{file: string, name: string, version: string}
 */
final class ManualNote {

	private const URL = '#[A-Za-z][A-Za-z0-9+.-]*://\S+#';

	/**
	 * The record for a by-hand result.
	 *
	 * @param array<string, mixed>                $session   The session record.
	 * @param array<string, array<string, mixed>> $inventory Inventory::active().
	 * @return array{type: string, mode: string, plugins: array<int, Plugin>, toggles: array<int, array<string, mixed>>, time: int}
	 */
	public static function record( array $session, array $inventory ): array {
		$files   = array_values( array_unique( array_merge( (array) ( $session['off'] ?? array() ), (array) ( $session['off_network'] ?? array() ) ) ) );
		$plugins = array();
		foreach ( $files as $file ) {
			$described = Note::describe( (string) $file, $inventory );
			$plugins[] = array(
				'file'    => (string) $file,
				'name'    => $described['name'],
				'version' => $described['version'],
			);
		}
		usort( $plugins, static fn ( array $a, array $b ): int => strcasecmp( $a['name'], $b['name'] ) );

		$toggles = array_values( (array) ( $session['toggles'] ?? array() ) );
		usort( $toggles, static fn ( array $a, array $b ): int => $a['n'] <=> $b['n'] );

		$count = count( $plugins );
		return array(
			'type'    => 0 === $count ? 'manual_none' : ( 1 === $count ? 'manual_one' : 'manual_many' ),
			'mode'    => 'manual',
			'plugins' => $plugins,
			'toggles' => $toggles,
			'time'    => time(),
		);
	}

	/**
	 * The one line the screen and the note share. Empty for a record that is not a by-hand one.
	 *
	 * @param array<string, mixed> $record A record from record().
	 * @return string
	 */
	public static function summary( array $record ): string {
		$plugins = (array) ( $record['plugins'] ?? array() );
		switch ( $record['type'] ?? '' ) {
			case 'manual_one':
				return sprintf(
					/* translators: %s: the plugin's name and version. */
					__( 'With this plugin off the problem was fixed: %s. You found it by hand. Nothing was changed on the site.', 'performant-plugin-conflict-finder' ),
					self::label( (array) reset( $plugins ) )
				);
			case 'manual_many':
				return sprintf(
					/* translators: %s: the plugins' names, comma-separated. */
					__( 'The problem was fixed with these plugins off: %s. The cause is one of them, or a combination, so no single plugin is named.', 'performant-plugin-conflict-finder' ),
					implode( ', ', array_map( array( self::class, 'label' ), $plugins ) )
				);
			case 'manual_none':
				return __( 'The problem is gone with every plugin on, so no plugin can be named.', 'performant-plugin-conflict-finder' );
			default:
				return '';
		}
	}

	/**
	 * The plain-text note a tester pastes into a support request.
	 *
	 * @param array<string, mixed> $record      A record from record().
	 * @param array<string, mixed> $environment Note::environment().
	 * @return string
	 */
	public static function text( array $record, array $environment ): string {
		$toggles = array_values( (array) ( $record['toggles'] ?? array() ) );
		usort( $toggles, static fn ( array $a, array $b ): int => $a['n'] <=> $b['n'] );
		$names = array();
		foreach ( (array) ( $record['plugins'] ?? array() ) as $plugin ) {
			$names[ $plugin['file'] ] = $plugin['name'];
		}

		$lines = array(
			__( 'Performant Plugin Conflict Finder result', 'performant-plugin-conflict-finder' ),
			/* translators: %s: the site's scheme and host. */
			sprintf( __( 'Site: %s', 'performant-plugin-conflict-finder' ), $environment['site'] ),
			sprintf(
				/* translators: 1: WordPress version, 2: PHP version, 3: this plugin's version, 4: ", multisite" or nothing. */
				__( 'WordPress %1$s, PHP %2$s, Performant Plugin Conflict Finder %3$s%4$s', 'performant-plugin-conflict-finder' ),
				$environment['wp'],
				$environment['php'],
				$environment['plugin'],
				$environment['multisite'] ? __( ', multisite', 'performant-plugin-conflict-finder' ) : ''
			),
			/* translators: %s: the time the result was recorded, Y-m-d H:i. */
			sprintf( __( 'Date: %s', 'performant-plugin-conflict-finder' ), wp_date( 'Y-m-d H:i', (int) $record['time'] ) ),
			/* translators: %s: the one-line result. */
			sprintf( __( 'Result: %s', 'performant-plugin-conflict-finder' ), self::clean( self::summary( $record ) ) ),
			__( 'Toggles (by hand):', 'performant-plugin-conflict-finder' ),
		);
		if ( $toggles && (int) $toggles[0]['n'] > 1 ) {
			$lines[] = __( 'Earlier toggles omitted.', 'performant-plugin-conflict-finder' );
		}
		foreach ( $toggles as $toggle ) {
			$lines[] = self::toggle_line( $toggle, $names );
		}
		$lines[] = __( 'Nothing on the site was changed.', 'performant-plugin-conflict-finder' );
		return implode( "\n", $lines );
	}

	/**
	 * A hint after a fatal error: the plugin the tester turned on last. Not a finding.
	 *
	 * @param array<string, mixed> $fatal_record The loader's fatal record.
	 * @return string
	 */
	public static function fatal_hint( array $fatal_record ): string {
		if ( 'manual' !== ( $fatal_record['mode'] ?? '' ) ) {
			return '';
		}
		$last = null;
		foreach ( (array) ( $fatal_record['toggles'] ?? array() ) as $toggle ) {
			if ( 'on' === ( $toggle['to'] ?? '' ) && ( null === $last || $toggle['n'] > $last['n'] ) ) {
				$last = $toggle;
			}
		}
		if ( null === $last ) {
			return '';
		}
		return sprintf(
			/* translators: %s: the plugin's folder name. */
			__( 'The last plugin you turned on was %s. This is a hint, not a finding.', 'performant-plugin-conflict-finder' ),
			Inventory::slug_of( (string) $last['file'] )
		);
	}

	/**
	 * One toggle: "3. Turned off Name (also: Other)".
	 *
	 * @param array<string, mixed>  $toggle A toggle entry.
	 * @param array<string, string> $names  Plugin names by file, for the plugins that are off.
	 * @return string
	 */
	private static function toggle_line( array $toggle, array $names ): string {
		$name = self::clean( self::name_of( (string) $toggle['file'], $names ) );
		$line = 'on' === $toggle['to']
			/* translators: 1: the toggle number, 2: the plugin's name. */
			? sprintf( __( '%1$d. Turned on %2$s', 'performant-plugin-conflict-finder' ), $toggle['n'], $name )
			/* translators: 1: the toggle number, 2: the plugin's name. */
			: sprintf( __( '%1$d. Turned off %2$s', 'performant-plugin-conflict-finder' ), $toggle['n'], $name );
		$moved = array_map(
			fn ( string $file ): string => self::clean( self::name_of( $file, $names ) ),
			array_values( array_filter( (array) ( $toggle['moved'] ?? array() ), static fn ( $file ): bool => is_string( $file ) ) )
		);
		if ( $moved ) {
			/* translators: %s: the names of the plugins that moved with it. */
			$line .= sprintf( __( ' (also: %s)', 'performant-plugin-conflict-finder' ), implode( ', ', $moved ) );
		}
		return $line;
	}

	/**
	 * A plugin's name if the record has it; otherwise its folder, never its path.
	 *
	 * @param string                $file  The plugin file.
	 * @param array<string, string> $names Names by file.
	 * @return string
	 */
	private static function name_of( string $file, array $names ): string {
		return $names[ $file ] ?? Inventory::slug_of( $file );
	}

	/**
	 * "Name version" of one plugin.
	 *
	 * @param array<string, mixed> $plugin A record plugin.
	 * @return string
	 */
	private static function label( array $plugin ): string {
		return trim( ( $plugin['name'] ?? '' ) . ' ' . ( $plugin['version'] ?? '' ) );
	}

	/**
	 * Note's cleaning, plus every URL removed (a plugin's name can hold one).
	 *
	 * @param string $text The text.
	 * @return string
	 */
	private static function clean( string $text ): string {
		return (string) preg_replace( self::URL, '[url]', Note::clean( $text ) );
	}
}
