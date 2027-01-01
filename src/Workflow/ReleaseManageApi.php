<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Admin\PublicationPicker;
use HexaPrWire\Core\Customer\AccessPolicy;
use HexaPrWire\Core\Customer\PaidOutlets;
use HexaPrWire\Core\Customer\PublicAuthor;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Support\Activity;
use HexaPrWire\Core\Syndication\OutletPush;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The calls that work on one release beside approving it: its conversation, its author, its outlets, the live links
 * email, force syndicate and the trash. Each runs what the editor's own button runs.
 */
final class ReleaseManageApi extends ApprovalRoutes {
	/** Takes the customer rules, the record, the client emails and the outlet push. */
	public function __construct( private AccessPolicy $policy, private ReleaseRecord $record, private DeliveryNotifications $delivery, private OutletPush $push ) {}

	/** Read and write the conversation, the author and the outlets; read who gets the links and send them; syndicate now; move to the trash. */
	protected function addresses(): array {
		$one = '/releases/(?P<id>\d+)';

		return [
			[ $one . '/messages', 'GET', 'messages' ],
			[ $one . '/messages', 'POST', 'say' ],
			[ $one . '/author', 'GET', 'authors' ],
			[ $one . '/author', 'POST', 'set_author' ],
			[ $one . '/outlets', 'GET', 'outlets' ],
			[ $one . '/outlets', 'POST', 'set_outlets' ],
			[ $one . '/links', 'GET', 'links' ],
			[ $one . '/links', 'POST', 'send_links' ],
			[ $one . '/syndicate', 'POST', 'syndicate' ],
			[ $one . '/trash', 'POST', 'trash' ],
		];
	}

	/** The conversation, the oldest message first, and whether this person may write editorial comments. */
	public function messages( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$actor = $this->actor( $request );

		return $this->success( [ 'messages' => ReleaseConversation::messages( $found, $actor ), 'can_edit' => ReleaseConversation::edits( $actor ) ] );
	}

	/** Adds a message, or an administrator's editorial comment, and answers with the conversation as it now stands. */
	public function say( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$refusal = ReleaseConversation::say( $found, $this->actor( $request ), (string) $request->get_param( 'text' ), rest_sanitize_boolean( $request->get_param( 'editorial' ) ?? false ) );

		return '' === $refusal ? $this->messages( $request ) : $this->refusal( 'message_refused', $refusal, 422 );
	}

	/** Whom a release can be published as: Hexa PR Wire and its submitter; an administrator can also search every account by name. */
	public function authors( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$ids = [ PublicAuthor::house_id(), ReleaseOwner::id( $found ), (int) $found->post_author ];
		$search = trim( sanitize_text_field( (string) $request->get_param( 'q' ) ) );
		if ( $this->sees_all( $this->actor( $request ) ) && mb_strlen( $search ) > 1 ) {
			$ids = array_map( 'intval', get_users( [ 'search' => '*' . $search . '*', 'search_columns' => [ 'display_name', 'user_login', 'user_nicename' ], 'fields' => 'ID', 'orderby' => 'display_name', 'number' => 30 ] ) );
		}
		$authors = [];
		foreach ( array_unique( array_filter( $ids ) ) as $id ) {
			$user = get_userdata( $id );
			if ( $user ) {
				$authors[] = [ 'id' => $id, 'name' => $user->display_name, 'house' => PublicAuthor::house_id() === $id, 'submitter' => ReleaseOwner::id( $found ) === $id, 'selected' => (int) $found->post_author === $id ];
			}
		}

		return $this->success( [ 'authors' => $authors, 'can_search' => $this->sees_all( $this->actor( $request ) ) ] );
	}

	/** Changes the public author. "Submitted by" stays, so the release keeps its owner. */
	public function set_author( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$actor = $this->actor( $request );
		$author = get_userdata( absint( $request->get_param( 'author_id' ) ) );
		if ( ! $author || ( ! $this->sees_all( $actor ) && ! in_array( (int) $author->ID, [ PublicAuthor::house_id(), ReleaseOwner::id( $found ) ], true ) ) ) {
			return $this->refusal( 'author_not_allowed', 'Choose Hexa PR Wire or the release\'s submitter.', 422 );
		}
		if ( (int) $author->ID !== (int) $found->post_author ) {
			// An owner that was only ever the author is written down first, or the release would change hands with its author.
			if ( ! metadata_exists( 'post', $found->ID, 'submitted_by' ) ) {
				update_post_meta( $found->ID, 'submitted_by', ReleaseOwner::id( $found ) );
			}
			$this->save( $found, [ 'post_author' => (int) $author->ID ] );
			if ( (int) get_post_field( 'post_author', $found->ID ) !== (int) $author->ID ) {
				return $this->refusal( 'author_not_saved', 'The site did not change the author.', 422 );
			}
			Activity::add( 'Author changed through the approval calls.', 'success', [ 'post_id' => $found->ID, 'user_id' => (int) $actor->ID, 'author_id' => (int) $author->ID ], 'approvals' );
		}

		return $this->success( [ 'release' => $this->record->row( get_post( $found->ID ), $actor ) ] );
	}

	/** Every outlet this person may pick for the release, each marked when it is selected and when it was paid for. */
	public function outlets( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );

		return $found instanceof \WP_Post ? $this->success( [ 'outlets' => $this->choices( $found, $this->actor( $request ) ), 'locked' => $this->locked( $found, $this->actor( $request ) ), 'paid_note' => PaidOutlets::note( (int) $found->ID ) ] ) : $found;
	}

	/** Saves which outlets a release goes to. A published release is then sent to them, as after Update in the editor. */
	public function set_outlets( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$actor = $this->actor( $request );
		if ( $this->locked( $found, $actor ) ) {
			return $this->refusal( 'outlets_locked', 'This release was bought for one outlet, so its outlet cannot be changed.', 409 );
		}
		$wanted = $request->get_param( 'outlet_ids' );
		$allowed = array_column( $this->choices( $found, $actor ), 'id' );
		$wanted = is_array( $wanted ) ? array_values( array_unique( array_map( 'absint', $wanted ) ) ) : null;
		if ( null === $wanted || array_diff( $wanted, $allowed ) ) {
			return $this->refusal( 'outlet_unknown', 'One of those outlets cannot be chosen for this release.', 422 );
		}
		$before = array_map( 'intval', (array) wp_get_object_terms( $found->ID, 'publication', [ 'fields' => 'ids' ] ) );
		$outlets = array_map( static fn ( \WP_Term $term ): int => (int) $term->term_id, PublicationPicker::outlets() );
		// A group stays ticked only while all its outlets are; otherwise it would still stand for the ones taken out.
		$groups = array_filter( array_diff( $before, $outlets ), static fn ( int $group ): bool => [] === array_diff( array_intersect( array_map( 'intval', (array) get_term_children( $group, 'publication' ) ), $outlets ), $wanted ) );
		// Outlets this person may not choose stay as an administrator set them.
		$kept = array_diff( array_intersect( $before, $outlets ), $allowed );
		wp_set_current_user( (int) $actor->ID );
		$result = wp_set_object_terms( $found->ID, array_values( array_merge( $wanted, $groups, $kept ) ), 'publication', false );
		if ( is_wp_error( $result ) ) {
			return $this->refusal( 'outlets_not_saved', $result->get_error_message(), 422 );
		}
		if ( 'publish' === $found->post_status ) {
			$this->save( $found, [] );
		}
		Activity::add( 'Outlets changed through the approval calls.', 'success', [ 'post_id' => $found->ID, 'user_id' => (int) $actor->ID, 'outlets' => count( $wanted ) ], 'approvals' );

		return $this->success( [ 'outlets' => $this->choices( get_post( $found->ID ), $actor ), 'locked' => false, 'paid_note' => PaidOutlets::note( (int) $found->ID ) ] );
	}

	/** Who the live links email would go to, and whether it can be sent now. */
	public function links( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->manageable( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$recipients = $this->delivery->recipients( $found );

		return $this->success( [ 'to' => array_values( $recipients->to() ), 'ready' => '' === $this->links_missing( $found ), 'reason' => $this->links_missing( $found ) ] );
	}

	/** Emails the client the live links: the editor's "Email live links" button. */
	public function send_links( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->manageable( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$missing = $this->links_missing( $found );
		if ( '' !== $missing ) {
			return $this->refusal( 'links_not_ready', $missing, 409 );
		}
		$result = $this->delivery->deliver( 'live', $found, $this->actor( $request ) );

		return $result['sent'] ? $this->success( [ 'to' => array_values( $result['to'] ), 'ready' => true, 'reason' => '' ] ) : $this->refusal( 'mail_failed', 'The site could not send the email.', 502 );
	}

	/** Force syndicate: sends the published release again to one outlet, or to every selected one. The work runs after the answer. */
	public function syndicate( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->manageable( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		if ( 'publish' !== $found->post_status ) {
			return $this->refusal( 'not_published', 'Publish the release first; then it can be sent to its outlets.', 409 );
		}
		$outlet = absint( $request->get_param( 'outlet_id' ) );
		$selected = array_column( $this->record->outlets( $found ), 'id' );
		if ( ! $selected || ( $outlet && ! in_array( $outlet, $selected, true ) ) ) {
			return $this->refusal( 'outlet_not_selected', 'That outlet is not selected for this release.', 422 );
		}
		$this->push->force( (int) $found->ID, $outlet );
		Activity::add( 'Force syndicate started through the approval calls.', 'success', [ 'post_id' => $found->ID, 'user_id' => (int) $this->actor( $request )->ID, 'publication_id' => $outlet ], 'syndication' );

		return $this->success( [ 'outlets' => $this->record->outlets( $found ) ] );
	}

	/** Moves a draft or waiting release to the trash. */
	public function trash( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$actor = $this->actor( $request );
		if ( ! ReleaseRemoval::allowed( $found, $actor ) ) {
			return $this->refusal( 'not_removable', 'Only a draft or a waiting release can be deleted here, by somebody with the right to delete it.', 409 );
		}

		return ReleaseRemoval::trash( $found, $actor ) ? $this->success( [ 'trashed' => true ] ) : $this->refusal( 'not_trashed', 'The site did not move the release to the trash.', 422 );
	}

	/** A release for what only administrators do; anyone else is refused. */
	private function manageable( \WP_REST_Request $request ): \WP_Post|\WP_REST_Response {
		$found = $this->find( $request );

		return $found instanceof \WP_Post && ! $this->sees_all( $this->actor( $request ) ) ? $this->refusal( 'administrators_only', 'Only an administrator can do this.', 403 ) : $found;
	}

	/** Why the live links cannot be sent yet, or nothing when they can. */
	private function links_missing( \WP_Post $post ): string {
		if ( 'publish' !== $post->post_status ) {
			return 'The release is not published yet, so it has no live links to send.';
		}
		if ( '' === trim( wp_strip_all_tags( (string) get_post_meta( $post->ID, 'link_output', true ) ) ) ) {
			return 'This release has no live links yet.';
		}

		return $this->delivery->recipients( $post )->to() ? '' : 'The client has no email address on the site.';
	}

	/** Whether a release was bought for one outlet; only an administrator can change it then. */
	private function locked( \WP_Post $post, \WP_User $actor ): bool {
		return ! $this->sees_all( $actor ) && (int) get_post_meta( $post->ID, PublicationPicker::LOCK_META, true ) > 0;
	}

	/** The outlets to pick from. @return list<array{id:int,name:string,selected:bool,paid:bool}> */
	private function choices( \WP_Post $post, \WP_User $actor ): array {
		$selected = array_map( 'intval', (array) wp_get_object_terms( $post->ID, 'publication', [ 'fields' => 'ids' ] ) );
		$paid = PaidOutlets::of( (int) $post->ID );
		$rows = [];
		foreach ( PublicationPicker::outlets() as $term ) {
			$id = (int) $term->term_id;
			if ( $this->sees_all( $actor ) || $this->policy->can_use_publication( (int) $actor->ID, $id ) ) {
				$rows[] = [ 'id' => $id, 'name' => html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), 'selected' => in_array( $id, $selected, true ), 'paid' => in_array( $id, $paid, true ) ];
			}
		}

		return $rows;
	}

	/** Saves a release without touching its text: WordPress would otherwise clean the text by the rights of whoever calls. @param array<string,mixed> $change */
	private function save( \WP_Post $post, array $change ): void {
		$cleans = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		kses_remove_filters();
		wp_set_current_user( 0 );
		wp_update_post( [ 'ID' => $post->ID ] + $change );
		if ( $cleans ) {
			kses_init_filters();
		}
		clean_post_cache( $post->ID );
	}
}
