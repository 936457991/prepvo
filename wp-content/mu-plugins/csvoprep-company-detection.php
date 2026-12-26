<?php
/**
 * Plugin Name: CSVOPrep company name detection
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Only run on a publishing event. Never create terms while rendering a page.
function company_candidate( $title ) {
	$title = html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$title = trim( preg_replace( '/[\s\x{200B}]+/u', ' ', $title ) );
	// Strip leading dates, regions and recruiting labels before looking for a role.
	$title = preg_replace( '~^(?:[\s【】\[\]（()）:：|｜\-–—]|20\d{2}年?|\d{2}届|(?:NG|New Grad|US|USA|Canada|Singapore)\b|最新|分享|北美|新加坡|加拿大|美国|美國|海外)+~iu', '', $title );
	// English headlines can put the employer after the interview stage.
	$stage = 'OA\d*|VO\d*|SDE\d*|SWE\d*|MLE|NG|PE|PM|R\d+|summer intern|intern(?:ship)?|new grad(?:uate)?'
		. '|(?:software|frontend|backend|full[- ]?stack|data|platform|machine learning) engineer(?:ing)?'
		. '|data scien(?:ce|tist)|system design|online assessment|technical|phone|onsite|interview(?:s|ing)?'
		. '|coding|assessment|screen(?:ing)?|offer|(?:is )?hiring|recruitment|jobs?';
	$zh_stage = '笔试|筆試|面试|面試|面经|面經|电面|電面|在线测评|線上測驗|实习|實習|招聘|徵才|内推|校招|社招|秋招|春招|真题|真題';
	if ( preg_match( '~^(?:my )?(?:(?:' . $stage . ') )+(?:at|with|from) ([^|:：｜–—]+)~iu', $title, $match ) ) {
		$prefix = trim( $match[1] );
	} else {
		// Bound the candidate to the part before the first interview stage or role.
		$parts = preg_split( '~(?<![a-z])(?:' . $stage . ')(?![a-z])|' . $zh_stage . '~iu', $title, 2 );
		if ( count( $parts ) < 2 ) {
			return '';
		}
		$prefix = $parts[0];
	}
	$prefix = preg_replace( '~^(?:how i (?:passed|got|aced)(?: the)? |my |a tough |an? |the |preparing for |分享|最新|刚面完|剛面完|北美|美国|美國|海外|求职|求職|[\s【】\[\]（()）:：|｜\-–—])+~iu', '', $prefix );
	$prefix = preg_replace( '~(?:[’\']s|[\s:：|｜\[\]【】（）()·,，\-–—]|20\d{2}年?|\b\d{2}届|最新|的|北美|美国|美國|线上|線上|在线|技术|技術|秋招|春招)+$~iu', '', $prefix );
	$prefix = trim( preg_replace( '~\s+\d{2}(?:届)?$~u', '', $prefix ) );
	// A platform can describe the test without being the employer.
	$platform = 'hackerrank|hacker rank|codesignal|code signal|leetcode|codility|coderpad|karat|hirevue|牛客网?|力扣';
	$prefix = trim( preg_replace( '~(?<![a-z])(?:' . $platform . ')(?![a-z])~iu', ' ', $prefix ) );
	$generic = 'ai|ml|it|ds|faang|big tech|tech companies|online|virtual|onsite|summer|winter|fall|spring|英语|英语口语|英文|线上|線上|远程|遠端';
	$en_topics = 'oa|vo|sde|swe|ng|new|grad|bq|hr|coding|system design|frontend|backend|machine learning|data structures|data science'
		. '|algorithms?|practice|mock|test|questions?|top|big tech|tech|intern|engineer|software|round|final|behaviou?ral|design|pipeline'
		. '|guide|us|usa|how|to|for|at|vs|and|or|my|the|prep|tips|experience';
	$zh_topics = '大厂|大廠|公司|常见|常見|求职|求職|合集|指南|攻略|经验|經驗|算法|演算法|刷题|刷題|汇总|彙總|分享|准备|準備|岗位|職缺|程序员|工程师|工程師'
		. '|通用|平台|云计算|雲端運算|系统设计|系統設計|前端|后端|後端|数据库|資料庫|机器学习|機器學習|题库|題庫|如何|我的|常考|高频|高頻|面向|模拟|模擬|留学生|留學生';
	if ( preg_match( '~^(?:' . $generic . ')$|(?<![a-z0-9])(?:' . $en_topics . ')(?![a-z0-9])|' . $zh_topics . '~iu', $prefix ) ) {
		return '';
	}
	// Permit multiword brands, mixed case, punctuation and Chinese company names.
	if ( ! preg_match( '~^(?=.{2,64}$)(?=.*[\p{L}])[\p{L}\d][\p{L}\p{N}.\x27&+\-]*(?: [\p{L}\p{N}.&+\x27\-]+){0,4}$~uD', $prefix ) ) {
		return '';
	}
	return $prefix;
}

function identify_company( $title ) {
	$known = company_from_title( $title );
	if ( '' !== $known ) {
		return company_catalog()[ $known ]['id'];
	}
	$name = company_candidate( $title );
	if ( '' === $name ) {
		return 0;
	}
	$slug = sanitize_title( $name );
	if ( '' === $slug ) {
		return 0;
	}
	// Normalize spelling differences such as Snow Flake / Snowflake before insert.
	$compact = str_replace( '-', '', $slug );
	foreach ( company_catalog() as $key => $item ) {
		foreach ( array_merge( array( $key, $item['name'] ), $item['aliases'] ) as $alias ) {
			if ( str_replace( '-', '', sanitize_title( $alias ) ) === $compact ) {
				return $item['id'];
			}
		}
	}
	$term = wp_insert_term( wp_slash( $name ), COMPANY_TAX, array( 'slug' => $slug ) );
	if ( ! is_wp_error( $term ) ) {
		return (int) $term['term_id'];
	}
	// Concurrent publications can race between lookup and insertion.
	$existing = get_term_by( 'slug', $slug, COMPANY_TAX );
	if ( ! $existing && 'term_exists' === $term->get_error_code() ) {
		$existing = get_term( (int) $term->get_error_data(), COMPANY_TAX );
	}
	return $existing instanceof \WP_Term ? $existing->term_id : 0;
}
