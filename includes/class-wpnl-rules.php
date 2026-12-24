<?php
/**
 * URL rule matching.
 *
 * Rule syntax (one rule per line):
 *   ?param            URL has query parameter "param"          e.g. ?orderby
 *   ?param=value      parameter with a specific value          e.g. ?color=black
 *   ?filter_*         wildcards (*) allowed in name and value
 *   /path/*           path pattern, relative to the site home  e.g. /cart*  (a leading * matches any prefix, e.g. "*" + "/feed/")
 *   regex:PATTERN     PCRE regex tested against the absolute URL (no delimiters)
 *
 * Paths are compared without the WPML/Polylang language prefix (/en/cart/ → /cart/).
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Rules {

	/** Name of the "hide all other parameters" rule in reports and in the URL tester. */
	const OTHER_PARAMS = '?*';

	/** @var array|null List of [raw, compiled] include rules. */
	private $include = null;

	/** @var array|null List of [raw, compiled] exclude rules. */
	private $exclude = null;

	/** @var array Per-request result cache: url => matched raw rule or null. */
	private $memo = array();

	/** @var WPNL_Rules|null */
	private static $instance = null;

	/** @var string[]|null */
	private static $lang_prefixes = null;

	/** @return WPNL_Rules */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Reset compiled rules (after settings change). */
	public static function reset() {
		self::$instance = null;
	}

	/**
	 * All active include rules as raw strings.
	 *
	 * @return string[]
	 */
	public function raw_include_rules() {
		$rules   = array();
		$presets = WPNL_Settings::presets();
		foreach ( (array) WPNL_Settings::value( 'presets' ) as $key ) {
			if ( isset( $presets[ $key ] ) ) {
				$rules = array_merge( $rules, $presets[ $key ]['rules'] );
			}
		}
		$rules = array_merge( $rules, WPNL_Settings::lines( WPNL_Settings::value( 'custom_rules' ) ) );
		return array_values( array_unique( (array) apply_filters( 'wpnl_rules', $rules ) ) );
	}

	/**
	 * Exclude rules as raw strings.
	 *
	 * @return string[]
	 */
	public function raw_exclude_rules() {
		return array_values( (array) apply_filters( 'wpnl_exclude_rules', WPNL_Settings::lines( WPNL_Settings::value( 'exclude_rules' ) ) ) );
	}

	/** Compile rules lazily. */
	private function compile() {
		if ( null !== $this->include ) {
			return;
		}
		$this->include = array();
		$this->exclude = array();
		foreach ( $this->raw_include_rules() as $raw ) {
			$c = self::compile_rule( $raw );
			if ( $c ) {
				$this->include[] = array( $raw, $c );
			}
		}
		// Last, so that a more specific rule is the one shown in reports.
		if ( WPNL_Settings::value( 'other_params' ) ) {
			$this->include[] = array( self::OTHER_PARAMS, array( 'other', array_map( array( __CLASS__, 'wildcard' ), self::allowed_params() ) ) );
		}
		foreach ( $this->raw_exclude_rules() as $raw ) {
			// "/brand/samsung/?": this page without parameters. Only for exceptions, where it matched nothing before 1.17.
			$c = '?' === substr( $raw, -1 ) && preg_match( '~^[/*]~', $raw ) ? array( 'path', self::wildcard( substr( $raw, 0, -1 ) ), true ) : self::compile_rule( $raw );
			if ( $c ) {
				$this->exclude[] = array( $raw, $c );
			}
		}
	}

	/**
	 * Parameters that "hide all other parameters" leaves alone: the ones that open real WordPress
	 * pages or a variation of a product (always), and the list from the settings.
	 *
	 * @return string[] Names, * allowed.
	 */
	public static function allowed_params() {
		$names = array( 'p', 'page_id', 'attachment_id', 'post_type', 'name', 'pagename', 'cat', 'category_name', 'tag', 'taxonomy', 'term', 'author', 'author_name', 'year', 'monthnum', 'day', 'm', 'w', 'paged', 'page', 'attribute_*' );
		// Plain permalinks: products, categories and other content types open through their own parameter.
		if ( ! get_option( 'permalink_structure' ) ) {
			foreach ( array_merge( get_post_types( array( 'public' => true ), 'objects' ), get_taxonomies( array( 'public' => true ), 'objects' ) ) as $type ) {
				if ( ! empty( $type->query_var ) && is_string( $type->query_var ) ) {
					$names[] = $type->query_var;
				}
			}
		}
		$names = array_merge( $names, WPNL_Settings::param_names( WPNL_Settings::value( 'allowed_params' ) ) );
		/**
		 * Parameters that "hide all other parameters" leaves alone.
		 *
		 * @param string[] $names Parameter names; * is a wildcard.
		 */
		return array_values( array_unique( array_filter( array_map( 'strval', (array) apply_filters( 'wpnl_allowed_params', $names ) ) ) ) );
	}

	/**
	 * Compile a single rule.
	 *
	 * @param string $rule Raw rule.
	 * @return array|null
	 */
	public static function compile_rule( $rule ) {
		$rule = trim( (string) $rule );
		if ( '' === $rule ) {
			return null;
		}

		if ( 0 === stripos( $rule, 'regex:' ) ) {
			$re = '~' . str_replace( '~', '\~', substr( $rule, 6 ) ) . '~iu';
			if ( false === @preg_match( $re, '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				return null;
			}
			return array( 'regex', $re );
		}

		if ( '?' === $rule[0] ) {
			$parts = explode( '=', substr( $rule, 1 ), 2 );
			if ( '' === $parts[0] ) {
				return null;
			}
			return array( 'param', self::wildcard( $parts[0] ), isset( $parts[1] ) ? self::wildcard( $parts[1] ) : null );
		}

		if ( '/' !== $rule[0] && '*' !== $rule[0] ) {
			$rule = '/' . $rule;
		}
		return array( 'path', self::wildcard( $rule ), false !== strpos( $rule, '?' ) );
	}

	/**
	 * Wildcard pattern → anchored, case-insensitive regex.
	 *
	 * @param string $pattern Pattern with * wildcards.
	 * @return string
	 */
	private static function wildcard( $pattern ) {
		$parts = array_map(
			static function ( $p ) {
				return preg_quote( $p, '~' );
			},
			explode( '*', $pattern )
		);
		return '~^' . implode( '.*', $parts ) . '$~iu';
	}

	/**
	 * Language prefixes of WPML / Polylang (e.g. en, de).
	 *
	 * @return string[]
	 */
	public static function language_prefixes() {
		if ( null !== self::$lang_prefixes ) {
			return self::$lang_prefixes;
		}
		if ( ! did_action( 'init' ) ) {
			return array();
		}
		$codes = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$codes = array_merge( $codes, (array) pll_languages_list( array( 'fields' => 'slug' ) ) );
		}
		$wpml = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML filter.
		if ( is_array( $wpml ) ) {
			$codes = array_merge( $codes, array_keys( $wpml ) );
		}
		$codes               = array_filter( array_map( 'strval', $codes ) );
		self::$lang_prefixes = array_values( array_unique( (array) apply_filters( 'wpnl_language_prefixes', $codes ) ) );
		return self::$lang_prefixes;
	}

	/**
	 * Path of a URL relative to the site home, decoded (Persian slugs work) and
	 * without the language prefix.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function relative_path( $url ) {
		$path      = (string) wp_parse_url( $url, PHP_URL_PATH );
		$home_path = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home_path && ( $path === $home_path || 0 === stripos( $path, $home_path . '/' ) ) ) {
			$path = substr( $path, strlen( $home_path ) );
		}
		$path = rawurldecode( $path );
		foreach ( self::language_prefixes() as $code ) {
			$prefix = '/' . $code;
			if ( 0 === strcasecmp( $path, $prefix ) || 0 === stripos( $path, $prefix . '/' ) ) {
				$path = substr( $path, strlen( $prefix ) );
				break;
			}
		}
		return '' === $path ? '/' : $path;
	}

	/**
	 * Absolute URL of the current request.
	 *
	 * @return string
	 */
	public static function current_url() {
		$scheme_host = preg_replace( '~^(https?://[^/]+).*$~i', '$1', home_url( '/' ) );
		$uri         = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		return $scheme_host . $uri;
	}

	/**
	 * Is this a script, style, picture, font or other file instead of a page? The web server answers
	 * these without WordPress, so they never carry the noindex of the plugin.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_file( $url ) {
		return (bool) preg_match( '~\.(?:m?js|css|map|json|jpe?g|png|gif|webp|avif|svg|ico|bmp|woff2?|ttf|otf|eot|mp[34]|m4[av]|webm|og[gv]|wav|mov|pdf|zip|rar|gz|docx?|xlsx?|pptx?|csv|txt)$~i', (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}

	/**
	 * Is the URL on this site?
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public static function is_internal( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return $host && self::host( $host ) === self::host( wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
	}

	/**
	 * Normalise a host for comparison.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private static function host( $host ) {
		$host = strtolower( (string) $host );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	/**
	 * Should this link URL be hidden from crawlers?
	 *
	 * @param string $url Decoded href value.
	 * @return bool
	 */
	public function matches( $url ) {
		return null !== $this->matched_rule( $url );
	}

	/**
	 * The include rule that matches the URL (after exclusions), or null.
	 *
	 * @param string $url URL.
	 * @return string|null
	 */
	public function matched_rule( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return null;
		}
		if ( array_key_exists( $url, $this->memo ) ) {
			return $this->memo[ $url ];
		}
		$this->compile();
		$result = $this->evaluate( $url );
		if ( count( $this->memo ) < 5000 ) {
			$this->memo[ $url ] = $result;
		}
		return $result;
	}

	/**
	 * Does one of these rules match the URL? Settings and exceptions play no part.
	 *
	 * @param string   $url   URL.
	 * @param string[] $rules Raw rules.
	 * @return bool
	 */
	public static function matches_any( $url, array $rules ) {
		$me   = self::instance();
		$info = $me->parse( $url );
		foreach ( $info ? $rules : array() as $raw ) {
			$c = self::compile_rule( $raw );
			if ( $c && $me->rule_matches( $c, $info ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where a rule is set: the names of the presets and boxes of the settings page.
	 *
	 * @param string $rule Raw rule.
	 * @return string[]
	 */
	public static function sources( $rule ) {
		$out     = array();
		$presets = WPNL_Settings::presets();
		foreach ( (array) WPNL_Settings::value( 'presets' ) as $key ) {
			if ( isset( $presets[ $key ] ) && in_array( $rule, $presets[ $key ]['rules'], true ) ) {
				$out[] = $presets[ $key ]['label'];
			}
		}
		if ( in_array( $rule, WPNL_Settings::lines( WPNL_Settings::value( 'custom_rules' ) ), true ) ) {
			$out[] = __( 'Custom rules', 'wpnoinlink' );
		}
		return $out;
	}

	/**
	 * Human readable explanation for the admin tester.
	 *
	 * @param string $url URL.
	 * @return array [matched(bool), reason(string)]
	 */
	public function explain( $url ) {
		$this->compile();
		$info = $this->parse( $url );
		if ( ! $info ) {
			return array( false, __( 'Invalid URL, or a mailto/tel/javascript/# link.', 'wpnoinlink' ) );
		}
		if ( ! $info['internal'] && ! WPNL_Settings::value( 'external' ) ) {
			return array( false, __( 'External link, and “Apply the rules to external links too” is off.', 'wpnoinlink' ) );
		}
		foreach ( $this->exclude as $rule ) {
			if ( $this->rule_matches( $rule[1], $info ) ) {
				return array( false, __( 'Matches the exception rule:', 'wpnoinlink' ) . ' ' . $rule[0] );
			}
		}
		foreach ( $this->include as $rule ) {
			if ( $this->rule_matches( $rule[1], $info ) ) {
				if ( 'other' === $rule[1][0] ) {
					/* translators: %s: URL parameter */
					return array( true, sprintf( __( 'Hidden by “Hide all other parameters too”; this parameter is not in the allowed list: %s', 'wpnoinlink' ), self::other_param( $rule[1][1], $info['params'] ) ) );
				}
				return array( true, __( 'Matches the rule:', 'wpnoinlink' ) . ' ' . $rule[0] );
			}
		}
		return array( false, __( 'Matches no rule; the link stays untouched.', 'wpnoinlink' ) );
	}

	/**
	 * Parse URL into the pieces rules need.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	private function parse( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || '#' === $url[0] || preg_match( '~^(mailto|tel|sms|javascript|data|whatsapp|skype):~i', $url ) ) {
			return null;
		}

		// Resolve relative URLs.
		if ( 0 === strpos( $url, '//' ) ) {
			$url = ( is_ssl() ? 'https:' : 'http:' ) . $url;
		} elseif ( ! preg_match( '~^[a-z][a-z0-9+.-]*:~i', $url ) ) {
			if ( '?' === $url[0] ) {
				$base = isset( $_SERVER['REQUEST_URI'] ) ? strtok( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), '?' ) : '/';
				$url  = $base . $url;
			}
			$scheme_host = preg_replace( '~^(https?://[^/]+).*$~i', '$1', home_url( '/' ) );
			$url         = $scheme_host . ( '/' === $url[0] ? '' : '/' ) . $url;
		}

		$parts = wp_parse_url( $url );
		if ( ! $parts || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return null;
		}

		$params = array();
		if ( ! empty( $parts['query'] ) ) {
			foreach ( explode( '&', $parts['query'] ) as $pair ) {
				if ( '' === $pair ) {
					continue;
				}
				$kv       = explode( '=', $pair, 2 );
				$params[] = array( urldecode( $kv[0] ), isset( $kv[1] ) ? urldecode( $kv[1] ) : '' );
			}
		}

		$path = self::relative_path( $url );

		return array(
			'url'      => $url,
			'internal' => self::is_internal( $url ),
			'path'     => $path,
			'pathq'    => $path . ( empty( $parts['query'] ) ? '' : '?' . urldecode( $parts['query'] ) ),
			'params'   => $params,
		);
	}

	/**
	 * Run include/exclude rules.
	 *
	 * @param string $url URL.
	 * @return string|null Matched raw rule.
	 */
	private function evaluate( $url ) {
		$info = $this->parse( $url );
		if ( ! $info ) {
			return null;
		}
		if ( ! $info['internal'] && ! WPNL_Settings::value( 'external' ) ) {
			return null;
		}
		foreach ( $this->exclude as $rule ) {
			if ( $this->rule_matches( $rule[1], $info ) ) {
				return null;
			}
		}
		foreach ( $this->include as $rule ) {
			if ( $this->rule_matches( $rule[1], $info ) ) {
				return $rule[0];
			}
		}
		return null;
	}

	/**
	 * First parameter that is not allowed, or null.
	 *
	 * @param string[] $allowed Regexes of allowed names.
	 * @param array[]  $params  List of [name, value].
	 * @return string|null
	 */
	private static function other_param( array $allowed, array $params ) {
		foreach ( $params as $p ) {
			if ( '' === $p[0] ) {
				continue;
			}
			foreach ( $allowed as $re ) {
				if ( preg_match( $re, $p[0] ) ) {
					continue 2;
				}
			}
			return $p[0];
		}
		return null;
	}

	/**
	 * Parameters of an address that "hide all other parameters" does not leave alone.
	 *
	 * @param string $url URL.
	 * @return string[] Names.
	 */
	public function unknown_params( $url ) {
		$info    = $this->parse( $url );
		$allowed = array_map( array( __CLASS__, 'wildcard' ), self::allowed_params() );
		$out     = array();
		foreach ( $info ? $info['params'] : array() as $p ) {
			if ( null !== self::other_param( $allowed, array( $p ) ) ) {
				$out[] = $p[0];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Test one compiled rule.
	 *
	 * @param array $rule Compiled rule.
	 * @param array $info Parsed URL.
	 * @return bool
	 */
	private function rule_matches( $rule, $info ) {
		switch ( $rule[0] ) {
			case 'regex':
				return (bool) preg_match( $rule[1], $info['url'] );

			case 'param':
				foreach ( $info['params'] as $p ) {
					if ( preg_match( $rule[1], $p[0] ) && ( null === $rule[2] || preg_match( $rule[2], $p[1] ) ) ) {
						return true;
					}
				}
				return false;

			case 'other':
				// Only this site's own URLs: parameters of other sites are none of our business.
				// Neither are files like script.js?ver=7.1: they are no pages, and WordPress cannot add noindex to them.
				return $info['internal'] && ! self::is_file( $info['url'] ) && null !== self::other_param( $rule[1], $info['params'] );

			case 'path':
				return (bool) preg_match( $rule[1], $rule[2] ? $info['pathq'] : $info['path'] );
		}
		return false;
	}
}
