<?php
/**
 * The CRM case is created once and later payments only refer to it.
 *
 * @package UltraFact
 */

define( 'ABSPATH', __DIR__ );

require dirname( __DIR__ ) . '/includes/Delivery.php';

use UltraFact\Delivery;

$failed = 0;

function check( bool $ok, string $message ): void {
	global $failed;
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$message}\n" );
	}
}

$order = array(
	'id'        => 8,
	'parent_id' => 0,
	'phone'     => '09120000000',
	'customer'  => array( 'name' => 'نیلوفر', 'phone' => '09120000000' ),
	'answers'   => array( 'site_type' => 'company', 'pages' => '5' ),
	'pricing'   => array( 'total_toman' => 100000 ),
);
$deposit = array( 'id' => 1, 'status' => 'verified', 'amount_toman' => 30000, 'verified_toman' => 30000 );
$balance = array( 'id' => 2, 'status' => 'verified', 'amount_toman' => 70000, 'verified_toman' => 70000 );

$first = Delivery::events( $order, array( $deposit ), false, 0 );
check( 1 === count( $first ) && 'case' === $first[0]['kind'] && 'crm_case:8' === $first[0]['key'], 'the first payment opens one case' );

$again = Delivery::events( $order, array( $deposit, $balance ), true, 1 );
check( 1 === count( $again ) && 'crm_note:2' === $again[0]['key'], 'settlement refers to the same case' );
$repeat = Delivery::events( $order, array( $deposit, $balance ), true, 1 );
check( $again === $repeat, 'a repeated pass plans the same event' );

$child = $order;
$child['id'] = 9;
$child['parent_id'] = 8;
$child['pricing'] = array( 'total_toman' => 25000 );
$extra = array( 'id' => 3, 'status' => 'verified', 'amount_toman' => 25000, 'verified_toman' => 25000 );
$linked = Delivery::events( $child, array( $extra ), true, 1 );
check( 1 === count( $linked ) && 'crm_note:3' === $linked[0]['key'] && 'crm_case:8' === Delivery::caseKey( $child ), 'a supplement uses the original case' );

$payload = Delivery::payload( $order, array( $deposit ), 1 );
check( 'نیلوفر' === $payload['name'] && 'company' === $payload['project'] && 30000 === $payload['payment']['paid_toman'], 'the case carries the customer and the payment summary' );
check( Delivery::TASK === $payload['task'], 'the task is the first contact' );
check( '' !== Delivery::MISSING_API, 'a missing API is named instead of invented' );

if ( $failed > 0 ) {
	fwrite( STDERR, "{$failed} failed\n" );
	exit( 1 );
}

echo "delivery ok\n";
