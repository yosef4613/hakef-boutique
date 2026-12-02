<?php
/**
 * Plugin Name: הכיף שבאפיה: ספירת פניות בוואטסאפ מהאתר
 * Description: כל לחיצה על כפתור וואטסאפ באתר נספרת לפי יום, עמוד ומקום בעמוד (כפתור ראשי, תחתון, כותרת, טופס).
 *              בלי שם, טלפון, כתובת IP או כל פרט מזהה. מוצג בדף הבית של אזור הניהול.
 */

defined( 'ABSPATH' ) || exit;

function hakef_wa_areas() {
	return array(
		'hero'   => 'הכפתור הראשי בדף הבית',
		'bottom' => 'הכפתור התחתון',
		'header' => 'הכפתור למעלה',
		'form'   => 'טופס הבקשה',
		'page'   => 'בתוך העמוד',
		'footer' => 'בתחתית העמוד',
	);
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'hakef/v1', '/wa', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$d    = json_decode( (string) $req->get_body(), true );
			$area = is_array( $d ) && isset( $d['a'] ) && isset( hakef_wa_areas()[ $d['a'] ] ) ? $d['a'] : 'page';
			$path = is_array( $d ) && isset( $d['p'] ) ? (string) $d['p'] : '/';
			$path = '/' . ltrim( substr( preg_replace( '/[?#].*$/', '', $path ), 0, 200 ), '/' );
			$path = rawurldecode( $path );
			if ( ! preg_match( '//u', $path ) ) {
				$path = '/';
			}
			$all = (array) get_option( 'hakef_wa_clicks', array() );
			$day = current_time( 'Y-m-d' );
			$rec = isset( $all[ $day ] ) ? $all[ $day ] : array( 'n' => 0, 'pages' => array(), 'areas' => array() );
			if ( $rec['n'] >= 3000 ) {   // הגנה פשוטה מהצפה
				return new WP_REST_Response( null, 204 );
			}
			$rec['n']++;
			$rec['areas'][ $area ] = ( isset( $rec['areas'][ $area ] ) ? $rec['areas'][ $area ] : 0 ) + 1;
			if ( isset( $rec['pages'][ $path ] ) || count( $rec['pages'] ) < 80 ) {
				$rec['pages'][ $path ] = ( isset( $rec['pages'][ $path ] ) ? $rec['pages'][ $path ] : 0 ) + 1;
			}
			$all[ $day ] = $rec;
			ksort( $all );
			update_option( 'hakef_wa_clicks', array_slice( $all, -120, null, true ), false );   // 4 חודשים אחורה
			return new WP_REST_Response( null, 204 );
		},
	) );
} );

/** סיכום: כמה לחיצות ב־$days הימים האחרונים, ומאילו עמודים ומקומות */
function hakef_wa_stats( $days ) {
	$all   = (array) get_option( 'hakef_wa_clicks', array() );
	$from  = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - ( $days - 1 ) * DAY_IN_SECONDS );
	$out   = array( 'n' => 0, 'pages' => array(), 'areas' => array() );
	foreach ( $all as $day => $rec ) {
		if ( $day < $from ) {
			continue;
		}
		$out['n'] += (int) $rec['n'];
		foreach ( array( 'pages', 'areas' ) as $k ) {
			foreach ( (array) $rec[ $k ] as $key => $n ) {
				$out[ $k ][ $key ] = ( isset( $out[ $k ][ $key ] ) ? $out[ $k ][ $key ] : 0 ) + (int) $n;
			}
		}
	}
	arsort( $out['pages'] );
	arsort( $out['areas'] );
	return $out;
}

/** שם קריא לעמוד: כותרת העמוד באתר, או הכתובת */
function hakef_wa_page_name( $path ) {
	if ( '/' === $path || '' === $path ) {
		return 'דף הבית';
	}
	$names = array( '/בר-קינוחים-לאירועים/' => 'בר קינוחים לאירועים', '/about/' => 'אודות', '/contact/' => 'צור קשר', '/prices/' => 'מחירון', '/shop/' => 'כל המוצרים' );
	if ( isset( $names[ $path ] ) ) {
		return $names[ $path ];
	}
	$id = url_to_postid( home_url( $path ) );
	if ( $id ) {
		return get_the_title( $id );
	}
	if ( preg_match( '#^/product-category/([^/]+)/?$#u', $path, $m ) && function_exists( 'hakef_cat' ) ) {
		$c = hakef_cat( $m[1] );
		if ( $c ) {
			return $c['name'];
		}
	}
	return trim( str_replace( '-', ' ', $path ), '/' );
}
