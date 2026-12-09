<?php
/**
 * Plugin Name: CSVOPrep multilingual post list layout
 * Description: Groups translated posts in the All view and keeps multilingual post titles readable.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', static function ( $hook_suffix ) {
	if ( 'edit.php' !== $hook_suffix || 'edit-post' !== get_current_screen()->id || ! defined( 'POLYLANG_VERSION' ) ) {
		return;
	}

	wp_add_inline_style( 'list-tables', '
		@media screen and (min-width: 783px) {
			.wp-list-table.posts {
				table-layout: auto;
			}
			.wp-list-table.posts .column-title {
				width: 32%;
			}
			.wp-list-table.posts td.column-title > strong {
				contain: inline-size;
			}
			.wp-list-table.posts td.column-title > strong > :first-child:is(.row-title, span) {
				display: inline-block;
				max-width: 100%;
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
				vertical-align: bottom;
			}
			.wp-list-table.posts td.column-title > strong > :first-child:is(.row-title, span):is(:hover, :focus) {
				white-space: normal;
				overflow-wrap: anywhere;
			}
			.wp-list-table.posts .column-author,
			.wp-list-table.posts .column-categories,
			.wp-list-table.posts .column-tags {
				width: 8%;
				overflow-wrap: anywhere;
			}
		}
	' );
} );

// Use the actual language slugs from Polylang; editors can rename them.
add_action( 'load-edit.php', static function () {
	if ( 'edit-post' !== get_current_screen()->id || ! function_exists( 'pll_languages_list' )
		|| ( ! empty( $_GET['post_status'] ) && 'all' !== $_GET['post_status'] )
		|| ! empty( $_GET['author'] ) || ! empty( $_GET['show_sticky'] )
		|| ( ! empty( $_GET['lang'] ) && 'all' !== $_GET['lang'] ) || pll_current_language() ) {
		return;
	}

	$source = '';
	$targets = array();
	$slugs = pll_languages_list();
	foreach ( pll_languages_list( array( 'fields' => 'locale' ) ) as $i => $locale ) {
		if ( 'zh_CN' === $locale ) {
			$source = $slugs[ $i ];
		} elseif ( preg_match( '/^en(?:_|$)/', $locale ) ) {
			$targets[ $slugs[ $i ] ] = 0;
		} elseif ( 'zh_TW' === $locale ) {
			$targets[ $slugs[ $i ] ] = 1;
		}
	}
	if ( ! $source || ! $targets ) {
		return;
	}
	asort( $targets );

	// Keep core's visibility, filters and sort order. Paginate families before loading post bodies.
	add_filter( 'posts_clauses_request', static function ( $clauses, $query ) {
		global $wpdb;
		if ( $query->is_main_query() && 'post' === $query->get( 'post_type' ) ) {
			$query->set( 'csvoprep_group_translations', true );
			$query->set( 'cache_results', false );
			$clauses['fields'] = "{$wpdb->posts}.ID";
			$clauses['limits'] = '';
		}
		return $clauses;
	}, 100, 2 );

	add_filter( 'posts_pre_query', static function ( $posts, $query ) use ( $source, $targets ) {
		global $wpdb;
		if ( null !== $posts || ! $query->get( 'csvoprep_group_translations' ) ) {
			return $posts;
		}

		$ids = wp_parse_id_list( $wpdb->get_col( $query->request ) );
		$roots = array_fill_keys( $ids, true );
		$children = array();
		update_object_term_cache( $ids, 'post' );
		foreach ( $ids as $id ) {
			$lang = pll_get_post_language( $id );
			if ( ! isset( $targets[ $lang ] ) ) {
				continue;
			}
			$parent = pll_get_post( $id, $source );
			if ( $parent && isset( $roots[ $parent ] ) ) {
				$children[ $parent ][ $lang ] = $id;
				unset( $roots[ $id ] );
			}
		}

		$per_page = max( 1, (int) $query->get( 'posts_per_page' ) );
		$page = max( 1, (int) $query->get( 'paged' ) );
		$query->found_posts = count( $roots );
		$query->max_num_pages = (int) ceil( $query->found_posts / $per_page );
		$page_ids = array();
		$child_selectors = array();
		foreach ( array_slice( array_keys( $roots ), ( $page - 1 ) * $per_page, $per_page ) as $id ) {
			$page_ids[] = $id;
			foreach ( array_intersect_key( $targets, $children[ $id ] ?? array() ) as $lang => $order ) {
				$child = $children[ $id ][ $lang ];
				$page_ids[] = $child;
				$child_selectors[] = '#post-' . (int) $child;
			}
		}

		if ( $child_selectors ) {
			// Stable row IDs also cover rows replaced by WordPress Quick Edit.
			add_action( 'admin_enqueue_scripts', static function () use ( $child_selectors ) {
				$row = '.wp-list-table.posts :is(' . implode( ',', $child_selectors ) . ')';
				wp_add_inline_style( 'list-tables', "
					$row td, $row th, $row .row-actions, $row .post-state { font-size: 12px; }
					$row .row-title { font-size: 13px !important; }
					$row .column-title { padding-inline-start: 2.25rem; }
				" );
			} );
		}

		_prime_post_caches( $page_ids );
		return array_map( 'get_post', $page_ids );
	}, 10, 2 );
} );
