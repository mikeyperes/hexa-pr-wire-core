<?php

namespace HexaPrWire\Core\Workflow;

use Hexa\PluginCore\Fields\Field;
use HexaPrWire\Core\Admin\CustomerTermLimits;
use HexaPrWire\Core\Customer\AccessPolicy;
use HexaPrWire\Core\Customer\AccountProfile;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Podcasts\OwnerApproval;
use HexaPrWire\Core\Podcasts\PodcastRegistry;
use HexaPrWire\Core\Support\Activity;
use HexaPrWire\Core\Syndication\OutletLive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The private feed of every press release with its status, and the calls that approve one or send it back with a
 * note. A caller sends the key and says who is acting: an administrator reaches every release, anyone else only
 * their own.
 */
final class ReleaseApprovalApi extends ApprovalRoutes {
	public const NOTE_META = 'hprwc_review_note';
	public const SOURCE_META = 'hprwc_source_ref';
	/** Marks a handed-in release that is not waiting yet, so handing it in again finishes it. */
	private const UNFINISHED_META = 'hprwc_handin_unfinished';

	/** Takes the customer rules and the record. */
	public function __construct( private AccessPolicy $policy, private ReleaseRecord $record ) {}

	/** What is public (a list and one), the person's own profile, the list, hand in a release, one release, approve and send back. */
	protected function addresses(): array {
		return [
			[ '/published', 'GET', 'published' ],
			[ '/published/(?P<id>\d+)', 'GET', 'published_one' ],
			[ '/profile', 'GET', 'profile' ],
			[ '/releases', 'GET', 'index' ],
			[ '/releases', 'POST', 'create' ],
			[ '/releases/(?P<id>\d+)', 'GET', 'show' ],
			[ '/releases/(?P<id>\d+)/approve', 'POST', 'approve' ],
			[ '/releases/(?P<id>\d+)/send-back', 'POST', 'send_back' ],
		];
	}

	/** Every published release, the newest first, for anyone: nothing in it says who paid what or who reviewed it. */
	public function published( \WP_REST_Request $request ): \WP_REST_Response {
		$query = new \WP_Query( [
			'post_type' => 'post',
			'post_status' => 'publish',
			'has_password' => false,
			'posts_per_page' => min( 100, max( 1, absint( $request->get_param( 'per_page' ) ) ?: 20 ) ),
			'paged' => max( 1, absint( $request->get_param( 'page' ) ) ),
			'orderby' => 'date',
			'order' => 'DESC',
			'ignore_sticky_posts' => true,
			's' => sanitize_text_field( (string) $request->get_param( 'q' ) ),
		] + ( null === $this->named( $request ) ? [] : [ 'post__in' => $this->named( $request ) ] ) );

		return $this->success( [
			'releases' => array_map( fn ( \WP_Post $post ): array => $this->record->public( $post, false ), $query->posts ),
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		] );
	}

	/** One published release with its text; anything not public answers like one that does not exist. */
	public function published_one( \WP_REST_Request $request ): \WP_REST_Response {
		$post = get_post( absint( $request['id'] ) );

		return $post instanceof \WP_Post && 'post' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password
			? $this->success( [ 'release' => $this->record->public( $post, true ) ] )
			: $this->refusal( 'release_not_found', 'That release is not available.', 404 );
	}

	/** The acting person's own profile on this site; nobody else's can be asked for. */
	public function profile( \WP_REST_Request $request ): \WP_REST_Response {
		$actor = $this->actor( $request );

		return $actor ? $this->success( [ 'profile' => ( new AccountProfile() )->of( $actor ) ] )
			: $this->refusal( 'actor_unknown', 'No account on this site has that email address.', 404 );
	}

	/** Every release the acting person may see, newest first, with how many wait in each status. */
	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$actor = $this->actor( $request );
		if ( ! $actor ) {
			return $this->refusal( 'actor_unknown', 'No account on this site has that email address.', 404 );
		}
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		$args = [
			'post_type' => 'post',
			'post_status' => in_array( $status, self::STATUSES, true ) ? $status : self::STATUSES,
			'posts_per_page' => min( 100, max( 1, absint( $request->get_param( 'per_page' ) ) ?: 20 ) ),
			'paged' => max( 1, absint( $request->get_param( 'page' ) ) ),
			'orderby' => 'modified',
			'order' => 'DESC',
			's' => sanitize_text_field( (string) $request->get_param( 'q' ) ),
		];
		$own = $this->sees_all( $actor ) ? null : ReleaseOwner::post_ids( (int) $actor->ID );
		if ( null !== $own ) {
			// An empty list must stay empty: WordPress reads "no IDs" as "every post".
			$args['post__in'] = $own ?: [ 0 ];
		}
		// Summary: a release an outlet already published is listed and counted as published, though it is pending here.
		// Issue: releases that were live on an outlet for months were shown as waiting for approval.
		// Solution: they move from "pending" to "publish" in the list and the counts; WordPress keeps its own status,
		// since changing that would publish them here and send them to every outlet. Test: release-approvals-wp.php.
		$live = null === $own ? OutletLive::ids() : array_values( array_intersect( OutletLive::ids(), $own ) );
		if ( $live && 'pending' === $status ) {
			null === $own ? $args['post__not_in'] = $live : $args['post__in'] = array_values( array_diff( $own, $live ) ) ?: [ 0 ];
		} elseif ( $live && 'publish' === $status ) {
			$waiting = array_diff( array_map( 'intval', get_posts( [ 'post_type' => 'post', 'post_status' => 'pending', 'fields' => 'ids', 'posts_per_page' => -1 ] ) ), $live );
			$args['post_status'] = [ 'publish', 'pending' ];
			null === $own ? $args['post__not_in'] = array_values( $waiting ) : $args['post__in'] = array_values( array_diff( $own, $waiting ) ) ?: [ 0 ];
		}
		$named = $this->named( $request );
		if ( null !== $named ) {
			$allowed = isset( $args['post__in'] ) ? array_intersect( $named, $args['post__in'] ) : array_diff( $named, $args['post__not_in'] ?? [] );
			$args['post__in'] = array_values( $allowed ) ?: [ 0 ];
		}
		$query = new \WP_Query( $args );
		$counts = [];
		foreach ( self::STATUSES as $name ) {
			$counts[ $name ] = null === $own ? (int) ( wp_count_posts( 'post' )->{$name} ?? 0 )
				: count( get_posts( [ 'post_type' => 'post', 'post_status' => $name, 'post__in' => $own ?: [ 0 ], 'fields' => 'ids', 'posts_per_page' => -1 ] ) );
		}
		$counts['pending'] -= count( $live );
		$counts['publish'] += count( $live );

		return $this->success( [
			'releases' => array_map( fn ( \WP_Post $post ): array => $this->record->row( $post, $actor ), $query->posts ),
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
			'counts' => $counts,
			'sees_all' => null === $own,
			'actor_id' => (int) $actor->ID,
			'can_approve' => $this->policy->can_publish( (int) $actor->ID ) || PodcastRegistry::owned_by( $actor ),
		] );
	}

	/**
	 * Takes a finished release from the caller and saves it as waiting for review, owned by the named account.
	 * The same source reference never makes a second release: the first one is answered again.
	 */
	public function create( \WP_REST_Request $request ): \WP_REST_Response {
		$owner = get_user_by( 'email', sanitize_email( (string) $request->get_param( 'owner_email' ) ) );
		if ( ! $owner instanceof \WP_User ) {
			return $this->refusal( 'owner_unknown', 'No account on this site has the owner\'s email address.', 404 );
		}
		$title = trim( sanitize_text_field( (string) $request->get_param( 'title' ) ) );
		$html = trim( wp_kses_post( (string) $request->get_param( 'content_html' ) ) );
		$source = substr( sanitize_text_field( (string) $request->get_param( 'source_ref' ) ), 0, 190 );
		if ( '' === $title || strlen( wp_strip_all_tags( $html ) ) < 200 || '' === $source ) {
			return $this->refusal( 'release_incomplete', 'A release needs a title, at least 200 characters of text and a source reference.', 422 );
		}
		// A private address must never reach a release, whatever the caller sent.
		if ( preg_match( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $title . ' ' . wp_strip_all_tags( $html ) ) && ! $request->get_param( 'allow_contact_email' ) ) {
			return $this->refusal( 'email_in_release', 'The release text holds an email address. Send it without one.', 422 );
		}
		$existing = get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'meta_key' => self::SOURCE_META, 'meta_value' => $source, 'numberposts' => 1 ] );
		if ( $existing ) {
			return get_post_meta( $existing[0]->ID, self::UNFINISHED_META, true )
				? $this->finish( (int) $existing[0]->ID, $request, $owner )
				: $this->success( [ 'release' => $this->record->row( $existing[0], $owner ), 'created' => false ] );
		}
		$id = wp_insert_post( [
			'post_type' => 'post',
			'post_status' => 'draft',
			'post_title' => $title,
			'post_content' => $html,
			'post_excerpt' => sanitize_textarea_field( (string) $request->get_param( 'excerpt' ) ),
			'post_author' => (int) $owner->ID,
			'meta_input' => [ self::SOURCE_META => $source, 'submitted_by' => (int) $owner->ID, self::UNFINISHED_META => '1' ],
		], true );
		if ( is_wp_error( $id ) ) {
			return $this->refusal( 'not_saved', $id->get_error_message(), 422 );
		}

		return $this->finish( (int) $id, $request, $owner );
	}

	/** Fills in a handed-in release's own fields and picture, then marks it waiting for review. */
	private function finish( int $id, \WP_REST_Request $request, \WP_User $owner ): \WP_REST_Response {
		update_post_meta( $id, 'press_release_date', sanitize_text_field( (string) $request->get_param( 'release_date' ) ) );
		update_post_meta( $id, 'press_release_location', sanitize_text_field( (string) $request->get_param( 'location' ) ) );
		$this->add_contacts( $id, (array) $request->get_param( 'contacts' ) );
		// Summary: sends an automatic podcast release to the outlets saved for its podcast.
		// Issue: these releases came in without any outlet, so an approved one stood on this site only and reached nobody.
		// Solution: the podcast's own setting decides, here where the release is made; asking the writer for outlets was not
		// chosen, because only this site knows them. Whoever reviews it can still change them. Test: release-approvals-wp.php.
		$podcast = PodcastRegistry::of_reference( (string) get_post_meta( $id, self::SOURCE_META, true ) );
		if ( $podcast && $podcast['outlets'] ) {
			wp_set_object_terms( $id, $podcast['outlets'], 'publication', false );
		}
		$category = CustomerTermLimits::release_category();
		if ( $category ) {
			wp_set_post_categories( $id, [ (int) $category->term_id ] );
		}
		$image = has_post_thumbnail( $id ) ? 'attached' : $this->attach_image( $id, esc_url_raw( (string) $request->get_param( 'image_url' ) ), get_the_title( $id ) );
		// Summary: marks the release waiting for review only once its fields and picture are saved, and reads the status back.
		// Issue: it was saved as waiting before its picture; the site turns any waiting release without a featured
		// image into a draft, so nobody was told about it while the caller was told it was waiting.
		// Solution: save as draft, attach, then change the status and trust only what the site stored. Test: release-approvals-wp.php.
		$result = wp_update_post( [ 'ID' => $id, 'post_status' => 'pending' ], true );
		clean_post_cache( $id );
		if ( is_wp_error( $result ) || 'pending' !== get_post_status( $id ) ) {
			$reason = is_wp_error( $result ) ? $result->get_error_message() : ( has_post_thumbnail( $id ) ? 'The site kept it as a draft.' : 'It needs a picture; the picture was: ' . $image . '.' );
			Activity::add( 'A handed-in release could not be marked waiting for review.', 'error', [ 'post_id' => $id, 'reason' => $reason ], 'approvals' );

			return $this->refusal( 'not_waiting_yet', 'The release was saved as a draft but is not waiting for review. ' . $reason, 422 );
		}
		delete_post_meta( $id, self::UNFINISHED_META );
		Activity::add( 'Release handed in through the approval calls.', 'success', [ 'post_id' => $id, 'user_id' => (int) $owner->ID, 'image' => $image ], 'approvals' );

		return $this->success( [ 'release' => $this->record->row( get_post( $id ), $owner ), 'created' => true, 'image' => $image ] );
	}

	/** Saves the contacts a release came with in its own contact rows; a row without a name or a usable address is left out. */
	private function add_contacts( int $id, array $contacts ): void {
		$rows = [];
		foreach ( array_slice( $contacts, 0, 10 ) as $contact ) {
			$name = sanitize_text_field( (string) ( is_array( $contact ) ? $contact['name'] ?? '' : '' ) );
			$url = esc_url_raw( trim( (string) ( is_array( $contact ) ? $contact['url'] ?? '' : '' ) ), [ 'https', 'http', 'mailto', 'tel' ] );
			if ( '' !== $name && '' !== $url ) {
				$rows[] = [ 'name' => $name, 'url' => $url ];
			}
		}
		if ( $rows ) {
			Field::update( 'contact_information', $rows, $id );
		}
	}

	/** Downloads the release's picture into the media library and sets it as the featured image; says how it went. */
	private function attach_image( int $post_id, string $url, string $title ): string {
		if ( '' === $url || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return 'none';
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$attachment = media_sideload_image( $url, $post_id, $title, 'id' );
		if ( is_wp_error( $attachment ) ) {
			return 'failed: ' . $attachment->get_error_message();
		}
		set_post_thumbnail( $post_id, (int) $attachment );

		return 'attached';
	}

	/** One release with its text. */
	public function show( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );

		return $found instanceof \WP_Post ? $this->success( [ 'release' => $this->record->full( $found, $this->actor( $request ) ) ] ) : $found;
	}

	/** Approves a waiting release: it is published the way the editor's own Publish button does it. */
	public function approve( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		if ( 'pending' !== $found->post_status ) {
			return $this->refusal( 'not_waiting', 'This release is not waiting for review; it is "' . $found->post_status . '".', 409 );
		}
		$actor = $this->actor( $request );
		$step = OwnerApproval::step( $found, $actor );
		if ( 'confirm' === $step ) {
			// The podcast's owner says yes first; the release keeps waiting, now for Hexa PR Wire.
			OwnerApproval::give( $found );
			Activity::add( 'Release approved by the podcast\'s owner.', 'success', [ 'post_id' => $found->ID, 'user_id' => (int) $actor->ID ], 'approvals' );

			return $this->success( [ 'release' => $this->record->row( $found, $actor ) ] );
		}
		if ( 'done' === $step ) {
			return $this->refusal( 'owner_already_approved', 'You approved this release. Hexa PR Wire reviews it now.', 409 );
		}
		if ( ! $this->policy->can_publish( (int) $actor->ID ) ) {
			return $this->refusal( 'approval_not_allowed', 'This account cannot publish releases. An administrator approves it.', 403 );
		}
		// The site's own rules for a publish (outlets, notices, owner checks) read the current user.
		wp_set_current_user( (int) $actor->ID );
		$result = wp_update_post( [ 'ID' => $found->ID, 'post_status' => 'publish' ], true );
		if ( is_wp_error( $result ) ) {
			return $this->refusal( 'not_approved', $result->get_error_message(), 422 );
		}
		// Summary: says "approved" only when the site really published the release.
		// Issue: the site's own rules (a missing picture, a customer's rights) can keep a release unpublished without
		// an error, and the caller was told it was approved.
		// Solution: read the stored status back; nothing else tells the two apart. Test: release-approvals-wp.php.
		clean_post_cache( $found->ID );
		if ( 'publish' !== get_post_status( $found->ID ) ) {
			$kept = (string) get_post_status( $found->ID );
			if ( 'pending' !== $kept ) {
				wp_update_post( [ 'ID' => $found->ID, 'post_status' => 'pending' ] );
			}

			return $this->refusal( 'not_approved', has_post_thumbnail( $found->ID ) ? 'The site did not publish the release.' : 'The release needs a featured image before it can be published.', 422 );
		}
		delete_post_meta( $found->ID, self::NOTE_META );
		Activity::add( 'Release approved through the approval calls.', 'success', [ 'post_id' => $found->ID, 'user_id' => (int) $actor->ID ], 'approvals' );

		return $this->success( [ 'release' => $this->record->row( get_post( $found->ID ), $actor ) ] );
	}

	/** Sends a waiting release back to its owner as a draft, with the note that says what to change. */
	public function send_back( \WP_REST_Request $request ): \WP_REST_Response {
		$found = $this->find( $request );
		if ( ! $found instanceof \WP_Post ) {
			return $found;
		}
		$note = trim( sanitize_textarea_field( (string) $request->get_param( 'note' ) ) );
		if ( '' === $note || strlen( $note ) > 2000 ) {
			return $this->refusal( 'note_needed', 'Say what to change, in at most 2,000 characters.', 422 );
		}
		if ( 'pending' !== $found->post_status ) {
			return $this->refusal( 'not_waiting', 'This release is not waiting for review; it is "' . $found->post_status . '".', 409 );
		}
		$actor = $this->actor( $request );
		wp_set_current_user( (int) $actor->ID );
		$result = wp_update_post( [ 'ID' => $found->ID, 'post_status' => 'draft' ], true );
		if ( is_wp_error( $result ) ) {
			return $this->refusal( 'not_sent_back', $result->get_error_message(), 422 );
		}
		update_post_meta( $found->ID, self::NOTE_META, $note );
		// The note opens the conversation, so the submitter can answer it where they read it.
		ReleaseConversation::say( $found, $actor, $note );
		$owner = get_userdata( ReleaseOwner::id( $found ) );
		$mailed = $owner && (int) $owner->ID !== (int) $actor->ID && wp_mail(
			$owner->user_email,
			'Changes requested: ' . wp_strip_all_tags( get_the_title( $found ) ),
			"Your press release was sent back with this note:\n\n" . $note . "\n\nOpen it here: " . ReleaseLoginLink::edit_url( $found->ID )
		);
		Activity::add( 'Release sent back with a note through the approval calls.', 'success', [ 'post_id' => $found->ID, 'user_id' => (int) $actor->ID, 'owner_mailed' => (bool) $mailed ], 'approvals' );

		return $this->success( [ 'release' => $this->record->row( get_post( $found->ID ), $actor ), 'owner_mailed' => (bool) $mailed ] );
	}
}
