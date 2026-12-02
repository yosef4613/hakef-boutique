<?php
/** עמוד מוצר: באותו מבנה כמו העמודים הסטטיים הקודמים (build_product ב־build/build.py). */
defined( 'ABSPATH' ) || exit;

the_post();
$p    = hakef_product( get_the_ID() );
$cat  = hakef_cat( $p['cat'] );
$cat  = $cat ? $cat : hakef_cats()[0];
$area = hakef_catalog()['area'];

list( $crumbs, $crumbs_ld ) = hakef_breadcrumbs( array( array( $cat['name'], hakef_cat_url( $cat['slug'] ) ), array( $p['name'], null ) ) );

// מוצרים קשורים: קודם עם תגיות משותפות ומאותה קטגוריה, ואם חסר, מהמומלצים
$all    = hakef_products();
$scored = array();
foreach ( $all as $i => $x ) {
	if ( $x['id'] === $p['id'] ) {
		continue;
	}
	$score = 2 * count( array_intersect( $p['tags'], $x['tags'] ) ) + ( in_array( $cat['slug'], $x['cats'], true ) ? 3 : 0 ) + ( $x['featured'] ? 1 : 0 );
	if ( $score > 0 ) {
		$scored[] = array( $score, $i, $x );
	}
}
usort( $scored, function ( $a, $b ) { return $b[0] - $a[0] ?: $a[1] - $b[1]; } );
$related = array_slice( array_column( $scored, 2 ), 0, 4 );

$msg = 'שלום, אשמח לקבל הצעת מחיר על: ' . $p['name'];
// כותרת קצרה מספיק כדי שגוגל לא יקטע אותה (עד כ־62 תווים)
$title = $p['name'];
foreach ( array( $p['name'] . ' | ' . $cat['name'] . ' בירושלים | ' . HAKEF_SITE['name'], $p['name'] . ' בירושלים | ' . HAKEF_SITE['name'], $p['name'] . ' | ' . HAKEF_SITE['name'] ) as $t ) {
	if ( mb_strlen( $t ) <= 62 ) {
		$title = $t;
		break;
	}
}
// בלי נתונים מסוג "מוצר": גוגל דורש בהם מחיר או ביקורות, והמחיר כאן נקבע בהצעה אישית.
hakef_set_head( array(
	'title'     => $title,
	'desc'      => $p['short'] . ' בהזמנה אישית, ' . $area . '. הצעת מחיר בוואטסאפ.',
	'canonical' => $p['url'],
	'image'     => hakef_product_img_url( $p ),
	'ld'        => array( $crumbs_ld ),
) );
$GLOBALS['hakef_mobile_cta'] = array( hakef_wa( $msg ), 'הצעת מחיר בוואטסאפ', true );
get_header();
echo $crumbs; // phpcs:ignore WordPress.Security.EscapeOutput -- נבנה עם esc_*
?>
  <section class="product container">
    <figure class="product__media">
      <?php echo hakef_product_img( $p, '(max-width: 900px) 92vw, 560px', false ); // phpcs:ignore ?>
    </figure>
    <div class="product__info">
      <p class="eyebrow"><?php echo esc_html( $cat['name'] ); ?></p>
      <h1><?php echo hakef_nowrap_paren( $p['name'] ); // phpcs:ignore ?></h1>
      <p class="lead"><?php echo esc_html( $p['short'] ); ?></p>
      <?php echo hakef_price_html( $p, 'product__price', 'המחיר הסופי לפי העיצוב, הגודל והכמות' ); // phpcs:ignore ?>
      <div class="product__cta">
        <a class="btn btn--primary" href="<?php echo esc_url( hakef_wa( $msg ) ); ?>" target="_blank" rel="noopener" data-wa><?php echo hakef_wa_icon(); // phpcs:ignore ?> לקבלת הצעת מחיר בוואטסאפ</a>
        <p class="micro">מענה מהיר יותר בוואטסאפ. אין וואטסאפ? <?php echo hakef_mail_order_link( $p['name'], hakef_order_what( $cat['slug'], $p['slug'] ) ); // phpcs:ignore ?></p>
        <p class="micro">רוצים בר שלם? <a class="text-link" href="<?php echo esc_url( home_url( '/#plan' ) ); ?>" data-order="bar">תכננו אותו במתכנן הבר</a></p>
      </div>
      <div class="product__desc"><?php foreach ( $p['desc'] as $para ) { echo '<p>' . esc_html( $para ) . '</p>'; } ?></div>
      <?php if ( $p['tags'] ) : ?>
      <p class="product__tags"><span class="visually-hidden">תגיות: </span><?php foreach ( $p['tags'] as $t ) { echo '<a class="chip-link" href="' . esc_url( hakef_tag_url( $t ) ) . '">' . esc_html( $t ) . '</a> '; } // phpcs:ignore ?></p>
      <?php endif; ?>
      <ul class="ticks" aria-label="פרטים">
        <li>בהזמנה אישית, <?php echo esc_html( hakef_lead_options()[ $p['lead'] ] ); ?></li><li>מוצרים בכשרות העדה החרדית, רובין ולנדאו</li><li><?php echo esc_html( $area ); ?></li>
      </ul>
      <h2 class="product__sub">מה אפשר להתאים</h2>
      <ul class="custom-list"><li>טעמים</li><li>צבעים ועיצוב</li><li>כיתוב או שם</li><li>כמות וגודל</li></ul>
    </div>
  </section>
  <?php if ( $related ) : ?>
  <section class="related container section--tight" aria-labelledby="rel-title">
    <h2 id="rel-title" class="related__title">עוד מ<?php echo esc_html( $cat['name'] ); ?></h2>
    <?php echo hakef_product_grid( $related ); // phpcs:ignore ?>
  </section>
  <?php endif; ?>
<?php
get_footer();
