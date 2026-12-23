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

	/** Most URLs of a reason remembered (as keys) to see where they went. */
	const MAX_EVER = 5000;

	/** Days after the last upload when a new export is worth it, and when the reminder gives up. */
	const REMIND_DAYS = 28;
	const REMIND_END  = 84;

	/**
	 * Reasons with their numbers, the last updated first.
	 *
	 * @return array Key => t, issue, scope, chart (date => pages), date, urls, full, and after a
	 *               second export prev (its date), gone, new, gone_ok, new_ok. Since 1.16 also
	 *               ever (keys of all URLs its exports had).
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
		$ever = $e ? self::ever( $e ) : array();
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
		$e['ever']  = array_slice( $ever + array_fill_keys( array_keys( $urls ), 1 ), 0, self::MAX_EVER, true );
		$e['chart'] = array_slice( $e['chart'], -self::DAYS, null, true );
		$e['t']     = time();
		unset( $all[ $key ] );
		$all = array_slice( array( $key => $e ) + $all, 0, self::MAX_REASONS, true );
		update_option( self::OPTION, $all, false );
		return $key;
	}

	/**
	 * Keys of all URLs the exports of a reason had. Exports remembered before 1.16 know the last two.
	 *
	 * @param array $e Reason.
	 * @return array Key => 1.
	 */
	private static function ever( array $e ) {
		return ( $e['ever'] ?? array() ) + array_fill_keys( array_keys( $e['urls'] + ( $e['gone'] ?? array() ) ), 1 );
	}

	/**
	 * Is this the reason for pages with noindex? The word is the same in every language of Search Console.
	 *
	 * @param array $e Reason.
	 * @return bool
	 */
	public static function is_noindex( array $e ) {
		return false !== stripos( $e['issue'], 'noindex' );
	}

	/**
	 * The noindex report that belongs to a reason (same sitemap filter).
	 *
	 * @param array $e   Reason.
	 * @param array $all Result of all().
	 * @return array|null
	 */
	public static function noindex_of( array $e, array $all ) {
		foreach ( $all as $n ) {
			if ( self::is_noindex( $n ) && $n['scope'] === $e['scope'] ) {
				return $n;
			}
		}
		return null;
	}

	/**
	 * Where the URLs of a reason are now: moved to noindex, still in the reason, or in neither list.
	 *
	 * @param array $e Reason.
	 * @param array $n Its noindex report.
	 * @return array total, moved, still, neither (numbers), hidden (of those still there: hidden by a rule),
	 *               exact (no list is full), stale (one of the exports is over a week older).
	 */
	public static function moved( array $e, array $n ) {
		$ever  = self::ever( $e );
		$moved = array_intersect_key( $ever, $n['urls'] );
		$still = array_intersect_key( $e['urls'], $ever );
		// In both lists: the newer one is right.
		if ( $e['date'] > $n['date'] ) {
			$moved = array_diff_key( $moved, $still );
		} else {
			$still = array_diff_key( $still, $moved );
		}
		return array(
			'total'   => count( $ever ),
			'moved'   => count( $moved ),
			'still'   => count( $still ),
			'neither' => count( $ever ) - count( $moved ) - count( $still ),
			'hidden'  => array_sum( self::by_rule( $still )['rules'] ),
			'exact'   => ! $e['full'] && ! $n['full'],
			'stale'   => abs( strtotime( $e['date'] ) - strtotime( $n['date'] ) ) > 7 * DAY_IN_SECONDS,
		);
	}

	/**
	 * Is it time for a new export? For the Tools tab, the dashboard and the weekly report.
	 *
	 * @return string '' when there is nothing to do.
	 */
	public static function reminder() {
		$last = null;
		foreach ( self::all() as $e ) {
			if ( ! self::is_noindex( $e ) && ( ! $last || $e['t'] > $last['t'] ) ) {
				$last = $e;
			}
		}
		if ( ! $last ) {
			return '';
		}
		$age = ( time() - $last['t'] ) / DAY_IN_SECONDS;
		$c   = WPNL_Cleanup::status();
		if ( $last['full'] && $age >= 7 && $age < self::REMIND_END && $c && $c['total'] && $c['seen'] >= 0.9 * $c['total'] ) {
			return __( 'The clean-up is almost done, but Search Console exports at most 1,000 URLs and the last list was full. Add a new export to the clean-up to go on with the rest.', 'wpnoinlink' );
		}
		if ( $age >= self::REMIND_DAYS && $age < self::REMIND_END ) {
			/* translators: 1: number of days, 2: name of a Search Console reason */
			return sprintf( __( 'The last Search Console export was uploaded %1$d days ago. Upload new ones of “%2$s” and of the noindex reason to see where the URLs went.', 'wpnoinlink' ), (int) $age, "\u{2066}{$last['issue']}\u{2069}" );
		}
		return '';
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
			} elseif ( ! WPNL_Rules::is_file( $url ) ) { // Files need no rule.
				$out['open'][] = $url;
			}
		}
		arsort( $out['rules'] );
		return $out;
	}

	/**
	 * Line chart as SVG. The scale starts at zero, days without a number are bridged.
	 *
	 * @param array  $chart  Date => pages.
	 * @param string $label  Text for screen readers.
	 * @param array  $second Second line on the same scale: date => pages.
	 * @return string
	 */
	public static function svg( array $chart, $label, array $second = array() ) {
		if ( count( $chart ) < 2 ) {
			return '';
		}
		$w     = 600;
		$h     = 120;
		$dates = array_keys( $chart + $second );
		$max   = max( 1, max( $chart ), $second ? max( $second ) : 0 );
		$start = strtotime( min( $dates ) . ' UTC' );
		$span  = max( 1, strtotime( max( $dates ) . ' UTC' ) - $start );
		$line  = array();
		$other = array();
		$hover = '';
		$step  = $w * DAY_IN_SECONDS / $span;
		foreach ( $chart as $date => $n ) {
			$x      = round( $w * ( strtotime( $date . ' UTC' ) - $start ) / $span, 1 );
			$line[] = $x . ',' . round( $h - ( $h - 6 ) * $n / $max, 1 );
			$title  = $date . ': ' . number_format_i18n( $n ) . ( isset( $second[ $date ] ) ? ' / noindex: ' . number_format_i18n( $second[ $date ] ) : '' );
			$hover .= '<rect x="' . round( $x - $step / 2, 1 ) . '" y="0" width="' . round( $step, 1 ) . '" height="' . $h . '" fill="transparent"><title>' . esc_html( $title ) . '</title></rect>';
		}
		foreach ( $second as $date => $n ) {
			$other[] = round( $w * ( strtotime( $date . ' UTC' ) - $start ) / $span, 1 ) . ',' . round( $h - ( $h - 6 ) * $n / $max, 1 );
		}
		$from = strtok( $line[0], ',' );
		$to   = strtok( end( $line ), ',' );
		$line = implode( ' ', $line );
		return '<svg class="wpnl-line" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . esc_attr( $label ) . '">'
			. '<polygon points="' . $from . ',' . $h . ' ' . $line . ' ' . $to . ',' . $h . '" fill="#e0e7ff"/>'
			. '<polyline points="' . $line . '" fill="none" stroke="#4f46e5" stroke-width="2" vector-effect="non-scaling-stroke"/>'
			. ( count( $other ) > 1 ? '<polyline points="' . implode( ' ', $other ) . '" fill="none" stroke="#059669" stroke-width="2" stroke-dasharray="6 4" vector-effect="non-scaling-stroke"/>' : '' ) . $hover . '</svg>';
	}
}
