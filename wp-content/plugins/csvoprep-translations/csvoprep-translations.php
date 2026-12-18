<?php
/**
 * Plugin Name: CSVOPrep 文章翻译工作簿
 * Description: 导出待翻译文章，校验并发布关联的英文和台湾繁体译文。
 * Version: 1.4.1
 * Requires at least: 6.9
 * Requires PHP: 7.4
 */
namespace CSVOPrep\Translations;

use RuntimeException;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/segments.php';
require_once __DIR__ . '/workbook.php';
require_once __DIR__ . '/rest.php';
require_once __DIR__ . '/draft-metadata.php';

const EXPORT_BATCH_SIZE = 10;

function languages() {
	if ( ! function_exists( 'pll_languages_list' ) ) {
		throw new RuntimeException( '请先启用 Polylang。' );
	}
	$slugs = pll_languages_list();
	$locales = pll_languages_list( array( 'fields' => 'locale' ) );
	$result = array();
	foreach ( $locales as $i => $locale ) {
		$key = str_replace( '-', '_', strtolower( $locale ) );
		if ( preg_match( '/^en(?:_|$)/', $key ) ) {
			if ( ! isset( $result['en'] ) || 'en_us' === $key ) {
				$result['en'] = $slugs[ $i ];
			}
		} elseif ( in_array( $key, array( 'zh_cn', 'zh_tw' ), true ) ) {
			$result[ $key ] = $slugs[ $i ];
		}
	}
	if ( count( $result ) !== 3 ) {
		throw new RuntimeException( '请在 Polylang 中配置简体中文（中国）、英文和繁体中文（台湾）。' );
	}
	return $result;
}

// Older imports already have their own editable content. Resolve their links on display
// so newly published target pages also become available without re-importing a workbook.
function translated_content_links( $content ) {
	if ( ! is_singular( 'post' ) || get_the_ID() !== get_queried_object_id() || false === stripos( $content, '<a' ) || ! function_exists( 'pll_get_post_language' ) ) {
		return $content;
	}
	$post = get_post();
	$locale = pll_get_post_language( $post->ID, 'locale' );
	if ( ! is_string( $locale ) || ! preg_match( '/^(?:en(?:[_-].*)?|zh[_-]TW)$/iD', $locale ) ) {
		return $content;
	}
	return localize_links( $content, $post, pll_get_post_language( $post->ID ) );
}

add_filter( 'the_content', __NAMESPACE__ . '\\translated_content_links', 8 );
add_filter( 'the_excerpt', __NAMESPACE__ . '\\translated_content_links', 8 );

function pending( $langs, $ids = array() ) {
	$args = array( 'post_type' => 'post', 'post_status' => 'publish', 'lang' => $langs['zh_cn'], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => false, 'fields' => 'ids' );
	if ( $ids ) {
		$args['post__in'] = $ids;
	}
	foreach ( get_posts( $args ) as $id ) {
		if ( pll_get_post_language( $id ) !== $langs['zh_cn'] || ! current_user_can( 'edit_post', $id ) ) {
			continue;
		}
		$en = pll_get_post( $id, $langs['en'] );
		$tw = pll_get_post( $id, $langs['zh_tw'] );
		if ( ! $en || ! $tw ) {
			yield $id => array( get_post( $id ), (bool) $en, (bool) $tw );
		}
	}
}

function authorize() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( '需要管理员权限。', '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'csvoprep_translate', 'security' );
}

add_action( 'admin_menu', static function () {
	add_management_page( '文章翻译', '文章翻译', 'manage_options', 'csvoprep-translations', __NAMESPACE__ . '\\admin_page' );
} );

function admin_page() {
	echo '<div class="wrap"><h1>文章翻译</h1>';
	try {
		$langs = languages();
		foreach ( array( 'zip', 'simplexml', 'mbstring', 'iconv' ) as $ext ) {
			if ( ! extension_loaded( $ext ) ) {
				throw new RuntimeException( "请启用 PHP 扩展 $ext。" );
			}
		}
	} catch ( RuntimeException $e ) {
		echo '<p>' . esc_html( $e->getMessage() ) . '</p></div>';
		return;
	}
	wp_enqueue_style( 'csvoprep-translation-import', plugins_url( 'import.css', __FILE__ ), array(), '1.4.0' );
	wp_enqueue_script( 'csvoprep-translation-import', plugins_url( 'import.js', __FILE__ ), array(), '1.4.1', true );
	$articles = iterator_to_array( pending( $langs ) );
	$batches = array_chunk( array_keys( $articles ), EXPORT_BATCH_SIZE );
	if ( $articles ) {
		wp_enqueue_script( 'csvoprep-translation-export', plugins_url( 'export.js', __FILE__ ), array(), '1.0.0', true );
	}
	?>
	<h2>导出待翻译文章</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'csvoprep_translate', 'security' ); ?>
		<input type="hidden" name="action" value="csvoprep_translate_export">
		<label for="csvoprep-source">简体原文</label>
		<select name="source" id="csvoprep-source">
			<option value="0">全部待翻译文章</option>
			<?php if ( $batches ) : ?>
				<optgroup label="<?php echo esc_attr( sprintf( '分批导出（每批最多 %d 篇）', EXPORT_BATCH_SIZE ) ); ?>">
					<?php foreach ( $batches as $index => $ids ) : ?>
						<option value="<?php echo esc_attr( 'batch:' . implode( ',', $ids ) ); ?>"><?php echo esc_html( sprintf( '第 %d 批（%d 篇）', $index + 1, count( $ids ) ) ); ?></option>
					<?php endforeach; ?>
				</optgroup>
			<?php endif; ?>
			<?php foreach ( $articles as list( $post ) ) : ?>
				<option value="<?php echo (int) $post->ID; ?>"><?php echo esc_html( $post->post_title ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( '下载 Excel', 'secondary', 'submit', false ); ?>
	</form>
	<?php if ( $articles ) : ?>
		<details class="card">
			<summary><strong>自选一批文章</strong></summary>
			<form id="csvoprep-custom-export" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-limit="<?php echo EXPORT_BATCH_SIZE; ?>">
				<input type="hidden" name="security" value="<?php echo esc_attr( wp_create_nonce( 'csvoprep_translate' ) ); ?>">
				<input type="hidden" name="action" value="csvoprep_translate_export">
				<input type="hidden" name="source" value="custom">
				<p role="status"><?php echo esc_html( sprintf( '已选 0 / %d 篇', EXPORT_BATCH_SIZE ) ); ?></p>
				<div class="wp-tab-panel" role="group" aria-label="待翻译文章">
					<ul class="categorychecklist">
						<?php foreach ( $articles as list( $post ) ) : ?>
							<li><label><input type="checkbox" name="articles[]" value="<?php echo (int) $post->ID; ?>"> <?php echo esc_html( $post->post_title ); ?></label></li>
						<?php endforeach; ?>
					</ul>
				</div>
				<p>
					<button type="submit" class="button">下载所选文章</button>
					<button type="reset" class="button">清空选择</button>
				</p>
			</form>
		</details>
	<?php endif; ?>
	<h2>导入译文</h2>
	<p>新译文校验通过后直接发布。重复导入会覆盖对应语言的标题、摘要、正文和 SEO 描述，草稿和已发布文章均保留原状态。</p>
	<p>只更新一种语言时，另一列请整列留空或保留「已有译文」。</p>
	<form id="csvoprep-import" enctype="multipart/form-data" method="post">
		<input type="hidden" name="security" value="<?php echo esc_attr( wp_create_nonce( 'csvoprep_translate' ) ); ?>">
		<label class="csvoprep-drop">
			<strong>将翻译工作簿拖到这里，或点击选择文件</strong>
			<span class="description">一次选择一个 .xlsx 文件，可重复上传同名文件</span>
			<input type="file" name="workbook" accept=".xlsx" required>
		</label>
		<?php submit_button( '校验并导入译文', 'primary', 'csvoprep-submit-import', false ); ?>
	</form>
	<p id="csvoprep-status" role="status"></p><ul id="csvoprep-results"></ul></div>
	<?php
}

add_action( 'admin_post_csvoprep_translate_export', static function () {
	authorize();
	try {
		$source = $_POST['source'] ?? '0';
		$filename = 'csvoprep-translations-' . gmdate( 'Y-m-d' );
		if ( ! is_string( $source ) ) {
			throw new RuntimeException( '请选择有效的导出范围。' );
		}
		$custom = 'custom' === $source;
		if ( $custom || 0 === strpos( $source, 'batch:' ) ) {
			$ids = $custom ? ( $_POST['articles'] ?? array() ) : explode( ',', substr( $source, strlen( 'batch:' ) ) );
			if ( ! is_array( $ids ) || ! $ids || count( $ids ) > EXPORT_BATCH_SIZE ) {
				throw new RuntimeException( sprintf( '请选择 1 至 %d 篇待翻译文章。', EXPORT_BATCH_SIZE ) );
			}
			foreach ( $ids as $id ) {
				if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]*$/D', $id ) ) {
					throw new RuntimeException( '请选择有效的待翻译文章。' );
				}
			}
			$ids = wp_parse_id_list( $ids );
			$filename .= ( $custom ? '-selected-' : '-batch-' ) . min( $ids ) . '-' . max( $ids );
		} elseif ( '0' === $source ) {
			$ids = array();
		} elseif ( ctype_digit( $source ) ) {
			$ids = array( absint( $source ) );
		} else {
			throw new RuntimeException( '请选择有效的导出范围。' );
		}
		$book = workbook( pending( languages(), $ids ) );
		$book->downloadAs( $filename . '.xlsx' );
		exit;
	} catch ( \Throwable $e ) {
		wp_die( esc_html( $e->getMessage() ) );
	}
} );

function read_upload( $file ) {
	if ( in_array( $file['error'] ?? null, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
		throw new RuntimeException( '工作簿超过服务器上传大小限制，请分批导入。' );
	}
	if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		throw new RuntimeException( '上传失败，请检查文件大小后重试。' );
	}
	// admin-ajax.php and REST skip the normal admin.php memory adjustment.
	wp_raise_memory_limit( 'admin' );
	return read_workbook( $file['tmp_name'] );
}

add_action( 'wp_ajax_csvoprep_translate_read', static function () {
	authorize();
	try {
		$articles = read_upload( $_FILES['workbook'] ?? array() );
		wp_send_json_success( $articles, null, JSON_UNESCAPED_UNICODE );
	} catch ( \Throwable $e ) {
		wp_send_json_error( $e->getMessage() );
	}
} );

function insert_linked_draft( $post, $lang, $fields ) {
	$data = $fields + array(
		'post_type' => 'post', 'post_status' => 'draft', 'post_author' => $post->post_author,
		'comment_status' => $post->comment_status, 'ping_status' => $post->ping_status,
		'post_password' => $post->post_password,
	);
	$id = wp_insert_post( wp_slash( $data ), true );
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	pll_set_post_language( $id, $lang );
	$translations = pll_get_post_translations( $post->ID );
	$translations[ pll_get_post_language( $post->ID ) ] = $post->ID;
	$translations[ $lang ] = $id;
	pll_save_post_translations( $translations );
	if ( pll_get_post_language( $id ) !== $lang || (int) pll_get_post( $post->ID, $lang ) !== $id ) {
		throw new RuntimeException( '关联译文失败。' );
	}
	if ( get_post_thumbnail_id( $post ) ) {
		set_post_thumbnail( $id, get_post_thumbnail_id( $post ) );
	}
	$term_ids = wp_get_object_terms( $post->ID, 'post_tag', array( 'fields' => 'ids', 'lang' => '' ) );
	if ( is_wp_error( $term_ids ) ) {
		throw new RuntimeException( $term_ids->get_error_message() );
	}
	if ( pll_is_translated_taxonomy( 'post_tag' ) ) {
		$term_ids = array_filter( array_map( static function ( $term ) use ( $lang ) {
			return pll_get_term( $term, $lang );
		}, $term_ids ) );
	}
	if ( $term_ids ) {
		$saved = wp_set_object_terms( $id, array_map( 'intval', $term_ids ), 'post_tag' );
		if ( is_wp_error( $saved ) ) {
			throw new RuntimeException( $saved->get_error_message() );
		}
	}
	return $id;
}

function save_translation( $post, $lang, $id, $fields = array(), $description = null, $publish = false ) {
	global $wpdb, $permalink_manager_uris;
	if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
		throw new RuntimeException( '无法开始保存译文。' );
	}
	try {
		// PM saves one option for the entire site. Refresh it after acquiring the lock.
		$option = $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name = 'permalink-manager-uris' FOR UPDATE" );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( '无法读取 Permalink Manager 路径。' );
		}
		$permalink_manager_uris = (array) maybe_unserialize( $option );
		$existing = (bool) $id;
		if ( $existing ) {
			$status = $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM $wpdb->posts WHERE ID = %d FOR UPDATE", $id ) );
			$allowed = $publish ? array( 'draft', 'publish' ) : array( 'draft' );
			if ( ! in_array( $status, $allowed, true ) || ! current_user_can( 'edit_post', $id ) ||
				pll_get_post_language( $id ) !== $lang || (int) pll_get_post( $post->ID, $lang ) !== $id ) {
				throw new RuntimeException( '译文已变更或无权编辑，请刷新后重试。' );
			}
			if ( $fields ) {
				$updated = wp_update_post( wp_slash( array( 'ID' => $id ) + $fields ), true );
				if ( is_wp_error( $updated ) ) {
					throw new RuntimeException( $updated->get_error_message() );
				}
				if ( ! $updated || get_post_status( $id ) !== $status ) {
					throw new RuntimeException( '更新译文失败或发布状态发生变化。' );
				}
			}
		} else {
			$id = insert_linked_draft( $post, $lang, $fields );
		}
		if ( ! $existing || 'draft' === $status ) {
			sync_permalink( $post, $id, $lang );
			sync_categories( $post, $id, $lang );
		}
		if ( null !== $description ) {
			$model = \AIOSEO\Plugin\Common\Models\Post::getPost( $id );
			$model->description = $description;
			$model->save();
			if ( $model->lastError || \AIOSEO\Plugin\Common\Models\Post::getPost( $id )->description !== $description ) {
				throw new RuntimeException( 'SEO 描述保存后核对失败。' );
			}
			do_action( 'aioseo_insert_post', $id );
		}
		if ( $publish && ! $existing ) {
			// Publish after the language, categories, permalink and SEO metadata are ready.
			$updated = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
			if ( is_wp_error( $updated ) ) {
				throw new RuntimeException( $updated->get_error_message() );
			}
			if ( ! $updated || 'publish' !== get_post_status( $id ) ) {
				throw new RuntimeException( '译文未能发布，请重试。' );
			}
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			throw new RuntimeException( '保存译文失败。' );
		}
		return $id;
	} catch ( \Throwable $e ) {
		$wpdb->query( 'ROLLBACK' );
		wp_cache_delete( 'permalink-manager-uris', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$permalink_manager_uris = (array) get_option( 'permalink-manager-uris', array() );
		clean_post_cache( $post->ID );
		if ( is_int( $id ) && $id ) {
			clean_post_cache( $id );
			clean_object_term_cache( $id, 'post' );
		}
		throw $e;
	}
}

function update_translation( $post, $lang, $target, $segments, $fields, $description ) {
	// Leave fields with no source segments (e.g. a manual excerpt) alone.
	$fields = array_intersect_key( $fields, array_flip( array_column( $segments, 'field' ) ) );
	$current = get_post( $target, ARRAY_A );
	if ( ! $current || ! current_user_can( 'edit_post', $target ) ) {
		throw new RuntimeException( '译文不存在或无权编辑。' );
	}
	$changes = array_diff_assoc( $fields, $current );
	if ( null !== $description && \AIOSEO\Plugin\Common\Models\Post::getPost( $target )->description === $description ) {
		$description = null;
	}
	if ( ! $changes && null === $description ) {
		if ( 'draft' === $current['post_status'] ) {
			save_translation( $post, $lang, $target );
		}
		return false;
	}
	save_translation( $post, $lang, $target, $changes, $description, true );
	return true;
}

function import_article( $group, $publish = true ) {
	global $wpdb;
	if ( $publish && ! current_user_can( get_post_type_object( 'post' )->cap->publish_posts ) ) {
		throw new RuntimeException( '当前账号没有发布文章的权限。' );
	}
	$langs = languages();
	$id = absint( $group['id'] ?? 0 );
	if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
		throw new RuntimeException( '文章不存在或无权编辑。' );
	}
	$lock = 'csvoprep-' . md5( DB_NAME . ':' . $wpdb->prefix );
	if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
		throw new RuntimeException( '文章正在处理或数据库锁不可用，请稍后重试。' );
	}
	try {
		clean_post_cache( $id );
		$post = get_post( $id );
		if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || pll_get_post_language( $id ) !== $langs['zh_cn'] ) {
			throw new RuntimeException( '找不到对应的已发布简体原文。' );
		}
		$hash = $group['hash'] ?? '';
		$modern = 0 === strpos( $hash, 'v2:' );
		if ( 0 === strpos( $hash, 'unavailable:' ) ) {
			throw new RuntimeException( 'SEO 描述未取得，请启用 AIOSEO 并从后台重新导出。' );
		}
		$description = $modern ? post_description( $post ) : null;
		if ( $modern && null === $description ) {
			throw new RuntimeException( '请先启用 AIOSEO，再导入新版工作簿。' );
		}
		$source_hash = fingerprint( $post );
		if ( ( $modern ? seo_fingerprint( $source_hash, $description ) : $source_hash ) !== $hash ) {
			throw new RuntimeException( '原文或 SEO 描述已变更，请重新导出此文章。' );
		}
		$segments = segments( $post );
		$rows = $group['rows'] ?? array();
		$seo = null;
		if ( $modern && '' !== $description ) {
			$seo = $rows['SEO'] ?? null;
			if ( ! is_array( $seo ) || count( $seo ) !== 6 || (int) $seo[0] !== $id || 'SEO' !== $seo[1] || 'SEO 描述' !== $seo[2] || $description !== $seo[3] ) {
				throw new RuntimeException( 'SEO 描述行缺失或与原文不符。' );
			}
			unset( $rows['SEO'] );
		}
		if ( ! $segments || count( $segments ) !== count( $rows ) ) {
			throw new RuntimeException( '文章片段数量不匹配，请核对工作簿。' );
		}
		foreach ( $segments as $key => $segment ) {
			$row = $rows[ $key ] ?? null;
			if ( ! is_array( $row ) || count( $row ) !== 6 || (int) $row[0] !== $id || $row[1] !== $key || $row[2] !== $segment['label'] || $row[3] !== $segment['text'] || ! is_string( $row[4] ) || ! is_string( $row[5] ) ) {
				throw new RuntimeException( "$key 原文或标识不匹配，请重新导出。" );
			}
		}
		$status = array();
		foreach ( array( 'en' => 4, 'zh_tw' => 5 ) as $locale => $column ) {
			$label = HEADERS[ $column ];
			$lang = $langs[ $locale ];
			$target = (int) pll_get_post( $id, $lang );
			try {
				$state = $target ? get_post_status( $target ) : false;
				// The draft REST endpoint must never overwrite an existing translation.
				$values = array_map( 'trim', array_column( $rows, $column ) );
				$replace = $target && $publish && in_array( $state, array( 'draft', 'publish' ), true ) &&
					array_diff( $values, array( '', DONE ) );
				if ( ! $replace && 'draft' === $state ) {
					save_translation( $post, $lang, $target );
					$outcome = 'synced';
					$message = "$label 已同步草稿 #$target 的分类和固定链接";
				} elseif ( ! $replace && $target ) {
					$outcome = 'existing';
					$message = "$label 已保留译文 #$target";
				} else {
					$fields = translated_fields( $post, $segments, $rows, $column );
					$translated_seo = null;
					if ( $seo ) {
						$translated_seo = sanitize_textarea_field( $seo[ $column ] ?? '' );
						if ( '' === $translated_seo || DONE === $translated_seo ) {
							throw new RuntimeException( "文章 #$id 缺少 SEO 描述译文。" );
						}
					}
					if ( $modern ) {
						foreach ( array( 'post_content', 'post_excerpt' ) as $field ) {
							$fields[ $field ] = localize_links( $fields[ $field ], $post, $lang );
						}
					}
					if ( $target ) {
						if ( update_translation( $post, $lang, $target, $segments, $fields, $translated_seo ) ) {
							$outcome = 'updated';
							$message = 'draft' === $state ? "$label 已更新草稿 #$target" : "$label 已更新译文 #{$target}（已发布）";
						} else {
							$outcome = 'existing';
							$message = "$label 译文 #$target 内容无变化";
						}
					} else {
						$target = save_translation( $post, $lang, 0, $fields, $translated_seo, $publish );
						$outcome = $publish ? 'published' : 'created';
						$message = $publish ? "$label 已发布 #$target" : "$label 已创建草稿 #$target";
					}
				}
				$status[ $locale ] = array(
					'outcome' => $outcome, 'message' => $message,
					'post_id' => $target, 'post_status' => get_post_status( $target ),
					'preview_url' => get_preview_post_link( $target ),
				);
			} catch ( RuntimeException $e ) {
				$status[ $locale ] = array( 'outcome' => 'error', 'message' => "$label " . $e->getMessage() );
			}
		}
		return $status;
	} finally {
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

add_action( 'wp_ajax_csvoprep_translate_article', static function () {
	authorize();
	wp_raise_memory_limit( 'admin' );
	try {
		$group = json_decode( wp_unslash( $_POST['article'] ?? '' ), true );
		wp_send_json_success( array_column( import_article( $group ), 'message' ) );
	} catch ( \Throwable $e ) {
		wp_send_json_error( $e->getMessage() );
	}
} );
