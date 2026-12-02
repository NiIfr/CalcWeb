<?php
/**
 * Plugin settings.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and stores the single settings option.
 */
final class Options {

	public const KEY = 'ultrafact_settings';

	/**
	 * Default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'manual_rate'          => 0,
			'navasan_api_key'      => '',
			'validity_days'        => 7,
			'balance_due_days'     => 0,
			'order_page_id'        => 0,
			'form_page_id'         => 0,
			'invoice_notes'        => Defaults::notes(),
			'company_name'         => 'وبلبز',
			'company_site'         => 'https://weblabs.ir',
			'company_phone'        => '',
			'company_address'      => '',
			'logo_id'              => 0,
			'zarinpal_merchant'    => '',
			'zarinpal_sandbox'     => 1,
			'snapp_base'           => 'https://api.snapppay.ir',
			'snapp_client_id'      => '',
			'snapp_client_secret'  => '',
			'snapp_username'       => '',
			'snapp_password'       => '',
			'snapp_commission'     => 'TYPE1',
			'digipay_base'         => 'https://uat.mydigipay.info/digipay/api',
			'digipay_username'     => '',
			'digipay_password'     => '',
			'digipay_client_id'    => '',
			'digipay_client_secret'=> '',
			'sms_provider'         => 'kavenegar',
			'sms_api_key'          => '',
			'sms_username'         => '',
			'sms_password'         => '',
			'sms_line'             => '',
			'manager_phones'       => '',
		);
	}

	/**
	 * Merged settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Replace settings.
	 *
	 * @param array<string,mixed> $settings Clean settings.
	 */
	public static function save( array $settings ): void {
		update_option( self::KEY, array_merge( self::defaults(), $settings ), false );
	}

	/**
	 * Whether a gateway has the credentials it needs to be offered.
	 */
	public static function gatewayReady( string $gateway ): bool {
		$settings = self::all();

		if ( 'zarinpal' === $gateway ) {
			return strlen( (string) $settings['zarinpal_merchant'] ) >= 36;
		}

		if ( 'snapp' === $gateway ) {
			return '' !== $settings['snapp_client_id'] && '' !== $settings['snapp_username'] && '' !== $settings['snapp_password'];
		}

		if ( 'digipay' === $gateway ) {
			return '' !== $settings['digipay_username'] && '' !== $settings['digipay_client_id'] && '' !== $settings['digipay_client_secret'];
		}

		return false;
	}

	/**
	 * Manager and expert phone numbers, one per line in settings.
	 *
	 * @return string[]
	 */
	public static function phones(): array {
		$lines = preg_split( '/\r\n|\r|\n|,/', (string) self::all()['manager_phones'] );
		$phones = array();

		foreach ( (array) $lines as $line ) {
			$phone = Phone::local( (string) $line );
			if ( strlen( $phone ) >= 10 && ! in_array( $phone, $phones, true ) ) {
				$phones[] = $phone;
			}
		}

		return $phones;
	}
}
