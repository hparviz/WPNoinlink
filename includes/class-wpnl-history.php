<?php
/**
 * Settings history: the last changes of the settings, each with the version before and
 * after it, so a change that hid the wrong pages can be undone with one click.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_History {

	const OPTION = 'wpnl_history';
	const KEEP   = 10;

	/**
	 * Where the next change comes from: settings | setup | rules | import | reset | restore | cli.
	 *
	 * @var string
	 */
	public static $source = 'settings';

	/**
	 * Record a change (called after the settings option was updated).
	 *
	 * @param mixed $old Settings before.
	 * @param mixed $new Settings after.
	 */
	public static function record( $old, $new ) {
		// No stored settings yet (the first save creates the option): compare with the defaults,
		// so installing records nothing and a first save shows what it changed.
		$old = is_array( $old ) && $old ? $old : WPNL_Settings::defaults();
		$new = is_array( $new ) ? $new : array();
		if ( ! self::diff( $old, $new ) ) {
			return;
		}
		$user = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
		$list = self::get();
		// The time stamp names the version for the restore button, so it must be unique.
		$t = $list ? max( time(), (int) $list[0]['t'] + 1 ) : time();
		array_unshift(
			$list,
			array(
				't'      => $t,
				'user'   => $user,
				'source' => self::$source,
				'old'    => $old,
				'new'    => $new,
			)
		);
		update_option( self::OPTION, array_slice( $list, 0, self::KEEP ), false );
		self::$source = 'settings';
	}

	/**
	 * Stored changes, newest first.
	 *
	 * @return array
	 */
	public static function get() {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * One change by its time stamp.
	 *
	 * @param int $t Time stamp.
	 * @return array|null
	 */
	public static function find( $t ) {
		foreach ( self::get() as $entry ) {
			if ( (int) $entry['t'] === (int) $t ) {
				return $entry;
			}
		}
		return null;
	}

	/**
	 * Put back the settings as they were before a change. The restore is a change itself,
	 * so it shows in the history and can be undone too.
	 *
	 * @param int $t Time stamp of the change.
	 * @return bool
	 */
	public static function restore( $t ) {
		$entry = self::find( $t );
		if ( ! $entry ) {
			return false;
		}
		self::$source = 'restore';
		$value        = array_merge( WPNL_Settings::defaults(), (array) $entry['old'] );
		unset( $value['_reset'] );
		update_option( WPNL_OPTION, $value );
		self::$source = 'settings';
		WPNL_Settings::flush();
		WPNL_Rules::reset();
		return true;
	}

	/**
	 * A line of diff() as HTML. The rule at its end reads left to right: in Persian "?color" would show as "color?".
	 *
	 * @param string $text Text of a change.
	 * @return string
	 */
	public static function html( $text ) {
		return (string) preg_replace( '~: ([?/*]\S*)$~', ': <bdi dir="ltr">$1</bdi>', esc_html( $text ) );
	}

	/**
	 * What changed between two versions of the settings.
	 *
	 * @param array $a Before.
	 * @param array $b After.
	 * @return array List of [kind, text]; kind is add | remove | change.
	 */
	public static function diff( array $a, array $b ) {
		$a   += WPNL_Settings::defaults();
		$b   += WPNL_Settings::defaults();
		$out  = array();
		$pre  = WPNL_Settings::presets();
		$name = static function ( $key ) use ( $pre ) {
			return isset( $pre[ $key ]['label'] ) ? $pre[ $key ]['label'] : $key;
		};
		foreach ( array_diff( (array) $b['presets'], (array) $a['presets'] ) as $key ) {
			/* translators: %s: name of a ready-made rule set */
			$out[] = array( 'add', sprintf( __( 'Ready-made rules on: %s', 'wpnoinlink' ), $name( $key ) ) );
		}
		foreach ( array_diff( (array) $a['presets'], (array) $b['presets'] ) as $key ) {
			/* translators: %s: name of a ready-made rule set */
			$out[] = array( 'remove', sprintf( __( 'Ready-made rules off: %s', 'wpnoinlink' ), $name( $key ) ) );
		}
		$texts = array(
			'custom_rules'  => array(
				/* translators: %s: rule */
				__( 'Rule added: %s', 'wpnoinlink' ),
				/* translators: %s: rule */
				__( 'Rule removed: %s', 'wpnoinlink' ),
			),
			'exclude_rules' => array(
				/* translators: %s: exception rule */
				__( 'Exception added: %s', 'wpnoinlink' ),
				/* translators: %s: exception rule */
				__( 'Exception removed: %s', 'wpnoinlink' ),
			),
		);
		foreach ( $texts as $key => $t ) {
			$before = WPNL_Settings::lines( $a[ $key ] );
			$after  = WPNL_Settings::lines( $b[ $key ] );
			foreach ( array_diff( $after, $before ) as $rule ) {
				$out[] = array( 'add', sprintf( $t[0], $rule ) );
			}
			foreach ( array_diff( $before, $after ) as $rule ) {
				$out[] = array( 'remove', sprintf( $t[1], $rule ) );
			}
		}
		$other = 0;
		foreach ( $b as $key => $value ) {
			if ( in_array( $key, array( 'presets', 'custom_rules', 'exclude_rules' ), true ) ) {
				continue;
			}
			if ( 'enabled' === $key && (int) $value !== (int) $a[ $key ] ) {
				$out[] = array( 'change', $value ? __( 'Link conversion switched on', 'wpnoinlink' ) : __( 'Link conversion switched off', 'wpnoinlink' ) );
				continue;
			}
			if ( 'other_params' === $key && (int) $value !== (int) $a[ $key ] ) {
				$out[] = array( 'change', $value ? __( 'Hiding of all other parameters switched on', 'wpnoinlink' ) : __( 'Hiding of all other parameters switched off', 'wpnoinlink' ) );
				continue;
			}
			if ( 'dry_run' === $key && (int) $value !== (int) $a[ $key ] ) {
				$out[] = array( 'change', $value ? __( 'Dry run switched on', 'wpnoinlink' ) : __( 'Dry run switched off', 'wpnoinlink' ) );
				continue;
			}
			if ( array_key_exists( $key, $a ) && $a[ $key ] != $value ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- "1" and 1 are the same setting.
				++$other;
			}
		}
		if ( $other ) {
			/* translators: %d: number of settings */
			$out[] = array( 'change', sprintf( _n( '%d other setting changed', '%d other settings changed', $other, 'wpnoinlink' ), $other ) );
		}
		return $out;
	}

	/**
	 * Readable name of where a change came from.
	 *
	 * @param string $source Source key.
	 * @return string
	 */
	public static function source_label( $source ) {
		$names = array(
			'settings' => __( 'Settings saved', 'wpnoinlink' ),
			'rules'    => __( 'Suggested rules added', 'wpnoinlink' ),
			'setup'    => __( 'Three-step setup', 'wpnoinlink' ),
			'clicks'   => __( 'Exceptions for pages with clicks added', 'wpnoinlink' ),
			'import'   => __( 'Settings imported', 'wpnoinlink' ),
			'reset'    => __( 'Recommended settings restored', 'wpnoinlink' ),
			'restore'  => __( 'Earlier version restored', 'wpnoinlink' ),
			'cli'      => 'WP-CLI',
		);
		return $names[ $source ] ?? $names['settings'];
	}
}
