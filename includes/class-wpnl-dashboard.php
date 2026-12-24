<?php
/**
 * Dashboard widget: status, hidden links of the home page, Googlebot hits of the last
 * 7 days and the change since the plugin was installed.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Dashboard {

	/** Register the hooks. */
	public static function init() {
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'setup' ) );
	}

	/** Add the widget for administrators. */
	public static function setup() {
		if ( ! current_user_can( 'manage_options' ) || ! apply_filters( 'wpnl_dashboard_widget', true ) ) {
			return;
		}
		wp_add_dashboard_widget( 'wpnl_dashboard', 'WPNoinlink', array( __CLASS__, 'render' ) );
	}

	/**
	 * Rows of the widget: label => value (plain text).
	 *
	 * @param array      $data  Result of WPNL_Report::data().
	 * @param array|null $count Result of WPNL_Admin::home_count().
	 * @return array
	 */
	public static function rows( array $data, $count ) {
		$rows = array();
		if ( $count ) {
			/* translators: 1: hidden links, 2: links on the home page */
			$value = sprintf( __( '%1$s of %2$s', 'wpnoinlink' ), number_format_i18n( $count['hidden'] ), number_format_i18n( $count['total'] ) );

			$rows[ __( 'Hidden links on the home page', 'wpnoinlink' ) ] = $value;
		}
		if ( WPNL_Settings::value( 'crawl_log' ) ) {
			$rows[ __( 'Googlebot requests in the last 7 days', 'wpnoinlink' ) ] = number_format_i18n( $data['week']['all'] );
			$rows[ __( 'of them to hidden URLs', 'wpnoinlink' ) ]               = number_format_i18n( $data['week']['matched'] );
			if ( ! empty( $data['compare'] ) && null !== $data['compare']['change'] ) {
				$c = $data['compare']['change'];
				$rows[ __( 'Hidden-URL hits per day since the start', 'wpnoinlink' ) ] = ( $c > 0 ? '+' : '' ) . number_format_i18n( $c, 0 ) . '%';
			}
		}
		if ( ! empty( $data['dry'] ) ) {
			$rows[ __( 'Dry run: links that would have been hidden', 'wpnoinlink' ) ] = number_format_i18n( $data['dry']['links'] );
		}
		if ( ! empty( $data['cleanup'] ) ) {
			/* translators: 1: URLs visited again, 2: all URLs */
			$rows[ __( 'Clean-up: old URLs Googlebot visited again', 'wpnoinlink' ) ] = sprintf( __( '%1$s of %2$s', 'wpnoinlink' ), number_format_i18n( $data['cleanup']['seen'] ), number_format_i18n( $data['cleanup']['total'] ) );
		}
		return $rows;
	}

	/** Widget body. */
	public static function render() {
		$base = admin_url( 'options-general.php?page=wpnoinlink' );
		if ( ! WPNL_Settings::value( 'enabled' ) ) {
			$state = array( 'warn', __( 'Off', 'wpnoinlink' ) );
		} elseif ( WPNL_Settings::value( 'dry_run' ) ) {
			$state = array( 'warn', __( 'Dry run (count only)', 'wpnoinlink' ) );
		} else {
			$state = array( 'ok', __( 'Active', 'wpnoinlink' ) );
		}
		$count = WPNL_Admin::home_count();
		$data  = WPNL_Report::data();
		$rows  = self::rows( $data, $count );
		$todo  = $data['cleanup'] ? WPNL_Cleanup::message( $data['cleanup']['state'] ) : '';
		?>
		<div dir="<?php echo esc_attr( WPNL_Admin::dir() ); ?>">
		<p><span class="wpnl-badge <?php echo esc_attr( $state[0] ); ?>" style="display:inline-block;padding:2px 8px;border-radius:10px;font-weight:600;background:<?php echo 'ok' === $state[0] ? '#d1fae5;color:#065f46' : '#fef3c7;color:#92400e'; ?>"><?php echo esc_html( $state[1] ); ?></span></p>
		<?php if ( ! $count && WPNL_Settings::value( 'enabled' ) ) : ?>
			<p id="wpnl-home-count"><?php esc_html_e( 'Counting the hidden links of the home page …', 'wpnoinlink' ); ?></p>
		<?php endif; ?>
		<?php if ( $rows ) : ?>
			<table class="widefat striped" style="border:0">
				<tbody>
				<?php foreach ( $rows as $label => $value ) : ?>
					<tr><td><?php echo esc_html( $label ); ?></td><td style="font-weight:600;white-space:nowrap" dir="<?php echo preg_match( '~^[+-]~', $value ) ? 'ltr' : 'auto'; ?>"><?php echo esc_html( $value ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<p id="wpnl-home-warn" style="padding:8px 10px;border-radius:6px;background:#fef3c7"<?php echo empty( $count['warn'] ) ? ' hidden' : ''; ?>><?php echo esc_html( $count['warn'] ?? '' ); ?></p>
		<?php if ( '' !== $data['google'] ) : ?>
			<p style="padding:8px 10px;border-radius:6px;background:#fef3c7"><?php echo esc_html( $data['google'] ); ?> <a href="<?php echo esc_url( $base . '&tab=crawl#wpnl-google' ); ?>"><?php esc_html_e( 'Solve this', 'wpnoinlink' ); ?></a></p>
		<?php endif; ?>
		<?php if ( '' !== $data['noindex'] ) : ?>
			<p style="padding:8px 10px;border-radius:6px;background:#fef3c7"><?php echo esc_html( $data['noindex'] ); ?> <a href="<?php echo esc_url( $base . '&tab=tools#wpnl-watch' ); ?>"><?php esc_html_e( 'Open', 'wpnoinlink' ); ?></a></p>
		<?php endif; ?>
		<?php if ( '' !== $todo ) : ?>
			<p style="padding:8px 10px;border-radius:6px;background:#fef3c7"><?php echo esc_html( $todo ); ?> <a href="<?php echo esc_url( $base . '&tab=tools#wpnl-cleanup' ); ?>"><?php esc_html_e( 'Open', 'wpnoinlink' ); ?></a></p>
		<?php endif; ?>
		<?php if ( '' !== $data['exports'] ) : ?>
			<p style="padding:8px 10px;border-radius:6px;background:#e0e7ff"><?php echo esc_html( $data['exports'] ); ?> <a href="<?php echo esc_url( $base . '&tab=tools#wpnl-exports' ); ?>"><?php esc_html_e( 'Open', 'wpnoinlink' ); ?></a></p>
		<?php endif; ?>
		<p>
			<a href="<?php echo esc_url( $base . '&tab=crawl' ); ?>"><?php esc_html_e( 'Open the Googlebot crawl report', 'wpnoinlink' ); ?></a>
			&nbsp;|&nbsp;
			<a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Settings', 'wpnoinlink' ); ?></a>
		</p>
		</div>
		<?php
	}
}
