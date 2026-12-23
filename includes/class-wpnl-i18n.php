<?php
/**
 * Interface language of the plugin: same as WordPress, or forced to English or Persian
 * in the settings, whatever the language of the site.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

/**
 * Interface language chosen in the settings ('' = same as WordPress).
 *
 * @return string
 */
function wpnl_ui_language() {
	$s = get_option( WPNL_OPTION, array() );
	return is_array( $s ) && in_array( $s['ui_language'] ?? '', array( 'fa_IR', 'en_US' ), true ) ? $s['ui_language'] : '';
}

/**
 * Text direction of the plugin: right to left only when its texts are translated. The WordPress.org edition
 * gets its translations from translate.wordpress.org, and English texts must stay left to right until then.
 *
 * @return string rtl|ltr
 */
function wpnl_ui_dir() {
	$lang = wpnl_ui_language();
	if ( 'en_US' === $lang || ( '' === $lang && ! is_rtl() ) ) {
		return 'ltr';
	}
	get_translations_for_domain( 'wpnoinlink' ); // Loads the language pack when no text was printed yet.
	return is_textdomain_loaded( 'wpnoinlink' ) ? 'rtl' : 'ltr';
}

class WPNL_I18n {

	/** Text domain, used to find language-pack files. */
	const DOMAIN = 'wpnoinlink';

	/** Register the hooks. */
	public static function init() {
		add_filter( 'override_load_textdomain', array( __CLASS__, 'override' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'load' ), 1 );
		add_filter( 'load_script_translation_file', array( __CLASS__, 'script_file' ), 10, 3 );
	}

	/**
	 * English is built in: when it is chosen, no translation file of the plugin may load
	 * (also not just-in-time).
	 *
	 * @param bool   $override Override.
	 * @param string $domain   Text domain.
	 * @return bool
	 */
	public static function override( $override, $domain ) {
		return 'wpnoinlink' === $domain && 'en_US' === wpnl_ui_language() ? true : $override;
	}

	/** Load the translation file that matches the chosen language. */
	public static function load() {
		$lang = wpnl_ui_language();
		if ( 'en_US' === $lang ) {
			unload_textdomain( 'wpnoinlink' );
		} elseif ( 'fa_IR' === $lang ) {
			unload_textdomain( 'wpnoinlink', true );
			// Bundled file, or the language pack from translate.wordpress.org when the plugin
			// comes without translation files. No locale argument: since WordPress 6.5
			// translations are looked up for the current locale only, so on an English site
			// the file must be loaded as en_US.
			$mo = WPNL_DIR . 'languages/wpnoinlink-fa_IR.mo';
			if ( ! is_readable( $mo ) ) {
				$mo = WP_LANG_DIR . '/plugins/' . self::DOMAIN . '-fa_IR.mo';
			}
			if ( is_readable( $mo ) ) {
				load_textdomain( 'wpnoinlink', $mo );
			}
		} else {
			// Same as WordPress: use the bundled file for the user's language when there is one,
			// otherwise WordPress loads translations from translate.wordpress.org by itself.
			$mo = WPNL_DIR . 'languages/wpnoinlink-' . determine_locale() . '.mo';
			if ( is_readable( $mo ) ) {
				load_textdomain( 'wpnoinlink', $mo );
			}
		}
	}

	/**
	 * Block-editor strings follow the same choice.
	 *
	 * @param string|false $file   Translation file.
	 * @param string       $handle Script handle.
	 * @param string       $domain Text domain.
	 * @return string|false
	 */
	public static function script_file( $file, $handle, $domain ) {
		$lang = wpnl_ui_language();
		if ( 'wpnoinlink' !== $domain || '' === $lang || ! is_string( $file ) ) {
			return $file;
		}
		return 'en_US' === $lang ? false : preg_replace( '~wpnoinlink-[a-zA-Z_]+-~', 'wpnoinlink-' . $lang . '-', $file );
	}
}
