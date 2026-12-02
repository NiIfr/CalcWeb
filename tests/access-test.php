<?php
/**
 * Phone-code limits and a supplementary proforma that leaves the parent alone.
 *
 * @package UltraFact
 */

define( 'ABSPATH', __DIR__ );

require dirname( __DIR__ ) . '/includes/AccessCode.php';
require dirname( __DIR__ ) . '/includes/Supplement.php';

use UltraFact\AccessCode;
use UltraFact\Supplement;

$failed = 0;

function check( bool $ok, string $message ): void {
	global $failed;
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$message}\n" );
	}
}

$hash = AccessCode::hash( '12345' );
$now  = 1_000_000;
$ok   = AccessCode::verify( '12345', $hash, $now + 10, 0, $now );
check( $ok['ok'], 'the right code opens the order' );
$wrong = AccessCode::verify( '99999', $hash, $now + 10, 0, $now );
check( ! $wrong['ok'] && 1 === $wrong['attempts'], 'a wrong code spends one attempt' );
$locked = AccessCode::verify( '12345', $hash, $now + 10, AccessCode::MAX_ATTEMPTS, $now );
check( ! $locked['ok'] && 'locked' === $locked['reason'], 'too many attempts stay closed' );
$old = AccessCode::verify( '12345', $hash, $now - 1, 0, $now );
check( ! $old['ok'] && 'expired' === $old['reason'], 'an old code is rejected' );

$parent = array(
	'id'            => 4,
	'public_number' => 'UF-1404-00004',
	'pricing'       => array(
		'total_toman' => 100000,
		'rate'        => 290000,
		'lines'       => array( array( 'label' => 'اصلی', 'toman' => 100000 ) ),
	),
);
$before = $parent;
$child  = Supplement::pricing( $parent, 'فروشگاه اضافه', 25000 );
check( $before === $parent, 'the original order is not rewritten' );
check( 100000 === (int) $parent['pricing']['total_toman'], 'the original amount stays' );
check( 25000 === (int) $child['pricing']['total_toman'], 'the supplement has its own amount' );
check( 4 === (int) $child['pricing']['parent_id'], 'the supplement points at the original order' );

if ( $failed > 0 ) {
	fwrite( STDERR, "{$failed} failed\n" );
	exit( 1 );
}

echo "access ok\n";
