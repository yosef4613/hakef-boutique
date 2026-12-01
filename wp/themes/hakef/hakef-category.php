<?php
/** עמוד קטגוריה (product-category/...): באותו מבנה כמו build_category ב־build/build.py. */
defined( 'ABSPATH' ) || exit;

$cat   = hakef_cat( urldecode( get_query_var( 'hakef_cat' ) ) );
$items = hakef_products( $cat['slug'] );
$data  = hakef_catalog();
$faq_g = $data['faq'];
$url   = hakef_cat_url( $cat['slug'] );

list( $crumbs, $crumbs_ld ) = hakef_breadcrumbs( array( array( 'כל המוצרים', home_url( '/shop/' ) ), array( $cat['name'], null ) ) );
list( $faq, $faq_ld )       = hakef_faq_block( array( $faq_g[0], $faq_g[3], $faq_g[2], $faq_g[6] ), 'מה חשוב לדעת לפני שמזמינים' );

$others = array();
foreach ( hakef_cats() as $o ) {
	if ( $o['slug'] !== $cat['slug'] ) {
		$others[] = '<a class="chip-link" href="' . esc_url( hakef_cat_url( $o['slug'] ) ) . '">' . esc_html( $o['name'] ) . '</a>';
	}
}
$msg  = 'שלום, אשמח לקבל הצעת מחיר על ' . $cat['name'];
$head = '  <header class="page-head container">' . "\n"
	. '    <p class="eyebrow">' . esc_html( $cat['name'] . ' · ' . $data['area'] ) . "</p>\n"
	. '    <h1>' . esc_html( $cat['h1'] ) . "</h1>\n"
	. '    <div class="page-head__intro">' . implode( '', array_map( function ( $t ) { return '<p>' . esc_html( $t ) . '</p>'; }, $cat['intro'] ) ) . "</div>\n"
	. '    <a class="btn btn--primary" href="' . esc_url( hakef_wa( $msg ) ) . '" target="_blank" rel="noopener" data-wa>' . hakef_wa_icon() . " לקבלת הצעת מחיר בוואטסאפ</a>\n"
	. '    <p class="micro page-head__alt">אין וואטסאפ? ' . hakef_mail_order_link( $cat['name'], hakef_order_what( $cat['slug'] ) ) . "</p>\n"
	. '  </header>';

hakef_set_head( array(
	'title'     => $cat['title'],
	'desc'      => $cat['meta'],
	'canonical' => $url,
	'image'     => hakef_static_img_url( hakef_cat_img( $cat ) ),
	'ld'        => array( $crumbs_ld, hakef_item_list_ld( $cat['h1'], $items ), $faq_ld ),
) );
$GLOBALS['hakef_mobile_cta'] = array( hakef_wa( $msg ), 'הצעת מחיר בוואטסאפ', true );
get_header();
echo hakef_page_band( hakef_cat_img( $cat ), $crumbs, $head ); // phpcs:ignore WordPress.Security.EscapeOutput -- נבנה עם esc_*
?>
  <section class="container section--tight overlap" aria-label="<?php echo esc_attr( $cat['name'] ); ?>">
    <?php echo $items ? hakef_product_grid( $items, 'h2' ) : '<p class="lead">מוצרים חדשים בדרך. בינתיים אפשר לשאול אותנו בוואטסאפ.</p>'; // phpcs:ignore ?>
    <p class="also">עוד בקטלוג: <?php echo implode( ' ', $others ); // phpcs:ignore ?></p>
  </section>
  <?php echo $faq; // phpcs:ignore ?>
  <?php echo hakef_cta_band( 'מתכננים אירוע?', 'בנו בר קינוחים שלם במתכנן, וקבלו הצעת מחיר אישית.' ); // phpcs:ignore ?>
<?php
get_footer();
