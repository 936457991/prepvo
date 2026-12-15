<?php
/**
 * One-time correction of the Google article published in the zh-tw section.
 */
namespace CSVOPrep\Site;
defined( 'ABSPATH' ) || exit;

add_action( 'wp', static function () {
	if ( ! is_single( 4016 ) || 'csvoprep.com' !== wp_parse_url( site_url(), PHP_URL_HOST ) ||
		! function_exists( 'pll_get_post_language' ) || 'zh-tw' !== pll_get_post_language( 4016 ) ) {
		return;
	}
	$post = get_post( 4016 );
	if ( ! str_contains( $post->post_title, '两道Coding' ) || ! str_contains( $post->post_content, '数组' ) ) {
		return;
	}
	$old = array( 'post_title' => $post->post_title, 'post_content' => $post->post_content, 'post_excerpt' => $post->post_excerpt );
	$convert = static function ( $text ) {
		return strtr( $text, array(
			'数组' => '陣列', '样例' => '範例', '成绩分档' => '成績分級', '复习' => '複習', '复杂度' => '複雜度',
			'双指针' => '雙指標', '指针' => '指標', '循环' => '迴圈', '遍历' => '走訪', '贪心' => '貪婪', '返回' => '回傳',
			'google 的oa不难，多加点case就可以进面' => '練習時可以多測幾組邊界案例', '联系' => '聯絡',
			'csvoprep' => 'CSVOPrep', '设有' => '假設有', '代码' => '程式碼', '备考建议' => '準備建議',
			'与' => '與', '专' => '專', '业' => '業', '两' => '兩', '个' => '個', '为' => '為', '么' => '麼', '习' => '習', '书' => '書', '于' => '於', '亩' => '畝', '们' => '們', '优' => '優', '会' => '會', '体' => '體', '内' => '內', '几' => '幾', '刚' => '剛', '别' => '別', '务' => '務', '单' => '單', '厂' => '廠', '历' => '歷', '参' => '參', '双' => '雙', '后' => '後', '吗' => '嗎', '国' => '國', '备' => '備', '复' => '復', '够' => '夠', '学' => '學', '对' => '對', '导' => '導', '尝' => '嘗', '尽' => '盡', '层' => '層', '帮' => '幫', '库' => '庫', '开' => '開', '当' => '當', '录' => '錄', '忆' => '憶', '总' => '總', '扫' => '掃', '据' => '據', '数' => '數', '断' => '斷', '时' => '時', '杂' => '雜', '来' => '來', '样' => '樣', '档' => '檔', '欢' => '歡', '没' => '沒', '点' => '點', '独' => '獨', '环' => '環', '种' => '種', '积' => '積', '组' => '組', '细' => '細', '经' => '經', '结' => '結', '给' => '給', '统' => '統', '继' => '繼', '绩' => '績', '续' => '續', '联' => '聯', '节' => '節', '觉' => '覺', '计' => '計', '议' => '議', '记' => '記', '设' => '設', '证' => '證', '试' => '試', '读' => '讀', '贪' => '貪', '辅' => '輔', '边' => '邊', '过' => '過', '还' => '還', '这' => '這', '进' => '進', '针' => '針', '钟' => '鐘', '销' => '銷', '间' => '間', '阅' => '閱', '难' => '難', '顺' => '順', '题' => '題', '额' => '額',
		) );
	};
	$content = implode( '', array_map( static function ( $part ) use ( $convert ) {
		return str_starts_with( $part, '<' ) ? $part : $convert( $part );
	}, wp_html_split( $old['post_content'] ) ) );
	$new = array(
		'post_title' => 'Google SWE Intern OA｜兩道程式題：成績分級與按順序讀完一本書',
		'post_content' => $content,
		'post_excerpt' => $convert( $old['post_excerpt'] ),
	);
	if ( ! add_option( 'csvoprep_tw_4016_before', $old, '', false ) ) {
		return;
	}
	global $wpdb;
	if ( $wpdb->update( $wpdb->posts, $new, array( 'ID' => 4016 ) + $old ) ) {
		clean_post_cache( 4016 );
		do_action( 'litespeed_purge', array( 'page', 'post' ) );
	}
}, 1 );
