<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Customer\ReleaseOwner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What every approval address shares: the key, who is acting, which release they may reach, and the shape of an
 * answer. An administrator reaches every release, anyone else only their own.
 */
abstract class ApprovalRoutes implements Module {
	public const KEY_HEADER = 'x_hexa_key';
	protected const STATUSES = [ 'pending', 'publish', 'future', 'draft' ];

	/** The addresses under /approvals: each one's path, method and the function that answers. @return list<array{0:string,1:string,2:string}> */
	abstract protected function addresses(): array;

	/** Adds the routes. */
	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'routes' ] );
	}

	/** Registers each address; every one needs the key. */
	public function routes(): void {
		foreach ( $this->addresses() as [ $route, $method, $callback ] ) {
			register_rest_route( 'hprwc/v1', '/approvals' . $route, [
				'methods' => $method,
				'callback' => [ $this, $callback ],
				'permission_callback' => [ $this, 'allowed' ],
			] );
		}
	}

	/** Lets a request in only while the calls are switched on and it carries the right key. */
	public function allowed( \WP_REST_Request $request ): bool|\WP_Error {
		$key = ReleaseApprovalSettings::key();
		if ( ! ReleaseApprovalSettings::enabled() || '' === $key || ! hash_equals( $key, trim( (string) $request->get_header( self::KEY_HEADER ) ) ) ) {
			return new \WP_Error( 'hprwc_approvals_refused', 'This address needs its key.', [ 'status' => 403 ] );
		}

		return true;
	}

	/** The release a request names, when the acting person may reach it; otherwise the refusal to send. */
	protected function find( \WP_REST_Request $request ): \WP_Post|\WP_REST_Response {
		$actor = $this->actor( $request );
		if ( ! $actor ) {
			return $this->refusal( 'actor_unknown', 'No account on this site has that email address.', 404 );
		}
		$post = get_post( absint( $request['id'] ) );
		$reachable = $post instanceof \WP_Post && 'post' === $post->post_type && in_array( $post->post_status, self::STATUSES, true )
			&& ( $this->sees_all( $actor ) || ReleaseOwner::id( $post ) === (int) $actor->ID );

		// Someone else's release answers exactly like one that does not exist.
		return $reachable ? $post : $this->refusal( 'release_not_found', 'That release is not available.', 404 );
	}

	/** The account acting through the caller, found by its email address. */
	protected function actor( \WP_REST_Request $request ): ?\WP_User {
		$email = sanitize_email( (string) $request->get_param( 'actor_email' ) );
		$user = '' !== $email ? get_user_by( 'email', $email ) : false;

		return $user instanceof \WP_User ? $user : null;
	}

	/** The releases a request names by ID, or null when it names none. An empty list must stay empty: WordPress reads "no IDs" as "every post". @return int[]|null */
	protected function named( \WP_REST_Request $request ): ?array {
		$ids = $request->get_param( 'ids' );

		return null === $ids ? null : ( array_slice( array_values( array_filter( wp_parse_id_list( $ids ) ) ), 0, 100 ) ?: [ 0 ] );
	}

	/** Whether this account reviews everyone's releases. */
	protected function sees_all( \WP_User $user ): bool {
		return user_can( $user, 'manage_options' );
	}

	/** A good answer. */
	protected function success( array $data ): \WP_REST_Response {
		return new \WP_REST_Response( [ 'success' => true, 'data' => $data ] );
	}

	/** A refusal with its reason. */
	protected function refusal( string $code, string $message, int $status ): \WP_REST_Response {
		return new \WP_REST_Response( [ 'success' => false, 'code' => $code, 'message' => $message ], $status );
	}
}
