<?php
// Serves index.html, products/index.html and product.html with the parts search engines and link previews need
// already in the HTML: title, description, canonical, share image, structured data, and real text.
// The .html files stay the only source of each page; this only fills them in, so edit those, not this.
//   texts            data/seo.json (titles and descriptions use the words people in Iraq search with)
//   names, photos    data/products.json
//   prices           data/price-live.json (admin price screen), else data/price-index.json
//   Arabic labels    assets/js/i18n.js
// Also serves /sitemap.xml. Routes are in .htaccess.
const ROOT = __DIR__.'/..';
const SITE = 'https://itb3.com';
const PHONE = '+9647736797122'; // keep equal to CONFIG.phone in assets/js/app.js
function jload(string $f): array { $p = ROOT.'/data/'.$f; return is_file($p) ? (json_decode((string)file_get_contents($p), true) ?: []) : []; }
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function iqd($n): string { return number_format((float)$n).' د.ع'; }
function url_product(string $id): string { return '/product.html?id='.$id; }
function url_cat(string $id): string { return '/products/?cat='.$id; }
function photo(array $p): string { return preg_replace('/\.(jpe?g|png)$/i', '.webp', $p['image']); }

$cat = jload('products.json'); $seo = jload('seo.json');
$products = array_column($cat['products'] ?? [], null, 'id');
$cats = array_column($cat['categories'] ?? [], null, 'id');
$path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$str = fn($k) => isset($_GET[$k]) && is_string($_GET[$k]) ? $_GET[$k] : '';

if ($path === '/sitemap.xml') {
  header('Content-Type: application/xml; charset=UTF-8');
  $row = fn($u, $img = '') => '<url><loc>'.h(SITE.$u).'</loc>'.($img ? '<image:image><image:loc>'.h(SITE.'/'.$img).'</image:loc></image:image>' : '').'</url>'."\n";
  echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">'."\n";
  foreach (['/', '/products/', '/templates.html', '/about.html', '/contact.html'] as $u) echo $row($u);
  foreach ($cats as $id => $_) echo $row(url_cat($id));
  foreach ($products as $id => $p) echo $row(url_product($id), photo($p));
  echo '</urlset>'; exit;
}

// Lowest price per quantity, a price table for the size sold in most quantities, and the overall range, from the same list orders are checked against.
function prices(string $id): array {
  static $ix = null;
  if ($ix === null) { $ix = jload('price-live.json')['index'] ?? []; if (!$ix) $ix = jload('price-index.json')['index'] ?? []; }
  $by = []; $sizes = [];
  foreach ($ix[$id] ?? [] as $k => $total) {
    [$size, $q] = explode('|', $k) + ['', 0]; $q = (int)$q; if ($q <= 0 || $total <= 0) continue;
    $by[$q] = min($by[$q] ?? PHP_INT_MAX, (int)$total); $sizes[$size][$q] = min($sizes[$size][$q] ?? PHP_INT_MAX, (int)$total);
  }
  ksort($by); $size = '';
  foreach ($sizes as $k => $row) if ($size === '' || count($row) > count($sizes[$size])) $size = (string)$k; // one size only: mixing sizes makes larger quantities look cheaper
  if ($size !== '') ksort($sizes[$size]);
  return $by ? ['by' => $by, 'size' => $size, 'rows' => $sizes[$size], 'one' => count($sizes) < 2, 'low' => min($ix[$id]), 'high' => max($ix[$id]), 'n' => count($ix[$id])] : [];
}

// "3,000 قطعة": same wording as PriceCalc.qtyLabel in assets/js/price-calc.js
function qty_ar(string $id, int $q): string {
  if (in_array($id, ['rice-paper', 'letterhead'], true)) return number_format($q).' ورقة';
  return $q === 1 ? 'قطعة واحدة' : number_format($q).($q >= 3 && $q <= 10 ? ' قطع' : ' قطعة');
}

$type = str_starts_with($path, '/products') ? 'list' : ($path === '/product.html' ? 'product' : 'home');
$file = ['home' => 'index.html', 'list' => 'products/index.html', 'product' => 'product.html'][$type];
$html = (string)file_get_contents(ROOT.'/'.$file);
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-cache, must-revalidate');

$S = $seo['pages'][$type === 'list' ? 'list' : 'home'] ?? ['title' => 'اطبع.com | ITB3', 'desc' => ''];
$title = $S['title']; $desc = $S['desc']; $canon = $type === 'list' ? '/products/' : '/'; $img = 'assets/images/og/home.jpg';
$robots = ''; $ld = []; $extra = ''; $crumbs = [['الرئيسية', '/']];
$card = fn($p) => '<a href="'.h(url_product($p['id'])).'">'.h($p['name']['ar']).'</a>';

if ($type === 'product') {
  $id = $str('id');
  if ($id === '') { header('Location: /products/', true, 301); exit; }
  $p = $products[$id] ?? null;
  if (!$p) { http_response_code(404); $title = 'المنتج غير موجود | اطبع.com'; $robots = 'noindex'; $canon = '/products/'; }
  else {
    $s = $seo['products'][$id] ?? []; $s += ['n' => $p['name']['ar'], 'title' => $p['name']['ar'], 'desc' => $p['description']['ar'], 'alt' => '', 'body' => '', 'unit' => 'قطعة'];
    $pr = prices($id); $c = $cats[$p['categoryId']] ?? null;
    $title = $s['title'].' | اطبع.com'; $canon = url_product($id);
    $from = $pr ? 'يبدأ من '.iqd(reset($pr['by'])).' لعدد '.number_format(key($pr['by'])) : '';
    $service = !empty($s['service']); // made and installed on site: no delivery fee, cart or file upload in its texts
    $desc = $s['desc'].($service ? '' : ($from ? ' السعر '.$from.'.' : '').' اطلب أونلاين، التوصيل 5,000 د.ع.');
    if (is_file(ROOT."/assets/images/og/$id.jpg")) $img = "assets/images/og/$id.jpg";
    if ($c) $crumbs[] = [$c['name']['ar'], url_cat($c['id'])];
    $crumbs[] = [$p['name']['ar'], $canon];
    if ($pr) $ld[] = ['@type' => 'Product', '@id' => SITE.$canon.'#product', 'name' => $p['name']['ar'], 'alternateName' => [$p['name']['en'], $s['n']], 'description' => $p['description']['ar'],
      'image' => SITE.'/'.photo($p), 'sku' => $id, 'category' => $c['name']['ar'] ?? '', 'brand' => ['@type' => 'Brand', 'name' => 'ITB3'],
      'offers' => ['@type' => 'AggregateOffer', 'priceCurrency' => 'IQD', 'lowPrice' => $pr['low'], 'highPrice' => $pr['high'], 'offerCount' => $pr['n'], 'availability' => 'https://schema.org/InStock', 'url' => SITE.$canon, 'seller' => ['@id' => SITE.'/#org']]];
    if ($service) $ld[] = ['@type' => 'Service', '@id' => SITE.$canon.'#service', 'name' => $p['name']['ar'], 'alternateName' => $p['name']['en'], 'description' => $p['description']['ar'], 'image' => SITE.'/'.photo($p), 'url' => SITE.$canon, 'provider' => ['@id' => SITE.'/#org']];
    // First paint, replaced by the calculator as soon as the scripts run.
    $html = preg_replace_callback('~(<div class="product-layout" id="product-layout">).*?</div>~s', fn($m) => $m[1]
      .'<div class="product-gallery"><div class="product-gallery__main"><img src="'.h(photo($p)).'" alt="'.h($p['name']['ar'].' — '.$s['alt']).'" width="1000" height="747"></div></div>'
      .'<div class="calc-panel"><h1 class="product-title">'.h($p['name']['ar']).'</h1><p>'.h($p['description']['ar']).'</p>'.($from ? '<p><strong>'.h($from).'</strong></p>' : '').'</div>', $html, 1);
    $qa = [];
    if ($service) $qa[] = ['شكد سعر '.$s['n'].'؟', 'السعر حسب النص وقياس الواجهة. اكتب التفاصيل فوق ودزها على الواتساب ويه صورة الواجهة، ونرجعلك بالسعر.'];
    elseif ($pr) $qa[] = ['شكد سعر '.$s['n'].'؟', 'السعر '.$from.'، ويتغير حسب القياس والكمية والورق. الحاسبة فوق تطلعلك السعر النهائي بالدينار قبل ما تطلب.'];
    else $qa[] = ['شكد سعر '.$s['n'].'؟', 'السعر حسب القياس والكمية. دزلنا طلبك على الواتساب ونرجعلك بالسعر.'];
    if ($pr) $qa[] = ['شنو أقل كمية؟', number_format(array_key_first($pr['by'])).' '.$s['unit'].'.'];
    if (!$service) $qa[] = ['شكد أجور التوصيل؟', '5,000 د.ع تنضاف على كل طلب.'];
    $qa[] = ['شلون أطلب؟', $service ? 'اكتب الاسم والقياس والمنطقة، واضغط زر الواتساب. الرسالة تطلع جاهزة، بس ضيف وياها صورة الواجهة والشعار.' : ($id === 'plain-carton' ? 'اختار القياس والكمية، وكمل الطلب من الموقع أو عبر الواتساب.' : 'اختار المواصفات، ضيف المنتج للسلة، وارفع ملف التصميم ويه الطلب. أو دز الطلب مباشرة على الواتساب.')];
    $table = '';
    if ($pr && count($pr['rows']) > 1) {
      $rows = ''; foreach (array_slice($pr['rows'], 0, 7, true) as $q => $v) $rows .= '<tr><td>'.number_format($q).'</td><td>'.iqd($v).'</td></tr>';
      $table = '<table><caption>أسعار '.h($s['n']).' حسب الكمية'.($pr['one'] ? '' : ' — قياس '.h($pr['size'])).'</caption><thead><tr><th>العدد</th><th>السعر يبدأ من</th></tr></thead><tbody>'.$rows.'</tbody></table>';
    }
    $rel = array_filter($products, fn($x) => $x['categoryId'] === $p['categoryId'] && $x['id'] !== $id);
    $extra = '<h2>'.h($s['title']).'</h2><p>'.h($s['body']).'</p>'.($s['alt'] ? '<p class="seo-alt">يسموه هم: '.h($s['alt']).'</p>' : '')
      .$table.'<div class="seo-qa">'.implode('', array_map(fn($x) => '<h3>'.h($x[0]).'</h3><p>'.h($x[1]).'</p>', $qa)).'</div>'
      .($rel ? '<h3>منتجات قريبة</h3><p class="seo-links">'.implode('', array_map($card, $rel)).'</p>' : '');
  }
} elseif ($type === 'list') {
  $crumbs[] = ['المنتجات', '/products/'];
  $c = $cats[$str('cat')] ?? null; $list = $products; $h1 = 'المنتجات';
  if ($c) {
    $s = ($seo['categories'][$c['id']] ?? []) + ['title' => $c['name']['ar'], 'desc' => $c['description']['ar']];
    $title = $s['title'].' | اطبع.com'; $desc = $s['desc']; $canon = url_cat($c['id']); $crumbs[] = [$c['name']['ar'], $canon]; $h1 = $c['name']['ar'];
    $list = array_filter($products, fn($p) => $p['categoryId'] === $c['id']);
    $extra = '<h2>'.h($s['title']).'</h2><p>'.h($desc).'</p>';
  } else $extra = '<h2>'.h('منتجات الطباعة وأسعارها في العراق').'</h2><p>'.h($desc).'</p>';
  if ($str('q') !== '') $robots = 'noindex,follow';
  $extra .= '<p class="seo-links">'.implode('', array_map(fn($x) => '<a href="'.h(url_cat($x['id'])).'">'.h($x['name']['ar']).'</a>', $cats)).'</p>';
  $html = preg_replace('~<h1 data-i18n="nav_products"></h1>~', '<h1 data-i18n="nav_products">'.h($h1).'</h1>', $html, 1);
  $items = implode('', array_map(function ($p) { $pr = prices($p['id']);
    return '<div class="product-card"><a class="product-card__img" href="'.h(url_product($p['id'])).'"><img src="/'.h(photo($p)).'" alt="'.h($p['name']['ar']).'" loading="lazy" width="400" height="300"></a><div class="product-card__body"><div class="product-card__name"><a href="'.h(url_product($p['id'])).'">'.h($p['name']['ar']).'</a></div>'.($pr ? '<p>يبدأ من '.iqd(reset($pr['by'])).' / '.h(qty_ar($p['id'], key($pr['by']))).'</p>' : '').'</div></div>'; }, $list));
  $html = preg_replace_callback('~(id="products-grid">)<div.*?</div>~s', fn($m) => $m[1].$items, $html, 1);
  $ld[] = ['@type' => 'ItemList', 'itemListElement' => array_map(fn($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => SITE.url_product($p['id']), 'name' => $p['name']['ar']], array_values($list), array_keys(array_values($list)))];
} else {
  $ld[] = ['@type' => 'WebSite', '@id' => SITE.'/#site', 'url' => SITE.'/', 'name' => 'اطبع.com', 'alternateName' => ['ITB3', 'itb3.com', 'اطبع'], 'inLanguage' => 'ar-IQ', 'publisher' => ['@id' => SITE.'/#org']];
  $groups = '';
  foreach ($cats as $c) { $in = array_filter($products, fn($p) => $p['categoryId'] === $c['id']);
    $groups .= '<h3><a href="'.h(url_cat($c['id'])).'">'.h($c['name']['ar']).'</a></h3><p class="seo-links">'.implode('', array_map(fn($p) => '<a href="'.h(url_product($p['id'])).'">'.h($seo['products'][$p['id']]['n'] ?? $p['name']['ar']).'</a>', $in)).'</p>'; }
  $extra = '<h2>مطبعة أونلاين في بغداد</h2><p>اطبع.com مطبعة أونلاين في بغداد تطلب منها من الموبايل بدون ما تروح للمطبعة. تختار المنتج، تشوف السعر بالدينار حسب القياس والكمية، ترفع التصميم، ونوصله لبابك. التسليم داخل بغداد خلال 24 إلى 48 ساعة، والتوصيل 5,000 د.ع.</p>'.$groups;
}
if ($type !== 'home' || $ld) $ld[] = ['@type' => 'OnlineStore', '@id' => SITE.'/#org', 'name' => 'اطبع.com — ITB3', 'alternateName' => 'ITB3', 'url' => SITE.'/', 'logo' => SITE.'/assets/images/icons/icon-512.png',
  'description' => 'مطبعة أونلاين في بغداد، العراق', 'telephone' => PHONE, 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'بغداد', 'addressCountry' => 'IQ'], 'areaServed' => ['@type' => 'Country', 'name' => 'العراق'],
  'contactPoint' => ['@type' => 'ContactPoint', 'telephone' => PHONE, 'contactType' => 'customer service', 'areaServed' => 'IQ', 'availableLanguage' => ['ar', 'en', 'ku']], 'sameAs' => ['https://www.instagram.com/itb3.com_iq']];
if (count($crumbs) > 1) {
  $ld[] = ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => SITE.$c[1]], $crumbs, array_keys($crumbs))];
  if ($type === 'product') $html = str_replace('id="breadcrumb"></div>', 'id="breadcrumb">'.implode('<span class="sep">›</span>', array_map(fn($c) => '<a href="'.h($c[1]).'">'.h($c[0]).'</a>', $crumbs)).'</div>', $html);
}

// Arabic labels: fill the empty data-i18n elements the scripts would fill later.
$js = (string)file_get_contents(ROOT.'/assets/js/i18n.js');
if (preg_match('~\bar:\s*\{(.*?)\n    \},~s', $js, $m) && preg_match_all("~(\w+):'((?:[^'\\\\]|\\\\.)*)'~u", $m[1], $mm)) {
  $ar = array_map('stripslashes', array_combine($mm[1], $mm[2]));
  $html = preg_replace_callback('~(<(\w+)\b[^>]*\bdata-i18n="(\w+)"[^>]*>)(</\2>)~u', fn($x) => $x[1].h($ar[$x[3]] ?? '').$x[4], $html) ?? $html;
}

// Head: drop the page's own copies of these tags, then write one set.
$html = preg_replace(['~<title>.*?</title>\s*~s', '~<meta (?:name="(?:description|robots)"|property="og:[^"]*")[^>]*>\s*~', '~<link rel="canonical"[^>]*>\s*~'], '', $html);
$css = 'assets/css/seo.css';
$head = '<title>'.h($title).'</title>'."\n".'<meta name="description" content="'.h($desc).'">'."\n"
  .($robots ? '<meta name="robots" content="'.$robots.'">' : '<meta name="robots" content="max-image-preview:large">')."\n"
  .'<link rel="canonical" href="'.h(SITE.$canon).'">'."\n"
  .'<meta property="og:type" content="website"><meta property="og:site_name" content="اطبع.com"><meta property="og:locale" content="ar_IQ">'
  .'<meta property="og:title" content="'.h($title).'"><meta property="og:description" content="'.h($desc).'"><meta property="og:url" content="'.h(SITE.$canon).'">'
  .'<meta property="og:image" content="'.h(SITE.'/'.$img).'"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta name="twitter:card" content="summary_large_image">'."\n"
  .'<link rel="stylesheet" href="/'.$css.'?v='.substr(md5_file(ROOT.'/'.$css), 0, 8).'">'."\n"
  .'<script type="application/ld+json">'.json_encode(['@context' => 'https://schema.org', '@graph' => $ld], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG).'</script>'."\n";
$html = preg_replace_callback('~(<meta name="viewport"[^>]*>\s*)~', fn($m) => $m[1].$head, $html, 1);
if ($extra) $html = preg_replace_callback('~</main>~', fn() => '<section class="sec seo-info" lang="ar" dir="rtl"><div class="container">'.$extra.'</div></section>'."\n".'</main>', $html, 1);
echo $html;
