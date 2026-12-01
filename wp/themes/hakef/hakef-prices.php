<?php
/** מחירון (/prices/): מחירי ההתחלה של כל המוצרים, באותו מבנה כמו build_prices_page ב־build/build.py. */
defined( 'ABSPATH' ) || exit;

$data = hakef_catalog();
$all  = hakef_products();

list( $crumbs, $crumbs_ld ) = hakef_breadcrumbs( array( array( 'מחירון', null ) ) );

$sections = '';
foreach ( hakef_cats() as $c ) {
	$items = array_values( array_filter( $all, function ( $p ) use ( $c ) { return $p['cat'] === $c['slug']; } ) );
	if ( ! $items ) {
		continue;
	}
	$rows = '';
	foreach ( $items as $p ) {
		$price = $p['price_from']
			? 'החל מ־<strong>' . (int) $p['price_from'] . ' ₪</strong>' . ( $p['price_unit'] ? ' ' . esc_html( $p['price_unit'] ) : '' )
			: 'לפי הצעת מחיר';
		$rows .= '<tr><th scope="row"><a class="text-link" href="' . esc_url( $p['url'] ) . '">' . esc_html( $p['name'] ) . '</a></th><td>' . $price . '</td></tr>';
	}
	$id        = 'pc-' . $c['slug'];
	$sections .= '<section class="price-sec" aria-labelledby="' . esc_attr( $id ) . '"><h2 id="' . esc_attr( $id ) . '"><a href="' . esc_url( hakef_cat_url( $c['slug'] ) ) . '">' . esc_html( $c['name'] ) . '</a></h2>'
		. '<table class="price-table"><thead><tr><th scope="col">מוצר</th><th scope="col">מחיר</th></tr></thead><tbody>' . $rows . '</tbody></table></section>';
}

hakef_set_head( array(
	'title'     => 'מחירון: בר קינוחים, פטיפורים ועוגות מעוצבות | ' . HAKEF_SITE['name'],
	'desc'      => 'מחירי התחלה לעוגות מעוצבות, מגשי פטיפורים, מארזי מתוקים ומגשי אירוח. בר קינוחים לפי מספר האורחים, בהצעת מחיר אישית. ירושלים והסביבה.',
	'canonical' => home_url( '/prices/' ),
	'ld'        => array( $crumbs_ld, hakef_item_list_ld( 'מחירון הכיף שבאפיה', $all ) ),
) );
get_header();
echo $crumbs; // phpcs:ignore WordPress.Security.EscapeOutput -- נבנה עם esc_*
?>
  <header class="page-head container">
    <p class="eyebrow">מחירון</p>
    <h1>מחירון: קינוחים, עוגות ומגשים לאירוע</h1>
    <p class="lead">אלה מחירי התחלה. המחיר הסופי נקבע לפי העיצוב, הגודל והכמות, ומאושר איתכם לפני שמתחילים להכין. בר קינוחים מתומחר לפי מספר האורחים, בהצעת מחיר אישית.</p>
    <a class="btn btn--primary" href="<?php echo esc_url( home_url( '/#plan' ) ); ?>" data-order="bar">תכננו את הבר וקבלו הצעת מחיר <span aria-hidden="true">←</span></a>
  </header>
  <div class="container prices">
    <?php echo $sections; // phpcs:ignore ?>
    <p class="micro">כל המחירים בשקלים וכוללים מע״מ כחוק. משלוח או הקמה במקום בתיאום. <?php echo esc_html( $data['area'] ); ?>.</p>
  </div>
  <?php echo hakef_cta_band( 'מתכננים אירוע?', 'ענו על כמה שאלות במתכנן, וקבלו הערכה של הכמות והצעת מחיר אישית.' ); // phpcs:ignore ?>
<?php
get_footer();
