<?php
/**
 * Sync engine tests.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild\Tests;

require_once __DIR__ . '/Fakes.php';

use Bobuild\Api\Client;
use Bobuild\Api\ListPage;
use Bobuild\Api\OpenApi;
use Bobuild\Sync\Chain;
use Bobuild\Sync\Mapper;
use Bobuild\Sync\Runner;
use Bobuild\Sync\RunState;
use Bobuild\Sync\SyncConfig;
use PHPUnit\Framework\TestCase;

final class SyncTest extends TestCase {

	public function test_openapi_lists_get_endpoints_and_their_fields(): void {
		$lists = OpenApi::lists(
			array(
				'paths' => array(
					'/_api/projects'     => array(
						'get' => array(
							'responses' => array(
								'200' => array(
									'content' => array(
										'application/json' => array(
											'schema' => array(
												'type'       => 'object',
												'properties' => array(
													'items' => array(
														'type'  => 'array',
														'items' => array(
															'type'       => 'object',
															'properties' => array(
																'ID'    => array( 'type' => 'number' ),
																'Title' => array( 'type' => 'string' ),
															),
														),
													),
												),
											),
										),
									),
								),
							),
						),
					),
					'/_api/_openapi.json' => array(
						'get' => array(),
					),
				),
			)
		);

		$this->assertCount( 1, $lists );
		$this->assertSame( '/projects', $lists[0]['path'] );
		$this->assertSame(
			array(
				array( 'name' => 'ID', 'type' => 'number' ),
				array( 'name' => 'Title', 'type' => 'string' ),
			),
			$lists[0]['fields']
		);
		$discovered = ( new Mapper() )->discover( array( OpenApi::example_record( $lists[0]['fields'] ) ) );
		$targets    = array();
		foreach ( $discovered as $row ) {
			$targets[ $row['key'] ] = $row['target'];
		}
		$this->assertSame( 'record_id', $targets['ID'] );
		$this->assertSame( 'post_title', $targets['Title'] );
	}

	public function test_signed_url_query_does_not_change_the_hash(): void {
		$mapper = new Mapper();
		$first  = array(
			'id'    => 1,
			'title' => 'Acme',
			'logo'  => 'https://files.example/logo.png?sig=aaa',
		);
		$second = $first;
		$second['logo'] = 'https://files.example/logo.png?sig=bbb';
		$mappings       = array(
			array( 'key' => 'title' ),
			array( 'key' => 'logo' ),
		);
		$this->assertSame( $mapper->hash( $first, $mappings ), $mapper->hash( $second, $mappings ) );

		$second['title'] = 'Other';
		$this->assertNotSame( $mapper->hash( $first, $mappings ), $mapper->hash( $second, $mappings ) );
	}

	public function test_client_follows_next_and_keeps_the_incremental_filter(): void {
		$transport = new ScriptedTransport();
		$transport->script[] = array(
			'status'  => 200,
			'headers' => array(),
			'body'    => (string) json_encode(
				array(
					'items'  => array( array( 'id' => 1 ) ),
					'_links' => array( 'next' => array( 'href' => 'https://app.bobuild.com/_api/items?id:gt=1' ) ),
				)
			),
		);
		$transport->script[] = array(
			'status'  => 429,
			'headers' => array( 'retry-after' => '12' ),
			'body'    => '',
		);
		$client = new Client( $transport, 'https://app.bobuild.com', 'secret' );
		$page   = $client->page( null, '/items', array( 'updated:gt' => '2026-01-01 00:00:00' ) );
		$this->assertTrue( $page->ok() );
		$this->assertSame( 'Bearer secret', $transport->headers[0]['Authorization'] );
		$this->assertStringContainsString( 'updated:gt=2026-01-01%2000%3A00%3A00', $transport->urls[0] );

		$next = $client->page( $page->next, '/items', array( 'updated:gt' => '2026-01-01 00:00:00' ) );
		$this->assertSame( 12, $next->retry_after );
		$this->assertStringContainsString( 'id:gt=1', $transport->urls[1] );
		$this->assertStringContainsString( 'updated:gt=', $transport->urls[1] );
	}

	public function test_client_follows_the_next_url_the_server_returned(): void {
		$transport           = new ScriptedTransport();
		$transport->script[] = array(
			'status'  => 200,
			'headers' => array(),
			'body'    => '{"items":[]}',
		);
		$transport->script[] = array(
			'status'  => 200,
			'headers' => array(),
			'body'    => '{"items":[]}',
		);
		$client = new Client( $transport, 'https://app.bobuild.com', 'secret' );

		$absolute = $client->page( 'https://makers.example/_api/projects?ID:gt=293', '/projects', array() );
		$relative = $client->page( '/_api/projects?ID:gt=293', '/projects', array() );

		$this->assertTrue( $absolute->ok() );
		$this->assertSame( 'https://makers.example/_api/projects?ID:gt=293', $transport->urls[0] );
		$this->assertSame( 'https://app.bobuild.com/_api/projects?ID:gt=293', $transport->urls[1] );
	}

	public function test_unchanged_page_stamps_and_does_not_write(): void {
		$harness = $this->harness();
		$sync    = $this->sync();
		$item    = array( 'id' => 7, 'title' => 'Acme' );
		$hash    = ( new Mapper() )->hash( $item, $sync->mappings );
		$harness['links']->save( 's', 'e1', 'a', 7, 42, $hash, false, 1 );
		$harness['clients']->pages['e1'][] = new ListPage( 200, array( $item ), null, null, '', '' );

		$run = $this->state();
		$harness['runner']->step( $sync, $run );

		$this->assertSame( array(), $harness['posts']->upserts );
		$this->assertSame( 1, $run->stats['unchanged'] );
		$this->assertSame( 9, $harness['links']->rows['s|e1|7']['last_run_id'] );
	}

	public function test_add_does_not_rewrite_an_existing_post(): void {
		$harness = $this->harness();
		$sync    = $this->sync( 'add' );
		$harness['links']->save( 's', 'e1', 'a', 7, 42, 'old', false, 1 );
		$harness['clients']->pages['e1'][] = new ListPage( 200, array( array( 'id' => 7, 'title' => 'Changed' ) ), null, null, '', '' );

		$harness['runner']->step( $sync, $this->state() );
		$this->assertSame( array(), $harness['posts']->upserts );
	}

	public function test_the_id_mapping_uses_the_configured_json_key(): void {
		$harness = $this->harness();
		$sync    = new SyncConfig(
			's',
			'add_update',
			'publish',
			0,
			'',
			'',
			'item',
			array( array( 'id' => 'e1', 'connection_id' => 'c', 'path' => '/items', 'key' => 'a' ) ),
			array(
				array( 'key' => 'code', 'target' => 'record_id' ),
				array( 'key' => 'title', 'target' => 'post_title' ),
			)
		);
		$harness['clients']->pages['e1'][] = new ListPage( 200, array( array( 'code' => 7, 'title' => 'Acme' ) ), null, null, '', '' );

		$run = $this->state();
		$harness['runner']->step( $sync, $run );

		$this->assertSame( array(), $run->stats['errors'] );
		$this->assertSame( 1, $run->stats['created'] );
		$this->assertSame( 7, $harness['posts']->upserts[0]['core']['record_id'] );
	}

	public function test_a_run_without_an_id_mapping_fails(): void {
		$harness = $this->harness();
		$sync    = new SyncConfig(
			's',
			'add_update',
			'publish',
			0,
			'',
			'',
			'item',
			array( array( 'id' => 'e1', 'connection_id' => 'c', 'path' => '/items', 'key' => 'a' ) ),
			array( array( 'key' => 'title', 'target' => 'post_title' ) )
		);
		$harness['clients']->pages['e1'][] = new ListPage( 200, array( array( 'id' => 7, 'title' => 'Acme' ) ), null, null, '', '' );

		$run = $this->state();
		$harness['runner']->step( $sync, $run );

		$this->assertSame( 'failed', $run->status );
		$this->assertSame( array(), $harness['posts']->upserts );
		$this->assertSame( array( 'Choose one field as ID. The sync uses it to match each record to a post.' ), $run->stats['errors'] );
	}

	public function test_a_batch_stops_before_the_next_record_when_time_is_up(): void {
		$harness = $this->harness();
		$sync    = $this->sync();
		$harness['clients']->pages['e1'][] = new ListPage(
			200,
			array(
				array( 'id' => 1, 'title' => 'One' ),
				array( 'id' => 2, 'title' => 'Two' ),
			),
			'https://app.bobuild.com/_api/items?page=2',
			null,
			'',
			''
		);

		$run = $this->state();
		$harness['runner']->step( $sync, $run, time() - 1 );

		$this->assertSame( 'running', $run->status );
		$this->assertSame( 0, $run->stats['created'] );
		$this->assertNull( $run->cursor );
	}

	public function test_a_partial_page_skips_records_already_applied(): void {
		$harness = $this->harness();
		$sync    = $this->sync();
		$harness['clients']->pages['e1'][] = new ListPage(
			200,
			array(
				array( 'id' => 1, 'title' => 'One' ),
				array( 'id' => 2, 'title' => 'Two' ),
			),
			null,
			null,
			'',
			''
		);
		$run                    = $this->state();
		$run->stats['page_done'] = array( 1 );

		$harness['runner']->step( $sync, $run );

		$this->assertSame( 1, $run->stats['created'] );
		$this->assertSame( 'Two', $harness['posts']->upserts[0]['core']['title'] );
		$this->assertArrayNotHasKey( 'page_done', $run->stats );
	}

	public function test_add_update_writes_a_changed_post(): void {
		$harness = $this->harness();
		$sync    = $this->sync( 'add_update' );
		$harness['links']->save( 's', 'e1', 'a', 7, 42, 'old', false, 1 );
		$harness['clients']->pages['e1'][] = new ListPage( 200, array( array( 'id' => 7, 'title' => 'Changed' ) ), null, null, '', '' );

		$run = $this->state();
		$harness['runner']->step( $sync, $run );
		$this->assertCount( 1, $harness['posts']->upserts );
		$this->assertSame( 1, $run->stats['updated'] );
	}

	public function test_prune_runs_only_for_a_completed_full_run(): void {
		$harness = $this->harness();
		$sync    = $this->sync( 'add_update_prune' );
		$harness['links']->save( 's', 'e1', 'a', 3, 99, 'old', false, 1 );
		$harness['clients']->pages['e1'][] = new ListPage( 200, array( array( 'id' => 7, 'title' => 'Kept' ) ), null, null, '', '' );

		$incremental = $this->state();
		$incremental->mode = 'incremental';
		$incremental->modified_after = '2026-01-01 00:00:00';
		$done = $harness['runner']->step( $sync, $incremental );
		$this->assertSame( 'complete', $done->status );
		$this->assertSame( array(), $harness['posts']->trashed );

		$harness['clients']->pages['e1'][] = new ListPage( 200, array( array( 'id' => 7, 'title' => 'Kept' ) ), null, null, '', '' );
		$full = $this->state();
		$full->id = 10;
		$after_fetch = $harness['runner']->step( $sync, $full );
		$this->assertSame( 'prune', $after_fetch->phase );
		$this->assertSame( array(), $harness['posts']->trashed );

		$after_prune = $harness['runner']->step( $sync, $after_fetch );
		$this->assertSame( array( 99 ), $harness['posts']->trashed );
		$this->assertSame( 'complete', $after_prune->status );
		$this->assertArrayNotHasKey( 's|e1|3', $harness['links']->rows );
	}

	public function test_paused_post_is_not_written_or_pruned(): void {
		$harness = $this->harness();
		$sync    = $this->sync( 'add_update_prune' );
		$harness['links']->save( 's', 'e1', 'a', 7, 42, 'old', false, 1 );
		$harness['links']->save( 's', 'e1', 'a', 3, 43, 'old', false, 1 );
		$harness['links']->paused[] = 42;
		$harness['links']->paused[] = 43;
		$harness['posts']->paused[] = 42;
		$harness['posts']->paused[] = 43;
		$harness['clients']->pages['e1'][] = new ListPage(
			200,
			array(
				array( 'id' => 7, 'title' => 'Changed' ),
				array( 'id' => 8, 'title' => 'Other' ),
			),
			null,
			null,
			'',
			''
		);

		$run = $this->state();
		$run = $harness['runner']->step( $sync, $run );
		$this->assertSame( 1, $run->stats['paused'] );
		$this->assertCount( 1, $harness['posts']->upserts );
		$this->assertSame( 8, $harness['posts']->upserts[0]['core']['record_id'] );

		$run = $harness['runner']->step( $sync, $run );
		$this->assertSame( array(), $harness['posts']->trashed );
		$this->assertArrayHasKey( 's|e1|7', $harness['links']->rows );
		$this->assertArrayHasKey( 's|e1|3', $harness['links']->rows );
	}

	public function test_same_record_id_on_two_endpoints_becomes_two_posts(): void {
		$harness = $this->harness();
		$sync    = $this->sync();
		$sync    = new SyncConfig(
			$sync->id,
			$sync->strategy,
			$sync->post_status,
			0,
			'',
			'origin',
			'item',
			array(
				array( 'id' => 'e1', 'connection_id' => 'c', 'path' => '/items', 'key' => 'a' ),
				array( 'id' => 'e2', 'connection_id' => 'c2', 'path' => '/items', 'key' => 'b' ),
			),
			$sync->mappings
		);
		$item = array( 'id' => 5, 'title' => 'Acme' );
		$harness['clients']->pages['e1'][] = new ListPage( 200, array( $item ), null, null, '', '' );
		$harness['clients']->pages['e2'][] = new ListPage( 200, array( $item ), null, null, '', '' );

		$run = $this->state();
		$run = $harness['runner']->step( $sync, $run );
		$run = $harness['runner']->step( $sync, $run );

		$this->assertCount( 2, $harness['posts']->upserts );
		$this->assertSame( 'a', $harness['posts']->upserts[0]['core']['endpoint_key'] );
		$this->assertSame( 'b', $harness['posts']->upserts[1]['core']['endpoint_key'] );
		$this->assertSame( 'origin', $harness['posts']->upserts[0]['core']['taxonomy'] );
		$this->assertSame( 'complete', $run->status );
	}

	public function test_a_failed_endpoint_does_not_prune_and_the_next_endpoint_still_syncs(): void {
		$harness = $this->harness();
		$sync    = $this->sync( 'add_update_prune' );
		$sync    = new SyncConfig(
			$sync->id,
			$sync->strategy,
			$sync->post_status,
			0,
			'',
			'',
			'item',
			array(
				array( 'id' => 'e1', 'connection_id' => 'c', 'path' => '/items', 'key' => 'a' ),
				array( 'id' => 'e2', 'connection_id' => 'c2', 'path' => '/items', 'key' => 'b' ),
			),
			$sync->mappings
		);
		$harness['links']->save( 's', 'e1', 'a', 1, 42, 'old', false, 1 );
		$harness['clients']->pages['e1'][] = new ListPage( 500, array(), null, null, 'HTTP 500', '' );
		$harness['clients']->pages['e2'][] = new ListPage( 200, array( array( 'id' => 8, 'title' => 'Ok' ) ), null, null, '', '' );

		$run = $this->state();
		$run = $harness['runner']->step( $sync, $run );
		$this->assertSame( 'fetch', $run->phase );
		$this->assertSame( 1, $run->endpoint_index );

		$run = $harness['runner']->step( $sync, $run );
		$this->assertSame( 'prune', $run->phase );
		$run = $harness['runner']->step( $sync, $run );

		$this->assertSame( array(), $harness['posts']->trashed );
		$this->assertCount( 1, $harness['posts']->upserts );
		$this->assertSame( 'failed', $run->status );
		$this->assertArrayHasKey( 's|e1|1', $harness['links']->rows );
	}

	public function test_relation_uses_the_endpoint_key_and_keeps_missing_ids_pending(): void {
		$harness = $this->harness();
		$harness['links']->save( 'people', 'p1', 'a', 10, 55, 'hash', false, 1 );
		$mappings = array(
			array( 'key' => 'id', 'target' => 'record_id' ),
			array( 'key' => 'title', 'target' => 'post_title' ),
			array(
				'key'           => 'person',
				'target'        => 'relation',
				'relation_sync' => 'people',
				'meta_key'      => 'person',
			),
		);
		$sync = new SyncConfig(
			's',
			'add_update',
			'publish',
			0,
			'',
			'',
			'item',
			array( array( 'id' => 'e1', 'connection_id' => 'c', 'path' => '/items', 'key' => 'a' ) ),
			$mappings
		);
		$harness['clients']->pages['e1'][] = new ListPage(
			200,
			array( array( 'id' => 1, 'title' => 'Talk', 'person' => array( 10, 11 ) ) ),
			null,
			null,
			'',
			''
		);

		$run = $harness['runner']->step( $sync, $this->state() );
		$this->assertTrue( $harness['links']->rows['s|e1|1']['pending'] );
		$write = $harness['fields']->writes[0];
		$this->assertSame( array( 55 ), $write['value']['ids'] );
		$this->assertSame( array( 11 ), $write['value']['pending'] );

		$harness['links']->save( 'people', 'p1', 'a', 11, 56, 'hash', false, 1 );
		$harness['clients']->pages['e1'][] = new ListPage(
			200,
			array( array( 'id' => 1, 'title' => 'Talk', 'person' => array( 10, 11 ) ) ),
			null,
			null,
			'',
			''
		);
		$harness['runner']->step( $sync, $this->state() );
		$again = $harness['fields']->writes[1];
		$this->assertSame( array( 55, 56 ), $again['value']['ids'] );
		$this->assertFalse( $harness['links']->rows['s|e1|1']['pending'] );
		$this->assertSame( 'complete', $run->status );
	}

	public function test_acf_targets_receive_attachment_and_post_ids(): void {
		$harness  = $this->harness();
		$mappings = array(
			array( 'key' => 'id', 'target' => 'record_id' ),
			array( 'key' => 'title', 'target' => 'post_title' ),
			array(
				'key'    => 'logo',
				'target' => 'acf',
				'cast'   => 'image',
				'field'  => 'field_logo',
			),
			array(
				'key'           => 'person',
				'target'        => 'acf',
				'cast'          => 'relation',
				'field'         => 'field_person',
				'relation_sync' => 'people',
			),
		);
		$harness['links']->save( 'people', 'p1', 'a', 10, 55, 'hash', false, 1 );
		$sync = new SyncConfig(
			's',
			'add_update',
			'publish',
			0,
			'',
			'',
			'item',
			array( array( 'id' => 'e1', 'connection_id' => 'c', 'path' => '/items', 'key' => 'a' ) ),
			$mappings
		);
		$harness['clients']->pages['e1'][] = new ListPage(
			200,
			array(
				array(
					'id'     => 1,
					'title'  => 'Acme',
					'logo'   => 'https://files.example/logo.png',
					'person' => 10,
				),
			),
			null,
			null,
			'',
			''
		);
		$harness['runner']->step( $sync, $this->state() );

		$by_field = array();
		foreach ( $harness['fields']->writes as $write ) {
			$by_field[ $write['mapping']['field'] ] = $write['value'];
		}
		$this->assertSame( 500, $by_field['field_logo'] );
		$this->assertSame( array( 55 ), $by_field['field_person']['ids'] );
	}

	public function test_discover_suggests_a_target_for_each_field_except_the_record_id(): void {
		$rows = ( new Mapper() )->discover(
			array(
				array(
					'id'          => 1,
					'title'       => 'Acme',
					'name'        => 'Also a name',
					'description' => 'About the booth',
					'logo'        => 'https://files.example/logo.png',
					'brochure'    => 'https://files.example/a.pdf',
					'website'     => 'https://acme.example',
					'photos'      => array( 'https://files.example/1.jpg', 'https://files.example/2.jpg' ),
					'topics'      => array( 'Energy', 'Water' ),
					'speakers'    => array( array( 'id' => 4, 'name' => 'Ada' ) ),
					'booth'       => 'A12',
				),
				array(
					'id'    => 2,
					'extra' => 'Only on the second record',
				),
			)
		);
		$by = array();
		foreach ( $rows as $row ) {
			$by[ $row['key'] ] = $row;
		}
		$this->assertSame( 'record_id', $by['id']['target'] );
		$this->assertSame( 'post_title', $by['title']['target'] );
		$this->assertSame( 'meta', $by['name']['target'] );
		$this->assertSame( 'name', $by['name']['meta_key'] );
		$this->assertSame( 'post_content', $by['description']['target'] );
		$this->assertSame( 'featured_image', $by['logo']['target'] );
		$this->assertSame( 'file', $by['brochure']['target'] );
		$this->assertSame( 'meta', $by['website']['target'] );
		$this->assertSame( 'gallery', $by['photos']['target'] );
		$this->assertSame( 'taxonomy', $by['topics']['target'] );
		$this->assertSame( 'topics', $by['topics']['taxonomy'] );
		$this->assertSame( 'relation', $by['speakers']['target'] );
		$this->assertSame( 'meta', $by['booth']['target'] );
		$this->assertSame( 'meta', $by['extra']['target'] );

		$only_name = ( new Mapper() )->discover( array( array( 'id' => 1, 'name' => 'Acme' ) ) );
		$named     = array();
		foreach ( $only_name as $row ) {
			$named[ $row['key'] ] = $row['target'];
		}
		$this->assertSame( 'record_id', $named['id'] );
		$this->assertSame( 'post_title', $named['name'] );

		$renamed = ( new Mapper() )->discover( array( array( 'ID' => 9, 'title' => 'Booth' ) ) );
		$by_name = array();
		foreach ( $renamed as $row ) {
			$by_name[ $row['key'] ] = $row['target'];
		}
		$this->assertSame( 'record_id', $by_name['ID'] );
		$this->assertSame( 'post_title', $by_name['title'] );
	}

	public function test_merge_keeps_a_chosen_target_and_skips_ignored_keys(): void {
		$mapper     = new Mapper();
		$discovered = $mapper->discover(
			array(
				array(
					'id'    => 1,
					'title' => 'Acme',
					'logo'  => 'https://files.example/logo.png',
					'booth' => 'A12',
				),
			)
		);
		$merged = $mapper->merge_discovered(
			array( array( 'key' => 'title', 'target' => 'post_excerpt' ) ),
			$discovered,
			array( 'booth' )
		);
		$by = array();
		foreach ( $merged as $row ) {
			$by[ $row['key'] ] = $row['target'];
		}
		$this->assertSame( 'post_excerpt', $by['title'] );
		$this->assertSame( 'featured_image', $by['logo'] );
		$this->assertArrayNotHasKey( 'booth', $by );
	}

	public function test_chain_enqueues_followers_and_rejects_a_cycle(): void {
		$syncs = array(
			array( 'id' => 'people', 'run_after' => '' ),
			array( 'id' => 'talks', 'run_after' => 'people' ),
		);
		$this->assertFalse( Chain::has_cycle( $syncs ) );
		$this->assertSame( array( 'talks' ), Chain::followers( 'people', $syncs ) );

		$syncs[] = array( 'id' => 'people', 'run_after' => 'talks' );
		$loop    = array(
			array( 'id' => 'people', 'run_after' => 'talks' ),
			array( 'id' => 'talks', 'run_after' => 'people' ),
		);
		$this->assertTrue( Chain::has_cycle( $loop ) );
	}

	/**
	 * @return array{runner:Runner,links:MemoryLinks,posts:RecordingPosts,fields:RecordingFields,clients:ScriptedClients}
	 */
	private function harness(): array {
		$links   = new MemoryLinks();
		$posts   = new RecordingPosts();
		$fields  = new RecordingFields();
		$clients = new ScriptedClients();
		$runner  = new Runner( $clients, $links, $posts, $fields, new RecordingAssets() );
		return compact( 'runner', 'links', 'posts', 'fields', 'clients' );
	}

	private function sync( string $strategy = 'add_update' ): SyncConfig {
		return new SyncConfig(
			's',
			$strategy,
			'publish',
			0,
			'updated',
			'',
			'item',
			array(
				array(
					'id'            => 'e1',
					'connection_id' => 'c',
					'path'          => '/items',
					'key'           => 'a',
				),
			),
			array(
				array(
					'key'    => 'id',
					'target' => 'record_id',
				),
				array(
					'key'    => 'title',
					'target' => 'post_title',
				),
			)
		);
	}

	private function state(): RunState {
		$run          = new RunState();
		$run->id      = 9;
		$run->sync_id = 's';
		$run->mode    = 'full';
		return $run;
	}
}
