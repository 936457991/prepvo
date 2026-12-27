<?php
/**
 * Plugin Name: CSVOPrep company assignment on publication
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

final class Company_Assignment {
	const MODE = '_cs_company_mode';

	// Only writes made by this class bypass the editor-change listener.
	private static $writing = array();
	private static $pending = array();
	private static $removals = array();

	private static function visible( $post ) {
		return $post && 'post' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password;
	}

	private static function terms( $id ) {
		$ids = wp_get_object_terms( $id, COMPANY_TAX, array( 'fields' => 'ids', 'update_term_meta_cache' => false ) );
		if ( is_wp_error( $ids ) ) {
			return null;
		}
		$ids = array_map( 'intval', $ids );
		sort( $ids );
		return $ids;
	}

	// Manual choices carry a timestamp so the most recent correction can be
	// inherited by a later translation. Untagged pre-existing selections win
	// over detection but never override a newer explicit edit.
	private static function manual_time( $id, $ids ) {
		$mode = get_post_meta( $id, self::MODE, true );
		if ( '' === $mode && $ids ) {
			return 1;
		}
		return str_starts_with( $mode, 'manual:' ) ? (float) substr( $mode, 7 ) : 0;
	}

	private static function assign( $id, $ids, $mode ) {
		$old = self::terms( $id );
		if ( null === $old ) {
			return;
		}
		if ( $old !== $ids ) {
			self::$writing[ $id ] = true;
			try {
				$result = wp_set_object_terms( $id, $ids, COMPANY_TAX );
				if ( is_wp_error( $result ) ) {
					return;
				}
			} finally {
				unset( self::$writing[ $id ] );
			}
		}
		if ( update_post_meta( $id, self::MODE, $mode ) ) {
			refresh_company_pages( $id );
		}
	}

	private static function reconcile( $id, $detect = false ) {
		if ( ! self::visible( get_post( $id ) ) ) {
			return;
		}
		$group = function_exists( 'pll_get_post_translations' ) ? pll_get_post_translations( $id ) : array();
		$members = array_unique( array_merge( array( $id ), array_map( 'intval', array_values( $group ) ) ) );
		$auto = array();
		$latest = 0;
		$chosen = array();
		foreach ( $members as $member ) {
			if ( ! self::visible( get_post( $member ) ) ) {
				continue;
			}
			$terms = self::terms( $member );
			if ( null === $terms ) {
				return;
			}
			$manual = self::manual_time( $member, $terms );
			if ( ! $manual ) {
				$auto[ $member ] = $terms;
			} elseif ( $manual > $latest ) {
				$chosen = $terms;
				$latest = $manual;
			}
		}
		if ( ! $auto ) {
			return;
		}
		if ( ! $latest ) {
			// Use a stable source even when a translation is published first.
			$source = $id;
			foreach ( array( 'zh', 'en', 'zh-tw' ) as $lang ) {
				if ( isset( $group[ $lang ], $auto[ $group[ $lang ] ] ) ) {
					$source = (int) $group[ $lang ];
					break;
				}
			}
			// When the last manual override is released, the source may still
			// carry its inherited value. Re-evaluate the original title then.
			$inherited = 'inherited' === get_post_meta( $source, self::MODE, true );
			$chosen = $inherited ? array() : $auto[ $source ];
			// A translation cannot rename the source company. An unrecognized
			// replacement title also must not discard an existing association.
			if ( ! $chosen || ( $detect && $source === $id ) ) {
				$term = identify_company( get_post_field( 'post_title', $source, 'raw' ) );
				if ( $term ) {
					$chosen = array( $term );
				}
			}
			if ( ! $chosen && ! $inherited ) {
				return;
			}
		}
		foreach ( array_keys( $auto ) as $member ) {
			self::assign( $member, $chosen, $latest ? 'inherited' : 'auto' );
		}
	}

	// wp_remove_object_terms() can be called directly or within a replacement.
	// Wait for the final selection and ignore removals caused by deleting a post.
	public static function before_removal( $id, $tt_ids, $taxonomy ) {
		if ( COMPANY_TAX === $taxonomy && ! isset( self::$writing[ $id ] ) && 'post' === get_post_type( $id ) ) {
			self::$removals[ $id ] ??= self::terms( $id );
		}
	}

	private static function finish_removal( $id ) {
		$previous = self::$removals[ $id ] ?? null;
		unset( self::$removals[ $id ] );
		if ( $previous && get_post( $id ) && self::terms( $id ) !== $previous ) {
			refresh_company_pages( $id );
			self::manual_change( $id );
		}
	}

	private static function manual_change( $id ) {
		update_post_meta( $id, self::MODE, 'manual:' . sprintf( '%.6F', microtime( true ) ) );
		self::reconcile( $id );
	}

	public static function terms_changed( $id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		if ( 'post_translations' === $taxonomy ) {
			// Polylang attaches the members sequentially. Read the completed group.
			self::$pending[ $id ] = true;
			return;
		}
		if ( COMPANY_TAX !== $taxonomy || isset( self::$writing[ $id ] ) || 'post' !== get_post_type( $id ) ) {
			return;
		}
		if ( ! array_diff( $tt_ids, $old_tt_ids ) && ( $append || ! array_diff( $old_tt_ids, $tt_ids ) ) ) {
			self::finish_removal( $id );
			return; // Classic editor and REST can submit the unchanged selection.
		}
		unset( self::$removals[ $id ] );
		self::manual_change( $id );
	}

	public static function finish_translations() {
		foreach ( array_keys( self::$removals ) as $id ) {
			self::finish_removal( $id );
		}
		$pending = self::$pending;
		self::$pending = array();
		foreach ( array_keys( $pending ) as $id ) {
			self::reconcile( $id );
		}
	}

	public static function saved( $id, $post, $update, $before ) {
		if ( 'post' !== $post->post_type || wp_is_post_autosave( $id ) ) {
			return;
		}
		self::finish_removal( $id );
		$action = $_POST['cs_company_action'] ?? '';
		$nonce = $_POST['cs_company_control_nonce'] ?? '';
		$control = false;
		if ( in_array( $action, array( 'restore', 'clear' ), true ) && is_string( $nonce ) &&
			wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'cs_company_control_' . $id ) &&
			current_user_can( 'edit_post', $id ) && current_user_can( get_taxonomy( COMPANY_TAX )->cap->assign_terms ) ) {
			$control = true;
			self::assign( $id, array(), 'restore' === $action ? 'auto' : 'manual:' . sprintf( '%.6F', microtime( true ) ) );
		}
		if ( ! self::visible( $post ) ) {
			return;
		}
		$publish = ! self::visible( $before );
		$changed = ! $publish && $post->post_title !== $before->post_title;
		if ( $publish || $changed || $control ) {
			self::reconcile( $id, true );
		}
	}

	public static function controls( $post ) {
		$terms = self::terms( $post->ID );
		$manual = self::manual_time( $post->ID, $terms );
		$status = $manual ? ( $terms ? '手动指定' : '手动清空' ) : '自动识别';
		if ( 'inherited' === get_post_meta( $post->ID, self::MODE, true ) ) {
			$status = '跟随其他语言的人工设置';
		}
		wp_nonce_field( 'cs_company_control_' . $post->ID, 'cs_company_control_nonce' );
		echo '<p>当前状态为<strong>' . esc_html( $status ) . '</strong>。</p>';
		echo '<p>在“公司”中更改或清空选择后，系统会保留人工设置，并同步到未手动指定的译文。</p>';
		echo '<label for="cs-company-action">下次保存文章时</label>
			<select id="cs-company-action" name="cs_company_action" class="widefat">
				<option value="">保留当前设置</option>
				<option value="restore">恢复自动识别</option>
				<option value="clear">清空并保持无公司</option>
			</select>';
	}
}

add_action( 'wp_after_insert_post', array( Company_Assignment::class, 'saved' ), 30, 4 );
add_action( 'delete_term_relationships', array( Company_Assignment::class, 'before_removal' ), 10, 3 );
add_action( 'set_object_terms', array( Company_Assignment::class, 'terms_changed' ), 20, 6 );
add_action( 'shutdown', array( Company_Assignment::class, 'finish_translations' ), -5 );
add_action( 'add_meta_boxes_post', static function () {
	add_meta_box( 'cs-company-controls', '公司归类', array( Company_Assignment::class, 'controls' ), 'post', 'side' );
} );

// A copied selection must never become a manual lock on a new translation.
add_filter( 'pll_copy_taxonomies', static fn( $tax ) => array_diff( $tax, array( COMPANY_TAX ) ), 99 );
add_filter( 'pll_copy_post_metas', static fn( $keys ) => array_diff( $keys, array( Company_Assignment::MODE ) ), 99 );
