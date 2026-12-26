<?php
/**
 * Information for support: versions, theme, plugins that matter here and the settings, as text to paste
 * into a question. The text is meant for public forums, so it never holds the address of the site,
 * e-mail addresses, IP addresses or the secret address of the clean-up sitemap.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Support {

	/** Settings that say who or where somebody is: only whether they are set. */
	const PRIVATE_KEYS = array( 'report_email', 'ip_proxies' );

	/**
	 * The text. Always in English: the person who answers may not read the language of the site.
	 *
	 * @return string
	 */
	public static function text() {
		$out = array();
		foreach ( self::sections() as $title => $rows ) {
			$out[] = '== ' . $title . ' ==';
			foreach ( $rows as $name => $value ) {
				$out[] = $name . ': ' . $value;
			}
			$out[] = '';
		}
		return self::scrub( trim( implode( "\n", $out ) ) );
	}

	/**
	 * Remove private data from a text, also when somebody wrote it in a rule.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function scrub( $text ) {
		$c = WPNL_Cleanup::get();
		if ( $c && '' !== (string) $c['token'] ) {
			$text = str_replace( (string) $c['token'], '[secret]', $text );
		}
		$host = preg_replace( '~^www\.~i', '', (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( '' !== $host ) {
			// Rules may have the host as a regular expression too: example\.com.
			$text = preg_replace( '~(?:www\\\\?\.)?' . str_replace( '\.', '\\\\?\.', preg_quote( $host, '~' ) ) . '~i', '[site]', $text );
		}
		$text = preg_replace( '~[\w.+-]+@[\w-]+(?:\.[\w-]+)+~u', '[e-mail]', $text );
		$text = preg_replace( '~(?<![\w.])(?:\d{1,3}\\\\?\.){3}\d{1,3}(?:/\d{1,2})?(?![\w.])~', '[IP]', $text );
		return (string) preg_replace( '~(?<![\w:])(?=[\da-f:]*:[\da-f]*:)(?:[\da-f]{1,4}:){2,7}(?::?[\da-f]{1,4}){0,6}:{0,2}(?:/\d{1,3})?(?![\w:])~i', '[IP]', $text );
	}

	/**
	 * Lines of the text.
	 *
	 * @return array Title => array( name => value ).
	 */
	private static function sections() {
		$s     = WPNL_Settings::get();
		$theme = wp_get_theme();
		$found = array();
		foreach ( WPNL_Detector::detect() as $item ) {
			$found[] = $item['name'] . ( $item['missing'] ? ' (rules missing: ' . implode( ' ', $item['missing'] ) . ')' : '' );
		}
		$cache = WPNL_Cache::active();
		$first = $s['enabled'] ? ( $s['dry_run'] ? 'dry run' : 'on' ) : 'off';
		$clean = WPNL_Cleanup::get();
		$watch = WPNL_Watch::get();
		$guard = WPNL_Guard::check();

		return array(
			'Versions' => array(
				class_exists( 'WPNL_Updater' ) ? 'WPNoinlink (GitHub edition)' : 'WPNoinlink (WordPress.org edition)' => WPNL_VERSION,
				'WordPress'   => get_bloginfo( 'version' ) . ( is_multisite() ? ' (multisite)' : '' ),
				'PHP'         => PHP_VERSION,
				'WooCommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : 'no',
				'Language'    => get_locale() . ( $s['ui_language'] ? ', plugin ' . $s['ui_language'] : '' ),
			),
			'Site'     => array(
				'Theme'                    => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $theme->parent() ? ' (child of ' . $theme->parent()->get( 'Name' ) . ' ' . $theme->parent()->get( 'Version' ) . ')' : '' ),
				'Known theme and plugins'  => $found ? implode( ', ', $found ) : 'none',
				'Page cache'               => $cache ? implode( ', ', $cache ) : 'none known',
				'Permalinks'               => get_option( 'permalink_structure' ) ? get_option( 'permalink_structure' ) : 'plain',
				'WP-Cron'                  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'off in wp-config.php' : 'on',
				'Search engines'           => get_option( 'blog_public' ) ? 'allowed' : 'discouraged in Settings > Reading',
			),
			'State'    => array(
				'Plugin'                    => $first,
				'Important pages hidden'    => count( $guard['risky'] ) . ( $guard['seo'] ? ', and by the noindex of ' . implode( ', ', array_keys( $guard['seo'] ) ) . ': ' . implode( ', ', array_merge( ...array_values( $guard['seo'] ) ) ) : '' ),
				'Googlebot recognition'     => WPNL_Crawl_Log::recognition()['state'],
				'Clean-up of old URLs'      => $clean ? count( $clean['urls'] ) . ' URLs, ' . count( WPNL_Cleanup::seen() ) . ' visited' : 'not used',
				'Background scan'           => WPNL_BgScan::state()['status'],
				'Last noindex check'        => $watch ? $watch['n'] . ' checked, ' . count( $watch['bad'] ) . ' without noindex' : 'none',
			),
			'Last site check' => WPNL_Checkup::summary(),
			'Settings that differ from the recommended ones' => self::changes( $s ),
		);
	}

	/**
	 * Settings that are not the recommended ones.
	 *
	 * @param array $s Settings.
	 * @return array
	 */
	private static function changes( array $s ) {
		$out = array();
		foreach ( WPNL_Settings::defaults() as $key => $default ) {
			$value = $s[ $key ] ?? $default;
			if ( in_array( $key, self::PRIVATE_KEYS, true ) ) {
				if ( '' !== (string) $value ) {
					$out[ $key ] = 'set (left out here)';
				}
				continue;
			}
			if ( 'presets' === $key ) {
				$off = array_diff( $default, (array) $value );
				$on  = array_diff( (array) $value, $default );
				if ( $off || $on ) {
					$out[ $key ] = trim( ( $on ? 'also on: ' . implode( ', ', $on ) . '; ' : '' ) . ( $off ? 'off: ' . implode( ', ', $off ) : '' ), '; ' );
				}
				continue;
			}
			if ( 'paged_noindex' === $key ) {
				if ( $value ) {
					$out[ $key ] = implode( ', ', (array) $value );
				}
				continue;
			}
			if ( is_string( $default ) && in_array( $key, array( 'custom_rules', 'exclude_rules', 'allowed_params' ), true ) ) {
				// Comments are personal notes and say nothing about how the plugin works.
				$lines = WPNL_Settings::lines( $value );
				if ( WPNL_Settings::lines( $default ) !== $lines ) {
					$out[ $key ] = $lines ? "\n  " . implode( "\n  ", $lines ) : 'empty';
				}
				continue;
			}
			if ( (string) $value !== (string) $default ) {
				$out[ $key ] = (string) $value;
			}
		}
		return $out ? $out : array( 'none' => 'all as recommended' );
	}

	/** Card in the Tools tab. */
	public static function render() {
		$org = ! class_exists( 'WPNL_Updater' );
		$url = $org ? 'https://wordpress.org/support/plugin/noinlink/' : 'https://github.com/' . WPNL_GITHUB_REPO . '/issues';
		?>
		<div class="card" id="wpnl-support">
			<h2 class="title"><?php esc_html_e( 'Information for support', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'Do you have a question or a problem? Copy this text into your message, so the versions and settings do not have to be asked for. It holds no site address, e-mail address, password, IP address or secret sitemap address.', 'wpnoinlink' ); ?></p>
			<textarea id="wpnl-support-text" rows="12" class="large-text code" dir="ltr" readonly><?php echo esc_textarea( self::text() ); ?></textarea>
			<p>
				<button type="button" class="button button-primary" id="wpnl-support-copy"><?php esc_html_e( 'Copy', 'wpnoinlink' ); ?></button>
				<a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ask a question', 'wpnoinlink' ); ?></a>
				<span id="wpnl-support-state" aria-live="polite"></span>
			</p>
			<p class="description"><?php esc_html_e( 'Your own rules are in the text. Read it before you post it in public.', 'wpnoinlink' ); ?></p>
		</div>
		<?php
	}
}
