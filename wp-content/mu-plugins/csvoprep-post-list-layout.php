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
		.wp-list-table.posts .csvoprep-translations {
			margin: 4px 0 0;
			padding-inline-start: 12px;
			border-inline-start: 1px solid #c3c4c7;
			font-size: 12px;
			font-weight: normal;
			line-height: 1.5;
			overflow-wrap: anywhere;
		}
		.wp-list-table.posts .csvoprep-translations li {
			margin: 2px 0;
		}
		.wp-list-table.posts .csvoprep-translations .language {
			margin-inline-end: 0.5em;
			color: #50575e;
		}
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
		$page_ids = array_slice( array_keys( $roots ), ( $page - 1 ) * $per_page, $per_page );
		$page_children = array_intersect_key( $children, array_flip( $page_ids ) );
		$visible_ids = $page_ids;
		foreach ( $page_children as $translations ) {
			$visible_ids = array_merge( $visible_ids, array_values( $translations ) );
		}
		_prime_post_caches( $visible_ids );

		if ( $page_children ) {
			// WordPress runs this filter inside the primary cell, just before the row actions.
			add_filter( 'post_row_actions', static function ( $actions, $post ) use ( $page_children, $targets ) {
				if ( empty( $page_children[ $post->ID ] ) ) {
					return $actions;
				}

				echo '<ul class="csvoprep-translations">';
				foreach ( array_intersect_key( $targets, $page_children[ $post->ID ] ) as $lang => $order ) {
					$id = $page_children[ $post->ID ][ $lang ];
					$label = pll_get_post_language( $id, 'name' );
					$title = get_post_field( 'post_title', $id, 'raw' );
					$title = '' === $title ? __( '(no title)' ) : $title;
					$url = get_edit_post_link( $id, 'raw' );
					echo '<li><span class="language">' . esc_html( $label ) . '</span>';
					if ( $url ) {
						echo '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>';
					} else {
						echo esc_html( $title );
					}
					echo '</li>';
				}
				echo '</ul>';
				return $actions;
			}, 10, 2 );

			add_action( 'admin_enqueue_scripts', static function () {
				// Quick Edit replaces the entire parent row with HTML from a separate request.
				wp_add_inline_script( 'inline-edit-post', <<<'JS'
jQuery(function () {
	const table = document.getElementById('the-list');
	if (!table) return;
	const translations = new Map();
	for (const list of table.querySelectorAll('.csvoprep-translations')) {
		translations.set(list.closest('tr').id, list);
	}
	new MutationObserver(function (changes) {
		for (const change of changes) {
			for (const row of change.addedNodes) {
				const list = translations.get(row.id);
				if (list && !row.contains(list)) {
					row.querySelector('.column-title > strong')?.after(list);
				}
			}
		}
	}).observe(table, {childList: true});
});
JS
				);
			} );
		}

		return array_map( 'get_post', $page_ids );
	}, 10, 2 );
} );
