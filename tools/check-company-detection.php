<?php
/**
 * Run with php tools/check-company-detection.php. No database or site bootstrap.
 */
namespace CSVOPrep\Site;

if ( PHP_SAPI !== 'cli' ) {
	exit;
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
require ABSPATH . 'wp-includes/formatting.php';
require ABSPATH . 'wp-content/mu-plugins/csvoprep-company-detection.php';

$cases = array(
	'Nvidia OA 2027 NG 最新笔试真题分享' => 'Nvidia',
	'AMD OA面经' => 'AMD',
	'【2027】Snowflake SDE 面经' => 'Snowflake',
	'Jane Street SWE Interview' => 'Jane Street',
	'How I Passed the Acme Labs OA' => 'Acme Labs',
	'HackerRank Nvidia OA' => 'Nvidia',
	'腾讯笔试经验' => '腾讯',
	'Robinhood 27 NG OA' => 'Robinhood',
	'NVIDIA 2027 New Grad OA' => 'NVIDIA',
	'2027 NG Nvidia OA' => 'Nvidia',
	'A.I. Labs Interview' => 'A.I. Labs',
	'2027年英伟达笔试' => '英伟达',
	'新加坡 Shopee OA' => 'Shopee',
	'Nvidia 在线笔试' => 'Nvidia',
	'Nvidia | OA' => 'Nvidia',
	'How I passed the Snowflake coding interview' => 'Snowflake',
	'SDE Interview at Nvidia' => 'Nvidia',
	'Nvidia Summer Intern OA' => 'Nvidia',
	'Acme Labs Data Engineer 面经' => 'Acme Labs',
	'北美 37signals 招聘' => '37signals',
	'Johnson &amp; Johnson 技術面試' => 'Johnson & Johnson',
	'台灣積體電路 筆試' => '台灣積體電路',
	'Scale AI OA' => 'Scale AI',
	'北美大厂面试经验总结' => '',
	'HackerRank OA 高频算法题' => '',
	'CodeSignal Coding Test' => '',
	'OA 面试' => '',
	'SDE Interview' => '',
	'Coding 题目分享' => '',
	'How to prepare for OA' => '',
	'云计算面试指南' => '',
	'Stripe-like mock interview' => '',
	'System Design Interview' => '',
	'Frontend Interview' => '',
	'AI 面试' => '',
	'英语模拟面试' => '',
	'普通文章' => '',
);

$failed = 0;
foreach ( $cases as $title => $expected ) {
	$actual = company_candidate( $title );
	if ( $actual !== $expected ) {
		++$failed;
		fwrite( STDERR, "$title — expected [$expected], got [$actual]\n" );
	}
}
printf( "%d titles, %d failed\n", count( $cases ), $failed );
exit( $failed ? 1 : 0 );
