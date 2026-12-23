<?php
/**
 * Reads the text of an uploaded URL list: CSV or TXT, an Excel file (.xlsx) or a zip of CSV
 * files, the three ways Search Console exports a report.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Import {

	/** Most bytes read from one file inside an archive. */
	const MAX_ENTRY = 31457280;

	/**
	 * Text of a file, ready for WPNL_Analyzer::extract_urls().
	 *
	 * @param string $path File.
	 * @return string|null Null when the file cannot be read.
	 */
	public static function text( $path ) {
		$head = (string) file_get_contents( $path, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
		if ( "PK\x03\x04" !== $head ) {
			$text = (string) file_get_contents( $path, false, null, 0, 10485760 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
			return false === strpos( $text, "\0" ) ? WPNL_Settings::clean_text( $text ) : null; // Zero bytes: not a text file.
		}
		$files = self::unzip( $path );
		if ( null === $files ) {
			return null;
		}
		$out = '';
		foreach ( $files as $name => $body ) {
			$out .= ( '.xml' === substr( $name, -4 ) ? self::cells( $body ) : $body ) . "\n";
		}
		return '' === trim( $out ) ? null : WPNL_Settings::clean_text( $out );
	}

	/**
	 * Texts of an Excel sheet or shared-strings file, one quoted CSV field per line
	 * (Search Console URLs contain commas).
	 *
	 * @param string $xml XML.
	 * @return string
	 */
	private static function cells( $xml ) {
		$out = array();
		if ( preg_match_all( '~<(?:\w+:)?t(?:\s[^>]*)?>([^<]*)</(?:\w+:)?t>~', $xml, $m ) ) {
			foreach ( $m[1] as $text ) {
				$out[] = '"' . str_replace( '"', '""', html_entity_decode( $text, ENT_QUOTES | ENT_XML1, 'UTF-8' ) ) . '"';
			}
		}
		return implode( "\n", $out );
	}

	/**
	 * A Search Console report with its chart and the name of the reason (Excel or zip export).
	 * The sheets are told apart by their content, because their names depend on the language.
	 *
	 * @param string $path File.
	 * @return array|null issue, scope, chart (date => pages), urls; null for any other file.
	 */
	public static function report( $path ) {
		if ( "PK\x03\x04" !== (string) file_get_contents( $path, false, null, 0, 4 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
			return null;
		}
		$out    = array(
			'issue' => '',
			'scope' => '',
			'chart' => array(),
			'urls'  => array(),
		);
		$files  = (array) self::unzip( $path );
		$shared = isset( $files['xl/sharedStrings.xml'] ) ? self::shared( $files['xl/sharedStrings.xml'] ) : array();
		unset( $files['xl/sharedStrings.xml'] );
		foreach ( $files as $name => $body ) {
			if ( strlen( $body ) > 5242880 ) {
				continue; // A report has at most 1000 URLs.
			}
			$rows = '.xml' === substr( $name, -4 ) ? self::rows( $body, $shared ) : self::csv( WPNL_Settings::clean_text( $body ) );
			$head = count( $rows ? array_shift( $rows ) : array() );
			$meta = array();
			foreach ( $rows as $row ) {
				$a = (string) ( $row[0] ?? '' );
				$b = (string) ( $row[1] ?? '' );
				if ( preg_match( '~^https?://\S+$~i', $a ) ) {
					$out['urls'][] = $a;
				} elseif ( preg_match( '~^\d{4}-\d\d-\d\d$~', self::date( $a ) ) ) {
					// Two columns: the performance report has more.
					if ( 2 === $head && is_numeric( $b ) ) {
						$out['chart'][ self::date( $a ) ] = (int) $b;
					}
				} elseif ( '' !== $a && '' !== $b ) {
					$meta[] = sanitize_text_field( $b );
				}
			}
			// Property, value: the sitemap filter, then the reason.
			if ( 2 === $head && count( $meta ) === count( $rows ) && count( $meta ) >= 2 ) {
				$out['scope'] = $meta[0];
				$out['issue'] = (string) end( $meta );
			}
		}
		$out['urls'] = array_values( array_unique( $out['urls'] ) );
		return $out['urls'] && $out['chart'] && '' !== $out['issue'] ? $out : null;
	}

	/**
	 * Pages, clicks and impressions of a Performance report (Excel, zip, or its CSV file of pages).
	 *
	 * @param string $path File.
	 * @return array|null urls (list of [url, clicks, impressions]), from, to (dates, '' when unknown); null for any other file.
	 */
	public static function performance( $path ) {
		$zip = "PK\x03\x04" === (string) file_get_contents( $path, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
		if ( $zip ) {
			$files = (array) self::unzip( $path );
		} else {
			$files = array( 'pages.csv' => (string) file_get_contents( $path, false, null, 0, 5242880 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local file.
		}
		$shared = isset( $files['xl/sharedStrings.xml'] ) ? self::shared( $files['xl/sharedStrings.xml'] ) : array();
		unset( $files['xl/sharedStrings.xml'] );
		$urls  = array();
		$dates = array();
		foreach ( $files as $name => $body ) {
			if ( strlen( $body ) > 5242880 ) {
				continue;
			}
			$rows = '.xml' === substr( $name, -4 ) ? self::rows( $body, $shared ) : self::csv( WPNL_Settings::clean_text( $body ) );
			$head = count( $rows ? array_shift( $rows ) : array() );
			if ( $head < 5 ) {
				continue; // Page, clicks, impressions, CTR, position; the page indexing report has two columns.
			}
			// Two periods compared: clicks now, clicks before, impressions now ...
			$second = $head >= 9 ? 3 : 2;
			foreach ( $rows as $row ) {
				$a = (string) ( $row[0] ?? '' );
				if ( preg_match( '~^https?://\S+$~i', $a ) ) {
					$urls[] = array( $a, self::number( $row[1] ?? '' ), self::number( $row[ $second ] ?? '' ) );
				} elseif ( preg_match( '~^\d{4}-\d\d-\d\d$~', self::date( $a ) ) ) {
					$dates[] = self::date( $a );
				}
			}
		}
		return $urls ? array(
			'urls' => $urls,
			'from' => $dates ? min( $dates ) : '',
			'to'   => $dates ? max( $dates ) : '',
		) : null;
	}

	/**
	 * Whole number of a cell, also with thousands separators.
	 *
	 * @param string $value Cell.
	 * @return int
	 */
	private static function number( $value ) {
		return is_numeric( $value ) ? (int) $value : (int) preg_replace( '~\D~', '', $value );
	}

	/**
	 * Date of a cell; Excel may store it as a number of days.
	 *
	 * @param string $value Cell.
	 * @return string
	 */
	private static function date( $value ) {
		return is_numeric( $value ) && $value > 40000 && $value < 80000 ? gmdate( 'Y-m-d', (int) ( ( $value - 25569 ) * DAY_IN_SECONDS ) ) : $value;
	}

	/**
	 * Rows of a CSV text.
	 *
	 * @param string $text CSV.
	 * @return array
	 */
	private static function csv( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', trim( $text ) ) as $line ) {
			$out[] = array_map( 'trim', str_getcsv( $line, ',', '"', '' ) );
		}
		return $out;
	}

	/**
	 * Text of an XML fragment: its <t> elements.
	 *
	 * @param string $xml XML.
	 * @return string
	 */
	private static function inner( $xml ) {
		preg_match_all( '~<(?:\w+:)?t(?:\s[^>]*)?>([^<]*)</(?:\w+:)?t>~', $xml, $m );
		return html_entity_decode( implode( '', $m[1] ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * Shared strings of an Excel file, in their order.
	 *
	 * @param string $xml XML.
	 * @return string[]
	 */
	private static function shared( $xml ) {
		preg_match_all( '~<(?:\w+:)?si(?:\s[^>]*)?>(.*?)</(?:\w+:)?si>~s', $xml, $m );
		return array_map( array( __CLASS__, 'inner' ), $m[1] );
	}

	/**
	 * Rows of an Excel sheet. Empty cells are left out: the reports have none.
	 *
	 * @param string   $xml    XML.
	 * @param string[] $shared Shared strings.
	 * @return array
	 */
	private static function rows( $xml, array $shared ) {
		$out = array();
		preg_match_all( '~<(?:\w+:)?row(?:\s[^>]*)?>(.*?)</(?:\w+:)?row>~s', $xml, $rows );
		foreach ( $rows[1] as $row ) {
			$cells = array();
			preg_match_all( '~<(?:\w+:)?c(\s[^>]*[^/>]|)>(.*?)</(?:\w+:)?c>~s', $row, $m, PREG_SET_ORDER );
			foreach ( $m as $c ) {
				$v = preg_match( '~<(?:\w+:)?v>([^<]*)</~', $c[2], $x ) ? $x[1] : '';
				if ( false !== strpos( $c[1], 't="s"' ) ) {
					$v = $shared[ (int) $v ] ?? '';
				} elseif ( '' === $v ) {
					$v = self::inner( $c[2] );
				}
				$cells[] = trim( $v );
			}
			$out[] = $cells;
		}
		return $out;
	}

	/**
	 * Is this file inside an archive needed?
	 *
	 * @param string $name Name.
	 * @param int    $size Unpacked size.
	 * @return bool
	 */
	private static function wanted( $name, $size ) {
		return $size > 0 && $size <= self::MAX_ENTRY && preg_match( '~^xl/(sharedStrings|worksheets/[^/]+)\.xml$|^[^/]*\.(csv|txt)$~i', $name );
	}

	/**
	 * The needed files of a zip archive, read into memory (nothing is written to disk).
	 *
	 * @param string $path Archive.
	 * @return array|null Name => content.
	 */
	private static function unzip( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return self::unzip_pcl( $path );
		}
		$out  = array();
		$left = 2 * self::MAX_ENTRY;
		$zip  = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return null;
		}
		for ( $i = 0; $i < $zip->numFiles && $i < 200; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- PHP class.
			$s = $zip->statIndex( $i );
			if ( $s && self::wanted( $s['name'], $s['size'] ) && $s['size'] <= $left ) {
				// PHP reserves the whole length it is given for every file, so only ask for the real size.
				$out[ $s['name'] ] = (string) $zip->getFromIndex( $i, $s['size'] );
				$left             -= strlen( $out[ $s['name'] ] );
			}
		}
		$zip->close();
		return $out;
	}

	/**
	 * The same for servers without the zip extension, with the reader that comes with WordPress.
	 *
	 * @param string $path Archive.
	 * @return array|null Name => content.
	 */
	private static function unzip_pcl( $path ) {
		$out  = array();
		$left = 2 * self::MAX_ENTRY;
		if ( ! class_exists( 'PclZip' ) && is_readable( ABSPATH . 'wp-admin/includes/class-pclzip.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		}
		if ( ! class_exists( 'PclZip' ) || ! function_exists( 'gzinflate' ) ) {
			return null;
		}
		$zip  = new PclZip( $path );
		$list = $zip->listContent();
		if ( ! is_array( $list ) ) {
			return null;
		}
		foreach ( array_slice( $list, 0, 200 ) as $s ) {
			if ( self::wanted( $s['filename'], $s['size'] ) && $s['size'] <= $left ) {
				$got = $zip->extract( PCLZIP_OPT_BY_INDEX, $s['index'], PCLZIP_OPT_EXTRACT_AS_STRING );
				if ( is_array( $got ) && isset( $got[0]['content'] ) ) {
					$out[ $s['filename'] ] = $got[0]['content'];
					$left                 -= $s['size'];
				}
			}
		}
		return $out;
	}
}
