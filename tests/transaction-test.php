<?php
/**
 * A settlement transaction stops at the first failed statement.
 *
 * @package UltraFact
 */

define( 'ABSPATH', __DIR__ );

require dirname( __DIR__ ) . '/includes/DbTransaction.php';

use UltraFact\DbTransaction;

$failed = 0;

function check( bool $ok, string $message ): void {
	global $failed;
	if ( ! $ok ) {
		++$failed;
		fwrite( STDERR, "FAIL {$message}\n" );
	}
}

/**
 * @param array<int,mixed> $results Results the statements will report.
 * @return array{ok:bool,ran:array<int,mixed>,commits:int,rollbacks:int}
 */
function play( $begin, array $results, $commit ): array {
	$ran       = array();
	$commits   = 0;
	$rollbacks = 0;
	$steps     = array();
	foreach ( $results as $result ) {
		$steps[] = static function () use ( $result, &$ran ) {
			$ran[] = $result;
			return DbTransaction::oneRow( $result ) ? true : false;
		};
	}

	$ok = DbTransaction::run(
		static function () use ( $begin ) {
			return $begin;
		},
		$steps,
		static function () use ( $commit, &$commits ) {
			++$commits;
			return $commit;
		},
		static function () use ( &$rollbacks ) {
			++$rollbacks;
			return 0;
		}
	);

	return array(
		'ok'        => $ok,
		'ran'       => $ran,
		'commits'   => $commits,
		'rollbacks' => $rollbacks,
	);
}

check( ! DbTransaction::failed( 0 ), 'a zero result is the statement result, not an error' );
check( DbTransaction::failed( false ), 'false is the failed statement' );
check( DbTransaction::oneRow( 1 ), 'one changed row is the winning write' );
check( ! DbTransaction::oneRow( 0 ), 'zero rows does not confirm the write' );
check( ! DbTransaction::oneRow( false ), 'a failed update does not confirm the payment' );
check( ! DbTransaction::oneRow( 2 ), 'more than one row is not a single payment attempt' );

$saved = play( 0, array( 1, 1 ), 0 );
check( $saved['ok'] && array( 1, 1 ) === $saved['ran'] && 1 === $saved['commits'] && 0 === $saved['rollbacks'], 'successful statements commit once' );

$closed = play( false, array( 1, 1 ), 0 );
check( ! $closed['ok'] && array() === $closed['ran'] && 0 === $closed['commits'] && 1 === $closed['rollbacks'], 'a failed begin writes nothing' );

$partial = play( 0, array( 1, 0, 1 ), 0 );
check( ! $partial['ok'] && array( 1, 0 ) === $partial['ran'] && 0 === $partial['commits'] && 1 === $partial['rollbacks'], 'the first unsuccessful write rolls back and skips the rest' );

$broken = play( 0, array( 1, false ), 0 );
check( ! $broken['ok'] && array( 1, false ) === $broken['ran'] && 0 === $broken['commits'] && 1 === $broken['rollbacks'], 'a statement error rolls the transaction back' );

$uncommitted = play( 0, array( 1 ), false );
check( ! $uncommitted['ok'] && 1 === $uncommitted['commits'] && 1 === $uncommitted['rollbacks'], 'a failed commit rolls back' );

if ( $failed > 0 ) {
	fwrite( STDERR, "{$failed} failed\n" );
	exit( 1 );
}

echo "transaction ok\n";
