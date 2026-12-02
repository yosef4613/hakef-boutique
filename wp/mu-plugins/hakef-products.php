<?php
/**
 * Plugin Name: הכיף שבאפיה: מוצרים
 * Description: המוצרים באתר נשמרים בוורדפרס (סוג תוכן hakef_product), כדי שאפשר יהיה להוסיף ולעדכן אותם מאזור הניהול (/ניהול/). עמודי המוצר, הקטגוריות, "כל המוצרים" והמחירון מוצגים מכאן, באותו עיצוב כמו שאר האתר. כולל ייבוא ראשוני של 19 המוצרים מהאתר הסטטי, וקטלוג עדכני לסוכנים (llms.txt, catalog.json).
 *
 * הקטגוריות עצמן קבועות, ומוגדרות ב־build/build.py (נכתבות ל־themes/hakef/catalog-data.php).
 */

defined( 'ABSPATH' ) || exit;

const HAKEF_PRODUCTS_VERSION = '1';
const HAKEF_PRODUCTS_SEED    = 1;

/* ------------------------------------------------------------------ סוג התוכן והכתובות */
add_action( 'init', function () {
	register_post_type( 'hakef_product', array(
		'labels'          => array(
			'name'                  => 'מוצרים',
			'singular_name'         => 'מוצר',
			'menu_name'             => 'מוצרים',
			'add_new'               => 'מוצר חדש',
			'add_new_item'          => 'הוספת מוצר',
			'edit_item'             => 'עריכת מוצר',
			'all_items'             => 'כל המוצרים',
			'search_items'          => 'חיפוש מוצרים',
			'not_found'             => 'אין מוצרים',
			'featured_image'        => 'תמונת המוצר',
			'set_featured_image'    => 'בחירת תמונה',
			'remove_featured_image' => 'הסרת התמונה',
		),
		'public'          => true,
		'has_archive'     => false,
		'rewrite'         => array( 'slug' => 'product', 'with_front' => false ),
		'supports'        => array( 'title', 'thumbnail', 'page-attributes' ),
		'menu_icon'       => 'dashicons-cart',
		'menu_position'   => 4,
		'show_in_rest'    => false,
		'capability_type' => 'post',
		'map_meta_cap'    => true,
	) );
	add_rewrite_rule( '^product-category/([^/]+)/?$', 'index.php?hakef_cat=$matches[1]', 'top' );
	add_rewrite_rule( '^shop/?$', 'index.php?hakef_page=shop', 'top' );
	add_rewrite_rule( '^prices/?$', 'index.php?hakef_page=prices', 'top' );
} );

add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'hakef_cat';
	$vars[] = 'hakef_page';
	return $vars;
} );

/* רענון הכתובות כשמשהו כאן או באזור הניהול משתנה. בעדיפות מאוחרת, אחרי שכל סוגי התוכן (גם המתכונים) נרשמו */
add_action( 'init', function () {
	$key = HAKEF_PRODUCTS_VERSION . '|' . ( defined( 'HAKEF_MANAGE_VERSION' ) ? HAKEF_MANAGE_VERSION : '' );
	if ( get_option( 'hakef_rewrite_key' ) !== $key ) {
		flush_rewrite_rules( false );
		update_option( 'hakef_rewrite_key', $key );
	}
}, 99 );

/* ------------------------------------------------------------------ נתונים */
function hakef_catalog( $fresh = false ) {
	static $d = null;
	if ( null === $d || $fresh ) {
		$d = function_exists( 'hakef_catalog_data' ) ? hakef_catalog_data() : array( 'area' => 'ירושלים והסביבה', 'categories' => array(), 'faq' => array(), 'imgs' => array() );
		// קטגוריות שנוספו מאזור הניהול (מעבר לקבועות שבבנייה)
		$base = $d['categories'] ? $d['categories'][0] : null;
		foreach ( $d['categories'] as $c ) {
			if ( 'פטיפורים' === $c['slug'] ) {
				$base = $c;   // תמונת רקע לקטגוריה חדשה, עד שיהיו לה מוצרים עם תמונה סטטית
			}
		}
		$have = wp_list_pluck( $d['categories'], 'slug' );
		foreach ( (array) get_option( 'hakef_cats_extra', array() ) as $c ) {
			if ( empty( $c['slug'] ) || empty( $c['name'] ) || in_array( $c['slug'], $have, true ) ) {
				continue;
			}
			$c += array(
				'h1'    => $c['name'] . ' בהזמנה אישית',
				'title' => $c['name'] . ' בהזמנה אישית בירושלים | ' . ( defined( 'HAKEF_SITE' ) ? HAKEF_SITE['name'] : 'הכיף שבאפיה' ),
				'meta'  => $c['name'] . ' בהזמנה אישית לאירועים, טריים מהמטבח של הכיף שבאפיה. ירושלים והסביבה.',
				'card'  => $c['name'],
				'intro' => array( $c['name'] . ' בהזמנה אישית לאירוע שלכם, בהכנה טרייה במטבח של הכיף שבאפיה.' ),
			);
			if ( empty( $c['img'] ) && $base ) {
				foreach ( array( 'img', 'w', 'h', 'ws' ) as $k ) {
					$c[ $k ] = $base[ $k ];
				}
			}
			$c['extra']          = true;
			$d['categories'][]   = $c;
			$have[]              = $c['slug'];
		}
	}
	return $d;
}

/** קטגוריה חדשה (מאזור הניהול). מחזיר את הכתובת שלה (slug). $texts: h1, meta, intro (נכתבים לבד, אם יש) */
function hakef_cat_add( $name, array $texts = array() ) {
	$name = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $name ) ) );
	$name = mb_substr( $name, 0, 40 );
	if ( '' === $name ) {
		return '';
	}
	foreach ( hakef_cats() as $c ) {
		if ( $c['name'] === $name || $c['slug'] === $name ) {
			return $c['slug'];   // כבר קיימת
		}
	}
	$slug = trim( preg_replace( '/[^\p{L}\p{N}]+/u', '-', $name ), '-' );
	$slug = '' === $slug ? 'קטגוריה' : $slug;
	$base = $slug;
	for ( $i = 2; hakef_cat( $slug ); $i++ ) {
		$slug = $base . '-' . $i;
	}
	$cat = array( 'slug' => $slug, 'name' => $name );
	foreach ( array( 'h1', 'meta' ) as $k ) {
		if ( ! empty( $texts[ $k ] ) ) {
			$cat[ $k ] = mb_substr( wp_strip_all_tags( $texts[ $k ] ), 0, 'meta' === $k ? 160 : 80 );
		}
	}
	if ( ! empty( $texts['intro'] ) ) {
		$cat['intro'] = array_slice( array_values( array_filter( array_map( 'trim', array_map( 'wp_strip_all_tags', (array) $texts['intro'] ) ) ) ), 0, 3 );
	}
	if ( ! empty( $cat['h1'] ) ) {
		$cat['title'] = $cat['h1'] . ' | ' . ( defined( 'HAKEF_SITE' ) ? HAKEF_SITE['name'] : 'הכיף שבאפיה' );
	}
	$extra   = (array) get_option( 'hakef_cats_extra', array() );
	$extra[] = $cat;
	update_option( 'hakef_cats_extra', $extra, false );
	hakef_catalog( true );
	return $slug;
}

function hakef_cats() {
	return hakef_catalog()['categories'];
}

function hakef_cat( $slug ) {
	foreach ( hakef_cats() as $c ) {
		if ( $c['slug'] === $slug ) {
			return $c;
		}
	}
	return null;
}

function hakef_cat_by_name( $name ) {
	foreach ( hakef_cats() as $c ) {
		if ( $c['name'] === trim( (string) $name ) ) {
			return $c;
		}
	}
	return null;
}

function hakef_cat_url( $slug ) {
	return home_url( '/product-category/' . rawurlencode( $slug ) . '/' );
}

/** זמן הזמנה מראש: מפתח => טקסט */
function hakef_lead_options() {
	return array(
		'days' => 'כ־4 ימים מראש',
		'week' => 'לפחות שבוע מראש',
	);
}

/** מוצר אחד כמערך פשוט, באותו מבנה שבו התבניות והקטלוג משתמשים */
function hakef_product( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'hakef_product' !== $post->post_type ) {
		return null;
	}
	$id    = $post->ID;
	$img   = json_decode( (string) get_post_meta( $id, '_hp_img', true ), true );
	$price = get_post_meta( $id, '_hp_price', true );
	$desc  = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) get_post_meta( $id, '_hp_desc', true ) ) ) ) );
	$lead  = (string) get_post_meta( $id, '_hp_lead', true );
	$cat   = (string) get_post_meta( $id, '_hp_cat', true );
	$more  = array_values( array_diff( array_filter( explode( ',', (string) get_post_meta( $id, '_hp_more', true ) ) ), array( $cat ) ) );
	$tags  = hakef_tags_parse( get_post_meta( $id, '_hp_tags', true ) );
	return array(
		'id'         => $id,
		'name'       => $post->post_title,
		'slug'       => urldecode( $post->post_name ),
		'url'        => get_permalink( $id ),
		'status'     => $post->post_status,
		'cat'        => $cat,                 // הקטגוריה הראשית (כל המוצרים, מחירון, פירורי לחם)
		'cats'       => array_merge( array( $cat ), $more ), // כל הקטגוריות שבהן המוצר מופיע
		'short'      => (string) get_post_meta( $id, '_hp_short', true ),
		'desc'       => $desc,
		'price_from' => '' === $price || null === $price ? null : (int) $price,
		'price_unit' => (string) get_post_meta( $id, '_hp_unit', true ),
		'lead'       => isset( hakef_lead_options()[ $lead ] ) ? $lead : 'days',
		'featured'   => (bool) get_post_meta( $id, '_hp_featured', true ),
		'alt'        => (string) get_post_meta( $id, '_hp_alt', true ),
		'img'        => is_array( $img ) ? $img : null,          // תמונה סטטית מהאתר הקודם (assets/img)
		'thumb'      => (int) get_post_thumbnail_id( $id ),       // תמונה שהועלתה מאזור הניהול (גוברת על הסטטית)
		'tags'       => $tags,                                   // תגיות: "שוקולד", "יום הולדת"...
	);
}

/** תגיות מטקסט (פסיקים): ניקוי, בלי כפילויות, עד 8 */
function hakef_tags_parse( $text ) {
	$out = array();
	foreach ( preg_split( '/[,،;\n]+/u', (string) $text ) as $t ) {
		$t = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( str_replace( '#', '', $t ) ) ) );
		if ( '' !== $t && mb_strlen( $t ) <= 24 && ! in_array( $t, $out, true ) ) {
			$out[] = $t;
		}
	}
	return array_slice( $out, 0, 8 );
}

function hakef_tag_url( $tag ) {
	return home_url( '/shop/' ) . '?tg=' . rawurlencode( $tag );   // לא tag: זה שם שמור בוורדפרס
}

/** כל המוצרים לפי הסדר. עם $cat: כל מה שמופיע בקטגוריה (גם כקטגוריה נוספת) */
function hakef_products( $cat = '', $status = 'publish' ) {
	$posts = get_posts( array(
		'post_type'        => 'hakef_product',
		'post_status'      => $status,
		'numberposts'      => -1,
		'orderby'          => array( 'menu_order' => 'ASC', 'date' => 'ASC' ),
		'suppress_filters' => false,
	) );
	$out = array();
	foreach ( $posts as $p ) {
		$x = hakef_product( $p );
		if ( $x && ( ! $cat || in_array( $cat, $x['cats'], true ) ) ) {
			$out[] = $x;
		}
	}
	return $out;
}

function hakef_price_text( array $p ) {
	if ( ! $p['price_from'] ) {
		return 'לפי הצעת מחיר';
	}
	return 'החל מ־' . $p['price_from'] . ' ₪' . ( $p['price_unit'] ? ' ' . $p['price_unit'] : '' );
}

/** תמונה סטטית מ־assets/img בכמה רוחבים (כמו img() בבנייה) */
function hakef_static_img( array $img, $alt, $sizes, $lazy = true, $cls = '' ) {
	$ws = array_map( 'intval', (array) $img['ws'] );
	sort( $ws );
	if ( ! $ws ) {
		return '';
	}
	$small = array_values( array_filter( $ws, function ( $w ) { return $w <= 800; } ) );
	$src_w = end( $ws ) <= 800 ? end( $ws ) : ( $small ? end( $small ) : $ws[0] );
	$base  = home_url( '/assets/img/' . rawurlencode( $img['key'] ) . '-' );
	$set   = implode( ', ', array_map( function ( $w ) use ( $base ) { return $base . $w . '.webp ' . $w . 'w'; }, $ws ) );
	return '<img' . ( $cls ? ' class="' . esc_attr( $cls ) . '"' : '' ) . ' src="' . esc_url( $base . $src_w . '.webp' ) . '" srcset="' . esc_attr( $set ) . '" sizes="' . esc_attr( $sizes ) . '"'
		. ' width="' . (int) $img['w'] . '" height="' . (int) $img['h'] . '"' . ( $lazy ? ' loading="lazy"' : ' fetchpriority="high"' ) . ' decoding="async" alt="' . esc_attr( $alt ) . '">';
}

/** תמונת המוצר: מה שהועלה מאזור הניהול, אחרת הצילום מהאתר הקודם, אחרת כריכה עם השם */
function hakef_product_img( array $p, $sizes, $lazy = true ) {
	$alt = $p['alt'] ? $p['alt'] : $p['name'];
	if ( $p['thumb'] ) {
		$attrs = array( 'sizes' => $sizes, 'loading' => $lazy ? 'lazy' : 'eager', 'decoding' => 'async', 'alt' => $alt );
		if ( ! $lazy ) {
			$attrs['fetchpriority'] = 'high';
		}
		$html = wp_get_attachment_image( $p['thumb'], 'large', false, $attrs );
		if ( $html ) {
			return $html;
		}
	}
	if ( $p['img'] ) {
		return hakef_static_img( $p['img'], $alt, $sizes, $lazy );
	}
	return '<div class="recipe-cover" aria-hidden="true"><span class="recipe-cover__brand">' . esc_html( get_bloginfo( 'name' ) ) . '</span>'
		. '<span class="recipe-cover__title">' . esc_html( $p['name'] ) . '</span></div>';
}

/** כתובת תמונה אחת (לשיתוף ולנתונים מובנים) */
function hakef_product_img_url( array $p, $w = 800 ) {
	if ( $p['thumb'] ) {
		$u = wp_get_attachment_image_url( $p['thumb'], 'large' );
		if ( $u ) {
			return $u;
		}
	}
	if ( $p['img'] ) {
		$ws  = array_map( 'intval', (array) $p['img']['ws'] );
		$fit = array_filter( $ws, function ( $x ) use ( $w ) { return $x <= $w; } );
		$pick = $fit ? max( $fit ) : min( $ws );
		return home_url( '/assets/img/' . rawurlencode( $p['img']['key'] ) . '-' . $pick . '.webp' );
	}
	return home_url( '/assets/img/og-image.jpg' );
}

/* ------------------------------------------------------------------ ייבוא ראשוני מהאתר הסטטי */
function hakef_products_import() {
	if ( (int) get_option( 'hakef_products_seeded' ) >= HAKEF_PRODUCTS_SEED ) {
		return 0;
	}
	$file = __DIR__ . '/hakef-seed/products.json';
	if ( ! is_readable( $file ) ) {
		return 0;
	}
	$items = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! is_array( $items ) ) {
		return 0;
	}
	$n = 0;
	foreach ( $items as $i => $x ) {
		if ( get_page_by_path( $x['slug'], OBJECT, 'hakef_product' ) ) {
			continue;
		}
		$id = wp_insert_post( array(
			'post_type'   => 'hakef_product',
			'post_status' => 'publish',
			'post_title'  => $x['name'],
			'post_name'   => $x['slug'],
			'menu_order'  => $i + 1,
		) );
		if ( ! $id || is_wp_error( $id ) ) {
			continue;
		}
		update_post_meta( $id, '_hp_cat', $x['cats'][0] );
		update_post_meta( $id, '_hp_more', implode( ',', array_slice( $x['cats'], 1 ) ) );
		update_post_meta( $id, '_hp_short', $x['short'] );
		update_post_meta( $id, '_hp_desc', implode( "\n", $x['desc'] ) );
		update_post_meta( $id, '_hp_price', isset( $x['price_from'] ) ? (int) $x['price_from'] : '' );
		update_post_meta( $id, '_hp_unit', isset( $x['price_unit'] ) ? $x['price_unit'] : '' );
		update_post_meta( $id, '_hp_lead', 'בר-לארוע' === $x['slug'] ? 'week' : 'days' );
		update_post_meta( $id, '_hp_featured', empty( $x['featured'] ) ? '' : '1' );
		update_post_meta( $id, '_hp_alt', $x['alt'] );
		update_post_meta( $id, '_hp_img', wp_json_encode( array( 'key' => $x['img'], 'w' => (int) $x['imgW'], 'h' => (int) $x['imgH'], 'ws' => $x['ws'] ), JSON_UNESCAPED_UNICODE ) );
		$n++;
	}
	update_option( 'hakef_products_seeded', HAKEF_PRODUCTS_SEED );
	return $n;
}
add_action( 'admin_init', function () {
	if ( current_user_can( 'manage_options' ) ) {
		hakef_products_import();
	}
} );

/* ------------------------------------------------------------------ מפת האתר: קטגוריות שנוספו מאזור הניהול
   (הקבועות כבר נמצאות ב־sitemap.xml הסטטי) */
add_action( 'wp_sitemaps_init', function ( $server ) {
	if ( ! class_exists( 'WP_Sitemaps_Provider' ) ) {
		return;
	}
	if ( ! class_exists( 'Hakef_Cats_Sitemap' ) ) {
		class Hakef_Cats_Sitemap extends WP_Sitemaps_Provider { // phpcs:ignore
			public function __construct() {
				$this->name        = 'hakefcats';
				$this->object_type = 'hakefcats';
			}
			public function get_url_list( $page_num, $object_subtype = '' ) {
				$out = array();
				foreach ( hakef_cats() as $c ) {
					if ( ! empty( $c['extra'] ) && hakef_products( $c['slug'] ) ) {
						$out[] = array( 'loc' => hakef_cat_url( $c['slug'] ) );
					}
				}
				return $out;
			}
			public function get_max_num_pages( $object_subtype = '' ) {
				return $this->get_url_list( 1 ) ? 1 : 0;
			}
		}
	}
	$server->registry->add_provider( 'hakefcats', new Hakef_Cats_Sitemap() );
} );

/* ------------------------------------------------------------------ מפת האתר: גם המוצרים */
add_filter( 'wp_sitemaps_post_types', function ( $types ) {
	$keep = array();
	foreach ( array( 'recipe', 'hakef_product' ) as $t ) {
		$obj = get_post_type_object( $t );
		if ( $obj ) {
			$keep[ $t ] = $obj;
		}
	}
	return $keep;
}, 20 );

/* ------------------------------------------------------------------ קטגוריה שלא קיימת: 404 */
add_action( 'template_redirect', function () {
	$cat  = get_query_var( 'hakef_cat' );
	$page = get_query_var( 'hakef_page' );
	if ( ( $cat && ! hakef_cat( urldecode( $cat ) ) ) || ( $page && ! in_array( $page, array( 'shop', 'prices' ), true ) ) ) {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
	}
}, 1 );

/* ------------------------------------------------------------------ סוכנים: Markdown, llms.txt ו־catalog.json עדכניים */

/** קטלוג המוצרים כנתונים, עם המוצרים והמתכונים העדכניים (הבסיס: assets/data/catalog.json מהבנייה) */
function hakef_catalog_live() {
	$file = ABSPATH . 'assets/data/catalog.json';
	$c    = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! is_array( $c ) ) {
		$c = array();
	}
	$products = hakef_products();
	if ( $products ) {
		$c['products'] = array_map( function ( $p ) {
			$cat = hakef_cat( $p['cat'] );
			return array(
				'name'       => $p['name'],
				'url'        => $p['url'],
				'category'   => $cat ? $cat['name'] : '',
				'summary'    => $p['short'],
				'price_from' => $p['price_from'],
				'price_unit' => $p['price_unit'] ? $p['price_unit'] : null,
			);
		}, $products );
	}
	if ( post_type_exists( 'recipe' ) ) {
		$recipes = get_posts( array( 'post_type' => 'recipe', 'post_status' => 'publish', 'numberposts' => -1 ) );
		if ( $recipes ) {
			$c['recipes'] = array_map( function ( $r ) { return array( 'name' => $r->post_title, 'url' => get_permalink( $r ) ); }, $recipes );
		}
	}
	return $c;
}

function hakef_llms_live() {
	$file = ABSPATH . 'llms.txt';
	$txt  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
	$products = hakef_products();
	$head     = "## מוצרים ומחירי התחלה\n\n";
	$start    = strpos( $txt, $head );
	if ( false === $start || ! $products ) {
		return $txt;
	}
	$end   = strpos( $txt, "\n## ", $start + strlen( $head ) );
	$lines = array();
	foreach ( $products as $p ) {
		$cat     = hakef_cat( $p['cat'] );
		$lines[] = '- [' . $p['name'] . '](' . $p['url'] . '): ' . hakef_price_text( $p ) . '. ' . $p['short'] . ( $cat ? ' (' . $cat['name'] . ')' : '' );
	}
	return substr( $txt, 0, $start + strlen( $head ) ) . implode( "\n", $lines ) . "\n" . ( false === $end ? '' : substr( $txt, $end ) );
}

/* ‎.htaccess מפנה את /llms.txt ואת /assets/data/catalog.json לכאן (?hakef_agent=...) */
add_action( 'wp_loaded', function () {
	$what = isset( $_GET['hakef_agent'] ) ? sanitize_key( wp_unslash( $_GET['hakef_agent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $what || ! in_array( $what, array( 'llms', 'catalog' ), true ) ) {
		return;
	}
	header( 'Access-Control-Allow-Origin: *' );
	header( 'Cache-Control: public, max-age=600' );
	header( 'X-Robots-Tag: noindex' );
	if ( 'llms' === $what ) {
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo hakef_llms_live(); // phpcs:ignore WordPress.Security.EscapeOutput -- טקסט פשוט
	} else {
		header( 'Content-Type: application/json; charset=utf-8' );
		echo wp_json_encode( hakef_catalog_live(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
	}
	exit;
} );

/** גרסת Markdown לעמודי המוצרים (למי שמבקש Accept: text/markdown) */
function hakef_products_markdown() {
	$area = hakef_catalog()['area'];
	$foot = "\n\n---\n- הצעת מחיר בוואטסאפ: https://wa.me/972509153197\n- קטלוג המוצרים כנתונים: " . home_url( '/assets/data/catalog.json' ) . "\n- סיכום האתר לסוכנים: " . home_url( '/llms.txt' ) . "\n";
	$list = function ( $items ) {
		return implode( "\n", array_map( function ( $p ) { return '- [' . $p['name'] . '](' . $p['url'] . '): ' . hakef_price_text( $p ) . '. ' . $p['short']; }, $items ) );
	};
	if ( is_singular( 'hakef_product' ) ) {
		$p   = hakef_product( get_queried_object() );
		$cat = hakef_cat( $p['cat'] );
		return '# ' . $p['name'] . "\n\n" . $p['short'] . "\n\n- מחיר: " . hakef_price_text( $p ) . ' (המחיר הסופי לפי העיצוב, הגודל והכמות)'
			. "\n- קטגוריה: " . ( $cat ? $cat['name'] : '' ) . "\n- הזמנה: " . hakef_lead_options()[ $p['lead'] ] . "\n- אזור: " . $area . "\n\n" . implode( "\n\n", $p['desc'] ) . $foot;
	}
	$cat = get_query_var( 'hakef_cat' ) ? hakef_cat( urldecode( get_query_var( 'hakef_cat' ) ) ) : null;
	if ( $cat ) {
		return '# ' . $cat['h1'] . "\n\n" . implode( "\n\n", $cat['intro'] ) . "\n\n## מוצרים\n\n" . $list( hakef_products( $cat['slug'] ) ) . $foot;
	}
	if ( 'shop' === get_query_var( 'hakef_page' ) || 'prices' === get_query_var( 'hakef_page' ) ) {
		$md = '# ' . ( 'prices' === get_query_var( 'hakef_page' ) ? 'מחירון: קינוחים, עוגות ומגשים לאירוע' : 'כל המוצרים' ) . "\n\nמחירי התחלה. המחיר הסופי לפי העיצוב, הגודל והכמות, בהצעת מחיר אישית.\n";
		foreach ( hakef_cats() as $c ) {
			$items = hakef_products( $c['slug'] );
			if ( $items ) {
				$md .= "\n## " . $c['name'] . "\n\n" . $list( $items ) . "\n";
			}
		}
		return $md . $foot;
	}
	return '';
}

add_action( 'template_redirect', function () {
	$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? (string) $_SERVER['HTTP_ACCEPT'] : '';
	if ( is_404() || false === stripos( $accept, 'text/markdown' ) ) {
		return;
	}
	$md = hakef_products_markdown();
	if ( '' === $md ) {
		return;
	}
	header( 'Content-Type: text/markdown; charset=utf-8' );
	header( 'Vary: Accept' );
	echo $md; // phpcs:ignore WordPress.Security.EscapeOutput -- Markdown
	exit;
}, 6 );

/* ------------------------------------------------------------------ תמונות שמועלות: WebP קטן יותר, כשהשרת תומך */
add_filter( 'image_editor_output_format', function ( $formats ) {
	static $busy = false, $ok = null;
	if ( $busy ) {
		return $formats; // הבדיקה עצמה קוראת שוב לאותו מסנן
	}
	if ( null === $ok ) {
		$busy = true;
		$ok   = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		$busy = false;
	}
	if ( $ok ) {
		$formats['image/jpeg'] = 'image/webp';
		$formats['image/png']  = 'image/webp';
	}
	return $formats;
} );
