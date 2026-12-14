<?php
/**
 * One page, or one prune batch, of a sync run.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Sync;

use Bobuild\Api\EndpointClients;
use Bobuild\Markdown;
use Bobuild\Support;

/**
 * Applies a Bobuild page to WordPress and advances the run cursor.
 */
final class Runner {

	public function __construct(
		private readonly EndpointClients $clients,
		private readonly LinkStore $links,
		private readonly PostWriter $posts,
		private readonly FieldWriter $fields,
		private readonly AssetStore $assets,
		private readonly Mapper $mapper = new Mapper()
	) {
	}

	public function step( SyncConfig $sync, RunState $run, ?int $deadline = null ): RunState {
		$run->retry_after = null;
		if ( null === $this->identity_key( $sync ) ) {
			$run->add_error( 'Choose one field as ID. The sync uses it to match each record to a post.' );
			$run->status = 'failed';
			return $run;
		}
		$endpoint = $sync->endpoints[ $run->endpoint_index ] ?? null;
		if ( null === $endpoint ) {
			$run->status = array() === $run->stats['errors'] ? 'complete' : 'failed';
			return $run;
		}
		if ( 'prune' === $run->phase ) {
			return $this->prune( $sync, $run, $endpoint );
		}
		return $this->fetch( $sync, $run, $endpoint, $deadline );
	}

	/**
	 * Refresh one record from its endpoint. Does not prune.
	 *
	 * @param array{id:string,connection_id:string,path:string,key:string} $endpoint Endpoint the record came from.
	 */
	public function record( SyncConfig $sync, RunState $run, array $endpoint, int $record_id ): RunState {
		$identity = $this->identity_key( $sync );
		if ( null === $identity ) {
			$run->add_error( 'Choose one field as ID. The sync uses it to match each record to a post.' );
			$run->status = 'failed';
			return $run;
		}
		$client = $this->clients->for_endpoint( $endpoint );
		$page   = $client->page( null, array( $identity => (string) $record_id ) );
		if ( ! $page->ok() ) {
			$run->add_error( $page->error );
			$run->status = 'failed';
			return $run;
		}
		foreach ( $page->items as $item ) {
			if ( $this->record_id( $sync, $item ) === $record_id ) {
				$this->apply_item( $sync, $run, $endpoint, $item, false );
			}
		}
		$run->status = 'complete';
		return $run;
	}

	/**
	 * @param array{id:string,connection_id:string,path:string,key:string} $endpoint Endpoint.
	 */
	private function fetch( SyncConfig $sync, RunState $run, array $endpoint, ?int $deadline = null ): RunState {
		$query = array();
		if ( 'incremental' === $run->mode && '' !== $sync->modified_field && '' !== $run->modified_after ) {
			$query[ $sync->modified_field . ':gt' ] = $run->modified_after;
		}

		$page = $this->clients->for_endpoint( $endpoint )->page( $run->cursor, $query );
		if ( null !== $page->retry_after ) {
			$run->retry_after = $page->retry_after;
			$run->add_error( $page->error );
			return $run;
		}
		if ( ! $page->ok() ) {
			$run->add_error( $endpoint['key'] . ': ' . $page->error );
			return $this->advance( $sync, $run, $endpoint, true );
		}

		$ids   = array();
		$items = array();
		$identity = $this->identity_key( $sync );
		if ( null === $identity ) {
			$run->add_error( 'Choose one field as ID. The sync uses it to match each record to a post.' );
			$run->status = 'failed';
			return $run;
		}
		foreach ( $page->items as $item ) {
			$record_id = $this->record_id( $sync, $item );
			if ( 0 === $record_id ) {
				$run->add_error( 'A record had no numeric value in ' . $identity . ', the field mapped to ID.' );
				continue;
			}
			$ids[]              = $record_id;
			$items[ $record_id ] = $item;
		}

		$existing = $this->links->find_for_endpoint( $sync->id, $endpoint['id'], $ids );
		$prior    = isset( $run->stats['page_done'] ) && is_array( $run->stats['page_done'] ) ? $run->stats['page_done'] : array();
		$done     = array_fill_keys( array_map( 'intval', $prior ), true );
		$seen     = array();
		$partial  = false;
		foreach ( $items as $record_id => $item ) {
			if ( isset( $done[ $record_id ] ) ) {
				continue;
			}
			if ( null !== $deadline && time() >= $deadline ) {
				$partial = true;
				break;
			}
			$this->apply_item( $sync, $run, $endpoint, $item, true, $existing[ $record_id ] ?? null );
			$seen[] = $record_id;
		}
		if ( array() !== $seen ) {
			$this->links->stamp( $sync->id, $endpoint['id'], $seen, $run->id );
		}
		if ( $partial ) {
			if ( array() !== $seen ) {
				$run->stats['page_done'] = array_values( array_unique( array_merge( $prior, $seen ) ) );
			}
			return $run;
		}
		unset( $run->stats['page_done'] );

		if ( null !== $page->next && '' !== $page->next ) {
			$run->cursor = $page->next;
			return $run;
		}
		return $this->advance( $sync, $run, $endpoint, false );
	}

	/**
	 * @param array{id:string,connection_id:string,path:string,key:string}     $endpoint Endpoint.
	 * @param array<string,mixed>                                              $item     Record.
	 * @param array{post_id:int,content_hash:string,pending:bool}|null         $link     Existing link.
	 */
	private function apply_item( SyncConfig $sync, RunState $run, array $endpoint, array $item, bool $honor_strategy, ?array $link = null ): void {
		$record_id = $this->record_id( $sync, $item );
		if ( 0 === $record_id ) {
			return;
		}
		if ( null === $link ) {
			$found = $this->links->find_for_endpoint( $sync->id, $endpoint['id'], array( $record_id ) );
			$link  = $found[ $record_id ] ?? null;
		}

		$post_id = null !== $link ? $link['post_id'] : 0;
		if ( $post_id > 0 && $this->posts->is_paused( $post_id ) ) {
			++$run->stats['paused'];
			return;
		}
		if ( $honor_strategy && null !== $link && 'add' === $sync->strategy ) {
			++$run->stats['unchanged'];
			return;
		}

		$hash = $this->mapper->hash( $item, $sync->mappings );
		if ( null !== $link && $link['content_hash'] === $hash && ! $link['pending'] ) {
			++$run->stats['unchanged'];
			return;
		}

		$repair_only = null !== $link && $link['content_hash'] === $hash && $link['pending'];
		$is_new      = null === $link;
		$core        = $this->core( $sync, $endpoint, $item, $record_id, $is_new );
		if ( ! $repair_only ) {
			$post_id = $this->posts->upsert( $is_new ? null : $post_id, $core );
			if ( $post_id <= 0 ) {
				$run->add_error( 'Could not save record ' . $record_id . '.' );
				return;
			}
		}

		$pending = $this->write_fields( $sync, $run, $endpoint, $item, $post_id, $repair_only );
		$this->links->save( $sync->id, $endpoint['id'], $endpoint['key'], $record_id, $post_id, $hash, $pending, $run->id );
		if ( $repair_only ) {
			return;
		}
		++$run->stats[ $is_new ? 'created' : 'updated' ];
	}

	/**
	 * @param array{id:string,connection_id:string,path:string,key:string} $endpoint Endpoint.
	 * @param array<string,mixed>                                          $item     Record.
	 * @return array<string,mixed>
	 */
	private function core( SyncConfig $sync, array $endpoint, array $item, int $record_id, bool $is_new ): array {
		$core = array(
			'post_type'    => $sync->post_type,
			'sync_id'      => $sync->id,
			'endpoint_id'  => $endpoint['id'],
			'endpoint_key' => $endpoint['key'],
			'record_id'    => $record_id,
			'taxonomy'     => $sync->endpoint_taxonomy,
			'status'       => $sync->post_status,
		);
		if ( $is_new && $sync->author > 0 ) {
			$core['author'] = $sync->author;
		}
		$has_title = false;
		foreach ( $sync->mappings as $mapping ) {
			$target = (string) ( $mapping['target'] ?? '' );
			$raw    = Support::get_path( $item, (string) ( $mapping['key'] ?? '' ) );
			if ( 'post_title' === $target ) {
				$core['title'] = $this->text( $raw );
				$has_title     = true;
			} elseif ( 'post_content' === $target ) {
				$text = $this->text( $raw );
				if ( ! empty( $mapping['markdown'] ) ) {
					$text = Markdown::to_html( $text );
				}
				$core['content'] = $text;
			} elseif ( 'post_excerpt' === $target ) {
				$core['excerpt'] = $this->text( $raw );
			} elseif ( 'post_name' === $target ) {
				$core['slug']     = Support::slug( $this->text( $raw ) );
				$core['set_slug'] = true;
			} elseif ( 'post_status' === $target ) {
				$core['status'] = $this->status( $mapping, $raw, $sync->post_status );
			}
		}
		if ( $is_new && ! $has_title ) {
			$core['title'] = (string) $record_id;
		}
		if ( $is_new ) {
			$core['set_slug'] = $core['set_slug'] ?? false;
		}
		return $core;
	}

	/**
	 * @param array{id:string,connection_id:string,path:string,key:string} $endpoint Endpoint.
	 * @param array<string,mixed>                                          $item     Record.
	 */
	private function write_fields( SyncConfig $sync, RunState $run, array $endpoint, array $item, int $post_id, bool $relations_only ): bool {
		$pending = false;
		foreach ( $sync->mappings as $mapping ) {
			$target = (string) ( $mapping['target'] ?? '' );
			if ( in_array( $target, array( 'record_id', 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status' ), true ) ) {
				continue;
			}
			$cast = $this->cast( $mapping );
			if ( $relations_only && 'relation' !== $cast ) {
				continue;
			}
			$raw = Support::get_path( $item, (string) ( $mapping['key'] ?? '' ) );
			if ( 'image' === $cast || 'gallery' === $cast ) {
				$urls  = $this->urls( $raw );
				$alt   = $this->text( Support::get_path( $item, (string) ( $mapping['alt_key'] ?? '' ) ) );
				$slot  = (string) ( $mapping['key'] ?? 'file' );
				$saved = $this->assets->attachments( $post_id, $urls, $alt, $slot );
				$run->stats['media'] += $saved['downloaded'];
				if ( ! empty( $saved['skipped'] ) ) {
					$run->add_error( 'Skipped a file that is too large to import.' );
				}
				if ( 'featured_image' === $target && isset( $saved['ids'][0] ) ) {
					$this->posts->thumbnail( $post_id, $saved['ids'][0] );
					continue;
				}
				$value = 'gallery' === $cast ? $saved['ids'] : ( $saved['ids'][0] ?? 0 );
				$this->fields->write( $post_id, $mapping, $value );
				continue;
			}
			if ( 'relation' === $cast ) {
				$ids      = $this->ids( $raw );
				$resolved = $this->links->resolve( (string) ( $mapping['relation_sync'] ?? '' ), $endpoint['key'], $ids );
				$found    = array();
				$missing  = array();
				foreach ( $ids as $id ) {
					if ( isset( $resolved[ $id ] ) ) {
						$found[] = $resolved[ $id ];
					} else {
						$missing[] = $id;
					}
				}
				if ( array() !== $missing ) {
					$pending = true;
				}
				$this->fields->write(
					$post_id,
					$mapping,
					array(
						'ids'     => $found,
						'pending' => $missing,
					)
				);
				continue;
			}
			$this->fields->write( $post_id, $mapping, $raw );
		}
		return $pending;
	}

	/**
	 * @param array{id:string,connection_id:string,path:string,key:string} $endpoint Endpoint.
	 */
	private function prune( SyncConfig $sync, RunState $run, array $endpoint ): RunState {
		$limit = 50;
		$rows  = $this->links->stale( $sync->id, $endpoint['id'], $run->id, $limit );
		$work  = array();
		foreach ( $rows as $row ) {
			if ( ! $this->posts->is_paused( $row['post_id'] ) ) {
				$work[] = $row;
			}
		}
		foreach ( $work as $row ) {
			$this->posts->trash( $row['post_id'] );
			$this->links->delete( $row['link_id'] );
			++$run->stats['pruned'];
		}
		if ( array() === $work || count( $rows ) < $limit ) {
			return $this->advance( $sync, $run, $endpoint, false );
		}
		return $run;
	}

	/**
	 * @param array{id:string,connection_id:string,path:string,key:string} $endpoint Endpoint that just finished.
	 */
	private function advance( SyncConfig $sync, RunState $run, array $endpoint, bool $failed ): RunState {
		if ( ! $failed && 'full' === $run->mode && 'add_update_prune' === $sync->strategy && 'fetch' === $run->phase ) {
			$run->phase  = 'prune';
			$run->cursor = null;
			return $run;
		}
		if ( ! $failed && 'incremental' === $run->mode && '' !== $run->modified_after ) {
			$run->watermarks[ $endpoint['id'] ] = $run->modified_after;
		}
		++$run->endpoint_index;
		$run->cursor = null;
		$run->phase  = 'fetch';
		if ( ! isset( $sync->endpoints[ $run->endpoint_index ] ) ) {
			$run->status = array() === $run->stats['errors'] ? 'complete' : 'failed';
		}
		return $run;
	}

	/**
	 * @param array<string,mixed> $mapping Mapping row.
	 */
	private function cast( array $mapping ): string {
		$cast = (string) ( $mapping['cast'] ?? '' );
		if ( '' !== $cast ) {
			return $cast;
		}
		$target = (string) ( $mapping['target'] ?? '' );
		if ( 'featured_image' === $target || 'file' === $target ) {
			return 'image';
		}
		if ( 'gallery' === $target ) {
			return 'gallery';
		}
		if ( 'relation' === $target ) {
			return 'relation';
		}
		if ( 'taxonomy' === $target ) {
			return 'terms';
		}
		return 'text';
	}

	/**
	 * @param array<string,mixed> $mapping Mapping row.
	 */
	private function status( array $mapping, mixed $raw, string $fallback ): string {
		$allowed = array( 'publish', 'draft', 'pending', 'private' );
		$text    = is_scalar( $raw ) ? (string) $raw : '';
		$map     = is_array( $mapping['status_map'] ?? null ) ? $mapping['status_map'] : array();
		$chosen  = isset( $map[ $text ] ) ? (string) $map[ $text ] : $fallback;
		return in_array( $chosen, $allowed, true ) ? $chosen : 'draft';
	}

	/**
	 * @return list<string>
	 */
	private function urls( mixed $raw ): array {
		$values = is_array( $raw ) && array_is_list( $raw ) ? $raw : array( $raw );
		$urls   = array();
		foreach ( $values as $value ) {
			if ( is_string( $value ) && str_starts_with( $value, 'https://' ) ) {
				$urls[] = $value;
			}
		}
		return $urls;
	}

	/**
	 * @return list<int>
	 */
	private function ids( mixed $raw ): array {
		if ( is_array( $raw ) && ! array_is_list( $raw ) ) {
			$values = array( $raw );
		} elseif ( is_array( $raw ) ) {
			$values = $raw;
		} else {
			$values = array( $raw );
		}
		$ids = array();
		foreach ( $values as $value ) {
			if ( is_array( $value ) && isset( $value['id'] ) && is_numeric( $value['id'] ) ) {
				$ids[] = (int) $value['id'];
			} elseif ( is_numeric( $value ) ) {
				$ids[] = (int) $value;
			}
		}
		return $ids;
	}

	/**
	 * @param array<string,mixed> $item Record.
	 */
	private function identity_key( SyncConfig $sync ): ?string {
		$keys = array();
		foreach ( $sync->mappings as $mapping ) {
			if ( 'record_id' !== (string) ( $mapping['target'] ?? '' ) ) {
				continue;
			}
			$key = (string) ( $mapping['key'] ?? '' );
			if ( '' !== $key ) {
				$keys[] = $key;
			}
		}
		return 1 === count( $keys ) ? $keys[0] : null;
	}

	/**
	 * @param array<string,mixed> $item Record.
	 */
	private function record_id( SyncConfig $sync, array $item ): int {
		$key = $this->identity_key( $sync );
		if ( null === $key ) {
			return 0;
		}
		return Support::record_id( $item, $key );
	}

	private function text( mixed $raw ): string {
		if ( is_string( $raw ) || is_numeric( $raw ) ) {
			return (string) $raw;
		}
		return '';
	}
}
