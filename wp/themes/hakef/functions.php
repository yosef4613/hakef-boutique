<?php
/**
 * הכיף שבאפיה: תבנית למתכונים ולמוצרים (שאר האתר סטטי).
 * הכותרת והתחתית (header.php / footer.php) ונתוני הקטלוג (catalog-data.php) נוצרים אוטומטית על ידי build/build.py,
 * כדי שיהיו זהים לשאר האתר.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/catalog-data.php';

const HAKEF_SITE = array(
	'name'  => 'הכיף שבאפיה',
	'wa'    => '972509153197',
	'phone' => '050-915-3197',
);

add_action( 'after_setup_theme', function () {
	add_theme_support( 'post-thumbnails' );
	add_image_size( 'hakef-card', 640, 800, true );
	add_image_size( 'hakef-hero', 1400, 1050, false );
} );

/* ניקוי: בלי סקריפטים וסגנונות שוורדפרס מוסיף ושלא צריך */
remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
remove_action( 'wp_print_styles', 'print_emoji_styles' );
remove_action( 'wp_head', 'wp_generator' );
remove_action( 'wp_head', 'rsd_link' );
remove_action( 'wp_head', 'wlwmanifest_link' );
remove_action( 'wp_head', 'wp_shortlink_wp_head' );
remove_action( 'wp_head', 'rest_output_link_wp_head' );
remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
remove_action( 'wp_head', 'feed_links', 2 );
remove_action( 'wp_head', 'feed_links_extra', 3 );
remove_action( 'wp_head', 'rel_canonical' );
add_action( 'wp_enqueue_scripts', function () {
	foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles' ) as $h ) {
		wp_dequeue_style( $h );
	}
}, 100 );

/* באתר הזה וורדפרס מציג רק מתכונים ומוצרים. כל כתובת אחרת שמגיעה אליו עוברת לדף הבית */
add_action( 'template_redirect', function () {
	if ( is_singular( array( 'recipe', 'hakef_product' ) ) || is_post_type_archive( 'recipe' ) || get_query_var( 'hakef_cat' ) || get_query_var( 'hakef_page' ) || is_404() || is_robots() ) {
		return;
	}
	// דף הבית הוא קובץ סטטי (index.html). אם בכל זאת וורדפרס התבקש להציג אותו, מגישים את הקובץ, בלי הפניה במעגל.
	if ( is_front_page() || is_home() ) {
		$static = ABSPATH . 'index.html';
		if ( is_readable( $static ) ) {
			header( 'Content-Type: text/html; charset=utf-8' );
			readfile( $static ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			exit;
		}
		return; // לפני העלייה לאוויר: index.php מציג הודעה קצרה
	}
	if ( get_query_var( 'sitemap' ) || get_query_var( 'sitemap-subtype' ) || get_query_var( 'sitemap-stylesheet' ) ) {
		return;
	}
	wp_safe_redirect( home_url( '/' ), 301 );
	exit;
}, 20 );

/* ------------------------------------------------------------------ ראש העמוד */
function hakef_set_head( array $args ) {
	$GLOBALS['hakef_head'] = $args;
}

function hakef_head_meta() {
	$h     = isset( $GLOBALS['hakef_head'] ) ? $GLOBALS['hakef_head'] : array();
	$title = isset( $h['title'] ) ? $h['title'] : HAKEF_SITE['name'];
	$desc  = isset( $h['desc'] ) ? $h['desc'] : '';
	$canon = isset( $h['canonical'] ) ? $h['canonical'] : home_url( add_query_arg( array() ) );
	$img   = ! empty( $h['image'] ) ? $h['image'] : home_url( '/assets/img/og-image.jpg' );
	echo '<title>' . esc_html( $title ) . "</title>\n";
	if ( $desc ) {
		echo '<meta name="description" content="' . esc_attr( $desc ) . "\">\n";
	}
	if ( ! empty( $h['noindex'] ) ) {
		echo "<meta name=\"robots\" content=\"noindex\">\n";
	}
	echo '<link rel="canonical" href="' . esc_url( $canon ) . "\">\n";
	echo '<meta property="og:type" content="' . esc_attr( isset( $h['og_type'] ) ? $h['og_type'] : 'website' ) . "\">\n";
	echo "<meta property=\"og:locale\" content=\"he_IL\">\n";
	echo '<meta property="og:site_name" content="' . esc_attr( HAKEF_SITE['name'] ) . "\">\n";
	echo '<meta property="og:title" content="' . esc_attr( $title ) . "\">\n";
	if ( $desc ) {
		echo '<meta property="og:description" content="' . esc_attr( $desc ) . "\">\n";
	}
	echo '<meta property="og:url" content="' . esc_url( $canon ) . "\">\n";
	echo '<meta property="og:image" content="' . esc_url( $img ) . "\">\n";
	echo "<meta name=\"twitter:card\" content=\"summary_large_image\">\n";
	foreach ( isset( $h['ld'] ) ? $h['ld'] : array() as $ld ) {
		echo '<script type="application/ld+json">' . wp_json_encode( $ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
	}
}

/* ------------------------------------------------------------------ עזרים */
function hakef_wa( $text ) {
	if ( false === strpos( $text, 'hakef.com' ) ) {
		$text .= "\n\n(נשלח מהאתר hakef.com)";   // כך יודעים שהפנייה הגיעה מהאתר, ואפשר לחפש "hakef" בוואטסאפ
	}
	return 'https://wa.me/' . HAKEF_SITE['wa'] . '?text=' . rawurlencode( $text );
}

/** סמל וואטסאפ (זהה לזה שבשאר האתר) */
function hakef_wa_icon() {
	return '<svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.4.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.1.7a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .2-1.3c-.1-.1-.3-.2-.5-.3Z"/></svg>';
}

function hakef_summary( $post_id ) {
	$m = function_exists( 'hakef_recipe_meta' ) ? hakef_recipe_meta( $post_id ) : array( 'summary' => '' );
	return trim( $m['summary'] ) ? trim( $m['summary'] ) : 'מתכון מהמטבח של הכיף שבאפיה.';
}

/** תמונת המתכון, או כריכה מעוצבת עם השם כשאין תמונה */
function hakef_recipe_visual( $post_id, $size, $sizes, $lazy = true ) {
	if ( has_post_thumbnail( $post_id ) ) {
		return get_the_post_thumbnail( $post_id, $size, array(
			'sizes'    => $sizes,
			'loading'  => $lazy ? 'lazy' : 'eager',
			'decoding' => 'async',
			'alt'      => get_the_title( $post_id ),
		) );
	}
	return '<div class="recipe-cover" aria-hidden="true"><span class="recipe-cover__brand">' . esc_html( HAKEF_SITE['name'] ) . ' · מתכון</span>'
		. '<span class="recipe-cover__title">' . esc_html( get_the_title( $post_id ) ) . '</span></div>';
}

function hakef_recipe_card( $post_id, $heading = 'h2' ) {
	$m    = function_exists( 'hakef_recipe_meta' ) ? hakef_recipe_meta( $post_id ) : array( 'time' => '' );
	$meta = $m['time'] ? '<span class="r-card__meta">' . esc_html( $m['time'] ) . '</span>' : '';
	return '<article class="r-card"><a href="' . esc_url( get_permalink( $post_id ) ) . '">'
		. hakef_recipe_visual( $post_id, 'hakef-card', '(max-width: 760px) 92vw, 380px' )
		. '<' . $heading . ' class="r-card__name">' . esc_html( get_the_title( $post_id ) ) . '</' . $heading . '>'
		. '<p class="r-card__text">' . esc_html( hakef_summary( $post_id ) ) . '</p>' . $meta . '</a></article>';
}

function hakef_breadcrumbs( array $items ) {
	$parts = array( '<a href="' . esc_url( home_url( '/' ) ) . '">דף הבית</a>' );
	$ld    = array( array( '@type' => 'ListItem', 'position' => 1, 'name' => 'דף הבית', 'item' => home_url( '/' ) ) );
	$pos   = 2;
	foreach ( $items as $it ) {
		list( $name, $url ) = $it;
		$parts[] = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : '<span aria-current="page">' . esc_html( $name ) . '</span>';
		$el      = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => $name );
		if ( $url ) {
			$el['item'] = $url;
		}
		$ld[] = $el;
	}
	return array(
		'<nav class="crumbs container" aria-label="פירורי לחם">' . implode( ' <span aria-hidden="true">/</span> ', $parts ) . '</nav>',
		array( '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $ld ),
	);
}

function hakef_cta_band( $title = 'אין זמן לאפות?', $text = 'בר קינוחים, מגשי פטיפורים ועוגות מעוצבות לאירוע שלכם, טריים ובהזמנה אישית. ירושלים והסביבה.', $label = 'לתכנון הבר והצעת מחיר' ) {
	return '<section class="cta-band"><div class="container cta-band__inner"><div><h2>' . esc_html( $title ) . '</h2>'
		. '<p>' . esc_html( $text ) . '</p></div>'
		. '<a class="btn btn--primary" href="' . esc_url( home_url( '/#plan' ) ) . '" data-order="bar">' . esc_html( $label ) . ' <span aria-hidden="true">←</span></a></div></section>';
}

/* ------------------------------------------------------------------ עמודי המוצרים */
add_filter( 'template_include', function ( $template ) {
	if ( is_404() ) {
		return $template;
	}
	$map = array( 'shop' => 'hakef-shop.php', 'prices' => 'hakef-prices.php' );
	if ( get_query_var( 'hakef_cat' ) ) {
		$t = locate_template( 'hakef-category.php' );
	} elseif ( isset( $map[ get_query_var( 'hakef_page' ) ] ) ) {
		$t = locate_template( $map[ get_query_var( 'hakef_page' ) ] );
	}
	return ! empty( $t ) ? $t : $template;
} );

/** הכפתור התחתון בטלפון (בתחתית). ברירת המחדל: מתכנן הבר. עמוד מוצר מגדיר וואטסאפ עם שם המוצר */
function hakef_mobile_cta() {
	$cta = isset( $GLOBALS['hakef_mobile_cta'] ) ? $GLOBALS['hakef_mobile_cta'] : null;
	if ( $cta ) {
		list( $href, $label, $is_wa ) = $cta;
		echo '<div class="mobile-cta" data-mobile-cta aria-hidden="true">' . "\n"
			. '  <a class="btn btn--primary" href="' . esc_url( $href ) . '"' . ( $is_wa ? ' target="_blank" rel="noopener" data-wa' : '' ) . ' tabindex="-1">'
			. ( $is_wa ? hakef_wa_icon() . ' ' : '' ) . esc_html( $label ) . "</a>\n</div>";
		return;
	}
	echo '<div class="mobile-cta" data-mobile-cta aria-hidden="true">' . "\n"
		. '  <a class="btn btn--primary" href="' . esc_url( hakef_wa( 'שלום, הגעתי מהאתר של הכיף שבאפיה ואשמח לפרטים' ) ) . '" target="_blank" rel="noopener" data-wa tabindex="-1">' . hakef_wa_icon() . ' הצעת מחיר בוואטסאפ</a>' . "\n</div>";
}

/** "החל מ" (מחיר מהמחירון). בלי נתוני מוצר לגוגל: הם דורשים משלוח, החזרות ומזהה מוצר */
function hakef_price_html( array $p, $cls, $note = '' ) {
	if ( ! $p['price_from'] ) {
		return '';
	}
	return '<p class="' . esc_attr( $cls ) . '">החל מ־<strong>' . (int) $p['price_from'] . ' ₪</strong>' . ( $p['price_unit'] ? ' ' . esc_html( $p['price_unit'] ) : '' )
		. ( $note ? ' <span class="product__price-note">· ' . esc_html( $note ) . '</span>' : '' ) . '</p>';
}

/** סוגריים בסוף השם (למשל "(24 יחידות)") לא נשברים באמצע השורה */
function hakef_nowrap_paren( $name ) {
	if ( preg_match( '/^(.*?)\s*(\([^()]*\))\s*$/u', $name, $m ) ) {
		return esc_html( $m[1] ) . ' <span class="nowrap">' . esc_html( $m[2] ) . '</span>';
	}
	return esc_html( $name );
}

function hakef_product_card( array $p, $heading = 'h3' ) {
	return '<article class="p-card">' . "\n" . '          <a href="' . esc_url( $p['url'] ) . '">' . "\n            "
		. hakef_product_img( $p, '(max-width: 760px) 46vw, 290px' ) . "\n            "
		. '<' . $heading . ' class="p-card__name">' . esc_html( $p['name'] ) . '</' . $heading . ">\n            "
		. '<p class="p-card__text">' . esc_html( $p['short'] ) . '</p>' . hakef_price_html( $p, 'p-card__price' ) . "\n          </a>\n        </article>";
}

function hakef_product_grid( array $items, $heading = 'h3' ) {
	return '<div class="p-grid">' . "\n        " . implode( "\n        ", array_map( function ( $p ) use ( $heading ) { return hakef_product_card( $p, $heading ); }, $items ) ) . "\n      </div>";
}

/** ראש עמוד בשלוש שכבות: צילום אמיתי ברקע, הטקסט באמצע, הכפתור בחזית */
function hakef_page_band( array $img, $crumbs, $head_html ) {
	return '<div class="page-band">' . "\n" . '  <figure class="page-band__back" aria-hidden="true">' . hakef_static_img( $img, '', '100vw', false ) . "</figure>\n  "
		. $crumbs . "\n" . $head_html . "\n  </div>";
}

function hakef_faq_block( array $items, $heading = 'שאלות נפוצות' ) {
	$det = '';
	foreach ( $items as $qa ) {
		$det .= '        <details><summary>' . esc_html( $qa[0] ) . '</summary><p>' . esc_html( $qa[1] ) . "</p></details>\n";
	}
	$html = '<section class="faq section" aria-labelledby="faq-title">' . "\n" . '    <div class="container faq__grid">' . "\n"
		. '      <header class="section-head"><p class="eyebrow">שאלות נפוצות</p><h2 id="faq-title">' . esc_html( $heading ) . "</h2></header>\n"
		. '      <div class="faq__list">' . "\n" . $det . "      </div>\n    </div>\n  </section>";
	$ld = array(
		'@context'   => 'https://schema.org',
		'@type'      => 'FAQPage',
		'mainEntity' => array_map( function ( $qa ) {
			return array( '@type' => 'Question', 'name' => $qa[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $qa[1] ) );
		}, $items ),
	);
	return array( $html, $ld );
}

function hakef_item_list_ld( $name, array $items ) {
	$list = array();
	foreach ( array_values( $items ) as $i => $p ) {
		$list[] = array( '@type' => 'ListItem', 'position' => $i + 1, 'url' => $p['url'], 'name' => $p['name'] );
	}
	return array( '@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $name, 'itemListElement' => $list );
}

/** כתובת תמונה סטטית אחת ברוחב עד 800 (לשיתוף) */
function hakef_static_img_url( array $img ) {
	$ws  = array_map( 'intval', (array) $img['ws'] );
	$fit = array_filter( $ws, function ( $x ) { return $x <= 800; } );
	return home_url( '/assets/img/' . rawurlencode( $img['key'] ) . '-' . ( $fit ? max( $fit ) : min( $ws ) ) . '.webp' );
}

function hakef_cat_img( array $cat ) {
	return array( 'key' => $cat['img'], 'w' => $cat['w'], 'h' => $cat['h'], 'ws' => $cat['ws'] );
}

/* ------------------------------------------------------------------ מעבר לטופס הבקשה (בדף הבית) עם מה שנבחר */
/** "מה מזמינים" בטופס לפי הקטגוריה (ריק: בלי סימון, רק שם הפריט) */
function hakef_order_what( $cat_slug, $product_slug = '' ) {
	if ( 'בר-לארוע' === $product_slug ) {
		return 'בר פטיפורים מעוצב';
	}
	$map = array( 'עוגות' => 'עוגה מעוצבת', 'פטיפורים' => 'מגשי פטיפורים וקינוחים' );
	return isset( $map[ $cat_slug ] ) ? $map[ $cat_slug ] : '';
}

/** קישור לטופס הבקשה, שמעביר אליו את שם הפריט ואת "מה מזמינים" (site.js) */
function hakef_mail_order_link( $item, $what = '', $label = 'שליחת הבקשה במייל' ) {
	return '<a class="text-link" href="' . esc_url( home_url( '/#request-form' ) ) . '" data-order="item" data-item="' . esc_attr( $item ) . '"'
		. ( $what ? ' data-what="' . esc_attr( $what ) . '"' : '' ) . '>' . esc_html( $label ) . '</a>';
}

