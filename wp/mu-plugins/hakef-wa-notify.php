<?php
/**
 * Plugin Name: הכיף שבאפיה: וואטסאפ על הזמנה חדשה
 * Description: כשמגיעה הזמנה מהטופס באתר, נשלחת לרחלי הודעת וואטסאפ קצרה עם השם, הטלפון והבקשה. ההודעה יוצאת מהוואטסאפ של מספר אחר במשפחה (למשל של אלחנן), שמחובר פעם אחת לשירות GREEN-API (שירות לא רשמי, בתוכנית החינמית). מחברים באזור הניהול, בלשונית "הזמנות". המייל על הזמנה ממשיך להגיע תמיד, גם אם הוואטסאפ לא יצא.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const HAKEF_WAN_API     = 'https://api.greenapi.com';      // הכתובת הכללית. עדיף זו שמופיעה בכרטיס של ה־instance
const HAKEF_WAN_CONSOLE = 'https://console.green-api.com';

/** ההגדרה השמורה */
function hakef_wan_get() {
	$o = get_option( 'hakef_wa_notify', array() );
	$o = is_array( $o ) ? $o : array();
	$g = function ( $k ) use ( $o ) { return isset( $o[ $k ] ) ? (string) $o[ $k ] : ''; };
	return array(
		'api'   => $g( 'api' ) ? $g( 'api' ) : HAKEF_WAN_API,
		'id'    => $g( 'id' ),
		'token' => $g( 'token' ),
		'to'    => $g( 'to' ),     // מי מקבל (972...)
		'from'  => $g( 'from' ),   // המספר המחובר ששולח (972...)
	);
}

function hakef_wan_on() {
	$o = hakef_wan_get();
	return '' !== $o['id'] && '' !== $o['token'] && '' !== $o['to'];
}

/** 050-1234567 / +972 50... / 97250... => 972501234567. מחזיר '' אם זה לא נראה כמו מספר */
function hakef_wan_phone( $raw ) {
	$d = preg_replace( '/\D/', '', (string) $raw );
	if ( 0 === strpos( $d, '00' ) ) {
		$d = substr( $d, 2 );
	}
	if ( preg_match( '/^0(5\d{8})$/', $d, $m ) ) {
		$d = '972' . $m[1];
	}
	return preg_match( '/^\d{10,15}$/', $d ) ? $d : '';
}

/** 972501234567 => 050-1234567 (לתצוגה) */
function hakef_wan_local( $p ) {
	return preg_match( '/^972(5\d)(\d{7})$/', (string) $p, $m ) ? '0' . $m[1] . '-' . $m[2] : (string) $p;
}

/** apiUrl מהכרטיס: רק כתובת של GREEN-API, ב־https. ריק = הכתובת הכללית. מחזיר '' אם זו כתובת אחרת */
function hakef_wan_api_url( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return HAKEF_WAN_API;
	}
	if ( ! preg_match( '~^https?://~i', $raw ) ) {
		$raw = 'https://' . $raw;
	}
	$host = strtolower( (string) wp_parse_url( $raw, PHP_URL_HOST ) );
	return preg_match( '/(^|\.)(greenapi\.com|green-api\.com)$/', $host ) ? 'https://' . $host : '';
}

/** קריאה ל־API. מחזיר array( קוד HTTP (0 בתקלת רשת), JSON מפוענח, הגוף כטקסט ) */
function hakef_wan_call( $o, $method, $body = null ) {
	$url  = rtrim( $o['api'], '/' ) . '/waInstance' . rawurlencode( $o['id'] ) . '/' . $method . '/' . rawurlencode( $o['token'] );
	$args = array( 'timeout' => 15, 'redirection' => 0, 'user-agent' => 'hakef.com order notifications' );
	if ( null === $body ) {
		$r = wp_remote_get( $url, $args );
	} else {
		$args['headers'] = array( 'Content-Type' => 'application/json' );
		$args['body']    = wp_json_encode( $body );
		$r               = wp_remote_post( $url, $args );
	}
	if ( is_wp_error( $r ) ) {
		return array( 0, null, '' );
	}
	$raw = (string) wp_remote_retrieve_body( $r );
	return array( (int) wp_remote_retrieve_response_code( $r ), json_decode( $raw, true ), $raw );
}

/**
 * מה השתבש, במילה אחת:
 * bad-token (401), bad-id (403 או instance שנמחק), expired (פג תוקף), not-linked (הטלפון לא מחובר),
 * quota (נגמרה המכסה החודשית של התוכנית החינמית: 3 שיחות בחודש), fail (תקלה זמנית)
 */
function hakef_wan_error( $res ) {
	list( $code, , $raw ) = $res;
	$t = strtolower( $raw );
	if ( 401 === $code ) return 'bad-token';
	if ( 403 === $code || false !== strpos( $t, 'deleted' ) ) return 'bad-id';
	if ( 466 === $code ) return 'quota';
	if ( false !== strpos( $t, 'expired' ) ) return 'expired';
	if ( 400 === $code && ( false !== strpos( $t, 'not authorized' ) || false !== strpos( $t, 'notauthorized' ) ) ) return 'not-linked';
	return 'fail';
}

/** שולח הודעה. מחזיר 'ok' או את סוג התקלה (hakef_wan_error) */
function hakef_wan_send( $text, $o = null ) {
	$o = null === $o ? hakef_wan_get() : $o;
	if ( '' === $o['id'] || '' === $o['token'] || '' === $o['to'] ) {
		return 'bad-token';
	}
	$res = hakef_wan_call( $o, 'sendMessage', array( 'chatId' => $o['to'] . '@c.us', 'message' => $text ) );
	if ( 200 === $res[0] && ! empty( $res[1]['idMessage'] ) ) {
		return 'ok';
	}
	return hakef_wan_error( $res );
}

/** מצב החיבור: authorized, notAuthorized, sleepMode (הטלפון כבוי), blocked, suspended, starting, או סוג תקלה */
function hakef_wan_state( $o = null, $fresh = false ) {
	$o = null === $o ? hakef_wan_get() : $o;
	if ( ! $fresh && false !== ( $s = get_transient( 'hakef_wan_state' ) ) ) {
		return $s;
	}
	$res = hakef_wan_call( $o, 'getStateInstance' );
	$s   = ( 200 === $res[0] && ! empty( $res[1]['stateInstance'] ) ) ? (string) $res[1]['stateInstance'] : hakef_wan_error( $res );
	set_transient( 'hakef_wan_state', $s, 6 * HOUR_IN_SECONDS );
	return $s;
}

/** המספר שמחובר (ששולח את ההודעות), או '' */
function hakef_wan_wid( $o ) {
	$res = hakef_wan_call( $o, 'getSettings' );
	return ( 200 === $res[0] && ! empty( $res[1]['wid'] ) ) ? preg_replace( '/\D/', '', strtok( (string) $res[1]['wid'], '@' ) ) : '';
}

/** הסבר קצר בעברית לכל מצב או תקלה (לאזור הניהול ולמייל ההתראה) */
function hakef_wan_explain( $s ) {
	$m = array(
		'authorized'   => '',
		'sleepMode'    => 'הטלפון ששולח את ההודעות כבוי או בלי אינטרנט. כשהוא נדלק, ההודעות שחיכו נשלחות (עד 24 שעות).',
		'starting'     => 'השירות עולה כרגע. זה לוקח עד 5 דקות.',
		'notAuthorized'=> 'הטלפון ששולח את ההודעות התנתק מהשירות. צריך לסרוק שוב את הקוד: נכנסים ל־console.green-api.com, ובטלפון השולח: וואטסאפ, "מכשירים מקושרים", "קישור מכשיר".',
		'not-linked'   => 'הטלפון ששולח את ההודעות התנתק מהשירות. צריך לסרוק שוב את הקוד: נכנסים ל־console.green-api.com, ובטלפון השולח: וואטסאפ, "מכשירים מקושרים", "קישור מכשיר".',
		'blocked'      => 'וואטסאפ חסם את המספר ששולח את ההודעות. כדאי לנתק כאן ולחבר מספר אחר.',
		'suspended'    => 'וואטסאפ הגביל זמנית את המספר ששולח את ההודעות.',
		'yellowCard'   => 'וואטסאפ הגביל זמנית את המספר ששולח את ההודעות.',
		'bad-token'    => 'השירות לא קיבל את הקוד (apiTokenInstance). כדאי להעתיק אותו שוב מהכרטיס ב־console.green-api.com.',
		'bad-id'       => 'השירות לא מצא את ה־instance. כדאי להעתיק שוב את idInstance ואת apiUrl מהכרטיס ב־console.green-api.com.',
		'expired'      => 'תוקף ה־instance בשירות פג. נכנסים ל־console.green-api.com ומחדשים אותו.',
		'quota'        => 'נגמרה המכסה של התוכנית החינמית לחודש הזה (3 שיחות בחודש). זה קורה אם גם אנשים אחרים כתבו החודש למספר המחובר. המכסה מתחדשת ב־1 לחודש. ההזמנות ממשיכות להגיע במייל.',
		'fail'         => 'השירות לא ענה כרגע. ננסה שוב.',
	);
	$m = array_change_key_case( $m );   // גם כשהקוד מגיע באותיות קטנות (מכתובת העמוד)
	$k = strtolower( (string) $s );
	return isset( $m[ $k ] ) ? $m[ $k ] : 'מצב לא מוכר: ' . $s;
}

/** לרישום: מה קרה בשליחות האחרונות (בלי תוכן ההזמנה) */
function hakef_wan_log( $ok, $what ) {
	$log = (array) get_option( 'hakef_wa_notify_log', array() );
	array_unshift( $log, array( 't' => current_time( 'mysql' ), 'ok' => (bool) $ok, 'w' => (string) $what ) );
	update_option( 'hakef_wa_notify_log', array_slice( $log, 0, 8 ), false );
}

/** מייל למי שמקבל את מיילי ההזמנות, כשהוואטסאפ מפסיק לעבוד. לכל היותר פעם ב־3 ימים */
function hakef_wan_alert( $s ) {
	if ( get_transient( 'hakef_wan_alerted' ) || ! function_exists( 'hakef_order_recipients' ) ) {
		return;
	}
	set_transient( 'hakef_wan_alerted', 1, 3 * DAY_IN_SECONDS );
	$link = function_exists( 'hakef_m_url' ) ? hakef_m_url( 'orders' ) . '#wa' : home_url( '/' );
	$html = '<div dir="rtl" style="font-family:Arial,sans-serif;font-size:16px;line-height:1.6;color:#2a1a1f">'
		. '<h2 style="margin:0 0 12px">הוואטסאפ על הזמנות חדשות לא עובד כרגע</h2>'
		. '<p>' . esc_html( hakef_wan_explain( $s ) ) . '</p>'
		. '<p>אין מה לדאוג: כל הזמנה ממשיכה להגיע במייל, ונשמרת באזור הניהול.</p>'
		. '<p><a href="' . esc_url( $link ) . '" style="color:#7a1f3d;font-weight:700">לבדיקה ולחיבור מחדש באזור הניהול</a></p></div>';
	foreach ( hakef_order_recipients() as $to ) {
		wp_mail( $to, 'הוואטסאפ על הזמנות לא עובד כרגע', $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}

/** הטקסט על הזמנה: קצר, ובסוף קישור לאזור הניהול */
function hakef_wan_order_text( $order_id ) {
	$o = function_exists( 'hakef_order' ) ? hakef_order( $order_id ) : null;
	if ( ! $o ) {
		return '';
	}
	$msg = trim( preg_replace( "/\n{3,}/", "\n\n", $o['message'] ) );
	if ( mb_strlen( $msg ) > 600 ) {
		$msg = mb_substr( $msg, 0, 600 ) . '…';
	}
	$lines = array( '🍰 *הזמנה חדשה מהאתר hakef.com*', '', 'שם: ' . $o['name'] );
	if ( $o['phone'] ) {
		$lines[] = 'טלפון: ' . $o['phone'];
		$digits  = preg_replace( '/\D/', '', $o['phone'] );
		if ( strlen( $digits ) >= 9 ) {
			$lines[] = 'וואטסאפ ללקוח: https://wa.me/' . preg_replace( '/^0/', '972', $digits );
		}
	}
	if ( $o['email'] ) {
		$lines[] = 'מייל: ' . $o['email'];
	}
	if ( $msg ) {
		$lines[] = '';
		$lines[] = $msg;
	}
	if ( function_exists( 'hakef_m_url' ) ) {
		$lines[] = '';
		$lines[] = 'כל ההזמנות: ' . rawurldecode( hakef_m_url( 'orders' ) );
	}
	return implode( "\n", $lines );
}

/** הזמנה חדשה: שולחים מיד. בתקלה זמנית, ניסיון נוסף בעוד כמה דקות (עד 3 ניסיונות) */
function hakef_wan_notify_order( $order_id, $try = 1 ) {
	if ( ! hakef_wan_on() || get_post_meta( $order_id, '_ho_wa_sent', true ) ) {
		return;
	}
	$text = hakef_wan_order_text( $order_id );
	if ( '' === $text ) {
		return;
	}
	$r = hakef_wan_send( $text );
	if ( 'ok' === $r ) {
		update_post_meta( $order_id, '_ho_wa_sent', time() );
		hakef_wan_log( true, 'הזמנה #' . (int) $order_id );
		return;
	}
	hakef_wan_log( false, 'הזמנה #' . (int) $order_id . ' · ' . ( 'fail' === $r ? 'ניסיון ' . (int) $try : $r ) );
	if ( in_array( $r, array( 'fail', 'not-linked' ), true ) && $try < 3 ) {
		wp_schedule_single_event( time() + 4 * MINUTE_IN_SECONDS * $try, 'hakef_wan_retry', array( (int) $order_id, $try + 1 ) );
		return;
	}
	delete_transient( 'hakef_wan_state' );
	hakef_wan_alert( $r );
}
add_action( 'hakef_order_created', 'hakef_wan_notify_order', 10, 1 );
add_action( 'hakef_wan_retry', 'hakef_wan_notify_order', 10, 2 );

/*
 * בדיקה יומית: האם החיבור עדיין עובד (ואם לא, מייל). וב־1 לכל חודש, הודעה קצרה לרחלי:
 * בתוכנית החינמית אפשר לתקשר עם 3 שיחות בחודש, אז ההודעה הראשונה בחודש "שומרת" את השיחה איתה,
 * לפני שאנשים אחרים שכותבים למספר המחובר ממלאים את המכסה. היא גם מראה שההתראות עדיין עובדות.
 */
add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'hakef_wan_daily' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 02:10 UTC' ), 'daily', 'hakef_wan_daily' );
	}
} );
add_action( 'hakef_wan_daily', function () {
	if ( ! hakef_wan_on() ) {
		return;
	}
	$month = gmdate( 'Y-m' );
	if ( get_option( 'hakef_wan_month' ) !== $month ) {
		$r = hakef_wan_send( "✅ הודעה חודשית אוטומטית מהאתר hakef.com: ההתראות על הזמנות חדשות פעילות.\nאין צורך לענות." );
		hakef_wan_log( 'ok' === $r, 'הודעה חודשית' . ( 'ok' === $r ? '' : ' · ' . $r ) );
		if ( 'ok' === $r ) {
			update_option( 'hakef_wan_month', $month, false );
			delete_transient( 'hakef_wan_alerted' );
		}
	}
	$s = hakef_wan_state( null, true );
	if ( ! in_array( $s, array( 'authorized', 'starting', 'sleepMode', 'fail' ), true ) ) {
		hakef_wan_alert( $s );
	}
} );
