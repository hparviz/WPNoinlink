<?php
/**
 * Suggested robots.txt: the text of the site without the lines that keep Google from
 * seeing the noindex of the hidden URLs, and the mistakes in it that nobody is told about.
 * Nothing is written; the administrator copies it.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Robots_Fix {

	/** Disallow lines of action URLs. WooCommerce adds the first one itself. */
	const ACTIONS = '~add-to-cart|add_to_wishlist~i';

	/** Folders without pages: every robot may be kept out of them. */
	const FOLDERS = '~^/wp-(admin|content|includes)\b~';

	/**
	 * Suggested text.
	 *
	 * @param string $txt     robots.txt of the site.
	 * @param bool   $actions Also take out the lines of action URLs (add to cart).
	 * @return array|null text, changes (list of [type, line]), whole (the whole site is blocked) and
	 *                    actions (lines of action URLs that could be taken out); null when it is no robots.txt
	 *                    or longer than Google reads.
	 */
	public static function suggest( $txt, $actions = false ) {
		list( $groups, $other, $lost ) = self::read( $txt );
		if ( ! $groups || strlen( (string) $txt ) > WPNL_Robots::LIMIT ) {
			return null;
		}
		$changes = array();
		foreach ( $lost as $line ) {
			$changes[] = array( 'lost', $line );
		}
		$groups  = self::merge( $groups, $changes );
		$google  = self::has( $groups, 'googlebot' ) ? 'googlebot' : '*';
		$out     = array(
			'whole'   => false,
			'actions' => array(),
		);

		// One line can hide behind another one, so look again after each change.
		for ( $i = 0; $i < 50; $i++ ) {
			$found = array();
			foreach ( WPNL_Robots::conflicts( self::text( $groups, array() ) ) as $c ) {
				$found[ $c['disallow'] ] = 1;
			}
			if ( isset( $found['/'] ) || isset( $found['/*'] ) ) {
				$out['whole'] = true; // On purpose, for example a site that is not open yet.
				break;
			}
			if ( ! $found ) {
				break;
			}
			foreach ( array_keys( $found ) as $pattern ) {
				$changes[] = array( 'noindex', 'Disallow: ' . $pattern );
			}
			$groups = self::remove( $groups, $google, array_map( 'strval', array_keys( $found ) ) );
		}

		if ( null !== WPNL_Rules::instance()->matched_rule( home_url( '/?add-to-cart=1' ) ) ) {
			foreach ( $groups as $g ) {
				foreach ( in_array( $google, $g['agents'], true ) ? $g['lines'] : array() as $l ) {
					if ( 'disallow' === $l['key'] && preg_match( self::ACTIONS, $l['val'] ) ) {
						$out['actions'][] = $l['val'];
					}
				}
			}
			if ( $actions ) {
				$groups = self::remove( $groups, $google, $out['actions'] );
			}
		}

		if ( ! $out['whole'] ) {
			$groups = self::drop_bots( $groups, $changes );
			if ( ! preg_match( '~^\s*sitemap\s*:~im', (string) $txt ) ) {
				$map = WPNL_BgScan::sitemap_urls();
				if ( $map ) {
					$other[]   = 'Sitemap: ' . $map[0];
					$changes[] = array( 'sitemap', 'Sitemap: ' . $map[0] );
				}
			}
		}
		$out['changes'] = $changes;
		$out['text']    = self::text( $groups, $other );
		return $out;
	}

	/**
	 * Mistakes that no robot reports: text after the size limit of Google, rules that belong to no
	 * robot, and robots with a block of their own that miss the lines for all robots.
	 *
	 * @param string|null $txt robots.txt of the site.
	 * @return array List of [type (size | lost | own), code, explanation].
	 */
	public static function mistakes( $txt ) {
		$seen                    = WPNL_Robots::seen( $txt );
		list( $groups, , $lost ) = self::read( $seen );
		$out                     = array();
		if ( ! $groups && ! $lost ) {
			return $out; // No robots.txt, for example an error page.
		}
		if ( strlen( (string) $txt ) > WPNL_Robots::LIMIT ) {
			$out[] = array(
				'size',
				'robots.txt: ' . number_format_i18n( ceil( strlen( $txt ) / 1024 ) ) . ' KB',
				/* translators: %s: line number */
				sprintf( __( 'Google reads only the first 500 KB. Everything from line %s on is ignored. Make the file shorter: one line with * can replace many lines.', 'wpnoinlink' ), number_format_i18n( count( preg_split( '~\r\n|\r|\n~', $seen ) ) ) ),
			);
		}
		if ( $lost ) {
			$code = array();
			foreach ( array_slice( $lost, 0, 10, true ) as $n => $line ) {
				$code[] = $n . ': ' . $line;
			}
			$out[] = array(
				'lost',
				implode( "\n", $code ) . ( count( $lost ) > 10 ? "\n…" : '' ),
				__( 'Robots ignore these lines, because no “User-agent” line stands above them. To make them work, put them below “User-agent: *”.', 'wpnoinlink' ),
			);
		}
		foreach ( self::missed( $groups ) as $patterns => $names ) {
			$list  = explode( "\n", $patterns );
			$out[] = array(
				'own',
				'User-agent: ' . implode( ', ', $names ) . "\nDisallow: " . implode( "\nDisallow: ", array_slice( $list, 0, 10 ) ) . ( count( $list ) > 10 ? "\n…" : '' ),
				__( 'A robot with a block of its own ignores the lines below “User-agent: *”. So these Disallow lines do not work for it. If you do not want that, repeat them in its block.', 'wpnoinlink' ),
			);
		}
		return $out;
	}

	/**
	 * Robots with a block of their own, by the lines for all robots that they miss.
	 *
	 * @param array $groups Groups.
	 * @return array Patterns (one per line) => names of robots.
	 */
	private static function missed( array $groups ) {
		$rules = array();
		$names = array();
		foreach ( $groups as $g ) {
			foreach ( $g['names'] as $name ) {
				// Google reads "googlebot/1.2" and "googlebot*" as "googlebot".
				$name          = preg_replace( '~^(\*|googlebot[a-z-]*).*$~i', '$1', $name );
				$key           = strtolower( $name );
				$names[ $key ] = $name;
				$rules        += array( $key => array() );
				foreach ( $g['lines'] as $l ) {
					if ( '' !== $l['val'] && in_array( $l['key'], array( 'allow', 'disallow' ), true ) ) {
						$rules[ $key ][] = array( $l['key'], $l['val'] );
					}
				}
			}
		}
		// All robots are kept out and some are let in: that is a choice, not a mistake.
		if ( empty( $rules['*'] ) || null !== WPNL_Robots::blocked_by( $rules['*'], '/' ) ) {
			return array();
		}
		$root   = preg_replace( '~^(https?://[^/]+).*$~i', '$1', home_url( '/' ) );
		$closed = array();
		$star   = array_slice( $rules['*'], 0, 200 );
		foreach ( $star as $r ) {
			$path = str_replace( array( '*', '$' ), array( 'x', '' ), $r[1] );
			if ( 'disallow' === $r[0] && ! preg_match( self::FOLDERS, $r[1] ) && ! preg_match( self::ACTIONS, $r[1] )
				&& null !== WPNL_Robots::blocked_by( $star, $path )
				&& null === WPNL_Rules::instance()->matched_rule( $root . $path ) // Hidden URLs should be open to Google.
				&& ! WPNL_Robots::conflicts( "User-agent: *\nDisallow: " . $r[1] ) ) {
				$closed[ $r[1] ] = $path;
			}
		}
		$out = array();
		foreach ( $rules as $key => $own ) {
			// These robots of Google never obey "User-agent: *".
			if ( '' === (string) $key || preg_match( '~^(\*|adsbot-google|mediapartners-google)~', $key ) ) {
				continue;
			}
			$open = array();
			foreach ( $closed as $pattern => $path ) {
				if ( null === WPNL_Robots::blocked_by( $own, $path ) && ! in_array( array( 'allow', (string) $pattern ), $own, true ) ) {
					$open[] = $pattern;
				}
			}
			if ( $open ) {
				$out[ implode( "\n", $open ) ][] = $names[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Groups of robots.txt with their comments, the lines that belong to no group (Sitemap) and
	 * the rules above the first User-agent line, which robots ignore.
	 *
	 * @param string $txt robots.txt.
	 * @return array groups, other lines and lost rules (line number => line).
	 */
	private static function read( $txt ) {
		$groups = array();
		$other  = array();
		$lost   = array();
		$notes  = array();
		$open   = false; // The last line was a User-agent line.
		foreach ( preg_split( '~\r\n|\r|\n~', (string) preg_replace( '~^\xEF\xBB\xBF~', '', (string) $txt ) ) as $i => $raw ) {
			$raw = trim( $raw );
			// The markers of Yoast SEO mean nothing in the new text.
			if ( '' === $raw || preg_match( '~^#[\s-]*((START|END) YOAST BLOCK)?$~', $raw ) ) {
				continue;
			}
			if ( '#' === $raw[0] || ! preg_match( '~^([a-z-]+)\s*:\s*([^#]*)~i', $raw, $m ) ) {
				$notes[] = $raw;
				continue;
			}
			$key = strtolower( $m[1] );
			$val = trim( $m[2] );
			if ( 'user-agent' === $key ) {
				if ( ! $open ) {
					$groups[] = array(
						'agents' => array(),
						'names'  => array(),
						'heads'  => array(),
						'lines'  => array(),
					);
				}
				$n                        = count( $groups ) - 1;
				$groups[ $n ]['agents'][] = strtolower( $val );
				$groups[ $n ]['names'][]  = $val;
				$groups[ $n ]['heads']    = array_merge( $groups[ $n ]['heads'], $notes, array( $raw ) );
				$open                     = true;
			} elseif ( ! $groups && in_array( $key, array( 'allow', 'disallow', 'crawl-delay' ), true ) ) {
				$lost[ $i + 1 ] = $raw; // At the end of the new text the last robot would obey it.
			} elseif ( ! $groups || in_array( $key, array( 'sitemap', 'host', 'clean-param' ), true ) ) {
				$other = array_merge( $other, $notes, array( $raw ) );
			} else {
				$groups[ count( $groups ) - 1 ]['lines'][] = array(
					'key'   => $key,
					'val'   => $val,
					'raw'   => $raw,
					'notes' => $notes,
				);
				$open                                      = false;
			}
			$notes = array();
		}
		return array( $groups, array_merge( $other, $notes ), $lost );
	}

	/**
	 * Robots join all "User-agent: *" blocks, and an empty Disallow says nothing next to other lines.
	 *
	 * @param array $groups  Groups.
	 * @param array $changes Changes so far.
	 * @return array
	 */
	private static function merge( array $groups, array &$changes ) {
		$first = null;
		foreach ( $groups as $n => $g ) {
			if ( array( '*' ) !== $g['agents'] ) {
				continue;
			}
			if ( null === $first ) {
				$first = $n;
				continue;
			}
			$groups[ $first ]['lines'] = array_merge( $groups[ $first ]['lines'], $g['lines'] );
			$changes[]                 = array( 'merged', 'User-agent: *' );
			unset( $groups[ $n ] );
		}
		if ( null !== $first ) {
			$lines = array();
			foreach ( $groups[ $first ]['lines'] as $l ) {
				if ( 'disallow' !== $l['key'] || '' !== $l['val'] ) {
					$lines += array( $l['key'] . ':' . $l['val'] => $l );
				}
			}
			$groups[ $first ]['lines'] = array_values( $lines );
		}
		return array_values( $groups );
	}

	/**
	 * Without the Disallow lines that Google obeys.
	 *
	 * @param array    $groups   Groups.
	 * @param string   $agent    Robot.
	 * @param string[] $patterns Patterns.
	 * @return array
	 */
	private static function remove( array $groups, $agent, array $patterns ) {
		foreach ( $groups as $n => $g ) {
			if ( ! in_array( $agent, $g['agents'], true ) ) {
				continue;
			}
			$groups[ $n ]['lines'] = array_values(
				array_filter(
					$g['lines'],
					static function ( $l ) use ( $patterns ) {
						return 'disallow' !== $l['key'] || ! in_array( $l['val'], $patterns, true );
					}
				)
			);
		}
		return $groups;
	}

	/**
	 * Without the blocks that only let a robot in. A robot with its own block ignores "User-agent: *",
	 * so such a block opens the folders that are closed there.
	 *
	 * @param array $groups  Groups.
	 * @param array $changes Changes so far.
	 * @return array
	 */
	private static function drop_bots( array $groups, array &$changes ) {
		$star = null;
		foreach ( $groups as $g ) {
			if ( array( '*' ) === $g['agents'] ) {
				$star = self::values( $g );
			}
		}
		if ( ! $star || ! $star['disallow'] || $star['more'] ) {
			return $groups;
		}
		foreach ( $groups as $n => $g ) {
			// The robots of Google have rules of their own; some of them ignore "User-agent: *".
			if ( preg_grep( '~\*|google~', $g['agents'] ) ) {
				continue;
			}
			$own    = self::values( $g );
			$closed = array_filter(
				array_diff( $star['disallow'], $own['disallow'] ),
				static function ( $pattern ) {
					return ! preg_match( self::FOLDERS, $pattern ) && ! preg_match( self::ACTIONS, $pattern );
				}
			);
			// Only when the robot can open the same pages as before.
			if ( $own['more'] || $closed || array_diff( $own['disallow'], $star['disallow'] ) || array_diff( $own['allow'], $star['allow'], array( '/' ) ) ) {
				continue;
			}
			$changes[] = array( 'bot', 'User-agent: ' . implode( ', ', $g['agents'] ) );
			unset( $groups[ $n ] );
		}
		return array_values( $groups );
	}

	/**
	 * Patterns of a group.
	 *
	 * @param array $group Group.
	 * @return array allow, disallow and more (lines of another kind).
	 */
	private static function values( array $group ) {
		$out = array(
			'allow'    => array(),
			'disallow' => array(),
			'more'     => array(),
		);
		foreach ( $group['lines'] as $l ) {
			if ( ! in_array( $l['key'], array( 'allow', 'disallow' ), true ) ) {
				$out['more'][] = $l['raw'];
			} elseif ( '' !== $l['val'] ) {
				$out[ $l['key'] ][] = $l['val'];
			}
		}
		return $out;
	}

	/**
	 * Is there a block for this robot?
	 *
	 * @param array  $groups Groups.
	 * @param string $agent  Robot.
	 * @return bool
	 */
	private static function has( array $groups, $agent ) {
		foreach ( $groups as $g ) {
			if ( in_array( $agent, $g['agents'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Groups and other lines as text.
	 *
	 * @param array    $groups Groups.
	 * @param string[] $other  Lines outside the groups.
	 * @return string
	 */
	private static function text( array $groups, array $other ) {
		$out = array();
		foreach ( $groups as $g ) {
			$lines = $g['heads'];
			foreach ( $g['lines'] as $l ) {
				$lines = array_merge( $lines, $l['notes'], array( $l['raw'] ) );
			}
			$out[] = implode( "\n", $g['lines'] ? $lines : array_merge( $lines, array( 'Disallow:' ) ) );
		}
		if ( $other ) {
			$out[] = implode( "\n", $other );
		}
		return implode( "\n\n", $out ) . "\n";
	}

	/**
	 * Why a line changes.
	 *
	 * @param string $type Type of a change.
	 * @return string
	 */
	public static function reason( $type ) {
		$texts = array(
			'noindex' => __( 'Taken out: it keeps Google from opening URLs that the plugin hides, so Google never sees their noindex.', 'wpnoinlink' ),
			'lost'    => __( 'Taken out: robots ignore it, because no “User-agent” line stands above it.', 'wpnoinlink' ),
			'merged'  => __( 'Joined: there was more than one block for all robots.', 'wpnoinlink' ),
			'bot'     => __( 'Taken out: this robot may open the site anyway. With a block of its own it ignores the lines for all robots, such as the closed folders.', 'wpnoinlink' ),
			'sitemap' => __( 'Added: robots find your sitemap here.', 'wpnoinlink' ),
		);
		return $texts[ $type ];
	}

	/** Read robots.txt again and go back to the card. */
	public static function handle_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'wpnoinlink' ) );
		}
		check_admin_referer( 'wpnl_robots' );
		WPNL_Robots::content( true );
		wp_safe_redirect( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-robots' ) );
		exit;
	}

	/** Card in the Tools tab. */
	public static function render() {
		if ( ! WPNL_Settings::value( 'robots_check' ) ) {
			return;
		}
		$txt = WPNL_Robots::content();
		$fix = null === $txt ? null : self::suggest( $txt );
		$bad = self::mistakes( $txt );
		?>
		<div class="card" id="wpnl-robots">
			<h2 class="title"><?php esc_html_e( 'Suggested robots.txt', 'wpnoinlink' ); ?></h2>
			<?php if ( $bad ) : ?>
				<div class="notice notice-warning inline" id="wpnl-robots-mistakes">
					<p><strong><?php esc_html_e( 'Hidden mistakes in your robots.txt', 'wpnoinlink' ); ?></strong></p>
					<ul class="wpnl-robots-why">
						<?php foreach ( $bad as $b ) : ?>
							<li><code dir="ltr"><?php echo nl2br( esc_html( $b[1] ) ); ?></code><br><?php echo esc_html( $b[2] ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<?php if ( null === $fix && $bad ) : ?>
				<p><?php esc_html_e( 'There is no suggested text until this is corrected.', 'wpnoinlink' ); ?></p>
			<?php elseif ( null === $fix ) : ?>
				<p><?php esc_html_e( 'The robots.txt of the site could not be read, or it has no rules.', 'wpnoinlink' ); ?></p>
			<?php elseif ( $fix['whole'] ) : ?>
				<p><?php esc_html_e( 'robots.txt closes the whole site for Google (“Disallow: /”). That is right for a site that is not open yet. For an open site, take that line out first and read the file again.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<?php if ( $fix['changes'] ) : ?>
					<p><?php esc_html_e( 'This text fits your robots.txt to the rules of the plugin. Nothing is changed on the site: copy it, or send it to the person who looks after the site.', 'wpnoinlink' ); ?></p>
					<ul class="wpnl-robots-why">
						<?php foreach ( $fix['changes'] as $c ) : ?>
							<li><code dir="ltr"><?php echo esc_html( $c[1] ); ?></code> <?php echo esc_html( self::reason( $c[0] ) ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p>✔ <?php esc_html_e( 'Your robots.txt fits the rules of the plugin; nothing has to change.', 'wpnoinlink' ); ?></p>
				<?php endif; ?>
				<?php if ( $fix['actions'] ) : ?>
					<p><label><input type="checkbox" id="wpnl-robots-actions"> <?php esc_html_e( 'Also take out the lines for “add to cart”', 'wpnoinlink' ); ?></label><br>
					<span class="description"><?php esc_html_e( 'WooCommerce adds them, and they may stay. Take them out when Search Console lists such URLs as “Indexed, though blocked by robots.txt”: Google then sees their noindex and drops them.', 'wpnoinlink' ); ?></span></p>
				<?php endif; ?>
				<?php if ( $fix['changes'] || $fix['actions'] ) : ?>
					<textarea id="wpnl-robots-text" rows="12" class="large-text code" dir="ltr" readonly data-actions="<?php echo esc_attr( self::suggest( $txt, true )['text'] ); ?>"><?php echo esc_textarea( $fix['text'] ); ?></textarea>
					<p class="description">
						<?php
						echo esc_html(
							file_exists( ABSPATH . 'robots.txt' )
								? __( 'Where: the file robots.txt in the main folder of the site, through the file manager of your host or the file editor of Yoast SEO (Tools). Replace the whole text, then purge the cache and the CDN.', 'wpnoinlink' )
								: __( 'Where: your site has no robots.txt file; WordPress and the plugins build the text. Create the file robots.txt in the main folder of the site with this text, then purge the cache and the CDN.', 'wpnoinlink' )
						);
						?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
			<p>
				<?php if ( $fix && ! $fix['whole'] && ( $fix['changes'] || $fix['actions'] ) ) : ?>
					<button type="button" class="button button-primary" id="wpnl-robots-copy"><?php esc_html_e( 'Copy', 'wpnoinlink' ); ?></button>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wpnl_robots' ), 'wpnl_robots' ) ); ?>"><?php esc_html_e( 'Read robots.txt again', 'wpnoinlink' ); ?></a>
				<span id="wpnl-robots-state" aria-live="polite"></span>
			</p>
		</div>
		<?php
	}
}
