<?php
/**
 * Admin form posts.
 *
 * @package UltraFact
 */

namespace UltraFact\Admin;

use UltraFact\Defaults;
use UltraFact\Notifier;
use UltraFact\Options;
use UltraFact\Phone;
use UltraFact\Supplement;
use UltraFact\Payments\DigiPay;
use UltraFact\Payments\SnappPay;
use UltraFact\Payments\Zarinpal;
use UltraFact\Rates;
use UltraFact\Schema;
use UltraFact\Sms\Messenger;
use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Saves settings, contracts, and connection tests.
 */
final class Actions {

	/**
	 * Register admin-post handlers.
	 */
	public function hooks(): void {
		add_action( 'admin_post_ultrafact_save_settings', array( $this, 'settings' ) );
		add_action( 'admin_post_ultrafact_tools', array( $this, 'tools' ) );
		add_action( 'admin_post_ultrafact_new_form', array( $this, 'newForm' ) );
		add_action( 'admin_post_ultrafact_delete_form', array( $this, 'deleteForm' ) );
		add_action( 'admin_post_ultrafact_new_contract', array( $this, 'newContract' ) );
		add_action( 'admin_post_ultrafact_save_contract', array( $this, 'saveContract' ) );
		add_action( 'admin_post_ultrafact_delete_contract', array( $this, 'deleteContract' ) );
		add_action( 'admin_post_ultrafact_supplement', array( $this, 'supplement' ) );
	}

	/**
	 * Save settings.
	 */
	public function settings(): void {
		$this->guard( 'ultrafact_save_settings' );
		$previous = Options::all();
		$secret   = static function ( string $key ) use ( $previous ): string {
			$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			return '' !== $value ? $value : (string) $previous[ $key ];
		};

		$provider = isset( $_POST['sms_provider'] ) ? sanitize_key( wp_unslash( $_POST['sms_provider'] ) ) : 'kavenegar';
		if ( ! in_array( $provider, array( 'kavenegar', 'melipayamak', 'smsir' ), true ) ) {
			$provider = 'kavenegar';
		}

		$settings = array(
			'manual_rate'           => max( 0, (float) ( $_POST['manual_rate'] ?? 0 ) ),
			'navasan_api_key'       => isset( $_POST['navasan_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['navasan_api_key'] ) ) : '',
			'validity_days'         => max( 1, (int) ( $_POST['validity_days'] ?? 7 ) ),
			'balance_due_days'      => max( 0, (int) ( $_POST['balance_due_days'] ?? 0 ) ),
			'order_page_id'         => max( 0, (int) ( $_POST['order_page_id'] ?? 0 ) ),
			'form_page_id'          => max( 0, (int) ( $_POST['form_page_id'] ?? 0 ) ),
			'invoice_notes'         => isset( $_POST['invoice_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['invoice_notes'] ) ) : Defaults::notes(),
			'company_name'          => isset( $_POST['company_name'] ) ? sanitize_text_field( wp_unslash( $_POST['company_name'] ) ) : '',
			'company_site'          => isset( $_POST['company_site'] ) ? esc_url_raw( wp_unslash( $_POST['company_site'] ) ) : '',
			'company_phone'         => isset( $_POST['company_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['company_phone'] ) ) : '',
			'company_address'       => isset( $_POST['company_address'] ) ? sanitize_text_field( wp_unslash( $_POST['company_address'] ) ) : '',
			'logo_id'               => (int) $previous['logo_id'],
			'zarinpal_merchant'     => isset( $_POST['zarinpal_merchant'] ) ? sanitize_text_field( wp_unslash( $_POST['zarinpal_merchant'] ) ) : '',
			'zarinpal_sandbox'      => empty( $_POST['zarinpal_sandbox'] ) ? 0 : 1,
			'snapp_base'            => isset( $_POST['snapp_base'] ) ? esc_url_raw( wp_unslash( $_POST['snapp_base'] ) ) : '',
			'snapp_client_id'       => isset( $_POST['snapp_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['snapp_client_id'] ) ) : '',
			'snapp_client_secret'   => $secret( 'snapp_client_secret' ),
			'snapp_username'        => isset( $_POST['snapp_username'] ) ? sanitize_text_field( wp_unslash( $_POST['snapp_username'] ) ) : '',
			'snapp_password'        => $secret( 'snapp_password' ),
			'snapp_commission'      => isset( $_POST['snapp_commission'] ) ? sanitize_text_field( wp_unslash( $_POST['snapp_commission'] ) ) : 'TYPE1',
			'digipay_base'          => isset( $_POST['digipay_base'] ) ? esc_url_raw( wp_unslash( $_POST['digipay_base'] ) ) : '',
			'digipay_username'      => isset( $_POST['digipay_username'] ) ? sanitize_text_field( wp_unslash( $_POST['digipay_username'] ) ) : '',
			'digipay_password'      => $secret( 'digipay_password' ),
			'digipay_client_id'     => isset( $_POST['digipay_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['digipay_client_id'] ) ) : '',
			'digipay_client_secret' => $secret( 'digipay_client_secret' ),
			'sms_provider'          => $provider,
			'sms_api_key'           => isset( $_POST['sms_api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['sms_api_key'] ) ) : '',
			'sms_username'          => isset( $_POST['sms_username'] ) ? sanitize_text_field( wp_unslash( $_POST['sms_username'] ) ) : '',
			'sms_password'          => $secret( 'sms_password' ),
			'sms_line'              => isset( $_POST['sms_line'] ) ? sanitize_text_field( wp_unslash( $_POST['sms_line'] ) ) : '',
			'manager_phones'        => isset( $_POST['manager_phones'] ) ? sanitize_textarea_field( wp_unslash( $_POST['manager_phones'] ) ) : '',
		);

		if ( ! empty( $_POST['remove_logo'] ) ) {
			$settings['logo_id'] = 0;
		}

		if ( ! empty( $_FILES['logo']['name'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attachment = media_handle_upload( 'logo', 0 );
			if ( ! is_wp_error( $attachment ) ) {
				$settings['logo_id'] = (int) $attachment;
			}
		}

		Options::save( $settings );
		delete_transient( 'ultrafact_rate' );
		$this->back( 'ultrafact-settings', 'تنظیمات ذخیره شد.' );
	}

	/**
	 * Rate refresh and connection tests.
	 */
	public function tools(): void {
		$this->guard( 'ultrafact_tools' );
		$tool = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : '';

		if ( 'rate' === $tool ) {
			$rate = Rates::refresh();
			$note = $rate['toman'] > 0 ? 'نرخ: ' . number_format( (float) $rate['toman'] ) . ' تومان (' . $rate['source'] . ')' : 'نرخی پیدا نشد.';
			$this->back( 'ultrafact-settings', $note );
		}

		$result = array( 'ok' => false, 'message' => 'ابزار شناخته نیست.' );
		if ( 'zarinpal' === $tool ) {
			$result = Zarinpal::probe();
		} elseif ( 'snapp' === $tool ) {
			$result = SnappPay::probe();
		} elseif ( 'digipay' === $tool ) {
			$result = DigiPay::probe();
		} elseif ( 'sms' === $tool ) {
			$sent   = Messenger::probe();
			$result = array( 'ok' => $sent['ok'], 'message' => $sent['ok'] ? 'پیامک آزمایشی فرستاده شد.' : $sent['error'] );
		}

		$this->back( 'ultrafact-settings', $result['message'] );
	}

	/**
	 * Create a blank form.
	 */
	public function newForm(): void {
		$this->guard( 'ultrafact_new_form' );
		$id = Store::saveForm( 0, 'فرم تازه', 'draft', Schema::sanitize( array() ), Schema::settings( Defaults::settings() ) );
		wp_safe_redirect( admin_url( 'admin.php?page=ultrafact-form&form_id=' . $id ) );
		exit;
	}

	/**
	 * Delete a form.
	 */
	public function deleteForm(): void {
		$this->guard( 'ultrafact_delete_form' );
		Store::deleteForm( isset( $_POST['form_id'] ) ? (int) $_POST['form_id'] : 0 );
		$this->back( 'ultrafact-forms', 'فرم حذف شد.' );
	}

	/**
	 * Create a contract template.
	 */
	public function newContract(): void {
		$this->guard( 'ultrafact_new_contract' );
		$id = Store::saveContract( 0, 'قالب تازه', '<p>متن قرارداد را اینجا بنویس.</p>', array(), false );
		wp_safe_redirect( admin_url( 'admin.php?page=ultrafact-contract&contract_id=' . $id ) );
		exit;
	}

	/**
	 * Save a contract template.
	 */
	public function saveContract(): void {
		$this->guard( 'ultrafact_save_contract' );
		$id    = isset( $_POST['contract_id'] ) ? (int) $_POST['contract_id'] : 0;
		$field = isset( $_POST['rule_field'] ) ? sanitize_key( wp_unslash( $_POST['rule_field'] ) ) : '';
		$value = isset( $_POST['rule_value'] ) ? sanitize_text_field( wp_unslash( $_POST['rule_value'] ) ) : '';
		$rules = array();
		if ( '' !== $field && '' !== $value ) {
			$rules[] = array(
				'field'    => $field,
				'operator' => 'eq',
				'value'    => $value,
			);
		}

		$body = isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '';
		Store::saveContract(
			$id,
			isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : 'قالب',
			$body,
			$rules,
			! empty( $_POST['is_default'] )
		);
		$this->back( 'ultrafact-contracts', 'قالب ذخیره شد.' );
	}

	/**
	 * Delete a contract template.
	 */
	public function deleteContract(): void {
		$this->guard( 'ultrafact_delete_contract' );
		Store::deleteContract( isset( $_POST['contract_id'] ) ? (int) $_POST['contract_id'] : 0 );
		$this->back( 'ultrafact-contracts', 'قالب حذف شد.' );
	}

	/**
	 * Extra work during a project. The original order keeps its amount.
	 */
	public function supplement(): void {
		$this->guard( 'ultrafact_supplement' );
		$parent = Store::findOrder( isset( $_POST['order_id'] ) ? (int) $_POST['order_id'] : 0 );
		if ( ! $parent || (int) ( $parent['parent_id'] ?? 0 ) > 0 ) {
			$this->back( 'ultrafact-orders', 'پیش‌فاکتور تکمیلی فقط روی سفارش اصلی ساخته می‌شود.' );
		}

		$toman = (int) preg_replace( '/\D+/', '', (string) ( $_POST['amount'] ?? '0' ) );
		$label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		if ( $toman < 1000 ) {
			$this->back( 'ultrafact-orders', 'مبلغ تکمیلی باید حداقل ۱۰۰۰ تومان باشد.' );
		}

		$built   = Supplement::pricing( $parent, $label, $toman );
		$days    = max( 1, (int) Options::all()['validity_days'] );
		$zone    = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$until   = ( new \DateTimeImmutable( 'now', $zone ) )->modify( '+' . $days . ' days' )->format( 'Y-m-d H:i:s' );
		$pricing = $built['pricing'];
		$pricing['valid_until'] = $until;
		$id      = Store::insertOrder(
			array(
				'form_id'     => (int) $parent['form_id'],
				'token'       => bin2hex( random_bytes( 16 ) ),
				'status'      => 'quote',
				'parent_id'   => (int) $parent['id'],
				'phone'       => Phone::local( (string) ( $parent['phone'] ?? ( $parent['customer']['phone'] ?? '' ) ) ),
				'valid_until' => $until,
				'customer'    => $parent['customer'],
				'answers'     => $parent['answers'],
				'pricing'     => $pricing,
			)
		);
		$child = Store::findOrder( $id );
		if ( $child ) {
			Notifier::proforma( $child );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=ultrafact-orders&order=' . $id . '&uf_notice=' . rawurlencode( 'پیش‌فاکتور تکمیلی ساخته شد.' ) ) );
		exit;
	}

	/**
	 * Capability and nonce.
	 */
	private function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'اجازه نداری.', 'ultrafact' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Return to a screen with a short notice.
	 */
	private function back( string $page, string $notice ): void {
		wp_safe_redirect( admin_url( 'admin.php?page=' . $page . '&uf_notice=' . rawurlencode( $notice ) ) );
		exit;
	}
}
