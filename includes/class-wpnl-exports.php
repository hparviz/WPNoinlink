<?php
/**
 * Compares the Search Console exports of one reason ("Crawled - currently not indexed" …) over
 * time: the chart of the report, the URLs that left it and the ones that are new.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Exports {

	const OPTION = 'wpnl_exports';

	/** Most reasons kept; the one not updated for the longest time goes first. */
	const MAX_REASONS = 8;

	/** Most URLs Search Console puts in one export: a full list may miss some. */
	const FULL = 1000;

	/** Most days of the chart. */
	const DAYS = 400;

	/**
	 * Reasons with their numbers, the last updated first.
	 *
	 * @return array Key => t, issue, scope, chart (date => pages), date, urls, full, and after a
	 *               second export prev (its date), gone, new, gone_ok, new_ok.
	 */
	public static function all() {
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * Remember an export and compare it with the one before.
	 *
	 * @param array|null $r Result of WPNL_Import::report().
	 * @return string Key of the reason, '' when this is no Search Console report of this site.
	 */
	public static function record( $r ) {
		if ( ! $r || '' === $r['issue'] || ! $r['chart'] ) {
			return '';
		}
		$urls = array();
		foreach ( array_slice( $r['urls'], 0, self::FULL ) as $url ) {
			$url = esc_url_raw( $url );
			if ( strlen( $url ) <= 2000 && WPNL_Rules::is_internal( $url ) ) {
				$urls[ WPNL_Cleanup::key( $url ) ] = $url;
			}
		}
		if ( ! $urls ) {
			return '';
		}
		ksort( $r['chart'] );
		$date = (string) array_key_last( $r['chart'] );
		$full = count( $r['urls'] ) >= self::FULL;
		$key  = substr( md5( $r['issue'] . '|' . $r['scope'] ), 0, 12 );
		$all  = self::all();
		$e    = $all[ $key ] ?? null;
		if ( ! $e ) {
			$e = array(
				'issue' => $r['issue'],
				'scope' => $r['scope'],
				'chart' => $r['chart'],
				'date'  => $date,
				'urls'  => $urls,
				'full'  => $full,
			);
		} else {
			// The newer export wins on days that both have.
			$e['chart'] = $date >= $e['date'] ? array_merge( $e['chart'], $r['chart'] ) : array_merge( $r['chart'], $e['chart'] );
			ksort( $e['chart'] );
			if ( $date > $e['date'] ) {
				$e['prev']    = $e['date'];
				$e['gone']    = array_diff_key( $e['urls'], $urls );
				$e['new']     = array_diff_key( $urls, $e['urls'] );
				$e['gone_ok'] = ! $full;      // Missing in a full list does not mean gone.
				$e['new_ok']  = ! $e['full']; // The earlier list may have left it out.
				$e['date']    = $date;
				$e['urls']    = $urls;
				$e['full']    = $full;
			}
		}
		$e['chart'] = array_slice( $e['chart'], -self::DAYS, null, true );
		$e['t']     = time();
		unset( $all[ $key ] );
		$all = array_slice( array( $key => $e ) + $all, 0, self::MAX_REASONS, true );
		update_option( self::OPTION, $all, false );
		return $key;
	}

	/**
	 * Forget one reason.
	 *
	 * @param string $key Key.
	 */
	public static function forget( $key ) {
		$all = self::all();
		unset( $all[ $key ] );
		if ( $all ) {
			update_option( self::OPTION, $all, false );
		} else {
			delete_option( self::OPTION );
		}
	}

	/**
	 * First and last number of the chart.
	 *
	 * @param array $e Reason.
	 * @return array from, to (dates), first, last, change (percent or null).
	 */
	public static function trend( array $e ) {
		$first = (int) reset( $e['chart'] );
		$last  = (int) end( $e['chart'] );
		return array(
			'from'   => (string) array_key_first( $e['chart'] ),
			'to'     => (string) array_key_last( $e['chart'] ),
			'first'  => $first,
			'last'   => $last,
			'change' => $first ? 100 * ( $last - $first ) / $first : null,
		);
	}

	/**
	 * Which of the URLs the rules hide now, and by which rule.
	 *
	 * @param string[] $urls URLs.
	 * @return array rules (rule => URLs, most first), open (URLs without a rule).
	 */
	public static function by_rule( array $urls ) {
		$out = array(
			'rules' => array(),
			'open'  => array(),
		);
		foreach ( $urls as $url ) {
			$rule = WPNL_Rules::instance()->matched_rule( $url );
			if ( $rule ) {
				$out['rules'][ $rule ] = ( $out['rules'][ $rule ] ?? 0 ) + 1;
			} else {
				$out['open'][] = $url;
			}
		}
		arsort( $out['rules'] );
		return $out;
	}

	/**
	 * Line chart as SVG. The scale starts at zero, days without a number are bridged.
	 *
	 * @param array  $chart Date => pages.
	 * @param string $label Text for screen readers.
	 * @return string
	 */
	public static function svg( array $chart, $label ) {
		if ( count( $chart ) < 2 ) {
			return '';
		}
		$w     = 600;
		$h     = 120;
		$max   = max( 1, max( $chart ) );
		$start = strtotime( array_key_first( $chart ) . ' UTC' );
		$span  = max( 1, strtotime( array_key_last( $chart ) . ' UTC' ) - $start );
		$line  = array();
		$hover = '';
		$step  = $w * DAY_IN_SECONDS / $span;
		foreach ( $chart as $date => $n ) {
			$x      = round( $w * ( strtotime( $date . ' UTC' ) - $start ) / $span, 1 );
			$line[] = $x . ',' . round( $h - ( $h - 6 ) * $n / $max, 1 );
			$hover .= '<rect x="' . round( $x - $step / 2, 1 ) . '" y="0" width="' . round( $step, 1 ) . '" height="' . $h . '" fill="transparent"><title>' . esc_html( $date . ': ' . number_format_i18n( $n ) ) . '</title></rect>';
		}
		$line = implode( ' ', $line );
		return '<svg class="wpnl-line" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . esc_attr( $label ) . '">'
			. '<polygon points="0,' . $h . ' ' . $line . ' ' . $w . ',' . $h . '" fill="#e0e7ff"/>'
			. '<polyline points="' . $line . '" fill="none" stroke="#4f46e5" stroke-width="2" vector-effect="non-scaling-stroke"/>' . $hover . '</svg>';
	}
}
