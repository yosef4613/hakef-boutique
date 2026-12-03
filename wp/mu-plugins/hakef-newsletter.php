<?php
/**
 * Plugin Name: הכיף שבאפיה: מייל עדכון על מתכון חדש
 * Description: אחרי פרסום מתכון, לחיצה אחת באזור הניהול שולחת מייל מעוצב עם המתכון לכל מי שנרשם לרשימת התפוצה ואישר במייל.
 *              שליחה במנות קטנות (כדי לא לעבור את מגבלות השרת), בלי כפילויות, עם קישור הסרה אישי לכל נמען.
 *              לפי חוק התקשורת: "פרסומת" בתחילת הכותרת, פרטי השולח, ודרך פשוטה להסרה.
 */

defined( 'ABSPATH' ) || exit;

const HAKEF_NEWS_BATCH = 20;   // כמה מיילים בכל מנה (מנה כל דקה)

/** מצב השליחה של מתכון: none / sending / sent */
function hakef_news_state( $rid ) {
	$s = get_post_meta( $rid, '_hakef_news', true );
	return is_array( $s ) ? $s + array( 'status' => 'none', 'total' => 0, 'sent' => 0, 'failed' => 0 ) : array( 'status' => 'none', 'total' => 0, 'sent' => 0, 'failed' => 0 );
}

/** הנרשמים הפעילים (אישרו במייל ולא הוסרו) */
function hakef_news_active_ids() {
	return get_posts( array(
		'post_type'   => 'hakef_sub',
		'post_status' => 'publish',
		'numberposts' => -1,
		'fields'      => 'ids',
		'meta_query'  => array( array( 'key' => '_hs_status', 'value' => 'active' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );
}

/** תמונת המתכון כ־JPG למייל (WebP לא מוצג בכל תוכנות המייל). נשמרת פעם אחת בתיקיית ההעלאות */
function hakef_news_image_url( $rid ) {
	$aid = (int) get_post_thumbnail_id( $rid );
	if ( ! $aid ) {
		return home_url( '/assets/img/recipe-cover-1200.jpg' );
	}
	$up   = wp_get_upload_dir();
	$dir  = trailingslashit( $up['basedir'] ) . 'hakef-mail';
	$file = $dir . '/recipe-' . $rid . '-' . $aid . '.jpg';
	if ( ! file_exists( $file ) ) {
		$src = get_attached_file( $aid );
		$im  = $src && is_readable( $src ) ? @imagecreatefromstring( file_get_contents( $src ) ) : false; // phpcs:ignore
		if ( ! $im ) {
			return wp_get_attachment_image_url( $aid, 'large' );
		}
		$w = imagesx( $im );
		$h = imagesy( $im );
		if ( $w > 1000 ) {
			$small = imagescale( $im, 1000, (int) round( $h * 1000 / $w ), IMG_BICUBIC );
			imagedestroy( $im );
			$im = $small;
		}
		wp_mkdir_p( $dir );
		imagejpeg( $im, $file, 82 );
		imagedestroy( $im );
	}
	return trailingslashit( $up['baseurl'] ) . 'hakef-mail/' . basename( $file );
}

function hakef_news_subject( $rid ) {
	return 'פרסומת | מתכון חדש: ' . get_the_title( $rid );
}

/** המייל עצמו. $sub_id: הנמען (לשם ולקישור ההסרה). בלי נמען: מייל בדיקה */
function hakef_news_html( $rid, $sub_id = 0 ) {
	$title   = get_the_title( $rid );
	$url     = get_permalink( $rid );
	$summary = function_exists( 'hakef_summary' ) ? hakef_summary( $rid ) : '';
	$m       = function_exists( 'hakef_recipe_meta' ) ? hakef_recipe_meta( $rid ) : array( 'time' => '', 'yield' => '' );
	$name    = $sub_id ? get_post_meta( $sub_id, '_hs_name', true ) : '';
	$unsub   = $sub_id && function_exists( 'hakef_sub_unsub_url' ) ? hakef_sub_unsub_url( $sub_id ) : home_url( '/' );
	$prod    = function_exists( 'hakef_m_recipe_product' ) ? hakef_m_recipe_product( $rid ) : 0;
	$prod    = $prod && 'publish' === get_post_status( $prod ) ? $prod : 0;
	$font    = "font-family:Arial,'Segoe UI',sans-serif;";
	$facts   = array_filter( array( $m['time'] ? 'זמן הכנה: ' . $m['time'] : '', $m['yield'] ? 'כמות: ' . $m['yield'] : '' ) );
	$phone   = defined( 'HAKEF_SITE' ) ? HAKEF_SITE['phone'] : '050-915-3197';
	return '<!doctype html><html lang="he" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
		. '<body style="margin:0;padding:0;background:#f6eee9;">'
		. '<div style="display:none;max-height:0;overflow:hidden;">' . esc_html( mb_substr( $summary, 0, 120 ) ) . '</div>'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6eee9;"><tr><td align="center" style="padding:24px 12px;">'
		. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:14px;">'
		. '<tr><td style="background:#1c110c;border-radius:14px 14px 0 0;padding:22px;text-align:center;">'
		. '<img src="' . esc_url( home_url( '/assets/img/logo-light-200.png' ) ) . '" width="120" alt="הכיף שבאפיה" style="display:inline-block;border:0;"></td></tr>'
		. '<tr><td dir="rtl" style="padding:26px 30px 6px;text-align:right;' . $font . 'color:#3a2a22;font-size:16px;line-height:1.75;">'
		. ( $name ? '<p style="margin:0 0 10px;">שלום ' . esc_html( $name ) . ',</p>' : '' )
		. '<p style="margin:0 0 6px;font-size:14px;font-weight:700;color:#b4505f;">מתכון חדש מהמטבח שלנו</p>'
		. '<h1 style="margin:0 0 16px;font-size:26px;line-height:1.3;color:#1c110c;' . $font . '">' . esc_html( $title ) . '</h1></td></tr>'
		. '<tr><td style="padding:0 30px;"><a href="' . esc_url( $url ) . '"><img src="' . esc_url( hakef_news_image_url( $rid ) ) . '" width="500" alt="' . esc_attr( $title ) . '" style="display:block;width:100%;max-width:500px;height:auto;border:0;border-radius:12px;"></a></td></tr>'
		. '<tr><td dir="rtl" style="padding:18px 30px 8px;text-align:right;' . $font . 'color:#3a2a22;font-size:16px;line-height:1.75;">'
		. '<p style="margin:0 0 12px;">' . esc_html( $summary ) . '</p>'
		. ( $facts ? '<p style="margin:0 0 16px;font-size:14px;color:#7a665c;">' . esc_html( implode( ' · ', $facts ) ) . '</p>' : '' )
		. '<p style="margin:6px 0 22px;"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#ea7686;color:#2b1209;font-weight:700;text-decoration:none;padding:13px 28px;border-radius:999px;' . $font . 'font-size:17px;">למתכון המלא ←</a></p>'
		. ( $prod ? '<p style="margin:0 0 18px;font-size:15px;">אין זמן לאפות? <a href="' . esc_url( get_permalink( $prod ) ) . '" style="color:#b4505f;font-weight:700;">אפשר להזמין את זה מוכן</a></p>' : '' )
		. '</td></tr>'
		. '<tr><td dir="rtl" style="padding:16px 30px 22px;border-top:1px solid #efe4de;text-align:right;' . $font . 'font-size:13px;line-height:1.8;color:#8a776d;">'
		. 'קיבלתם את המייל כי נרשמתם באתר לעדכונים על מתכונים חדשים. '
		. '<a href="' . esc_url( $unsub ) . '" style="color:#b4505f;">להסרה מהרשימה</a>, או השיבו למייל הזה עם המילה "הסרה".<br>'
		. 'הכיף שבאפיה · קייטרינג קינוחים בוטיק · ירושלים והסביבה · ' . esc_html( $phone ) . ' · <a href="' . esc_url( home_url( '/' ) ) . '" style="color:#b4505f;">hakef.com</a></td></tr>'
		. '</table></td></tr></table></body></html>';
}

function hakef_news_send_one( $rid, $email, $sub_id = 0 ) {
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	$reply   = defined( 'HAKEF_REQUEST_TO' ) ? HAKEF_REQUEST_TO : get_option( 'admin_email' );
	if ( $reply ) {
		$headers[] = 'Reply-To: ' . $reply;
	}
	if ( $sub_id && function_exists( 'hakef_sub_unsub_url' ) ) {
		$headers[] = 'List-Unsubscribe: <' . hakef_sub_unsub_url( $sub_id ) . '>';
	}
	return wp_mail( $email, hakef_news_subject( $rid ), hakef_news_html( $rid, $sub_id ), $headers );
}

/** התחלת שליחה לכל הרשימה. מחזיר 'started', 'already', 'empty' או 'not-published' */
function hakef_news_start( $rid, $first = HAKEF_NEWS_BATCH ) {
	if ( 'recipe' !== get_post_type( $rid ) || 'publish' !== get_post_status( $rid ) ) {
		return 'not-published';
	}
	$st = hakef_news_state( $rid );
	if ( 'none' !== $st['status'] ) {
		return 'already';   // לא שולחים פעמיים את אותו מתכון
	}
	$ids = hakef_news_active_ids();
	if ( ! $ids ) {
		return 'empty';
	}
	update_post_meta( $rid, '_hakef_news', array( 'status' => 'sending', 'total' => count( $ids ), 'sent' => 0, 'failed' => 0, 'started' => current_time( 'mysql' ), 'by' => get_current_user_id() ) );
	update_post_meta( $rid, '_hakef_news_queue', $ids );
	hakef_news_batch( $rid, $first );   // המנה הראשונה מיד
	return 'started';
}

/** מנה אחת. אם נשארו נמענים, המנה הבאה בעוד דקה */
function hakef_news_batch( $rid, $size = HAKEF_NEWS_BATCH ) {
	$queue = (array) get_post_meta( $rid, '_hakef_news_queue', true );
	$st    = hakef_news_state( $rid );
	if ( 'sending' !== $st['status'] ) {
		return;
	}
	$now = array_splice( $queue, 0, max( 1, (int) $size ) );
	update_post_meta( $rid, '_hakef_news_queue', $queue );   // קודם מסמנים, כדי שמנה כפולה לא תשלח שוב
	foreach ( $now as $sid ) {
		if ( 'active' !== get_post_meta( $sid, '_hs_status', true ) ) {
			continue;   // הוסר בינתיים
		}
		$ok = hakef_news_send_one( $rid, get_the_title( $sid ), $sid );
		$st[ $ok ? 'sent' : 'failed' ]++;
	}
	if ( ! $queue ) {
		$st['status']   = 'sent';
		$st['finished'] = current_time( 'mysql' );
		delete_post_meta( $rid, '_hakef_news_queue' );
	} elseif ( ! wp_next_scheduled( 'hakef_news_batch', array( (int) $rid ) ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'hakef_news_batch', array( (int) $rid ) );
		spawn_cron();   // רוב עמודי האתר סטטיים, אז מעירים את התזמון של וורדפרס
	}
	update_post_meta( $rid, '_hakef_news', $st );
}
add_action( 'hakef_news_batch', 'hakef_news_batch' );

/* קישור קצר להרשמה (לסטטוס בוואטסאפ ולהודעות): hakef.com/join מוביל לתיבת ההרשמה בעמוד המתכונים */
add_action( 'parse_request', function () {
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( 'join' === strtolower( $path ) ) {
		wp_safe_redirect( get_post_type_archive_link( 'recipe' ) . '#news', 302 );
		exit;
	}
}, 0 );
