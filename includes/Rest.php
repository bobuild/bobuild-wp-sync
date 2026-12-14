<?php
/**
 * Secret URL that starts a run.
 *
 * @package Bobuild
 */

declare(strict_types=1);

namespace Bobuild;

/**
 * POST /wp-json/bobuild/v1/syncs/{id}/run
 */
final class Rest {

	public static function hooks(): void {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
	}

	public static function register(): void {
		register_rest_route(
			'bobuild/v1',
			'/syncs/(?P<id>[a-f0-9]+)/run',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'run' ),
					'permission_callback' => array( self::class, 'allowed' ),
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( self::class, 'explain' ),
					'permission_callback' => array( self::class, 'allowed' ),
				),
			)
		);
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 */
	public static function allowed( $request ): bool {
		$sync = Repository::sync( (string) $request->get_param( 'id' ) );
		if ( null === $sync ) {
			return false;
		}
		$header = $request->get_header( 'x_bobuild_token' );
		$token  = is_string( $header ) && '' !== $header ? $header : (string) $request->get_param( 'token' );
		$secret = (string) ( $sync['secret'] ?? '' );
		return '' !== $secret && '' !== $token && hash_equals( $secret, $token );
	}

	/**
	 * A browser visit is a GET. Say so instead of a route 404.
	 *
	 * @return \WP_Error
	 */
	public static function explain() {
		return new \WP_Error(
			'bobuild_post_required',
			__( 'Send a POST request to this URL. Opening it in a browser does not start a run.', 'bobuild' ),
			array( 'status' => 405 )
		);
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function run( $request ) {
		$id   = (string) $request->get_param( 'id' );
		$mode = rest_sanitize_boolean( $request->get_param( 'full' ) ) ? 'full' : 'incremental';
		$run  = Scheduler::start( $id, $mode );
		if ( 0 === $run ) {
			return new \WP_REST_Response( array( 'started' => false ), 409 );
		}
		return new \WP_REST_Response(
			array(
				'started' => true,
				'run_id'  => $run,
				'mode'    => $mode,
			),
			202
		);
	}
}
