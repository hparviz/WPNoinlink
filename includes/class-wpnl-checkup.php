<?php
/**
 * Site check: opens a few pages like a visitor who is not logged in and says whether the links are hidden,
 * an old copy comes from a cache, the right pages have noindex and the server is quick enough.
 *
 * The browser of the administrator opens the pages, because it goes the same way as Google (through the CDN
 * and the cache of the host). When it cannot, the server opens them.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Checkup {

	const OPTION = 'wpnl_checkup';

	/** From this many seconds on, an answer is slow. */
	const SLOW = 4;

	/** Response headers that say which cache answered. */
	const HEADERS = array(
		'x-litespeed-cache'     => 'LiteSpeed',
		'x-qc-cache'            => 'QUIC.cloud',
		'cf-cache-status'       => 'Cloudflare',
		'ar-cache'              => 'ArvanCloud',
		'x-kinsta-cache'        => 'Kinsta',
		'x-varnish-cache'       => 'Varnish',
		'x-nginx-cache'         => 'nginx',
		'x-fastcgi-cache'       => 'nginx',
		'x-proxy-cache'         => 'nginx',
		'x-cache-status'        => 'nginx',
		'x-cache'               => '',
		'x-robots-tag'          => null,
	);

	/**
	 * Pages to check.
	 *
	 * @return array Key => [label, url, hidden] (hidden: the rules are meant to hide this page).
	 */
	public static function pages() {
		$pages = array( 'home' => array( __( 'Home page', 'wpnoinlink' ), home_url( '/' ) ) );
		$type  = 'post';
		$tax   = 'category';
		$extra = array( 'search' => array( __( 'Search results', 'wpnoinlink' ), home_url( '/?s=a' ) ) );
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$type          = 'product';
			$tax           = 'product_cat';
			$shop          = wc_get_page_permalink( 'shop' );
			$pages['shop'] = array( __( 'Shop', 'wpnoinlink' ), $shop );
			$extra         = array(
				'sort' => array( __( 'Sorted shop', 'wpnoinlink' ), add_query_arg( 'orderby', 'price', $shop ) ),
				'cart' => array( __( 'Cart', 'wpnoinlink' ), wc_get_page_permalink( 'cart' ) ),
			);
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'number'     => 1,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'hide_empty' => true,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$pages['category'] = array( __( 'Category', 'wpnoinlink' ) . ': ' . $term->name, get_term_link( $term ) );
		}
		$ids = get_posts(
			array(
				'post_type'   => $type,
				'numberposts' => 3,
				'fields'      => 'ids',
				'post_status' => 'publish',
			)
		);
		foreach ( $ids as $i => $id ) {
			$pages[ 'single' . ( $i + 1 ) ] = array( ( 'product' === $type ? __( 'Product', 'wpnoinlink' ) : __( 'Post', 'wpnoinlink' ) ) . ': ' . html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), get_permalink( $id ) );
		}

		$out  = array();
		$seen = array();
		foreach ( array( $pages, $extra ) as $hidden => $list ) {
			foreach ( $list as $key => $p ) {
				// A cart or sorted page that no rule hides is a choice of the owner: nothing to check.
				if ( ! is_string( $p[1] ) || '' === $p[1] || isset( $seen[ $p[1] ] ) || ( $hidden && ! WPNL_Rules::instance()->matches( $p[1] ) ) ) {
					continue;
				}
				$seen[ $p[1] ] = true;
				$out[ $key ]   = array(
					'label'  => $p[0],
					'url'    => $p[1],
					'hidden' => (bool) $hidden,
				);
			}
		}
		return $out;
	}

	/**
	 * Start a check: the state of the plugin itself and the list of pages.
	 *
	 * @param array $pages Result of pages().
	 * @return array
	 */
	public static function start( array $pages ) {
		update_option(
			self::OPTION,
			array(
				't'     => time(),
				'pages' => array(),
			),
			false
		);
		$list = array();
		foreach ( $pages as $key => $p ) {
			$list[] = array(
				'key'   => $key,
				'label' => $p['label'],
				'url'   => $p['url'],
			);
		}
		$site          = self::result( self::site_rows() );
		$site['label'] = __( 'Settings', 'wpnoinlink' );
		return array(
			'site'  => $site,
			'pages' => $list,
		);
	}

	/**
	 * State of the plugin itself.
	 *
	 * @return array Rows.
	 */
	private static function site_rows() {
		$rows = array();
		if ( ! WPNL_Settings::value( 'enabled' ) ) {
			$rows[] = array( 'bad', __( 'The plugin is switched off, so no link is hidden.', 'wpnoinlink' ) );
		} elseif ( WPNL_Settings::value( 'dry_run' ) ) {
			$rows[] = array( 'warn', __( 'Dry run is on: the plugin only counts, and Google still sees all links.', 'wpnoinlink' ) );
		} else {
			$rows[] = array( 'ok', __( 'The plugin is on.', 'wpnoinlink' ) );
		}
		if ( ! get_option( 'blog_public' ) ) {
			$rows[] = array( 'bad', __( '“Discourage search engines from indexing this site” is ticked in Settings › Reading. Google then drops the whole site.', 'wpnoinlink' ) );
		}
		$guard = WPNL_Guard::check();
		if ( $guard['risky'] ) {
			$rows[] = array( 'bad', WPNL_Guard::message( $guard['risky'] ) );
		}
		if ( $guard['seo'] ) {
			$rows[] = array( 'info', WPNL_Guard::seo_message( $guard['seo'] ) );
		}
		return $rows;
	}

	/**
	 * What the browser read from a page. The page itself stays in the browser.
	 *
	 * @param array $in code, sec, url, headers, robots (meta tag), hidden (number), links. Cleaned already.
	 * @return array Facts, see open().
	 */
	public static function from_browser( array $in ) {
		$text    = static function ( $v ) {
			return is_scalar( $v ) ? (string) $v : '';
		};
		$headers = array();
		foreach ( is_array( $in['headers'] ?? null ) ? $in['headers'] : array() as $name => $value ) {
			if ( array_key_exists( (string) $name, self::HEADERS ) ) {
				$headers[ $name ] = $text( $value );
			}
		}
		return array(
			'error'   => '',
			'code'    => (int) $text( $in['code'] ?? 0 ),
			'sec'     => (float) $text( $in['sec'] ?? 0 ),
			'url'     => $text( $in['url'] ?? '' ),
			'headers' => $headers,
			'hidden'  => (int) $text( $in['hidden'] ?? 0 ),
			'html'    => '<meta name="robots" content="' . esc_attr( $text( $in['robots'] ?? '' ) ) . '">' . WPNL_Converter::links_html( is_array( $in['links'] ?? null ) ? $in['links'] : array() ),
		);
	}

	/**
	 * Open a page from the server, without a login.
	 *
	 * @param string $url URL.
	 * @return array Facts: error, code, sec, url (after redirects), headers, hidden (hidden links), html.
	 */
	private static function open( $url ) {
		$start = microtime( true );
		$res   = wp_remote_get(
			$url,
			array(
				'timeout'     => 30,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			)
		);
		$out   = array(
			'error'   => '',
			'code'    => 0,
			'sec'     => microtime( true ) - $start,
			'url'     => $url,
			'headers' => array(),
			'hidden'  => 0,
			'html'    => '',
		);
		if ( is_wp_error( $res ) ) {
			$out['error'] = $res->get_error_message();
			return $out;
		}
		$out['code'] = (int) wp_remote_retrieve_response_code( $res );
		foreach ( array_keys( self::HEADERS ) as $name ) {
			$out['headers'][ $name ] = implode( ', ', (array) wp_remote_retrieve_header( $res, $name ) );
		}
		if ( isset( $res['http_response'] ) && $res['http_response'] instanceof WP_HTTP_Requests_Response ) {
			$out['url'] = (string) $res['http_response']->get_response_object()->url;
		}
		foreach ( WPNL_Converter::split_blocks( (string) wp_remote_retrieve_body( $res ) ) as $i => $chunk ) {
			$out['html'] .= 0 === $i % 2 ? $chunk : '';
		}
		$out['hidden'] = (int) preg_match_all( '~<[a-z]+\s[^>]*\bdata-wpnl\s*=~i', $out['html'] );
		return $out;
	}

	/**
	 * Check one page.
	 *
	 * @param string     $key  Key of pages().
	 * @param array      $page Item of pages().
	 * @param array|null $f    Facts from the browser (null: the server opens the page).
	 * @param array|null $copy Facts of the same page past the cache, when the browser was asked for them.
	 * @return array state and rows, or fresh: an address to open for $copy.
	 */
	public static function check( $key, array $page, $f = null, $copy = null ) {
		$server = null === $f;
		$f      = $server ? self::open( $page['url'] ) : $f;
		$j      = self::look( $f );
		$active = WPNL_Settings::value( 'enabled' ) && ! WPNL_Settings::value( 'dry_run' );
		$wrong  = $active && 200 === $f['code'] && ( $j['visible'] || ( $page['hidden'] && ! $j['noindex'] && WPNL_Settings::value( 'noindex_header' ) && ! self::moved( $page, $f ) ) );

		// Something is wrong: is it an old copy in a cache? An address nobody has opened before is not in it.
		if ( $wrong && null === $copy ) {
			$fresh = add_query_arg( 'wpnl_check', wp_rand( 100000, 999999 ), $page['url'] );
			if ( ! $server ) {
				return array( 'fresh' => $fresh );
			}
			$copy = self::open( $fresh );
		}
		$rows = self::rows( $key, $page, $f, $j, $wrong ? $copy : null, $active );
		$out  = self::result( $rows );

		$all                  = get_option( self::OPTION );
		$all                  = is_array( $all ) && isset( $all['pages'] ) ? $all : array(
			't'     => time(),
			'pages' => array(),
		);
		$all['pages'][ $key ] = $out['state'] . ', HTTP ' . $f['code'] . ', ' . $f['hidden'] . ' hidden, ' . $j['visible'] . ' missed' . ( $wrong && $copy ? ' (' . self::look( $copy )['visible'] . ' past the cache)' : '' ) . ', ' . ( $j['noindex'] ? 'noindex' : 'index' ) . ', ' . round( $f['sec'], 1 ) . ' s, cache: ' . ( self::caches( $f ) ? implode( ' + ', self::caches( $f ) ) : 'no hit' ) . ( $server ? ', opened by the server' : '' );
		update_option( self::OPTION, $all, false );
		return $out;
	}

	/**
	 * Did the page send the visitor to another page (an empty cart can lead to the shop)?
	 *
	 * @param array $page Item of pages().
	 * @param array $f    Facts.
	 * @return bool
	 */
	private static function moved( array $page, array $f ) {
		return '' !== $f['url'] && ! WPNL_Cleanup::same_page( $f['url'], $page['url'] );
	}

	/**
	 * Links the rules hide that are still normal links, and noindex.
	 *
	 * @param array $f Facts.
	 * @return array visible (number), example, noindex.
	 */
	private static function look( array $f ) {
		$conv      = new WPNL_Converter();
		$conv->dry = false;
		$conv->convert( $f['html'] );
		return array(
			'visible' => $conv->count,
			// Isolated: an address keeps its direction in right-to-left text.
			'example' => isset( $conv->hrefs[0] ) ? "\u{2068}" . rawurldecode( $conv->hrefs[0] ) . "\u{2069}" : '',
			'noindex' => WPNL_Cleanup::noindex( $f['headers']['x-robots-tag'] ?? '', $f['html'] ),
		);
	}

	/**
	 * Caches that answered.
	 *
	 * @param array $f Facts.
	 * @return string[]
	 */
	public static function caches( array $f ) {
		$out = array();
		foreach ( self::HEADERS as $name => $label ) {
			if ( null !== $label && preg_match( '~\b(hit|stale|updating|revalidated)\b~i', $f['headers'][ $name ] ?? '' ) ) {
				$out[] = '' !== $label ? $label : __( 'cache of the host or CDN', 'wpnoinlink' );
			}
		}
		// The general header often repeats what a more exact one says.
		return count( $out ) > 1 ? array_values( array_unique( array_diff( $out, array( __( 'cache of the host or CDN', 'wpnoinlink' ) ) ) ) ) : $out;
	}

	/**
	 * What to say about a page.
	 *
	 * @param string     $key    Key.
	 * @param array      $page   Item of pages().
	 * @param array      $f      Facts.
	 * @param array      $j      Result of look().
	 * @param array|null $copy   Facts past the cache, when something is wrong.
	 * @param bool       $active The plugin is on and not in dry run.
	 * @return array Rows: [state, text].
	 */
	private static function rows( $key, array $page, array $f, array $j, $copy, $active ) {
		if ( 200 !== $f['code'] ) {
			return array(
				$f['code']
					/* translators: %d: HTTP status code, for example 503 */
					? array( 'bad', sprintf( __( 'The page answers with error %d instead of opening. If you see the page normally, a firewall or a password stops visitors who are not logged in, and perhaps Google.', 'wpnoinlink' ), $f['code'] ) )
					: array( 'bad', __( 'The server could not open the page:', 'wpnoinlink' ) . ' ' . $f['error'] ),
			);
		}
		$rows   = array();
		$past   = $copy && 200 === $copy['code'] ? self::look( $copy ) : null;
		$caches = array_unique( array_merge( self::caches( $f ), WPNL_Cache::active() ) );
		$old    = sprintf(
			/* translators: %s: names of caches */
			__( 'An old copy from a cache is the cause: without the cache all is well. Purge it: %s. The cache of a host or CDN is purged in its own panel.', 'wpnoinlink' ),
			$caches ? implode( ', ', $caches ) : __( 'cache of the host or CDN', 'wpnoinlink' )
		);

		// Links.
		if ( $active && $j['visible'] ) {
			/* translators: 1: number of links, 2: address */
			$rows[] = array( 'bad', sprintf( _n( '%1$d link that should be hidden is still visible for Google: %2$s', '%1$d links that should be hidden are still visible for Google, for example %2$s', $j['visible'], 'wpnoinlink' ), $j['visible'], $j['example'] ) );
			if ( ! $past ) {
				$rows[] = array( 'warn', __( 'Purge all caches and check again. If it stays like this, another plugin or the theme is in the way: ask for help with “Information for support” at the bottom of this tab.', 'wpnoinlink' ) );
			} elseif ( $past['visible'] < $j['visible'] ) {
				$rows[] = array( 'warn', $old );
			} else {
				$rows[] = array( 'warn', __( 'It is not the cache: another plugin or the theme is in the way. Ask for help with “Information for support” at the bottom of this tab.', 'wpnoinlink' ) );
			}
		} elseif ( $active && $f['hidden'] ) {
			/* translators: %d: number of links */
			$rows[] = array( 'ok', sprintf( _n( '%d link is hidden from Google, and none was missed.', '%d links are hidden from Google, and none was missed.', $f['hidden'], 'wpnoinlink' ), $f['hidden'] ) );
		} elseif ( $active ) {
			$rows[] = array( 'info', __( 'No link on this page matches the rules.', 'wpnoinlink' ) );
		} else {
			/* translators: %d: number of links */
			$rows[] = array( 'info', sprintf( _n( '%d link on this page matches the rules.', '%d links on this page match the rules.', $j['visible'], 'wpnoinlink' ), $j['visible'] ) );
		}

		// Product links that the rules take away from the home page.
		if ( 'home' === $key ) {
			$count = WPNL_Admin::home_count();
			if ( ! empty( $count['warn'] ) ) {
				$rows[] = array( 'warn', $count['warn'] );
			}
		}

		// Index or noindex.
		$rule = WPNL_Rules::instance()->matched_rule( $page['url'] );
		$by   = null !== $rule && ! $page['hidden'] ? WPNL_SEO::noindexed( $page['url'] ) : null;
		if ( $page['hidden'] ) {
			if ( self::moved( $page, $f ) ) {
				/* translators: %s: address */
				$rows[] = array( 'info', sprintf( __( 'Leads to %s, so there is no noindex to check.', 'wpnoinlink' ), "\u{2068}" . rawurldecode( $f['url'] ) . "\u{2069}" ) );
			} elseif ( $j['noindex'] ) {
				$rows[] = array( 'ok', __( 'Has noindex, as it should: Google does not show it.', 'wpnoinlink' ) );
			} elseif ( ! $active || ! WPNL_Settings::value( 'noindex_header' ) ) {
				$rows[] = array( 'info', __( 'Has no noindex, because the plugin is off, in dry run, or its noindex is switched off in the settings.', 'wpnoinlink' ) );
			} else {
				$rows[] = array( 'bad', __( 'Has no noindex, so Google may show it.', 'wpnoinlink' ) );
				$rows[] = array( 'warn', $past && $past['noindex'] ? $old : __( 'Another plugin, the server or the CDN removes the noindex.', 'wpnoinlink' ) );
			}
		} elseif ( $by ) {
			/* translators: 1: SEO plugin, 2: name of a section, for example Categories */
			$rows[] = array( 'info', sprintf( __( 'Google does not show this page, because “%2$s” is set to noindex in %1$s. If that is on purpose, all is well.', 'wpnoinlink' ), $by['name'], $by['label'] ) );
		} elseif ( null !== $rule ) {
			/* translators: %s: rule */
			$rows[] = array( 'bad', sprintf( __( 'Your rule %s hides this page and gives it noindex. Add an exception for it.', 'wpnoinlink' ), $rule ) );
		} elseif ( $j['noindex'] ) {
			$seo    = class_exists( 'RankMath' ) ? 'Rank Math' : ( defined( 'WPSEO_VERSION' ) ? 'Yoast SEO' : __( 'your SEO plugin', 'wpnoinlink' ) );
			/* translators: %s: SEO plugin */
			$rows[] = array( 'warn', sprintf( __( 'Has noindex, so Google does not show it. It does not come from WPNoinlink: look in %s, at the settings of this page and of its content type. If it is on purpose, all is well.', 'wpnoinlink' ), $seo ) );
		} else {
			$rows[] = array( 'ok', __( 'Google may show this page (no noindex).', 'wpnoinlink' ) );
		}

		// Speed and cache.
		if ( $f['sec'] >= self::SLOW ) {
			/* translators: %s: seconds */
			$rows[] = array( 'warn', sprintf( __( 'The server took %s seconds to answer. Google opens fewer pages of a slow site: ask your host, or use a page cache.', 'wpnoinlink' ), number_format_i18n( $f['sec'], 0 ) ) );
		}
		if ( self::caches( $f ) ) {
			/* translators: %s: names of caches */
			$rows[] = array( 'info', sprintf( __( 'Came from the cache: %s', 'wpnoinlink' ), implode( ', ', self::caches( $f ) ) ) );
		}
		return $rows;
	}

	/**
	 * Rows with the worst state of them.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private static function result( array $rows ) {
		$states = array_column( $rows, 0 );
		$state  = 'ok';
		foreach ( array( 'warn', 'bad' ) as $s ) {
			$state = in_array( $s, $states, true ) ? $s : $state;
		}
		return array(
			'state' => $state,
			'rows'  => $rows,
		);
	}

	/**
	 * Last check for the support text: numbers only, no addresses.
	 *
	 * @return array Name => value.
	 */
	public static function summary() {
		$all = get_option( self::OPTION );
		if ( ! is_array( $all ) || empty( $all['pages'] ) ) {
			return array( 'none' => 'not used yet' );
		}
		return array( 'Date' => gmdate( 'Y-m-d H:i', (int) $all['t'] ) . ' UTC' ) + array_map( 'strval', $all['pages'] );
	}

	/** Card in the Tools tab, filled by admin.js. */
	public static function render() {
		?>
		<div class="card" id="wpnl-checkup">
			<h2 class="title"><?php esc_html_e( 'Check the site', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'Opens the home page, the shop, a category, a few products, the cart and a sorted page like a visitor who is not logged in. Then you see whether the links are hidden, a cache still shows an old copy, the right pages have noindex and the server is quick enough. Nothing is changed.', 'wpnoinlink' ); ?></p>
			<p>
				<button type="button" class="button button-primary" id="wpnl-checkup-run"><?php esc_html_e( 'Check now', 'wpnoinlink' ); ?></button>
				<span id="wpnl-checkup-state" aria-live="polite"></span>
			</p>
			<ul class="wpnl-cu-list" id="wpnl-checkup-list" hidden></ul>
			<p class="description"><?php esc_html_e( 'Save the settings first and purge the cache. On a slow server the check takes a minute or two; keep this page open.', 'wpnoinlink' ); ?></p>
		</div>
		<?php
	}
}
