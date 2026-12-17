<?php
/**
 * Plugin Name: CSVOPrep multilingual post list layout
 * Description: Groups translations under the original in the All views for posts and pages.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_enqueue_scripts', static function ( $hook_suffix ) {
	if ( 'edit.php' !== $hook_suffix || ! in_array( get_current_screen()->id, array( 'edit-post', 'edit-page' ), true ) || ! defined( 'POLYLANG_VERSION' ) ) {
		return;
	}

	wp_add_inline_style( 'list-tables', '
		.csvoprep-page-translations > summary {
			cursor: pointer;
			color: #2271b1;
			width: fit-content;
			font-size: 13px;
			line-height: 1.65;
			padding-block: 5px;
		}
		.csvoprep-page-translations > summary:hover { text-decoration: underline; }
		.wp-list-table .csvoprep-translations {
			width: 100%;
			table-layout: fixed;
			margin-block-start: 4px;
			border-inline-start: 2px solid #c3d6eb;
			border-spacing: 0;
			text-align: start;
		}
		.csvoprep-translations > tbody > tr.iedit > :not(.check-column, .column-title),
		.csvoprep-translations > tr.iedit > :not(.check-column, .column-title) { display: none; }
		.wp-list-table .csvoprep-translations .check-column {
			padding: 5px 6px 2px;
			width: 22px;
			vertical-align: top;
		}
		.wp-list-table .csvoprep-translations .check-column input { margin: 0; }
		.wp-list-table .csvoprep-translations .column-title {
			padding: 3px 0 2px;
			font-size: 13px;
			width: auto;
			vertical-align: top;
			overflow-wrap: anywhere;
		}
		.wp-list-table .csvoprep-translations .row-title {
			font-size: 13px !important;
			line-height: 1.45;
			font-weight: normal;
		}
		.csvoprep-translations .language {
			display: inline-block;
			margin-inline-end: .5em;
			padding: 1px 5px;
			border-radius: 4px;
			background: #e2edf8;
			color: #234561;
			font-size: 12px;
			line-height: 1.45;
		}
		.wp-list-table .csvoprep-translations .row-actions,
		.wp-list-table .csvoprep-translations .editinline { font-size: 12px; }
		.wp-list-table .csvoprep-translations .row-actions { position: static; }
		.csvoprep-translations .toggle-row { display: none; }
		@media screen and (min-width: 783px) {
			.wp-list-table.posts {
				table-layout: auto;
			}
			/* The nested table only needs a checkbox and the remaining width for its title. */
			.wp-list-table.posts > :is(thead, tbody, tfoot) > tr > .column-title {
				width: 32%;
			}
			.wp-list-table.posts > tbody > tr > td.column-title > strong {
				contain: inline-size;
			}
			.wp-list-table.posts > tbody > tr > td.column-title > strong > :first-child:is(.row-title, span) {
				display: inline-block;
				max-width: 100%;
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
				vertical-align: bottom;
			}
			.wp-list-table.posts > tbody > tr > td.column-title > strong > :first-child:is(.row-title, span):is(:hover, :focus) {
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
	$screen = get_current_screen();
	if ( ! in_array( $screen->id, array( 'edit-post', 'edit-page' ), true ) || ! function_exists( 'pll_languages_list' )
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
	$post_type = $screen->post_type;
	add_filter( 'posts_clauses_request', static function ( $clauses, $query ) use ( $post_type ) {
		global $wpdb;
		if ( $query->is_main_query() && $post_type === $query->get( 'post_type' ) ) {
			$query->set( 'csvoprep_group_translations', true );
			$query->set( 'cache_results', false );
			if ( 'id=>parent' !== $query->get( 'fields' ) ) {
				$clauses['fields'] = "{$wpdb->posts}.ID";
			}
			$clauses['limits'] = '';
		}
		return $clauses;
	}, 100, 2 );

	add_filter( 'posts_pre_query', static function ( $posts, $query ) use ( $source, $targets, $post_type ) {
		global $wpdb;
		if ( null !== $posts || ! $query->get( 'csvoprep_group_translations' ) ) {
			return $posts;
		}

		$hierarchical = 'id=>parent' === $query->get( 'fields' );
		if ( $hierarchical ) {
			// WordPress builds the page tree and paginates it after the query.
			$pages = $wpdb->get_results( $query->request, OBJECT_K );
			$ids = array_keys( $pages );
		} else {
			$ids = wp_parse_id_list( $wpdb->get_col( $query->request ) );
		}
		$roots = array_fill_keys( $ids, true );
		$children = array();
		update_object_term_cache( $ids, $post_type );
		foreach ( $ids as $id ) {
			$lang = pll_get_post_language( $id );
			if ( ! isset( $targets[ $lang ] ) ) {
				continue;
			}
			$parent = pll_get_post( $id, $source );
			if ( $parent && $parent !== $id && isset( $roots[ $parent ] ) && ! isset( $children[ $parent ][ $lang ] ) ) {
				$children[ $parent ][ $lang ] = $id;
				unset( $roots[ $id ] );
			}
		}

		if ( ! $hierarchical ) {
			$per_page = max( 1, (int) $query->get( 'posts_per_page' ) );
			$page = max( 1, (int) $query->get( 'paged' ) );
			$query->found_posts = count( $roots );
			$query->max_num_pages = (int) ceil( $query->found_posts / $per_page );
			$page_ids = array_slice( array_keys( $roots ), ( $page - 1 ) * $per_page, $per_page );
			$children = array_intersect_key( $children, array_flip( $page_ids ) );
			$visible_ids = $page_ids;
			foreach ( $children as $translations ) {
				$visible_ids = array_merge( $visible_ids, array_values( $translations ) );
			}
			_prime_post_caches( $visible_ids );
		}

		if ( $children ) {
			add_filter( $post_type . '_row_actions', static function ( $actions, $post ) use ( $children, $targets, $hierarchical ) {
				global $wp_list_table;
				if ( empty( $children[ $post->ID ] ) ) {
					return $actions;
				}

				$labels = array();
				foreach ( array_intersect_key( $targets, $children[ $post->ID ] ) as $lang => $order ) {
					$id = $children[ $post->ID ][ $lang ];
					$labels[ $id ] = pll_get_post_language( $id, 'name' );
				}
				if ( $hierarchical ) {
					_prime_post_caches( array_keys( $labels ) );
				}
				echo '<details class="csvoprep-page-translations"><summary>' . esc_html( implode( ' · ', $labels ) ) . '</summary>';
				echo '<table class="csvoprep-translations" data-languages="' . esc_attr( wp_json_encode( $labels ) ) . '" aria-label="' . esc_attr( $post->post_title ) . '"><tbody>';
				foreach ( array_keys( $labels ) as $id ) {
					// Use the native row so capabilities, nonces, bulk selection and Quick Edit all target this translation.
					$wp_list_table->single_row( get_post( $id ) );
				}
				echo '</tbody></table></details>';
				setup_postdata( $post );
				return $actions;
			}, 10, 2 );

			add_action( 'admin_enqueue_scripts', static function () {
				wp_enqueue_script( 'csvoprep-translation-rows', plugins_url( 'csvoprep-translation-rows.js', __FILE__ ), array( 'inline-edit-post' ), filemtime( __DIR__ . '/csvoprep-translation-rows.js' ), true );
			} );
		}

		return $hierarchical ? array_values( array_intersect_key( $pages, $roots ) ) : array_map( 'get_post', $page_ids );
	}, 10, 2 );
} );
