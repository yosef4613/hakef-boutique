<?php
/**
 * Plugin Name: הכיף שבאפיה: בקשת הצעת מחיר במייל
 * Description: הבקשה מהאתר נשלחת ישירות למייל של העסק, כחלופה לוואטסאפ (למי שאין לו וואטסאפ, או שהוא חסום אצלו). כל בקשה נשמרת גם כהזמנה (hakef_order), שרואים ומטפלים בה באזור הניהול (/ניהול/). הזמנות נמחקות אוטומטית אחרי שנתיים.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/* תיבת העסק: מקבלת את ההזמנות אם אף מנהל לא סומן לקבל מייל */
const HAKEF_REQUEST_TO = 'r0509153197@gmail.com';

/** המנהלים באתר */
function hakef_order_admins() {
	return get_users( array( 'role' => 'administrator', 'orderby' => 'display_name' ) );
}

/** מי מקבל מייל על הזמנה חדשה: המנהלים שסומנו באזור הניהול (ברירת מחדל: כל המנהלים) */
function hakef_order_recipients() {
	$sel    = get_option( 'hakef_order_notify', null ); // null: עוד לא נבחר, כל המנהלים
	$emails = array();
	foreach ( hakef_order_admins() as $u ) {
		if ( is_email( $u->user_email ) && ( ! is_array( $sel ) || in_array( (int) $u->ID, array_map( 'intval', $sel ), true ) ) ) {
			$emails[] = strtolower( $u->user_email );
		}
	}
	if ( ! $emails ) {
		$emails[] = HAKEF_REQUEST_TO;
	}
	$emails = array_merge( $emails, hakef_order_extra_emails() );
	return array_values( array_unique( (array) apply_filters( 'hakef_request_to', $emails ) ) );
}

/** כתובות נוספות שמקבלות מייל על הזמנה חדשה, בלי להיות מנהלים באתר */
function hakef_order_extra_emails() {
	$x = get_option( 'hakef_order_notify_extra', array() );
	return array_values( array_filter( array_map( 'strtolower', is_array( $x ) ? $x : array() ), 'is_email' ) );
}

/** המייל על הזמנה: נבנה מההזמנה השמורה ונשלח בנפרד לכל נמען. מחזיר true אם לפחות מייל אחד יצא */
function hakef_order_mail( $order_id, $to_list = null ) {
	$o = hakef_order( $order_id );
	if ( ! $o ) {
		return false;
	}
	$digits = preg_replace( '/\D/', '', $o['phone'] );
	$tel    = preg_replace( '/[^\d+]/', '', $o['phone'] );
	$wa     = preg_replace( '/^0/', '972', $digits );
	$e      = static function ( $s ) { return esc_html( $s ); };
	$html   = '<div dir="rtl" style="font-family:Arial,sans-serif;font-size:16px;line-height:1.6;color:#2a1a1f">'
		. '<h2 style="margin:0 0 12px">הזמנה חדשה באתר</h2>'
		. '<p style="margin:0 0 4px"><b>שם:</b> ' . $e( $o['name'] ) . '</p>'
		. ( $o['phone'] ? '<p style="margin:0 0 4px"><b>טלפון:</b> <a href="tel:' . esc_attr( $tel ) . '" style="color:#7a1f3d;font-weight:700">' . $e( $o['phone'] ) . '</a>'
			. ' · <a href="https://wa.me/' . esc_attr( $wa ) . '" style="color:#1a7f37">לפתוח וואטסאפ עם הלקוח</a></p>' : '' )
		. ( $o['email'] ? '<p style="margin:0 0 4px"><b>מייל:</b> <a href="mailto:' . esc_attr( $o['email'] ) . '" style="color:#7a1f3d;font-weight:700">' . $e( $o['email'] ) . '</a> · אפשר להשיב ישר למייל הזה</p>' : '' )
		. '<div style="margin-top:14px;padding:14px 16px;background:#fbf3f5;border-radius:10px;white-space:pre-wrap">' . $e( $o['message'] ) . '</div>'
		. ( $o['page'] ? '<p style="margin-top:12px;color:#777;font-size:13px">נשלח מהעמוד: ' . $e( urldecode( $o['page'] ) ) . '</p>' : '' )
		. '<p style="margin-top:12px;color:#777;font-size:13px">הלקוח בחר לשלוח במייל ולא בוואטסאפ, כדאי לחזור אליו ' . ( $o['phone'] ? 'בטלפון' : 'במייל' ) . '.</p>'
		. ( function_exists( 'hakef_m_url' ) ? '<p style="margin-top:16px"><a href="' . esc_url( hakef_m_url( 'orders' ) ) . '" style="color:#7a1f3d;font-weight:700">לכל ההזמנות באזור הניהול</a></p>' : '' )
		. '</div>';
	$ok = false;
	// מייל נפרד לכל נמען (בלי לחשוף את הכתובות אחד לשני)
	foreach ( null === $to_list ? hakef_order_recipients() : (array) $to_list as $to ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $o['email'] ) {
			$headers[] = 'Reply-To: ' . $o['email'];   // "השב" במייל עונה ישר ללקוח
		}
		$ok = wp_mail( $to, 'הזמנה חדשה באתר: ' . $o['name'], $html, $headers ) || $ok;
	}
	return $ok;
}

/* ------------------------------------------------------------------ ההזמנות (לא ציבוריות) */
add_action( 'init', function () {
	register_post_type( 'hakef_order', array(
		'labels'          => array(
			'name'          => 'הזמנות מהאתר',
			'singular_name' => 'הזמנה',
			'menu_name'     => 'הזמנות מהאתר',
			'all_items'     => 'הזמנות מהאתר',
			'not_found'     => 'עדיין אין הזמנות',
		),
		'public'          => false,
		'show_ui'         => true,
		'show_in_menu'    => true,
		'show_in_rest'    => false,
		'menu_position'   => 3,
		'menu_icon'       => 'dashicons-clipboard',
		'supports'        => array( 'title' ),
		'rewrite'         => false,
		'query_var'       => false,
		'capability_type' => 'post',
		'map_meta_cap'    => true,
		'capabilities'    => array( 'create_posts' => 'do_not_allow' ), // נוצרות רק מהטופס באתר
	) );
} );

/** הזמנה כמערך פשוט */
function hakef_order( $post ) {
	$post = get_post( $post );
	if ( ! $post || 'hakef_order' !== $post->post_type ) {
		return null;
	}
	$m = function ( $k ) use ( $post ) { return (string) get_post_meta( $post->ID, '_ho_' . $k, true ); };
	return array(
		'id'      => $post->ID,
		'date'    => $post->post_date,
		'name'    => $m( 'name' ),
		'phone'   => $m( 'phone' ),
		'email'   => $m( 'email' ),
		'message' => $m( 'message' ),
		'page'    => $m( 'page' ),
		'status'  => 'done' === $m( 'status' ) ? 'done' : 'new',
	);
}

function hakef_orders_count( $status = 'new' ) {
	$q = new WP_Query( array(
		'post_type'      => 'hakef_order',
		'post_status'    => 'private',
		'posts_per_page' => 1,
		'fields'         => 'ids',
		'meta_key'       => '_ho_status', // phpcs:ignore WordPress.DB.SlowDBQuery
		'meta_value'     => $status,      // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
	return (int) $q->found_posts;
}

/* מחיקה אוטומטית של הזמנות בנות יותר משנתיים (כמו שכתוב במדיניות הפרטיות) */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'hakef_orders_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'hakef_orders_cleanup' );
	}
} );
add_action( 'hakef_orders_cleanup', function () {
	$old = get_posts( array(
		'post_type'   => 'hakef_order',
		'post_status' => 'any',
		'numberposts' => 100,
		'fields'      => 'ids',
		'date_query'  => array( array( 'before' => '2 years ago' ) ),
	) );
	foreach ( $old as $id ) {
		wp_delete_post( $id, true );
	}
} );

/* ------------------------------------------------------------------ קבלת הבקשה מהטופס */
add_action( 'rest_api_init', function () {
	register_rest_route( 'hakef/v1', '/request', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'hakef_request_handle',
	) );
} );

function hakef_request_handle( WP_REST_Request $r ) {
	/* רק מהאתר עצמו */
	$from = $r->get_header( 'origin' ) ?: $r->get_header( 'referer' );
	$host = $from ? (string) wp_parse_url( $from, PHP_URL_HOST ) : '';
	if ( $host !== '' && ! preg_match( '/(^|\.)hakef\.com$/i', $host ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'origin' ), 403 );

	$p = $r->get_json_params();
	if ( ! is_array( $p ) ) $p = array();
	/* מלכודות לרובוטים: שדה נסתר, ושליחה מהירה מדי. הרובוט מקבל "הצלחה" ולא נשלח כלום */
	if ( ! empty( $p['website'] ) ) return array( 'ok' => true );
	if ( isset( $p['t'] ) && (int) $p['t'] < 3000 ) return array( 'ok' => true );

	$name  = mb_substr( sanitize_text_field( (string) ( $p['name'] ?? '' ) ), 0, 120 );
	$phone = mb_substr( sanitize_text_field( (string) ( $p['phone'] ?? '' ) ), 0, 40 );
	$email = strtolower( sanitize_email( (string) ( $p['email'] ?? '' ) ) );
	$email = is_email( $email ) ? mb_substr( $email, 0, 120 ) : '';
	$msg   = mb_substr( sanitize_textarea_field( (string) ( $p['message'] ?? '' ) ), 0, 4000 );
	$page  = esc_url_raw( (string) ( $p['page'] ?? '' ) );
	$digits = preg_replace( '/\D/', '', $phone );
	// צריך שם, ודרך לחזור ללקוח: טלפון או מייל
	if ( mb_strlen( $name ) < 2 || ( strlen( $digits ) < 9 && ! $email ) ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'missing' ), 422 );
	if ( preg_match_all( '~https?://|www\.~i', $msg . ' ' . $name ) > 2 ) return array( 'ok' => true );

	/* עד 5 בקשות ב־10 דקות מאותה כתובת */
	$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$key = 'hakef_req_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 5 ) return new WP_REST_Response( array( 'ok' => false, 'error' => 'rate' ), 429 );
	set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );

	/* שמירה כהזמנה, כדי שתופיע באזור הניהול גם אם המייל לא הגיע */
	$order_id = wp_insert_post( array(
		'post_type'   => 'hakef_order',
		'post_status' => 'private',
		'post_title'  => $name . ' · ' . ( $phone ? $phone : $email ),
	) );
	if ( $order_id && ! is_wp_error( $order_id ) ) {
		foreach ( array( 'name' => $name, 'phone' => $phone, 'email' => $email, 'message' => $msg, 'page' => $page, 'status' => 'new' ) as $k => $v ) {
			update_post_meta( $order_id, '_ho_' . $k, $v );
		}
	} else {
		$order_id = 0;
	}

	$ok = $order_id ? hakef_order_mail( $order_id ) : false;
	if ( $order_id ) {
		do_action( 'hakef_order_created', $order_id );   // למשל: הודעת וואטסאפ לעסק (hakef-wa-notify.php)
	}
	// גם אם המייל לא יצא, הבקשה שמורה באזור הניהול
	return ( $ok || $order_id ) ? array( 'ok' => true ) : new WP_REST_Response( array( 'ok' => false, 'error' => 'mail' ), 502 );
}
