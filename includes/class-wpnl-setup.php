<?php
/**
 * Setup in three steps for a new site: rules for the theme and plugins of the site, a look at a real
 * page, and the choice between working and dry run. A site that already has settings never sees it by
 * itself; it can be opened from the settings page at any time.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Setup {

	/** Set when the plugin is installed on a site without settings (see wpnl_install_site()). */
	const OPTION = 'wpnl_setup';
	const STEPS  = 3;

	/**
	 * Should the setup open instead of the settings? Only on a new site whose settings nobody has
	 * changed in another way (settings form, import, WP-CLI, ...).
	 *
	 * @return bool
	 */
	public static function pending() {
		if ( ! get_option( self::OPTION ) ) {
			return false;
		}
		foreach ( WPNL_History::get() as $entry ) {
			if ( 'setup' !== $entry['source'] ) {
				return false;
			}
		}
		return true;
	}

	/** The setup was finished or skipped. */
	public static function finish() {
		delete_option( self::OPTION );
		delete_option( 'wpnl_welcome' );
	}

	/**
	 * Address of a step.
	 *
	 * @param int $step Step.
	 * @return string
	 */
	public static function url( $step = 1 ) {
		return admin_url( 'options-general.php?page=wpnoinlink&tab=setup&step=' . (int) $step );
	}

	/**
	 * Do what a button of the setup asks for.
	 *
	 * @param string $do rules | on | dry | skip.
	 * @return string Message key for the settings page, '' without a message, or 'step' to go on with step 2.
	 */
	public static function apply( $do ) {
		if ( 'rules' === $do ) {
			WPNL_Analyzer::add_rules( WPNL_Detector::missing_rules(), 'setup' );
			return 'step';
		}
		if ( 'on' === $do || 'dry' === $do ) {
			$s            = WPNL_Settings::get();
			$s['enabled'] = 1;
			$s['dry_run'] = 'dry' === $do ? 1 : 0;

			WPNL_History::$source = 'setup';
			update_option( WPNL_OPTION, $s );
			WPNL_History::$source = 'settings';
			WPNL_Settings::flush();
			self::finish();
			return 'setup_' . $do;
		}
		self::finish();
		return '';
	}

	/**
	 * Print a step.
	 *
	 * @param int $step Step.
	 */
	public static function render( $step ) {
		$step  = max( 1, min( self::STEPS, (int) $step ) );
		$names = array(
			1 => __( 'Your theme and plugins', 'wpnoinlink' ),
			2 => __( 'A look at a real page', 'wpnoinlink' ),
			3 => __( 'Start', 'wpnoinlink' ),
		);
		?>
		<section class="wpnl-card wpnl-setup" id="wpnl-setup">
			<?php WPNL_Admin::card_head( 'dashicons-flag', __( 'Setup in three steps', 'wpnoinlink' ), __( 'The recommended settings are in place already. These steps check that they fit this site; you can skip them at any time.', 'wpnoinlink' ) ); ?>
			<ol class="wpnl-steps">
				<?php foreach ( $names as $n => $name ) : ?>
					<li class="<?php echo esc_attr( $n < $step ? 'done' : ( $n === $step ? 'now' : '' ) ); ?>"<?php echo $n === $step ? ' aria-current="step"' : ''; ?>><?php echo esc_html( $name ); ?></li>
				<?php endforeach; ?>
			</ol>
			<?php
			if ( 1 === $step ) {
				self::step_rules();
			} elseif ( 2 === $step ) {
				self::step_page();
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wpnl_setup' ); ?>
				<input type="hidden" name="action" value="wpnl_setup">
				<?php
				if ( 3 === $step ) {
					self::step_start();
				}
				?>
				<p class="wpnl-setup-nav">
					<?php if ( 1 === $step && WPNL_Detector::missing_rules() ) : ?>
						<button type="submit" class="button button-primary" name="wpnl_do" value="rules"><?php esc_html_e( 'Add these rules and continue', 'wpnoinlink' ); ?></button>
						<a class="button" href="<?php echo esc_url( self::url( 2 ) ); ?>"><?php esc_html_e( 'Continue without them', 'wpnoinlink' ); ?></a>
					<?php elseif ( $step < self::STEPS ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( self::url( $step + 1 ) ); ?>"><?php esc_html_e( 'Continue', 'wpnoinlink' ); ?></a>
					<?php endif; ?>
					<?php if ( $step > 1 ) : ?>
						<a class="button" href="<?php echo esc_url( self::url( $step - 1 ) ); ?>"><?php esc_html_e( 'Back', 'wpnoinlink' ); ?></a>
					<?php endif; ?>
					<button type="submit" class="button-link wpnl-setup-skip" name="wpnl_do" value="skip"><?php esc_html_e( 'Skip and open the settings', 'wpnoinlink' ); ?></button>
				</p>
			</form>
		</section>
		<?php
	}

	/** Step 1: theme and plugins, and the rules they need. */
	private static function step_rules() {
		$items   = WPNL_Detector::detect();
		$missing = WPNL_Detector::missing_rules( $items );
		if ( ! $items ) {
			echo '<p>' . esc_html__( 'No theme or plugin was found that needs rules of its own. The ready-made rules for WooCommerce and WordPress are on; links they miss can be found later with “Scan the site” in the Tools tab.', 'wpnoinlink' ) . '</p>';
			return;
		}
		?>
		<ul class="wpnl-detect-list">
			<?php foreach ( $items as $item ) : ?>
				<li>
					<strong><?php echo esc_html( $item['name'] ); ?></strong>
					<?php if ( $item['missing'] ) : ?>
						<span class="wpnl-badge warn"><?php echo esc_html( sprintf( /* translators: %d: rules */ _n( '%d rule suggested', '%d rules suggested', count( $item['missing'] ), 'wpnoinlink' ), count( $item['missing'] ) ) ); ?></span>
						<code dir="ltr"><?php echo esc_html( implode( '  ', $item['missing'] ) ); ?></code>
					<?php elseif ( $item['rules'] ) : ?>
						<span class="wpnl-badge ok"><?php esc_html_e( 'covered', 'wpnoinlink' ); ?></span>
					<?php else : ?>
						<span class="wpnl-badge"><?php esc_html_e( 'no rules needed', 'wpnoinlink' ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="description">
			<?php echo $missing ? esc_html__( 'The suggested rules hide the filter, wishlist and compare links that these make.', 'wpnoinlink' ) : esc_html__( 'The rules that are on already cover all of them.', 'wpnoinlink' ); ?>
		</p>
		<?php
	}

	/** Step 2: hidden links of a real page, filled by admin.js like the live preview. */
	private static function step_page() {
		?>
		<div class="wpnl-preview" id="wpnl-preview">
			<p><?php esc_html_e( 'Choose a page of your site to see how many of its links are hidden from Google, and whether an important page is among them.', 'wpnoinlink' ); ?></p>
			<?php WPNL_Admin::preview_picker(); ?>
		</div>
		<?php
	}

	/** Step 3: work or only count. */
	private static function step_start() {
		$choices = array(
			'on'  => array( __( 'Switch on', 'wpnoinlink' ), __( 'Matching links are hidden from Google and their pages get noindex. Visitors notice nothing. Purge the cache of your CDN afterwards, if you use one.', 'wpnoinlink' ) ),
			'dry' => array( __( 'Dry run first', 'wpnoinlink' ), __( 'Nothing changes on the site: the plugin only counts what it would hide. After a few days, look at the numbers on the settings page and switch dry run off.', 'wpnoinlink' ) ),
		);
		?>
		<div class="wpnl-grid2">
			<?php foreach ( $choices as $key => $c ) : ?>
				<div class="wpnl-choice">
					<p><?php echo esc_html( $c[1] ); ?></p>
					<button type="submit" class="button button-large<?php echo 'on' === $key ? ' button-primary' : ''; ?>" name="wpnl_do" value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $c[0] ); ?></button>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
