<?php
/**
 * Plugin Name: CSVOPrep multilingual post list layout
 * Description: Keeps post titles readable alongside Polylang's translation columns.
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
