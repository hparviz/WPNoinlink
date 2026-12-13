<?php
// Rules, converter and analyzer.

$R = WPNL_Rules::instance();
check('orderby param', $R->matches('/shop/?orderby=price'));
check('relative ?query', $R->matches('?orderby=price'));
check('absolute www-less host', $R->matches('https://ex.com/shop/?filter_color=red&query_type_color=or'));
check('add-to-cart entity-free', $R->matches('https://www.ex.com/shop/?add-to-cart=12'));
check('product page untouched', !$R->matches('https://www.ex.com/product/iphone-15/'));
check('category untouched', !$R->matches('/product-category/mobile/'));
check('pagination untouched', !$R->matches('/shop/page/2/'));
check('cart path', $R->matches('/cart/'));
check('my-account sub', $R->matches('/my-account/orders/'));
check('replytocom', $R->matches('/blog/post/?replytocom=55#respond'));
check('comment page', $R->matches('/blog/post/comment-page-2/'));
check('wp-login', $R->matches('/wp-login.php?action=register'));
check('external untouched', !$R->matches('https://google.com/?orderby=x'));
check('mailto untouched', !$R->matches('mailto:a@b.c'));
check('utm', $R->matches('/?utm_source=x'));
check('custom ?color', $R->matches('/shop/?color=black'));
check('feeds off by default', !$R->matches('/blog/feed/'));
check('matched_rule name', $R->matched_rule('/shop/?min_price=10') === '?min_price');
// exclusion
wpnl_test_reset(array('exclude_rules'=>"?filter_brand=samsung", 'custom_rules'=>"regex:/special-\\d+/\n/فروش/*")); $R=WPNL_Rules::instance();
check('exclude wins', !$R->matches('/shop/?filter_brand=samsung'));
check('exclude specific only', $R->matches('/shop/?filter_brand=lg'));
check('regex rule', $R->matches('/x/special-12/'));
check('persian path (encoded href)', $R->matches('/'.rawurlencode('فروش').'/'.rawurlencode('ویژه').'/'));
check('explain', $R->explain('/shop/?orderby=price')[0] === true);
wpnl_test_reset();

// Converter
$C = WPNL_Converter::instance();
$in = '<ul><li><a href="/shop/?orderby=price&#038;x=1" class="sort">ارزان</a></li><li><a href="/product/a/">محصول</a></li></ul>';
$out = $C->convert($in);
check('converted sort link', strpos($out,'href="/shop/?orderby')===false && strpos($out,'data-wpnl="'.base64_encode('/shop/?orderby=price&x=1').'"')!==false);
check('kept role/tabindex/class', strpos($out,'role="link" tabindex="0" class="sort">ارزان</a>')!==false);
check('product link kept', strpos($out,'<a href="/product/a/">محصول</a>')!==false);
$s = '<script>var a=\'<a href="/?orderby=1">x</a>\';</script><!-- <a href="/?orderby=2">c</a> -->';
check('script/comment untouched', $C->convert($s) === $s);
check('wpnl-keep', $C->convert('<a class="btn wpnl-keep" href="/?orderby=1">k</a>') === '<a class="btn wpnl-keep" href="/?orderby=1">k</a>');
check('wpnl class forced', strpos($C->convert('<a class="wpnl" href="/about/">k</a>'),'data-wpnl=')!==false);
check('elementor attr forced', strpos($o=$C->convert('<a href="/about/" data-wpnl-hide="1">k</a>'),'data-wpnl=')!==false && strpos($o,'data-wpnl-hide')===false);
check('gutenberg inner mark', strpos($C->convert('<a href="/about/"><span class="wpnl-mark">k</span></a>'),'data-wpnl=')!==false);
check('gutenberg outer mark', strpos($C->convert('<span class="wpnl-mark"><a href="/about/">k</a></span>'),'data-wpnl=')!==false);
check('admin bar skipped', strpos($C->convert('<a class="ab-item" href="/wp-admin/">d</a>'),'href=')!==false);
check('single-quoted + target', ($o=$C->convert("<a href='/?add-to-cart=5' target=_blank data-x='a\"b'>buy</a>")) && strpos($o,'target="_blank"')!==false && strpos($o,'data-x="a&quot;b"')!==false && strpos($o,'href')===false);
check('hash link untouched', $C->convert('<a href="#top">t</a>')==='<a href="#top">t</a>');
check('rule hits counted', isset($C->rule_hits['?orderby']));
// Analyzer
$a = WPNL_Analyzer::suggest(WPNL_Analyzer::extract_urls("URL,Last crawled\nhttps://www.ex.com/shop/?filter_color=red,2026\nhttps://www.ex.com/shop/?filter_size=xl\nhttps://www.ex.com/shop/?shop_layout=grid\nhttps://www.ex.com/product-tag/sale/\n/blog/feed/"));
$rules = array_column($a['items'],'rule');
check('analyzer param', in_array('?shop_layout',$rules,true));
check('analyzer prefix group', in_array('?filter_*',$rules,true));
check('analyzer section', in_array('/product-tag/*',$rules,true));
check('analyzer feed', in_array('*/feed/',$rules,true));
check('analyzer coverage', $a['total']===5 && $a['covered']===3);
