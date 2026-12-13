<?php
/**
 * Plugin Name: CSVOPrep 文章翻译工作簿
 * Description: 导出待翻译文章，校验并发布关联的英文和台湾繁体译文。
 * Version: 1.3.1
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
	wp_enqueue_script( 'csvoprep-translation-import', plugins_url( 'import.js', __FILE__ ), array(), '1.1.0', true );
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
	<h2>导入并发布译文</h2>
	<p>上传填好的 Excel，校验通过后直接发布新译文。已有草稿只同步分类和固定链接，已发布的译文会跳过。</p>
	<form id="csvoprep-import" enctype="multipart/form-data" method="post">
		<?php wp_nonce_field( 'csvoprep_translate', 'security' ); ?>
		<label>翻译工作簿 <input type="file" name="workbook" accept=".xlsx" required></label>
		<?php submit_button( '校验并发布译文', 'primary', 'submit', false ); ?>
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
	if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		throw new RuntimeException( '上传失败，请检查文件大小后重试。' );
	}
	return read_workbook( $file['tmp_name'] );
}

add_action( 'wp_ajax_csvoprep_translate_read', static function () {
	authorize();
	try {
		wp_send_json_success( read_upload( $_FILES['workbook'] ?? array() ) );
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
		if ( $id ) {
			$status = $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM $wpdb->posts WHERE ID = %d FOR UPDATE", $id ) );
			if ( 'draft' !== $status || ! current_user_can( 'edit_post', $id ) || pll_get_post_language( $id ) !== $lang ) {
				throw new RuntimeException( '译文已变更或无权编辑，请刷新后重试。' );
			}
		} else {
			$id = insert_linked_draft( $post, $lang, $fields );
		}
		sync_permalink( $post, $id, $lang );
		sync_categories( $post, $id, $lang );
		if ( null !== $description ) {
			$model = \AIOSEO\Plugin\Common\Models\Post::getPost( $id );
			$model->description = $description;
			$model->save();
			if ( $model->lastError || \AIOSEO\Plugin\Common\Models\Post::getPost( $id )->description !== $description ) {
				throw new RuntimeException( 'SEO 描述保存后核对失败。' );
			}
			do_action( 'aioseo_insert_post', $id );
		}
		if ( $publish ) {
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
				if ( $target && 'draft' === get_post_status( $target ) ) {
					save_translation( $post, $lang, $target );
					$outcome = 'synced';
					$message = "$label 已同步草稿 #$target 的分类和固定链接";
				} elseif ( $target ) {
					$outcome = 'existing';
					$message = "$label 已有译文，已跳过";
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
					$target = save_translation( $post, $lang, 0, $fields, $translated_seo, $publish );
					$outcome = $publish ? 'published' : 'created';
					$message = $publish ? "$label 已发布 #$target" : "$label 已创建草稿 #$target";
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
	try {
		$group = json_decode( wp_unslash( $_POST['article'] ?? '' ), true );
		wp_send_json_success( array_column( import_article( $group ), 'message' ) );
	} catch ( \Throwable $e ) {
		wp_send_json_error( $e->getMessage() );
	}
} );
