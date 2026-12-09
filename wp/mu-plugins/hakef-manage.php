<?php
/**
 * Plugin Name: הכיף שבאפיה: אזור ניהול
 * Description: אזור ניהול פשוט בעברית, בעיצוב של האתר ומותאם לטלפון, בכתובת /ניהול/: הזמנות מהאתר, אישור ותשובה לתגובות על מתכונים, הוספה ועריכה של מתכונים ומוצרים עם צילום מהטלפון. ממשק וורדפרס המלא נשאר זמין למתקדמים.
 */

defined( 'ABSPATH' ) || exit;

const HAKEF_MANAGE_VERSION = '1';
const HAKEF_M_SLUG         = 'ניהול';

/* ------------------------------------------------------------------ כתובת */
add_action( 'init', function () {
	add_rewrite_rule( '^' . HAKEF_M_SLUG . '/?$', 'index.php?hakef_manage=1', 'top' );
	add_rewrite_rule( '^manage/?$', 'index.php?hakef_manage=1', 'top' );
}, 5 );
add_filter( 'query_vars', function ( $vars ) {
	$vars[] = 'hakef_manage';
	return $vars;
} );

function hakef_m_url( $tab = '', array $args = array() ) {
	if ( $tab && 'home' !== $tab ) {
		$args = array( 'tab' => $tab ) + $args;
	}
	return add_query_arg( $args, home_url( '/' . rawurlencode( HAKEF_M_SLUG ) . '/' ) );
}

/* ------------------------------------------------------------------ הרשאות */
function hakef_m_can( $what ) {
	switch ( $what ) {
		case 'orders':
		case 'products':
			return current_user_can( 'edit_others_posts' );
		case 'comments':
			return current_user_can( 'moderate_comments' );
		case 'recipes':
			return current_user_can( 'edit_recipes' );
		case 'list':
			return current_user_can( 'manage_options' );
		default:
			return current_user_can( 'edit_recipes' ) || current_user_can( 'moderate_comments' );
	}
}

/** הלשוניות: מפתח => [שם, הרשאה, מספר להדגשה] */
function hakef_m_tabs() {
	$tabs = array( 'home' => array( 'בית', 'any', 0 ) );
	if ( hakef_m_can( 'orders' ) ) {
		$tabs['orders'] = array( 'הזמנות', 'orders', function_exists( 'hakef_orders_count' ) ? hakef_orders_count( 'new' ) : 0 );
	}
	if ( hakef_m_can( 'comments' ) ) {
		$tabs['comments'] = array( 'תגובות', 'comments', hakef_m_pending_comments() );
	}
	if ( hakef_m_can( 'recipes' ) ) {
		$tabs['recipes'] = array( 'מתכונים', 'recipes', 0 );
	}
	if ( hakef_m_can( 'products' ) && post_type_exists( 'hakef_product' ) ) {
		$tabs['products'] = array( 'מוצרים', 'products', 0 );
	}
	return $tabs;
}

function hakef_m_pending_comments() {
	return (int) get_comments( array( 'status' => 'hold', 'post_type' => 'recipe', 'count' => true ) );
}

/* ------------------------------------------------------------------ כניסה לעמוד */
add_action( 'template_redirect', function () {
	if ( ! get_query_var( 'hakef_manage' ) ) {
		return;
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( isset( $_GET['sw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- קובץ קבוע, בלי מידע אישי
		hakef_m_sw();
		exit;
	}
	if ( ! is_user_logged_in() ) {
		hakef_m_login_page();
		exit;
	}
	if ( ! hakef_m_can( 'any' ) ) {
		hakef_m_denied_page();
		exit;
	}
	if ( function_exists( 'hakef_products_import' ) && current_user_can( 'manage_options' ) ) {
		hakef_products_import(); // הייבוא הראשוני של המוצרים, אם עוד לא רץ
	}
	hakef_m_render();
	exit;
}, 4 );

/* מנהלים שנכנסים עם שם משתמש וסיסמה מגיעים לאזור הניהול הפשוט (אם לא ביקשו עמוד אחר) */
add_filter( 'login_redirect', function ( $redirect, $requested, $user ) {
	if ( $user instanceof WP_User && ( ! $requested || admin_url() === $requested || admin_url( '/' ) === $requested )
		&& ( user_can( $user, 'edit_recipes' ) || user_can( $user, 'moderate_comments' ) ) ) {
		return hakef_m_url();
	}
	return $redirect;
}, 20, 3 );

/* מנהלים נשארים מחוברים בטלפון 90 יום (במקום 14), כדי שלא יצטרכו להתחבר שוב כל פעם */
add_filter( 'auth_cookie_expiration', function ( $length, $user_id, $remember ) {
	return $remember && ( user_can( $user_id, 'edit_recipes' ) || user_can( $user_id, 'moderate_comments' ) ) ? 90 * DAY_IN_SECONDS : $length;
}, 10, 3 );

/* ------------------------------------------------------------------ שלד העמוד */
/** סמלים פשוטים לניווט התחתון */
function hakef_m_icon( $name ) {
	$paths = array(
		'home'     => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 9.5V20h13V9.5"/>',
		'orders'   => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 3.5h6v3H9zM8.5 11h7M8.5 15h4.5"/>',
		'comments' => '<path d="M4 5h16v11H10l-5 4v-4H4z"/>',
		'recipes'  => '<path d="M6 4h10.5A2.5 2.5 0 0 1 19 6.5V20H8.5A2.5 2.5 0 0 1 6 17.5z"/><path d="M6 17.5A2.5 2.5 0 0 1 8.5 15H19"/>',
		'products' => '<path d="M4 20h16M5.5 20v-7h13v7M5.5 16.5c2 1.2 4.3 1.2 6.5 0s4.5-1.2 6.5 0M9 13v-2.5M15 13v-2.5M12 13V9.5"/>',
		'camera'   => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
		'mail'     => '<rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="m4 7 8 6 8-6"/>',
		'magic'    => '<path d="M5 19 15.5 8.5M14 5l.8 1.7L16.5 7.5l-1.7.8L14 10l-.8-1.7-1.7-.8 1.7-.8zM19 11l.6 1.4 1.4.6-1.4.6L19 15l-.6-1.4-1.4-.6 1.4-.6zM8 3l.6 1.4L10 5l-1.4.6L8 7l-.6-1.4L6 5l1.4-.6z"/>',
		// להתקנה כאפליקציה: טלפון עם חץ, וסמלי הדפדפן שמופיעים בהסבר
		'phone'    => '<rect x="6.5" y="2.5" width="11" height="19" rx="2.4"/><path d="M12 6.5v7.5M9 11.2l3 3 3-3M10.5 18.3h3"/>',
		'share'    => '<path d="M12 3.5v11M8 7.5l4-4 4 4"/><path d="M8.5 10.5H6.5v10h11v-10h-2"/>',
		'plusbox'  => '<rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8.5v7M8.5 12h7"/>',
		'dots'     => '<circle cx="6" cy="12" r="1.2" fill="currentColor"/><circle cx="12" cy="12" r="1.2" fill="currentColor"/><circle cx="18" cy="12" r="1.2" fill="currentColor"/>',
		'kebab'    => '<circle cx="12" cy="6" r="1.2" fill="currentColor"/><circle cx="12" cy="12" r="1.2" fill="currentColor"/><circle cx="12" cy="18" r="1.2" fill="currentColor"/>',
	);
	return '<svg aria-hidden="true" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
		. ( isset( $paths[ $name ] ) ? $paths[ $name ] : '' ) . '</svg>';
}

function hakef_m_asset( $rel ) {
	$file = ABSPATH . 'assets/' . $rel;
	return home_url( '/assets/' . $rel ) . '?v=' . ( is_readable( $file ) ? substr( md5_file( $file ), 0, 8 ) : HAKEF_MANAGE_VERSION );
}

function hakef_m_doc( $title, $body, $tab = '', $nav = true, $editing = false ) {
	header( 'Content-Type: text/html; charset=utf-8' );
	$u = wp_get_current_user();
	echo '<!doctype html>' . "\n" . '<html lang="he" dir="rtl">' . "\n<head>\n" . '<meta charset="utf-8">' . "\n"
		. '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">' . "\n"
		. '<meta name="theme-color" content="#2a1a1f">' . "\n" . '<meta name="robots" content="noindex, nofollow">' . "\n"
		. '<title>' . esc_html( $title ) . ' | אזור ניהול | הכיף שבאפיה</title>' . "\n"
		. '<link rel="icon" href="/assets/img/logo-120.png">' . "\n"
		// "הוספה למסך הבית": נפתח כמו אפליקציה, עם הלוגו
		. '<link rel="manifest" href="/assets/manage-manifest.json">' . "\n"
		. '<link rel="apple-touch-icon" href="/assets/img/m-icon-180.png">' . "\n"
		. '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n"
		. '<meta name="mobile-web-app-capable" content="yes">' . "\n"
		. '<meta name="apple-mobile-web-app-title" content="ניהול האתר">' . "\n"
		. '<meta name="apple-mobile-web-app-status-bar-style" content="black">' . "\n"
		. '<link rel="stylesheet" href="' . esc_url( hakef_m_asset( 'css/fonts.css' ) ) . '">' . "\n"
		. '<link rel="stylesheet" href="' . esc_url( hakef_m_asset( 'css/site.css' ) ) . '">' . "\n"
		. '<link rel="stylesheet" href="' . esc_url( hakef_m_asset( 'css/manage.css' ) ) . '">' . "\n"
		. '<script src="' . esc_url( hakef_m_asset( 'js/manage.js' ) ) . '" defer></script>' . "\n"
		. "</head>\n<body class=\"m-body" . ( $nav && ! $editing ? ' has-bottom-nav' : '' ) . ( $editing ? ' is-editing' : '' ) . '" data-sw="' . esc_url( hakef_m_url( '', array( 'sw' => 1 ) ) ) . "\">\n";
	echo '<header class="m-top"><div class="m-top__row">'
		. '<a class="m-brand" href="' . esc_url( hakef_m_url() ) . '"><img src="/assets/img/logo-round-120.webp" srcset="/assets/img/logo-round-140.webp 2x, /assets/img/logo-round-200.webp 3x" width="62" height="56" alt="הכיף שבאפיה"><span>אזור ניהול</span></a>';
	if ( $u->exists() ) {
		echo '<p class="m-top__user"><span class="m-top__hi">שלום, ' . esc_html( $u->first_name ? $u->first_name : $u->display_name ) . '</span>'
			. '<a href="' . esc_url( home_url( '/' ) ) . '">לאתר</a>'
			. '<a href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">יציאה</a></p>';
	}
	echo '</div>';
	if ( $nav ) {
		echo '<nav class="m-tabs" aria-label="אזור הניהול">';
		foreach ( hakef_m_tabs() as $key => $t ) {
			$on = $key === $tab;
			echo '<a class="m-tab' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( hakef_m_url( $key ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>'
				. esc_html( $t[0] ) . ( $t[2] ? ' <span class="m-count" aria-label="' . (int) $t[2] . ' חדשים">' . (int) $t[2] . '</span>' : '' ) . '</a>';
		}
		echo '</nav>';
	}
	echo "</header>\n<main class=\"m-main\" id=\"main\">\n" . $body . "\n</main>\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- נבנה עם esc_*
	if ( $nav && ! $editing && current_user_can( 'edit_posts' ) ) {
		echo '<footer class="m-foot"><a href="' . esc_url( admin_url() ) . '">ממשק וורדפרס המלא (למתקדמים)</a></footer>';
	}
	// בטלפון: ניווט תחתון גדול, כמו באפליקציה (בעריכה הוא מתחלף בכפתורי השמירה)
	if ( $nav && ! $editing ) {
		echo '<nav class="m-bottom" aria-label="ניווט">';
		foreach ( hakef_m_tabs() as $key => $t ) {
			$on = $key === $tab;
			echo '<a class="m-bn' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( hakef_m_url( $key ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>'
				. hakef_m_icon( $key ) . '<span>' . esc_html( $t[0] ) . '</span>'
				. ( $t[2] ? '<b class="m-bn__count" aria-label="' . (int) $t[2] . ' חדשים">' . (int) $t[2] . '</b>' : '' ) . '</a>';
		}
		echo '</nav>';
	}
	echo "\n</body>\n</html>\n";
}

function hakef_m_login_page() {
	$back  = '/' . rawurlencode( HAKEF_M_SLUG ) . '/';
	$body  = '<section class="m-card m-login"><h1 class="m-h1">כניסה לאזור הניהול</h1>';
	if ( function_exists( 'hakef_g_ready' ) && hakef_g_ready() ) {
		$body .= '<p><a class="btn btn--primary m-wide" href="' . esc_url( home_url( '/wp-json/hakef/v1/google/start?r=' . rawurlencode( $back ) ) ) . '">כניסה עם Google</a></p>';
	}
	$body .= '<p><a class="m-btn m-wide" href="' . esc_url( wp_login_url( hakef_m_url() ) ) . '">כניסה עם שם משתמש וסיסמה</a></p>'
		. '<p class="m-help">רק לבעלת העסק ולמי שהיא הוסיפה כמנהל.</p></section>';
	hakef_m_doc( 'כניסה', $body, '', false );
}

function hakef_m_denied_page() {
	$u    = wp_get_current_user();
	$body = '<section class="m-card m-login"><h1 class="m-h1">אין לחשבון הזה גישה לניהול</h1>'
		. '<p>נכנסת בתור ' . esc_html( $u->user_email ) . '. אזור הניהול פתוח רק לבעלת העסק ולמנהלים.</p>'
		. '<p><a class="m-btn m-wide" href="' . esc_url( wp_logout_url( hakef_m_url() ) ) . '">יציאה וכניסה עם חשבון אחר</a></p>'
		. '<p><a class="text-link" href="' . esc_url( home_url( '/' ) ) . '">חזרה לאתר</a></p></section>';
	hakef_m_doc( 'אין גישה', $body, '', false );
}

/* ------------------------------------------------------------------ רכיבים קטנים */
function hakef_m_date( $mysql ) {
	$ts     = strtotime( $mysql );
	$today  = strtotime( current_time( 'Y-m-d' ) );
	$day    = strtotime( gmdate( 'Y-m-d', $ts ) );
	$time   = gmdate( 'H:i', $ts );
	if ( $day === $today ) {
		return 'היום, ' . $time;
	}
	if ( $day === $today - DAY_IN_SECONDS ) {
		return 'אתמול, ' . $time;
	}
	return ( function_exists( 'hakef_he_date' ) ? hakef_he_date( $mysql ) : gmdate( 'j.n.Y', $ts ) ) . ', ' . $time;
}

/** טופס פעולה קטן (כפתור אחד) */
function hakef_m_action( $do, array $fields, $label, $cls = 'm-btn', $confirm = '' ) {
	$html = '<form class="m-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>'
		. '<input type="hidden" name="action" value="hakef_m"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">' . wp_nonce_field( 'hakef_m', '_wpnonce', false, false );
	foreach ( $fields as $k => $v ) {
		$html .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
	}
	return $html . '<button class="' . esc_attr( $cls ) . '" type="submit">' . esc_html( $label ) . '</button></form>';
}

function hakef_m_form_open( $do, $id = 0, $multipart = false ) {
	return '<form class="m-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . ' data-m-form>'
		. '<input type="hidden" name="action" value="hakef_m"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . (int) $id . '">'
		. wp_nonce_field( 'hakef_m', '_wpnonce', false, false );
}

function hakef_m_field( $name, $label, $value, $type = 'text', $help = '', $attrs = '' ) {
	$id   = 'm-' . $name;
	$html = '<div class="m-field"><label class="m-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
	if ( $help ) {
		$html .= '<p class="m-help" id="' . esc_attr( $id ) . '-help">' . esc_html( $help ) . '</p>';
	}
	$desc = $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '';
	if ( 'textarea' === $type || 'textarea-short' === $type ) {
		$html .= '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="' . ( 'textarea' === $type ? 9 : 3 ) . '"' . $desc . ' ' . $attrs . '>' . esc_textarea( $value ) . '</textarea>';
	} else {
		$html .= '<input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="' . esc_attr( $type ) . '" value="' . esc_attr( $value ) . '"' . $desc . ' ' . $attrs . '>';
	}
	return $html . '</div>';
}

/** כפתור "כתיבה אוטומטית": ממלא את השדות לפני השמירה, כדי לראות ולשנות */
function hakef_m_ai_button( $kind, $text, $auto = false ) {
	if ( ! function_exists( 'hakef_ai_on' ) || ! hakef_ai_on() ) {
		return '';
	}
	return '<div class="m-ai"><p class="m-ai__text">' . hakef_m_icon( 'magic' ) . '<span>' . esc_html( $text ) . '</span></p>'
		. '<button class="m-btn" type="button"' . ( $auto ? ' data-ai-auto' : '' ) . ' data-ai-write="' . esc_attr( $kind ) . '" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'hakef_ai' ) ) . '">' . hakef_m_icon( 'magic' ) . ' לכתוב לי עכשיו</button>'
		. '<p class="m-ai__msg" data-ai-msg role="status" aria-live="polite"></p></div>';
}

/** כלים לתמונה: שיפור אור וצבע (חינמי), ורקע אחיד (גוגל). התוצאה מוצגת לפני/אחרי ונשמרת רק אם בוחרים בה */
function hakef_m_photo_tools( $kind, $has_img ) {
	if ( ! $kind || ! function_exists( 'hakef_photo_enhance' ) ) {
		return '';
	}
	$bg = function_exists( 'hakef_ai_on' ) && hakef_ai_on();
	return '<div class="m-photo__tools" data-photo-tools data-kind="' . esc_attr( $kind ) . '" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'hakef_photo' ) ) . '"' . ( $has_img ? '' : ' hidden' ) . '>'
		. '<button class="m-btn" type="button" data-photo-tool="enhance">' . hakef_m_icon( 'magic' ) . ' שיפור אור וצבע</button>'
		. ( $bg ? '<button class="m-btn" type="button" data-photo-tool="bg">' . hakef_m_icon( 'camera' ) . ' רקע אחיד</button>' : '' )
		. '<p class="m-ai__msg" data-photo-msg role="status" aria-live="polite"></p>'
		. '<div class="m-compare" data-photo-compare hidden>'
		. '<figure><img data-compare-before alt="לפני"><figcaption>לפני</figcaption></figure>'
		. '<figure><img data-compare-after alt="אחרי"><figcaption>אחרי</figcaption></figure>'
		. '<div class="m-compare__acts"><button class="btn btn--primary" type="button" data-photo-use>להשתמש בחדשה</button>'
		. '<button class="m-btn" type="button" data-photo-keep>להשאיר את המקורית</button></div></div>'
		. '</div>';
}

/** שדה התמונה: תצוגה מקדימה, בחירה מהטלפון או מהמחשב, והסרה */
function hakef_m_photo_field( $current_html, $can_remove, $kind = '' ) {
	$cta = $current_html ? 'החלפת התמונה' : 'צילום או בחירת תמונה';
	return '<div class="m-field m-photo"><span class="m-label" id="m-photo-l">תמונה</span>'
		. '<label class="m-photo__drop' . ( $current_html ? ' has-img' : '' ) . '">'
		. '<input class="m-file" type="file" name="photo" accept="image/*" data-photo-input aria-labelledby="m-photo-l m-photo-cta">'
		. '<span class="m-photo__preview" data-photo-preview>' . ( $current_html ? $current_html : hakef_m_icon( 'camera' ) ) . '</span>'
		. '<span class="m-photo__cta" id="m-photo-cta" data-photo-cta>' . hakef_m_icon( 'camera' ) . esc_html( $cta ) . '</span></label>'
		. '<p class="m-help">נוגעים כאן, ואפשר לצלם או לבחור מהגלריה. התמונה מוקטנת לבד. הכי יפה: צילום אמיתי, באור יום.</p>'
		. hakef_m_photo_tools( $kind, (bool) $current_html )
		. ( $can_remove ? '<label class="m-check"><input type="checkbox" name="photo_remove" value="1"> הסרת התמונה הנוכחית</label>' : '' )
		. '</div>';
}

function hakef_m_notice() {
	$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $done ) {
		return '';
	}
	$view = isset( $_GET['view_id'] ) ? (int) $_GET['view_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$link = $view && get_post_status( $view ) === 'publish' ? ' <a class="text-link" href="' . esc_url( get_permalink( $view ) ) . '" target="_blank" rel="noopener">לצפייה באתר</a>' : '';
	$msgs = array(
		'published'   => array( 'פורסם באתר.' . $link, 'ok' ),
		'saved'       => array( 'נשמר. עדיין לא מופיע באתר.', 'ok' ),
		'deleted'     => array( 'נמחק. אפשר לשחזר מהפח בממשק וורדפרס, במשך 30 יום.', 'ok' ),
		'approved'    => array( 'התגובה אושרה ומופיעה עכשיו במתכון.', 'ok' ),
		'replied'     => array( 'התשובה פורסמה מתחת לתגובה, בשם הכיף שבאפיה.', 'ok' ),
		'spam'        => array( 'התגובה סומנה כספאם והוסרה.', 'ok' ),
		'trashed'     => array( 'התגובה נמחקה.', 'ok' ),
		'order-done'  => array( 'ההזמנה סומנה כטופלה.', 'ok' ),
		'order-new'   => array( 'ההזמנה חזרה לרשימת החדשות.', 'ok' ),
		'order-gone'  => array( 'ההזמנה נמחקה.', 'ok' ),
		'notify-saved' => array( 'נשמר. מעכשיו המייל על הזמנה חדשה יישלח למי שסימנתם.', 'ok' ),
		'wan-saved'   => array( 'מחובר! נשלחה הודעת בדיקה בוואטסאפ. מעכשיו כל הזמנה חדשה מהטופס מגיעה גם לשם.', 'ok' ),
		'wan-test'    => array( 'הודעת בדיקה נשלחה. היא אמורה להגיע לוואטסאפ תוך כמה שניות.', 'ok' ),
		'wan-removed' => array( 'נותק. המייל על הזמנות ממשיך להגיע כרגיל.', 'ok' ),
		'wan-phone'   => array( 'המספר שמקבל את ההודעות לא נראה תקין. כתבו מספר נייד, למשל 050-1234567.', 'error' ),
		'wan-url'     => array( 'הכתובת (apiUrl) לא נראית כמו כתובת של GREEN-API. העתיקו אותה מהכרטיס ב־console.green-api.com, או השאירו ריק.', 'error' ),
		'wan-same'    => array( 'המספר שחובר לשירות הוא אותו מספר שאמור לקבל את ההודעות. צריך לחבר לשירות מספר אחר (למשל של אלחנן), שישלח אל המספר הזה.', 'error' ),
		'product-made' => array( 'המוצר עלה לאתר.' . $link . ( $view ? ' · <a class="text-link" href="' . esc_url( hakef_m_url( 'products', array( 'edit' => $view ) ) ) . '">עריכת המוצר</a>' : '' ), 'ok' ),
		'bg-saved'    => array( 'נשמר. מעכשיו "רקע אחיד" ישתמש ברקע הזה.', 'ok' ),
		'ai-saved'    => array( 'המפתח נשמר ונבדק. מעכשיו תיאורים ותקצירים נכתבים לבד.', 'ok' ),
		'ai-removed'  => array( 'הכתיבה האוטומטית כובתה.', 'ok' ),
		'ai-bad'      => array( 'גוגל לא קיבלה את המפתח. בדקו שהעתקתם את כולו, ונסו שוב.', 'error' ),
		'ai-unreach'  => array( 'לא הצלחנו לבדוק את המפתח כרגע. נסו שוב בעוד דקה.', 'error' ),
		'desc-applied' => array( 'התיאורים עודכנו באתר. התיאורים הקודמים נשמרו בגיבוי.', 'ok' ),
		'desc-dropped' => array( 'ההצעות נמחקו. התיאורים הנוכחיים נשארו כמו שהם.', 'ok' ),
		'news-started' => array( 'השליחה התחילה. היא ממשיכה לבד במנות קטנות, ואפשר לסגור את הדף.', 'ok' ),
		'news-test'    => array( 'מייל בדיקה נשלח אלייך. כדאי להציץ בתיבה (ולפעמים גם בקידומי מכירות או בספאם).', 'ok' ),
		'news-already' => array( 'המתכון הזה כבר נשלח לרשימה.', 'error' ),
		'news-empty'   => array( 'אין עדיין נרשמים פעילים לרשימה.', 'error' ),
		'news-failed'  => array( 'המייל לא נשלח. נסו שוב בעוד רגע.', 'error' ),
		'recipe-only' => array( 'בסדר, זה נשאר רק מתכון. אפשר להעלות אותו כמוצר מתי שרוצים, מעמוד העריכה שלו.', 'ok' ),
		'no-title'    => array( 'חסר שם. כתבו שם ונסו שוב.', 'error' ),
		'no-cat'      => array( 'צריך לבחור קטגוריה.', 'error' ),
		'photo-error' => array( 'הפרטים נשמרו, אבל התמונה לא הועלתה. נסו תמונה אחרת, או קובץ JPG.', 'error' ),
		'denied'      => array( 'אין הרשאה לפעולה הזו.', 'error' ),
		'missing'     => array( 'הפריט לא נמצא. אולי כבר נמחק.', 'error' ),
	);
	if ( 0 === strpos( $done, 'wan-e-' ) && function_exists( 'hakef_wan_explain' ) ) {
		$msgs[ $done ] = array( 'לא התחבר. ' . hakef_wan_explain( substr( $done, 6 ) ), 'error' );
	}
	if ( ! isset( $msgs[ $done ] ) ) {
		return '';
	}
	list( $text, $kind ) = $msgs[ $done ];
	$prod = isset( $_GET['prod'] ) ? (int) $_GET['prod'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$news = isset( $_GET['news'] ) ? (int) $_GET['news'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'ok' === $kind && $prod && 'hakef_product' === get_post_type( $prod ) ) {
		$text .= '<br>עלה גם כמוצר להזמנה: <a class="text-link" href="' . esc_url( get_permalink( $prod ) ) . '" target="_blank" rel="noopener">לצפייה</a> · <a class="text-link" href="' . esc_url( hakef_m_url( 'products', array( 'edit' => $prod ) ) ) . '">עריכת המוצר והמחיר</a>';
	}
	if ( 'ok' === $kind && $news ) {
		$text .= '<br>המייל לרשימת התפוצה ' . ( 1 === $news ? 'נשלח לנרשם אחד' : 'נשלח ל־' . $news . ' נרשמים' ) . '.';
	}
	$ai = isset( $_GET['ai'] ) ? sanitize_key( wp_unslash( $_GET['ai'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( 'ok' === $kind && $ai ) {
		$names = array( 'desc' => 'התיאור', 'product' => 'התיאור', 'tags' => 'התגיות', 'cat' => 'הקטגוריה' );
		$parts = array_values( array_intersect_key( $names, array_flip( explode( '-', $ai ) ) ) );
		if ( 'recipe' === $ai ) {
			$text .= '<br>התקציר נכתב אוטומטית. כדאי להציץ, ואפשר לשנות בעריכה.';
		} elseif ( $parts ) {
			$last  = array_pop( $parts );
			$text .= '<br>מולאו אוטומטית: ' . ( $parts ? implode( ', ', $parts ) . ' ו' . $last : $last ) . '. כדאי להציץ, ואפשר לשנות בעריכה.';
		}
	}
	return '<p class="m-notice m-notice--' . $kind . '" role="' . ( 'error' === $kind ? 'alert' : 'status' ) . '">' . $text . '</p>';
}

/* ------------------------------------------------------------------ הלשוניות */
function hakef_m_render() {
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'home'; // phpcs:ignore WordPress.Security.NonceVerification
	$tabs = hakef_m_tabs();
	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = 'home';
	}
	$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	switch ( $tab ) {
		case 'orders':
			$body = hakef_m_tab_orders();
			break;
		case 'comments':
			$body = hakef_m_tab_comments();
			break;
		case 'recipes':
			$offer = isset( $_GET['offer'] ) ? (int) $_GET['offer'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
			if ( $offer ) {
				$body = hakef_m_product_offer( $offer );
			} else {
				$body = '' !== $edit ? hakef_m_recipe_form( 'new' === $edit ? 0 : (int) $edit ) : hakef_m_tab_recipes();
			}
			break;
		case 'products':
			$body = '' !== $edit ? hakef_m_product_form( 'new' === $edit ? 0 : (int) $edit ) : ( ! empty( $_GET['review'] ) ? hakef_m_review_form() : hakef_m_tab_products() ); // phpcs:ignore WordPress.Security.NonceVerification
			break;
		default:
			$body = hakef_m_tab_home();
	}
	hakef_m_doc( $tabs[ $tab ][0], hakef_m_notice() . $body, $tab, true, ( '' !== $edit && in_array( $tab, array( 'recipes', 'products' ), true ) ) || ( 'products' === $tab && ! empty( $_GET['review'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
}

function hakef_m_tab_home() {
	$u     = wp_get_current_user();
	$name  = $u->first_name ? $u->first_name : $u->display_name;
	$tabs  = hakef_m_tabs();
	$stats = '';
	if ( isset( $tabs['orders'] ) ) {
		$stats .= '<a class="m-stat' . ( $tabs['orders'][2] ? ' is-hot' : '' ) . '" href="' . esc_url( hakef_m_url( 'orders' ) ) . '"><strong>' . (int) $tabs['orders'][2] . '</strong><span>הזמנות חדשות</span></a>';
	}
	if ( isset( $tabs['comments'] ) ) {
		$stats .= '<a class="m-stat' . ( $tabs['comments'][2] ? ' is-hot' : '' ) . '" href="' . esc_url( hakef_m_url( 'comments' ) ) . '"><strong>' . (int) $tabs['comments'][2] . '</strong><span>תגובות שמחכות לאישור</span></a>';
	}
	if ( isset( $tabs['recipes'] ) ) {
		$stats .= '<a class="m-stat" href="' . esc_url( hakef_m_url( 'recipes' ) ) . '"><strong>' . (int) wp_count_posts( 'recipe' )->publish . '</strong><span>מתכונים באתר</span></a>';
	}
	if ( isset( $tabs['products'] ) ) {
		$stats .= '<a class="m-stat" href="' . esc_url( hakef_m_url( 'products' ) ) . '"><strong>' . (int) wp_count_posts( 'hakef_product' )->publish . '</strong><span>מוצרים באתר</span></a>';
	}
	$todo = '';
	if ( ! empty( $tabs['orders'][2] ) ) {
		$n     = (int) $tabs['orders'][2];
		$todo .= '<a class="m-todo" href="' . esc_url( hakef_m_url( 'orders' ) ) . '">' . hakef_m_icon( 'orders' ) . '<span>' . ( 1 === $n ? 'הזמנה חדשה אחת מהאתר' : $n . ' הזמנות חדשות מהאתר' ) . '</span><i aria-hidden="true">←</i></a>';
	}
	if ( ! empty( $tabs['comments'][2] ) ) {
		$n     = (int) $tabs['comments'][2];
		$todo .= '<a class="m-todo" href="' . esc_url( hakef_m_url( 'comments' ) ) . '">' . hakef_m_icon( 'comments' ) . '<span>' . ( 1 === $n ? 'תגובה אחת מחכה לאישור' : $n . ' תגובות מחכות לאישור' ) . '</span><i aria-hidden="true">←</i></a>';
	}
	$np = hakef_m_can( 'products' ) ? count( hakef_m_proposals() ) : 0;
	if ( $np ) {
		$todo .= '<a class="m-todo" href="' . esc_url( hakef_m_url( 'products', array( 'review' => 1 ) ) ) . '">' . hakef_m_icon( 'magic' ) . '<span>' . $np . ' תיאורים חדשים למוצרים מחכים לאישור</span><i aria-hidden="true">←</i></a>';
	}
	foreach ( hakef_m_recipes_to_send() as $r ) {
		$todo .= '<a class="m-todo" href="' . esc_url( hakef_m_url( 'recipes', array( 'edit' => $r->ID ) ) . '#news' ) . '">' . hakef_m_icon( 'mail' ) . '<span>לשלוח את "' . esc_html( $r->post_title ) . '" לרשימת התפוצה?</span><i aria-hidden="true">←</i></a>';
	}
	foreach ( hakef_m_recipes_to_offer() as $r ) {
		$todo .= '<a class="m-todo" href="' . esc_url( hakef_m_url( 'recipes', array( 'offer' => $r->ID ) ) ) . '">' . hakef_m_icon( 'products' ) . '<span>להעלות את "' . esc_html( $r->post_title ) . '" גם כמוצר? רק לכתוב מחיר</span><i aria-hidden="true">←</i></a>';
	}
	$html  = '<h1 class="m-h1">שלום ' . esc_html( $name ) . '</h1>'
		. ( $todo ? '<div class="m-todos">' . $todo . '</div>' : '<p class="m-allgood">אין הזמנות או תגובות שמחכות לטיפול.</p>' )
		. hakef_m_app_card();
	$quick = '';
	if ( isset( $tabs['recipes'] ) ) {
		$quick .= '<a class="btn btn--primary m-big" href="' . esc_url( hakef_m_url( 'recipes', array( 'edit' => 'new' ) ) ) . '">' . hakef_m_icon( 'recipes' ) . ' הוספת מתכון</a>';
	}
	if ( isset( $tabs['products'] ) ) {
		$quick .= '<a class="m-btn m-big" href="' . esc_url( hakef_m_url( 'products', array( 'edit' => 'new' ) ) ) . '">' . hakef_m_icon( 'products' ) . ' הוספת מוצר</a>';
	}
	$html .= ( $quick ? '<div class="m-quick">' . $quick . '</div>' : '' ) . '<div class="m-stats">' . $stats . '</div>';
	$html .= hakef_m_wa_card();

	if ( isset( $tabs['orders'] ) ) {
		$recent = get_posts( array( 'post_type' => 'hakef_order', 'post_status' => 'private', 'numberposts' => 3 ) );
		$html  .= '<section class="m-card"><h2 class="m-h2">הזמנות אחרונות מהאתר</h2>';
		if ( $recent ) {
			$html .= '<ul class="m-mini">';
			foreach ( $recent as $p ) {
				$o     = hakef_order( $p );
				$html .= '<li><strong>' . esc_html( $o['name'] ) . '</strong>' . ( 'new' === $o['status'] ? ' <span class="m-badge">חדשה</span>' : '' )
					. ' <span class="m-muted">' . esc_html( hakef_m_date( $o['date'] ) ) . '</span><br>' . esc_html( wp_trim_words( $o['message'], 14, '…' ) ) . '</li>';
			}
			$html .= '</ul><p><a class="text-link" href="' . esc_url( hakef_m_url( 'orders' ) ) . '">לכל ההזמנות ←</a></p>';
		} else {
			$html .= '<p class="m-muted">עדיין אין הזמנות מהטופס באתר. בקשות בוואטסאפ מגיעות ישירות לוואטסאפ.</p>';
		}
		$html .= '</section>';
	}
	if ( hakef_m_can( 'list' ) && function_exists( 'hakef_sub_count' ) ) {
		$html .= '<section class="m-card"><h2 class="m-h2">רשימת התפוצה</h2><p><strong>' . (int) hakef_sub_count( 'active' ) . '</strong> נרשמים פעילים (אישרו במייל).</p>'
			. '<p><a class="text-link" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hakef_sub_export' ), 'hakef_sub_export' ) ) . '">הורדת הרשימה (קובץ לאקסל)</a></p></section>';
	}
	$html .= hakef_m_ai_settings();
	if ( isset( $tabs['recipes'] ) && function_exists( 'hakef_rr_settings' ) && defined( 'HAKEF_RR_DAYS' ) ) {
		$s     = hakef_rr_settings();
		$t     = $s['enabled'] ? 'כל יום ' . HAKEF_RR_DAYS[ $s['day'] ] . ' בשעה ' . (int) $s['hour'] . ':00' : 'כבויה';
		$html .= '<section class="m-card"><h2 class="m-h2">תזכורת שבועית להעלות מתכון</h2><p>' . esc_html( $t ) . ' · <a class="text-link" href="' . esc_url( admin_url( 'edit.php?post_type=recipe&page=hakef-reminder' ) ) . '">שינוי היום והשעה</a></p></section>';
	}
	return $html;
}

/**
 * "הורדת האפליקציה לטלפון": אזור הניהול כאייקון במסך הבית, שנפתח ישר לכאן במסך מלא.
 * באנדרואיד הכפתור פותח את חלון ההתקנה של הדפדפן. באייפון אין חלון כזה, ולכן מופיע הסבר קצר עם הסמלים.
 * כשנכנסים מהאייקון עצמו הכרטיס לא מוצג (manage.css, manage.js).
 */
function hakef_m_app_card() {
	$key  = function ( $icon ) {
		return '<span class="m-key" aria-hidden="true">' . hakef_m_icon( $icon ) . '</span>';
	};
	$word = function ( $w ) {
		return '<span class="m-key m-key--word" aria-hidden="true">' . esc_html( $w ) . '</span>';
	};
	$added = '<button type="button" class="m-btn m-wide" data-app-added>הוספתי, האייקון כבר במסך הבית ✓</button>';
	return '<section class="m-card m-app" id="app" data-app aria-labelledby="app-h">'
		. '<h2 class="m-h2" id="app-h">אפליקציה לטלפון</h2>'
		. '<p>אייקון במסך הבית: נגיעה אחת, ואזור הניהול נפתח ישר כאן, במסך מלא כמו אפליקציה.</p>'
		. '<button type="button" class="btn btn--primary m-big m-wide" data-app-install aria-expanded="false" aria-controls="app-steps">' . hakef_m_icon( 'phone' ) . ' הורדת האפליקציה לטלפון</button>'
		. '<div id="app-steps">'
		. '<div class="m-app__panel" data-app-panel="ios" hidden><p class="m-app__lead">באייפון מוסיפים בשלוש נגיעות:</p><ol class="m-steps">'
		. '<li>' . $key( 'share' ) . '<span>נוגעים בכפתור <strong>השיתוף</strong> של ספארי. לא רואים אותו? קודם בשלוש הנקודות ' . $key( 'dots' ) . ' ואז "שיתוף".</span></li>'
		. '<li>' . $key( 'plusbox' ) . '<span>גוללים מעט למטה ובוחרים <strong>"הוספה למסך הבית"</strong>.</span></li>'
		. '<li>' . $word( 'הוסף' ) . '<span>נוגעים ב"הוסף" בפינה למעלה. זהו!</span></li>'
		. '</ol><p class="m-help">צריך לפתוח את האתר בספארי. אם הגעתם מקישור בוואטסאפ או במייל, קודם בוחרים "פתיחה בספארי". בפעם הראשונה שפותחים את האפליקציה נכנסים פעם אחת עם החשבון.</p>' . $added . '</div>'
		. '<div class="m-app__panel" data-app-panel="android" hidden><p class="m-app__lead">מוסיפים מהתפריט של הדפדפן:</p><ol class="m-steps">'
		. '<li>' . $key( 'kebab' ) . '<span>נוגעים בשלוש הנקודות בפינה למעלה (בכרום).</span></li>'
		. '<li>' . $key( 'phone' ) . '<span>בוחרים <strong>"התקנת האפליקציה"</strong> או <strong>"הוספה למסך הבית"</strong>.</span></li>'
		. '<li>' . $word( 'התקנה' ) . '<span>מאשרים ב"התקנה" או "הוספה". זהו!</span></li>'
		. '</ol><p class="m-help">בדפדפן של סמסונג: התפריט ☰ למטה, "הוספת דף אל" ואז "מסך הבית". אם הגעתם מקישור בוואטסאפ או במייל, קודם פותחים את האתר בכרום.</p>' . $added . '</div>'
		. '<p class="m-app__done" data-app-panel="done" hidden>✓ מעולה! האייקון <strong>"ניהול האתר"</strong> נמצא עכשיו במסך הבית. מעכשיו נכנסים משם.</p>'
		. '</div></section>';
}

/**
 * service worker קטן לאפליקציה (הכתובת /ניהול/?sw=1, ולכן הוא פועל רק באזור הניהול).
 * לא שומר שום עמוד במטמון: כל עמוד נטען מהאתר כרגיל. רק כשאין אינטרנט מוצגת הודעה ברורה במקום שגיאה של הדפדפן.
 */
function hakef_m_sw() {
	header( 'Content-Type: text/javascript; charset=utf-8' );
	$offline = '<!doctype html><html lang="he" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
		. '<meta name="theme-color" content="#2a1a1f"><title>אין חיבור לאינטרנט</title><style>'
		. 'html{background:#2a1a1f;color:#fbf1f3;font:18px/1.6 system-ui,-apple-system,"Segoe UI",Arial,sans-serif}'
		. 'body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;box-sizing:border-box;text-align:center}'
		. 'h1{font-size:1.4rem;margin:0 0 6px}p{margin:0;color:#e6d3d8}'
		. 'button{margin-top:18px;min-height:54px;padding:0 30px;border:0;border-radius:999px;background:#e890a6;color:#2a1a1f;font:inherit;font-weight:700}'
		. '</style></head><body><main><h1>אין חיבור לאינטרנט כרגע</h1><p>כשהחיבור יחזור, העמוד ייטען לבד.</p>'
		. '<button type="button" onclick="location.reload()">לנסות שוב</button></main>'
		. '<script>addEventListener("online",function(){location.reload()})</script></body></html>';
	echo "/* אזור הניהול של הכיף שבאפיה כאפליקציה: בלי מטמון. כשאין אינטרנט מוצגת הודעה ברורה במקום שגיאה של הדפדפן. */\n"
		. 'var OFFLINE = ' . wp_json_encode( $offline, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ";\n"
		. "self.addEventListener('install', function () { self.skipWaiting(); });\n"
		. "self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });\n"
		. "self.addEventListener('fetch', function (e) {\n"
		. "  var r = e.request;\n"
		. "  if (r.mode !== 'navigate' || r.method !== 'GET') return;\n"
		. "  e.respondWith(fetch(r).catch(function () {\n"
		. "    return new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });\n"
		. "  }));\n"
		. "});\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- קוד קבוע
}

/** פניות בוואטסאפ מהאתר: כמה לחצו, מאילו עמודים ומאיזה כפתור */
function hakef_m_wa_card() {
	if ( ! function_exists( 'hakef_wa_stats' ) || ! hakef_m_can( 'orders' ) ) {
		return '';
	}
	$t   = hakef_wa_stats( 1 );
	$w   = hakef_wa_stats( 7 );
	$m   = hakef_wa_stats( 30 );
	$out = '<section class="m-card m-wa"><h2 class="m-h2">פניות בוואטסאפ מהאתר</h2>'
		. '<div class="m-wa__nums"><p><strong>' . (int) $t['n'] . '</strong><span>היום</span></p><p><strong>' . (int) $w['n'] . '</strong><span>7 ימים</span></p><p><strong>' . (int) $m['n'] . '</strong><span>30 יום</span></p></div>';
	if ( $m['n'] ) {
		$out .= '<details class="m-more"><summary>מאילו עמודים וכפתורים (30 יום)</summary><p class="m-wa__sub">לפי עמוד</p><ul class="m-mini">';
		foreach ( array_slice( $m['pages'], 0, 8, true ) as $path => $n ) {
			$out .= '<li>' . esc_html( hakef_wa_page_name( $path ) ) . ' <span class="m-muted">· ' . (int) $n . '</span></li>';
		}
		$out .= '</ul><p class="m-wa__sub">לפי כפתור</p><ul class="m-mini">';
		$areas = hakef_wa_areas();
		foreach ( $m['areas'] as $a => $n ) {
			$out .= '<li>' . esc_html( isset( $areas[ $a ] ) ? $areas[ $a ] : $a ) . ' <span class="m-muted">· ' . (int) $n . '</span></li>';
		}
		$out .= '</ul></details>';
	}
	return $out . '<p class="m-help">כל הודעה מהאתר מגיעה עם השורה "(נשלח מהאתר hakef.com)". כדי למצוא את כולן: בחיפוש של וואטסאפ כותבים <strong dir="ltr">hakef</strong>. '
		. 'כאן סופרים לחיצות על הכפתור, ולא כל לחיצה הופכת להודעה.</p></section>';
}

/** הגדרות הכתיבה האוטומטית (רק למנהלי האתר): המפתח של גוגל. המפתח עצמו לא מוצג אף פעם. */
function hakef_m_ai_settings() {
	if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'hakef_ai_on' ) ) {
		return '';
	}
	$form = function ( $label ) {
		return '<form class="m-form m-ai-key" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
			. '<input type="hidden" name="action" value="hakef_m"><input type="hidden" name="do" value="ai_key_save">' . wp_nonce_field( 'hakef_m', '_wpnonce', false, false )
			. '<div class="m-field"><label class="m-label" for="m-ai-key">המפתח מ־Google AI Studio</label>'
			. '<input id="m-ai-key" name="ai_key" type="password" autocomplete="off" spellcheck="false" dir="ltr" required minlength="20" maxlength="600"></div>'
			. '<button class="btn btn--primary" type="submit">' . esc_html( $label ) . '</button></form>';
	};
	$html = '<section class="m-card m-ai-set" id="ai"><h2 class="m-h2">' . hakef_m_icon( 'magic' ) . ' כתיבת תיאורים אוטומטית</h2>';
	if ( hakef_ai_on() ) {
		$key   = hakef_ai_key();
		$html .= '<p><strong>פועלת.</strong> מוצר שנשמר בלי תיאור ומתכון בלי תקציר מקבלים טקסט לבד, לפי השם, התמונה והמצרכים. בטפסים יש גם כפתור "לכתוב לי עכשיו".</p>'
			. '<p class="m-muted">מפתח שמסתיים ב־<span dir="ltr">' . esc_html( substr( $key, -4 ) ) . '</span></p>';
		$log = (array) get_option( 'hakef_ai_log', array() );
		if ( $log ) {
			$html .= '<details class="m-more"><summary>פעולות אחרונות</summary><ul class="m-mini">';
			foreach ( array_slice( $log, 0, 5 ) as $l ) {
				$html .= '<li>' . esc_html( hakef_m_date( $l['t'] ) ) . ' · ' . ( $l['ok'] ? 'נכתב' : 'לא הצליח' ) . ' · <span class="m-muted">' . esc_html( $l['w'] ) . '</span></li>';
			}
			$html .= '</ul></details>';
		}
		if ( function_exists( 'hakef_photo_bg_options' ) ) {
			$opts = '';
			foreach ( hakef_photo_bg_options() as $k => $l ) {
				$opts .= '<option value="' . esc_attr( $k ) . '"' . selected( hakef_photo_bg_choice(), $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$html .= '<h3 class="m-h3">רקע אחיד לתמונות</h3>'
				. '<p>ליד כל תמונה יש כפתור "רקע אחיד". עובד רק אחרי הפעלת תשלום בחשבון גוגל. עריכות רקע החודש: <strong>' . (int) hakef_photo_bg_count() . '</strong></p>'
				. '<form class="m-form m-ai-key" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
				. '<input type="hidden" name="action" value="hakef_m"><input type="hidden" name="do" value="photo_bg_save">' . wp_nonce_field( 'hakef_m', '_wpnonce', false, false )
				. '<div class="m-field"><label class="m-label" for="m-photo-bg">הרקע לכל המוצרים</label><select id="m-photo-bg" name="photo_bg">' . $opts . '</select></div>'
				. '<button class="m-btn" type="submit">שמירה</button></form>';
		}
		if ( ! defined( 'HAKEF_AI_KEY' ) ) {
			$html .= '<details class="m-more"><summary>החלפת המפתח או כיבוי</summary>' . $form( 'שמירה ובדיקה' )
				. hakef_m_action( 'ai_key_save', array( 'remove' => '1' ), 'כיבוי הכתיבה האוטומטית', 'm-link-danger', 'לכבות את הכתיבה האוטומטית?' ) . '</details>';
		}
	} else {
		$html .= '<p>כשהיא פועלת, מספיק לכתוב שם, מחיר ותמונה, והתיאור נכתב לבד. גם תקציר למתכון. אותו מפתח מפעיל גם "רקע אחיד" לתמונות (אחרי הפעלת תשלום בגוגל).</p>'
			. '<p>צריך מפתח חינמי מגוגל, פעם אחת:</p><ol class="m-steps">'
			. '<li>נכנסים ל־<a class="text-link" href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">aistudio.google.com</a> עם חשבון גוגל.</li>'
			. '<li>לוחצים <span dir="ltr">"Create API key"</span>, ומעתיקים את המפתח.</li>'
			. '<li>מדביקים כאן ולוחצים "שמירה ובדיקה".</li></ol>'
			. $form( 'שמירה ובדיקה' );
	}
	return $html . '</section>';
}

/* ---------------- הזמנות */
function hakef_m_tab_orders() {
	$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'new'; // phpcs:ignore WordPress.Security.NonceVerification
	$view  = in_array( $view, array( 'new', 'done', 'all' ), true ) ? $view : 'new';
	$args  = array( 'post_type' => 'hakef_order', 'post_status' => 'private', 'numberposts' => 'all' === $view ? 100 : 60 );
	if ( 'all' !== $view ) {
		$args['meta_key']   = '_ho_status'; // phpcs:ignore WordPress.DB.SlowDBQuery
		$args['meta_value'] = $view;        // phpcs:ignore WordPress.DB.SlowDBQuery
	}
	$posts = get_posts( $args );
	$chips = '';
	foreach ( array( 'new' => 'חדשות (' . hakef_orders_count( 'new' ) . ')', 'done' => 'טופלו', 'all' => 'הכול' ) as $k => $l ) {
		$chips .= '<a class="m-chip' . ( $k === $view ? ' is-on' : '' ) . '" href="' . esc_url( hakef_m_url( 'orders', array( 'view' => $k ) ) ) . '"' . ( $k === $view ? ' aria-current="page"' : '' ) . '>' . esc_html( $l ) . '</a>';
	}
	$html = '<h1 class="m-h1">הזמנות מהאתר</h1><p class="m-sub">בקשות להצעת מחיר שנשלחו בטופס באתר. בקשות בוואטסאפ מגיעות ישירות לוואטסאפ.</p>'
		. hakef_m_wa_notify_box()
		. hakef_m_notify_box()
		. '<nav class="m-chips" aria-label="סינון">' . $chips . '</nav>';
	if ( ! $posts ) {
		return $html . '<p class="m-empty">' . ( 'new' === $view ? 'אין הזמנות חדשות. כל הכבוד!' : 'אין כאן הזמנות.' ) . '</p>';
	}
	$html .= '<ul class="m-list">';
	foreach ( $posts as $p ) {
		$o      = hakef_order( $p );
		$digits = preg_replace( '/\D/', '', $o['phone'] );
		$wa     = 'https://wa.me/' . preg_replace( '/^0/', '972', $digits ) . '?text=' . rawurlencode( 'שלום ' . $o['name'] . ', כאן הכיף שבאפיה. קיבלנו את הבקשה שלך מהאתר.' );
		$path   = $o['page'] ? trim( urldecode( (string) wp_parse_url( $o['page'], PHP_URL_PATH ) ), '/' ) : '';
		$path   = $o['page'] && '' === $path ? 'דף הבית' : $path;
		$html  .= '<li class="m-item' . ( 'new' === $o['status'] ? ' is-new' : '' ) . '">'
			. '<div class="m-item__head"><strong class="m-item__title">' . esc_html( $o['name'] ) . '</strong>' . ( 'new' === $o['status'] ? '<span class="m-badge">חדשה</span>' : '<span class="m-badge m-badge--done">טופלה</span>' )
			. '<time class="m-muted" datetime="' . esc_attr( mysql2date( 'c', $o['date'] ) ) . '">' . esc_html( hakef_m_date( $o['date'] ) ) . '</time></div>'
			. '<div class="m-quote">' . nl2br( esc_html( $o['message'] ) ) . '</div>'
			. '<p class="m-meta">'
			. ( $o['phone'] ? 'טלפון: <a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $o['phone'] ) ) . '" dir="ltr">' . esc_html( $o['phone'] ) . '</a>' : '' )
			. ( $o['phone'] && $o['email'] ? ' · ' : '' )
			. ( $o['email'] ? 'מייל: <a href="mailto:' . esc_attr( $o['email'] ) . '" dir="ltr">' . esc_html( $o['email'] ) . '</a>' : '' )
			. ( $path ? ' · נשלח מהעמוד: ' . esc_html( $path ) : '' ) . '</p>'
			. '<div class="m-actions">'
			. ( $o['phone'] ? '<a class="m-btn m-btn--wa" href="' . esc_url( $wa ) . '" target="_blank" rel="noopener">וואטסאפ ללקוח</a>'
				. '<a class="m-btn" href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $o['phone'] ) ) . '">התקשרות</a>' : '' )
			. ( $o['email'] ? '<a class="m-btn" href="mailto:' . esc_attr( $o['email'] ) . '?subject=' . rawurlencode( 'הצעת מחיר מהכיף שבאפיה' ) . '">מייל ללקוח</a>' : '' )
			. ( 'new' === $o['status']
				? hakef_m_action( 'order_status', array( 'id' => $o['id'], 'status' => 'done', 'view' => $view ), 'סימון כטופלה', 'm-btn m-btn--ok' )
				: hakef_m_action( 'order_status', array( 'id' => $o['id'], 'status' => 'new', 'view' => $view ), 'החזרה לחדשות' ) )
			. hakef_m_action( 'order_delete', array( 'id' => $o['id'], 'view' => $view ), 'מחיקה', 'm-link-danger', 'למחוק את ההזמנה של ' . $o['name'] . '? אי אפשר לשחזר.' )
			. '</div></li>';
	}
	return $html . '</ul>';
}

/** וואטסאפ על כל הזמנה חדשה: חיבור חד־פעמי (GREEN-API), בדיקה וניתוק */
function hakef_m_wa_notify_box() {
	if ( ! hakef_m_can( 'orders' ) || ! function_exists( 'hakef_wan_on' ) ) {
		return '';
	}
	$o    = hakef_wan_get();
	$to   = $o['to'] ? $o['to'] : ( defined( 'HAKEF_SITE' ) && ! empty( HAKEF_SITE['wa'] ) ? HAKEF_SITE['wa'] : '972509153197' );
	$form = function ( $label ) use ( $o, $to ) {
		return hakef_m_form_open( 'wan_save' )
			. hakef_m_field( 'wan_to', 'מספר הוואטסאפ שמקבל את ההודעות (של רחלי)', hakef_wan_local( $to ), 'text', '', 'dir="ltr" inputmode="tel" autocomplete="off" required placeholder="050-0000000"' )
			. hakef_m_field( 'wan_api', 'apiUrl', HAKEF_WAN_API === $o['api'] ? '' : $o['api'], 'text', 'מהכרטיס של ה־instance. אם אין, משאירים ריק.', 'dir="ltr" inputmode="url" autocomplete="off" spellcheck="false" maxlength="120" placeholder="https://..."' )
			. hakef_m_field( 'wan_id', 'idInstance', $o['id'], 'text', '', 'dir="ltr" inputmode="numeric" autocomplete="off" spellcheck="false" required maxlength="20" placeholder="1101000001"' )
			. hakef_m_field( 'wan_token', 'apiTokenInstance', '', 'text', $o['token'] ? 'שמור. משאירים ריק כדי להשאיר אותו כמו שהוא.' : '', 'dir="ltr" autocomplete="off" spellcheck="false" maxlength="120"' . ( $o['token'] ? '' : ' required' ) . ' placeholder="' . ( $o['token'] ? '•••• ' . esc_attr( substr( $o['token'], -4 ) ) : 'הקוד הארוך מהכרטיס' ) . '"' )
			. '<button class="btn btn--primary" type="submit">' . esc_html( $label ) . '</button></form>';
	};
	if ( hakef_wan_on() ) {
		$state = hakef_wan_state();
		$warn  = in_array( $state, array( 'authorized', 'fail', 'starting' ), true ) ? '' : '<p class="m-notice m-notice--error">' . esc_html( hakef_wan_explain( $state ) ) . '</p>';
		$log   = (array) get_option( 'hakef_wa_notify_log', array() );
		$last  = '';
		if ( $log ) {
			$last = '<p class="m-label">שליחות אחרונות</p><ul class="m-mini">';
			foreach ( array_slice( $log, 0, 4 ) as $l ) {
				$last .= '<li>' . esc_html( hakef_m_date( $l['t'] ) ) . ' · ' . ( $l['ok'] ? 'נשלחה' : '<strong>לא נשלחה</strong>' ) . ' · <span class="m-muted">' . esc_html( $l['w'] ) . '</span></li>';
			}
			$last .= '</ul>';
		}
		$from = $o['from'] ? ' מ־<span dir="ltr">' . esc_html( hakef_wan_local( $o['from'] ) ) . '</span>' : '';
		return '<details class="m-card m-notify" id="wa"' . ( $warn ? ' open' : '' ) . '><summary><strong>וואטסאפ על כל הזמנה חדשה</strong> <span class="m-muted">' . ( $warn ? '<strong>יש תקלה</strong>' : 'מחובר' ) . ' · נשלח' . $from . ' אל <span dir="ltr">' . esc_html( hakef_wan_local( $o['to'] ) ) . '</span> · בדיקה ושינוי</span></summary>'
			. $warn
			. '<p class="m-help">על כל הזמנה מהטופס באתר נשלחת הודעת וואטסאפ עם השם, הטלפון והבקשה. המייל ממשיך להגיע תמיד, גם אם הוואטסאפ לא יצא.</p>'
			. $last
			. '<div class="m-actions">' . hakef_m_action( 'wan_test', array(), 'שליחת הודעת בדיקה', 'm-btn' )
			. hakef_m_action( 'wan_save', array( 'remove' => '1' ), 'ניתוק', 'm-link-danger', 'להפסיק לשלוח וואטסאפ על הזמנות? (המייל ימשיך להגיע)' ) . '</div>'
			. '<details class="m-more"><summary>החלפת המספרים או הפרטים</summary>' . $form( 'שמירה ושליחת בדיקה' ) . '</details></details>';
	}
	return '<details class="m-card m-notify" id="wa"><summary><strong>וואטסאפ על כל הזמנה חדשה</strong> <span class="m-muted">לא מחובר · לחיבור</span></summary>'
		. '<p>ההודעות יוצאות מהוואטסאפ של מספר אחר במשפחה (למשל של אלחנן) אל הוואטסאפ של רחלי. מחברים פעם אחת, עם מחשב והטלפון של מי ששולח:</p><ol class="m-steps">'
		. '<li>במחשב נכנסים ל־<a class="text-link" href="' . esc_url( HAKEF_WAN_CONSOLE ) . '" target="_blank" rel="noopener" dir="ltr">console.green-api.com</a> ונרשמים.</li>'
		. '<li>לוחצים <span dir="ltr">"Create an instance"</span>, בוחרים בתוכנית החינמית <span dir="ltr">Developer</span>, ומחכים 2 דקות.</li>'
		. '<li>בטלפון של מי ששולח: וואטסאפ, "מכשירים מקושרים", "קישור מכשיר", וסורקים את הקוד שמופיע במחשב.</li>'
		. '<li>מעתיקים מהכרטיס של ה־instance את שלושת הפרטים, ומדביקים כאן.</li></ol>'
		. $form( 'חיבור ושליחת בדיקה' )
		. '<p class="m-help">חשוב לדעת: זה שירות לא רשמי. השירות מחובר לוואטסאפ של המספר השולח כמו "מכשיר מקושר", ויש לו גישה לכל השיחות שלו. ההודעות על הזמנות יופיעו בטלפון השולח כאילו נשלחו ממנו. וואטסאפ עלול לחסום מספר שמחובר לשירות כזה. בתוכנית החינמית אפשר לתקשר עם 3 שיחות בחודש.</p></details>';
}

/** מי מקבל מייל על כל הזמנה חדשה (רק מנהלים יכולים לשנות) */
function hakef_m_notify_box() {
	if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'hakef_order_recipients' ) ) {
		return '';
	}
	$on    = hakef_order_recipients();
	$names = array();
	$boxes = '';
	foreach ( hakef_order_admins() as $u ) {
		$checked = in_array( strtolower( $u->user_email ), $on, true );
		if ( $checked ) {
			$names[] = $u->first_name ? $u->first_name : $u->display_name;
		}
		$boxes .= '<label class="m-check"><input type="checkbox" name="notify[]" value="' . (int) $u->ID . '"' . checked( $checked, true, false ) . '> '
			. esc_html( $u->display_name ) . ' <span class="m-muted" dir="ltr">' . esc_html( $u->user_email ) . '</span></label>';
	}
	$extra = function_exists( 'hakef_order_extra_emails' ) ? hakef_order_extra_emails() : array();
	$names = array_merge( $names, $extra );
	return '<details class="m-card m-notify"><summary><strong>מייל על כל הזמנה חדשה</strong> <span class="m-muted">נשלח אל: ' . esc_html( $names ? implode( ', ', $names ) : 'תיבת העסק' ) . ' · שינוי</span></summary>'
		. hakef_m_form_open( 'notify_save' )
		. '<fieldset class="m-fieldset"><legend class="m-label">מי מקבל מייל כשמגיעה הזמנה מהטופס באתר?</legend><div class="m-checks m-checks--col">' . $boxes . '</div></fieldset>'
		. hakef_m_field( 'notify_extra', 'כתובות נוספות', implode( "\n", $extra ), 'textarea-short', 'מקבלות את המייל בלי גישה לניהול האתר. כתובת אחת בכל שורה.', 'dir="ltr"' )
		. '<button class="btn btn--primary" type="submit">שמירה</button></form></details>';
}

/* ---------------- תגובות */
/** מי כתב: המייל, והאם נכתב מחשבון באתר (ומאיזה). כדי שיהיה ברור את מה מאשרים */
function hakef_m_comment_who( WP_Comment $c, $team ) {
	$lines = array();
	if ( $c->comment_author_email ) {
		$lines[] = 'מייל (לא מתפרסם): <a href="mailto:' . esc_attr( $c->comment_author_email ) . '" dir="ltr">' . esc_html( $c->comment_author_email ) . '</a>';
	}
	$u = $c->user_id ? get_userdata( (int) $c->user_id ) : null;
	if ( $u ) {
		$acc = esc_html( $u->display_name ) . ( strtolower( $u->user_email ) !== strtolower( (string) $c->comment_author_email ) ? ' <span dir="ltr">(' . esc_html( $u->user_email ) . ')</span>' : '' );
		$lines[] = ( $team ? 'נכתבה מחשבון מנהל באתר: ' : 'נכתבה מחשבון רשום באתר: ' ) . $acc;
		if ( $team ) {
			$lines[] = 'באתר היא מופיעה בשם הכיף שבאפיה, כמו תשובה שלכם.';
		}
	} elseif ( $c->user_id ) {
		$lines[] = 'נכתבה מחשבון שכבר נמחק מהאתר.';
	} else {
		$lines[] = 'נכתבה בלי חשבון באתר.';
	}
	return '<p class="m-meta">' . implode( '<br>', $lines ) . '</p>';
}

function hakef_m_comment_item( WP_Comment $c, $pending ) {
	$team = function_exists( 'hakef_is_team' ) && hakef_is_team( $c->user_id );
	$post = get_post( $c->comment_post_ID );
	$html = '<li class="m-item' . ( $pending ? ' is-new' : '' ) . '">'
		. '<div class="m-item__head"><strong class="m-item__title">' . esc_html( $c->comment_author ? $c->comment_author : 'בלי שם' ) . '</strong>'
		. ( $team ? ' <span class="m-badge m-badge--muted">מנהל באתר</span>' : '' )
		. ' <span class="m-muted">על</span> <a class="text-link" href="' . esc_url( get_permalink( $post ) . ( $pending ? '' : '#comment-' . $c->comment_ID ) ) . '" target="_blank" rel="noopener">' . esc_html( $post ? $post->post_title : '' ) . '</a>'
		. '<time class="m-muted" datetime="' . esc_attr( mysql2date( 'c', $c->comment_date ) ) . '">' . esc_html( hakef_m_date( $c->comment_date ) ) . '</time></div>'
		. ( $c->comment_parent ? '<p class="m-meta">תשובה לתגובה של ' . esc_html( get_comment_author( $c->comment_parent ) ) . '</p>' : '' )
		. '<div class="m-quote">' . nl2br( esc_html( $c->comment_content ) ) . '</div>'
		. hakef_m_comment_who( $c, $team )
		. '<div class="m-actions">';
	if ( $pending ) {
		$html .= hakef_m_action( 'c_approve', array( 'id' => $c->comment_ID ), 'אישור ופרסום', 'm-btn m-btn--ok' );
	}
	if ( ! $team ) {
		$html .= '<details class="m-reply"><summary class="m-btn">' . ( $pending ? 'אישור ותשובה' : 'תשובה' ) . '</summary>'
			. hakef_m_form_open( 'c_reply', $c->comment_ID )
			. '<label class="m-label" for="m-reply-' . (int) $c->comment_ID . '">התשובה תתפרסם בשם הכיף שבאפיה' . ( $pending ? ', והתגובה תאושר' : '' ) . '</label>'
			. '<textarea id="m-reply-' . (int) $c->comment_ID . '" name="text" rows="4" required maxlength="2000"></textarea>'
			. '<button class="btn btn--primary" type="submit">פרסום התשובה</button></form></details>';
	}
	if ( $pending && ! $team ) {
		$html .= hakef_m_action( 'c_spam', array( 'id' => $c->comment_ID ), 'ספאם' );
	}
	$html .= hakef_m_action( 'c_trash', array( 'id' => $c->comment_ID ), 'מחיקה', 'm-link-danger', 'למחוק את התגובה?' );
	return $html . '</div></li>';
}

function hakef_m_tab_comments() {
	$pending = get_comments( array( 'status' => 'hold', 'post_type' => 'recipe', 'number' => 50 ) );
	$recent  = get_comments( array( 'status' => 'approve', 'post_type' => 'recipe', 'number' => 20 ) );
	$html    = '<h1 class="m-h1">תגובות על מתכונים</h1><p class="m-sub">כל תגובה מהאתר מחכה לאישור שלכם לפני שהיא מתפרסמת.</p>'
		. '<h2 class="m-h2">מחכות לאישור (' . count( $pending ) . ')</h2>';
	if ( $pending ) {
		$html .= '<ul class="m-list">';
		foreach ( $pending as $c ) {
			$html .= hakef_m_comment_item( $c, true );
		}
		$html .= '</ul>';
	} else {
		$html .= '<p class="m-empty">אין תגובות שמחכות לאישור.</p>';
	}
	$html .= '<h2 class="m-h2">תגובות אחרונות באתר</h2>';
	if ( $recent ) {
		$html .= '<ul class="m-list">';
		foreach ( $recent as $c ) {
			$html .= hakef_m_comment_item( $c, false );
		}
		$html .= '</ul>';
	} else {
		$html .= '<p class="m-empty">עדיין אין תגובות מפורסמות.</p>';
	}
	return $html;
}

/* ---------------- מתכונים */
function hakef_m_thumb( $post_id, $fallback = '' ) {
	$t = get_the_post_thumbnail( $post_id, 'thumbnail', array( 'alt' => '', 'loading' => 'lazy' ) );
	return '<span class="m-thumb">' . ( $t ? $t : $fallback ) . '</span>';
}

function hakef_m_tab_recipes() {
	$just  = isset( $_GET['done'], $_GET['view_id'] ) && 'published' === $_GET['done'] ? (int) $_GET['view_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	$card  = $just && 'recipe' === get_post_type( $just ) ? hakef_m_news_card( $just ) : '';
	$posts = get_posts( array( 'post_type' => 'recipe', 'post_status' => array( 'publish', 'draft', 'pending', 'future' ), 'numberposts' => 200 ) );
	$html  = $card . '<div class="m-head"><h1 class="m-h1">מתכונים</h1><a class="btn btn--primary" href="' . esc_url( hakef_m_url( 'recipes', array( 'edit' => 'new' ) ) ) . '">+ מתכון חדש</a></div>';
	if ( ! $posts ) {
		return $html . '<p class="m-empty">עדיין אין מתכונים.</p>';
	}
	$html .= '<ul class="m-rows">';
	foreach ( $posts as $p ) {
		$edit  = hakef_m_url( 'recipes', array( 'edit' => $p->ID ) );
		$html .= '<li class="m-row">' . hakef_m_thumb( $p->ID ) . '<a class="m-row__main" href="' . esc_url( $edit ) . '"><strong>' . esc_html( $p->post_title ) . '</strong>'
			. ( 'publish' !== $p->post_status ? ' <span class="m-badge m-badge--muted">טיוטה</span>' : '' )
			. ( hakef_m_recipe_product( $p->ID ) ? ' <span class="m-badge m-badge--muted">גם מוצר</span>' : '' ) . '<span class="m-muted">' . esc_html( hakef_m_date( $p->post_date ) ) . '</span></a>'
			. '<span class="m-row__acts"><a class="m-btn" href="' . esc_url( $edit ) . '">עריכה</a>'
			. ( 'publish' === $p->post_status ? '<a class="m-link" href="' . esc_url( get_permalink( $p ) ) . '" target="_blank" rel="noopener">צפייה</a>' : '' ) . '</span></li>';
	}
	return $html . '</ul>';
}

function hakef_m_recipe_form( $id ) {
	$post = $id ? get_post( $id ) : null;
	if ( $id && ( ! $post || 'recipe' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) ) {
		return '<p class="m-notice m-notice--error">המתכון לא נמצא.</p>';
	}
	$m    = $id && function_exists( 'hakef_recipe_meta' ) ? hakef_recipe_meta( $id ) : array();
	$html = '<p><a class="m-back" href="' . esc_url( hakef_m_url( 'recipes' ) ) . '">→ לכל המתכונים</a></p>'
		. '<h1 class="m-h1">' . ( $id ? 'עריכת מתכון' : 'מתכון חדש' ) . '</h1>'
		. ( $id && 'publish' === $post->post_status ? '<p class="m-sub"><a class="text-link" href="' . esc_url( get_permalink( $post ) ) . '" target="_blank" rel="noopener">לצפייה במתכון באתר</a></p>' : '<p class="m-sub">ממלאים, לוחצים "פרסום באתר", והעיצוב נעשה לבד.</p>' );
	if ( $id && hakef_m_can( 'products' ) ) {
		$pid = hakef_m_recipe_product( $id );
		if ( $pid ) {
			$html .= '<p class="m-linked">' . hakef_m_icon( 'products' ) . '<span>המתכון מופיע גם כמוצר באתר. <a class="text-link" href="' . esc_url( hakef_m_url( 'products', array( 'edit' => $pid ) ) ) . '">עריכת המוצר והמחיר</a></span></p>';
		} elseif ( 'publish' === $post->post_status ) {
			$html .= '<p class="m-linked"><a class="m-btn" href="' . esc_url( hakef_m_url( 'recipes', array( 'offer' => $id ) ) ) . '">' . hakef_m_icon( 'products' ) . ' להעלות גם כמוצר להזמנה</a></p>';
		}
	}
	if ( $id ) {
		$html .= hakef_m_news_card( $id );
	}
	$html .= hakef_m_form_open( 'recipe_save', $id, true )
		. hakef_m_field( 'title', 'שם המתכון', $post ? $post->post_title : '', 'text', '', 'required maxlength="120"' )
		. hakef_m_photo_field( $id && has_post_thumbnail( $id ) ? get_the_post_thumbnail( $id, 'medium', array( 'alt' => '' ) ) : '', $id && has_post_thumbnail( $id ), 'recipe' );
	$ai_on  = function_exists( 'hakef_ai_on' ) && hakef_ai_on();
	$fields = hakef_recipe_fields();
	if ( $ai_on ) {   // התקציר נכתב לפי המצרכים והשלבים, ולכן הוא בא אחריהם
		$sum    = array( 'summary' => $fields['summary'] );
		unset( $fields['summary'] );
		$pos    = array_search( 'steps', array_keys( $fields ), true ) + 1;
		$fields = array_slice( $fields, 0, $pos, true ) + $sum + array_slice( $fields, $pos, null, true );
		$fields['summary'][1] = 'לא חובה. משאירים ריק, והתקציר נכתב לבד לפי השם, התמונה והמצרכים.';
	}
	foreach ( $fields as $key => $def ) {
		list( $label, $help, $type ) = $def;
		$html .= hakef_m_field( $key, $label, isset( $m[ $key ] ) ? $m[ $key ] : '', $type, $help, in_array( $key, array( 'ingredients', 'steps' ), true ) ? 'required' : '' );
		if ( 'summary' === $key ) {
			$html .= hakef_m_ai_button( 'recipe', 'רוצים לראות את התקציר לפני הפרסום?' );
		}
	}
	$html .= hakef_m_publish_opts( $post );
	$html .= '<div class="m-form__actions"><button class="btn btn--primary" type="submit" name="status" value="publish">פרסום באתר</button>'
		. '<button class="m-btn m-btn--big" type="submit" name="status" value="draft">שמירה כטיוטה</button></div></form>';
	if ( $id && current_user_can( 'delete_post', $id ) ) {
		$html .= '<div class="m-danger">' . hakef_m_action( 'recipe_delete', array( 'id' => $id ), 'מחיקת המתכון', 'm-link-danger', 'למחוק את המתכון "' . $post->post_title . '"?' ) . '</div>';
	}
	return $html;
}

/* ---------------- מייל עדכון על מתכון חדש לרשימת התפוצה */
function hakef_m_news_card( $rid ) {
	if ( ! function_exists( 'hakef_news_state' ) || ! hakef_m_can( 'list' ) || 'publish' !== get_post_status( $rid ) ) {
		return '';
	}
	$st   = hakef_news_state( $rid );
	$html = '<section class="m-card m-news" id="news"><h2 class="m-h2">' . hakef_m_icon( 'mail' ) . ' מייל לרשימת התפוצה</h2>';
	if ( 'sent' === $st['status'] ) {
		return $html . '<p><strong>נשלח</strong> ' . ( 1 === (int) $st['sent'] ? 'לנרשם אחד' : 'ל־' . (int) $st['sent'] . ' נרשמים' ) . ( ! empty( $st['finished'] ) ? ', ' . esc_html( hakef_m_date( $st['finished'] ) ) : '' ) . '.'
			. ( $st['failed'] ? ' <span class="m-muted">(' . (int) $st['failed'] . ' לא נשלחו)</span>' : '' ) . '</p></section>';
	}
	if ( 'sending' === $st['status'] ) {
		return $html . '<p><strong>בשליחה:</strong> ' . (int) ( $st['sent'] + $st['failed'] ) . ' מתוך ' . (int) $st['total'] . '. השליחה ממשיכה לבד, אפשר לסגור את הדף.</p></section>';
	}
	$n = count( hakef_news_active_ids() );
	if ( ! $n ) {
		return $html . '<p class="m-muted">עדיין אין נרשמים פעילים לרשימה, אז אין למי לשלוח.</p></section>';
	}
	return $html . '<p>מייל מעוצב עם התמונה, התקציר וקישור למתכון, ' . ( 1 === $n ? '<strong>לנרשם אחד</strong> שאישר' : 'ל־<strong>' . $n . '</strong> נרשמים שאישרו' ) . ' לקבל עדכונים.</p>'
		. '<div class="m-news__acts">'
		. hakef_m_action( 'news_send', array( 'id' => $rid ), 'לשלוח לכל הרשימה', 'btn btn--primary', 'לשלוח עכשיו את "' . get_the_title( $rid ) . '" ' . ( 1 === $n ? 'לנרשם אחד' : 'ל־' . $n . ' נרשמים' ) . '? אי אפשר לבטל אחרי שהשליחה מתחילה.' )
		. hakef_m_action( 'news_test', array( 'id' => $rid ), 'לשלוח קודם אליי לבדיקה', 'm-btn' )
		. '</div></section>';
}

/** "בפרסום": גם מוצר להזמנה, וגם מייל לרשימת התפוצה. מסומנים מראש, ורק במתכון שעוד לא פורסם */
function hakef_m_publish_opts( $post ) {
	if ( $post && 'publish' === $post->post_status ) {
		return '';
	}
	$html = '';
	if ( hakef_m_can( 'products' ) && ( ! $post || ( ! hakef_m_recipe_product( $post->ID ) && ! get_post_meta( $post->ID, '_hakef_no_product', true ) ) ) ) {
		$html .= '<label class="m-check m-opt"><input type="checkbox" name="opt_product" value="1" checked data-opt-product> <span><strong>להעלות גם כמוצר להזמנה באתר</strong><br><span class="m-muted">אותו שם ואותה תמונה. הקטגוריה והתיאור נבחרים לבד.</span></span></label>'
			. '<div class="m-price__row m-opt__price" data-opt-price><span>מחיר: החל מ־</span><input name="opt_price" type="number" inputmode="numeric" min="0" step="1" aria-label="מחיר התחלה"><span>₪</span>'
			. '<input name="opt_unit" type="text" maxlength="30" value="ליחידה" aria-label="יחידת מחיר"></div>'
			. '<p class="m-help">המחיר לא חובה: בלי מחיר יופיע "לפי הצעת מחיר".</p>';
	}
	if ( function_exists( 'hakef_news_active_ids' ) && hakef_m_can( 'list' ) && ( ! $post || 'none' === hakef_news_state( $post->ID )['status'] ) ) {
		$n     = count( hakef_news_active_ids() );
		$html .= $n
			? '<label class="m-check m-opt"><input type="checkbox" name="opt_news" value="1" checked> <span><strong>לשלוח מייל על המתכון לרשימת התפוצה</strong><br><span class="m-muted">' . ( 1 === $n ? 'לנרשם אחד' : 'ל־' . $n . ' נרשמים' ) . ' שאישרו לקבל עדכונים. נשלח רק בפרסום, לא בשמירה כטיוטה.</span></span></label>'
			: '<p class="m-help">כשיהיו נרשמים לרשימת התפוצה, אפשר יהיה לשלוח להם את המתכון במייל.</p>';
	}
	return $html ? '<fieldset class="m-field m-fieldset m-opts"><legend class="m-label">בפרסום</legend><input type="hidden" name="publish_opts" value="1">' . $html . '</fieldset>' : '';
}

/** מתכונים מהשבוע האחרון שעוד לא נשלחו לרשימה (לתזכורת בדף הבית) */
function hakef_m_recipes_to_send() {
	if ( ! function_exists( 'hakef_news_state' ) || ! hakef_m_can( 'list' ) ) {
		return array();
	}
	$posts = get_posts( array( 'post_type' => 'recipe', 'post_status' => 'publish', 'numberposts' => 5, 'date_query' => array( array( 'after' => '7 days ago' ) ) ) );
	return array_slice( array_values( array_filter( $posts, function ( $p ) { return 'none' === hakef_news_state( $p->ID )['status']; } ) ), 0, 1 );
}

/**
 * מוצר מתוך מתכון: אותו שם ואותה תמונה, ותיאור ותגיות שנכתבים לבד לפי המצרכים (אם השאירו ריק).
 * $o: cat (ריק: בחירה אוטומטית), price, unit, short, desc, tags. מחזיר array( מזהה המוצר או 0, מה מולא לבד )
 */
function hakef_m_recipe_to_product( $rid, array $o ) {
	$have = hakef_m_recipe_product( $rid );
	if ( $have ) {
		return array( $have, array() );
	}
	$o        += array( 'cat' => '', 'price' => '', 'unit' => '', 'short' => '', 'desc' => '', 'tags' => '' );
	$title     = get_post_field( 'post_title', $rid );
	$auto_cat  = '' === $o['cat'] || ! hakef_cat( $o['cat'] );
	$cat       = $auto_cat ? hakef_m_guess_cat( $title ) : $o['cat'];
	if ( ! $cat ) {
		$cats = hakef_cats();
		$cat  = hakef_cat( 'פטיפורים' ) ? 'פטיפורים' : $cats[0]['slug'];
	}
	$short = trim( preg_replace( '/\s+/u', ' ', (string) $o['short'] ) );
	$price = trim( (string) $o['price'] );
	$last  = get_posts( array( 'post_type' => 'hakef_product', 'post_status' => 'any', 'numberposts' => 1, 'orderby' => 'menu_order', 'order' => 'DESC' ) );
	$pid   = wp_insert_post( array(
		'post_type'   => 'hakef_product',
		'post_title'  => $title,
		'post_status' => 'publish',
		'menu_order'  => $last ? (int) $last[0]->menu_order + 1 : 1,
	) );
	if ( ! $pid || is_wp_error( $pid ) ) {
		return array( 0, array() );
	}
	update_post_meta( $pid, '_hp_cat', $cat );
	update_post_meta( $pid, '_hp_more', '' );
	update_post_meta( $pid, '_hp_short', mb_substr( $short, 0, 220 ) );
	update_post_meta( $pid, '_hp_desc', (string) $o['desc'] );
	update_post_meta( $pid, '_hp_tags', implode( ', ', hakef_tags_parse( $o['tags'] ) ) );
	update_post_meta( $pid, '_hp_price', '' === $price ? '' : absint( $price ) );
	update_post_meta( $pid, '_hp_unit', '' === $price ? '' : mb_substr( (string) $o['unit'], 0, 30 ) );
	update_post_meta( $pid, '_hp_lead', 'days' );
	update_post_meta( $pid, '_hp_featured', '' );
	update_post_meta( $pid, '_hp_alt', $title );
	update_post_meta( $pid, '_hp_recipe', $rid );
	$thumb = get_post_thumbnail_id( $rid );
	if ( $thumb ) {
		set_post_thumbnail( $pid, $thumb );   // אותה תמונה, בלי להעלות שוב
	}
	$done = array();
	if ( function_exists( 'hakef_ai_fill_product' ) ) {
		$done = hakef_ai_fill_product( $pid, hakef_ai_lines( get_post_meta( $rid, '_hakef_ingredients', true ) ), hakef_m_offer_short( $title ), 20, array( 'tags' => true, 'cat' => $auto_cat ) );
		$done = function_exists( 'hakef_ai_on' ) && hakef_ai_on() ? $done : array();
	} elseif ( '' === $short ) {
		update_post_meta( $pid, '_hp_short', hakef_m_offer_short( $title ) );
	}
	update_post_meta( $rid, '_hakef_product', $pid );
	delete_post_meta( $rid, '_hakef_no_product' );
	return array( $pid, $done );
}

/* ---------------- מתכון שהופך גם למוצר: אחרי פרסום מתכון האתר שואל, ונשאר רק לכתוב מחיר */

/** המוצר שנוצר מהמתכון, אם יש ולא נמחק */
function hakef_m_recipe_product( $recipe_id ) {
	$pid = (int) get_post_meta( $recipe_id, '_hakef_product', true );
	return $pid && 'hakef_product' === get_post_type( $pid ) && in_array( get_post_status( $pid ), array( 'publish', 'draft' ), true ) ? $pid : 0;
}

/** האם לשאול על המתכון הזה: מפורסם, עוד אין לו מוצר, ולא ענו עליו "לא" */
function hakef_m_should_offer( $recipe_id ) {
	return hakef_m_can( 'products' ) && 'publish' === get_post_status( $recipe_id ) && ! hakef_m_recipe_product( $recipe_id ) && ! get_post_meta( $recipe_id, '_hakef_no_product', true );
}

/** מתכונים מהשבוע האחרון שעוד לא נשאלה עליהם השאלה (לרשימת "מה מחכה" בדף הבית) */
function hakef_m_recipes_to_offer( $limit = 2 ) {
	if ( ! hakef_m_can( 'products' ) ) {
		return array();
	}
	$posts = get_posts( array( 'post_type' => 'recipe', 'post_status' => 'publish', 'numberposts' => 10, 'date_query' => array( array( 'after' => '7 days ago' ) ) ) );
	return array_slice( array_values( array_filter( $posts, function ( $p ) { return hakef_m_should_offer( $p->ID ); } ) ), 0, $limit );
}

/** ניחוש קטגוריה לפי שם המתכון (אפשר לשנות בטופס) */
function hakef_m_guess_cat( $title ) {
	$rules = array(
		'מארזים'    => '/מארז/u',
		'פינגר-פוד' => '/פינגר|כריכ|קיש|בורקס|פוקאצ|מלוח|סלט/u',
		'פטיפורים'  => '/כוס|פטיפור|טארט|מקרון|פאי|מוס|ורין|שוט|טראפל|כדור|קרמבו|ביס/u',
		'עוגות'     => '/עוג(ה|ת|ות)(\s|$)/u',
	);
	foreach ( $rules as $slug => $re ) {
		if ( preg_match( $re, $title ) && hakef_cat( $slug ) ) {
			return $slug;
		}
	}
	return '';
}

/** תיאור קצר למוצר: משפט כללי שמתאים למוצר (התקציר של המתכון מדבר על הכנה בבית) */
function hakef_m_offer_short( $title ) {
	return $title . ' לאירוע שלכם, בהכנה טרייה במטבח של הכיף שבאפיה.';
}

function hakef_m_product_offer( $rid ) {
	$r = get_post( $rid );
	if ( ! $r || 'recipe' !== $r->post_type || ! hakef_m_can( 'products' ) ) {
		return '<p class="m-notice m-notice--error">המתכון לא נמצא.</p>';
	}
	$back = '<p><a class="m-back" href="' . esc_url( hakef_m_url( 'recipes' ) ) . '">→ לכל המתכונים</a></p>';
	$pid  = hakef_m_recipe_product( $rid );
	if ( $pid ) {
		return $back . '<h1 class="m-h1">המתכון כבר מופיע כמוצר</h1><p><a class="btn btn--primary" href="' . esc_url( hakef_m_url( 'products', array( 'edit' => $pid ) ) ) . '">עריכת המוצר והמחיר</a></p>';
	}
	if ( 'publish' !== $r->post_status ) {
		return $back . '<p class="m-notice m-notice--error">קודם מפרסמים את המתכון, ואז אפשר להעלות אותו גם כמוצר.</p>';
	}
	$guess = hakef_m_guess_cat( $r->post_title );
	$opts  = '<option value="">בחירה…</option>';
	foreach ( hakef_cats() as $c ) {
		$opts .= '<option value="' . esc_attr( $c['slug'] ) . '"' . selected( $guess, $c['slug'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
	}
	$img = has_post_thumbnail( $rid ) ? get_the_post_thumbnail( $rid, 'medium', array( 'alt' => '', 'loading' => 'eager', 'sizes' => '88px' ) ) : '';
	return $back
		. hakef_m_news_card( $rid )
		. '<section class="m-card m-offer">'
		. '<h1 class="m-h1">להעלות גם כמוצר להזמנה?</h1>'
		. '<div class="m-offer__item">' . ( $img ? '<span class="m-thumb m-thumb--big">' . $img . '</span>' : '' ) . '<strong>' . esc_html( $r->post_title ) . '</strong></div>'
		. '<p class="m-sub">כך לקוחות יוכלו גם להזמין את זה מכם דרך האתר. השם והתמונה נלקחים מהמתכון, נשאר רק לכתוב מחיר.</p>'
		. hakef_m_form_open( 'recipe_product', $rid )
		. '<div class="m-field m-price"><span class="m-label" id="m-price-l">מחיר <span class="m-muted">(בלי מחיר יופיע "לפי הצעת מחיר")</span></span>'
		. '<div class="m-price__row"><span>החל מ־</span><input id="m-price" name="price" type="number" inputmode="numeric" min="0" step="1" value="" aria-labelledby="m-price-l"><span>₪</span>'
		. '<input name="unit" type="text" list="m-units" maxlength="30" value="ליחידה" aria-label="יחידת מחיר"></div>'
		. '<datalist id="m-units"><option value="ליחידה"><option value="למגש"><option value="למארז"><option value="לעוגה"></datalist></div>'
		. '<div class="m-field"><label class="m-label" for="m-cat">באיזו קטגוריה להציג</label><select id="m-cat" name="cat" required>' . $opts . '</select></div>'
		. ( function_exists( 'hakef_ai_on' ) && hakef_ai_on()
			? '<details class="m-more"><summary>לראות את התיאור לפני <span class="m-muted">(לא חובה)</span></summary>'
				. '<p class="m-help">אפשר להשאיר ריק: התיאור נכתב לבד לפי המתכון והתמונה.</p>'
				. hakef_m_ai_button( 'offer', 'כותבים לפי המתכון והתמונה.' )
				. hakef_m_field( 'short', 'תיאור קצר', '', 'textarea-short', '', 'maxlength="220"' )
				. hakef_m_field( 'desc', 'תיאור מלא', '', 'textarea-short', '', '' )
				. hakef_m_field( 'tags', 'תגיות', '', 'text', 'מופרדות בפסיק. אפשר להשאיר ריק: נבחרות לבד.', 'maxlength="200" autocomplete="off"' )
				. '</details>'
			: '<details class="m-more"><summary>שינוי התיאור באתר <span class="m-muted">(לא חובה)</span></summary>'
				. hakef_m_field( 'short', 'תיאור קצר של המוצר', hakef_m_offer_short( $r->post_title ), 'textarea-short', 'מופיע בכרטיס המוצר ובגוגל.', 'maxlength="220"' )
				. '</details>' )
		. '<div class="m-form__actions"><button class="btn btn--primary" type="submit" name="answer" value="yes">כן, להעלות כמוצר</button>'
		. '<button class="m-btn m-btn--big" type="submit" name="answer" value="no" formnovalidate>לא, רק מתכון</button></div></form>'
		. '</section>';
}

/* ---------------- תיאורים חדשים למוצרים שמחכים לאישור (הוכנו מראש, נבדקו ביד) */
function hakef_m_proposals() {
	$out = array();
	foreach ( (array) get_option( 'hakef_desc_proposals', array() ) as $pid => $x ) {
		if ( 'hakef_product' === get_post_type( $pid ) && in_array( get_post_status( $pid ), array( 'publish', 'draft' ), true ) ) {
			$out[ (int) $pid ] = $x;
		}
	}
	return $out;
}

function hakef_m_review_form() {
	$props = hakef_m_proposals();
	$html  = '<p><a class="m-back" href="' . esc_url( hakef_m_url( 'products' ) ) . '">→ לכל המוצרים</a></p>'
		. '<h1 class="m-h1">תיאורים חדשים למוצרים</h1>';
	if ( ! $props ) {
		return $html . '<p class="m-empty">אין תיאורים שמחכים לאישור.</p>';
	}
	$html .= '<p class="m-sub">תיאורים מלאים יותר עוזרים ללקוחות להבין מה מקבלים, ועוזרים לאתר להופיע בגוגל. כדאי לעבור עליהם: אפשר לתקן כל מילה, ולהוריד את הסימון ממוצר שלא רוצים לשנות.</p>'
		. hakef_m_form_open( 'desc_apply' ) . '<ol class="m-review">';
	foreach ( $props as $pid => $x ) {
		$p     = hakef_product( $pid );
		$html .= '<li class="m-card m-review__item">'
			. '<div class="m-review__head"><span class="m-thumb">' . hakef_product_img( $p, '64px' ) . '</span><strong>' . esc_html( $p['name'] ) . '</strong></div>'
			. '<label class="m-check"><input type="checkbox" name="pa[' . $pid . ']" value="1" checked> לעדכן את המוצר הזה</label>'
			. '<div class="m-field"><label class="m-label" for="ps' . $pid . '">תיאור קצר (בכרטיס ובגוגל)</label><textarea id="ps' . $pid . '" name="ps[' . $pid . ']" rows="3" maxlength="220">' . esc_textarea( $x['short'] ) . '</textarea></div>'
			. '<div class="m-field"><label class="m-label" for="pd' . $pid . '">תיאור מלא (בעמוד המוצר)</label><textarea id="pd' . $pid . '" name="pd[' . $pid . ']" rows="8">' . esc_textarea( $x['desc'] ) . '</textarea></div>'
			. '<details class="m-more"><summary>התיאור שיש היום</summary><p class="m-muted">' . esc_html( $p['short'] ) . '</p>'
			. implode( '', array_map( function ( $t ) { return '<p class="m-muted">' . esc_html( $t ) . '</p>'; }, $p['desc'] ) ) . '</details>'
			. '</li>';
	}
	return $html . '</ol><div class="m-form__actions"><button class="btn btn--primary" type="submit">לעדכן את המסומנים</button>'
		. '<a class="m-btn m-btn--big" href="' . esc_url( hakef_m_url( 'products' ) ) . '">אחר כך</a></div></form>'
		. '<div class="m-danger">' . hakef_m_action( 'desc_reject', array(), 'לוותר על כל ההצעות', 'm-link-danger', 'לוותר על כל התיאורים החדשים? התיאורים הנוכחיים יישארו.' ) . '</div>';
}

/* ---------------- מוצרים */
function hakef_m_tab_products() {
	$all  = hakef_products( '', array( 'publish', 'draft' ) );
	$np   = count( hakef_m_proposals() );
	$html = ( $np ? '<a class="m-todo" href="' . esc_url( hakef_m_url( 'products', array( 'review' => 1 ) ) ) . '">' . hakef_m_icon( 'magic' ) . '<span>' . $np . ' תיאורים חדשים למוצרים מחכים לאישור</span><i aria-hidden="true">←</i></a>' : '' )
		. '<div class="m-head"><h1 class="m-h1">מוצרים</h1><a class="btn btn--primary" href="' . esc_url( hakef_m_url( 'products', array( 'edit' => 'new' ) ) ) . '">+ מוצר חדש</a></div>'
		. '<p class="m-sub">כל שינוי כאן מופיע מיד באתר: בעמוד המוצר, בקטגוריה, ב"כל המוצרים" ובמחירון.</p>';
	foreach ( hakef_cats() as $c ) {
		$items = array_values( array_filter( $all, function ( $p ) use ( $c ) { return $p['cat'] === $c['slug']; } ) );
		$html .= '<h2 class="m-h2">' . esc_html( $c['name'] ) . ' <span class="m-muted">(' . count( $items ) . ')</span></h2>';
		if ( ! $items ) {
			$html .= '<p class="m-empty">אין מוצרים בקטגוריה הזו.'
				. ( ! empty( $c['extra'] ) ? ' ' . hakef_m_action( 'cat_delete', array( 'slug' => $c['slug'] ), 'מחיקת הקטגוריה', 'm-link-danger', 'למחוק את הקטגוריה "' . $c['name'] . '"?' ) : '' ) . '</p>';
			continue;
		}
		$html .= '<ul class="m-rows">';
		foreach ( $items as $p ) {
			$edit  = hakef_m_url( 'products', array( 'edit' => $p['id'] ) );
			$html .= '<li class="m-row"><span class="m-thumb">' . hakef_product_img( $p, '64px' ) . '</span>'
				. '<a class="m-row__main" href="' . esc_url( $edit ) . '"><strong>' . esc_html( $p['name'] ) . '</strong>'
				. ( 'publish' !== $p['status'] ? ' <span class="m-badge m-badge--muted">מוסתר</span>' : '' )
				. '<span class="m-muted">' . esc_html( hakef_price_text( $p ) ) . '</span></a>'
				. '<span class="m-row__acts"><a class="m-btn" href="' . esc_url( $edit ) . '">עריכה</a>'
				. ( 'publish' === $p['status'] ? '<a class="m-link" href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">צפייה</a>' : '' ) . '</span></li>';
		}
		$html .= '</ul>';
	}
	return $html;
}

function hakef_m_product_form( $id ) {
	$p = $id ? hakef_product( $id ) : null;
	if ( $id && ! $p ) {
		return '<p class="m-notice m-notice--error">המוצר לא נמצא.</p>';
	}
	$p = $p ? $p : array( 'id' => 0, 'name' => '', 'cat' => '', 'cats' => array(), 'short' => '', 'desc' => array(), 'price_from' => null, 'price_unit' => '', 'lead' => 'days', 'featured' => false, 'thumb' => 0, 'img' => null, 'status' => 'draft', 'alt' => '', 'tags' => array() );
	$ai_on    = function_exists( 'hakef_ai_on' ) && hakef_ai_on();
	// מוצר חדש: "בחירה אוטומטית" (גוגל בוחרת לפי השם והתמונה, ואפשר לשנות לפני הפרסום)
	$cat_opts = ! $id && $ai_on ? '<option value="__auto__" selected>בחירה אוטומטית (לפי השם והתמונה)</option>' : '<option value="">בחירה…</option>';
	$more     = '';
	foreach ( hakef_cats() as $c ) {
		$cat_opts .= '<option value="' . esc_attr( $c['slug'] ) . '"' . selected( $p['cat'], $c['slug'], false ) . '>' . esc_html( $c['name'] ) . '</option>';
		$more     .= '<label class="m-check"' . ( $p['cat'] === $c['slug'] ? ' hidden' : '' ) . '><input type="checkbox" name="more[]" value="' . esc_attr( $c['slug'] ) . '"' . checked( $p['cat'] !== $c['slug'] && in_array( $c['slug'], $p['cats'], true ), true, false ) . '> ' . esc_html( $c['name'] ) . '</label>';
	}
	$lead = '';
	foreach ( hakef_lead_options() as $k => $l ) {
		$lead .= '<label class="m-check"><input type="radio" name="lead" value="' . esc_attr( $k ) . '"' . checked( $p['lead'], $k, false ) . '> ' . esc_html( $l ) . '</label>';
	}
	$has_img = $p['thumb'] || $p['img'];
	$html    = '<p><a class="m-back" href="' . esc_url( hakef_m_url( 'products' ) ) . '">→ לכל המוצרים</a></p>'
		. '<h1 class="m-h1">' . ( $id ? 'עריכת מוצר' : 'מוצר חדש' ) . '</h1>'
		. ( $id && 'publish' === $p['status'] ? '<p class="m-sub"><a class="text-link" href="' . esc_url( $p['url'] ) . '" target="_blank" rel="noopener">לצפייה במוצר באתר</a></p>' : '' )
		. hakef_m_form_open( 'product_save', $id, true )
		. hakef_m_field( 'title', 'שם המוצר', $p['name'], 'text', 'כמו שיופיע באתר, למשל: מגש פאים אישיים (24 יחידות)', 'required maxlength="120"' )
		. '<div class="m-field"><label class="m-label" for="m-cat">קטגוריה</label><select id="m-cat" name="cat" required data-main-cat>' . $cat_opts . '</select>'
			. '<input type="hidden" name="new_cat" value="" data-new-cat><p class="m-help m-newcat" data-new-cat-note hidden></p></div>'
		. '<fieldset class="m-field m-fieldset"><legend class="m-label">להציג גם ב־ <span class="m-muted">(לא חובה)</span></legend><div class="m-checks">' . $more . '</div></fieldset>'
		. hakef_m_photo_field( $has_img ? hakef_product_img( $p, '240px' ) : '', (bool) $p['thumb'], 'product' )
		. hakef_m_field( 'short', 'תיאור קצר', $p['short'], 'textarea-short', function_exists( 'hakef_ai_on' ) && hakef_ai_on() ? 'לא חובה. משאירים ריק, והתיאור נכתב לבד לפי השם והתמונה.' : 'משפט אחד שמופיע בכרטיס המוצר ובגוגל.', 'maxlength="220"' )
		. hakef_m_field( 'desc', 'תיאור מלא', implode( "\n", $p['desc'] ), 'textarea', 'כל פסקה בשורה נפרדת. לא חובה.' )
		. hakef_m_field( 'tags', 'תגיות', implode( ', ', $p['tags'] ), 'text', $ai_on ? 'מילה או שתיים לכל תגית, מופרדות בפסיק. לא חובה: במוצר חדש הן נבחרות לבד.' : 'מילה או שתיים לכל תגית, מופרדות בפסיק, למשל: שוקולד, יום הולדת. לא חובה.', 'maxlength="200" autocomplete="off"' )
		. hakef_m_ai_button( 'product', $id ? 'רוצים שגוגל תכתוב מחדש את התיאור והתגיות?' : 'אחרי השם והתמונה, הקטגוריה, התגיות והתיאור מתמלאים לבד. אפשר לשנות הכול לפני הפרסום.', ! $id )
		. '<div class="m-field m-price"><span class="m-label" id="m-price-l">מחיר התחלה <span class="m-muted">(לא חובה. בלי מחיר יופיע "לפי הצעת מחיר")</span></span>'
		. '<div class="m-price__row"><span>החל מ־</span><input id="m-price" name="price" type="number" inputmode="numeric" min="0" step="1" value="' . esc_attr( null === $p['price_from'] ? '' : $p['price_from'] ) . '" aria-labelledby="m-price-l"><span>₪</span>'
		. '<input name="unit" type="text" list="m-units" maxlength="30" placeholder="למשל: למגש" value="' . esc_attr( $p['price_unit'] ) . '" aria-label="יחידת מחיר"></div>'
		. '<datalist id="m-units"><option value="ליחידה"><option value="למגש"><option value="למארז"><option value="לעוגה"></datalist></div>'
		. '<fieldset class="m-field m-fieldset"><legend class="m-label">כמה זמן מראש מזמינים</legend><div class="m-checks">' . $lead . '</div></fieldset>'
		. '<label class="m-check m-field"><input type="checkbox" name="featured" value="1"' . checked( $p['featured'], true, false ) . '> להציג גם בהמלצות "עוד מוצרים" בעמודי מוצרים אחרים</label>'
		. '<div class="m-form__actions"><button class="btn btn--primary" type="submit" name="status" value="publish">פרסום באתר</button>'
		. '<button class="m-btn m-btn--big" type="submit" name="status" value="draft">' . ( $id && 'publish' === $p['status'] ? 'הסתרה מהאתר' : 'שמירה בלי לפרסם' ) . '</button></div></form>';
	if ( $id ) {
		$html .= '<div class="m-danger">' . hakef_m_action( 'product_delete', array( 'id' => $id ), 'מחיקת המוצר', 'm-link-danger', 'למחוק את המוצר "' . $p['name'] . '"? הוא יוסר מהאתר.' ) . '</div>';
	}
	return $html;
}

/* ------------------------------------------------------------------ שמירה ופעולות */
add_action( 'admin_post_nopriv_hakef_m', function () {
	wp_safe_redirect( hakef_m_url() );
	exit;
} );
add_action( 'admin_post_hakef_m', 'hakef_m_handle' );

function hakef_m_back( $tab, array $args = array() ) {
	wp_safe_redirect( hakef_m_url( $tab, $args ) );
	exit;
}

function hakef_m_post( $key, $type = 'text' ) {
	$v = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- נבדק ב־hakef_m_handle ומנוקה כאן
	if ( is_array( $v ) ) {
		return array_map( 'sanitize_text_field', $v );
	}
	return 'textarea' === $type ? sanitize_textarea_field( $v ) : sanitize_text_field( $v );
}

/** העלאת תמונה (או הסרה). מחזיר true, או false אם ההעלאה נכשלה */
function hakef_m_photo( $post_id, $alt ) {
	if ( ! empty( $_POST['photo_remove'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		delete_post_thumbnail( $post_id );
	}
	if ( empty( $_FILES['photo']['name'] ) || ! empty( $_FILES['photo']['error'] ) && UPLOAD_ERR_NO_FILE === (int) $_FILES['photo']['error'] ) {
		return true;
	}
	if ( ! current_user_can( 'upload_files' ) ) {
		return false;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	$aid = media_handle_upload( 'photo', $post_id, array( 'post_title' => $alt ), array(
		'test_form' => false,
		'mimes'     => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'heic' => 'image/heic' ),
	) );
	if ( is_wp_error( $aid ) ) {
		return false;
	}
	update_post_meta( $aid, '_wp_attachment_image_alt', $alt );
	set_post_thumbnail( $post_id, $aid );
	return true;
}

function hakef_m_handle() {
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'hakef_m' ) ) {
		hakef_m_back( 'home', array( 'done' => 'denied' ) );
	}
	$do = sanitize_key( hakef_m_post( 'do' ) );
	$id = (int) hakef_m_post( 'id' );

	/* תיאורים חדשים: עדכון המסומנים (עם גיבוי של הקודם), או ויתור על כולם */
	if ( 'desc_apply' === $do || 'desc_reject' === $do ) {
		if ( ! hakef_m_can( 'products' ) ) {
			hakef_m_back( 'products', array( 'done' => 'denied' ) );
		}
		if ( 'desc_reject' === $do ) {
			delete_option( 'hakef_desc_proposals' );
			hakef_m_back( 'products', array( 'done' => 'desc-dropped' ) );
		}
		$props = hakef_m_proposals();
		$apply = isset( $_POST['pa'] ) ? array_map( 'intval', array_keys( (array) wp_unslash( $_POST['pa'] ) ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$ps    = isset( $_POST['ps'] ) ? (array) wp_unslash( $_POST['ps'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$pd    = isset( $_POST['pd'] ) ? (array) wp_unslash( $_POST['pd'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( $apply as $pid ) {
			if ( ! isset( $props[ $pid ] ) ) {
				continue;
			}
			$short = trim( preg_replace( '/\s+/u', ' ', sanitize_textarea_field( isset( $ps[ $pid ] ) ? $ps[ $pid ] : $props[ $pid ]['short'] ) ) );
			$desc  = trim( sanitize_textarea_field( isset( $pd[ $pid ] ) ? $pd[ $pid ] : $props[ $pid ]['desc'] ) );
			if ( '' === $short ) {
				continue;
			}
			update_post_meta( $pid, '_hp_short_prev', get_post_meta( $pid, '_hp_short', true ) );   // גיבוי
			update_post_meta( $pid, '_hp_desc_prev', get_post_meta( $pid, '_hp_desc', true ) );
			update_post_meta( $pid, '_hp_short', mb_substr( $short, 0, 220 ) );
			update_post_meta( $pid, '_hp_desc', $desc );
			unset( $props[ $pid ] );
		}
		update_option( 'hakef_desc_proposals', $props, false );
		hakef_m_back( 'products', array( 'done' => 'desc-applied' ) );
	}

	/* מייל עדכון על מתכון: לכל הרשימה, או קודם אליי לבדיקה */
	if ( 'news_send' === $do || 'news_test' === $do ) {
		if ( ! hakef_m_can( 'list' ) || 'recipe' !== get_post_type( $id ) || ! function_exists( 'hakef_news_start' ) ) {
			hakef_m_back( 'recipes', array( 'done' => 'denied' ) );
		}
		$back = hakef_m_url( 'recipes', array( 'edit' => $id ) );
		if ( 'news_test' === $do ) {
			$ok = hakef_news_send_one( $id, wp_get_current_user()->user_email );
			wp_safe_redirect( add_query_arg( 'done', $ok ? 'news-test' : 'news-failed', $back ) . '#news' );
			exit;
		}
		$r = hakef_news_start( $id );
		wp_safe_redirect( add_query_arg( 'done', 'started' === $r ? 'news-started' : ( 'already' === $r ? 'news-already' : 'news-empty' ), $back ) . '#news' );
		exit;
	}

	/* מחיקת קטגוריה שנוספה מאזור הניהול, רק כשאין בה מוצרים */
	if ( 'cat_delete' === $do ) {
		$slug = hakef_m_post( 'slug' );
		if ( ! hakef_m_can( 'products' ) || hakef_products( $slug, array( 'publish', 'draft' ) ) ) {
			hakef_m_back( 'products', array( 'done' => 'denied' ) );
		}
		$extra = array_values( array_filter( (array) get_option( 'hakef_cats_extra', array() ), function ( $c ) use ( $slug ) { return isset( $c['slug'] ) && $c['slug'] !== $slug; } ) );
		update_option( 'hakef_cats_extra', $extra, false );
		hakef_m_back( 'products', array( 'done' => 'deleted' ) );
	}

	/* הרקע האחיד לתמונות */
	if ( 'photo_bg_save' === $do ) {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'hakef_photo_bg_options' ) ) {
			hakef_m_back( 'home', array( 'done' => 'denied' ) );
		}
		$c = hakef_m_post( 'photo_bg' );
		update_option( 'hakef_photo_bg', isset( hakef_photo_bg_options()[ $c ] ) ? $c : 'white', false );
		wp_safe_redirect( hakef_m_url( '', array( 'done' => 'bg-saved' ) ) . '#ai' );
		exit;
	}

	/* המפתח לכתיבה האוטומטית: נבדק מול גוגל לפני שנשמר */
	if ( 'ai_key_save' === $do ) {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'hakef_ai_check_key' ) ) {
			hakef_m_back( 'home', array( 'done' => 'denied' ) );
		}
		if ( hakef_m_post( 'remove' ) ) {
			delete_option( 'hakef_ai_key' );
			hakef_m_back( 'home', array( 'done' => 'ai-removed' ) );
		}
		// מפתחות חדשים של גוגל (מאז 5.2026) בפורמט לא מתועד: מורידים רק רווחים ומירכאות שנדבקו בהעתקה
		$key = preg_replace( '/[^\x21-\x7E]|["\']/', '', (string) hakef_m_post( 'ai_key' ) );
		$chk = strlen( $key ) >= 20 ? hakef_ai_check_key( $key ) : 'bad';
		if ( 'ok' === $chk ) {
			update_option( 'hakef_ai_key', $key, false );
		}
		wp_safe_redirect( hakef_m_url( '', array( 'done' => 'ok' === $chk ? 'ai-saved' : 'ai-' . $chk ) ) . '#ai' );
		exit;
	}

	/* וואטסאפ על הזמנה חדשה: שומרים רק אחרי שהודעת הבדיקה עברה */
	if ( 'wan_save' === $do || 'wan_test' === $do ) {
		if ( ! hakef_m_can( 'orders' ) || ! function_exists( 'hakef_wan_send' ) ) {
			hakef_m_back( 'orders', array( 'done' => 'denied' ) );
		}
		$go = function ( $done ) {
			wp_safe_redirect( hakef_m_url( 'orders', array( 'done' => $done ) ) . '#wa' );
			exit;
		};
		$err = function ( $r ) { return 'wan-e-' . strtolower( $r ); };
		delete_transient( 'hakef_wan_state' );
		if ( 'wan_test' === $do ) {
			$r = hakef_wan_send( "✅ בדיקה מהאתר hakef.com\nכך תיראה ההתראה: על כל הזמנה חדשה מהטופס באתר תגיע לכאן הודעה." );
			hakef_wan_log( 'ok' === $r, 'הודעת בדיקה' . ( 'ok' === $r ? '' : ' · ' . $r ) );
			$go( 'ok' === $r ? 'wan-test' : $err( $r ) );
		}
		if ( hakef_m_post( 'remove' ) ) {
			delete_option( 'hakef_wa_notify' );
			delete_option( 'hakef_wan_month' );
			$go( 'wan-removed' );
		}
		$old = hakef_wan_get();
		$o   = array(
			'api'   => hakef_wan_api_url( hakef_m_post( 'wan_api' ) ),
			'id'    => preg_replace( '/\D/', '', (string) hakef_m_post( 'wan_id' ) ),
			'token' => preg_replace( '/[^A-Za-z0-9_-]/', '', (string) hakef_m_post( 'wan_token' ) ),
			'to'    => hakef_wan_phone( hakef_m_post( 'wan_to' ) ),
			'from'  => '',
		);
		if ( '' === $o['token'] && $old['token'] && $o['id'] === $old['id'] ) {
			$o['token'] = $old['token'];   // הקוד השמור, אם לא הדביקו חדש
		}
		if ( ! $o['to'] ) {
			$go( 'wan-phone' );
		}
		if ( ! $o['api'] ) {
			$go( 'wan-url' );
		}
		if ( strlen( $o['id'] ) < 4 ) {
			$go( $err( 'bad-id' ) );
		}
		if ( strlen( $o['token'] ) < 10 ) {
			$go( $err( 'bad-token' ) );
		}
		$state = hakef_wan_state( $o, true );
		if ( 'authorized' !== $state && 'sleepMode' !== $state ) {
			$go( $err( $state ) );
		}
		$o['from'] = hakef_wan_wid( $o );
		if ( $o['from'] && $o['from'] === $o['to'] ) {
			$go( 'wan-same' );
		}
		$r = hakef_wan_send( "✅ מחובר! מעכשיו תגיע לכאן הודעה על כל הזמנה חדשה מהטופס באתר hakef.com.\nההודעות האלה אוטומטיות, ואין צורך לענות להן.", $o );
		if ( 'ok' !== $r ) {
			$go( $err( $r ) );
		}
		update_option( 'hakef_wa_notify', $o, false );
		update_option( 'hakef_wan_month', gmdate( 'Y-m' ), false );   // הודעת הבדיקה כבר "שמרה" את השיחה לחודש הזה
		delete_transient( 'hakef_wan_alerted' );
		hakef_wan_log( true, 'חיבור' );
		$go( 'wan-saved' );
	}

	/* מי מקבל מייל על הזמנה חדשה */
	if ( 'notify_save' === $do ) {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'hakef_order_admins' ) ) {
			hakef_m_back( 'orders', array( 'done' => 'denied' ) );
		}
		$admins = wp_list_pluck( hakef_order_admins(), 'ID' );
		$ids    = array_values( array_intersect( array_map( 'intval', (array) hakef_m_post( 'notify' ) ), array_map( 'intval', $admins ) ) );
		update_option( 'hakef_order_notify', $ids, false );
		$extra = array();
		foreach ( preg_split( '/[\s,;]+/', (string) hakef_m_post( 'notify_extra', 'textarea' ) ) as $em ) {
			$em = strtolower( sanitize_email( $em ) );
			if ( is_email( $em ) ) {
				$extra[] = $em;
			}
		}
		update_option( 'hakef_order_notify_extra', array_values( array_unique( array_slice( $extra, 0, 10 ) ) ), false );
		hakef_m_back( 'orders', array( 'done' => 'notify-saved' ) );
	}

	/* הזמנות */
	if ( 0 === strpos( $do, 'order_' ) ) {
		$view = sanitize_key( hakef_m_post( 'view' ) );
		$back = array( 'view' => $view ? $view : 'new' );
		if ( ! hakef_m_can( 'orders' ) ) {
			hakef_m_back( 'orders', $back + array( 'done' => 'denied' ) );
		}
		if ( 'hakef_order' !== get_post_type( $id ) ) {
			hakef_m_back( 'orders', $back + array( 'done' => 'missing' ) );
		}
		if ( 'order_status' === $do ) {
			$st = 'done' === hakef_m_post( 'status' ) ? 'done' : 'new';
			update_post_meta( $id, '_ho_status', $st );
			hakef_m_back( 'orders', $back + array( 'done' => 'order-' . $st ) );
		}
		if ( 'order_delete' === $do ) {
			wp_delete_post( $id, true );
			hakef_m_back( 'orders', $back + array( 'done' => 'order-gone' ) );
		}
	}

	/* תגובות */
	if ( 0 === strpos( $do, 'c_' ) ) {
		if ( ! hakef_m_can( 'comments' ) ) {
			hakef_m_back( 'comments', array( 'done' => 'denied' ) );
		}
		$c = get_comment( $id );
		if ( ! $c || 'recipe' !== get_post_type( $c->comment_post_ID ) ) {
			hakef_m_back( 'comments', array( 'done' => 'missing' ) );
		}
		switch ( $do ) {
			case 'c_approve':
				wp_set_comment_status( $id, 'approve' );
				hakef_m_back( 'comments', array( 'done' => 'approved' ) );
				break;
			case 'c_reply':
				$text = trim( hakef_m_post( 'text', 'textarea' ) );
				if ( '' === $text ) {
					hakef_m_back( 'comments' );
				}
				if ( '1' !== (string) $c->comment_approved ) {
					wp_set_comment_status( $id, 'approve' );
				}
				$u = wp_get_current_user();
				wp_insert_comment( array(
					'comment_post_ID'      => $c->comment_post_ID,
					'comment_parent'       => $c->comment_ID,
					'comment_content'      => $text,
					'user_id'              => $u->ID,
					'comment_author'       => $u->display_name,
					'comment_author_email' => $u->user_email,
					'comment_approved'     => 1,
					'comment_type'         => 'comment',
				) );
				hakef_m_back( 'comments', array( 'done' => 'replied' ) );
				break;
			case 'c_spam':
				wp_spam_comment( $id );
				hakef_m_back( 'comments', array( 'done' => 'spam' ) );
				break;
			case 'c_trash':
				wp_trash_comment( $id );
				hakef_m_back( 'comments', array( 'done' => 'trashed' ) );
				break;
		}
	}

	/* מתכונים */
	if ( 'recipe_save' === $do ) {
		if ( $id ? ( 'recipe' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) : ! current_user_can( 'edit_recipes' ) ) {
			hakef_m_back( 'recipes', array( 'done' => 'denied' ) );
		}
		$title = hakef_m_post( 'title' );
		if ( '' === $title ) {
			hakef_m_back( 'recipes', array( 'edit' => $id ? $id : 'new', 'done' => 'no-title' ) );
		}
		$status = 'publish' === hakef_m_post( 'status' ) && current_user_can( 'publish_recipes' ) ? 'publish' : 'draft';
		$args   = array( 'post_type' => 'recipe', 'post_title' => $title, 'post_status' => $status );
		if ( $id ) {
			$args['ID'] = $id;
			wp_update_post( $args );
		} else {
			$id = wp_insert_post( $args );
		}
		if ( ! $id || is_wp_error( $id ) ) {
			hakef_m_back( 'recipes', array( 'done' => 'missing' ) );
		}
		foreach ( hakef_recipe_fields() as $key => $def ) {
			update_post_meta( $id, '_hakef_' . $key, hakef_m_post( $key, 'text' === $def[2] ? 'text' : 'textarea' ) );
		}
		$photo_ok = hakef_m_photo( $id, $title );
		$ai       = function_exists( 'hakef_ai_fill_recipe' ) && hakef_ai_fill_recipe( $id ) ? array( 'ai' => 'recipe' ) : array();
		// "בפרסום" (מתכון שעוד לא פורסם): גם מוצר, וגם מייל לרשימה, לפי הסימונים
		if ( 'publish' === $status && hakef_m_post( 'publish_opts' ) ) {
			$res = array();
			if ( hakef_m_post( 'opt_product' ) && hakef_m_can( 'products' ) ) {
				list( $pid ) = hakef_m_recipe_to_product( $id, array( 'price' => hakef_m_post( 'opt_price' ), 'unit' => hakef_m_post( 'opt_unit' ) ) );
				if ( $pid ) {
					$res['prod'] = $pid;
				}
			} elseif ( hakef_m_can( 'products' ) && ! hakef_m_recipe_product( $id ) ) {
				update_post_meta( $id, '_hakef_no_product', '1' );   // בחרו לא להעלות כמוצר: לא שואלים שוב
			}
			if ( hakef_m_post( 'opt_news' ) && hakef_m_can( 'list' ) && function_exists( 'hakef_news_start' ) ) {
				$r = hakef_news_start( $id, 10 );
				if ( 'started' === $r ) {
					$res['news'] = hakef_news_state( $id )['total'];
				}
			}
			hakef_m_back( 'recipes', array( 'done' => $photo_ok ? 'published' : 'photo-error', 'view_id' => $id ) + $res + $ai );
		}
		if ( $photo_ok && 'publish' === $status && hakef_m_should_offer( $id ) ) {
			// מתכון שפורסם ועוד אין לו מוצר: לשאול אם להעלות אותו גם כמוצר
			hakef_m_back( 'recipes', array( 'offer' => $id, 'done' => 'published', 'view_id' => $id ) + $ai );
		}
		hakef_m_back( 'recipes', array( 'done' => $photo_ok ? ( 'publish' === $status ? 'published' : 'saved' ) : 'photo-error', 'view_id' => $id ) + $ai );
	}

	/* מתכון גם כמוצר: התשובה לשאלה */
	if ( 'recipe_product' === $do ) {
		if ( 'recipe' !== get_post_type( $id ) || ! hakef_m_can( 'products' ) ) {
			hakef_m_back( 'recipes', array( 'done' => 'denied' ) );
		}
		if ( 'yes' !== hakef_m_post( 'answer' ) ) {
			update_post_meta( $id, '_hakef_no_product', '1' );
			hakef_m_back( 'recipes', array( 'done' => 'recipe-only' ) );
		}
		$have = hakef_m_recipe_product( $id );
		if ( $have ) {
			hakef_m_back( 'products', array( 'edit' => $have ) );
		}
		$cat = hakef_m_post( 'cat' );
		if ( ! hakef_cat( $cat ) ) {
			hakef_m_back( 'recipes', array( 'offer' => $id, 'done' => 'no-cat' ) );
		}
		list( $pid, $done ) = hakef_m_recipe_to_product( $id, array(
			'cat'   => $cat,
			'price' => hakef_m_post( 'price' ),
			'unit'  => hakef_m_post( 'unit' ),
			'short' => hakef_m_post( 'short', 'textarea' ),
			'desc'  => hakef_m_post( 'desc', 'textarea' ),
			'tags'  => hakef_m_post( 'tags' ),
		) );
		if ( ! $pid ) {
			hakef_m_back( 'recipes', array( 'done' => 'missing' ) );
		}
		hakef_m_back( 'recipes', array( 'done' => 'product-made', 'view_id' => $pid ) + ( $done ? array( 'ai' => implode( '-', $done ) ) : array() ) );
	}
	if ( 'recipe_delete' === $do ) {
		if ( 'recipe' !== get_post_type( $id ) || ! current_user_can( 'delete_post', $id ) ) {
			hakef_m_back( 'recipes', array( 'done' => 'denied' ) );
		}
		wp_trash_post( $id );
		hakef_m_back( 'recipes', array( 'done' => 'deleted' ) );
	}

	/* מוצרים */
	if ( 'product_save' === $do || 'product_delete' === $do ) {
		if ( ! hakef_m_can( 'products' ) || ( $id && 'hakef_product' !== get_post_type( $id ) ) ) {
			hakef_m_back( 'products', array( 'done' => 'denied' ) );
		}
		if ( 'product_delete' === $do ) {
			$rid = (int) get_post_meta( $id, '_hp_recipe', true );
			if ( $rid && (int) get_post_meta( $rid, '_hakef_product', true ) === $id ) {
				// המוצר נמחק בכוונה: לא לשאול שוב על המתכון שלו
				delete_post_meta( $rid, '_hakef_product' );
				update_post_meta( $rid, '_hakef_no_product', '1' );
			}
			wp_trash_post( $id );
			hakef_m_back( 'products', array( 'done' => 'deleted' ) );
		}
		$title    = hakef_m_post( 'title' );
		$cat      = hakef_m_post( 'cat' );
		$edit     = array( 'edit' => $id ? $id : 'new' );
		$is_new   = ! $id;
		$auto_cat = false;
		if ( '' === $title ) {
			hakef_m_back( 'products', $edit + array( 'done' => 'no-title' ) );
		}
		$ai_on = function_exists( 'hakef_ai_on' ) && hakef_ai_on();
		if ( '__new__' === $cat ) {   // קטגוריה חדשה שהוצעה בטופס, ורחלי השאירה אותה
			$new_name = hakef_m_post( 'new_cat' );
			$cat      = '' !== $new_name && function_exists( 'hakef_cat_add' ) ? hakef_cat_add( $new_name, function_exists( 'hakef_ai_category' ) && ! hakef_cat_by_name( $new_name ) ? hakef_ai_category( $new_name, $title ) : array() ) : '';
		} elseif ( '__auto__' === $cat && $ai_on ) {   // "בחירה אוטומטית": בינתיים ניחוש לפי השם, ואחרי העלאת התמונה גוגל בוחרת
			$auto_cat = true;
			$cat      = hakef_m_guess_cat( $title );
			if ( ! $cat ) {
				$cats = hakef_cats();
				$cat  = hakef_cat( 'פטיפורים' ) ? 'פטיפורים' : $cats[0]['slug'];
			}
		}
		if ( ! hakef_cat( $cat ) ) {
			hakef_m_back( 'products', $edit + array( 'done' => 'no-cat' ) );
		}
		$status = 'publish' === hakef_m_post( 'status' ) ? 'publish' : 'draft';
		$args   = array( 'post_type' => 'hakef_product', 'post_title' => $title, 'post_status' => $status );
		if ( $id ) {
			$args['ID'] = $id;
			wp_update_post( $args );
		} else {
			$last               = get_posts( array( 'post_type' => 'hakef_product', 'post_status' => 'any', 'numberposts' => 1, 'orderby' => 'menu_order', 'order' => 'DESC' ) );
			$args['menu_order'] = $last ? (int) $last[0]->menu_order + 1 : 1;
			$id                 = wp_insert_post( $args );
		}
		if ( ! $id || is_wp_error( $id ) ) {
			hakef_m_back( 'products', array( 'done' => 'missing' ) );
		}
		$more  = array_values( array_filter( (array) hakef_m_post( 'more' ), function ( $s ) use ( $cat ) { return $s !== $cat && hakef_cat( $s ); } ) );
		$price = hakef_m_post( 'price' );
		$lead  = hakef_m_post( 'lead' );
		update_post_meta( $id, '_hp_cat', $cat );
		update_post_meta( $id, '_hp_more', implode( ',', $more ) );
		update_post_meta( $id, '_hp_short', preg_replace( '/\s+/u', ' ', hakef_m_post( 'short', 'textarea' ) ) );
		update_post_meta( $id, '_hp_desc', hakef_m_post( 'desc', 'textarea' ) );
		update_post_meta( $id, '_hp_price', '' === $price ? '' : absint( $price ) );
		update_post_meta( $id, '_hp_unit', mb_substr( hakef_m_post( 'unit' ), 0, 30 ) );
		update_post_meta( $id, '_hp_lead', isset( hakef_lead_options()[ $lead ] ) ? $lead : 'days' );
		update_post_meta( $id, '_hp_featured', hakef_m_post( 'featured' ) ? '1' : '' );
		update_post_meta( $id, '_hp_tags', implode( ', ', hakef_tags_parse( hakef_m_post( 'tags' ) ) ) );
		if ( ! get_post_meta( $id, '_hp_alt', true ) ) {
			update_post_meta( $id, '_hp_alt', $title );
		}
		$photo_ok = hakef_m_photo( $id, $title );
		$ai       = array();
		// מה שהשאירו ריק מתמלא לבד: תיאור (תמיד), תגיות (במוצר חדש), קטגוריה ("בחירה אוטומטית")
		$need_tags = $is_new && '' === (string) get_post_meta( $id, '_hp_tags', true );
		if ( '' === trim( (string) get_post_meta( $id, '_hp_short', true ) ) || $need_tags || $auto_cat ) {
			if ( function_exists( 'hakef_ai_fill_product' ) ) {
				$done = hakef_ai_fill_product( $id, '', hakef_m_offer_short( $title ), 20, array( 'tags' => $need_tags, 'cat' => $auto_cat ) );
				$ai   = $done && $ai_on ? array( 'ai' => implode( '-', $done ) ) : array();
			} elseif ( '' === trim( (string) get_post_meta( $id, '_hp_short', true ) ) ) {
				update_post_meta( $id, '_hp_short', hakef_m_offer_short( $title ) );
			}
		}
		hakef_m_back( 'products', array( 'done' => $photo_ok ? ( 'publish' === $status ? 'published' : 'saved' ) : 'photo-error', 'view_id' => $id ) + $ai );
	}
	hakef_m_back( 'home' );
}

/* ------------------------------------------------------------------ קישורים לאזור החדש ממקומות אחרים */

/* בממשק וורדפרס: הודעה קטנה עם קישור לאזור הפשוט */
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || 'dashboard' !== $screen->id || ! hakef_m_can( 'any' ) ) {
		return;
	}
	echo '<div class="notice notice-info"><p style="font-size:15px"><strong>יש אזור ניהול פשוט יותר:</strong> הזמנות, תגובות, מתכונים ומוצרים במקום אחד, גם מהטלפון. '
		. '<a class="button button-primary" href="' . esc_url( hakef_m_url() ) . '">לאזור הניהול</a></p></div>';
} );

/* במייל על תגובה חדשה: קישור לאישור באזור הניהול */
add_filter( 'comment_moderation_text', function ( $text, $comment_id ) {
	$c = get_comment( $comment_id );
	if ( $c && 'recipe' === get_post_type( $c->comment_post_ID ) ) {
		$text = "לאישור, לתשובה או למחיקה באזור הניהול:\n" . hakef_m_url( 'comments' ) . "\n\n" . $text;
	}
	return $text;
}, 10, 2 );
