<?php
/**
 * Stop a database transaction at the first failed statement.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Each statement reports its own result. False means that statement failed.
 * A later statement is not run, and the transaction is rolled back.
 */
final class DbTransaction {

	/**
	 * @param callable():mixed        $begin Opens the transaction. False is failure.
	 * @param array<int,callable():mixed> $steps Statements. False is failure.
	 * @param callable():mixed        $commit Commits. False is failure.
	 * @param callable():mixed        $rollback Rolls back.
	 */
	public static function run( callable $begin, array $steps, callable $commit, callable $rollback ): bool {
		if ( false === $begin() ) {
			$rollback();
			return false;
		}

		foreach ( $steps as $step ) {
			if ( false === $step() ) {
				$rollback();
				return false;
			}
		}

		if ( false === $commit() ) {
			$rollback();
			return false;
		}

		return true;
	}

	/**
	 * The statement failed. A zero result is a real database result, not an error.
	 *
	 * @param mixed $result Value returned for this statement.
	 */
	public static function failed( $result ): bool {
		return false === $result;
	}

	/**
	 * This statement changed exactly one row.
	 *
	 * @param mixed $result Value returned for this statement.
	 */
	public static function oneRow( $result ): bool {
		return false !== $result && 1 === (int) $result;
	}
}
