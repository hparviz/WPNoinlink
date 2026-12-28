<?php
/**
 * WP-CLI commands: wp wpnl <command>.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage WPNoinlink from the command line.
 */
class WPNL_CLI {

	/**
	 * Show the plugin status: mode, active presets, number of rules and detections.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpnl status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function status( $args, $assoc_args ) {
		$s     = WPNL_Settings::get();
		$rules = WPNL_Rules::instance();
		$mode  = ! $s['enabled'] ? 'disabled' : ( $s['dry_run'] ? 'dry run' : 'active' );
		WP_CLI::line( 'WPNoinlink ' . WPNL_VERSION . ' — ' . $mode );
		WP_CLI::line( 'Presets:       ' . implode( ', ', (array) $s['presets'] ) );
		WP_CLI::line( 'Include rules: ' . count( $rules->raw_include_rules() ) );
		WP_CLI::line( 'Exclude rules: ' . count( $rules->raw_exclude_rules() ) );
		WP_CLI::line( 'Other params:  ' . ( $s['other_params'] ? 'hidden, except ' . implode( ' ', WPNL_Settings::param_names( $s['allowed_params'] ) ) . ' and the WordPress page parameters' : 'only by rules' ) );
		WP_CLI::line( 'Pages 2+:      ' . ( $s['paged_noindex'] ? 'noindex for ' . implode( ', ', (array) $s['paged_noindex'] ) : 'unchanged' ) );
		foreach ( WPNL_Detector::detect() as $item ) {
			$extra = $item['missing'] ? ' (suggested: ' . implode( ' ', $item['missing'] ) . ')' : '';
			WP_CLI::line( 'Detected:      ' . $item['name'] . $extra );
		}
		if ( $s['dry_run'] ) {
			$d = WPNL_Stats::dry();
			WP_CLI::line( sprintf( 'Dry run since %s: %d page views, %d links would be hidden.', gmdate( 'Y-m-d H:i', $d['since'] ), $d['pages'], $d['links'] ) );
		}
	}

	/**
	 * Test whether URLs would be hidden, and by which rule.
	 *
	 * ## OPTIONS
	 *
	 * <url>...
	 * : One or more URLs (absolute or relative to the site).
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpnl test /shop/?orderby=price /product/iphone/
	 *
	 * @param array $args       URLs.
	 * @param array $assoc_args Named arguments.
	 */
	public function test( $args, $assoc_args ) {
		$rows = array();
		foreach ( $args as $url ) {
			list( $hit, $reason ) = WPNL_Rules::instance()->explain( $url );
			$rows[]               = array(
				'url'    => $url,
				'hidden' => $hit ? 'yes' : 'no',
				'reason' => $reason,
			);
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'url', 'hidden', 'reason' ) );
	}

	/**
	 * Turn link conversion on.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function enable( $args, $assoc_args ) {
		$this->set( array( 'enabled' => 1 ) );
		WP_CLI::success( 'WPNoinlink enabled.' );
	}

	/**
	 * Turn link conversion off.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function disable( $args, $assoc_args ) {
		$this->set( array( 'enabled' => 0 ) );
		WP_CLI::success( 'WPNoinlink disabled.' );
	}

	/**
	 * Switch dry-run mode (count only, change nothing) on or off.
	 *
	 * ## OPTIONS
	 *
	 * <state>
	 * : on or off.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpnl dry-run on
	 *
	 * @subcommand dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function dry_run( $args, $assoc_args ) {
		$on = 'on' === $args[0];
		$this->set( array( 'dry_run' => $on ? 1 : 0 ) );
		WP_CLI::success( $on ? 'Dry run on: links are counted, nothing is changed.' : 'Dry run off.' );
	}

	/**
	 * Export the settings as JSON.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Write to this file instead of the screen.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function export( $args, $assoc_args ) {
		$json = wp_json_encode(
			array(
				'plugin'   => 'wpnoinlink',
				'version'  => WPNL_VERSION,
				'settings' => WPNL_Settings::get(),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		if ( empty( $args[0] ) ) {
			WP_CLI::line( $json );
			return;
		}
		if ( false === file_put_contents( $args[0], $json ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			WP_CLI::error( 'Cannot write ' . $args[0] );
		}
		WP_CLI::success( 'Settings written to ' . $args[0] );
	}

	/**
	 * Import settings from a JSON file (made by export or the Tools tab).
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : JSON file.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function import( $args, $assoc_args ) {
		$data = json_decode( (string) file_get_contents( $args[0] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( is_array( $data ) && isset( $data['settings'] ) ) {
			$data = $data['settings'];
		}
		if ( ! is_array( $data ) || ! $data ) {
			WP_CLI::error( 'Not a valid WPNoinlink settings file.' );
		}
		unset( $data['_reset'] );
		$this->set( $data );
		WPNL_Stats::event( 'import' );
		WP_CLI::success( 'Settings imported.' );
	}

	/**
	 * Restore the recommended WooCommerce settings.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Do not ask for confirmation.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function reset( $args, $assoc_args ) {
		WP_CLI::confirm( 'Replace all WPNoinlink settings with the recommended defaults?', $assoc_args );
		$this->set( array( '_reset' => 1 ) );
		WP_CLI::success( 'Recommended settings restored.' );
	}

	/**
	 * Suggest rules from a list of URLs (e.g. a Search Console CSV export).
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : CSV or text file with URLs.
	 *
	 * [--add]
	 * : Add the suggested rules that are safe (not whole site sections) to the custom rules.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function analyze( $args, $assoc_args ) {
		if ( ! class_exists( 'WPNL_Analyzer' ) ) {
			require_once WPNL_DIR . 'includes/class-wpnl-analyzer.php';
		}
		$text = (string) file_get_contents( $args[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$res  = WPNL_Analyzer::suggest( WPNL_Analyzer::extract_urls( $text ) );
		WP_CLI::line( sprintf( '%d internal URLs, %d already covered.', $res['total'], $res['covered'] ) );
		$rows = array();
		$add  = array();
		foreach ( $res['items'] as $item ) {
			$rows[] = array(
				'rule'    => $item['rule'],
				'urls'    => $item['count'],
				'covered' => $item['covered'],
				'type'    => $item['type'],
			);
			if ( 'section' !== $item['type'] && $item['covered'] < $item['count'] && WPNL_Analyzer::valid_rule( $item['rule'] ) ) {
				$add[] = $item['rule'];
			}
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'rule', 'urls', 'covered', 'type' ) );
		if ( ! empty( $assoc_args['add'] ) && $add ) {
			$s                 = WPNL_Settings::get();
			$s['custom_rules'] = rtrim( $s['custom_rules'] ) . "\n\n# wp wpnl analyze " . gmdate( 'Y-m-d' ) . "\n" . implode( "\n", $add );
			$this->set( $s );
			WP_CLI::success( count( $add ) . ' rules added.' );
		}
	}

	/**
	 * Show the Googlebot crawl summary (first week compared with the last week).
	 *
	 * ## OPTIONS
	 *
	 * [--suggest]
	 * : Also list the rules suggested by what Googlebot crawled in the last 30 days and no rule hides yet.
	 *
	 * [--format=<format>]
	 * : Format of the suggestions: table, csv or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function log( $args, $assoc_args ) {
		$log = WPNL_Crawl_Log::get();
		$cmp = WPNL_Stats::compare( $log['days'] );
		if ( ! empty( $assoc_args['suggest'] ) ) {
			$items = WPNL_Crawl_Log::suggestions( 100 );
			if ( ! $items ) {
				WP_CLI::line( 'No suggestions: Googlebot has not crawled filter, sorting or action addresses that are still visible.' );
			} else {
				WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $items, array( 'rule', 'count', 'last', 'sample' ) );
			}
		}
		if ( ! $cmp ) {
			WP_CLI::line( 'Not enough crawl data yet.' );
			return;
		}
		WP_CLI::line( sprintf( 'First %d days: %.1f Googlebot hits/day, %.1f on hidden URLs (%.1f%%).', $cmp['span'], $cmp['first']['all'], $cmp['first']['matched'], $cmp['first']['share'] ) );
		WP_CLI::line( sprintf( 'Last %d days:  %.1f Googlebot hits/day, %.1f on hidden URLs (%.1f%%).', $cmp['span'], $cmp['last']['all'], $cmp['last']['matched'], $cmp['last']['share'] ) );
	}

	/**
	 * Analyze a web-server access log: what Googlebot crawled, page-cache hits included.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Log file: plain, .gz or .tar.gz.
	 *
	 * [--format=<format>]
	 * : Format of the rule suggestions: table, csv or json.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpnl access-log ~/logs/example.com-Dec-2026.gz
	 *
	 * @subcommand access-log
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function access_log( $args, $assoc_args ) {
		$r = is_readable( $args[0] ) ? WPNL_Access_Log::analyze( $args[0], PHP_INT_MAX ) : null;
		if ( ! $r ) {
			WP_CLI::error( 'The file could not be read.' );
		}
		WP_CLI::line( sprintf( '%d lines, %d Googlebot requests, %d not confirmed as Google, %d images, scripts and styles.', $r['lines'], $r['parsed'], $r['unverified'], $r['assets'] ) );
		WP_CLI::line( sprintf( '%d pages crawled, %d of them hidden URLs (%.1f%%).', $r['pages'], $r['hidden'], $r['pages'] ? 100 * $r['hidden'] / $r['pages'] : 0 ) );
		if ( $r['ticked'] ) {
			WP_CLI::line( sprintf( '%d old URLs ticked off in the clean-up.', $r['ticked'] ) );
		}
		if ( $r['suggest']['items'] ) {
			WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $r['suggest']['items'], array( 'rule', 'count', 'sample' ) );
		}
	}

	/**
	 * Clean up old URLs in Google: show the progress, or add a Search Console export.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Export of a Search Console report: .xlsx, .csv or .zip.
	 *
	 * [--delete]
	 * : Delete the clean-up and its sitemap.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function cleanup( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['delete'] ) ) {
			WPNL_Cleanup::clear();
			WP_CLI::success( 'Clean-up deleted.' );
			return;
		}
		if ( ! empty( $args[0] ) ) {
			$text = is_readable( $args[0] ) ? WPNL_Import::text( $args[0] ) : null;
			$urls = null === $text ? array() : array_filter( WPNL_Analyzer::extract_urls( $text ), array( 'WPNL_Rules', 'is_internal' ) );
			if ( ! $urls ) {
				WP_CLI::error( 'No URLs of this site were found in the file.' );
			}
			WPNL_Cleanup::add( $urls );
			WPNL_Exports::record( WPNL_Import::report( $args[0] ) );
		}
		$c = WPNL_Cleanup::get();
		if ( ! $c ) {
			WP_CLI::line( 'No clean-up. Start one with: wp wpnl cleanup export.xlsx' );
			return;
		}
		if ( WPNL_Cleanup::blocker() ) {
			WP_CLI::warning( 'The sitemap is paused: ' . WPNL_Cleanup::blocker() );
		}
		WP_CLI::line( sprintf( 'Googlebot visited %d of %d old URLs again; %d without a rule, %d action URLs left out.', count( array_intersect_key( WPNL_Cleanup::seen(), $c['urls'] ) ), count( $c['urls'] ), count( $c['skipped'] ), count( $c['actions'] ) ) );
		WP_CLI::line( 'Sitemap: ' . WPNL_Cleanup::sitemap_url( $c ) . ' (until ' . gmdate( 'Y-m-d', $c['until'] ) . ')' );
	}

	/**
	 * Compare Search Console exports: show the reasons, or add an export (.xlsx or .zip).
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Export of a Search Console reason.
	 *
	 * [--format=<format>]
	 * : table, csv or json.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function exports( $args, $assoc_args ) {
		if ( ! empty( $args[0] ) && ( ! is_readable( $args[0] ) || '' === WPNL_Exports::record( WPNL_Import::report( $args[0] ) ) ) ) {
			WP_CLI::error( 'This is not the Excel or zip export of a Search Console reason of this site.' );
		}
		$rows = array();
		$all  = WPNL_Exports::all();
		foreach ( $all as $e ) {
			$t      = WPNL_Exports::trend( $e );
			$n      = WPNL_Exports::is_noindex( $e ) ? null : WPNL_Exports::noindex_of( $e, $all );
			$m      = $n ? WPNL_Exports::moved( $e, $n ) : null;
			$rows[] = array(
				'reason'     => $e['issue'],
				'from'       => $t['from'],
				'to'         => $t['to'],
				'first'      => $t['first'],
				'last'       => $t['last'],
				'left'       => isset( $e['prev'] ) ? count( $e['gone'] ) : '',
				'new'        => isset( $e['prev'] ) ? count( $e['new'] ) : '',
				'to_noindex' => $m ? $m['moved'] : '',
				'still'      => $m ? $m['still'] : '',
				'neither'    => $m ? $m['neither'] : '',
			);
		}
		if ( ! $rows ) {
			WP_CLI::line( 'No exports yet. Add one with: wp wpnl exports export.xlsx' );
			return;
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array_keys( $rows[0] ) );
	}

	/**
	 * Hidden URLs that have clicks from Google, from a Search Console Performance export.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Excel, zip or CSV export of the Performance report. Without it the last one is used.
	 *
	 * [--format=<format>]
	 * : table, csv or json.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function clicks( $args, $assoc_args ) {
		if ( ! empty( $args[0] ) && ( ! is_readable( $args[0] ) || ! WPNL_Clicks::record( WPNL_Import::performance( $args[0] ) ) ) ) {
			WP_CLI::error( 'This is not a Performance export of Search Console with pages of this site.' );
		}
		$c = WPNL_Clicks::get();
		if ( ! $c ) {
			WP_CLI::line( 'No export yet. Add one with: wp wpnl clicks performance.xlsx' );
			return;
		}
		$h    = WPNL_Clicks::hidden( $c );
		$rows = array();
		foreach ( array( 'check', 'usual' ) as $list ) {
			foreach ( $h[ $list ] as $row ) {
				$rows[] = array(
					'url'         => $row[0],
					'clicks'      => $row[1],
					'impressions' => $row[2],
					'rule'        => $row[3],
					'usual'       => 'usual' === $list ? 'yes' : 'no',
				);
			}
		}
		if ( ! $rows ) {
			WP_CLI::success( 'No hidden URL has clicks.' );
			return;
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array_keys( $rows[0] ) );
	}

	/**
	 * Open a few hidden URLs now and look at their noindex.
	 *
	 * @subcommand noindex-check
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function noindex_check( $args, $assoc_args ) {
		if ( ! WPNL_Watch::run( true ) ) {
			WP_CLI::error( 'Nothing to check: no hidden URLs in the clean-up or the exports, or noindex is off.' );
		}
		$r = WPNL_Watch::get();
		foreach ( $r['bad'] as $url ) {
			WP_CLI::line( 'No noindex: ' . $url );
		}
		$text = sprintf( '%d opened, %d without noindex, %d could not be judged.', $r['n'], count( $r['bad'] ), $r['failed'] );
		$r['bad'] || ! $r['n'] ? WP_CLI::warning( $text ) : WP_CLI::success( $text );
	}

	/**
	 * Purge the page cache of the supported cache plugins.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function purge( $args, $assoc_args ) {
		$done = WPNL_Cache::purge();
		$done ? WP_CLI::success( 'Purged: ' . implode( ', ', $done ) ) : WP_CLI::warning( 'No supported page-cache plugin found.' );
	}

	/**
	 * Show rules whose URLs robots.txt blocks (Google cannot see their noindex) and hidden mistakes in robots.txt.
	 *
	 * ## OPTIONS
	 *
	 * [--suggest]
	 * : Print the corrected robots.txt instead. Nothing is written.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function robots( $args, $assoc_args ) {
		WPNL_Robots::content( true );
		$c = WPNL_Robots::conflicts();
		if ( null === $c ) {
			WP_CLI::error( 'robots.txt could not be read.' );
		}
		if ( ! empty( $assoc_args['suggest'] ) ) {
			$fix = WPNL_Robots_Fix::suggest( WPNL_Robots::content() );
			if ( ! $fix || $fix['whole'] ) {
				WP_CLI::error( $fix ? 'robots.txt closes the whole site for Google.' : 'robots.txt has no rules or is longer than Google reads.' );
			}
			WP_CLI::line( rtrim( $fix['text'] ) );
			return;
		}
		foreach ( WPNL_Robots_Fix::mistakes( WPNL_Robots::content() ) as $m ) {
			WP_CLI::warning( str_replace( "\n", ' | ', $m[1] ) . ' - ' . $m[2] );
		}
		if ( ! $c ) {
			WP_CLI::success( 'No conflicts with robots.txt.' );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $c, array( 'rule', 'sample', 'disallow' ) );
	}

	/**
	 * List important pages that the rules hide.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function risky( $args, $assoc_args ) {
		$guard = WPNL_Guard::check();
		$r     = $guard['risky'];
		if ( $guard['seo'] ) {
			WP_CLI::log( WPNL_Guard::seo_message( $guard['seo'] ) );
		}
		if ( ! $r ) {
			WP_CLI::success( 'No important page is hidden.' );
			return;
		}
		WP_CLI\Utils\format_items( 'table', $r, array( 'label', 'url', 'rule', 'source' ) );
	}

	/**
	 * Scan every page of the XML sitemap now and print the rule suggestions (the same scan
	 * as the background scan in the Tools tab, without the time limits of the browser).
	 *
	 * ## OPTIONS
	 *
	 * [--restart]
	 * : Start over even when a scan is running or finished.
	 *
	 * [--batch=<pages>]
	 * : Pages per step.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Format of the suggestions: table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpnl bgscan
	 *     wp wpnl bgscan --restart --format=csv > suggestions.csv
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function bgscan( $args, $assoc_args ) {
		$s = WPNL_BgScan::state();
		if ( ! empty( $assoc_args['restart'] ) || ( 'running' !== $s['status'] && ( 'done' !== $s['status'] || ! $s['links'] ) ) ) {
			WPNL_BgScan::reset();
			WPNL_BgScan::start();
		}
		$batch = max( 1, (int) ( $assoc_args['batch'] ?? 20 ) );
		$waits = 0;
		while ( 'running' === WPNL_BgScan::state()['status'] ) {
			if ( false === WPNL_BgScan::tick( $batch, 120, true ) ) {
				if ( ++$waits > 30 ) {
					WP_CLI::error( 'Another scan step is still running. Try again in a few minutes.' );
				}
				sleep( 5 );
				continue;
			}
			$waits = 0;
			$s     = WPNL_BgScan::state();
			WP_CLI::log( sprintf( 'Scanned %d / %d pages, %d links found.', $s['done'], $s['total'], count( $s['links'] ) ) );
		}
		$s = WPNL_BgScan::state();
		if ( $s['nomap'] ) {
			WP_CLI::error( 'No XML sitemap found (wp-sitemap.xml or sitemap_index.xml).' );
		}
		if ( $s['leaks'] ) {
			WP_CLI::warning( sprintf( '%d addresses that the rules hide still appear outside links (attributes or JSON-LD). See the Tools tab of WPNoinlink.', count( $s['leaks'] ) ) );
		}
		$result = WPNL_BgScan::suggestions();
		if ( ! $result || ! $result['items'] ) {
			WP_CLI::success( sprintf( 'Scanned %d pages: nothing to add.', $s['done'] ) );
			return;
		}
		$rows = array();
		foreach ( $result['items'] as $item ) {
			$rows[] = array(
				'rule'     => $item['rule'],
				'urls'     => $item['count'],
				'covered'  => $item['covered'],
				'example'  => $item['sample'],
				'found_on' => WPNL_BgScan::source( $item['sample'] ),
			);
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, array( 'rule', 'urls', 'covered', 'example', 'found_on' ) );
		WP_CLI::success( sprintf( 'Scanned %d pages (%d failed). Add the rules you want in the Tools tab of WPNoinlink.', $s['done'], $s['failed'] ) );
	}

	/**
	 * Send the weekly report now.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 */
	public function report( $args, $assoc_args ) {
		WPNL_Report::send( true ) ? WP_CLI::success( 'Report sent to ' . WPNL_Report::recipient() ) : WP_CLI::error( 'The e-mail could not be sent.' );
	}

	/**
	 * Save settings through the regular sanitizer.
	 *
	 * @param array $changes Changes.
	 */
	private function set( array $changes ) {
		$clean = WPNL_Admin::instance()->sanitize( array_merge( WPNL_Settings::get(), $changes ) );
		remove_all_filters( 'sanitize_option_' . WPNL_OPTION );
		WPNL_History::$source = 'cli';
		update_option( WPNL_OPTION, $clean );
		WPNL_History::$source = 'settings';
		WPNL_Settings::flush();
		WPNL_Rules::reset();
	}
}
