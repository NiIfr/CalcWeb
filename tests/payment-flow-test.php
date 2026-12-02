<?php
/**
 * Gateway return decisions with fake verdicts. No WordPress and no live gateway.
 *
 * @package UltraFact
 */

define( 'ABSPATH', __DIR__ );

require dirname( __DIR__ ) . '/includes/Money.php';
require dirname( __DIR__ ) . '/includes/Pricer.php';
require dirname( __DIR__ ) . '/includes/Documents.php';
require dirname( __DIR__ ) . '/includes/Ledger.php';
require dirname( __DIR__ ) . '/includes/Payments/GatewayAmount.php';
require dirname( __DIR__ ) . '/includes/Payments/ReturnMatcher.php';
require dirname( __DIR__ ) . '/includes/Payments/Settlement.php';

use UltraFact\Documents;
use UltraFact\Payments\GatewayAmount;
use UltraFact\Payments\Settlement;

$failed = 0;

function check( bool $ok, string $message ): void {
	global $failed;
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$message}\n" );
	}
}

/**
 * @param array<string,mixed> $extra Extra fields.
 * @return array<string,mixed>
 */
function order( array $extra = array() ): array {
	$order = array(
		'id'           => 10,
		'status'       => 'pending',
		'payment_mode' => 'full',
		'token'        => 'tok',
		'pricing'      => array(
			'total_toman'   => 100000,
			'deposit_toman' => 30000,
			'lines'         => array(),
		),
	);

	return array_replace( $order, $extra );
}

/**
 * @param array<string,mixed> $extra Extra fields.
 * @return array<string,mixed>
 */
function payment( array $extra = array() ): array {
	$row = array(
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
	);

	return array_replace( $row, $extra );
}

/**
 * @param array<string,mixed> $extra Extra fields.
 * @return array<string,mixed>
 */
function callback( array $extra = array() ): array {
	$row = array(
		'gateway'         => 'zarinpal',
		'attempt_id'      => 0,
		'authority'       => 'AUTH1',
		'status'          => 'OK',
		'transaction_id'  => '',
		'provider_id'     => '',
		'reported_amount' => null,
	);

	return array_replace( $row, $extra );
}

/**
 * @return array<string,mixed>
 */
function success( string $ref, int $toman, ?int $reported = null ): array {
	return array(
		'outcome'         => 'success',
		'ref'             => $ref,
		'verified_toman'  => $toman,
		'reported_amount' => $reported,
		'message'         => '',
		'raw'             => array( 'ref' => $ref ),
	);
}

/**
 * @return array<string,mixed>
 */
function failure( string $message = 'پرداخت انجام نشد.' ): array {
	return array(
		'outcome'         => 'failure',
		'ref'             => '',
		'verified_toman'  => 0,
		'reported_amount' => null,
		'message'         => $message,
		'raw'             => array( 'state' => 'FAILED' ),
	);
}

/**
 * @param array<int,array<string,mixed>> $payments Payments.
 * @return array<string,mixed>|null
 */
function row( array $payments, int $id ): ?array {
	foreach ( $payments as $payment ) {
		if ( (int) $payment['id'] === $id ) {
			return $payment;
		}
	}
	return null;
}

$pricing = array( 'total_toman' => 180000, 'deposit_toman' => 54000 );
$full    = GatewayAmount::fromOrder( 'zarinpal', 'full', $pricing );
$deposit = GatewayAmount::fromOrder( 'zarinpal', 'deposit', $pricing );
$snapp   = GatewayAmount::fromOrder( 'snapp', 'snapp', $pricing );
check( 'IRT' === $full['unit'] && 180000 === $full['charge'] && 1800000 === $full['rial'], 'zarinpal charges tomans from the stored total' );
check( 'IRT' === $deposit['unit'] && 54000 === $deposit['charge'], 'deposit charges the stored deposit' );
check( 'IRR' === $snapp['unit'] && 1800000 === $snapp['charge'] && 180000 === $snapp['toman'], 'snapp charges rials for the same toman total' );
check( GatewayAmount::reportedMatches( 'zarinpal', payment(), 100000 ), 'zarinpal echo is toman' );
check( ! GatewayAmount::reportedMatches( 'zarinpal', payment(), 1000000 ), 'a rial figure is not a zarinpal amount' );
check( GatewayAmount::reportedMatches( 'digipay', payment(), 1000000 ), 'digipay echo is rial' );
check( ! GatewayAmount::reportedMatches( 'digipay', payment(), 100000 ), 'a toman figure is not a digipay amount' );

$paid = Settlement::apply( order(), array( payment() ), callback(), success( '111', 100000 ) );
check( 'applied' === $paid['action'], 'full payment applies' );
check( 'paid' === $paid['order']['status'], 'full payment order is paid' );
check( 'verified' === row( $paid['payments'], 1 )['status'], 'full payment attempt is verified' );
check( 100000 === (int) $paid['order']['pricing']['paid_toman'], 'full payment records the confirmed toman' );
check( 0 === (int) $paid['order']['pricing']['remaining_toman'], 'full payment leaves no balance' );
check( '111' === $paid['order']['pricing']['transaction_id'], 'full payment keeps the tracking number' );

$deposit_payment = payment(
	array(
		'mode'         => 'deposit',
		'amount_toman' => 30000,
		'amount_rial'  => 300000,
	)
);
$held = Settlement::apply( order( array( 'payment_mode' => 'deposit' ) ), array( $deposit_payment ), callback(), success( '222', 30000 ) );
check( 'deposit' === $held['order']['status'], 'deposit order stays a deposit' );
check( 30000 === (int) $held['order']['pricing']['paid_toman'], 'deposit records the confirmed deposit' );
check( 70000 === (int) $held['order']['pricing']['remaining_toman'], 'deposit leaves the balance' );
check( '222' === $held['order']['pricing']['transaction_id'], 'deposit keeps its tracking number' );

$again = Settlement::apply( $paid['order'], $paid['payments'], callback(), success( '111', 100000 ) );
check( 'ignore' === $again['action'], 'duplicate return is idempotent' );
check( '111' === $again['order']['pricing']['transaction_id'], 'duplicate return keeps the first tracking number' );
check( 1 === count( $again['payments'] ) && 'verified' === $again['payments'][0]['status'], 'duplicate return does not add a payment' );

$parallel_a = Settlement::apply( order(), array( payment() ), callback(), success( '111', 100000 ) );
$parallel_b = Settlement::apply( order(), array( payment() ), callback(), success( '111', 100000 ) );
$folded     = Settlement::apply( $parallel_a['order'], $parallel_a['payments'], callback(), success( '111', 100000 ) );
check( 'applied' === $parallel_a['action'] && 'applied' === $parallel_b['action'], 'concurrent returns agree on success' );
check( '111' === $parallel_a['order']['pricing']['transaction_id'] && '111' === $parallel_b['order']['pricing']['transaction_id'], 'concurrent returns use one tracking number' );
check( 'ignore' === $folded['action'] && 'paid' === $folded['order']['status'], 'the second writer finds the payment already confirmed' );

$older = payment( array( 'id' => 1, 'authority' => 'OLD' ) );
$newer = payment( array( 'id' => 2, 'authority' => 'NEW' ) );
$stale = Settlement::apply( order(), array( $older, $newer ), callback( array( 'authority' => 'OLD' ) ), success( 'OLDREF', 100000 ) );
check( 'verified' === row( $stale['payments'], 1 )['status'], 'the earlier attempt is the one confirmed' );
check( 'pending' === row( $stale['payments'], 2 )['status'], 'the newer attempt stays untouched' );
check( 'OLDREF' === $stale['order']['pricing']['transaction_id'], 'the order follows the earlier attempt' );
$late = Settlement::apply( $stale['order'], $stale['payments'], callback( array( 'authority' => 'NEW' ) ), failure() );
check( 'paid' === $late['order']['status'], 'a later failure does not undo the paid order' );
check( 'OLDREF' === $late['order']['pricing']['transaction_id'], 'a later failure keeps the confirmed tracking number' );
check( 100000 === (int) $late['order']['pricing']['paid_toman'], 'a later failure keeps the confirmed amount' );
check( 'failed' === row( $late['payments'], 2 )['status'], 'the later attempt is failed on its own row' );
check( 'verified' === row( $late['payments'], 1 )['status'], 'the confirmed attempt stays verified' );

$stored = payment(
	array(
		'status'         => 'verified',
		'verified_toman' => 100000,
		'ref_id'         => '111',
	)
);
$healed = Settlement::apply( order(), array( $stored ), callback(), null );
check( 'recovered' === $healed['action'], 'a saved confirmation repairs the order' );
$healed_later = Settlement::apply(
	order(),
	array( $stored, payment( array( 'id' => 2, 'authority' => 'NEW' ) ) ),
	callback( array( 'authority' => 'NEW' ) ),
	failure()
);
check( 'paid' === $healed_later['order']['status'] && '111' === $healed_later['order']['pricing']['transaction_id'], 'a later return repairs an order whose confirmation was only stored on the payment' );
check( 'failed' === row( $healed_later['payments'], 2 )['status'] && 'verified' === row( $healed_later['payments'], 1 )['status'], 'repair keeps the confirmed payment and records the failed one' );
check( 'paid' === $healed['order']['status'], 'recovery marks the order paid' );
check( 100000 === (int) $healed['order']['pricing']['paid_toman'] && '111' === $healed['order']['pricing']['transaction_id'], 'recovery copies amount and tracking number' );

$unknown = Settlement::apply( order(), array( $older, $newer ), callback( array( 'authority' => '', 'attempt_id' => 0 ) ), success( '999', 100000 ) );
check( 'review' === $unknown['action'], 'two open attempts without a reference are ambiguous' );
check( 'pending' === $unknown['order']['status'], 'an ambiguous return does not settle the order' );
check( 'pending' === row( $unknown['payments'], 1 )['status'] && 'pending' === row( $unknown['payments'], 2 )['status'], 'ambiguous return leaves both attempts open' );
check( isset( $unknown['order']['pricing']['review'] ), 'ambiguous return is stored for review' );

$legacy = Settlement::apply( order(), array( payment() ), callback( array( 'attempt_id' => 0 ) ), success( '111', 100000 ) );
check( 'paid' === $legacy['order']['status'] && '111' === $legacy['order']['pricing']['transaction_id'], 'one in-flight attempt still matches by its authority' );

$mismatched = payment(
	array(
		'id'           => 3,
		'gateway'      => 'digipay',
		'mode'         => 'digipay',
		'authority'    => 'uf10p3',
		'amount_rial'  => 1000000,
	)
);
$rejected = Settlement::apply(
	order(),
	array( $mismatched ),
	callback( array( 'gateway' => 'digipay', 'authority' => '', 'provider_id' => 'uf10p3' ) ),
	success( 'TR', 100000, 500 )
);
check( 'review' === $rejected['action'], 'a different gateway amount is not accepted' );
check( 'review' === row( $rejected['payments'], 3 )['status'], 'the mismatched attempt is kept for review' );
check( 'pending' === $rejected['order']['status'], 'a mismatched amount does not mark the order paid' );

$second = Settlement::apply(
	$paid['order'],
	array( $paid['payments'][0], payment( array( 'id' => 2, 'authority' => 'NEW' ) ) ),
	callback( array( 'authority' => 'NEW' ) ),
	success( 'NEWREF', 100000 )
);
check( 'verified' === row( $second['payments'], 1 )['status'] && 'verified' === row( $second['payments'], 2 )['status'], 'both confirmed payments are kept' );
check( 'paid' === $second['order']['status'], 'extra payment still leaves the order settled' );
check( 200000 === (int) $second['order']['pricing']['paid_toman'], 'effective payments are added together' );
check( 0 === (int) $second['order']['pricing']['remaining_toman'], 'balance does not go below zero' );
check( str_contains( (string) ( $second['order']['pricing']['review'] ?? '' ), 'بیشتر از مبلغ' ), 'overpayment is kept for review' );

$snapp_old = payment( array( 'id' => 5, 'gateway' => 'snapp', 'mode' => 'snapp', 'authority' => 'TOKEN5' ) );
$snapp_new = payment( array( 'id' => 6, 'gateway' => 'snapp', 'mode' => 'snapp', 'authority' => 'TOKEN6' ) );
$snapp_back = Settlement::apply(
	order(),
	array( $snapp_old, $snapp_new ),
	callback( array( 'gateway' => 'snapp', 'authority' => '', 'transaction_id' => 'u00000005' ) ),
	success( 'SNAPPREF', 100000 )
);
check( 'verified' === row( $snapp_back['payments'], 5 )['status'], 'snapp transaction id selects the earlier attempt' );
check( 'pending' === row( $snapp_back['payments'], 6 )['status'], 'snapp does not settle the newer attempt' );

$wrong_attempt = Settlement::apply( order(), array( payment() ), callback( array( 'attempt_id' => 99 ) ), success( '111', 100000 ) );
check( 'review' === $wrong_attempt['action'] && 'pending' === row( $wrong_attempt['payments'], 1 )['status'], 'an attempt from another payment is not used' );

$invoice = Documents::presentState( order(), array( $stored ) );
check( 'paid' === $invoice['status'], 'invoice status comes from the confirmed payment' );
check( 100000 === (int) $invoice['pricing']['paid_toman'] && '111' === $invoice['pricing']['transaction_id'], 'invoice amount and tracking come from the confirmed payment' );
check( 0 === (int) $invoice['pricing']['remaining_toman'], 'invoice balance comes from the confirmed payment' );

$proforma = Documents::presentState( order( array( 'status' => 'quote' ) ), array() );
check( 'quote' === $proforma['status'], 'a proforma without a payment stays a proforma' );
check( empty( $proforma['pricing']['transaction_id'] ), 'a proforma has no tracking number' );

if ( $failed > 0 ) {
	fwrite( STDERR, "{$failed} failed\n" );
	exit( 1 );
}

echo "payment flow ok\n";
