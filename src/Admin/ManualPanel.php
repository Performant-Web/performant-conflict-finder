<?php
/**
 * The by-hand panel: the list of plugins with Turn off and Turn on, and the forms that start or switch to it.
 *
 * @package Performant\ConflictFinder
 */

namespace Performant\ConflictFinder\Admin;

use Performant\ConflictFinder\Manual\ManualSet;
use Performant\ConflictFinder\Plugins\Inventory;
use Performant\ConflictFinder\Report\ManualNote;
use Performant\ConflictFinder\Report\Note;

/**
 * Markup only; it writes nothing, so a page view never changes the stored record (SPEC F7).
 * Everything echoed is escaped late.
 */
final class ManualPanel {

	/**
	 * The panel for a manual test.
	 *
	 * @param array<string, mixed> $session The user's session record.
	 */
	public static function render( array $session ): void {
		$inventory = Inventory::active();
		$off       = ManualSet::prune( $inventory, array_merge( $session['off'], $session['off_network'] ) )['off'];
		$total     = count( $inventory );

		/* translators: 1: plugins on, 2: all plugins. */
		echo '<h2>' . esc_html( sprintf( __( 'Testing by hand: %1$d of %2$d plugins on', 'performant-plugin-conflict-finder' ), max( 0, $total - count( $off ) ), $total ) ) . '</h2>';
		self::links();
		self::marked_result();

		$optional = array_filter(
			$inventory,
			static fn ( array $plugin, string $file ): bool => ! $plugin['self'] && ! in_array( $file, $session['kept'], true ),
			ARRAY_FILTER_USE_BOTH
		);
		if ( count( $optional ) < 2 ) {
			echo '<p>' . esc_html__( 'There is nothing to turn off by hand.', 'performant-plugin-conflict-finder' ) . '</p>';
		} else {
			self::list( $session, $inventory, $off );
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px;">';
		echo '<input type="hidden" name="action" value="perfconflict_mark">';
		wp_nonce_field( 'perfconflict_mark', '_wpnonce', false );
		echo '<input type="hidden" name="step_key" value="' . esc_attr( (string) $session['step_key'] ) . '">';
		submit_button( __( 'Fixed', 'performant-plugin-conflict-finder' ), 'primary', 'perfconflict-mark', false );
		echo '</form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;">';
		echo '<input type="hidden" name="action" value="perfconflict_end">';
		wp_nonce_field( 'perfconflict_end', '_wpnonce', false );
		submit_button( __( 'End test', 'performant-plugin-conflict-finder' ), 'secondary', 'perfconflict-end', false );
		echo '</form>';
	}

	/**
	 * The stored by-hand result: its summary, the plugins, Go to Plugins for one, and the Copy box.
	 *
	 * @param array<string, mixed> $record The stored record.
	 */
	public static function result_block( array $record ): void {
		echo '<h2>' . esc_html__( 'Last result', 'performant-plugin-conflict-finder' ) . '</h2>';
		echo '<p><strong>' . esc_html( ManualNote::summary( $record ) ) . '</strong></p>';
		echo '<p>' . esc_html__( 'Nothing on the site was changed.', 'performant-plugin-conflict-finder' ) . '</p>';
		if ( 'manual_many' === $record['type'] ) {
			echo '<ul class="ul-disc">';
			foreach ( (array) $record['plugins'] as $plugin ) {
				echo '<li>' . esc_html( trim( $plugin['name'] . ' ' . $plugin['version'] ) ) . '</li>';
			}
			echo '</ul>';
		}
		if ( 'manual_one' === $record['type'] && ! empty( $record['plugins'][0]['file'] ) ) {
			echo '<p><a href="' . esc_url( self_admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'performant-plugin-conflict-finder' ) . '</a>';
			$uri = Screen::plugin_uri( (string) $record['plugins'][0]['file'] );
			if ( '' !== $uri ) {
				echo ' | <a href="' . esc_url( $uri ) . '" target="_blank" rel="noopener">' . esc_html__( 'Plugin\'s site', 'performant-plugin-conflict-finder' ) . '</a>';
			}
			echo '</p>';
		}
		Screen::copy_box( ManualNote::text( $record, Note::environment() ) );
	}

	/**
	 * After "Fixed" with the test still on: the stored result, Keep testing (for several plugins) and End test.
	 * Only on the marked redirect, so Keep testing is a plain link that reloads the panel.
	 */
	private static function marked_result(): void {
		$code   = isset( $_GET['perfconflict_notice'] ) ? sanitize_key( wp_unslash( $_GET['perfconflict_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Picks what to show; nothing is changed.
		$record = get_option( 'perfconflict_last_result' );
		if ( 'marked' !== $code || ! is_array( $record ) || 'manual' !== ( $record['mode'] ?? '' ) || ! isset( $record['type'] ) ) {
			return;
		}
		self::result_block( $record );
		if ( 'manual_many' === $record['type'] ) {
			echo '<p><a class="button" href="' . esc_url( admin_url( 'tools.php?page=' . Screen::SLUG ) ) . '">' . esc_html__( 'Keep testing', 'performant-plugin-conflict-finder' ) . '</a></p>';
		}
	}

	/**
	 * The "Start by hand" form, shown with the start form when no test is running.
	 *
	 * @param list<array{code: string, message: string, link: ?string}> $reasons Preflight::reasons().
	 */
	public static function start_form( array $reasons ): void {
		echo '<h2>' . esc_html__( 'Or test by hand', 'performant-plugin-conflict-finder' ) . '</h2>';
		echo '<p>' . esc_html__( 'Turn plugins off and on one at a time, and check the site after each.', 'performant-plugin-conflict-finder' ) . '</p>';
		self::manual_form( __( 'Start by hand', 'performant-plugin-conflict-finder' ), array() === $reasons );
		if ( array() !== $reasons ) {
			echo ' <span>' . esc_html( $reasons[0]['message'] ) . '</span>';
		}
	}

	/**
	 * The "Switch to manual" form for a running search, with the line that says it can't be undone.
	 */
	public static function switch_form(): void {
		echo '<p>' . esc_html__( 'After switching, the automatic search can\'t be resumed. To search again, end the test and start a new one.', 'performant-plugin-conflict-finder' ) . '</p>';
		self::manual_form( __( 'Switch to manual', 'performant-plugin-conflict-finder' ), true );
	}

	/**
	 * The notice for a perfconflict_notice code that belongs to the manual test, or an empty string.
	 *
	 * @param string                    $code    The notice code.
	 * @param array<string, mixed>|null $session The user's session record, if any.
	 */
	public static function notice_text( string $code, ?array $session ): string {
		$text = array(
			'switched'            => __( 'The test is now by hand. Turn plugins off and on below.', 'performant-plugin-conflict-finder' ),
			'unknown_plugin'      => __( 'Unknown plugin. Nothing was changed.', 'performant-plugin-conflict-finder' ),
			'kept_on'             => __( 'That plugin is kept on for this test. Nothing was changed.', 'performant-plugin-conflict-finder' ),
			'missing_requirement' => __( 'That plugin needs a plugin that is not installed, so it can\'t be turned on here. Nothing was changed.', 'performant-plugin-conflict-finder' ),
			'unchanged'           => __( 'That plugin was already in that state. Nothing was changed.', 'performant-plugin-conflict-finder' ),
			'old_view'            => __( 'That button was from an earlier view of the list, so it was not used.', 'performant-plugin-conflict-finder' ),
		);
		if ( 'toggled' === $code ) {
			return self::toggled_text( $session );
		}
		return $text[ $code ] ?? '';
	}

	/**
	 * "Turned off: X. Also off: Y, Z." from the newest toggle.
	 *
	 * @param array<string, mixed>|null $session The user's session record.
	 */
	private static function toggled_text( ?array $session ): string {
		$last = $session && ! empty( $session['toggles'] ) ? end( $session['toggles'] ) : null;
		if ( ! is_array( $last ) ) {
			return '';
		}
		$inventory = Inventory::active();
		$label     = static fn ( string $file ): string => isset( $inventory[ $file ] ) ? $inventory[ $file ]['name'] : Inventory::slug_of( $file );
		$off       = 'off' === $last['to'];
		/* translators: %s: plugin name. */
		$text = sprintf( $off ? __( 'Turned off: %s.', 'performant-plugin-conflict-finder' ) : __( 'Turned on: %s.', 'performant-plugin-conflict-finder' ), $label( (string) $last['file'] ) );
		if ( ! empty( $last['moved'] ) ) {
			/* translators: %s: plugin names. */
			$text .= ' ' . sprintf( $off ? __( 'Also off: %s.', 'performant-plugin-conflict-finder' ) : __( 'Also on: %s.', 'performant-plugin-conflict-finder' ), implode( ', ', array_map( $label, $last['moved'] ) ) );
		}
		return $text;
	}

	/**
	 * One small form that posts perfconflict_manual.
	 *
	 * @param string $label   Button text.
	 * @param bool   $enabled Whether the button works.
	 */
	private static function manual_form( string $label, bool $enabled ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perfconflict_manual">';
		wp_nonce_field( 'perfconflict_manual', '_wpnonce', false );
		submit_button( $label, 'secondary', 'perfconflict-manual', false, $enabled ? array() : array( 'disabled' => 'disabled' ) );
		echo '</form>';
	}

	/**
	 * The two links that let the tester check the site.
	 */
	private static function links(): void {
		echo '<p><a href="' . esc_url( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the site', 'performant-plugin-conflict-finder' ) . '</a> | ';
		echo '<a href="' . esc_url( admin_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the dashboard', 'performant-plugin-conflict-finder' ) . '</a></p>';
	}

	/**
	 * The table: one row per active plugin, by name.
	 *
	 * @param array<string, mixed>                $session   The session record.
	 * @param array<string, array<string, mixed>> $inventory Inventory::active().
	 * @param string[]                            $off       Plugin files that are off, pruned.
	 */
	private static function list( array $session, array $inventory, array $off ): void {
		uksort(
			$inventory,
			static function ( string $a, string $b ) use ( $inventory ): int {
				$by_name = strcasecmp( $inventory[ $a ]['name'], $inventory[ $b ]['name'] );
				return 0 !== $by_name ? $by_name : strcmp( $a, $b );
			}
		);
		echo '<table class="widefat striped" style="max-width:800px;margin:1em 0;"><thead><tr><th>' . esc_html__( 'Plugin', 'performant-plugin-conflict-finder' ) . '</th><th>' . esc_html__( 'Version', 'performant-plugin-conflict-finder' ) . '</th><th>' . esc_html__( 'State', 'performant-plugin-conflict-finder' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $inventory as $file => $plugin ) {
			$file   = (string) $file;
			$is_off = in_array( $file, $off, true );
			$fixed  = $plugin['self'] || in_array( $file, $session['kept'], true );
			if ( $fixed ) {
				$state = __( 'Kept on', 'performant-plugin-conflict-finder' );
			} else {
				$state = $is_off ? __( 'Off', 'performant-plugin-conflict-finder' ) : __( 'On', 'performant-plugin-conflict-finder' );
			}
			echo '<tr><td>' . esc_html( $plugin['name'] ) . '</td><td>' . esc_html( $plugin['version'] ) . '</td><td>' . esc_html( $state ) . '</td><td>';
			if ( ! $fixed ) {
				self::toggle_form( $session, $file, $plugin['name'], $is_off );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The Turn off or Turn on form of one row.
	 *
	 * @param array<string, mixed> $session The session record.
	 * @param string               $file    Plugin file.
	 * @param string               $name    Plugin name.
	 * @param bool                 $is_off  Whether it is off now.
	 */
	private static function toggle_form( array $session, string $file, string $name, bool $is_off ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="perfconflict_toggle">';
		wp_nonce_field( 'perfconflict_toggle', '_wpnonce', false );
		echo '<input type="hidden" name="plugin" value="' . esc_attr( $file ) . '"><input type="hidden" name="to" value="' . esc_attr( $is_off ? 'on' : 'off' ) . '"><input type="hidden" name="step_key" value="' . esc_attr( (string) $session['step_key'] ) . '">';
		$verb = $is_off ? __( 'Turn on', 'performant-plugin-conflict-finder' ) : __( 'Turn off', 'performant-plugin-conflict-finder' );
		// The hidden name makes the button's accessible name "Turn off Hello Dolly", so rows can be told apart.
		echo '<button type="submit" class="button">' . esc_html( $verb ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></button>';
		echo '</form>';
	}
}
