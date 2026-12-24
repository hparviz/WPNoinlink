<?php
/**
 * Clean-up of old URLs: addresses Google already knows (a Search Console export) that the rules
 * hide are put in a temporary sitemap, so that Google crawls them again sooner and sees their
 * noindex. Verified Googlebot visits are ticked off; the sitemap ends by itself.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Cleanup {

	const OPTION = 'wpnl_cleanup';

	/** Last requests for the sitemap: 10 by Googlebot, real or not, and 5 by others. */
	const LOG = 'wpnl_cleanup_log';
	const SEEN   = 'wpnl_cleanup_seen';

	/** Most URLs in one clean-up. */
	const MAX = 5000;

	/** Days until the sitemap ends. */
	const DAYS = 90;

	/** Days after which a sitemap that Google has not read needs a look. */
	const UNREAD_DAYS = 14;

	/** Hooks. */
	public static function init() {
		// Before WordPress looks for a page: the sitemap needs no rewrite rule.
		add_action( 'wp_loaded', array( __CLASS__, 'serve' ), 0 );
	}

	/**
	 * Current clean-up, or null.
	 *
	 * @return array|null t, until, token, urls (key => URL), skipped (key => URL), actions (key => 1), over, read.
	 */
	public static function get() {
		$c = get_option( self::OPTION );
		if ( ! is_array( $c ) || ! isset( $c['urls'], $c['token'] ) ) {
			return null;
		}
		// Clean-ups started before 1.17.1 may hold files, which never get noindex: do not count them.
		foreach ( $c['urls'] as $key => $url ) {
			if ( WPNL_Rules::is_file( $url ) ) {
				unset( $c['urls'][ $key ] );
			}
		}
		return $c;
	}

	/**
	 * URLs Googlebot has crawled again since the start.
	 *
	 * @return array Key => time.
	 */
	public static function seen() {
		$s = get_option( self::SEEN, array() );
		return is_array( $s ) ? $s : array();
	}

	/**
	 * Identity of a URL: the same for www / no www, http / https and either way of encoding.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function key( $url ) {
		$p = wp_parse_url( (string) $url );
		$p = is_array( $p ) ? $p : array();
		return substr( md5( preg_replace( '~^www\.~', '', strtolower( $p['host'] ?? '' ) ) . rawurldecode( $p['path'] ?? '/' ) . '?' . urldecode( $p['query'] ?? '' ) ), 0, 16 );
	}

	/**
	 * Does opening the URL do something (add to cart, log out …)? Google is not sent there.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_action( $url ) {
		return (bool) preg_match( '~[?&](add-to-cart|added-to-cart|remove_item|undo_item|add_to_wishlist|remove_from_wishlist|add_to_compare|wc-ajax|_wpnonce|action)(=|&|$)~i', (string) $url );
	}

	/**
	 * Start a clean-up, or add URLs to the running one.
	 *
	 * @param string[] $urls URLs of a Search Console export.
	 * @return int URLs in the clean-up now.
	 */
	public static function add( array $urls ) {
		$c = self::get();
		if ( ! $c ) {
			$c = array(
				't'       => time(),
				'token'   => substr( md5( wp_generate_password( 32, true, true ) ), 0, 16 ),
				'urls'    => array(),
				'skipped' => array(),
				'actions' => array(),
				'over'    => 0,
				'read'    => 0,
			);
		}
		$c['until'] = time() + self::DAYS * DAY_IN_SECONDS;
		foreach ( $urls as $url ) {
			$url = esc_url_raw( $url );
			if ( strlen( $url ) > 2000 || ! WPNL_Rules::is_internal( $url ) || WPNL_Rules::is_file( $url ) ) {
				continue;
			}
			$key = self::key( $url );
			unset( $c['skipped'][ $key ] );
			if ( isset( $c['urls'][ $key ] ) ) {
				continue;
			}
			if ( ! WPNL_Rules::instance()->matches( $url ) ) {
				if ( count( $c['skipped'] ) < 500 ) {
					$c['skipped'][ $key ] = $url;
				}
			} elseif ( self::is_action( $url ) ) {
				if ( count( $c['actions'] ) < self::MAX ) {
					$c['actions'][ $key ] = 1;
				}
			} elseif ( count( $c['urls'] ) >= self::MAX ) {
				++$c['over'];
			} else {
				$c['urls'][ $key ] = $url;
			}
		}
		update_option( self::OPTION, $c, false );
		return count( $c['urls'] );
	}

	/** End the clean-up and delete its data. */
	public static function clear() {
		delete_option( self::OPTION );
		delete_option( self::LOG );
		delete_option( self::SEEN );
	}

	/**
	 * Why the sitemap is off although a clean-up runs: without noindex on the URLs it would
	 * invite Google to index them.
	 *
	 * @return string '' when everything is fine, else disabled | dry_run | noindex.
	 */
	public static function blocker() {
		if ( ! WPNL_Settings::value( 'enabled' ) ) {
			return 'disabled';
		}
		if ( WPNL_Settings::value( 'dry_run' ) ) {
			return 'dry_run';
		}
		return WPNL_Settings::value( 'noindex_header' ) ? '' : 'noindex';
	}

	/**
	 * Where the clean-up stands, for the dashboard, the weekly report and Site Health.
	 *
	 * @return array|null state (empty | finished | ended | disabled | dry_run | noindex | unread | running),
	 *                    seen, total; null without a clean-up.
	 */
	public static function status() {
		$c = self::get();
		if ( ! $c ) {
			return null;
		}
		$out     = array(
			'state' => 'running',
			'seen'  => count( array_intersect_key( self::seen(), $c['urls'] ) ),
			'total' => count( $c['urls'] ),
		);
		$blocker = self::blocker();
		if ( ! $c['urls'] ) {
			$out['state'] = 'empty';
		} elseif ( ! self::pending( $c, 1 ) ) {
			$out['state'] = 'finished';
		} elseif ( time() >= $c['until'] ) {
			$out['state'] = 'ended';
		} elseif ( '' !== $blocker ) {
			$out['state'] = $blocker;
		} elseif ( ! $c['read'] && time() - $c['t'] >= self::UNREAD_DAYS * DAY_IN_SECONDS ) {
			$out['state'] = in_array( 'claim', array_column( self::requests(), 'w' ), true ) ? 'unproven' : 'unread';
		}
		return $out;
	}

	/**
	 * What to do in a state.
	 *
	 * @param string $state State of status().
	 * @return string '' when there is nothing to do.
	 */
	public static function message( $state ) {
		switch ( $state ) {
			case 'empty':
				return __( 'No URL of the list is hidden by your rules, so there is nothing to clean up.', 'wpnoinlink' );
			case 'finished':
				return __( 'The sitemap has ended. Remove it from Search Console and delete the clean-up in the Tools tab.', 'wpnoinlink' );
			case 'ended':
				return __( 'The 90 days are over and the sitemap has ended. Upload a new export to go on with the rest.', 'wpnoinlink' );
			case 'disabled':
				return __( 'The sitemap is paused: link conversion is off, so these URLs get no noindex.', 'wpnoinlink' );
			case 'dry_run':
				return __( 'The sitemap is paused: in dry run these URLs get no noindex.', 'wpnoinlink' );
			case 'noindex':
				return __( 'The sitemap is paused: “noindex on matching URLs” is off in the settings.', 'wpnoinlink' );
			case 'unread':
				/* translators: %d: days */
				return sprintf( __( 'Google has not read the sitemap in %d days. Check in Search Console → Sitemaps that its address was submitted without a mistake.', 'wpnoinlink' ), self::UNREAD_DAYS );
			case 'unproven':
				return __( 'Someone calling itself Googlebot read the sitemap, but it could not be confirmed as Google. Check “Is Google recognised?” in the Googlebot crawl report tab.', 'wpnoinlink' );
		}
		return '';
	}

	/**
	 * Last requests for the sitemap, newest first.
	 *
	 * @return array[] t (time), w (google | claim | other), c (status code), n (URLs), ms (time until the answer was ready).
	 */
	public static function requests() {
		$log = get_option( self::LOG );
		return is_array( $log ) ? $log : array();
	}

	/**
	 * Remember a request for the sitemap.
	 *
	 * @param array $row Row of requests().
	 */
	private static function note( array $row ) {
		$left = array( 10, 5 );
		$log  = array();
		foreach ( array_merge( array( $row ), self::requests() ) as $r ) {
			if ( $left[ 'other' === $r['w'] ? 1 : 0 ]-- > 0 ) {
				$log[] = $r;
			}
		}
		update_option( self::LOG, $log, false );
	}

	/**
	 * URLs Google still has to crawl again and that the rules hide now.
	 *
	 * @param array $c   Clean-up.
	 * @param int   $max Stop after this many; 0 = all.
	 * @return array Key => URL.
	 */
	public static function pending( array $c, $max = 0 ) {
		$rules = WPNL_Rules::instance();
		$out   = array();
		foreach ( array_diff_key( $c['urls'], self::seen() ) as $key => $url ) {
			if ( ! WPNL_Rules::is_file( $url ) && $rules->matches( $url ) ) {
				$out[ $key ] = $url;
				if ( $max && count( $out ) >= $max ) {
					break;
				}
			}
		}
		return $out;
	}

	/**
	 * Tick off URLs that Googlebot crawled again.
	 *
	 * @param array $hits URL => time of the visit.
	 * @return int Newly ticked off.
	 */
	public static function mark( array $hits ) {
		$c = self::get();
		if ( ! $c || '' !== self::blocker() ) {
			return 0;
		}
		$seen = self::seen();
		$new  = 0;
		foreach ( $hits as $url => $time ) {
			$key = self::key( $url );
			// Visits from before the clean-up do not count: noindex may not have been there yet.
			if ( isset( $c['urls'][ $key ] ) && ! isset( $seen[ $key ] ) && $time >= $c['t'] ) {
				$seen[ $key ] = (int) $time;
				++$new;
			}
		}
		if ( $new ) {
			update_option( self::SEEN, $seen, false );
		}
		return $new;
	}

	/**
	 * How fast Googlebot comes back.
	 *
	 * @param array $c Clean-up.
	 * @return array days (last 30 at most, 'Y-m-d' => URLs seen), week (URLs seen in the last 7 days),
	 *               left (URLs still open), need (days still needed, null when unknown), late (more than
	 *               the sitemap has left).
	 */
	public static function pace( array $c ) {
		$now  = time();
		$age  = max( 0, $now - (int) $c['t'] );
		$days = array();
		for ( $i = min( 29, (int) ceil( $age / DAY_IN_SECONDS ) ); $i >= 0; $i-- ) {
			$days[ gmdate( 'Y-m-d', $now - $i * DAY_IN_SECONDS ) ] = 0;
		}
		$week = 0;
		foreach ( array_intersect_key( self::seen(), $c['urls'] ) as $t ) {
			$d = gmdate( 'Y-m-d', (int) $t );
			if ( isset( $days[ $d ] ) ) {
				++$days[ $d ];
			}
			$week += $now - (int) $t < 7 * DAY_IN_SECONDS ? 1 : 0;
		}
		$left = count( self::pending( $c ) );
		$need = null;
		if ( $week && $age >= 3 * DAY_IN_SECONDS ) {
			$need = (int) ceil( $left / ( $week / min( 7, $age / DAY_IN_SECONDS ) ) );
		}
		return array(
			'days' => $days,
			'week' => $week,
			'left' => $left,
			'need' => $need,
			'late' => null !== $need && $now + $need * DAY_IN_SECONDS > $c['until'],
		);
	}

	/**
	 * Is noindex (or none, which includes it) among robots directives for all crawlers or Googlebot?
	 *
	 * @param string $directives Comma-separated directives.
	 * @return bool
	 */
	private static function has_noindex( $directives ) {
		return (bool) preg_match( '/(?:^|,)\s*(?:googlebot\s*:\s*)?(?:noindex|none)\s*(?:,|$)/i', $directives );
	}

	/**
	 * Does a page have noindex, in its header or its robots meta tag?
	 *
	 * @param string $robots X-Robots-Tag header.
	 * @param string $html   Page.
	 * @return bool
	 */
	public static function noindex( $robots, $html ) {
		if ( self::has_noindex( $robots ) ) {
			return true;
		}
		preg_match_all( '/<meta\b[^>]*>/i', $html, $m );
		foreach ( $m[0] as $tag ) {
			if ( preg_match( '/\bname\s*=\s*["\']?(robots|googlebot)\b/i', $tag ) && preg_match( '/\bcontent\s*=\s*["\']([^"\']*)/i', $tag, $value ) && self::has_noindex( $value[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * What an old URL answers, judged by what Google needs to drop it.
	 *
	 * @param int    $code     Status code.
	 * @param string $robots   X-Robots-Tag header.
	 * @param string $html     Start of the page.
	 * @param string $location Redirect target.
	 * @return array{0:bool,1:string} Fine or not, and why.
	 */
	public static function judge( $code, $robots, $html, $location = '' ) {
		if ( in_array( $code, array( 404, 410 ), true ) ) {
			return array( true, __( 'The page no longer exists; Google removes it.', 'wpnoinlink' ) );
		}
		if ( $code >= 300 && $code < 400 ) {
			/* translators: %s: URL */
			return array( false, sprintf( __( 'Redirects to %s, so Google does not see its noindex. That is only right if the old page is meant to be replaced.', 'wpnoinlink' ), rawurldecode( $location ) ) );
		}
		if ( 200 !== $code ) {
			return array( false, __( 'Google cannot read the page. Ask your host or CDN why it is refused.', 'wpnoinlink' ) );
		}
		return self::noindex( $robots, $html )
			? array( true, __( 'Opens and has noindex.', 'wpnoinlink' ) )
			: array( false, __( 'Opens without noindex, so Google keeps it. Purge the page cache; if that does not help, another plugin or the CDN removes the noindex.', 'wpnoinlink' ) );
	}

	/**
	 * Do two addresses differ only in http/https, www or a trailing slash?
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	public static function same_page( $a, $b ) {
		$keys = array();
		foreach ( array( $a, $b ) as $url ) {
			$p      = wp_parse_url( $url );
			$p      = is_array( $p ) ? $p : array();
			$keys[] = self::key( 'http://' . ( $p['host'] ?? '' ) . rtrim( $p['path'] ?? '', '/' ) . '/?' . ( $p['query'] ?? '' ) );
		}
		return $keys[0] === $keys[1];
	}

	/**
	 * Open an old URL like a visitor who is not logged in.
	 *
	 * @param string $url    URL of the clean-up.
	 * @param bool   $follow Follow one redirect to another spelling of the same address.
	 * @return array ok, code, text.
	 */
	public static function check_url( $url, $follow = true ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'limit_response_size' => 512 * 1024,
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- core filter.
			)
		);
		if ( is_wp_error( $res ) ) {
			return array(
				'ok'   => false,
				'code' => 0,
				'text' => __( 'The server could not open the page:', 'wpnoinlink' ) . ' ' . $res->get_error_message(),
			);
		}
		$code   = (int) wp_remote_retrieve_response_code( $res );
		$robots = wp_remote_retrieve_header( $res, 'x-robots-tag' );
		$to     = wp_remote_retrieve_header( $res, 'location' );
		$to     = is_array( $to ) ? (string) end( $to ) : (string) $to;
		if ( $follow && $code >= 300 && $code < 400 && '' !== $to ) {
			$next = WP_Http::make_absolute_url( $to, $url );
			if ( self::same_page( $next, $url ) ) {
				return self::check_url( $next, false );
			}
		}
		$answer = self::judge( $code, implode( ', ', (array) $robots ), (string) wp_remote_retrieve_body( $res ), $to );
		return array(
			'ok'   => $answer[0],
			'code' => $code,
			'text' => $answer[1],
		);
	}

	/**
	 * Address of the sitemap. The token keeps the list of old URLs out of sight.
	 *
	 * @param array $c Clean-up.
	 * @return string
	 */
	public static function sitemap_url( array $c ) {
		return home_url( get_option( 'permalink_structure' ) ? '/noinlink-old-urls-' . $c['token'] . '.xml' : '/?noinlink-old-urls-' . $c['token'] );
	}

	/**
	 * Sitemap XML.
	 *
	 * @param array $c    Clean-up.
	 * @param array $urls URLs.
	 * @return string
	 */
	public static function xml( array $c, array $urls ) {
		$date = gmdate( 'Y-m-d\TH:i:s\Z', (int) $c['t'] );
		$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $urls as $url ) {
			$out .= '<url><loc>' . esc_xml( $url ) . '</loc><lastmod>' . $date . "</lastmod></url>\n";
		}
		return $out . "</urlset>\n";
	}

	/** Answer a request for the sitemap; every other request returns at once. */
	public static function serve() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( ! preg_match( '~/\??noinlink-old-urls-([a-f0-9]{16})(\.xml)?$~', $uri, $m ) ) {
			return;
		}
		$c = self::get();
		if ( ! $c || ! hash_equals( $c['token'], $m[1] ) ) {
			if ( $c ) {
				// Google still asks for the address of an earlier clean-up.
				WPNL_Crawl_Log::check_google(
					static function ( $ok ) {
						if ( $ok ) {
							self::note( array( 't' => time(), 'w' => 'google', 'c' => 404, 'n' => 0, 'ms' => 0 ) );
						}
					},
					false
				);
			}
			return; // WordPress answers "not found".
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- constant of cache plugins.
		}
		do_action( 'litespeed_control_set_nocache', 'noinlink sitemap' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- LiteSpeed Cache.
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		$urls = '' === self::blocker() && time() < $c['until'] ? self::pending( $c ) : array();
		$xml  = $urls ? self::xml( $c, $urls ) : '';
		$time = isset( $_SERVER['REQUEST_TIME_FLOAT'] ) ? (float) $_SERVER['REQUEST_TIME_FLOAT'] : microtime( true );
		$row  = array(
			't'  => time(),
			'w'  => 'other',
			'c'  => $urls ? 200 : 410,
			'n'  => count( $urls ),
			'ms' => (int) round( 1000 * ( microtime( true ) - $time ) ),
		);
		if ( WPNL_Crawl_Log::is_google_ua() ) {
			WPNL_Crawl_Log::check_google(
				static function ( $ok ) use ( $row ) {
					$c = self::get();
					if ( ! $c ) {
						return;
					}
					self::note( array_merge( $row, array( 'w' => $ok ? 'google' : 'claim' ) ) );
					if ( $ok && 200 === $row['c'] ) {
						$c['read'] = $row['t'];
						update_option( self::OPTION, $c, false );
					}
				}
			);
		} else {
			self::note( $row );
		}
		if ( ! $urls ) {
			// Finished, ended or paused: an empty sitemap is not valid.
			status_header( 410 );
			exit;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML, every URL goes through esc_xml().
		exit;
	}
}
