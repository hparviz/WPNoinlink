<?php
/**
 * Rewrites <a href> elements that match the rules into crawler-invisible elements.
 *
 * <a href="/shop/?orderby=price" class="x">Price</a>
 *   becomes
 * <a data-wpnl="L3Nob3AvP29yZGVyYnk9cHJpY2U=" role="link" tabindex="0" class="x">Price</a>
 *
 * There is no href, so the URL is not discovered from the HTML/DOM; the click is
 * handled by assets/js/wpnoinlink.js.
 *
 * A link is always converted when it has the class "wpnl", the attribute
 * data-wpnl-hide (e.g. Elementor "Custom Attributes": data-wpnl-hide|1) or is
 * marked with the block-editor format (span.wpnl-mark). Class "wpnl-keep" opts out.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Converter {

	/** @var WPNL_Converter|null */
	private static $instance = null;

	/** @var int Number of links converted during this request. */
	public $count = 0;

	/** @var array rule => hits during this request. */
	public $rule_hits = array();

	/** @var bool Add data-wpnl-rule (matching rule) to converted links; used for administrators. */
	public $annotate = false;

	/** @var bool|null Dry run: count matching links but leave them untouched (null = from settings). */
	public $dry = null;

	/** @var string[] Converted URLs (first 500), used by the live preview. */
	public $hrefs = array();

	/** @var string[]|null */
	private $classes = null;

	/** @return WPNL_Converter */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Convert all matching links in an HTML document or fragment.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public function convert( $html ) {
		if ( ! is_string( $html ) || '' === $html || false === stripos( $html, '<a' ) ) {
			return $html;
		}

		// Never touch anything inside script/style/textarea/template blocks or HTML comments.
		$out = '';
		foreach ( self::split_blocks( $html ) as $i => $chunk ) {
			// Odd indexes are the protected blocks.
			$out .= ( 1 === $i % 2 ) ? $chunk : $this->convert_chunk( $chunk );
		}
		return $out;
	}

	/**
	 * Split HTML at its script, style, textarea and template elements and at its comments.
	 *
	 * Start and end are searched one after the other: a single pattern for the whole block hits
	 * pcre.backtrack_limit on a long one (1.5 MB of JSON-LD), and the page stayed unconverted.
	 *
	 * @param string $html  HTML.
	 * @param string $names Elements to split at, separated by |.
	 * @return string[] Even indexes: HTML between the blocks. Odd indexes: the blocks.
	 */
	public static function split_blocks( $html, $names = 'script|style|textarea|template' ) {
		$html   = (string) $html;
		$chunks = array();
		$start  = 0; // Start of the current chunk.
		$pos    = 0;
		$open   = array(); // Names without an end tag in the rest of the page.
		while ( preg_match( '~<(?:(' . $names . ')\b|!--)~i', $html, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
			$at   = $m[0][1];
			$pos  = $at + strlen( $m[0][0] );
			$name = isset( $m[1] ) ? strtolower( $m[1][0] ) : '--';
			if ( isset( $open[ $name ] ) ) {
				continue;
			}
			if ( ! preg_match( '--' === $name ? '~-->~' : '~</' . $name . '\s*>~i', $html, $end, PREG_OFFSET_CAPTURE, $pos ) ) {
				$open[ $name ] = true;
				continue;
			}
			$pos      = $end[0][1] + strlen( $end[0][0] );
			$chunks[] = substr( $html, $start, $at - $start );
			$chunks[] = substr( $html, $at, $pos - $at );
			$start    = $pos;
		}
		$chunks[] = substr( $html, $start );
		return $chunks;
	}

	/**
	 * Convert links in a plain HTML chunk.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function convert_chunk( $html ) {
		if ( false === stripos( $html, '<a' ) ) {
			return $html;
		}

		// Block-editor mark wrapping a link: <span class="wpnl-mark"><a …> → force that link.
		if ( false !== strpos( $html, 'wpnl-mark' ) ) {
			$marked = preg_replace( '~(<span\b[^>]*\bclass\s*=\s*["\'][^"\']*\bwpnl-mark\b[^"\']*["\'][^>]*>\s*)<a\b~i', '$1<a data-wpnl-hide="1"', $html );
			if ( null !== $marked ) {
				$html = $marked;
			}
		}

		$res = preg_replace_callback( '~<a(\s[^>]*)?>((?:[^<]++|<(?!/a\s*>))*+)</a\s*>~i', array( $this, 'replace_link' ), $html );
		return null === $res ? $html : $res;
	}

	/**
	 * Callback for a single <a>…</a>.
	 *
	 * @param array $m Regex match.
	 * @return string
	 */
	public function replace_link( $m ) {
		$attr_str = isset( $m[1] ) ? $m[1] : '';
		$inner    = $m[2];

		if ( '' === trim( $attr_str ) || false === stripos( $attr_str, 'href' ) ) {
			return $m[0];
		}

		$attrs = self::parse_attrs( $attr_str );
		if ( ! isset( $attrs['href'] ) || array_key_exists( 'data-wpnl', $attrs ) || array_key_exists( 'data-wpnl-dry', $attrs ) ) {
			return $m[0];
		}

		$href    = html_entity_decode( $attrs['href'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$classes = isset( $attrs['class'] ) ? preg_split( '/\s+/', strtolower( (string) $attrs['class'] ) ) : array();

		// Opt-out class and WordPress admin-bar links are never touched.
		if ( in_array( 'wpnl-keep', $classes, true ) || in_array( 'ab-item', $classes, true ) ) {
			return $m[0];
		}

		$rule = null;
		if ( in_array( 'wpnl', $classes, true ) || array_key_exists( 'data-wpnl-hide', $attrs ) || false !== strpos( $inner, 'wpnl-mark' ) ) {
			$rule = __( 'Manual (class/editor)', 'wpnoinlink' );
		} elseif ( array_intersect( $classes, $this->classes() ) ) {
			$rule = __( 'CSS class', 'wpnoinlink' );
		} else {
			$href_trim = trim( $href );
			if ( '' === $href_trim || '#' === $href_trim[0] ) {
				return $m[0];
			}
			$rule = WPNL_Rules::instance()->matched_rule( $href );
		}

		/**
		 * Final say on whether a link is converted.
		 *
		 * @param bool   $convert Whether to convert.
		 * @param string $href    Decoded URL.
		 * @param array  $attrs   Parsed attributes.
		 */
		if ( ! apply_filters( 'wpnl_should_convert', null !== $rule, $href, $attrs ) ) {
			return $m[0];
		}

		$key = null === $rule ? 'filter' : $rule;
		++$this->count;
		$this->rule_hits[ $key ] = ( isset( $this->rule_hits[ $key ] ) ? $this->rule_hits[ $key ] : 0 ) + 1;
		if ( count( $this->hrefs ) < 500 ) {
			$this->hrefs[] = $href;
		}

		if ( null === $this->dry ) {
			$this->dry = (bool) WPNL_Settings::value( 'dry_run' );
		}
		if ( $this->dry ) {
			// Dry run: keep the link; administrators get a marker for the admin-bar counter.
			return $this->annotate ? '<a data-wpnl-dry="' . esc_attr( $key ) . '"' . $attr_str . '>' . $inner . '</a>' : $m[0];
		}
		return $this->build( $href, $attrs, $inner, $key );
	}

	/**
	 * Build the replacement element.
	 *
	 * @param string $href  URL.
	 * @param array  $attrs Original attributes.
	 * @param string $inner Inner HTML.
	 * @param string $rule  Matching rule (for the admin-bar counter).
	 * @return string
	 */
	private function build( $href, $attrs, $inner, $rule = '' ) {
		$tag    = WPNL_Settings::value( 'output_tag' );
		$tag    = in_array( $tag, array( 'a', 'span', 'button' ), true ) ? $tag : 'a';
		$encode = (bool) WPNL_Settings::value( 'encode' );

		unset( $attrs['href'], $attrs['data-wpnl-hide'] );
		$target = isset( $attrs['target'] ) ? $attrs['target'] : null;
		if ( 'a' !== $tag ) {
			// Link-only attributes are invalid on span/button.
			unset( $attrs['target'], $attrs['rel'], $attrs['hreflang'], $attrs['download'], $attrs['ping'], $attrs['referrerpolicy'] );
			if ( null !== $target && '' !== $target ) {
				$attrs['data-wpnl-target'] = $target;
			}
		}

		$new = array( 'data-wpnl' => $encode ? base64_encode( $href ) : $href ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( ! $encode ) {
			$new['data-wpnl-raw'] = '1';
		}
		if ( $this->annotate && '' !== $rule ) {
			$new['data-wpnl-rule'] = $rule;
		}
		if ( 'button' === $tag ) {
			$new['type'] = 'button';
		} else {
			if ( ! isset( $attrs['role'] ) ) {
				$new['role'] = 'link';
			}
			if ( ! isset( $attrs['tabindex'] ) ) {
				$new['tabindex'] = '0';
			}
		}
		$attrs = $new + $attrs;

		$html = '<' . $tag;
		foreach ( $attrs as $name => $value ) {
			if ( null === $value ) {
				$html .= ' ' . $name;
			} else {
				// Values parsed from the source are already HTML-encoded; only our new values need escaping.
				$v     = isset( $new[ $name ] ) ? esc_attr( $value ) : str_replace( '"', '&quot;', $value );
				$html .= ' ' . $name . '="' . $v . '"';
			}
		}
		return $html . '>' . $inner . '</' . $tag . '>';
	}

	/**
	 * Turn converted links back into normal <a href> (used by the live preview, which
	 * may receive a page that the plugin already converted).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function unconvert( $html ) {
		$res = preg_replace_callback(
			'~<(a|span|button)(\s[^>]*?\bdata-wpnl\s*=\s*"[^"]*"[^>]*)>((?:[^<]++|<(?!/\1>))*+)</\1>~i',
			static function ( $m ) {
				$attrs = self::parse_attrs( $m[2] );
				$raw   = html_entity_decode( (string) $attrs['data-wpnl'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$href  = array_key_exists( 'data-wpnl-raw', $attrs ) ? $raw : (string) base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
				$rest  = preg_replace( '~\s(?:data-wpnl(?:-raw|-rule|-target)?|role|tabindex)\s*=\s*"[^"]*"~i', '', $m[2] );
				if ( 'button' === strtolower( $m[1] ) ) {
					$rest = preg_replace( '~\stype\s*=\s*"button"~i', '', $rest );
				}
				return '<a href="' . esc_attr( $href ) . '"' . $rest . '>' . $m[3] . '</a>';
			},
			(string) $html
		);
		return null === $res ? (string) $html : $res;
	}

	/**
	 * HTML with the links of a page that admin.js read in the browser. The browser sends them as data:
	 * firewalls of hosts refuse a request that contains a whole page, and large pages take too long.
	 *
	 * @param array $links List of [address, how many times, classes].
	 * @return string
	 */
	public static function links_html( array $links ) {
		$html = '';
		foreach ( array_slice( $links, 0, 3000 ) as $l ) {
			if ( ! is_array( $l ) || ! isset( $l[0] ) || ! is_scalar( $l[0] ) ) {
				continue;
			}
			$class = isset( $l[2] ) && is_scalar( $l[2] ) ? (string) $l[2] : '';
			$times = isset( $l[1] ) && is_scalar( $l[1] ) ? max( 1, min( 300, (int) $l[1] ) ) : 1;
			$html .= str_repeat( '<a href="' . esc_attr( (string) $l[0] ) . '"' . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>x</a>', $times );
		}
		return $html;
	}

	/**
	 * CSS classes from settings whose links are always converted.
	 *
	 * @return string[]
	 */
	private function classes() {
		if ( null === $this->classes ) {
			$list          = preg_split( '/[\s,]+/', strtolower( (string) WPNL_Settings::value( 'classes' ) ) );
			$this->classes = array_values( array_filter( array_map( 'trim', (array) $list ) ) );
		}
		return $this->classes;
	}

	/**
	 * Parse an attribute string. Returns name => raw (still entity-encoded) value, or null for boolean attributes.
	 *
	 * @param string $str Attributes.
	 * @return array
	 */
	public static function parse_attrs( $str ) {
		$attrs = array();
		if ( preg_match_all( '~([^\s=/>"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\'`=<]+)))?~', $str, $mm, PREG_SET_ORDER ) ) {
			foreach ( $mm as $a ) {
				$name = strtolower( $a[1] );
				if ( isset( $attrs[ $name ] ) || array_key_exists( $name, $attrs ) ) {
					continue; // First occurrence wins, like browsers.
				}
				if ( isset( $a[4] ) && '' !== $a[4] ) {
					$val = $a[4];
				} elseif ( isset( $a[3] ) && '' !== $a[3] ) {
					$val = $a[3];
				} elseif ( isset( $a[2] ) ) {
					$val = $a[2];
				} else {
					$val = null;
				}
				$attrs[ $name ] = $val;
			}
		}
		return $attrs;
	}
}
