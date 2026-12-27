<?php
/**
 * Read-only rendering checks with the site's real WordPress plugins.
 * wp eval-file tools/check-site-ux.php
 */
use function CSVOPrep\Site\{article_sections, case_search, framed_preview, home_sections, local_text, pricing_content, shared_blocks, sidebar_contact};

if ( 'cli' !== PHP_SAPI || ! defined( 'ABSPATH' ) ) {
	exit;
}

$checks = 0;
$check = static function ( $pass, $label ) use ( &$checks ) {
	++$checks;
	if ( ! $pass ) {
		throw new RuntimeException( $label );
	}
};

// A short post or a hand-built table of contents should not get a second menu.
$short = '<h2>One</h2><h2>Two</h2>';
$manual = '<div class="wp-block-table-of-contents"></div>' . $short . '<h2>Three</h2>';
foreach ( array( $short, $manual ) as $input ) {
	$check( article_sections( $input, $toc ) === $input && '' === $toc, 'Unexpected automatic contents' );
}
$input = '<h2 id="示例"><em>Example</em></h2><h2>Two</h2><h2>Three</h2><p id="cs-section-2"></p>';
$output = article_sections( $input, $toc );
$check( 3 === substr_count( $toc, '<li>' ) && str_contains( $toc, '>Example</a>' ), 'Heading text' );
$check( str_contains( $toc, '#' . rawurlencode( '示例' ) ) && str_contains( $output, 'id="示例"' ), 'Editor anchor' );
$check( str_contains( $toc, '#cs-section-2-1"' ) && str_contains( $output, 'id="cs-section-2-1"' ), 'Duplicate ID' );

$intro = '<div class="gb-element-77cfd298"></div>';
$roles = '<h2 id="positions" class="gb-text-87ab5dab">Roles</h2>';
$reviews = '<h2 class="gb-text-20281697">Reviews</h2>';
$check( home_sections( $intro . $roles ) === $intro . $roles, 'Single-section navigation' );
$home = home_sections( $intro . $roles . $reviews );
$check( str_contains( $home, 'href="#positions"' ) && str_contains( $home, 'id="cs-home-reviews"' ), 'Homepage destinations' );
$check( ! str_contains( $home, '#cs-home-team' ) && $home === home_sections( $home ), 'Removed or duplicated homepage sections' );
$check( framed_preview( 450, 1024 ) && ! framed_preview( 300, 169 ) && ! framed_preview( 0, 0 ), 'Preserve screenshot proportions' );
$footer = shared_blocks( '', array( 'attrs' => array( 'uniqueId' => '13da7ed5' ) ) );
$check( str_contains( $footer, 'cs-footer-resources' ) && str_contains( $footer, '/blog/' ) && str_contains( $footer, '/contact_us/' ), 'Footer destinations' );

// Reordering and removing service blocks must keep each price paired with its action.
$price = '<p>Price: <span>$300</span></p>';
$oa = '<h2 id="my-oa">' . local_text( 'OA辅助服务', 'OA 線上測驗輔導服務', 'Online Assessment (OA) Support' ) . '</h2>' . $price;
$vo = '<h2 id="vo">Edited heading</h2>' . $price;
$other = '<h2>Other</h2>' . $price;
$services = pricing_content( $vo . $other . $oa );
$check( str_contains( $services, 'href="#my-oa"' ) && str_contains( $services, 'href="#vo"' ), 'Custom service anchors' );
$check( 1 === preg_match( '~data-contact="price-1".*<h2>Other</h2>.*id="my-oa".*data-contact="price-0"~s', $services ), 'Service order' );
$check( 2 === substr_count( $services, 'data-contact=' ), 'Unrelated heading matched a service' );
$check( ! str_contains( pricing_content( $vo ), 'price-0' ), 'Removed service still offered' );
$check( 2 === substr_count( $services, 'class="cs-plan-name"' ) && 3 === substr_count( $services, '$300' ), 'Changed price or service count' );
$custom = '<h2 id="oa">Edited heading</h2><figure>Custom content</figure>' . $price;
$check( str_contains( pricing_content( $custom ), $custom ), 'Moved nested Page content' );

$policies = str_repeat( '<p class="has-accent-2-color"><strong>100% Example</strong></p>', 3 );
$sidebar = '<h3>Contact</h3><p><strong>Email:</strong> team@example.org</p>' .
	'<p><strong>Whatsapp:</strong> <a href="https://wa.me/1234567890">1234567890</a></p>' .
	'<p><strong>Wechat:</strong></p><figure><img alt=""></figure><p>---Wechat QR Code↑---</p>' . $policies;
$enhanced = sidebar_contact( $sidebar );
$check( 1 === substr_count( $enhanced, 'class="cs-policies"' ) && str_contains( $enhanced, $policies ), 'Sidebar notes lost or duplicated' );
$check( $enhanced === sidebar_contact( $enhanced ) && $policies === sidebar_contact( $policies ), 'Reprocessed custom sidebar' );
foreach ( array( '<strong>100% Example</strong>', '100% Example <strong>說明</strong>' ) as $line ) {
	$translated = str_replace( '100% Example', $line, $policies );
	$view = sidebar_contact( str_replace( $policies, $translated, $sidebar ) );
	$check( 1 === substr_count( $view, 'class="cs-policies"' ) && str_contains( $view, $translated ), 'Nested sidebar formatting lost' );
}
$custom = str_replace( '100% Example', '<strong>Custom text</strong>', $sidebar );
$check( ! str_contains( sidebar_contact( $custom ), 'cs-policies' ), 'Custom sidebar text hidden' );

$query = 'Stripe"><em>test</em>';
$search = case_search( true, $query );
$check( str_contains( $search, 'name="post_type" value="post"' ), 'Lost case search scope' );
$check( ! str_contains( case_search( false, $query ), 'name="post_type"' ), 'Restricted site search' );
$check( str_contains( $search, 'value="' . esc_attr( $query ) . '"' ) && ! str_contains( $search, '<em>' ), 'Unsafe search input' );

echo "$checks checks passed\n";
