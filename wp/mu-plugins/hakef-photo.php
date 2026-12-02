<?php
/**
 * Plugin Name: הכיף שבאפיה: שיפור תמונות ורקע אחיד
 * Description: באזור הניהול, ליד התמונה: "שיפור אור וצבע" (חינמי, בלי בינה מלאכותית, הקינוח לא משתנה),
 *              ו"רקע אחיד" (עריכת תמונה של גוגל, דורש מפתח עם תשלום). התוצאה מוצגת לפני/אחרי, ונשמרת רק אם בוחרים בה.
 */

defined( 'ABSPATH' ) || exit;

const HAKEF_PHOTO_MODELS = array( 'gemini-3.1-flash-image', 'gemini-3.1-flash-image-preview', 'gemini-2.5-flash-image' );

/** הרקע האחיד שנבחר בהגדרות */
function hakef_photo_bg_choice() {
	$c = get_option( 'hakef_photo_bg', 'white' );   // לבן: כמו העוגות שכבר נערכו באתר
	return in_array( $c, array( 'light', 'dark', 'white' ), true ) ? $c : 'white';
}

function hakef_photo_bg_options() {
	return array(
		'white' => 'לבן נקי (כמו העוגות שכבר באתר)',
		'light' => 'קרם בהיר וחמים',
		'dark'  => 'כהה וחמים, בגווני האתר',
	);
}

/** כמה עריכות רקע נעשו החודש (כדי לעקוב אחרי העלות) */
function hakef_photo_bg_count( $add = 0 ) {
	$all = (array) get_option( 'hakef_photo_bg_count', array() );
	$m   = current_time( 'Y-m' );
	if ( $add ) {
		$all[ $m ] = ( isset( $all[ $m ] ) ? (int) $all[ $m ] : 0 ) + $add;
		update_option( 'hakef_photo_bg_count', array_slice( $all, -12, null, true ), false );
	}
	return isset( $all[ $m ] ) ? (int) $all[ $m ] : 0;
}

/** טעינת תמונה ל־GD, מוקטנת עד $max פיקסלים בצלע הארוכה */
function hakef_photo_load( $path, $max = 1600 ) {
	if ( ! $path || ! is_readable( $path ) || filesize( $path ) > 15 * MB_IN_BYTES ) {
		return null;
	}
	$im = @imagecreatefromstring( file_get_contents( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	if ( ! $im ) {
		return null;
	}
	if ( ! imageistruecolor( $im ) ) {
		imagepalettetotruecolor( $im );
	}
	$w = imagesx( $im );
	$h = imagesy( $im );
	$k = $max / max( $w, $h );
	if ( $k < 1 ) {
		$small = imagescale( $im, (int) round( $w * $k ), (int) round( $h * $k ), IMG_BICUBIC );
		imagedestroy( $im );
		$im = $small;
	}
	return $im;
}

/** חיתוך ממורכז ליחס מסוים (4:5 למוצר, 4:3 למתכון) */
function hakef_photo_crop( $im, $rw, $rh ) {
	$w  = imagesx( $im );
	$h  = imagesy( $im );
	$tw = min( $w, (int) floor( $h * $rw / $rh ) );
	$th = (int) floor( $tw * $rh / $rw );
	if ( abs( $tw - $w ) < 4 && abs( $th - $h ) < 4 ) {
		return $im;
	}
	$out = imagecrop( $im, array( 'x' => (int) ( ( $w - $tw ) / 2 ), 'y' => (int) ( ( $h - $th ) / 2 ), 'width' => $tw, 'height' => $th ) );
	imagedestroy( $im );
	return $out;
}

function hakef_photo_jpeg( $im ) {
	ob_start();
	imagejpeg( $im, null, 88 );
	$bin = ob_get_clean();
	return array( 'src' => 'data:image/jpeg;base64,' . base64_encode( $bin ), 'w' => imagesx( $im ), 'h' => imagesy( $im ) );
}

/**
 * שיפור בלי בינה מלאכותית: איזון לבן עדין, טווח אור מלא, צבעים קצת חיים יותר וחדות עדינה.
 * פעולה על כל התמונה כמו שהיא, ולכן הקינוח עצמו לא משתנה.
 */
function hakef_photo_enhance( $path ) {
	$im = hakef_photo_load( $path );
	if ( ! $im ) {
		return new WP_Error( 'load', 'לא הצלחנו לפתוח את התמונה. נסו קובץ JPG.' );
	}
	$w    = imagesx( $im );
	$h    = imagesy( $im );
	$step = max( 1, (int) ( max( $w, $h ) / 320 ) );
	$sum  = array( 0, 0, 0 );
	$n    = 0;
	for ( $y = 0; $y < $h; $y += $step ) {
		for ( $x = 0; $x < $w; $x += $step ) {
			$c       = imagecolorat( $im, $x, $y );
			$sum[0] += ( $c >> 16 ) & 255;
			$sum[1] += ( $c >> 8 ) & 255;
			$sum[2] += $c & 255;
			$n++;
		}
	}
	$mean = array_map( function ( $s ) use ( $n ) { return max( 1, $s / $n ); }, $sum );
	$avg  = array_sum( $mean ) / 3;
	$k    = array_map( function ( $m ) use ( $avg ) { return max( 0.85, min( 1.2, 1 + 0.5 * ( $avg / $m - 1 ) ) ); }, $mean );   // איזון לבן בחצי כוח
	// היסטוגרמה אחרי האיזון, וחיתוך 0.7% מכל קצה
	$hist = array( array_fill( 0, 256, 0 ), array_fill( 0, 256, 0 ), array_fill( 0, 256, 0 ) );
	for ( $y = 0; $y < $h; $y += $step ) {
		for ( $x = 0; $x < $w; $x += $step ) {
			$c = imagecolorat( $im, $x, $y );
			$hist[0][ min( 255, (int) ( ( ( $c >> 16 ) & 255 ) * $k[0] ) ) ]++;
			$hist[1][ min( 255, (int) ( ( ( $c >> 8 ) & 255 ) * $k[1] ) ) ]++;
			$hist[2][ min( 255, (int) ( ( $c & 255 ) * $k[2] ) ) ]++;
		}
	}
	$cut = $n * 0.007;
	$lut = array();
	for ( $ch = 0; $ch < 3; $ch++ ) {
		$lo  = 0;
		$acc = 0;
		while ( $lo < 254 && ( $acc += $hist[ $ch ][ $lo ] ) <= $cut ) {
			$lo++;
		}
		$hi  = 255;
		$acc = 0;
		while ( $hi > 1 && ( $acc += $hist[ $ch ][ $hi ] ) <= $cut ) {
			$hi--;
		}
		if ( $hi - $lo < 60 ) {   // תמונה מאוד אחידה: לא מותחים
			$lo = 0;
			$hi = 255;
		}
		for ( $v = 0; $v < 256; $v++ ) {
			$lut[ $ch ][ $v ] = max( 0, min( 255, ( ( $v * $k[ $ch ] - $lo ) * 255 / ( $hi - $lo ) ) * 1.03 ) );
		}
	}
	$sat = 1.12;
	for ( $y = 0; $y < $h; $y++ ) {
		for ( $x = 0; $x < $w; $x++ ) {
			$c  = imagecolorat( $im, $x, $y );
			$r  = $lut[0][ ( $c >> 16 ) & 255 ];
			$g  = $lut[1][ ( $c >> 8 ) & 255 ];
			$b  = $lut[2][ $c & 255 ];
			$gr = 0.299 * $r + 0.587 * $g + 0.114 * $b;
			$r  = (int) max( 0, min( 255, $gr + ( $r - $gr ) * $sat ) );
			$g  = (int) max( 0, min( 255, $gr + ( $g - $gr ) * $sat ) );
			$b  = (int) max( 0, min( 255, $gr + ( $b - $gr ) * $sat ) );
			imagesetpixel( $im, $x, $y, ( $r << 16 ) | ( $g << 8 ) | $b );
		}
	}
	imageconvolution( $im, array( array( -1, -1, -1 ), array( -1, 24, -1 ), array( -1, -1, -1 ) ), 16, 0 );   // חדות עדינה
	$out = hakef_photo_jpeg( $im );
	imagedestroy( $im );
	return $out;
}

/** רקע אחיד: עריכת תמונה של גוגל. מחזיר תמונה, או WP_Error (עם 'billing' כשאין תשלום בחשבון) */
function hakef_photo_background( $path, $ratio = '4:5' ) {
	if ( ! function_exists( 'hakef_ai_on' ) || ! hakef_ai_on() ) {
		return new WP_Error( 'no_key', 'הכתיבה האוטומטית לא מחוברת (צריך מפתח גוגל).' );
	}
	$img = hakef_ai_image( $path );
	if ( ! $img ) {
		return new WP_Error( 'load', 'לא הצלחנו לפתוח את התמונה. נסו קובץ JPG.' );
	}
	$bgs = array(
		'light' => 'a clean, plain, uniform soft warm-cream studio backdrop and matching surface',
		'dark'  => 'a clean, plain, uniform dark warm plum-brown studio backdrop and matching surface, elegant and moody',
		'white' => 'a clean, plain, uniform bright white studio backdrop and surface',
	);
	$prompt = 'Edit this product photo of desserts for a bakery catalog. '
		. 'Keep the desserts exactly as they are: same shapes, layers, colors, toppings, decorations, glasses, plates and the same number of pieces. '
		. 'Do not invent, remove or redesign anything on the desserts. '
		. 'Replace only the background and the surface with ' . $bgs[ hakef_photo_bg_choice() ] . ', with a gentle natural shadow under the desserts. '
		. 'Keep the camera angle. The desserts should fill most of the frame, centered, with only a little space around them. Even, soft daylight lighting. It must look like a real photograph. '
		. 'Keep any existing photographer credit as it is. Do not add any text, logos or watermarks. '
		. 'Do not add any people. The image must not show any woman, women, or girls over age 6, or any part of them.';
	$parts = array( array( 'text' => $prompt ), array( 'inline_data' => array( 'mime_type' => $img['mime'], 'data' => $img['data'] ) ) );
	$err   = new WP_Error( 'failed', 'לא התקבלה תמונה' );
	$start = microtime( true );
	foreach ( HAKEF_PHOTO_MODELS as $model ) {
		foreach ( array( true, false ) as $with_ratio ) {   // אם הדגם לא מכיר את הגדרת היחס, מנסים בלעדיה
			$left = 100 - ( microtime( true ) - $start );
			if ( $left < 10 ) {
				break 2;
			}
			$cfg = array( 'responseModalities' => array( 'IMAGE' ) );
			if ( $with_ratio ) {
				$cfg['imageConfig'] = array( 'aspectRatio' => $ratio );
			}
			$res = wp_remote_post( HAKEF_AI_API . $model . ':generateContent', array(
				'timeout' => min( 75, (int) $left ),
				'headers' => array( 'Content-Type' => 'application/json', 'x-goog-api-key' => hakef_ai_key() ),
				'body'    => wp_json_encode( array( 'contents' => array( array( 'parts' => $parts ) ), 'generationConfig' => $cfg ) ),
			) );
			if ( is_wp_error( $res ) ) {
				$err = new WP_Error( 'net', $res->get_error_message() );
				break;
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			$data = json_decode( wp_remote_retrieve_body( $res ), true );
			$msg  = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : '';
			if ( 200 === $code ) {
				foreach ( isset( $data['candidates'][0]['content']['parts'] ) ? $data['candidates'][0]['content']['parts'] : array() as $part ) {
					$inline = isset( $part['inlineData'] ) ? $part['inlineData'] : ( isset( $part['inline_data'] ) ? $part['inline_data'] : null );
					if ( $inline && ! empty( $inline['data'] ) ) {
						$im = @imagecreatefromstring( base64_decode( $inline['data'] ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
						if ( $im ) {
							list( $rw, $rh ) = array_map( 'intval', explode( ':', $ratio ) );
							$im  = hakef_photo_crop( $im, $rw, $rh );
							$out = hakef_photo_jpeg( $im );
							imagedestroy( $im );
							hakef_photo_bg_count( 1 );
							if ( function_exists( 'hakef_ai_log' ) ) {
								hakef_ai_log( true, 'רקע אחיד לתמונה' );
							}
							return $out;
						}
					}
				}
				$err = new WP_Error( 'no_image', $model . ': לא חזרה תמונה' );
				break;
			}
			if ( 400 === $code && $with_ratio && preg_match( '/imageConfig|aspect/i', $msg ) ) {
				continue;   // ננסה שוב בלי הגדרת היחס
			}
			if ( 429 === $code && preg_match( '/quota|billing|plan/i', $msg ) ) {
				$err = new WP_Error( 'billing', $model . ': ' . $msg );
				break;   // אולי דגם אחר כן כלול, ממשיכים לבא
			}
			$err = new WP_Error( 'http_' . $code, $model . ': ' . ( $msg ? $msg : 'HTTP ' . $code ) );
			break;
		}
	}
	if ( function_exists( 'hakef_ai_log' ) ) {
		hakef_ai_log( false, 'רקע אחיד: ' . $err->get_error_message() );
	}
	return $err;
}

/* ------------------------------------------------------------------ הכפתורים בטופס (אזור הניהול) */
add_action( 'wp_ajax_hakef_photo_tool', function () {
	if ( ! check_ajax_referer( 'hakef_photo', '_wpnonce', false ) ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'פג תוקף הדף. רעננו ונסו שוב.' ) );
	}
	$kind = isset( $_POST['kind'] ) && 'recipe' === $_POST['kind'] ? 'recipe' : 'product';
	$tool = isset( $_POST['tool'] ) && 'bg' === $_POST['tool'] ? 'bg' : 'enhance';
	if ( ! function_exists( 'hakef_m_can' ) || ! hakef_m_can( 'recipe' === $kind ? 'recipes' : 'products' ) ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'אין הרשאה.' ) );
	}
	$lk = 'hakef_photo_n_' . get_current_user_id();
	$n  = (int) get_transient( $lk );
	if ( $n >= 30 ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'הרבה בקשות בבת אחת. נסו שוב בעוד כמה דקות.' ) );
	}
	set_transient( $lk, $n + 1, HOUR_IN_SECONDS );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 150 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	$id   = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	$path = '';
	if ( ! empty( $_FILES['photo']['tmp_name'] ) && is_uploaded_file( $_FILES['photo']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = $_FILES['photo']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	} elseif ( $id && in_array( get_post_type( $id ), array( 'recipe', 'hakef_product' ), true ) && current_user_can( 'edit_post', $id ) ) {
		$aid  = (int) get_post_thumbnail_id( $id );
		$path = $aid ? get_attached_file( $aid ) : ( function_exists( 'hakef_ai_post_image_path' ) ? hakef_ai_post_image_path( $id ) : '' );
	}
	if ( ! $path ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'קודם בוחרים תמונה.' ) );
	}
	if ( 'enhance' === $tool ) {
		$out = hakef_photo_enhance( $path );
	} else {
		$out = hakef_photo_background( $path, 'recipe' === $kind ? '4:3' : '4:5' );
	}
	if ( is_wp_error( $out ) ) {
		$code = $out->get_error_code();
		$msg  = 'billing' === $code ? 'רקע אחיד עובד רק אחרי הפעלת תשלום בחשבון גוגל (ב־AI Studio, בחלק Billing). השיפור הרגיל עובד גם בלי זה.'
			: ( in_array( $code, array( 'load', 'no_key' ), true ) ? $out->get_error_message() : 'לא הצליח כרגע. נסו שוב בעוד רגע.' );
		wp_send_json( array( 'ok' => false, 'msg' => $msg ) );
	}
	wp_send_json( array( 'ok' => true ) + $out );
} );
