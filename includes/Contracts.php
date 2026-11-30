<?php
/**
 * Contract template matching and placeholders.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Picks a contract from the site-type answers and fills its placeholders.
 */
final class Contracts {

	/**
	 * First matching template, otherwise the default template.
	 *
	 * @param array<int,array<string,mixed>> $templates Stored templates.
	 * @param array<string,mixed>            $answers Form answers.
	 * @return array<string,mixed>|null
	 */
	public static function pick( array $templates, array $answers ): ?array {
		$default = null;

		foreach ( $templates as $template ) {
			if ( ! empty( $template['is_default'] ) ) {
				$default = $template;
				continue;
			}

			if ( self::matches( $template['rules'] ?? array(), $answers ) ) {
				return $template;
			}
		}

		return $default;
	}

	/**
	 * Placeholder values for one order. Text is escaped. The items table is HTML.
	 *
	 * @param array<string,mixed> $order Order.
	 * @return array<string,string>
	 */
	public static function variables( array $order ): array {
		$pricing  = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$customer = is_array( $order['customer'] ?? null ) ? $order['customer'] : array();
		$paid     = (int) ( $pricing['paid_toman'] ?? 0 );
		$total    = (int) ( $pricing['total_toman'] ?? 0 );
		$remain   = array_key_exists( 'remaining_toman', $pricing ) ? (int) $pricing['remaining_toman'] : $total;
		$tx       = trim( (string) ( $pricing['transaction_id'] ?? '' ) );
		$created  = strtotime( (string) ( $order['created_at'] ?? '' ) ) ?: time();

		return array(
			'customer_name'   => esc_html( (string) ( $customer['name'] ?? '' ) ),
			'phone'           => esc_html( (string) ( $customer['phone'] ?? '' ) ),
			'business'        => esc_html( (string) ( $customer['business'] ?? '' ) ),
			'items_table'     => self::itemsTable( $pricing ),
			'total_toman'     => esc_html( Digits::fa( Money::amount( $total ) ) ),
			'total_usd'       => '',
			'paid_toman'      => esc_html( Digits::fa( Money::amount( $paid ) ) ),
			'remaining_toman' => esc_html( Digits::fa( Money::amount( max( 0, $remain ) ) ) ),
			'transaction_id'  => esc_html( '' !== $tx ? $tx : 'پس از پرداخت ثبت می‌شود' ),
			'gateway'         => esc_html( (string) ( $pricing['gateway_label'] ?? Documents::gateway( (string) ( $pricing['gateway'] ?? '' ) ) ) ),
			'date'            => esc_html( Digits::fa( Jalali::format( $created ) ) ),
			'invoice_number'  => esc_html( (string) ( $order['public_number'] ?? '' ) ),
			'rate'            => '',
		);
	}

	/**
	 * Short contract the customer reads before paying.
	 *
	 * @param array<string,mixed> $order Order-like data.
	 */
	public static function customerSummary( array $order, string $mode ): string {
		$vars     = self::variables( $order );
		$pricing  = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$answers  = is_array( $order['answers'] ?? null ) ? $order['answers'] : array();
		$deposit  = (int) ( $pricing['deposit_toman'] ?? 0 );
		$remain   = (int) ( $pricing['balance_after_deposit'] ?? 0 );
		$subject  = self::subject( (string) ( $answers['site_type'] ?? '' ) );

		$html  = '<h3 id="uf-modal-title">خلاصه قرارداد</h3>';
		$html .= '<p>این متن خلاصهٔ سفارش است تا قبل از پرداخت بخوانی. قرارداد کامل، بعد از ثبت پرداخت، با جای امضا صادر می‌شود.</p>';
		$html .= '<p>سفارش‌دهنده: ' . $vars['customer_name'] . '</p>';
		$html .= '<p>تماس: ' . $vars['phone'] . '</p>';
		$html .= '<p>' . esc_html( $subject ) . '</p>';
		$html .= $vars['items_table'];
		$html .= '<p>مبلغ کل: ' . $vars['total_toman'] . ' تومان</p>';

		if ( 'deposit' === $mode ) {
			$html .= '<h4>رزرو و بیعانه</h4>';
			$html .= '<p>با پرداخت بیعانه، ظرفیت طراحی این سفارش رزرو می‌شود. بیعانه به معنی تسویهٔ کامل نیست.</p>';
			$html .= '<p>بیعانه: ' . esc_html( Digits::fa( Money::amount( $deposit ) ) ) . ' تومان. مانده: ' . esc_html( Digits::fa( Money::amount( $remain ) ) ) . ' تومان.</p>';
			$html .= '<p>طراحی بعد از ثبت بیعانه شروع می‌شود. تحویل نهایی بعد از پرداخت مانده است. اگر بعد از شروع کار از ادامه منصرف شوی، بیعانه بابت رزرو و کار انجام‌شده می‌ماند.</p>';
		} elseif ( in_array( $mode, array( 'snapp', 'digipay' ), true ) ) {
			$html .= '<p>کل مبلغ از درگاه اقساط می‌رود و قسط‌بندی را خود درگاه انجام می‌دهد.</p>';
		} else {
			$html .= '<p>پرداخت یکجا، کل مبلغ سفارش است و کار بعد از تأیید پرداخت شروع می‌شود.</p>';
		}

		return $html;
	}

	/**
	 * Deposit terms and signature block for the issued contract.
	 *
	 * @param array<string,mixed> $order Order.
	 */
	public static function closing( array $order, string $company ): string {
		$pricing = is_array( $order['pricing'] ?? null ) ? $order['pricing'] : array();
		$mode    = (string) ( $order['payment_mode'] ?? '' );
		$status  = (string) ( $order['status'] ?? '' );
		$deposit = 'deposit' === $mode || 'deposit' === $status;
		$vars    = self::variables( $order );
		$name    = '' !== $company ? $company : 'وبلبز';
		$html    = '';

		if ( $deposit ) {
			$paid = (int) ( $pricing['paid_toman'] ?? 0 );
			$held = $paid > 0 ? $paid : (int) ( $pricing['deposit_toman'] ?? 0 );
			$html .= '<h2>رزرو و بیعانه</h2><ol>';
			$html .= '<li>پرداخت بیعانه به‌منزلهٔ رزرو ظرفیت و شروع فرآیند طراحی است و تسویهٔ کامل سفارش نیست.</li>';
			$html .= '<li>مبلغ بیعانه ' . esc_html( Digits::fa( Money::amount( $held ) ) ) . ' تومان است و مانده ' . $vars['remaining_toman'] . ' تومان روی همین سفارش می‌ماند.</li>';
			$html .= '<li>طراحی پس از ثبت بیعانه شروع می‌شود. تحویل نهایی، انتقال دسترسی‌ها و بستن سفارش پس از پرداخت مانده انجام می‌شود.</li>';
			$html .= '<li>اگر سفارش‌دهنده پس از شروع کار از ادامه منصرف شود، بیعانه بابت رزرو ظرفیت و کار انجام‌شده تا همان زمان است و فقط با توافق کتبی جدا برمی‌گردد.</li>';
			$html .= '<li>اعتبار رزرو تا تاریخ اعتبار پیش‌فاکتور است. اگر مانده تا آن تاریخ پرداخت نشود، زمان تحویل دوباره هماهنگ می‌شود.</li>';
			$html .= '<li>هر تغییری بیرون از اقلام همین قرارداد، پیش‌فاکتور جدا می‌خواهد.</li>';
			$html .= '</ol>';
		} elseif ( in_array( $mode, array( 'snapp', 'digipay' ), true ) ) {
			$html .= '<h2>پرداخت</h2><p>کل مبلغ سفارش به درگاه اقساط ارسال شده و قسط‌بندی را خود درگاه انجام داده است. مبلغ تأییدشده و شماره تراکنش همین برگ، تأیید درگاه است.</p>';
		} else {
			$html .= '<h2>پرداخت</h2><p>این سفارش به‌صورت تسویهٔ مبلغ کل ثبت شده است. شروع کار پس از تأیید پرداخت است و مانده‌ای بابت اصل همین اقلام نمی‌ماند.</p>';
		}

		$html .= '<h2>امضا</h2><table class="signs"><tr>';
		$html .= '<td><p>' . esc_html( $name ) . '</p><p>مهر و امضا</p><div class="sign-box"></div></td>';
		$html .= '<td><p>سفارش‌دهنده: ' . $vars['customer_name'] . '</p><p>امضا</p><div class="sign-box"></div><p>تاریخ: ' . $vars['date'] . '</p><p>شماره سفارش: ' . $vars['invoice_number'] . '</p></td>';
		$html .= '</tr></table>';

		return $html;
	}

	/**
	 * Drop leftover dollar wording from a customer document.
	 */
	public static function withoutDollar( string $html ): string {
		$clean = preg_replace( '/[^.<>\n]*دلار[^.<>\n]*\.?/u', '', $html );
		return is_string( $clean ) ? $clean : $html;
	}

	/**
	 * HTML table of priced lines. The customer table is toman only.
	 *
	 * @param array<string,mixed> $pricing Pricing.
	 */
	public static function itemsTable( array $pricing, bool $with_usd = false ): string {
		$rows = '';
		foreach ( $pricing['lines'] ?? array() as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$rows .= '<tr><td>' . esc_html( (string) ( $line['label'] ?? '' ) ) . '</td>';
			if ( $with_usd ) {
				$rows .= '<td>' . esc_html( Digits::fa( Money::usd( (float) ( $line['usd'] ?? 0 ) ) ) ) . '</td>';
			}
			$rows .= '<td>' . esc_html( Digits::fa( Money::amount( (int) ( $line['toman'] ?? 0 ) ) ) ) . '</td></tr>';
		}

		$span = $with_usd ? 3 : 2;
		if ( '' === $rows ) {
			$rows = '<tr><td colspan="' . $span . '">قلمی انتخاب نشده است.</td></tr>';
		}

		$head = $with_usd ? '<th>شرح</th><th>دلار</th><th>تومان</th>' : '<th>شرح</th><th>مبلغ تومان</th>';

		return '<table><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table>';
	}

	/**
	 * One plain sentence for the selected site type.
	 */
	private static function subject( string $type ): string {
		if ( 'edu' === $type ) {
			return 'موضوع سفارش، طراحی سایت آموزشی است.';
		}
		if ( 'shop' === $type ) {
			return 'موضوع سفارش، طراحی سایت فروشگاهی است.';
		}
		if ( 'company' === $type ) {
			return 'موضوع سفارش، طراحی سایت شرکتی است.';
		}
		if ( 'personal' === $type ) {
			return 'موضوع سفارش، طراحی سایت شخصی است.';
		}

		return 'موضوع سفارش، همان اقلامی است که در فرم انتخاب شده است.';
	}

	/**
	 * Replace placeholders. Values are already escaped by the caller except items_table.
	 *
	 * @param array<string,string> $vars Placeholder values.
	 */
	public static function fill( string $body, array $vars ): string {
		$replace = array();
		foreach ( $vars as $key => $value ) {
			$replace[ '{' . $key . '}' ] = (string) $value;
		}

		return strtr( $body, $replace );
	}

	/**
	 * Whether template rules match the answers.
	 *
	 * @param array<int,array<string,mixed>> $rules Rules.
	 * @param array<string,mixed>            $answers Answers.
	 */
	private static function matches( array $rules, array $answers ): bool {
		if ( array() === $rules ) {
			return false;
		}

		return Conditions::matches(
			array(
				'match'  => 'all',
				'groups' => array(
					array(
						'match' => 'all',
						'rules' => $rules,
					),
				),
			),
			$answers
		);
	}
}
