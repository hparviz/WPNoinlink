<?php
/**
 * Optional automatic updates from GitHub releases.
 *
 * Releases come from the official repository (WPNL_GITHUB_REPO). Each GitHub Release whose tag (e.g. v1.3.0)
 * is newer than the installed version is offered as a normal WordPress update.
 * If the release has a .zip asset it is used, otherwise GitHub's source zip.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Updater {

	const SLUG      = 'wpnoinlink';
	const TRANSIENT = 'wpnl_gh_release';

	/** Hooks (can be turned off with the wpnl_github_updates filter). */
	public static function init() {
		if ( '' === self::repo() || ! apply_filters( 'wpnl_github_updates', true ) ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_folder' ), 10, 4 );
	}

	/** @return string owner/repo or empty. */
	private static function repo() {
		$repo = (string) apply_filters( 'wpnl_github_repo', WPNL_GITHUB_REPO );
		return preg_match( '~^[\w.-]+/[\w.-]+$~', $repo ) ? $repo : '';
	}

	/** @return string */
	private static function basename() {
		return plugin_basename( WPNL_FILE );
	}

	/**
	 * Latest release (cached).
	 *
	 * @return array Empty on failure.
	 */
	private static function release() {
		$cached = get_transient( self::TRANSIENT );
		// "Check again" on Dashboard > Updates skips the cache.
		$force = is_admin() && isset( $_GET['force-check'] ) && ! did_action( 'wpnl_release_fetched' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( is_array( $cached ) && ! $force ) {
			return $cached;
		}
		$res  = wp_remote_get(
			'https://api.github.com/repos/' . self::repo() . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'WPNoinlink-Updater',
				),
			)
		);
		$data = array();
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $json ) && ! empty( $json['tag_name'] ) ) {
				$package = $json['zipball_url'] ?? '';
				// Prefer the GitHub edition (wpnoinlink.zip); never take the WordPress.org edition.
				foreach ( (array) ( $json['assets'] ?? array() ) as $asset ) {
					if ( ! isset( $asset['name'], $asset['browser_download_url'] ) || ! preg_match( '~\.zip$~i', $asset['name'] ) || false !== stripos( $asset['name'], 'wordpress-org' ) ) {
						continue;
					}
					$package = $asset['browser_download_url'];
					if ( 'wpnoinlink.zip' === strtolower( $asset['name'] ) ) {
						break;
					}
				}
				$data = array(
					'version' => ltrim( (string) $json['tag_name'], 'vV' ),
					'package' => (string) $package,
					'url'     => (string) ( $json['html_url'] ?? '' ),
					'body'    => (string) ( $json['body'] ?? '' ),
					'date'    => (string) ( $json['published_at'] ?? '' ),
					'checked' => time(),
				);
			}
		}
		set_transient( self::TRANSIENT, $data, $data ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		do_action( 'wpnl_release_fetched', $data );
		return $data;
	}

	/**
	 * Ask GitHub now, skipping both caches, and refresh WordPress's update list.
	 *
	 * @return array Latest release, empty on failure.
	 */
	public static function refresh() {
		delete_transient( self::TRANSIENT );
		delete_site_transient( 'update_plugins' );
		$rel = self::release();
		if ( function_exists( 'wp_update_plugins' ) ) {
			wp_update_plugins();
		}
		return $rel;
	}

	/**
	 * Inject update info.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function check( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}
		$rel = self::release();
		if ( ! $rel || empty( $rel['package'] ) ) {
			return $transient;
		}
		$item = (object) array(
			'id'          => self::basename(),
			'slug'        => self::SLUG,
			'plugin'      => self::basename(),
			'new_version' => $rel['version'],
			'url'         => $rel['url'],
			'package'     => $rel['package'],
		);
		if ( version_compare( $rel['version'], WPNL_VERSION, '>' ) ) {
			$transient->response[ self::basename() ] = $item;
		} else {
			$transient->no_update[ self::basename() ] = $item;
		}
		return $transient;
	}

	/**
	 * "View details" popup.
	 *
	 * @param mixed  $result Result.
	 * @param string $action Action.
	 * @param object $args   Args.
	 * @return mixed
	 */
	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$rel = self::release();
		if ( ! $rel ) {
			return $result;
		}
		return (object) array(
			'name'          => 'WPNoinlink',
			'slug'          => self::SLUG,
			'version'       => $rel['version'],
			'author'        => '<a href="https://hparviz.ir">' . esc_html__( 'Hamid Parviz', 'wpnoinlink' ) . '</a>',
			'homepage'      => 'https://github.com/' . self::repo(),
			'last_updated'  => $rel['date'],
			'download_link' => $rel['package'],
			'sections'      => array(
				'changelog' => wpautop( esc_html( $rel['body'] ) ),
			),
		);
	}

	/**
	 * GitHub zips extract to "owner-repo-hash/"; rename to "wpnoinlink/".
	 *
	 * @param string      $source        Extracted folder.
	 * @param string      $remote_source Parent folder.
	 * @param WP_Upgrader $upgrader      Upgrader.
	 * @param array       $hook_extra    Extra.
	 * @return string|WP_Error
	 */
	public static function fix_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( empty( $hook_extra['plugin'] ) || self::basename() !== $hook_extra['plugin'] ) {
			return $source;
		}
		$target = trailingslashit( $remote_source ) . self::SLUG . '/';
		if ( trailingslashit( $source ) === $target ) {
			return $source;
		}
		if ( $wp_filesystem && $wp_filesystem->move( $source, $target, true ) ) {
			return $target;
		}
		return new WP_Error( 'wpnl_rename', 'Could not rename the update folder.' );
	}
}
