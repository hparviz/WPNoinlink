<?php
// AJAX and sitemap filters.

$F = WPNL_Frontend::instance();
$json = '{"success":true,"data":{"html":"<a href=\"\/shop\/?filter_color=red\">Red<\/a><a href=\"\/p\/\">P<\/a>","empty":{},"n":1.5}}';
$o = $F->ajax_callback($json); $d = json_decode($o, true);
check('ajax json', (strpos($d['data']['html'],'data-wpnl')!==false && strpos($d['data']['html'],'href="/p/"')!==false && strpos($o,'"empty":{}')!==false));
check('ajax untouched', $F->ajax_callback('{"a":"no links"}')==='{"a":"no links"}');
$xml='<urlset><url><loc>https://www.ex.com/cart/</loc></url><url><loc>https://www.ex.com/product/a/</loc></url></urlset>';
$o=$F->sitemap_callback($xml);
check('sitemap', (strpos($o,'/cart/')===false && strpos($o,'/product/a/')!==false));
check('yoast/rm entry', $F->filter_sitemap_entry(array('loc'=>'https://www.ex.com/my-account/'))===false && is_array($F->filter_sitemap_entry(array('loc'=>'https://www.ex.com/x/'))));
