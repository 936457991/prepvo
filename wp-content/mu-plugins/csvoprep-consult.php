<?php
/**
 * Plugin Name: CSVOPrep consultation links
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

function ask_button( $text, $context ) {
	return sprintf(
		'<a class="cs-ask" data-contact="%s" href="%s">%s</a>',
		esc_attr( $context ), esc_url( local_url( 'contact_us/' ) ), esc_html( $text )
	);
}

function pricing_content( $html ) {
	$html = strtr( $html, array(
		'专业提供 <strong>在线评测（OA）服务</strong>，确保所有测试用例 100% 通过，不通过所有测试用例不收费。' => '通过限时练习、代码讲解和测试用例复盘，准备在线笔试。未通过全部测试用例不收费，预约前请确认适用范围和验收方式。',
		'，确保通过所有Test Case' => '，重点练习边界条件和复杂度分析。',
		'全套包过套餐' => '全程求职辅导',
		'帮助您效果远超AI，在面试中脱颖而出！' => '通过模拟面试和复盘，练习表达思路、处理追问和解释技术取舍。',
		'详情可参考 ' => '查看',
		'>参考</a>' => '>服务说明</a>',
		'max-width: max-width:' => 'max-width:',
	) );
	$labels = array(
		local_text( '咨询笔试辅导', '諮詢筆試輔導', 'Ask about OA coaching' ),
		local_text( '咨询模拟面试', '諮詢模擬面試', 'Ask about mock interviews' ),
		local_text( '咨询面试支持', '諮詢面試支援', 'Ask about interview support' ),
		local_text( '获取全程辅导报价', '歡迎洽詢', 'Contact Us for a Quote' ),
	);
	$index = 0;
	$html = preg_replace_callback(
		'~<p\b[^>]*>\s*(?:价格：|價格：|Price:)\s*<span\b[^>]*>[^<]+</span>\s*</p>~iu',
		static function ( $m ) use ( &$index, $labels ) {
			$i = $index++;
			if ( ! isset( $labels[ $i ] ) ) {
				return $m[0];
			}
			$quote = 3 === $i && preg_match( '~>(详谈|歡迎洽詢|Contact Us for a Quote)</span>~', $m[0] );
			$note = '';
			if ( 0 === $i && 'zh' !== language() ) {
				$note = '<p>' . esc_html( local_text( '', '簡中價目表列有「未通過全部測試案例不收費」的條件。預約前請確認是否適用及如何驗收。', 'The Chinese price list specifies no charge if not all test cases pass. Confirm eligibility and how results are assessed before booking.' ) ) . '</p>';
			}
			return ( $quote ? '' : $m[0] ) . $note . ask_button( $labels[ $i ], 'price-' . $i );
		}, $html
	);
	$note = local_text(
		'费用以美元计。预约前请说明岗位、面试轮次和时区，并与导师确认每次时长、交付内容、订金、改期、取消和退款条件。',
		'費用以美元計。預約前請提供職缺、面試輪次與時區，並與導師確認每次時長、服務內容、訂金、改期、取消及退款條件。',
		'Prices are in USD. Share your role, interview stage and time zone. Before booking, confirm session length, deliverables, deposit, rescheduling, cancellation and refund terms with your coach.'
	);
	return '<p class="cs-note">' . esc_html( $note ) . '</p>' . $html;
}

function contact_content( $html ) {
	$email = 'caoxinyi945@gmail.com';
	$wechat = (string) get_option( 'csvoprep_wechat_id', 'www521314net' );
	$copy = local_text( '复制邮箱', '複製信箱', 'Copy email' );
	$save = local_text( '保存微信二维码', '儲存微信 QR Code', 'Save WeChat QR code' );
	$buttons = '<div class="cs-contact" id="contact-options">';
	if ( '' !== $wechat ) {
		$buttons .= '<strong class="cs-id">' . esc_html( local_text( '微信号 ', '微信 ID ', 'WeChat ID ' ) ) . '<bdi>' . esc_html( $wechat ) . '</bdi></strong>';
		$buttons .= '<button type="button" data-copy="' . esc_attr( $wechat ) . '">' . esc_html( local_text( '复制微信号', '複製微信 ID', 'Copy WeChat ID' ) ) . '</button>';
	}
	$images = new \WP_HTML_Tag_Processor( $html );
	$download = '';
	$prioritized = false;
	while ( $images->next_tag( 'IMG' ) ) {
		$src = $images->get_attribute( 'src' );
		if ( ! is_string( $src ) ) {
			continue;
		}
		if ( ! $prioritized && preg_match( '~73252-PM-3(?:-\d+x\d+)?\.webp~', $src ) ) {
			$images->set_attribute( 'loading', 'eager' );
			$images->set_attribute( 'fetchpriority', 'high' );
			$images->set_attribute( 'data-no-lazy', '1' );
			$prioritized = true;
		}
		if ( ! $download && preg_match( '~73252-PM-2(?:-\d+x\d+)?\.webp~', $src ) ) {
			$download = '<a href="' . esc_url( $src ) . '" download="CSVOPrep-WeChat.webp">' . esc_html( $save ) . '</a>';
		}
	}
	$buttons .= $download;
	$buttons .= '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( local_text( '发送邮件', '傳送郵件', 'Email us' ) ) . '</a>';
	$buttons .= '<button type="button" data-copy="' . esc_attr( $email ) . '">' . esc_html( $copy ) . '</button>';
	$buttons .= '<span class="cs-status" role="status" data-success="' . esc_attr( local_text( '已复制', '已複製', 'Copied' ) ) . '"></span></div>';
	return $buttons . $images->get_updated_html();
}

add_action( 'wp', static function () {
	if ( is_admin() || is_feed() || is_embed() || wp_is_json_request() ) {
		return;
	}
	$contact = translated_page( 19 );
	$price = translated_page( 22 );
	if ( $price ) {
		page_meta( local_text( '服务与价格', '服務與價格', 'Services and pricing' ), local_text(
			'查看 CSVOPrep 的 OA 笔试辅导、模拟面试与求职辅导费用，了解服务内容和预约前需要确认的事项。',
			'查看 CSVOPrep 的 OA 筆試輔導、模擬面試與求職輔導費用，瞭解服務內容和預約前需要確認的事項。',
			'Compare CSVOPrep fees for coding assessments, mock interviews and career coaching, and find out what to confirm before booking.'
		) );
	}
	if ( $price || $contact ) {
		add_filter( 'the_content', static function ( $html ) use ( $contact ) {
			if ( ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() ) {
				return $html;
			}
			return $contact ? contact_content( $html ) : pricing_content( $html );
		}, 35 );
	}
	if ( is_singular( 'post' ) || ( is_page() && selected_company() ) ) {
		add_filter( 'the_content', static function ( $html ) {
			if ( ! in_the_loop() || ! is_main_query() || get_the_ID() !== get_queried_object_id() || post_password_required() ) {
				return $html;
			}
			$post = get_queried_object();
			$key = is_page() ? selected_company() : company_name( $post );
			$company = companies()[ $key ] ?? '';
			$topic = trim( $company . ( str_contains( get_permalink( $post ), '/oa/' ) ? ' OA' : local_text( ' 面试', ' 面試', ' interview' ) ) );
			$text = local_text( '咨询' . $topic . '辅导', '諮詢' . $topic . '輔導', 'Ask about ' . $topic . ' coaching' );
			return $html . '<div class="cs-invite">' . ask_button( $text, 'article' ) .
				'<a href="' . esc_url( local_url( 'price/' ) ) . '">' . local_text( '服务与价格', '服務與價格', 'Services and pricing' ) . ' →</a></div>';
		}, 40 );
	}
	add_action( 'wp_footer', static function () use ( $contact ) {
		if ( ! $contact ) {
			echo '<nav class="cs-dock" aria-label="' . esc_attr( local_text( '快捷咨询', '快速諮詢', 'Quick contact' ) ) . '">' .
				'<a href="' . esc_url( local_url( 'contact_us/' ) ) . '">' . local_text( '微信咨询', '微信諮詢', 'WeChat' ) . '</a>' .
				'<a href="https://wa.me/8617282590082" target="_blank" rel="noopener">WhatsApp</a></nav>';
		}
	}, 15 );
	add_action( 'wp_enqueue_scripts', static function () {
		wp_enqueue_script( 'csvoprep-consult', plugins_url( 'csvoprep-consult.js', __FILE__ ), array(), filemtime( __DIR__ . '/csvoprep-consult.js' ), true );
	} );
} );
