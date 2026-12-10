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
			width: 100%;
			margin-block-start: 4px;
			border-inline-start: 1px solid #c3c4c7;
			border-spacing: 0;
			text-align: start;
		}
		.csvoprep-translations > tbody > tr.iedit > :not(.check-column, .column-title),
		.csvoprep-translations > tr.iedit > :not(.check-column, .column-title) { display: none; }
		.wp-list-table.posts .csvoprep-translations .check-column {
			padding: 4px;
			width: 20px;
			vertical-align: top;
		}
		.wp-list-table.posts .csvoprep-translations .check-column input { margin: 0; }
		.wp-list-table.posts .csvoprep-translations .column-title {
			padding: 3px 0;
			font-size: 12px;
			width: auto;
			overflow-wrap: anywhere;
		}
		.wp-list-table.posts .csvoprep-translations .row-title {
			font-size: 12px !important;
			font-weight: normal;
		}
		.csvoprep-translations .language { margin-inline-end: .5em; color: #50575e; }
		.wp-list-table.posts .csvoprep-translations .row-actions,
		.wp-list-table.posts .csvoprep-translations .editinline { font-size: 12px; }
		.wp-list-table.posts .csvoprep-translations .row-actions { position: static; }
		.csvoprep-translations .toggle-row { display: none; }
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

	// A translation sits inside its source row, so hovering it also hovers the source.
	add_action( 'admin_enqueue_scripts', static function () {
		wp_add_inline_style( 'list-tables', '
			#the-list tr.iedit > .column-primary > .row-actions {
				position: static;
			}
			@media (hover: hover) {
				#the-list tr.iedit > .column-primary > .row-actions {
					visibility: hidden;
				}
				#the-list tr.iedit:hover:not(:has(tr:hover)) > .column-primary > .row-actions,
				#the-list tr.iedit:has(:focus-visible):not(:has(tr :focus-visible)) > .column-primary > .row-actions {
					visibility: visible;
				}
			}
		' );
	} );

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
			add_filter( 'post_row_actions', static function ( $actions, $post ) use ( $page_children, $targets ) {
				global $wp_list_table;
				if ( empty( $page_children[ $post->ID ] ) ) {
					return $actions;
				}

				$labels = array();
				foreach ( array_intersect_key( $targets, $page_children[ $post->ID ] ) as $lang => $order ) {
					$id = $page_children[ $post->ID ][ $lang ];
					$labels[ $id ] = pll_get_post_language( $id, 'name' );
				}
				echo '<table class="csvoprep-translations" data-languages="' . esc_attr( wp_json_encode( $labels ) ) . '" aria-label="' . esc_attr( $post->post_title ) . '"><tbody>';
				foreach ( array_keys( $labels ) as $id ) {
					// Use the native row so capabilities, nonces, bulk selection and Quick Edit all target this translation.
					$wp_list_table->single_row( get_post( $id ) );
				}
				echo '</tbody></table>';
				setup_postdata( $post );
				return $actions;
			}, 10, 2 );

			add_action( 'admin_enqueue_scripts', static function () {
				wp_enqueue_script( 'csvoprep-translation-rows', plugins_url( 'csvoprep-translation-rows.js', __FILE__ ), array( 'inline-edit-post' ), '1.0', true );
			} );
		}

		return array_map( 'get_post', $page_ids );
	}, 10, 2 );
} );
