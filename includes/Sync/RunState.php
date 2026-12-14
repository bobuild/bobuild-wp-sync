<?php
/**
 * Cursor for one sync run.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

/**
 * Mutable progress of a run. The scheduler stores this between batches.
 */
final class RunState {

	public int $id = 0;

	public string $sync_id = '';

	public string $mode = 'full';

	public string $status = 'running';

	public string $phase = 'fetch';

	public int $endpoint_index = 0;

	public ?string $cursor = null;

	public ?int $retry_after = null;

	/**
	 * Lower bound sent as field:gt on an incremental run. Empty on a full run.
	 */
	public string $modified_after = '';

	/**
	 * @var array{created:int,updated:int,unchanged:int,paused:int,pruned:int,media:int,errors:list<string>}
	 */
	public array $stats = array(
		'created'   => 0,
		'updated'   => 0,
		'unchanged' => 0,
		'paused'    => 0,
		'pruned'    => 0,
		'media'     => 0,
		'errors'    => array(),
	);

	/**
	 * Endpoint id => watermark to persist after that endpoint succeeded.
	 *
	 * @var array<string,string>
	 */
	public array $watermarks = array();

	public function add_error( string $message ): void {
		if ( count( $this->stats['errors'] ) < 20 ) {
			$this->stats['errors'][] = $message;
		}
	}
}
