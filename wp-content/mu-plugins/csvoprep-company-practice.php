<?php
/**
 * Plugin Name: CSVOPrep guide practice prompts
 */
namespace CSVOPrep\Site;

defined( 'ABSPATH' ) || exit;

// Original exercises, separate from candidate reports and editable Page copy.
function company_practice_default( $key, $lang ) {
	$prompts = array(
		'amazon' => array(
			'zh' => '工作模拟练习：上线前一小时，部分用户重复收到确认邮件，订单数据暂时正常。你会先暂停发送、回滚版本，还是继续排查？选一个动作，说清谁会受影响、你还缺哪条证据，以及什么信号会让你改变决定。',
			'tw' => '工作模擬練習：上線前一小時，部分使用者重複收到確認信，訂單資料暫時正常。你會先暫停寄信、回復舊版，還是繼續排查？選一個做法，說明誰會受影響、還缺哪項證據，以及什麼情況會讓你改變決定。',
			'en' => 'Work simulation practice. An hour before launch, some customers get two confirmation emails. Order records look correct. Would you pause email delivery, roll back the release, or keep investigating? Explain who your choice affects, what evidence you need, and what would make you change course.',
		),
		'google' => array(
			'zh' => '成绩分档练习：60 分及格，90 分优秀。先列出 59、60、89、90 四个输入的预期结果，再写代码。如果改成由老师传入一组有序分界线，你会怎样找到一个分数所属的区间？解释二分查找遇到相等值时应该往哪边走。',
			'tw' => '成績分級練習：60 分及格，90 分優等。先列出 59、60、89、90 四個輸入的預期結果，再寫程式。如果改由老師傳入一組已排序的分界值，你會怎麼找出分數所屬的區間？說明二分搜尋遇到相等值時該往哪邊找。',
			'en' => 'Practice grading thresholds. A score of 60 earns a pass and 90 earns a distinction. Write the expected results for 59, 60, 89 and 90 before coding. Now let the teacher supply a sorted list of thresholds. Which way should binary search move on an exact match, and why?',
		),
		'stripe' => array(
			'zh' => '混合支付练习：一笔 100 元的订单用礼品卡付了 30 元，银行卡付了 70 元。现在退款 80 元，约定优先退回银行卡。先写出两种支付方式各退多少，再假设同一个退款请求被重试两次。你会用什么标识避免重复退款？',
			'tw' => '混合付款練習：一筆 100 元的訂單用禮物卡付了 30 元，信用卡付了 70 元。現在要退 80 元，約定優先退回信用卡。先寫出兩種付款方式各退多少，再假設同一筆退款請求重送兩次。你會用什麼識別碼避免重複退款？',
			'en' => 'Split tender practice. A customer pays $30 by gift card and $70 by credit card. Refund $80, returning money to the credit card first. Write the amount due to each payment method. If the same refund request is retried twice, which identifier would you store to prevent a duplicate refund?',
		),
		'microsoft' => array(
			'zh' => '面向对象设计练习：为会议室实现预约和取消。先约 10 点到 11 点，再分别尝试 10 点半和 11 点开始的预约。画出对象之间的关系，说明谁负责判断时间冲突。最后加一条需求：同一用户连续取消两次，系统应该怎样回应？',
			'tw' => '物件導向設計練習：替會議室實作預約與取消功能。先預約 10 點到 11 點，再分別嘗試從 10 點半和 11 點開始的預約。畫出物件之間的關係，說明誰負責判斷時段衝突。最後加一項需求：同一位使用者連續取消兩次，系統該怎麼回應？',
			'en' => 'Object design practice. Build booking and cancellation for one meeting room. Reserve 10 to 11, then try two more bookings starting at 10:30 and 11. Sketch the objects and decide which one checks for overlap. What should happen if the same user cancels a booking twice?',
		),
		'tiktok' => array(
			'zh' => '四题限时练习：从 CodeSignal 案例中挑一组题，先读完四题，为每题记下最小可运行解法和预计耗时。开始前给自己定一个跳题条件。结束后对照实际用时，找出哪道题最值得换个顺序做，再单独重做那道题。',
			'tw' => '四題限時練習：從 CodeSignal 案例中挑一組題目，先讀完四題，記下每題最簡單可執行的解法和預估時間。開始前先決定何時跳題。結束後對照實際用時，找出哪一題最值得調整作答順序，再單獨重做那一題。',
			'en' => 'Four-question timing drill. Pick a CodeSignal case and read all four questions. For each, note the simplest working solution and estimate the time it will take. Set a rule for moving on when stuck. Compare your estimates with the time spent, then retry the one question you would move in the order.',
		),
	);
	return $prompts[ $key ][ $lang ] ?? '';
}

function company_practice( $company ) {
	$lang = language();
	$prompt = get_term_meta( $company['id'], 'cs_practice_' . $lang, true );
	if ( '' === $prompt ) {
		$prompt = company_practice_default( $company['guide_key'], $lang );
	}
	if ( '' === $prompt ) {
		return '';
	}
	$title = local_text( '自测练习', '自我練習', 'Practice exercise' );
	return '<details class="cs-guide-practice"><summary><h2>' . esc_html( $title ) . '</h2></summary><p>' . esc_html( $prompt ) . '</p></details>';
}
