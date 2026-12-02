<?php
/** כל המוצרים (/shop/): באותו מבנה כמו build_shop ב־build/build.py. */
defined( 'ABSPATH' ) || exit;

$data = hakef_catalog();
$all  = hakef_products();
// סינון לפי תגית (?tg=שוקולד): עמוד עזר לגולשים, לא לאינדקס של גוגל
$tag = isset( $_GET['tg'] ) ? sanitize_text_field( wp_unslash( $_GET['tg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
if ( '' !== $tag ) {
	$all = array_values( array_filter( $all, function ( $p ) use ( $tag ) { return in_array( $tag, $p['tags'], true ); } ) );
}

list( $crumbs, $crumbs_ld ) = hakef_breadcrumbs( array( array( 'כל המוצרים', null ) ) );

$sections = '';
if ( '' !== $tag ) {
	$sections = '<section class="shop-cat" aria-labelledby="s-tag">' . "\n"
		. '      <div class="shop-cat__head"><h2 id="s-tag">' . esc_html( $tag ) . ' <span class="micro">(' . count( $all ) . ')</span></h2><a class="text-link" href="' . esc_url( home_url( '/shop/' ) ) . '">לכל המוצרים</a></div>' . "\n"
		. ( $all ? hakef_product_grid( $all ) : '<p class="lead">אין כרגע מוצרים עם התגית הזו.</p>' ) . "\n    </section>";
}
foreach ( '' !== $tag ? array() : hakef_cats() as $c ) {
	$items = array_values( array_filter( $all, function ( $p ) use ( $c ) { return $p['cat'] === $c['slug']; } ) );
	if ( ! $items ) {
		continue;
	}
	$id        = 's-' . $c['slug'];
	$sections .= '<section class="shop-cat" aria-labelledby="' . esc_attr( $id ) . '">' . "\n"
		. '      <div class="shop-cat__head"><h2 id="' . esc_attr( $id ) . '">' . esc_html( $c['name'] ) . '</h2><a class="text-link" href="' . esc_url( hakef_cat_url( $c['slug'] ) ) . '">לעמוד ' . esc_html( $c['name'] ) . " ←</a></div>\n      "
		. hakef_product_grid( $items ) . "\n    </section>";
}
$head = '  <header class="page-head container">' . "\n"
	. "    <p class=\"eyebrow\">הקטלוג</p>\n"
	. "    <h1>כל המוצרים: בר קינוחים, פטיפורים, עוגות מעוצבות ומארזים</h1>\n"
	. "    <p class=\"lead\">כל מה שאפשר להזמין לאירוע, בהזמנה אישית ובטריות מלאה. בוחרים מה מתאים, שולחים הודעה, ומקבלים הצעת מחיר.</p>\n"
	. '  </header>';
$band = array( 'key' => 'hero-petitfours', 'w' => 1600, 'h' => 1066, 'ws' => isset( $data['imgs']['hero-petitfours'] ) ? $data['imgs']['hero-petitfours'] : array( 800, 1200, 1600 ) );

hakef_set_head( array(
	'title'     => 'כל המוצרים | בר קינוחים, פטיפורים ועוגות מעוצבות | ' . HAKEF_SITE['name'],
	'desc'      => 'הקטלוג המלא של הכיף שבאפיה: בר קינוחים לאירוע, מגשי פטיפורים, פאים אישיים, עוגות מעוצבות, מארזי מתוקים ומגשי אירוח. ירושלים והסביבה.',
	'canonical' => home_url( '/shop/' ),
	'noindex'   => '' !== $tag,
	'ld'        => array( $crumbs_ld, hakef_item_list_ld( 'כל המוצרים', $all ) ),
) );
get_header();
echo hakef_page_band( $band, $crumbs, $head ); // phpcs:ignore WordPress.Security.EscapeOutput -- נבנה עם esc_*
?>
  <div class="container shop overlap">
    <?php echo $sections; // phpcs:ignore ?>
  </div>
  <?php echo hakef_cta_band( 'לא בטוחים מה לבחור?', 'ספרו לנו על האירוע, ונרכיב איתכם את ההזמנה המתאימה.' ); // phpcs:ignore ?>
<?php
get_footer();
