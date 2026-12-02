<?php
/**
 * Admin screens.
 *
 * @package UltraFact
 */

namespace UltraFact\Admin;

use UltraFact\Documents;
use UltraFact\Options;
use UltraFact\Outbox;
use UltraFact\Quotes;
use UltraFact\Rates;
use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * The Ultra Fact admin menu.
 */
final class Menu {

	/**
	 * Register menus, assets, and form posts.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		( new Actions() )->hooks();
	}

	/**
	 * Menu and hidden editor screens.
	 */
	public function menu(): void {
		add_menu_page( 'اولترا فکت', 'اولترا فکت', 'manage_options', 'ultrafact', array( $this, 'dashboard' ), 'dashicons-calculator', 58 );
		add_submenu_page( 'ultrafact', 'فرم‌ها', 'فرم‌ها', 'manage_options', 'ultrafact-forms', array( $this, 'forms' ) );
		add_submenu_page( 'ultrafact', 'سفارش‌ها', 'سفارش‌ها', 'manage_options', 'ultrafact-orders', array( $this, 'orders' ) );
		add_submenu_page( 'ultrafact', 'قراردادها', 'قراردادها', 'manage_options', 'ultrafact-contracts', array( $this, 'contracts' ) );
		add_submenu_page( 'ultrafact', 'مشاوره', 'مشاوره', 'manage_options', 'ultrafact-consults', array( $this, 'consults' ) );
		add_submenu_page( 'ultrafact', 'تنظیمات', 'تنظیمات', 'manage_options', 'ultrafact-settings', array( $this, 'settings' ) );
		add_submenu_page( null, 'ویرایش فرم', 'ویرایش فرم', 'manage_options', 'ultrafact-form', array( $this, 'builder' ) );
		add_submenu_page( null, 'ویرایش قرارداد', 'ویرایش قرارداد', 'manage_options', 'ultrafact-contract', array( $this, 'contract' ) );
	}

	/**
	 * Brand styles on plugin screens.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function assets( string $hook ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! str_starts_with( $page, 'ultrafact' ) ) {
			return;
		}

		wp_enqueue_style( 'ultrafact-admin', ULTRAFACT_URL . 'assets/css/admin.css', array(), ULTRAFACT_VERSION );

		if ( 'ultrafact-form' === $page ) {
			wp_enqueue_script( 'ultrafact-builder', ULTRAFACT_URL . 'assets/js/builder.js', array(), ULTRAFACT_VERSION, true );
		}

		unset( $hook );
	}

	/**
	 * Dashboard.
	 */
	public function dashboard(): void {
		$rate   = Rates::current();
		$counts = Store::orderCounts();
		$forms  = Store::forms();
		$first  = $forms[0]['id'] ?? 0;
		$this->open( 'داشبورد' );
		?>
		<div class="uf-stats">
			<article><span>نرخ دلار</span><strong><?php echo esc_html( $rate['toman'] > 0 ? number_format( (float) $rate['toman'] ) : 'ثبت نشده' ); ?></strong><small><?php echo esc_html( (string) $rate['source'] ); ?></small></article>
			<article><span>سفارش‌ها</span><strong><?php echo esc_html( (string) array_sum( $counts ) ); ?></strong></article>
			<article><span>مشاوره</span><strong><?php echo esc_html( (string) Store::countConsults() ); ?></strong></article>
			<article><span>فرم‌ها</span><strong><?php echo esc_html( (string) count( $forms ) ); ?></strong></article>
		</div>
		<section class="uf-panel">
			<h2>نمایش فرم</h2>
			<p>شورت‌کد را در برگهٔ سفارش بگذار.</p>
			<code class="uf-code">[ultrafact id="<?php echo esc_html( (string) $first ); ?>"]</code>
			<p class="uf-help">اگر برگه با المنتور یا افزونهٔ کش ذخیره می‌شود، آن برگه را از کش صفحه مستثنی کن. اگر نسخهٔ کش‌شده باز شود، فرم یک نشست تازه می‌گیرد و انتخاب‌های داخل فرم پاک نمی‌شوند.</p>
		</section>
		<section class="uf-panel">
			<h2>ارسال‌های مانده به CRM</h2>
			<?php $pending = Outbox::unresolved(); ?>
			<?php if ( ! $pending ) : ?>
				<p>مورد حل‌نشده‌ای نیست.</p>
			<?php else : ?>
				<table class="uf-table">
					<thead><tr><th>سفارش</th><th>رویداد</th><th>وضعیت</th><th>تلاش</th><th>علت</th></tr></thead>
					<tbody>
					<?php foreach ( $pending as $row ) : ?>
						<tr>
							<td><?php echo (int) $row['order_id']; ?></td>
							<td><?php echo esc_html( (string) $row['event_key'] ); ?></td>
							<td><?php echo esc_html( (string) $row['status'] ); ?></td>
							<td><?php echo (int) $row['attempts']; ?></td>
							<td><?php echo esc_html( (string) $row['last_error'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
		$this->close();
	}

	/**
	 * Form list.
	 */
	public function forms(): void {
		$this->open( 'فرم‌ها' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'ultrafact_new_form' ); ?>
			<input type="hidden" name="action" value="ultrafact_new_form">
			<button class="uf-button" type="submit">فرم تازه</button>
		</form>
		<table class="uf-table">
			<thead><tr><th>فرم</th><th>وضعیت</th><th></th></tr></thead>
			<tbody>
			<?php foreach ( Store::forms() as $form ) : ?>
				<tr>
					<td><?php echo esc_html( (string) $form['title'] ); ?></td>
					<td><?php echo esc_html( 'publish' === $form['status'] ? 'منتشر شده' : 'پیش‌نویس' ); ?></td>
					<td>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=ultrafact-form&form_id=' . (int) $form['id'] ) ); ?>">ویرایش</a>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'ultrafact_delete_form' ); ?>
							<input type="hidden" name="action" value="ultrafact_delete_form">
							<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>">
							<button type="submit">حذف</button>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$this->close();
	}

	/**
	 * Builder screen. The script paints the three columns.
	 */
	public function builder(): void {
		$id   = isset( $_GET['form_id'] ) ? (int) $_GET['form_id'] : 0;
		$form = $id ? Store::findForm( $id ) : null;
		if ( ! $form ) {
			$this->open( 'فرم' );
			echo '<p>فرم پیدا نشد.</p>';
			$this->close();
			return;
		}

		$this->open( 'فرم‌ساز' );
		$data = wp_json_encode(
			array(
				'formId'   => (int) $form['id'],
				'title'    => (string) $form['title'],
				'status'   => (string) $form['status'],
				'schema'   => $form['schema'],
				'settings' => $form['settings'],
				'rest'     => esc_url_raw( rest_url( 'ultrafact/v1/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
			)
		);
		echo '<script type="application/json" id="uf-builder-data">' . $data . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode escapes.
		echo '<div id="uf-builder"></div>';
		$this->close();
	}

	/**
	 * Orders.
	 */
	public function orders(): void {
		$order_id = isset( $_GET['order'] ) ? (int) $_GET['order'] : 0;
		$order    = $order_id ? Store::findOrder( $order_id ) : null;
		$this->open( 'سفارش‌ها' );

		if ( $order ) {
			$payments = Store::paymentsForOrder( (int) $order['id'] );
			$state    = Documents::presentState( $order, $payments );
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=ultrafact-orders' ) ) . '">بازگشت</a></p>';
			echo '<h2>' . esc_html( (string) $order['public_number'] ) . ' — ' . esc_html( Documents::status( $state['status'] ) ) . '</h2>';
			echo '<p>' . esc_html( (string) ( $order['customer']['name'] ?? '' ) ) . ' — ' . esc_html( (string) ( $order['customer']['phone'] ?? '' ) ) . '</p>';
			echo '<p>مبلغ کل: ' . esc_html( number_format( (int) ( $state['pricing']['total_toman'] ?? 0 ) ) ) . ' تومان</p>';
			if ( (int) ( $state['pricing']['paid_toman'] ?? 0 ) > 0 ) {
				echo '<p>پرداخت تأییدشده: ' . esc_html( number_format( (int) $state['pricing']['paid_toman'] ) ) . ' تومان، مانده '
					. esc_html( number_format( (int) $state['pricing']['remaining_toman'] ) ) . ' تومان، پیگیری '
					. esc_html( (string) ( $state['pricing']['transaction_id'] ?? '' ) ) . '</p>';
			}
			if ( ! empty( $state['pricing']['review'] ) ) {
				echo '<p class="uf-notice">' . esc_html( (string) $state['pricing']['review'] ) . '</p>';
			}
			echo '<p>معادل دلاری، فقط پیشخوان: ' . esc_html( (string) ( $order['pricing']['total_usd'] ?? 0 ) ) . ' دلار، هر دلار '
				. esc_html( number_format( (float) ( $order['pricing']['rate'] ?? 0 ) ) ) . ' تومان</p>';
			echo '<p><a class="uf-button" href="' . esc_url( Quotes::fileUrl( 'invoice', (string) $order['token'] ) ) . '">فاکتور</a></p>';
			if ( (int) ( $order['parent_id'] ?? 0 ) < 1 ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="uf-form">';
				wp_nonce_field( 'ultrafact_supplement' );
				echo '<input type="hidden" name="action" value="ultrafact_supplement"><input type="hidden" name="order_id" value="' . (int) $order['id'] . '">';
				echo '<h3>پیش‌فاکتور تکمیلی</h3><label>شرح<input name="label"></label><label>مبلغ تومان<input name="amount" inputmode="numeric"></label><button class="uf-button" type="submit">صدور</button></form>';
			} else {
				echo '<p>این برگ به سفارش اصلی ' . (int) $order['parent_id'] . ' وصل است و مبلغ آن سفارش را عوض نمی‌کند.</p>';
			}
			foreach ( $payments as $payment ) {
				echo '<details class="uf-panel"><summary>' . esc_html( Documents::gateway( (string) $payment['gateway'] ) ) . ' — ' . esc_html( (string) $payment['status'] ) . ' — ' . esc_html( (string) $payment['ref_id'] ) . '</summary><pre>' . esc_html( (string) wp_json_encode( $payment['raw'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) ) . '</pre></details>';
			}
			$this->close();
			return;
		}

		echo '<table class="uf-table"><thead><tr><th>شماره</th><th>مشتری</th><th>وضعیت</th><th>مبلغ</th><th></th></tr></thead><tbody>';
		foreach ( Store::orders() as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['public_number'] ) . '</td><td>'
				. esc_html( (string) ( $row['customer']['name'] ?? '' ) ) . '</td><td>'
				. esc_html( Documents::status( (string) $row['status'] ) ) . '</td><td>'
				. esc_html( number_format( (int) ( $row['pricing']['total_toman'] ?? 0 ) ) ) . '</td><td><a href="'
				. esc_url( admin_url( 'admin.php?page=ultrafact-orders&order=' . (int) $row['id'] ) ) . '">جزئیات</a></td></tr>';
		}
		echo '</tbody></table>';
		$this->close();
	}

	/**
	 * Contract list.
	 */
	public function contracts(): void {
		$this->open( 'قراردادها' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ultrafact_new_contract' );
		echo '<input type="hidden" name="action" value="ultrafact_new_contract"><button class="uf-button" type="submit">قالب تازه</button></form>';
		echo '<table class="uf-table"><thead><tr><th>قالب</th><th></th><th></th></tr></thead><tbody>';
		foreach ( Store::contracts() as $contract ) {
			echo '<tr><td>' . esc_html( (string) $contract['title'] ) . ( $contract['is_default'] ? ' (پیش‌فرض)' : '' ) . '</td><td><a href="'
				. esc_url( admin_url( 'admin.php?page=ultrafact-contract&contract_id=' . (int) $contract['id'] ) ) . '">ویرایش</a></td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'ultrafact_delete_contract' );
			echo '<input type="hidden" name="action" value="ultrafact_delete_contract"><input type="hidden" name="contract_id" value="' . esc_attr( (string) $contract['id'] ) . '"><button type="submit">حذف</button></form></td></tr>';
		}
		echo '</tbody></table>';
		$this->close();
	}

	/**
	 * Contract editor.
	 */
	public function contract(): void {
		$id       = isset( $_GET['contract_id'] ) ? (int) $_GET['contract_id'] : 0;
		$contract = $id ? Store::findContract( $id ) : null;
		$this->open( 'قالب قرارداد' );
		if ( ! $contract ) {
			echo '<p>قالب پیدا نشد.</p>';
			$this->close();
			return;
		}

		$rules = $contract['rules'][0] ?? array( 'field' => '', 'operator' => 'eq', 'value' => '' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uf-panel uf-form">
			<?php wp_nonce_field( 'ultrafact_save_contract' ); ?>
			<input type="hidden" name="action" value="ultrafact_save_contract">
			<input type="hidden" name="contract_id" value="<?php echo esc_attr( (string) $contract['id'] ); ?>">
			<label>عنوان<input name="title" value="<?php echo esc_attr( (string) $contract['title'] ); ?>" required></label>
			<label class="uf-check"><input type="checkbox" name="is_default" value="1" <?php checked( ! empty( $contract['is_default'] ) ); ?>> قالب پیش‌فرض، وقتی هیچ شرطی نخورد</label>
			<p>شرط نمایش. اگر خالی بماند فقط به‌عنوان پیش‌فرض قابل استفاده است.</p>
			<div class="uf-inline">
				<label>شناسه فیلد<input name="rule_field" value="<?php echo esc_attr( (string) ( $rules['field'] ?? '' ) ); ?>" placeholder="site_type"></label>
				<label>مقدار<input name="rule_value" value="<?php echo esc_attr( (string) ( $rules['value'] ?? '' ) ); ?>" placeholder="edu"></label>
			</div>
			<label>متن قرارداد
				<textarea name="body" rows="16"><?php echo esc_textarea( (string) $contract['body'] ); ?></textarea>
			</label>
			<p class="uf-help">جای‌خالی‌ها: {customer_name} {phone} {business} {items_table} {total_toman} {paid_toman} {remaining_toman} {transaction_id} {gateway} {date} {invoice_number}. مشتری این متن کامل را قبل از پرداخت نمی‌بیند؛ برای او خلاصه باز می‌شود. بند رزرو و بیعانه و جای امضا به قرارداد نهایی اضافه می‌شود. مبلغ دلار در برگ مشتری چاپ نمی‌شود.</p>
			<button class="uf-button" type="submit">ذخیره</button>
		</form>
		<?php
		$this->close();
	}

	/**
	 * Consultations.
	 */
	public function consults(): void {
		$this->open( 'درخواست‌های مشاوره' );
		echo '<table class="uf-table"><thead><tr><th>نام</th><th>موبایل</th><th>پیامک</th><th>خلاصه</th></tr></thead><tbody>';
		foreach ( Store::consults() as $row ) {
			echo '<tr><td>' . esc_html( (string) $row['name'] ) . '</td><td>' . esc_html( (string) $row['phone'] ) . '</td><td>'
				. esc_html( (string) $row['sms_status'] ) . ( '' !== (string) $row['sms_error'] ? '<br><small>' . esc_html( (string) $row['sms_error'] ) . '</small>' : '' )
				. '</td><td><pre>' . esc_html( (string) $row['summary'] ) . '</pre></td></tr>';
		}
		echo '</tbody></table>';
		$this->close();
	}

	/**
	 * Settings.
	 */
	public function settings(): void {
		$settings = Options::all();
		$this->open( 'تنظیمات' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="uf-form">
			<?php wp_nonce_field( 'ultrafact_save_settings' ); ?>
			<input type="hidden" name="action" value="ultrafact_save_settings">
			<section class="uf-panel">
				<h2>قیمت هر دلار</h2>
				<label>تومان برای هر دلار<input type="number" min="0" step="1" name="manual_rate" value="<?php echo esc_attr( (string) $settings['manual_rate'] ); ?>" placeholder="290000"></label>
				<label>کلید API ناوسان، اختیاری<input name="navasan_api_key" value="<?php echo esc_attr( (string) $settings['navasan_api_key'] ); ?>"></label>
				<p class="uf-help">این عدد را خودت وارد می‌کنی. مثلاً اگر دلار ۲۹۰ هزار تومان است، ۲۹۰۰۰۰ بنویس. قیمت دلاری هر گزینه در فرم‌ساز با همین عدد به تومان تبدیل می‌شود و مشتری فقط تومان را می‌بیند. اگر این خانه را خالی بگذاری و کلید ناوسان داشته باشی، نرخ از ناوسان خوانده می‌شود.</p>
			</section>
			<section class="uf-panel">
				<h2>فاکتور</h2>
				<label>نام<input name="company_name" value="<?php echo esc_attr( (string) $settings['company_name'] ); ?>"></label>
				<label>سایت<input name="company_site" value="<?php echo esc_attr( (string) $settings['company_site'] ); ?>"></label>
				<label>تلفن<input name="company_phone" value="<?php echo esc_attr( (string) $settings['company_phone'] ); ?>"></label>
				<label>آدرس<input name="company_address" value="<?php echo esc_attr( (string) $settings['company_address'] ); ?>"></label>
				<label>اعتبار پیش‌فاکتور، روز<input type="number" min="1" name="validity_days" value="<?php echo esc_attr( (string) $settings['validity_days'] ); ?>"></label>
				<label>مهلت مانده بعد از بیعانه، روز. صفر یعنی یادآوری ندارد<input type="number" min="0" name="balance_due_days" value="<?php echo esc_attr( (string) $settings['balance_due_days'] ); ?>"></label>
				<label>شناسهٔ برگهٔ پیگیری سفارش<input type="number" min="0" name="order_page_id" value="<?php echo esc_attr( (string) $settings['order_page_id'] ); ?>"></label>
				<label>شناسهٔ برگهٔ فرم تازه<input type="number" min="0" name="form_page_id" value="<?php echo esc_attr( (string) $settings['form_page_id'] ); ?>"></label>
				<p class="uf-help">برگهٔ پیگیری شورت‌کد [ultrafact_order] را دارد و قالب همان خروجی پلاگین را نشان می‌دهد. برگهٔ فرم تازه شورت‌کد [ultrafact id="…"] است. اگر شناسهٔ پیگیری خالی باشد، پیوند /?ultrafact_order=توکن خود پلاگین صفحه را می‌سازد.</p>
				<label>نکات ثابت<textarea name="invoice_notes" rows="5"><?php echo esc_textarea( (string) $settings['invoice_notes'] ); ?></textarea></label>
				<label>لوگوی فاکتور<input type="file" name="logo" accept="image/*"></label>
				<?php if ( ! empty( $settings['logo_id'] ) ) : ?>
					<label class="uf-check"><input type="checkbox" name="remove_logo" value="1"> حذف لوگو</label>
				<?php endif; ?>
			</section>
			<section class="uf-panel">
				<h2>زرین‌پال</h2>
				<label>مرچنت<input name="zarinpal_merchant" value="<?php echo esc_attr( (string) $settings['zarinpal_merchant'] ); ?>"></label>
				<label class="uf-check"><input type="checkbox" name="zarinpal_sandbox" value="1" <?php checked( ! empty( $settings['zarinpal_sandbox'] ) ); ?>> حالت آزمایشی</label>
				<p class="uf-help">پرداخت یکجا و بیعانه از زرین‌پال می‌رود. مبلغ به تومان و با واحد IRT ارسال می‌شود.</p>
			</section>
			<section class="uf-panel">
				<h2>اسنپ‌پی</h2>
				<label>آدرس API<input name="snapp_base" value="<?php echo esc_attr( (string) $settings['snapp_base'] ); ?>"></label>
				<label>Client ID<input name="snapp_client_id" value="<?php echo esc_attr( (string) $settings['snapp_client_id'] ); ?>"></label>
				<label>Client Secret<input type="password" name="snapp_client_secret" placeholder="خالی بماند تا عوض نشود"></label>
				<label>نام کاربری<input name="snapp_username" value="<?php echo esc_attr( (string) $settings['snapp_username'] ); ?>"></label>
				<label>رمز<input type="password" name="snapp_password" placeholder="خالی بماند تا عوض نشود"></label>
				<label>نوع کمیسیون<input name="snapp_commission" value="<?php echo esc_attr( (string) $settings['snapp_commission'] ); ?>"></label>
				<p class="uf-help">مبلغ کل به ریال می‌رود و قسط‌بندی با خود اسنپ‌پی است. IP سرور و دامنهٔ بازگشت باید در پنل اسنپ‌پی مجاز شده باشد.</p>
			</section>
			<section class="uf-panel">
				<h2>دیجی‌پی</h2>
				<label>آدرس API<input name="digipay_base" value="<?php echo esc_attr( (string) $settings['digipay_base'] ); ?>"></label>
				<label>نام کاربری<input name="digipay_username" value="<?php echo esc_attr( (string) $settings['digipay_username'] ); ?>"></label>
				<label>رمز<input type="password" name="digipay_password" placeholder="خالی بماند تا عوض نشود"></label>
				<label>Client ID<input name="digipay_client_id" value="<?php echo esc_attr( (string) $settings['digipay_client_id'] ); ?>"></label>
				<label>Client Secret<input type="password" name="digipay_client_secret" placeholder="خالی بماند تا عوض نشود"></label>
				<p class="uf-help">آدرس آزمایشی پیش‌فرض uat است. برای پرداخت واقعی آن را به https://api.mydigipay.com/digipay/api عوض کن. مبلغ کل ارسال می‌شود.</p>
			</section>
			<section class="uf-panel">
				<h2>پیامک مشاوره</h2>
				<label>سرویس
					<select name="sms_provider">
						<option value="kavenegar" <?php selected( $settings['sms_provider'], 'kavenegar' ); ?>>کاوه‌نگار</option>
						<option value="melipayamak" <?php selected( $settings['sms_provider'], 'melipayamak' ); ?>>ملی‌پیامک</option>
						<option value="smsir" <?php selected( $settings['sms_provider'], 'smsir' ); ?>>SMS.ir</option>
					</select>
				</label>
				<label>کلید API<input name="sms_api_key" value="<?php echo esc_attr( (string) $settings['sms_api_key'] ); ?>"></label>
				<label>نام کاربری ملی‌پیامک<input name="sms_username" value="<?php echo esc_attr( (string) $settings['sms_username'] ); ?>"></label>
				<label>رمز ملی‌پیامک<input type="password" name="sms_password" placeholder="خالی بماند تا عوض نشود"></label>
				<label>سرشماره / خط<input name="sms_line" value="<?php echo esc_attr( (string) $settings['sms_line'] ); ?>"></label>
				<label>شماره مدیر و کارشناس‌ها، هر شماره یک خط<textarea name="manager_phones" rows="4"><?php echo esc_textarea( (string) $settings['manager_phones'] ); ?></textarea></label>
			</section>
			<button class="uf-button" type="submit">ذخیره تنظیمات</button>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="uf-inline uf-tests">
			<?php wp_nonce_field( 'ultrafact_tools' ); ?>
			<input type="hidden" name="action" value="ultrafact_tools">
			<button class="uf-button uf-button-ghost" name="tool" value="rate">تازه‌کردن نرخ</button>
			<button class="uf-button uf-button-ghost" name="tool" value="zarinpal">آزمایش زرین‌پال</button>
			<button class="uf-button uf-button-ghost" name="tool" value="snapp">آزمایش اسنپ‌پی</button>
			<button class="uf-button uf-button-ghost" name="tool" value="digipay">آزمایش دیجی‌پی</button>
			<button class="uf-button uf-button-ghost" name="tool" value="sms">پیامک آزمایشی</button>
		</form>
		<?php
		$this->close();
	}

	/**
	 * Open the branded shell.
	 */
	private function open( string $title ): void {
		$notice = isset( $_GET['uf_notice'] ) ? sanitize_text_field( wp_unslash( $_GET['uf_notice'] ) ) : '';
		echo '<div class="uf-admin" dir="rtl">';
		echo '<header class="uf-admin-bar"><span class="uf-mark"></span><div><p>وبلبز</p><h1>' . esc_html( $title ) . '</h1></div></header>';
		if ( '' !== $notice ) {
			echo '<p class="uf-notice">' . esc_html( $notice ) . '</p>';
		}
	}

	/**
	 * Close the shell.
	 */
	private function close(): void {
		echo '</div>';
	}
}
