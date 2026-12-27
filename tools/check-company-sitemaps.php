<?php
/**
 * Read-only integration check for a local CSVOPrep WordPress installation.
 * wp eval-file tools/check-company-sitemaps.php
 */
use function CSVOPrep\Site\{article_index, company_catalog, company_membership, company_template_url, sitemap_post_time};

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
if ( ! defined( 'ABSPATH' ) || ! function_exists( 'aioseo' ) || ! function_exists( 'pll_home_url' ) ) {
	fwrite( STDERR, "Run wp eval-file tools/check-company-sitemaps.php with AIOSEO and Polylang active.\n" );
	exit( 1 );
}

$checks = 0;
$assert = static function ( $passed, $label ) use ( &$checks ) {
	++$checks;
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}
};
$sitemap = aioseo()->sitemap;
$pages = array();
foreach ( array( 'page', 'category' ) as $kind ) {
	$sitemap->requestParser->setContext( 'general', 'sitemap', $kind );
	$entries = $sitemap->content->get();
	$assert( ! empty( $entries ), "No entries in $kind sitemap" );
	$seen = array();
	foreach ( $entries as $entry ) {
		$url = $entry['loc'];
		$assert( ! isset( $seen[ $url ] ), "Duplicate URL $url" );
		$seen[ $url ] = true;
		$date = $entry['lastmod'] ?? '';
		$stamp = $date ? strtotime( $date ) : 0;
		$assert( ! $date || ( $stamp > 0 && $stamp <= time() ), "Invalid lastmod for $url" );
		if ( 'page' === $kind ) {
			$pages[ $url ] = $stamp;
		}
	}
}

$directories = get_option( 'csvoprep_directory_pages' );
$guides = get_option( 'csvoprep_company_guides', array() );
foreach ( array( 'zh' => 'zh', 'tw' => 'zh-tw', 'en' => 'en' ) as $locale => $lang ) {
	$directory = get_permalink( $directories[ $locale ] );
	$assert( ! empty( $pages[ $directory ] ), "Missing directory or date for $lang" );
	$index = article_index( $lang );
	$groups = company_membership( $lang )['companies'];
	foreach ( company_catalog() as $slug => $company ) {
		$page = $guides[ $company['guide_key'] ][ $locale ] ?? 0;
		$url = $page ? get_permalink( $page ) : company_template_url( $slug, $lang );
		$ids = $groups[ $slug ] ?? array();
		if ( count( $ids ) < 2 ) {
			$assert( ! isset( $pages[ $url ] ), "Unexpected noindex guide $url" );
			continue;
		}
		$assert( ! empty( $pages[ $url ] ), "Check missing guide or AIOSEO exclusion for $url" );
		foreach ( $ids as $id ) {
			$latest = sitemap_post_time( $index[ $id ] );
			$assert( $pages[ $url ] >= $latest && $pages[ $directory ] >= $latest, "Stale date for $url or $directory" );
		}
	}
}
printf( "%d checks passed\n", $checks );
