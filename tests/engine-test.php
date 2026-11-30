<?php
/**
 * Pure checks for price, conditions, dates, and contracts.
 *
 * @package UltraFact
 */

define( 'ABSPATH', __DIR__ );

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * Minimal stand-in for the WordPress escaper.
	 *
	 * @param mixed $text Text.
	 */
	function esc_html( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

require dirname( __DIR__ ) . '/includes/Money.php';
require dirname( __DIR__ ) . '/includes/Digits.php';
require dirname( __DIR__ ) . '/includes/Jalali.php';
require dirname( __DIR__ ) . '/includes/Conditions.php';
require dirname( __DIR__ ) . '/includes/Pricer.php';
require dirname( __DIR__ ) . '/includes/Rate/Parser.php';
require dirname( __DIR__ ) . '/includes/Contracts.php';
require dirname( __DIR__ ) . '/includes/Defaults.php';
require dirname( __DIR__ ) . '/includes/Documents.php';

use UltraFact\Contracts;
use UltraFact\Defaults;
use UltraFact\Documents;
use UltraFact\Jalali;
use UltraFact\Money;
use UltraFact\Pricer;
use UltraFact\Rate\Parser;

$failed = 0;

function check( bool $ok, string $message ): void {
	global $failed;
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$message}\n" );
	}
}

check( 82000000 === Money::toman( 100, 820000 ), 'toman from usd' );
check( 820000000 === Money::rial( 82000000 ), 'rial from toman' );
check( 0 === Money::toman( 10, 0 ), 'zero rate' );

[ $jy, $jm, $jd ] = Jalali::toJalali( 2024, 3, 20 );
check( 1403 === $jy && 1 === $jm && 1 === $jd, 'nowruz 1403' );

$warned = false;
set_error_handler(
	static function () use ( &$warned ): bool {
		$warned = true;
		return true;
	}
);
Jalali::toJalali( 2024, 0, 0 );
restore_error_handler();
check( ! $warned, 'a zero month does not warn' );
check( '1403/01/01' === Jalali::format( gmmktime( 0, 0, 0, 3, 20, 2024 ) ), 'format nowruz without wp_date' );

check( 165000.0 === Parser::navasan( array( 'usd_sell' => array( 'value' => '1650000' ) ) ), 'navasan rial' );
check( 82000.0 === Parser::navasan( array( 'usd_sell' => array( 'value' => '82000' ) ) ), 'navasan toman' );
check( null === Parser::navasan( array() ), 'navasan empty' );

$form     = Defaults::form();
$schema   = $form['schema'];
$settings = $form['settings'];
$rate     = 100000.0;

$shop = Pricer::calculate(
	$schema,
	array(
		'site_type'     => 'shop',
		'shop_features' => array( 'gateway', 'vendors' ),
		'edu_features'  => array( 'lms' ),
		'timeline'      => 'fast',
	),
	$rate,
	$settings
);

check( 1800.0 === $shop['total_usd'], 'shop total excludes hidden edu option' );
check( 180000000 === $shop['total_toman'], 'shop toman' );
check( 54000000 === $shop['deposit_toman'], 'thirty percent deposit' );
check( 126000000 === $shop['balance_after_deposit'], 'balance after deposit' );

$edu = Pricer::calculate(
	$schema,
	array(
		'site_type'    => 'edu',
		'edu_features' => array( 'lms', 'certificate' ),
		'timeline'     => 'standard',
	),
	$rate,
	$settings
);
check( 1230.0 === $edu['total_usd'], 'edu checkbox sum' );

$fixed = $settings;
$fixed['deposit_type']  = 'fixed_usd';
$fixed['deposit_value'] = 5000;
$capped = Pricer::calculate( $schema, array( 'site_type' => 'personal', 'timeline' => 'standard' ), $rate, $fixed );
check( 400.0 === $capped['deposit_usd'], 'fixed deposit capped at total' );
check( 40000000 === Pricer::chargeToman( 'full', $capped ), 'full charge' );
check( 40000000 === Pricer::chargeToman( 'snapp', $capped ), 'snapp charges full amount' );
check( 40000000 === Pricer::chargeToman( 'deposit', $capped ), 'deposit charge' );

$errors = Pricer::validate( $schema, array( 'phone' => '123' ) );
check( count( $errors ) > 0, 'required fields fail' );

$templates = array(
	array( 'title' => 'default', 'is_default' => 1, 'rules' => array() ),
	array(
		'title'      => 'edu',
		'is_default' => 0,
		'rules'      => array(
			array( 'field' => 'site_type', 'operator' => 'eq', 'value' => 'edu' ),
		),
	),
	array(
		'title'      => 'shop',
		'is_default' => 0,
		'rules'      => array(
			array( 'field' => 'site_type', 'operator' => 'eq', 'value' => 'shop' ),
		),
	),
);

check( 'edu' === Contracts::pick( $templates, array( 'site_type' => 'edu' ) )['title'], 'edu contract' );
check( 'shop' === Contracts::pick( $templates, array( 'site_type' => 'shop' ) )['title'], 'shop contract' );
check( 'default' === Contracts::pick( $templates, array( 'site_type' => 'company' ) )['title'], 'fallback contract' );
check( 'سلام علی' === Contracts::fill( 'سلام {customer_name}', array( 'customer_name' => 'علی' ) ), 'placeholder' );
check( 'تأییدشده' === Documents::watermark( 'paid' ), 'paid watermark' );
check( 'بیعانه ثبت شد' === Documents::watermark( 'deposit' ), 'deposit watermark' );
check( str_contains( Documents::watermark( 'quote' ), 'پیش‌فاکتور' ), 'quote watermark' );

$sample = array(
	'public_number' => 'UF-1',
	'created_at'    => '2024-03-20 00:00:00',
	'status'        => 'quote',
	'payment_mode'  => 'deposit',
	'answers'       => array( 'site_type' => 'edu' ),
	'customer'      => array( 'name' => 'علی', 'phone' => '09120000000', 'business' => 'آموزش' ),
	'pricing'       => array(
		'lines'                 => array(
			array( 'label' => 'سایت آموزشی', 'usd' => 900, 'toman' => 261000000 ),
		),
		'total_toman'           => 261000000,
		'deposit_toman'         => 78300000,
		'balance_after_deposit' => 182700000,
		'rate'                  => 290000,
	),
);
$summary = Contracts::customerSummary( $sample, 'deposit' );
$table   = Contracts::itemsTable( $sample['pricing'] );
$signed  = Contracts::closing( $sample, 'وبلبز' );
check( ! str_contains( $summary, 'دلار' ), 'customer summary hides dollar' );
check( str_contains( $summary, 'رزرو و بیعانه' ), 'customer summary explains deposit' );
check( str_contains( $summary, 'آموزشی' ), 'customer summary names the site type' );
check( ! str_contains( $table, 'دلار' ) && str_contains( $table, 'تومان' ), 'customer lines are toman only' );
check( str_contains( $signed, 'امضا' ) && str_contains( $signed, 'رزرو و بیعانه' ), 'issued contract has signature and deposit terms' );
check( ! str_contains( Contracts::withoutDollar( 'معادل ۱۰ دلار.' ), 'دلار' ), 'dollar sentence is removed' );

if ( 0 !== $failed ) {
	fwrite( STDERR, "{$failed} failed\n" );
	exit( 1 );
}

echo "engine ok\n";
