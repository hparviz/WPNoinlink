<?php
// AJAX and sitemap filters.

$F = WPNL_Frontend::instance();
$json = '{"success":true,"data":{"html":"<a href=\"\/shop\/?filter_color=red\">Red<\/a><a href=\"\/p\/\">P<\/a>","empty":{},"n":1.5}}';
$o = $F->ajax_callback($json); $d = json_decode($o, true);
check('ajax json', (strpos($d['data']['html'],'data-wpnl')!==false && strpos($d['data']['html'],'href="/p/"')!==false && strpos($o,'"empty":{}')!==false));
check('ajax untouched', $F->ajax_callback('{"a":"no links"}')==='{"a":"no links"}');
// Core sitemaps: each provider is wrapped and leaves out matching URLs.
if ( ! class_exists( 'WP_Sitemaps_Provider' ) ) {
	abstract class WP_Sitemaps_Provider {
		protected $name = '';
		protected $object_type = '';
		abstract public function get_url_list( $page_num, $object_subtype = '' );
		abstract public function get_max_num_pages( $object_subtype = '' );
		public function get_object_subtypes() { return array(); }
		public function name() { return $this->name; }
	}
	class WPNL_Test_Posts_Provider extends WP_Sitemaps_Provider {
		public function __construct() { $this->name = 'posts'; $this->object_type = 'post'; }
		public function get_url_list( $page_num, $object_subtype = '' ) {
			return array( array( 'loc' => 'https://www.ex.com/cart/' ), array( 'loc' => 'https://www.ex.com/product/a/', 'lastmod' => '2026-01-01' ) );
		}
		public function get_max_num_pages( $object_subtype = '' ) { return 3; }
		public function get_object_subtypes() { return array( 'page' => 1, 'product' => 1 ); }
	}
}
$wrapped = $F->wrap_sitemap_provider( new WPNL_Test_Posts_Provider(), 'posts' );
$list    = $wrapped->get_url_list( 1, 'page' );
check( 'sitemap provider wrapped', $wrapped instanceof WPNL_Sitemap_Provider && 'posts' === $wrapped->name() );
check( 'sitemap drops matching url', 1 === count( $list ) && '/product/a/' === substr( $list[0]['loc'], -11 ) && '2026-01-01' === $list[0]['lastmod'] );
check( 'sitemap pages and subtypes kept', 3 === $wrapped->get_max_num_pages( 'page' ) && 2 === count( $wrapped->get_object_subtypes() ) );
check( 'sitemap not wrapped twice', $wrapped === $F->wrap_sitemap_provider( $wrapped, 'posts' ) );
check('yoast/rm entry', $F->filter_sitemap_entry(array('loc'=>'https://www.ex.com/my-account/'))===false && is_array($F->filter_sitemap_entry(array('loc'=>'https://www.ex.com/x/'))));
