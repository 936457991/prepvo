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

// Promote the editor's own price above the description. If a custom layout
// replaces the simple paragraph or introduces nested blocks, leave it intact.
function service_card( $heading, $body, $key, $button ) {
	if ( ! preg_match( '~<p\b[^>]*>\s*(?:价格：|價格：|Price:)\s*<span\b[^>]*>([^<]+)</span>\s*</p>~iu', $body, $match, PREG_OFFSET_CAPTURE ) ) {
		return $heading . $body;
	}
	[ $price, $offset ] = $match[0];
	$copy = substr( $body, 0, $offset );
	$after = substr( $body, $offset + strlen( $price ) );
	if ( preg_match( '~<(?:div|section|article|figure|blockquote|details|table)\b~i', $copy ) ) {
		return $heading . $copy . $price . $button . $after;
	}
	if ( 'career' === $key && in_array( trim( $match[1][0] ), array( '详谈', '歡迎洽詢', 'Contact Us for a Quote' ), true ) ) {
		$price = '<p><strong>' . esc_html( local_text( '详谈', '洽詢報價', 'By request' ) ) . '</strong></p>';
	}
	if ( 'vo' === $key ) {
		// Keep other editor-authored lists and any custom headings visible.
		$process = local_text( '面试辅助流程', '面試輔導流程', 'Interview Coaching Process' );
		$copy = preg_replace( '~(<h3\b[^>]*>\s*' . preg_quote( $process, '~' ) . '\s*</h3>)\s*(<ul\b.*?</ul>)\s*$~is',
			'<details class="cs-plan-process"><summary>$1</summary>$2</details>', $copy, 1 );
	}
	$icons = array(
		'oa'      => 'M7 7l-5 5 5 5m10-10 5 5-5 5M14 4l-4 16',
		'vo'      => 'M4 5h10q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V7q0-2 2-2ZM16 10l6-4v12l-6-4',
		'support' => 'M3 14v-2a9 9 0 0 1 18 0v5q0 4-4 4h-4M3 12h4v6H5q-2 0-2-2ZM21 12h-4v6h4',
		'career'  => 'M4 7h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V9q0-2 2-2ZM8 7V4q0-1 1-1h6q1 0 1 1v3M2 12q10 5 20 0M12 13v3',
	);
	$icon = '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="' . $icons[ $key ] . '"/></svg>';
	return '<div class="cs-plan-name">' . $icon . $heading . '</div>' .
		'<div class="cs-plan-amount">' . $price . '</div><div class="cs-plan-copy">' . $copy . '</div>' . $button . $after;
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
	// Services are movable Page blocks. Match the heading, never the ordinal
	// position of a heading or price. Preserve the existing analytics labels.
	$titles = array(
		'oa'      => local_text( 'OA辅助服务', 'OA 線上測驗輔導服務', 'Online Assessment (OA) Support' ),
		'vo'      => local_text( '面试辅助（VO辅助）', '面試輔導（VO 輔導）', 'Virtual Onsite Interview (VO) Coaching' ),
		'support' => local_text( '面试支持服务', '面試支援服務', 'Interview Support Services' ),
		'career'  => local_text( '全程求职辅导', '全方位求職輔導方案', 'End-to-End Career Success Package' ),
	);
	$buttons = array(
		'oa'      => ask_button( local_text( '咨询笔试辅导', '諮詢筆試輔導', 'Ask about OA coaching' ), 'price-0' ),
		'vo'      => ask_button( local_text( '咨询模拟面试', '諮詢模擬面試', 'Ask about mock interviews' ), 'price-1' ),
		'support' => ask_button( local_text( '咨询面试支持', '諮詢面試支援', 'Ask about interview support' ), 'price-2' ),
		'career'  => ask_button( local_text( '获取全程辅导报价', '歡迎洽詢', 'Contact Us for a Quote' ), 'price-3' ),
	);
	if ( 'zh' !== language() ) {
		$buttons['oa'] = '<p>' . esc_html( local_text( '', '簡中價目表列有「未通過全部測試案例不收費」的條件。預約前請確認是否適用及如何驗收。', 'The Chinese price list specifies no charge if not all test cases pass. Confirm eligibility and how results are assessed before booking.' ) ) . '</p>' . $buttons['oa'];
	}
	$note = local_text(
		'费用以美元计。预约前请说明岗位、面试轮次和时区，并与导师确认每次时长、交付内容、订金、改期、取消和退款条件。',
		'費用以美元計。預約前請提供職缺、面試輪次與時區，並與導師確認每次時長、服務內容、訂金、改期、取消及退款條件。',
		'Prices are in USD. Share your role, interview stage and time zone. Before booking, confirm session length, deliverables, deposit, rescheduling, cancellation and refund terms with your coach.'
	);
	$labels = array(
		'oa'      => local_text( 'OA 笔试', 'OA 筆試', 'OA practice' ),
		'vo'      => local_text( 'VO 面试', 'VO 面試', 'VO interviews' ),
		'support' => local_text( '面试支持', '面試支援', 'Interview support' ),
		'career'  => local_text( '全程辅导', '全程輔導', 'Career coaching' ),
	);
	$tags = new \WP_HTML_Tag_Processor( $html );
	$ids = array();
	while ( $tags->next_tag() ) {
		$id = $tags->get_attribute( 'id' );
		if ( is_string( $id ) ) {
			$ids[ $id ] = true;
		}
	}
	$links = array();
	$html = preg_replace_callback(
		'~(<h2\b[^>]*>.*?</h2>)(.*?)(?=</div>|<h2\b|$)~is',
		static function ( $match ) use ( $titles, $labels, $buttons, &$ids, &$links ) {
			$title = html_entity_decode( wp_strip_all_tags( $match[1] ), ENT_QUOTES, 'UTF-8' );
			$key = array_search( trim( preg_replace( '~\s+~u', ' ', $title ) ), $titles, true );
			$heading = new \WP_HTML_Tag_Processor( $match[1] );
			$heading->next_tag( 'H2' );
			$id = (string) $heading->get_attribute( 'id' );
			if ( false === $key ) {
				$key = $id; // An explicit service ID still works after renaming the heading.
			}
			if ( ! isset( $labels[ $key ] ) ) {
				return $match[0];
			}
			if ( '' === $id && ! isset( $ids[ $key ] ) ) {
				$id = $key;
				$heading->set_attribute( 'id', $id );
				$ids[ $id ] = true;
			}
			if ( '' !== $id && ! isset( $links[ $key ] ) ) {
				$links[ $key ] = '<a href="#' . esc_attr( rawurlencode( $id ) ) . '">' . esc_html( $labels[ $key ] ) . '</a>';
			}
			return service_card( $heading->get_updated_html(), $match[2], $key, $buttons[ $key ] );
		}, $html
	);
	$nav = count( $links ) > 1 ? '<nav class="cs-services" aria-label="' . esc_attr( local_text( '选择服务', '選擇服務', 'Choose a service' ) ) . '">' . implode( $links ) . '</nav>' : '';
	return $nav . '<p class="cs-note">' . esc_html( $note ) . '</p>' . $html;
}

function contact_rows( $email, $whatsapp, $download = '' ) {
	$wechat = (string) get_option( 'csvoprep_wechat_id', 'www521314net' );
	$rows = '';
	$copy = static function ( $value, $label ) {
		return '<button type="button" data-copy="' . esc_attr( $value ) . '" aria-label="' . esc_attr( $label ) . '">' .
			esc_html( local_text( '复制', '複製', 'Copy' ) ) . '</button>';
	};
	if ( '' !== $wechat ) {
		$rows .= '<div class="cs-channel"><div><strong>' . esc_html( local_text( '微信号', '微信 ID', 'WeChat ID' ) ) .
			'</strong><bdi>' . esc_html( $wechat ) . '</bdi></div>' . $copy( $wechat, local_text( '复制微信号', '複製微信 ID', 'Copy WeChat ID' ) ) . '</div>';
	}
	$rows .= '<div class="cs-channel"><div><strong>' . esc_html( local_text( '邮箱', '電子信箱', 'Email' ) ) .
		'</strong><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a></div>' .
		$copy( $email, local_text( '复制邮箱', '複製信箱', 'Copy email' ) ) . '</div>';
	if ( $download || $whatsapp ) {
		$rows .= '<div class="cs-channel-actions">' . $download . $whatsapp . '</div>';
	}
	return $rows . '<span class="cs-status" role="status" data-success="' . esc_attr( local_text( '已复制', '已複製', 'Copied' ) ) . '"></span>';
}

// Enhance only the original block structure. Keep replacement blocks and all
// editor-authored instructions, links and the QR image intact.
function sidebar_contact( $html ) {
	$pattern = '~(<h3\b[^>]*>.*?</h3>)\s*<p\b[^>]*><strong>Email:</strong>\s*([^<\s]+)</p>\s*' .
		'<p\b[^>]*><strong>Whatsapp:</strong>\s*(<a href="https://wa\.me/\d+">[^<]+</a>)</p>\s*' .
		'<p\b[^>]*><strong>Wechat:</strong></p>\s*(<figure\b[^>]*>.*?</figure>)\s*' .
		'<p\b[^>]*>-+(?:微信|Wechat)\s*(?:二维码|QR Code)↑-+</p>~is';
	$html = preg_replace_callback( $pattern, static function ( $match ) {
		$email = html_entity_decode( $match[2], ENT_QUOTES, 'UTF-8' );
		if ( ! is_email( $email ) ) {
			return $match[0];
		}
		$whatsapp = '<span>WhatsApp ' . $match[3] . '</span>';
		// On the contact Page, retain the distinct phone number and secondary QR.
		$duplicate = translated_page( 19 ) && str_contains( get_post_field( 'post_content', get_queried_object_id(), 'raw' ), $email );
		$controls = $duplicate ? '<div class="cs-channel-actions">' . $whatsapp . '</div>' : contact_rows( $email, $whatsapp );
		return $match[1] . '<div class="cs-contact cs-channels">' . $controls . '</div>' .
			'<details class="cs-qr"><summary>' . esc_html( local_text( '查看微信二维码', '查看微信 QR Code', 'View WeChat QR code' ) ) .
			'</summary>' . $match[4] . '</details>';
	}, $html, 1 );
	// Group only the three original policy lines, without replacing editor text.
	if ( ! str_contains( $html, 'class="cs-qr"' ) || str_contains( $html, 'cs-policies' ) ) {
		return $html;
	}
	// The translated blocks also bold the entire English line or a phrase in Traditional Chinese.
	$line = '<strong>\s*(?=(?:<strong>\s*)?100%)(?:[^<]++|<strong>[^<]+</strong>)+</strong>';
	return preg_replace_callback(
		'~(?:<p\b[^>]*\bhas-accent-2-color\b[^>]*>\s*' . $line . '\s*</p>\s*){3}~i',
		static function ( $matched ) {
			return '<details class="cs-policies"><summary>' . esc_html( local_text( '服务与隐私说明', '服務與隱私說明', 'Service and privacy' ) ) .
				'</summary>' . $matched[0] . '</details>';
		}, $html, 1
	);
}

function contact_content( $html ) {
	$email = 'caoxinyi945@gmail.com';
	// Move the plain address into the actions. Respect edits and richer markup.
	$html = preg_replace_callback( '~<p\b[^>]*><strong>Email</strong>:\s*([^<\s]+)</p>~i', static function ( $match ) use ( &$email ) {
		$address = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
		if ( ! is_email( $address ) ) {
			return $match[0];
		}
		$email = $address;
		return '';
	}, $html, 1 );
	$save = local_text( '保存微信二维码', '儲存微信 QR Code', 'Save WeChat QR code' );
	$whatsapp = preg_match( '~href="(https://wa\.me/\d+)"~i', $html, $match )
		? '<a href="' . esc_url( $match[1] ) . '">WhatsApp ↗</a>' : '';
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
	$buttons = '<div class="cs-contact cs-channels" id="contact-options">' . contact_rows( $email, $whatsapp, $download ) . '</div>';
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
