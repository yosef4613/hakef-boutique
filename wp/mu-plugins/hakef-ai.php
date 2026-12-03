<?php
/**
 * Plugin Name: הכיף שבאפיה: כתיבת תיאורים אוטומטית
 * Description: כותב תיאור קצר ומלא למוצר ותקציר למתכון, לפי השם, התמונה והמצרכים, עם Gemini של גוגל.
 *              המפתח נשמר בהגדרות (אזור הניהול ← דף הבית), לא בקוד. בלי מפתח הכול עובד כמו קודם.
 */

defined( 'ABSPATH' ) || exit;

/* דגמים לפי הסדר: המהיר קודם. השם הכללי ("latest") נשאר תקף גם כשגוגל מחליפה דגמים. */
const HAKEF_AI_MODELS = array( 'gemini-3.5-flash-lite', 'gemini-flash-lite-latest', 'gemini-3.5-flash' );
const HAKEF_AI_API    = 'https://generativelanguage.googleapis.com/v1beta/models/';

function hakef_ai_key() {
	if ( defined( 'HAKEF_AI_KEY' ) && HAKEF_AI_KEY ) {
		return (string) HAKEF_AI_KEY;
	}
	return (string) get_option( 'hakef_ai_key', '' );
}

function hakef_ai_on() {
	return '' !== hakef_ai_key();
}

/** יומן קצר (בלי המפתח ובלי תוכן): מתי נכתב, ואם נכשל אז למה. מוצג בהגדרות. */
function hakef_ai_log( $ok, $what ) {
	$log   = (array) get_option( 'hakef_ai_log', array() );
	array_unshift( $log, array( 't' => current_time( 'mysql' ), 'ok' => (bool) $ok, 'w' => mb_substr( (string) $what, 0, 120 ) ) );
	update_option( 'hakef_ai_log', array_slice( $log, 0, 8 ), false );
}

/** בדיקת מפתח: האם גוגל מקבלת אותו. מחזיר 'ok', 'bad' או 'unreach' */
function hakef_ai_check_key( $key ) {
	$res = wp_remote_get( HAKEF_AI_API . '?pageSize=1', array( 'timeout' => 15, 'headers' => array( 'x-goog-api-key' => $key ) ) );
	if ( is_wp_error( $res ) ) {
		return 'unreach';
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 === $code ) {
		return 'ok';
	}
	return in_array( $code, array( 400, 401, 403 ), true ) ? 'bad' : 'unreach';
}

/**
 * שליחה לגוגל. $schema: שדות התשובה (כולם טקסט). מחזיר מערך שדות, או WP_Error.
 * עוברים לדגם הבא כשדגם עמוס או הוצא משימוש. $budget: כמה שניות מותר לחכות בסך הכול.
 */
function hakef_ai_call( $prompt, array $fields, $image = null, $budget = 25 ) {
	$key = hakef_ai_key();
	if ( '' === $key ) {
		return new WP_Error( 'no_key', 'אין מפתח' );
	}
	$props = array();
	$names = array();
	foreach ( $fields as $k => $f ) {   // רשימת שמות (טקסט), או שם => 'STRING' / 'ARRAY' (רשימת טקסטים)
		$name           = is_int( $k ) ? $f : $k;
		$type           = is_int( $k ) ? 'STRING' : $f;
		$props[ $name ] = 'ARRAY' === $type ? array( 'type' => 'ARRAY', 'items' => array( 'type' => 'STRING' ) ) : array( 'type' => 'STRING' );
		$names[]        = $name;
	}
	$fields = $names;
	$parts = array( array( 'text' => $prompt ) );
	if ( $image ) {
		$parts[] = array( 'inline_data' => array( 'mime_type' => $image['mime'], 'data' => $image['data'] ) );
	}
	$body = wp_json_encode( array(
		'contents'         => array( array( 'parts' => $parts ) ),
		'generationConfig' => array(
			'responseMimeType' => 'application/json',
			'responseSchema'   => array( 'type' => 'OBJECT', 'properties' => $props, 'required' => $fields ),
			'temperature'      => 0.6,
		),
	), JSON_UNESCAPED_UNICODE );
	$start = microtime( true );
	$err   = new WP_Error( 'failed', 'לא התקבלה תשובה' );
	foreach ( HAKEF_AI_MODELS as $model ) {
		$left = $budget - ( microtime( true ) - $start );
		if ( $left < 4 ) {
			break;
		}
		$res = wp_remote_post( HAKEF_AI_API . $model . ':generateContent', array(
			'timeout' => min( 20, (int) $left ),
			'headers' => array( 'Content-Type' => 'application/json', 'x-goog-api-key' => $key ),
			'body'    => $body,
		) );
		if ( is_wp_error( $res ) ) {
			$err = new WP_Error( 'net', $res->get_error_message() );
			continue;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 === $code ) {
			$text = isset( $data['candidates'][0]['content']['parts'][0]['text'] ) ? $data['candidates'][0]['content']['parts'][0]['text'] : '';
			$out  = json_decode( $text, true );
			if ( is_array( $out ) ) {
				return $out;
			}
			$err = new WP_Error( 'parse', 'תשובה לא תקינה מ־' . $model );
			continue;
		}
		$msg = isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
		$err = new WP_Error( 'http_' . $code, $model . ': ' . $msg );
		if ( in_array( $code, array( 400, 401, 403 ), true ) && false === stripos( $msg, 'model' ) ) {
			break;   // בעיה במפתח או בבקשה: אין טעם לנסות דגם אחר
		}
	}
	return $err;
}

/** תמונה לשליחה: מוקטנת ל־1024 פיקסלים (מהיר וזול יותר), מקודדת. $path: קובץ בשרת */
function hakef_ai_image( $path ) {
	if ( ! $path || ! is_readable( $path ) ) {
		return null;
	}
	$mime = wp_get_image_mime( $path );
	if ( ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		return null;
	}
	if ( ! function_exists( 'wp_tempnam' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';   // בריצה ברקע (cron) זה לא נטען
	}
	$ed = wp_get_image_editor( $path );
	if ( ! is_wp_error( $ed ) ) {
		$size = $ed->get_size();
		if ( max( $size['width'], $size['height'] ) > 1024 ) {
			$ed->resize( 1024, 1024, false );
		}
		$tmp   = wp_tempnam( 'hakef-ai' ) . '.jpg';
		$saved = $ed->save( $tmp, 'image/jpeg' );   // באתר זה עשוי לצאת WebP (המרה אוטומטית), ולכן לוקחים את הסוג מהתוצאה
		if ( ! is_wp_error( $saved ) && is_readable( $saved['path'] ) ) {
			$data = base64_encode( file_get_contents( $saved['path'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			wp_delete_file( $saved['path'] );
			wp_delete_file( preg_replace( '/\.jpg$/', '', $tmp ) );
			return array( 'mime' => ! empty( $saved['mime-type'] ) ? $saved['mime-type'] : 'image/jpeg', 'data' => $data );
		}
		wp_delete_file( preg_replace( '/\.jpg$/', '', $tmp ) );
	}
	if ( filesize( $path ) > 4 * MB_IN_BYTES ) {
		return null;
	}
	return array( 'mime' => $mime, 'data' => base64_encode( file_get_contents( $path ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/** הקובץ של התמונה של פוסט: תמונה שהועלתה, או (במוצרים מהאתר הקודם) התמונה הסטטית */
function hakef_ai_post_image_path( $post_id ) {
	$aid = (int) get_post_thumbnail_id( $post_id );
	if ( $aid ) {
		$file = get_attached_file( $aid );
		$mid  = image_get_intermediate_size( $aid, 'large' );
		if ( $mid && ! empty( $mid['path'] ) ) {
			$up   = wp_get_upload_dir();
			$file = trailingslashit( $up['basedir'] ) . $mid['path'];
		}
		return $file && is_readable( $file ) ? $file : get_attached_file( $aid );
	}
	$img = json_decode( (string) get_post_meta( $post_id, '_hp_img', true ), true );
	if ( is_array( $img ) && ! empty( $img['key'] ) && ! empty( $img['ws'] ) ) {
		$ws = array_map( 'intval', (array) $img['ws'] );
		sort( $ws );
		$pick = $ws[0];
		foreach ( $ws as $w ) {
			if ( $w <= 1024 ) {
				$pick = $w;
			}
		}
		return ABSPATH . 'assets/img/' . $img['key'] . '-' . $pick . '.webp';
	}
	return '';
}

/* ------------------------------------------------------------------ ההנחיות */
function hakef_ai_rules() {
	return "את/ה כותב/ת טקסטים לאתר של \"הכיף שבאפיה\", קייטרינג קינוחים בוטיק בירושלים: ברים של קינוחים, פטיפורים, עוגות ומארזים לאירועים.\n"
		. "סגנון: עברית טבעית, חמה ומכובדת, משפטים קצרים וברורים. פונים ללקוחות ברבים (לכם, שלכם). "
		. "בלי סופרלטיבים מוגזמים (מושלם, מדהים, הכי), בלי סימני קריאה, בלי אימוג'י, בלי מילים באנגלית, בלי מירכאות סביב השם. מספרים כותבים בספרות. "
		. "לא פותחים ב\"הכיף שבאפיה מציעים\" ולא חוזרים על שם העסק: העמוד כבר שלו.\n"
		. "עובדות: כותבים רק על מה שרואים בתמונה או שכתוב בשם ובמצרכים. אסור להמציא מחיר, כשרות, כמויות, אלרגנים, מצרכים או טעמים שלא מופיעים. "
		. "אם לא בטוחים במשהו, לא מזכירים אותו. אם בתמונה יש אנשים, מתעלמים מהם ומתארים רק את הקינוח.\n";
}

/** ניקוי התשובה: בלי תגיות, אימוג'י וסימני קריאה, ועד אורך מסוים (חיתוך בסוף מילה) */
function hakef_ai_clean( $s, $max ) {
	$s = wp_strip_all_tags( (string) $s );
	$s = preg_replace( '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}]/u', '', $s );
	$s = str_replace( '!', '.', $s );
	$s = preg_replace( '/\s+/u', ' ', $s );
	$s = preg_replace( '/^[\s"\'״׳]+|[\s"\'״׳]+$/u', '', $s );   // מירכאות בהתחלה ובסוף (trim רגיל חותך אותיות בעברית)
	if ( mb_strlen( $s ) > $max ) {
		$cut = mb_substr( $s, 0, $max );
		$dot = mb_strrpos( $cut, '.' );
		$s   = $dot && $dot > $max * 0.6 ? mb_substr( $cut, 0, $dot + 1 ) : rtrim( mb_substr( $cut, 0, (int) mb_strrpos( $cut, ' ' ) ), ' ,;:-' ) . '…';
	}
	return $s;
}

/**
 * מוצר: תיאור קצר ומלא, תגיות, והצעה לקטגוריה.
 * מחזיר array( short, desc, tags[], cat (מזהה קיים או ריק), new_cat (שם לקטגוריה חדשה או ריק), more[] ) או WP_Error
 */
function hakef_ai_product( $name, $image_path = '', $ingredients = '', $cat_name = '', $budget = 25 ) {
	$p = hakef_ai_rules() . "\nזה מוצר להזמנה באתר. שם המוצר: " . $name . "\n";
	if ( $cat_name ) {
		$p .= 'הקטגוריה שנבחרה באתר: ' . $cat_name . "\n";
	}
	if ( $ingredients ) {
		$p .= 'המצרכים (מהמתכון שלנו): ' . $ingredients . "\n";
	}
	$list = '';
	foreach ( function_exists( 'hakef_cats' ) ? hakef_cats() : array() as $c ) {
		$list .= '- ' . $c['slug'] . ': ' . $c['name'] . ( ! empty( $c['card'] ) && $c['card'] !== $c['name'] ? ' (' . $c['card'] . ')' : '' ) . "\n";
	}
	$p .= "\nהקטגוריות באתר (מזהה: שם):\n" . $list
		. "\nכתבו את השדות:\n"
		. "short: משפט אחד, עד 140 תווים, לכרטיס המוצר ולתוצאות בגוגל. מה זה ולמה זה מתאים לאירוע.\n"
		. "desc: 2 עד 3 משפטים קצרים, עד 320 תווים, לעמוד המוצר: איך זה נראה, מה המרקמים והטעמים, ואיפה זה משתלב באירוע. בלי לחזור על המשפט הקצר.\n"
		. "cat: המזהה של הקטגוריה הכי מתאימה מהרשימה, בדיוק כמו שהוא כתוב. אם אף אחת לא מתאימה באמת, השאירו ריק.\n"
		. "new_cat: רק אם cat ריק: שם קצר (מילה עד שלוש מילים, ברבים) לקטגוריה חדשה שמתאימה למוצר, למשל \"עוגיות\". אחרת ריק.\n"
		. "more: מזהים של עד 2 קטגוריות נוספות מהרשימה שהמוצר מתאים גם להן. בלי לחזור על cat. אם אין, רשימה ריקה.\n"
		. "tags: 3 עד 6 תגיות קצרות (מילה או שתיים כל אחת) שיעזרו ללקוחות למצוא את המוצר: סוג הקינוח, טעם או מרכיב בולט, אירוע שהוא מתאים לו. רק מה שברור מהשם, מהתמונה או מהמצרכים. בלי כשרות ובלי מחיר.\n";
	$out = hakef_ai_call( $p, array( 'short' => 'STRING', 'desc' => 'STRING', 'cat' => 'STRING', 'new_cat' => 'STRING', 'more' => 'ARRAY', 'tags' => 'ARRAY' ), hakef_ai_image( $image_path ), $budget );
	if ( is_wp_error( $out ) ) {
		hakef_ai_log( false, 'מוצר "' . $name . '": ' . $out->get_error_message() );
		return $out;
	}
	$cat  = isset( $out['cat'] ) && function_exists( 'hakef_cat' ) && hakef_cat( trim( (string) $out['cat'] ) ) ? trim( (string) $out['cat'] ) : '';
	$more = array();
	foreach ( isset( $out['more'] ) ? (array) $out['more'] : array() as $m ) {
		$m = trim( (string) $m );
		if ( $m !== $cat && function_exists( 'hakef_cat' ) && hakef_cat( $m ) && ! in_array( $m, $more, true ) ) {
			$more[] = $m;
		}
	}
	$tags = function_exists( 'hakef_tags_parse' ) ? hakef_tags_parse( implode( ',', array_map( function ( $t ) { return hakef_ai_clean( $t, 24 ); }, isset( $out['tags'] ) ? (array) $out['tags'] : array() ) ) ) : array();
	$res  = array(
		'short'   => hakef_ai_clean( isset( $out['short'] ) ? $out['short'] : '', 200 ),
		'desc'    => hakef_ai_clean( isset( $out['desc'] ) ? $out['desc'] : '', 420 ),
		'cat'     => $cat,
		'new_cat' => '' === $cat ? hakef_ai_clean( isset( $out['new_cat'] ) ? $out['new_cat'] : '', 30 ) : '',
		'more'    => array_slice( $more, 0, 2 ),
		'tags'    => array_slice( $tags, 0, 6 ),
	);
	if ( '' === $res['short'] ) {
		hakef_ai_log( false, 'מוצר "' . $name . '": תשובה ריקה' );
		return new WP_Error( 'empty', 'תשובה ריקה' );
	}
	hakef_ai_log( true, 'מוצר "' . $name . '"' );
	return $res;
}

/** מתכון: מחזיר array( 'summary' => ... ) או WP_Error */
function hakef_ai_recipe( $name, $image_path, $ingredients, $steps, $budget = 25 ) {
	$p = hakef_ai_rules() . "\nזה מתכון באתר, לאנשים שרוצים להכין בבית. שם המתכון: " . $name . "\n"
		. ( $ingredients ? 'המצרכים: ' . $ingredients . "\n" : '' )
		. ( $steps ? 'אופן ההכנה: ' . $steps . "\n" : '' )
		. "\nכתבו שדה אחד:\nsummary: משפט או שניים, עד 200 תווים, לראש עמוד המתכון ולגוגל: מה זה, מה המרכיבים הבולטים, ולמה כדאי להכין (למשל: פשוט, מרשים, מתאים לאירוח). בלי לפרט את השלבים.\n";
	$out = hakef_ai_call( $p, array( 'summary' ), hakef_ai_image( $image_path ), $budget );
	if ( is_wp_error( $out ) ) {
		hakef_ai_log( false, 'מתכון "' . $name . '": ' . $out->get_error_message() );
		return $out;
	}
	$sum = hakef_ai_clean( isset( $out['summary'] ) ? $out['summary'] : '', 260 );
	if ( '' === $sum ) {
		hakef_ai_log( false, 'מתכון "' . $name . '": תשובה ריקה' );
		return new WP_Error( 'empty', 'תשובה ריקה' );
	}
	hakef_ai_log( true, 'מתכון "' . $name . '"' );
	return array( 'summary' => $sum );
}

/** טקסט קצר מהשורות של שדה מצרכים/שלבים (שורות שמסתיימות בנקודתיים הן כותרות) */
function hakef_ai_lines( $text, $max = 1200 ) {
	$rows = array_filter( array_map( 'trim', preg_split( '/\R/u', (string) $text ) ) );
	return mb_substr( implode( '; ', $rows ), 0, $max );
}

/* ------------------------------------------------------------------ כתיבה למוצר/מתכון שנשמר */

/**
 * מוצר: ממלא מה שחסר, בבקשה אחת לגוגל. $opts: tags (למלא תגיות אם אין), cat (לבחור קטגוריה לבד, רק מהקיימות).
 * מחזיר רשימה של מה שמולא: desc, tags, cat (ריקה: כלום). $fallback: משפט כללי אם גוגל לא ענתה (ואז ניסיון חוזר ברקע).
 */
function hakef_ai_fill_product( $pid, $ingredients = '', $fallback = '', $budget = 20, array $opts = array() ) {
	$short = trim( (string) get_post_meta( $pid, '_hp_short', true ) );
	$desc  = trim( (string) get_post_meta( $pid, '_hp_desc', true ) );
	$need  = array_filter( array(
		'desc' => '' === $short,   // כתבו תיאור ביד: לא נוגעים
		'tags' => ! empty( $opts['tags'] ) && '' === trim( (string) get_post_meta( $pid, '_hp_tags', true ) ),
		'cat'  => ! empty( $opts['cat'] ),
	) );
	if ( ! $need ) {
		return array();
	}
	$cat = function_exists( 'hakef_cat' ) ? hakef_cat( (string) get_post_meta( $pid, '_hp_cat', true ) ) : null;
	$out = hakef_ai_on() ? hakef_ai_product( get_post_field( 'post_title', $pid ), hakef_ai_post_image_path( $pid ), $ingredients, ! empty( $need['cat'] ) || ! $cat ? '' : $cat['name'], $budget ) : new WP_Error( 'off', '' );
	if ( ! is_wp_error( $out ) ) {
		$done = array();
		if ( ! empty( $need['desc'] ) ) {
			update_post_meta( $pid, '_hp_short', $out['short'] );
			if ( '' === $desc ) {
				update_post_meta( $pid, '_hp_desc', $out['desc'] );
			}
			$done[] = 'desc';
		}
		if ( ! empty( $need['tags'] ) && $out['tags'] ) {
			update_post_meta( $pid, '_hp_tags', implode( ', ', $out['tags'] ) );
			$done[] = 'tags';
		}
		if ( ! empty( $need['cat'] ) && $out['cat'] ) {   // בשמירה בלי לראות: רק קטגוריה קיימת. קטגוריה חדשה נוצרת רק באישור בטופס
			update_post_meta( $pid, '_hp_cat', $out['cat'] );
			update_post_meta( $pid, '_hp_more', implode( ',', $out['more'] ) );
			$done[] = 'cat';
		}
		delete_post_meta( $pid, '_hakef_ai_fallback' );
		return $done;
	}
	if ( ! empty( $need['desc'] ) && $fallback ) {
		update_post_meta( $pid, '_hp_short', $fallback );
		if ( hakef_ai_on() ) {
			update_post_meta( $pid, '_hakef_ai_fallback', $fallback );   // הניסיון ברקע יחליף רק אם לא שינו את הטקסט
			hakef_ai_schedule( $pid, $ingredients );
		}
	}
	return array();
}

/** טקסטים לעמוד של קטגוריה חדשה: כותרת, תיאור לגוגל ושתי פסקאות פתיחה. מחזיר מערך, או ריק אם לא הצליח */
function hakef_ai_category( $name, $example = '' ) {
	if ( ! hakef_ai_on() ) {
		return array();
	}
	$p   = hakef_ai_rules() . "\nנפתחת באתר קטגוריה חדשה של מוצרים להזמנה: " . $name . ( $example ? ' (המוצר הראשון בה: ' . $example . ')' : '' ) . "\n"
		. "\nכתבו את השדות:\n"
		. "h1: כותרת לעמוד הקטגוריה, עד 50 תווים, למשל \"" . $name . " בהזמנה אישית\".\n"
		. "meta: תיאור לגוגל, עד 150 תווים, שמזכיר ירושלים והסביבה.\n"
		. "intro1: פסקה קצרה (2 משפטים) שמתארת מה יש בקטגוריה ולמה זה מתאים לאירוע.\n"
		. "intro2: פסקה קצרה (משפט או שניים) על התאמה אישית: טעמים, עיצוב, כמויות.\n";
	$out = hakef_ai_call( $p, array( 'h1', 'meta', 'intro1', 'intro2' ), null, 20 );
	if ( is_wp_error( $out ) ) {
		hakef_ai_log( false, 'קטגוריה "' . $name . '": ' . $out->get_error_message() );
		return array();
	}
	hakef_ai_log( true, 'קטגוריה חדשה "' . $name . '"' );
	return array(
		'h1'    => hakef_ai_clean( isset( $out['h1'] ) ? $out['h1'] : '', 60 ),
		'meta'  => hakef_ai_clean( isset( $out['meta'] ) ? $out['meta'] : '', 160 ),
		'intro' => array_filter( array( hakef_ai_clean( isset( $out['intro1'] ) ? $out['intro1'] : '', 400 ), hakef_ai_clean( isset( $out['intro2'] ) ? $out['intro2'] : '', 300 ) ) ),
	);
}

/** מתכון: ממלא תקציר אם ריק */
function hakef_ai_fill_recipe( $rid, $budget = 20 ) {
	if ( '' !== trim( (string) get_post_meta( $rid, '_hakef_summary', true ) ) || ! hakef_ai_on() ) {
		return false;
	}
	$out = hakef_ai_recipe( get_post_field( 'post_title', $rid ), hakef_ai_post_image_path( $rid ), hakef_ai_lines( get_post_meta( $rid, '_hakef_ingredients', true ) ), hakef_ai_lines( get_post_meta( $rid, '_hakef_steps', true ), 1500 ), $budget );
	if ( is_wp_error( $out ) ) {
		hakef_ai_schedule( $rid );
		return false;
	}
	update_post_meta( $rid, '_hakef_summary', $out['summary'] );
	return true;
}

/* ניסיון חוזר ברקע: אם גוגל עמוסה ברגע השמירה, מנסים שוב בעוד כמה דקות (עד 3 פעמים) */
function hakef_ai_schedule( $post_id, $ingredients = '' ) {
	$tries = (int) get_post_meta( $post_id, '_hakef_ai_tries', true );
	if ( $tries >= 3 ) {
		delete_post_meta( $post_id, '_hakef_ai_tries' );
		return;
	}
	update_post_meta( $post_id, '_hakef_ai_tries', $tries + 1 );
	if ( $ingredients ) {
		update_post_meta( $post_id, '_hakef_ai_ingredients', $ingredients );
	}
	if ( ! wp_next_scheduled( 'hakef_ai_retry', array( (int) $post_id ) ) ) {
		wp_schedule_single_event( time() + ( 3 + 7 * $tries ) * MINUTE_IN_SECONDS, 'hakef_ai_retry', array( (int) $post_id ) );
	}
}

add_action( 'hakef_ai_retry', function ( $post_id ) {
	$type = get_post_type( $post_id );
	if ( 'recipe' === $type ) {
		if ( hakef_ai_fill_recipe( $post_id, 40 ) ) {
			delete_post_meta( $post_id, '_hakef_ai_tries' );
		}
		return;
	}
	if ( 'hakef_product' !== $type ) {
		return;
	}
	$fallback = (string) get_post_meta( $post_id, '_hakef_ai_fallback', true );
	if ( '' === $fallback || get_post_meta( $post_id, '_hp_short', true ) !== $fallback ) {
		delete_post_meta( $post_id, '_hakef_ai_fallback' );   // כבר כתבו תיאור ביד: לא נוגעים
		delete_post_meta( $post_id, '_hakef_ai_tries' );
		return;
	}
	$ing = (string) get_post_meta( $post_id, '_hakef_ai_ingredients', true );
	update_post_meta( $post_id, '_hp_short', '' );
	if ( hakef_ai_fill_product( $post_id, $ing, $fallback, 40 ) ) {
		delete_post_meta( $post_id, '_hakef_ai_tries' );
		delete_post_meta( $post_id, '_hakef_ai_ingredients' );
	}
} );

/* ------------------------------------------------------------------ כפתור "כתיבת תיאור עכשיו" בטפסים */
add_action( 'wp_ajax_hakef_ai_write', function () {
	if ( ! check_ajax_referer( 'hakef_ai', '_wpnonce', false ) ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'פג תוקף הדף. רעננו ונסו שוב.' ) );
	}
	$kind = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
	$can  = 'recipe' === $kind ? ( function_exists( 'hakef_m_can' ) && hakef_m_can( 'recipes' ) ) : ( function_exists( 'hakef_m_can' ) && hakef_m_can( 'products' ) );
	if ( ! $can || ! in_array( $kind, array( 'product', 'recipe', 'offer' ), true ) ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'אין הרשאה.' ) );
	}
	if ( ! hakef_ai_on() ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'הכתיבה האוטומטית לא מחוברת.' ) );
	}
	// הגבלה פשוטה: עד 40 בקשות בשעה לכל משתמש
	$lk = 'hakef_ai_n_' . get_current_user_id();
	$n  = (int) get_transient( $lk );
	if ( $n >= 40 ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'הרבה בקשות בבת אחת. נסו שוב בעוד כמה דקות.' ) );
	}
	set_transient( $lk, $n + 1, HOUR_IN_SECONDS );

	$id    = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
	// תמונה: חדשה מהטופס (עוד לא נשמרה), או זו שכבר יש לפריט
	$path = '';
	if ( ! empty( $_FILES['photo']['tmp_name'] ) && is_uploaded_file( $_FILES['photo']['tmp_name'] ) && (int) $_FILES['photo']['size'] < 12 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = $_FILES['photo']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	} elseif ( $id && in_array( get_post_type( $id ), array( 'recipe', 'hakef_product' ), true ) ) {
		$path = hakef_ai_post_image_path( $id );
	}
	if ( 'recipe' === $kind ) {
		$ing   = isset( $_POST['ingredients'] ) ? hakef_ai_lines( sanitize_textarea_field( wp_unslash( $_POST['ingredients'] ) ) ) : '';
		$steps = isset( $_POST['steps'] ) ? hakef_ai_lines( sanitize_textarea_field( wp_unslash( $_POST['steps'] ) ), 1500 ) : '';
		if ( '' === $title ) {
			wp_send_json( array( 'ok' => false, 'msg' => 'קודם כותבים את שם המתכון.' ) );
		}
		$out = hakef_ai_recipe( $title, $path, $ing, $steps );
	} else {
		$ing = '';
		$cat = isset( $_POST['cat'] ) && function_exists( 'hakef_cat' ) ? hakef_cat( sanitize_text_field( wp_unslash( $_POST['cat'] ) ) ) : null;
		if ( 'offer' === $kind ) {   // מוצר מתוך מתכון: השם, התמונה והמצרכים מהמתכון
			if ( 'recipe' !== get_post_type( $id ) ) {
				wp_send_json( array( 'ok' => false, 'msg' => 'המתכון לא נמצא.' ) );
			}
			$title = get_post_field( 'post_title', $id );
			$ing   = hakef_ai_lines( get_post_meta( $id, '_hakef_ingredients', true ) );
		}
		if ( '' === $title ) {
			wp_send_json( array( 'ok' => false, 'msg' => 'קודם כותבים את שם המוצר.' ) );
		}
		$out = hakef_ai_product( $title, $path, $ing, $cat ? $cat['name'] : '' );
	}
	if ( is_wp_error( $out ) ) {
		wp_send_json( array( 'ok' => false, 'msg' => 'גוגל לא ענתה כרגע. נסו שוב בעוד רגע, או השאירו ריק וזה ייכתב לבד בשמירה.' ) );
	}
	wp_send_json( array( 'ok' => true ) + $out );
} );
