<?php
/**
 * In-memory ports for the sync tests.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Tests;

use Bobuild\Api\EndpointClient;
use Bobuild\Api\EndpointClients;
use Bobuild\Api\ListPage;
use Bobuild\HttpClient;
use Bobuild\Sync\AssetStore;
use Bobuild\Sync\FieldWriter;
use Bobuild\Sync\LinkStore;
use Bobuild\Sync\PostWriter;

final class ScriptedTransport implements HttpClient {

	/** @var list<string> */
	public array $urls = array();

	/** @var list<array<string,string>> */
	public array $headers = array();

	/** @var list<array{status:int,body:string,headers:array<string,string>}> */
	public array $script = array();

	public function send( string $method, string $url, array $headers, ?string $body, float $timeout ): array {
		$this->urls[]    = $url;
		$this->headers[] = $headers;
		$next            = array_shift( $this->script );
		return $next ?? array(
			'status'  => 500,
			'body'    => '',
			'headers' => array(),
		);
	}
}

final class ScriptedClients implements EndpointClients {

	/** @var array<string,list<ListPage>> */
	public array $pages = array();

	/** @var list<array{endpoint:string,next:?string,query:array<string,string>}> */
	public array $calls = array();

	public function for_endpoint( array $endpoint ): EndpointClient {
		return new ScriptedEndpoint( $this, $endpoint['id'] );
	}
}

final class ScriptedEndpoint implements EndpointClient {

	public function __construct(
		private readonly ScriptedClients $clients,
		private readonly string $endpoint_id
	) {
	}

	public function page( ?string $next, array $query ): ListPage {
		$this->clients->calls[] = array(
			'endpoint' => $this->endpoint_id,
			'next'     => $next,
			'query'    => $query,
		);
		$page = array_shift( $this->clients->pages[ $this->endpoint_id ] );
		return $page ?? new ListPage( 500, array(), null, null, 'No scripted page.', '' );
	}
}

final class MemoryLinks implements LinkStore {

	/**
	 * @var array<string,array{link_id:int,sync_id:string,endpoint_id:string,endpoint_key:string,record_id:int,post_id:int,content_hash:string,pending:bool,last_run_id:int}>
	 */
	public array $rows = array();

	/** @var list<int> */
	public array $paused = array();

	private int $seq = 1;

	public function find_for_endpoint( string $sync_id, string $endpoint_id, array $record_ids ): array {
		$out = array();
		foreach ( $record_ids as $record_id ) {
			$row = $this->rows[ $this->key( $sync_id, $endpoint_id, $record_id ) ] ?? null;
			if ( null !== $row ) {
				$out[ $record_id ] = array(
					'post_id'      => $row['post_id'],
					'content_hash' => $row['content_hash'],
					'pending'      => $row['pending'],
				);
			}
		}
		return $out;
	}

	public function resolve( string $sync_id, string $endpoint_key, array $record_ids ): array {
		$out = array();
		foreach ( $this->rows as $row ) {
			if ( $row['sync_id'] === $sync_id && $row['endpoint_key'] === $endpoint_key && in_array( $row['record_id'], $record_ids, true ) ) {
				$out[ $row['record_id'] ] = $row['post_id'];
			}
		}
		return $out;
	}

	public function save( string $sync_id, string $endpoint_id, string $endpoint_key, int $record_id, int $post_id, string $hash, bool $pending, int $run_id ): void {
		$key = $this->key( $sync_id, $endpoint_id, $record_id );
		$id  = $this->rows[ $key ]['link_id'] ?? $this->seq++;
		$this->rows[ $key ] = array(
			'link_id'      => $id,
			'sync_id'      => $sync_id,
			'endpoint_id'  => $endpoint_id,
			'endpoint_key' => $endpoint_key,
			'record_id'    => $record_id,
			'post_id'      => $post_id,
			'content_hash' => $hash,
			'pending'      => $pending,
			'last_run_id'  => $run_id,
		);
	}

	public function stamp( string $sync_id, string $endpoint_id, array $record_ids, int $run_id ): void {
		foreach ( $record_ids as $record_id ) {
			$key = $this->key( $sync_id, $endpoint_id, $record_id );
			if ( isset( $this->rows[ $key ] ) ) {
				$this->rows[ $key ]['last_run_id'] = $run_id;
			}
		}
	}

	public function stale( string $sync_id, string $endpoint_id, int $run_id, int $limit ): array {
		$out = array();
		foreach ( $this->rows as $row ) {
			if ( $row['sync_id'] !== $sync_id || $row['endpoint_id'] !== $endpoint_id || $row['last_run_id'] === $run_id ) {
				continue;
			}
			if ( in_array( $row['post_id'], $this->paused, true ) ) {
				continue;
			}
			$out[] = array(
				'link_id'   => $row['link_id'],
				'post_id'   => $row['post_id'],
				'record_id' => $row['record_id'],
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	public function delete( int $link_id ): void {
		foreach ( $this->rows as $key => $row ) {
			if ( $row['link_id'] === $link_id ) {
				unset( $this->rows[ $key ] );
			}
		}
	}

	private function key( string $sync_id, string $endpoint_id, int $record_id ): string {
		return $sync_id . '|' . $endpoint_id . '|' . $record_id;
	}
}

final class RecordingPosts implements PostWriter {

	/** @var list<array{post_id:int,core:array<string,mixed>}> */
	public array $upserts = array();

	/** @var list<int> */
	public array $trashed = array();

	/** @var list<int> */
	public array $paused = array();

	private int $seq = 10;

	public function is_paused( int $post_id ): bool {
		return in_array( $post_id, $this->paused, true );
	}

	public function upsert( ?int $existing_post_id, array $core ): int {
		$post_id          = $existing_post_id ?? ++$this->seq;
		$this->upserts[]  = array(
			'post_id' => $post_id,
			'core'    => $core,
		);
		return $post_id;
	}

	public function thumbnail( int $post_id, int $attachment_id ): void {
	}

	public function trash( int $post_id ): void {
		$this->trashed[] = $post_id;
	}
}

final class RecordingFields implements FieldWriter {

	/** @var list<array{post_id:int,mapping:array<string,mixed>,value:mixed}> */
	public array $writes = array();

	public function write( int $post_id, array $mapping, mixed $value ): void {
		$this->writes[] = array(
			'post_id' => $post_id,
			'mapping' => $mapping,
			'value'   => $value,
		);
	}
}

final class RecordingAssets implements AssetStore {

	public function attachments( int $post_id, array $urls, string $alt, string $slot ): array {
		$ids = array();
		foreach ( $urls as $index => $url ) {
			$ids[] = 500 + $index;
		}
		return array(
			'ids'        => $ids,
			'downloaded' => count( $urls ),
		);
	}
}
