<?php
/**
 * Public and builder HTTP endpoints.
 *
 * @package UltraFact
 */

namespace UltraFact\Rest;

use UltraFact\Notifier;
use UltraFact\Options;
use UltraFact\Payments\Checkout;
use UltraFact\Payments\SnappPay;
use UltraFact\Pdf\Agreement;
use UltraFact\Pricer;
use UltraFact\Quotes;
use UltraFact\Schema;
use UltraFact\Sms\Messenger;
use UltraFact\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Routes used by the public form and the form builder.
 */
final class Api {

	/**
	 * Register REST routes.
	 */
	public function hooks(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Route table.
	 */
	public function routes(): void {
		$public = array(
			'price'    => 'price',
			'quote'    => 'quote',
			'checkout' => 'checkout',
			'consult'  => 'consult',
			'preview'  => 'preview',
			'upload'   => 'upload',
		);

		register_rest_route(
			'ultrafact/v1',
			'/nonce',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'nonce' ),
				'permission_callback' => '__return_true',
			)
		);

		foreach ( $public as $path => $method ) {
			register_rest_route(
				'ultrafact/v1',
				'/' . $path,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, $method ),
					'permission_callback' => array( $this, 'publicPermission' ),
				)
			);
		}

		register_rest_route(
			'ultrafact/v1',
			'/forms',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'createForm' ),
				'permission_callback' => array( $this, 'adminPermission' ),
			)
		);

		register_rest_route(
			'ultrafact/v1',
			'/forms/(?P<id>\d+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'saveForm' ),
				'permission_callback' => array( $this, 'adminPermission' ),
			)
		);
	}

	/**
	 * A fresh REST nonce for a page whose HTML was served from cache.
	 */
	public function nonce(): \WP_REST_Response {
		$response = new \WP_REST_Response( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	/**
	 * Logged-out visitors may call these routes with the nonce printed on the form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function publicPermission( \WP_REST_Request $request ) {
		$nonce = $request->get_header( 'x_wp_nonce' );
		if ( ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error( 'ultrafact_nonce', 'نشست فرم منقضی شده. صفحه را تازه کن.', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Builder routes are for administrators.
	 *
	 * @return bool
	 */
	public function adminPermission(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Live total. Snapp eligibility is optional because it calls their API.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function price( \WP_REST_Request $request ) {
		$prepared = $this->prepared( $request, false );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$snapp = false;
		$note  = '';
		$rial  = (int) $prepared['pricing']['total_toman'] * 10;

		if ( $request->get_param( 'check_snapp' ) && Options::gatewayReady( 'snapp' ) && $rial >= 10000 ) {
			$cache = get_transient( 'ultrafact_eligible_' . $rial );
			if ( is_array( $cache ) ) {
				$snapp = ! empty( $cache['eligible'] );
				$note  = (string) ( $cache['message'] ?? '' );
			} else {
				$result = SnappPay::eligible( $rial );
				$snapp  = $result['eligible'];
				$note   = $result['message'];
				set_transient( 'ultrafact_eligible_' . $rial, $result, 2 * MINUTE_IN_SECONDS );
			}
		}

		return rest_ensure_response(
			array(
				'pricing'  => Quotes::publicPricing( $prepared['pricing'] ),
				'gateways' => array(
					'zarinpal' => Options::gatewayReady( 'zarinpal' ),
					'snapp'    => $snapp,
					'digipay'  => Options::gatewayReady( 'digipay' ),
				),
				'snapp_message' => $note,
			)
		);
	}

	/**
	 * Create or refresh a proforma.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function quote( \WP_REST_Request $request ) {
		if ( Quotes::limited( 'quote', 30 ) ) {
			return new \WP_Error( 'ultrafact_limit', 'تعداد درخواست زیاد است. کمی بعد دوباره تلاش کن.', array( 'status' => 429 ) );
		}

		$prepared = $this->prepared( $request, true );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$rate_error = $this->requireRate( $prepared );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$order    = Quotes::persist( $prepared, 'quote', '', false );
		Notifier::proforma( $order );
		$response = rest_ensure_response( Quotes::present( $order ) );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Accept the contract and send the visitor to a gateway.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function checkout( \WP_REST_Request $request ) {
		if ( Quotes::limited( 'pay', 20 ) ) {
			return new \WP_Error( 'ultrafact_limit', 'تعداد درخواست زیاد است. کمی بعد دوباره تلاش کن.', array( 'status' => 429 ) );
		}

		if ( ! $request->get_param( 'contract_accepted' ) ) {
			return new \WP_Error( 'ultrafact_contract', 'قبل از پرداخت باید متن قرارداد را بپذیری.', array( 'status' => 400 ) );
		}

		$mode = sanitize_key( (string) $request->get_param( 'mode' ) );
		if ( ! in_array( $mode, array( 'full', 'deposit', 'snapp', 'digipay' ), true ) ) {
			return new \WP_Error( 'ultrafact_mode', 'روش پرداخت را انتخاب کن.', array( 'status' => 400 ) );
		}

		$gateway = in_array( $mode, array( 'snapp', 'digipay' ), true ) ? $mode : 'zarinpal';
		if ( ! Options::gatewayReady( $gateway ) ) {
			return new \WP_Error( 'ultrafact_gateway', 'این درگاه هنوز در تنظیمات کامل نشده است.', array( 'status' => 400 ) );
		}

		$prepared = $this->prepared( $request, true );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$rate_error = $this->requireRate( $prepared );
		if ( is_wp_error( $rate_error ) ) {
			return $rate_error;
		}

		$order  = Quotes::persist( $prepared, 'pending', $mode, true );
		$result = Checkout::begin( $order, $mode );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$fresh = Store::findOrder( (int) $order['id'] );
		$body  = Quotes::present( $fresh ?? $order );
		$body['redirect'] = $result['redirect'];
		$response         = rest_ensure_response( $body );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Store a consultation and text the saved numbers.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function consult( \WP_REST_Request $request ) {
		if ( Quotes::limited( 'consult', 5 ) ) {
			return new \WP_Error( 'ultrafact_limit', 'درخواست مشاوره تکرار شده است. کمی بعد دوباره تلاش کن.', array( 'status' => 429 ) );
		}

		$prepared = $this->prepared( $request, true );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		if ( empty( $prepared['form']['settings']['consultation'] ) ) {
			return new \WP_Error( 'ultrafact_consult', 'درخواست مشاوره برای این فرم بسته است.', array( 'status' => 400 ) );
		}

		$customer = $prepared['customer'];
		if ( strlen( preg_replace( '/\D+/', '', (string) $customer['phone'] ) ) < 10 ) {
			return new \WP_Error( 'ultrafact_phone', 'برای مشاوره شماره تماس لازم است.', array( 'status' => 400 ) );
		}

		$summary = $this->summary( $prepared );
		$id      = Store::insertConsult(
			array(
				'form_id' => (int) $prepared['form']['id'],
				'name'    => (string) $customer['name'],
				'phone'   => (string) $customer['phone'],
				'summary' => $summary,
				'answers' => $prepared['answers'],
			)
		);

		$message = "اولترا فکت\nدرخواست مشاوره\n" . $summary;
		$sent    = Messenger::send( $message, Options::phones() );
		Store::updateConsult(
			$id,
			array(
				'sms_status' => $sent['ok'] ? 'sent' : 'failed',
				'sms_error'  => $sent['error'],
			)
		);

		return rest_ensure_response(
			array(
				'ok'        => true,
				'sms_sent'  => $sent['ok'],
				'sms_error' => $sent['ok'] ? '' : 'درخواست ثبت شد، اما پیامک نرفت.',
			)
		);
	}

	/**
	 * Contract text for the current answers, before payment.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( \WP_REST_Request $request ) {
		$prepared = $this->prepared( $request, false );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$order = array(
			'public_number' => 'پیش‌نمایش',
			'created_at'    => current_time( 'mysql' ),
			'status'        => 'quote',
			'payment_mode'  => sanitize_key( (string) $request->get_param( 'mode' ) ),
			'answers'       => $prepared['answers'],
			'customer'      => $prepared['customer'],
			'pricing'       => $prepared['pricing'],
		);

		return rest_ensure_response( array( 'html' => Agreement::preview( $order ) ) );
	}

	/**
	 * Store a logo and return the relative path the form can submit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function upload( \WP_REST_Request $request ) {
		unset( $request );

		if ( empty( $_FILES['logo'] ) || ! is_array( $_FILES['logo'] ) ) {
			return new \WP_Error( 'ultrafact_file', 'فایلی انتخاب نشده است.', array( 'status' => 400 ) );
		}

		$file = $_FILES['logo'];
		if ( (int) ( $file['size'] ?? 0 ) > 2 * MB_IN_BYTES ) {
			return new \WP_Error( 'ultrafact_file', 'حجم لوگو باید کمتر از ۲ مگابایت باشد.', array( 'status' => 400 ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$checked = wp_check_filetype_and_ext( (string) $file['tmp_name'], (string) $file['name'] );
		$allowed = array( 'jpg', 'jpeg', 'png', 'gif', 'webp' );
		if ( empty( $checked['ext'] ) || ! in_array( strtolower( (string) $checked['ext'] ), $allowed, true ) ) {
			return new \WP_Error( 'ultrafact_file', 'لوگو باید تصویر باشد.', array( 'status' => 400 ) );
		}

		$moved = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array(
					'jpg|jpeg' => 'image/jpeg',
					'png'      => 'image/png',
					'gif'      => 'image/gif',
					'webp'     => 'image/webp',
				),
			)
		);

		if ( ! empty( $moved['error'] ) ) {
			return new \WP_Error( 'ultrafact_file', (string) $moved['error'], array( 'status' => 400 ) );
		}

		$uploads = wp_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . 'ultrafact/logos';
		wp_mkdir_p( $dir );
		$ext  = strtolower( (string) $checked['ext'] );
		$name = wp_unique_filename( $dir, 'logo-' . wp_generate_password( 8, false, false ) . '.' . $ext );
		$dest = $dir . '/' . $name;

		if ( ! rename( (string) $moved['file'], $dest ) ) {
			return new \WP_Error( 'ultrafact_file', 'ذخیره لوگو انجام نشد.', array( 'status' => 500 ) );
		}

		return rest_ensure_response( array( 'path' => 'ultrafact/logos/' . $name ) );
	}

	/**
	 * Create an empty form and return it to the builder.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function createForm( \WP_REST_Request $request ): \WP_REST_Response {
		$id = Store::saveForm(
			0,
			sanitize_text_field( (string) ( $request->get_param( 'title' ) ?: 'فرم تازه' ) ),
			'draft',
			Schema::sanitize( array() ),
			Schema::settings( array() )
		);

		return rest_ensure_response( Store::findForm( $id ) );
	}

	/**
	 * Save the builder document.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function saveForm( \WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$form = Store::findForm( $id );
		if ( ! $form ) {
			return new \WP_Error( 'ultrafact_form', 'فرم پیدا نشد.', array( 'status' => 404 ) );
		}

		$schema = $request->get_param( 'schema' );
		$settings = $request->get_param( 'settings' );
		Store::saveForm(
			$id,
			sanitize_text_field( (string) $request->get_param( 'title' ) ),
			sanitize_key( (string) $request->get_param( 'status' ) ),
			Schema::sanitize( is_array( $schema ) ? $schema : array() ),
			Schema::settings( is_array( $settings ) ? $settings : array() )
		);

		return rest_ensure_response( Store::findForm( $id ) );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function prepared( \WP_REST_Request $request, bool $validate ) {
		$answers = $request->get_param( 'answers' );
		return Quotes::prepare(
			(int) $request->get_param( 'form_id' ),
			is_array( $answers ) ? $answers : array(),
			sanitize_text_field( (string) $request->get_param( 'token' ) ),
			$validate
		);
	}

	/**
	 * @param array<string,mixed> $prepared Prepared submission.
	 * @return true|\WP_Error
	 */
	private function requireRate( array $prepared ) {
		if ( (float) ( $prepared['pricing']['rate'] ?? 0 ) <= 0 ) {
			return new \WP_Error( 'ultrafact_rate', 'قیمت‌ها هنوز تنظیم نشده‌اند.', array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Text body of a consultation SMS.
	 *
	 * @param array<string,mixed> $prepared Prepared submission.
	 */
	private function summary( array $prepared ): string {
		$customer = $prepared['customer'];
		$lines    = array(
			'نام: ' . (string) $customer['name'],
			'موبایل: ' . (string) $customer['phone'],
			'حوزه: ' . (string) $customer['business'],
		);

		foreach ( $prepared['pricing']['lines'] ?? array() as $line ) {
			if ( is_array( $line ) ) {
				$lines[] = (string) $line['label'];
			}
		}

		$total = (int) ( $prepared['pricing']['total_toman'] ?? 0 );
		if ( $total > 0 ) {
			$lines[] = 'جمع: ' . number_format( $total ) . ' تومان';
		}

		return implode( "\n", $lines );
	}
}
