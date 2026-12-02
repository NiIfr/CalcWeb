<?php
/**
 * Balance, expiry, and a late return for an attempt that started in time.
 *
 * @package UltraFact
 */

define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );

require dirname( __DIR__ ) . '/includes/Money.php';
require dirname( __DIR__ ) . '/includes/Pricer.php';
require dirname( __DIR__ ) . '/includes/Documents.php';
require dirname( __DIR__ ) . '/includes/Ledger.php';
require dirname( __DIR__ ) . '/includes/Validity.php';
require dirname( __DIR__ ) . '/includes/Attempt.php';
require dirname( __DIR__ ) . '/includes/Payments/GatewayAmount.php';
require dirname( __DIR__ ) . '/includes/Payments/ReturnMatcher.php';
require dirname( __DIR__ ) . '/includes/Payments/Settlement.php';
require dirname( __DIR__ ) . '/includes/Payments/Recovery.php';

use UltraFact\Attempt;
use UltraFact\Ledger;
use UltraFact\Payments\Recovery;
use UltraFact\Payments\Settlement;
use UltraFact\Validity;

$failed = 0;

function check( bool $ok, string $message ): void {
	global $failed;
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$message}\n" );
	}
}

function order( array $extra = array() ): array {
	return array_replace(
		array(
			'id'           => 10,
			'status'       => 'quote',
			'payment_mode' => '',
			'created_at'   => '2026-12-01 10:00:00',
			'valid_until'  => '2026-12-20 10:00:00',
			'pricing'      => array(
				'total_toman'   => 100000,
				'deposit_toman' => 30000,
				'rate'          => 290000,
				'lines'         => array( array( 'label' => 'فروشگاهی', 'toman' => 100000 ) ),
			),
		),
		$extra
	);
}

function payment( array $extra = array() ): array {
	return array_replace(
		array(
			'id'             => 1,
			'order_id'       => 10,
			'gateway'        => 'zarinpal',
			'mode'           => 'full',
			'amount_toman'   => 100000,
			'amount_rial'    => 1000000,
			'verified_toman' => 0,
			'authority'      => 'AUTH1',
			'ref_id'         => '',
			'status'         => 'pending',
			'raw'            => array(),
		),
		$extra
	);
}

function callback( array $extra = array() ): array {
	return array_replace(
		array(
			'gateway'         => 'zarinpal',
			'attempt_id'      => 0,
			'authority'       => 'AUTH1',
			'status'          => 'OK',
			'transaction_id'  => '',
			'provider_id'     => '',
			'reported_amount' => null,
		),
		$extra
	);
}

function success( string $ref, int $toman ): array {
	return array(
		'outcome'         => 'success',
		'ref'             => $ref,
		'verified_toman'  => $toman,
		'reported_amount' => null,
		'message'         => '',
		'raw'             => array( 'ref' => $ref ),
	);
}

$plain = Ledger::project( order(), array() );
check( 'quote' === $plain['status'] && 0 === $plain['paid'] && 100000 === $plain['remaining'], 'a proforma without payment keeps the agreed amount' );

$now = strtotime( '2026-12-02 10:00:00' );
$open = Attempt::quote( 'full', order(), array(), $now, 7 );
check( $open['ok'] && 100000 === $open['toman'], 'full payment uses the stored total' );
$deposit = Attempt::quote( 'deposit', order(), array(), $now, 7 );
check( $deposit['ok'] && 30000 === $deposit['toman'], 'deposit uses the stored deposit' );

$expired = order( array( 'valid_until' => '2026-11-01 10:00:00' ) );
$blocked = Attempt::quote( 'full', $expired, array(), $now, 7 );
check( ! $blocked['ok'] && 'ultrafact_expired' === $blocked['code'], 'an expired proforma cannot start a payment' );

$old = order( array( 'valid_until' => '', 'created_at' => '2026-11-01 10:00:00' ) );
check( Validity::expired( $old, $now, 7 ), 'an older order without a stored deadline uses its creation date' );
$recent = order( array( 'valid_until' => '', 'created_at' => '2026-12-01 10:00:00' ) );
check( ! Validity::expired( $recent, $now, 7 ), 'a recent order without a stored deadline is still open' );

$late = Settlement::apply( $expired, array( payment() ), callback(), success( 'LATE', 100000 ) );
check( 'paid' === $late['order']['status'] && 'LATE' === $late['order']['pricing']['transaction_id'], 'a return for an attempt started in time is still recorded' );

$held = Settlement::apply(
	order( array( 'status' => 'pending' ) ),
	array( payment( array( 'mode' => 'deposit', 'amount_toman' => 30000, 'amount_rial' => 300000 ) ) ),
	callback(),
	success( 'DEP', 30000 )
);
check( 'deposit' === $held['order']['status'] && 70000 === (int) $held['order']['pricing']['remaining_toman'], 'deposit leaves the balance' );
$rest = payment( array( 'id' => 2, 'mode' => 'balance', 'authority' => 'AUTH2', 'amount_toman' => 70000, 'amount_rial' => 700000 ) );
$settled = Settlement::apply( $held['order'], array( $held['payments'][0], $rest ), callback( array( 'authority' => 'AUTH2' ) ), success( 'BAL', 70000 ) );
check( 'paid' === $settled['order']['status'], 'balance settlement marks the order paid' );
check( 100000 === (int) $settled['order']['pricing']['paid_toman'] && 0 === (int) $settled['order']['pricing']['remaining_toman'], 'balance is the agreed amount minus verified payments' );
check( 'BAL' === $settled['order']['pricing']['transaction_id'], 'the settlement receipt uses that attempt' );
$again = Settlement::apply( $settled['order'], $settled['payments'], callback( array( 'authority' => 'AUTH2' ) ), success( 'BAL', 70000 ) );
check( 'ignore' === $again['action'] && 100000 === (int) $again['order']['pricing']['paid_toman'], 'repeating the same settlement does not change the amount' );

$after_deposit = Attempt::quote( 'full', $held['order'], $held['payments'], $now, 7 );
check( ! $after_deposit['ok'] && 'ultrafact_balance' === $after_deposit['code'], 'a started order cannot be charged in full again' );
$balance = Attempt::quote( 'balance', $held['order'], $held['payments'], $now, 7 );
check( $balance['ok'] && 70000 === $balance['toman'], 'the balance attempt is the remaining toman' );

$saved = Recovery::fromPayment(
	array(
		'raw' => array(
			'ultrafact_confirmed' => array(
				'ref'            => 'SAVE',
				'verified_toman' => 100000,
			),
		),
	)
);
check( is_array( $saved ) && 'SAVE' === $saved['ref'] && 'success' === $saved['outcome'], 'a confirmed gateway result can be replayed after a failed local save' );
$replayed = Settlement::apply( order( array( 'status' => 'pending' ) ), array( payment() ), callback(), $saved );
check( 'paid' === $replayed['order']['status'] && 'SAVE' === $replayed['order']['pricing']['transaction_id'], 'replaying the stored confirmation settles the order' );

if ( $failed > 0 ) {
	fwrite( STDERR, "{$failed} failed\n" );
	exit( 1 );
}

echo "order ledger ok\n";
