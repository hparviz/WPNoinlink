<?php
/**
 * Reads a web-server access log (plain, .gz or .tar.gz) and sums up what Googlebot crawled.
 * Unlike the crawl report it also has the pages that a page cache answered without PHP.
 * The file is read once, line by line, and not kept.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Access_Log {

	/** Google's own networks for Googlebot; other addresses are checked by DNS. */
	const GOOGLE = array( '66.249.64.0/19', '2001:4860:4801::/48' );

	/** Most different addresses checked by DNS for one file. */
	const DNS_MAX = 20;

	/** Most different URLs kept in memory. */
	const URL_MAX = 50000;

	/** Combined log format: address, time, request, status, referrer, user agent. */
	const LINE = '~(?<![\w.:-])([0-9a-f.:]{3,45}) \S+ [^\[]{0,100}\[([^\]]{20,32})\] "(?:GET|HEAD) (\S+)[^"]*" (\d{3}) [^"]*"[^"]*" "([^"]*)"~i';

	/**
	 * Analyze a log file.
	 *
	 * @param string $path    File.
	 * @param int    $seconds Time limit.
	 * @return array|null Null when the file cannot be opened.
	 */
	public static function analyze( $path, $seconds = 20 ) {
		$gz = function_exists( 'gzopen' );
		$fh = $gz ? gzopen( $path, 'rb' ) : fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- large local file, read line by line.
		if ( ! $fh ) {
			return null;
		}
		$r     = array(
			'lines'      => 0,
			'agent'      => 0, // Lines with a Googlebot user agent.
			'parsed'     => 0,
			'unverified' => 0,
			'assets'     => 0,
			'pages'      => 0,
			'hidden'     => 0,
			'from'       => 0,
			'to'         => 0,
			'status'     => array(),
			'rules'      => array(),
			'complete'   => true,
		);
		$open  = array();
		$seen  = array();
		$ips   = array();
		$dns   = 0;
		$stop  = microtime( true ) + $seconds;
		$rules = WPNL_Rules::instance();
		$own   = self::host( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$base  = preg_replace( '~^(https?://[^/]+).*$~i', '$1', home_url( '/' ) );
		while ( false !== ( $line = $gz ? gzgets( $fh, 16384 ) : fgets( $fh, 16384 ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions, Generic.CodeAnalysis.AssignmentInCondition, WordPress.CodeAnalysis.AssignmentInCondition
			++$r['lines'];
			if ( 0 === $r['lines'] % 2000 && microtime( true ) > $stop ) {
				$r['complete'] = false;
				break;
			}
			if ( false === stripos( $line, 'Google' ) || ! preg_match( WPNL_Crawl_Log::GOOGLE_UA, $line ) ) {
				continue;
			}
			++$r['agent'];
			if ( ! preg_match( self::LINE, $line, $m, PREG_OFFSET_CAPTURE ) || ! preg_match( WPNL_Crawl_Log::GOOGLE_UA, $m[5][0] ) || ! filter_var( $m[1][0], FILTER_VALIDATE_IP ) ) {
				continue;
			}
			// Logs of several sites in one file start each line with the site name.
			if ( preg_match( '~([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})(?::\d+)?\s*$~i', substr( $line, 0, $m[1][1] ), $v ) && self::host( $v[1] ) !== $own ) {
				continue;
			}
			++$r['parsed'];
			$ip = $m[1][0];
			if ( ! isset( $ips[ $ip ] ) ) {
				$ips[ $ip ] = false;
				foreach ( self::GOOGLE as $range ) {
					$ips[ $ip ] = $ips[ $ip ] || WPNL_Crawl_Log::ip_in_range( $ip, $range );
				}
				if ( ! $ips[ $ip ] && $dns < self::DNS_MAX ) {
					++$dns;
					$ips[ $ip ] = WPNL_Crawl_Log::dns_check( $ip );
				}
			}
			if ( ! $ips[ $ip ] ) {
				++$r['unverified'];
				continue;
			}
			$path_q = $m[3][0];
			if ( preg_match( '~^[^?]*\.(css|js|mjs|map|json|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|mp4|webm|pdf|txt|xml)(\?|$)~i', $path_q ) ) {
				++$r['assets'];
				continue;
			}
			$url    = esc_url_raw( '/' === $path_q[0] ? $base . $path_q : $path_q );
			$date   = DateTime::createFromFormat( 'd/M/Y:H:i:s O', $m[2][0] );
			$time   = $date ? $date->getTimestamp() : 0;
			$status = (int) $m[4][0];
			++$r['pages'];
			$r['status'][ $status ] = ( $r['status'][ $status ] ?? 0 ) + 1;
			if ( $time ) {
				$r['from'] = $r['from'] ? min( $r['from'], $time ) : $time;
				$r['to']   = max( $r['to'], $time );
			}
			$rule = $rules->matched_rule( $url );
			if ( null === $rule ) {
				if ( count( $open ) < self::URL_MAX ) {
					$open[] = $url;
				}
				continue;
			}
			++$r['hidden'];
			$r['rules'][ $rule ] = ( $r['rules'][ $rule ] ?? 0 ) + 1;
			// Answers that make Google drop the URL (304 "not modified" and errors do not).
			if ( in_array( $status, array( 200, 301, 302, 307, 308, 404, 410 ), true ) && ( isset( $seen[ $url ] ) || count( $seen ) < self::URL_MAX ) ) {
				$seen[ $url ] = max( $seen[ $url ] ?? 0, $time );
			}
		}
		$gz ? gzclose( $fh ) : fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		arsort( $r['rules'] );
		ksort( $r['status'] );
		$r['ticked']  = $seen ? WPNL_Cleanup::mark( $seen ) : 0;
		$r['suggest'] = WPNL_Analyzer::suggest( $open, true );
		// Parameters that open real pages are no suggestions.
		$allowed               = WPNL_Rules::allowed_params();
		$r['suggest']['items'] = array_values(
			array_filter(
				$r['suggest']['items'],
				static function ( $item ) use ( $allowed ) {
					return 'section' !== $item['type'] && ! ( 'param' === $item['type'] && in_array( substr( $item['rule'], 1 ), $allowed, true ) );
				}
			)
		);
		return $r;
	}

	/**
	 * Host name without www.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private static function host( $host ) {
		return preg_replace( '~^www\.~', '', strtolower( $host ) );
	}
}
