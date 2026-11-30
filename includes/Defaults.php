<?php
/**
 * Seeded form and contract copy.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * The website-order form and sample contracts created on install.
 */
final class Defaults {

	/**
	 * Empty builder document.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'sections' => array(
				array(
					'id'     => 'sec_main',
					'title'  => 'فرم',
					'fields' => array(),
				),
			),
		);
	}

	/**
	 * Default form settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		return array(
			'base_price_usd' => 0,
			'deposit_type'   => 'percent',
			'deposit_value'  => 30,
			'consultation'   => true,
		);
	}

	/**
	 * Website design order form.
	 *
	 * @return array{title:string,schema:array<string,mixed>,settings:array<string,mixed>}
	 */
	public static function form(): array {
		$show = static function ( string $field, string $value ): array {
			return array(
				'action' => 'show',
				'match'  => 'all',
				'groups' => array(
					array(
						'match' => 'all',
						'rules' => array(
							array(
								'field'    => $field,
								'operator' => 'eq',
								'value'    => $value,
							),
						),
					),
				),
			);
		};

		$none = array(
			'action' => 'show',
			'match'  => 'all',
			'groups' => array(),
		);

		return array(
			'title'    => 'سفارش طراحی سایت',
			'schema'   => array(
				'sections' => array(
					array(
						'id'     => 'customer',
						'title'  => 'مشخصات',
						'fields' => array(
							self::field( 'first_name', 'text', 'نام', true, 'first_name' ),
							self::field( 'last_name', 'text', 'نام خانوادگی', true, 'last_name' ),
							self::field( 'phone', 'tel', 'شماره تماس', true, 'phone', '۰۹۱۲...' ),
							self::field( 'business', 'text', 'حوزه کاری', true, 'business' ),
							self::field( 'sample_url', 'url', 'لینک سایت نمونه', false, 'sample_url', 'https://' ),
							self::field( 'logo', 'file', 'لوگو', false, 'logo' ),
							self::field( 'brand_color', 'color', 'رنگ سازمانی', false, 'brand_color' ),
						),
					),
					array(
						'id'     => 'project',
						'title'  => 'جزئیات پروژه',
						'fields' => array(
							array(
								'id'          => 'site_type',
								'type'        => 'select',
								'label'       => 'نوع سایت',
								'placeholder' => '',
								'help'        => '',
								'required'    => true,
								'role'        => '',
								'price_usd'   => 0,
								'options'     => array(
									array( 'id' => 'edu', 'label' => 'آموزشی', 'price_usd' => 900 ),
									array( 'id' => 'shop', 'label' => 'فروشگاهی', 'price_usd' => 1200 ),
									array( 'id' => 'company', 'label' => 'شرکتی', 'price_usd' => 700 ),
									array( 'id' => 'personal', 'label' => 'شخصی', 'price_usd' => 400 ),
								),
								'conditions'  => $none,
							),
							array(
								'id'          => 'edu_features',
								'type'        => 'checkbox',
								'label'       => 'امکانات سایت آموزشی',
								'placeholder' => '',
								'help'        => '',
								'required'    => false,
								'role'        => '',
								'price_usd'   => 0,
								'options'     => array(
									array( 'id' => 'lms', 'label' => 'دوره و آزمون', 'price_usd' => 250 ),
									array( 'id' => 'certificate', 'label' => 'گواهینامه', 'price_usd' => 80 ),
									array( 'id' => 'teacher', 'label' => 'پنل مدرس', 'price_usd' => 180 ),
								),
								'conditions'  => $show( 'site_type', 'edu' ),
							),
							array(
								'id'          => 'shop_features',
								'type'        => 'checkbox',
								'label'       => 'امکانات فروشگاه',
								'placeholder' => '',
								'help'        => '',
								'required'    => false,
								'role'        => '',
								'price_usd'   => 0,
								'options'     => array(
									array( 'id' => 'gateway', 'label' => 'اتصال درگاه پرداخت', 'price_usd' => 100 ),
									array( 'id' => 'filters', 'label' => 'فیلتر محصول', 'price_usd' => 70 ),
									array( 'id' => 'vendors', 'label' => 'چندفروشندگی', 'price_usd' => 300 ),
								),
								'conditions'  => $show( 'site_type', 'shop' ),
							),
							array(
								'id'          => 'timeline',
								'type'        => 'radio',
								'label'       => 'زمان تحویل',
								'placeholder' => '',
								'help'        => '',
								'required'    => true,
								'role'        => '',
								'price_usd'   => 0,
								'options'     => array(
									array( 'id' => 'standard', 'label' => 'زمان عادی', 'price_usd' => 0 ),
									array( 'id' => 'fast', 'label' => 'تحویل سریع', 'price_usd' => 200 ),
								),
								'conditions'  => $none,
							),
						),
					),
				),
			),
			'settings' => self::settings(),
		);
	}

	/**
	 * Sample contract templates. The body stays editable in the panel.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function contracts(): array {
		$shared = '<p>این قرارداد بین وبلبز و {customer_name} با شماره {phone} برای سفارش {invoice_number} در تاریخ {date} بسته می‌شود.</p>'
			. '<p>حوزه کاری: {business}</p>'
			. '<p>{items_table}</p>'
			. '<p>مبلغ کل سفارش {total_toman} تومان است.</p>'
			. '<p>مبلغ تأییدشده پرداخت: {paid_toman} تومان. درگاه: {gateway}. شماره تراکنش: {transaction_id}.</p>'
			. '<p>مانده: {remaining_toman} تومان.</p>'
			. '<p>شرح خدمات همان اقلام انتخاب‌شده در فرم است. هر تغییری بیرون از این اقلام، پیش‌فاکتور جدا می‌خواهد. شروع کار پس از ثبت پرداخت انجام می‌شود.</p>';

		return array(
			array(
				'title'      => 'قرارداد پیش‌فرض',
				'is_default' => 1,
				'rules'      => array(),
				'body'       => $shared . '<p>شرح دقیق خدمات همان اقلام انتخاب‌شده در فرم سفارش است. تغییر دامنه آن اقلام با توافق جداگانه و پیش‌فاکتور جدید انجام می‌شود.</p>',
			),
			array(
				'title'      => 'قرارداد سایت آموزشی',
				'is_default' => 0,
				'rules'      => array(
					array(
						'field'    => 'site_type',
						'operator' => 'eq',
						'value'    => 'edu',
					),
				),
				'body'       => $shared . '<p>موضوع این قرارداد طراحی و راه‌اندازی سایت آموزشی است. ساختار دوره، آزمون و دسترسی مدرس فقط در حد گزینه‌هایی است که در فرم انتخاب شده‌اند. تولید محتوای درسی، فیلم و فایل آموزشی بر عهده کارفرماست، مگر آنکه در اقلام فاکتور آمده باشد. وبلبز مسئول مجوز محتوایی دوره‌ها نیست.</p>',
			),
			array(
				'title'      => 'قرارداد سایت فروشگاهی',
				'is_default' => 0,
				'rules'      => array(
					array(
						'field'    => 'site_type',
						'operator' => 'eq',
						'value'    => 'shop',
					),
				),
				'body'       => $shared . '<p>موضوع این قرارداد طراحی و راه‌اندازی سایت فروشگاهی است. اتصال درگاه، فیلتر محصول و چندفروشندگی فقط اگر در اقلام همین فاکتور انتخاب شده باشند انجام می‌شود. ورود محصول، قیمت‌گذاری، موجودی و تعهد ارسال بر عهده کارفرماست. وبلبز مسئول تسویه بانکی بین خریدار نهایی و کارفرما نیست.</p>',
			),
		);
	}

	/**
	 * Default invoice notes.
	 */
	public static function notes(): string {
		return "این برگ تا تاریخ اعتبار، فقط برای همین اقلام و همین مبلغ معتبر است.\nشروع کار پس از ثبت پرداخت بیعانه یا تأیید درگاه انجام می‌شود.\nقسط‌بندی پرداخت اقساطی را خود درگاه انجام می‌دهد و شماره تراکنش همان تأیید درگاه است.";
	}

	/**
	 * A simple field without options.
	 *
	 * @return array<string,mixed>
	 */
	private static function field( string $id, string $type, string $label, bool $required, string $role, string $placeholder = '' ): array {
		return array(
			'id'          => $id,
			'type'        => $type,
			'label'       => $label,
			'placeholder' => $placeholder,
			'help'        => '',
			'required'    => $required,
			'role'        => $role,
			'price_usd'   => 0,
			'options'     => array(),
			'conditions'  => array(
				'action' => 'show',
				'match'  => 'all',
				'groups' => array(),
			),
		);
	}
}
