<?php

namespace HexaPrWire\Core\Podcasts;

use HexaPrWire\Core\Admin\PublicationPicker;
use HexaPrWire\Core\Workflow\ApprovalRoutes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The private calls about podcasts: an administrator's list and decisions for the app, and the hand-over to the release writer. */
final class PodcastApi extends ApprovalRoutes {
	/** The administrator's calls, then the writer's two. */
	protected function addresses(): array {
		$one = '/podcasts/(?P<podcast>[a-z0-9-]+)';

		return [
			[ '/podcasts', 'GET', 'index' ],
			[ $one, 'GET', 'show' ],
			[ $one . '/approve', 'POST', 'approve' ],
			[ $one . '/decline', 'POST', 'decline' ],
			[ $one . '/outlets', 'POST', 'set_outlets' ],
			[ '/podcast-writer', 'GET', 'for_writer' ],
			[ '/podcast-writer/(?P<podcast>[a-z0-9-]+)', 'POST', 'taken' ],
		];
	}

	/** Every podcast, the newest request first; `state` narrows it. */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! $this->administrator( $request ) ) {
			return $this->hidden();
		}
		$state = sanitize_key( (string) $request->get_param( 'state' ) );

		return $this->success( [ 'podcasts' => array_values( array_map( [ $this, 'row' ], array_filter( PodcastRegistry::all(), static fn ( array $one ): bool => '' === $state || $state === $one['state'] ) ) ) ] );
	}

	/** One podcast. */
	public function show( \WP_REST_Request $request ): \WP_REST_Response {
		$podcast = $this->podcast( $request );

		return $podcast ? $this->success( [ 'podcast' => $this->row( $podcast ) ] ) : $this->hidden();
	}

	/** Accepts it. */
	public function approve( \WP_REST_Request $request ): \WP_REST_Response {
		return $this->decide( $request, static fn ( array $podcast, int $actor ): array|string => PodcastDecision::approve( $podcast, $actor ) );
	}

	/** Refuses it; `note` is shown on the podcast's own site. */
	public function decline( \WP_REST_Request $request ): \WP_REST_Response {
		return $this->decide( $request, static fn ( array $podcast, int $actor ): array => PodcastDecision::decline( $podcast, $actor, (string) $request->get_param( 'note' ) ) );
	}

	/** Saves the outlets of its coming releases. */
	public function set_outlets( \WP_REST_Request $request ): \WP_REST_Response {
		return $this->decide( $request, static fn ( array $podcast, int $actor ): array|string => PodcastDecision::set_outlets( $podcast, (array) $request->get_param( 'outlet_ids' ), $actor ) );
	}

	/** What the release writer needs of every accepted podcast, its feed key included. No person acts here: the writer only holds the key. */
	public function for_writer(): \WP_REST_Response {
		$rows = [];
		foreach ( PodcastRegistry::all() as $one ) {
			$rows[] = in_array( $one['state'], [ PodcastRegistry::APPROVED, PodcastRegistry::CONNECTED ], true )
				? array_intersect_key( $one, array_flip( [ 'id', 'name', 'site', 'feed_url', 'owner_email', 'state', 'writer_key', 'notice_url' ] ) ) + [ 'feed_key' => PodcastRegistry::feed_key( $one['id'] ) ]
				: array_intersect_key( $one, array_flip( [ 'id', 'state', 'writer_key' ] ) );
		}

		return $this->success( [ 'podcasts' => $rows ] );
	}

	/** The writer took an accepted podcast over: its own name for it, and where the site sends its episode notices. */
	public function taken( \WP_REST_Request $request ): \WP_REST_Response {
		$podcast = PodcastRegistry::find( (string) $request['podcast'] );
		$key = (string) $request->get_param( 'writer_key' );
		$notice = esc_url_raw( (string) $request->get_param( 'notice_url' ), [ 'https' ] );
		if ( ! $podcast || ! in_array( $podcast['state'], [ PodcastRegistry::APPROVED, PodcastRegistry::CONNECTED ], true ) ) {
			return $this->hidden();
		}
		if ( 1 !== preg_match( '/\A[a-z0-9][a-z0-9-]{0,59}\z/', $key ) || '' === $notice ) {
			return $this->refusal( 'hand_over_incomplete', 'Send the writer\'s name for the podcast and its notice address.', 422 );
		}
		PodcastRegistry::save( [ 'state' => PodcastRegistry::CONNECTED, 'writer_key' => $key, 'notice_url' => $notice ] + $podcast );

		return $this->success( [ 'state' => PodcastRegistry::CONNECTED ] );
	}

	/** Runs one decision of an administrator and answers with the podcast as it now stands. */
	private function decide( \WP_REST_Request $request, callable $decision ): \WP_REST_Response {
		$podcast = $this->podcast( $request );
		if ( ! $podcast ) {
			return $this->hidden();
		}
		$result = $decision( $podcast, (int) $this->actor( $request )->ID );

		return is_array( $result ) ? $this->success( [ 'podcast' => $this->row( $result ) ] ) : $this->refusal( 'podcast_not_changed', $result, 409 );
	}

	/** The podcast a request names, for an administrator only. @return array<string,mixed>|null */
	private function podcast( \WP_REST_Request $request ): ?array {
		return $this->administrator( $request ) ? PodcastRegistry::find( (string) $request['podcast'] ) : null;
	}

	/** Whether an administrator is acting. */
	private function administrator( \WP_REST_Request $request ): bool {
		$actor = $this->actor( $request );

		return $actor && $this->sees_all( $actor );
	}

	/** One answer for a podcast that does not exist and for a person who may not see it. */
	private function hidden(): \WP_REST_Response {
		return $this->refusal( 'podcast_not_found', 'That podcast is not available.', 404 );
	}

	/** A podcast for an administrator, with every outlet and whether it is chosen. Its feed key is never in it. @param array<string,mixed> $podcast @return array<string,mixed> */
	private function row( array $podcast ): array {
		$waiting = PodcastRegistry::WAITING === $podcast['state'];
		$chosen = $podcast['outlets'] ?: ( $waiting ? PodcastDecision::suggested( $podcast ) : [] );

		return array_diff_key( $podcast, array_flip( [ 'writer_key', 'notice_url', 'decided_by', 'outlets' ] ) ) + [
			'owner_has_account' => (bool) get_user_by( 'email', $podcast['owner_email'] ),
			'outlets' => array_map( static fn ( \WP_Term $term ): array => [ 'id' => (int) $term->term_id, 'name' => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'selected' => in_array( (int) $term->term_id, $chosen, true ) ], PublicationPicker::outlets() ),
		];
	}
}
