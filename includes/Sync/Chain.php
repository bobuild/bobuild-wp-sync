<?php
/**
 * Order between syncs.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

/**
 * A sync can run after another sync finishes.
 */
final class Chain {

	/**
	 * @param list<array{id:string,run_after?:string}> $syncs Sync summaries.
	 */
	public static function has_cycle( array $syncs ): bool {
		$parent = array();
		foreach ( $syncs as $sync ) {
			$parent[ $sync['id'] ] = (string) ( $sync['run_after'] ?? '' );
		}
		foreach ( array_keys( $parent ) as $start ) {
			$seen   = array();
			$cursor = $start;
			while ( isset( $parent[ $cursor ] ) && '' !== $parent[ $cursor ] ) {
				if ( isset( $seen[ $cursor ] ) ) {
					return true;
				}
				$seen[ $cursor ] = true;
				$cursor          = $parent[ $cursor ];
				if ( $cursor === $start ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param list<array{id:string,run_after?:string}> $syncs Sync summaries.
	 * @return list<string>
	 */
	public static function followers( string $completed_id, array $syncs ): array {
		$out = array();
		foreach ( $syncs as $sync ) {
			if ( (string) ( $sync['run_after'] ?? '' ) === $completed_id ) {
				$out[] = $sync['id'];
			}
		}
		return $out;
	}
}
