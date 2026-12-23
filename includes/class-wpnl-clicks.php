<?php
/**
 * Clicks on hidden URLs: compares the Performance export of Search Console with the rules, so that
 * a page that brings visitors from Google is not hidden by mistake.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Clicks {

	const OPTION = 'wpnl_clicks';

	/** Search Console exports at most this many URLs. */
	const FULL = 1000;

	/** Ready-made rules for pages that are meant to be hidden although some people search for them. */
	const USUAL = array( 'wc_actions', 'wc_pages', 'login', 'comments', 'search' );

	/**
	 * The remembered export.
	 *
	 * @return array|null t (upload time), from, to (dates, may be ''), full, urls (key => [url, clicks, impressions]).
	 */
	public static function get() {
		$c = get_option( self::OPTION );
		return is_array( $c ) && ! empty( $c['urls'] ) ? $c : null;
	}

	/**
	 * Remember an export; it replaces the last one.
	 *
	 * @param array|null $r Result of WPNL_Import::performance().
	 * @return int URLs of this site with clicks or impressions; 0 = nothing remembered.
	 */
	public static function record( $r ) {
		$urls = array();
		foreach ( $r ? $r['urls'] : array() as $row ) {
			// Google counts parts of a page (#...) on their own.
			$url = esc_url_raw( strtok( $row[0], '#' ) );
			if ( '' === $url || strlen( $url ) > 2000 || ! WPNL_Rules::is_internal( $url ) ) {
				continue;
			}
			$key = WPNL_Cleanup::key( $url );
			if ( isset( $urls[ $key ] ) ) {
				$urls[ $key ][1] += $row[1];
				$urls[ $key ][2] += $row[2];
			} elseif ( count( $urls ) < self::FULL ) {
				$urls[ $key ] = array( $url, $row[1], $row[2] );
			}
		}
		if ( $urls ) {
			update_option(
				self::OPTION,
				array(
					't'    => time(),
					'from' => $r['from'],
					'to'   => $r['to'],
					'full' => count( $r['urls'] ) >= self::FULL,
					'urls' => $urls,
				),
				false
			);
		}
		return count( $urls );
	}

	/** Forget the export. */
	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * Hidden URLs that have clicks, most clicks first, by the rules as they are now.
	 *
	 * @param array $c Result of get().
	 * @return array clicks (all), hidden (clicks on hidden URLs), check and usual: lists of
	 *               key => [url, clicks, impressions, rule].
	 */
	public static function hidden( array $c ) {
		$out     = array(
			'clicks' => 0,
			'hidden' => 0,
			'check'  => array(),
			'usual'  => array(),
		);
		$usual   = array();
		$presets = WPNL_Settings::presets();
		foreach ( self::USUAL as $name ) {
			$usual = array_merge( $usual, $presets[ $name ]['rules'] ?? array() );
		}
		foreach ( $c['urls'] as $key => $row ) {
			$out['clicks'] += $row[1];
			$rule           = $row[1] > 0 ? WPNL_Rules::instance()->matched_rule( $row[0] ) : null;
			if ( null !== $rule ) {
				$out['hidden'] += $row[1];
				$out[ in_array( $rule, $usual, true ) ? 'usual' : 'check' ][ $key ] = array( $row[0], $row[1], $row[2], $rule );
			}
		}
		foreach ( array( 'check', 'usual' ) as $list ) {
			uasort(
				$out[ $list ],
				static function ( $a, $b ) {
					return $b[1] <=> $a[1];
				}
			);
		}
		return $out;
	}

	/**
	 * Exception for exactly this address. "?" at the end of an exception means "without parameters",
	 * so the filters of the same page stay hidden.
	 *
	 * @param string $url URL.
	 * @return string '' when it cannot be written as a rule.
	 */
	public static function exception( $url ) {
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$rule  = WPNL_Rules::relative_path( $url ) . '?' . urldecode( $query );
		// The settings page drops tags and percent codes, a line break would make two rules.
		return preg_match( '~[\x00-\x1f<>*]|%[0-9a-f]{2}|\s$~i', $rule ) || ! preg_match( '~~u', $rule ) ? '' : $rule;
	}

	/**
	 * Add exceptions for hidden URLs.
	 *
	 * @param string[] $keys Keys of URLs in the export.
	 * @return int Exceptions added.
	 */
	public static function add_exceptions( array $keys ) {
		$c   = self::get();
		$add = array();
		foreach ( $c ? array_intersect_key( $c['urls'], array_flip( $keys ) ) : array() as $row ) {
			if ( WPNL_Rules::instance()->matches( $row[0] ) ) {
				$add[] = self::exception( $row[0] );
			}
		}
		$s   = WPNL_Settings::get();
		$add = array_diff( array_unique( array_filter( $add ) ), WPNL_Settings::lines( $s['exclude_rules'] ) );
		if ( $add ) {
			$s['exclude_rules']   = ltrim( rtrim( $s['exclude_rules'] ) . "\n\n# " . __( 'Pages with clicks from Google', 'wpnoinlink' ) . ' ' . gmdate( 'Y-m-d' ) . "\n" . implode( "\n", $add ) );
			WPNL_History::$source = 'clicks';
			update_option( WPNL_OPTION, $s );
			WPNL_Settings::flush();
			WPNL_Rules::reset();
		}
		return count( $add );
	}

	/**
	 * URLs with clicks that the rules leave visible now, for the warning about new rules.
	 *
	 * @param int $max Most URLs, those with most clicks first.
	 * @return array URL => label.
	 */
	public static function visible( $max = 200 ) {
		$c    = self::get();
		$rows = array();
		foreach ( $c ? $c['urls'] : array() as $row ) {
			if ( $row[1] > 0 && ! WPNL_Rules::instance()->matches( $row[0] ) ) {
				$rows[ $row[0] ] = $row[1];
			}
		}
		arsort( $rows );
		$out = array();
		foreach ( array_slice( $rows, 0, $max, true ) as $url => $n ) {
			/* translators: 1: address, 2: number of clicks */
			$out[ $url ] = sprintf( __( '%1$s with %2$s clicks from Google', 'wpnoinlink' ), rawurldecode( (string) preg_replace( '~^https?://[^/]+~i', '', $url ) ), number_format_i18n( $n ) );
		}
		return $out;
	}
}
