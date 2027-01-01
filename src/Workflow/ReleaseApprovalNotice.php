<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Podcasts\OwnerApproval;
use HexaPrWire\Core\Podcasts\PodcastRegistry;
use HexaPrWire\Core\Support\Activity;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Tells the saved notice address, with a signature, the moment a release starts waiting for review or gets a message. */
final class ReleaseApprovalNotice implements Module {
	public const SIGNATURE_HEADER = 'X-Hexa-Signature';
	public const TIME_HEADER = 'X-Hexa-Timestamp';

	/** @var array<int,true> Releases that started waiting in this request. */
	private array $waiting = [];

	/** @var list<array{0:\WP_Post,1:\WP_User,2:bool}> Messages of this request: the release, its writer, whether editorial. */
	private array $said = [];

	/** @var list<array<string,mixed>> Podcasts that asked to join in this request. */
	private array $podcasts = [];

	/** Watches status changes and sends after the request's saves are finished. */
	public function register(): void {
		add_action( 'transition_post_status', [ $this, 'remember' ], 20, 3 );
		add_action( ReleaseConversation::SAID, [ $this, 'heard' ], 10, 3 );
		add_action( OwnerApproval::GIVEN, [ $this, 'owner_approved' ] );
		add_action( PodcastRegistry::ASKED, [ $this, 'podcast_asked' ] );
		add_action( 'shutdown', [ $this, 'send' ] );
	}

	/** Remembers a release that just started waiting. */
	public function remember( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( 'post' === $post->post_type && 'pending' === $new_status && 'pending' !== $old_status ) {
			$this->waiting[ (int) $post->ID ] = true;
		}
	}

	/** Remembers a release whose podcast owner just said yes: it now waits for the reviewers. */
	public function owner_approved( \WP_Post $post ): void {
		$this->waiting[ (int) $post->ID ] = true;
	}

	/** Remembers a podcast that asked to join. @param array<string,mixed> $podcast */
	public function podcast_asked( array $podcast ): void {
		$this->podcasts[] = $podcast;
	}

	/** Remembers a new message. */
	public function heard( \WP_Post $post, \WP_User $writer, bool $editorial = false ): void {
		$this->said[] = [ $post, $writer, $editorial ];
	}

	/**
	 * The accounts that review everyone's releases, so the receiver knows whom to tell. They leave the site only in
	 * the signed notice to the saved https address.
	 *
	 * @return list<string>
	 */
	private function reviewer_emails(): array {
		$emails = array_map( 'strtolower', get_users( [ 'role' => 'administrator', 'fields' => 'user_email', 'number' => 100 ] ) );

		return array_values( array_unique( array_filter( $emails ) ) );
	}

	/** Sends one notice per release that is still waiting and one per message. A failure is logged and never breaks the save. */
	public function send(): void {
		$url = ReleaseApprovalSettings::notice_url();
		$key = ReleaseApprovalSettings::key();
		[ $ids, $said, $podcasts ] = [ array_keys( $this->waiting ), $this->said, $this->podcasts ];
		[ $this->waiting, $this->said, $this->podcasts ] = [ [], [], [] ];
		if ( ! ReleaseApprovalSettings::enabled() || '' === $url || '' === $key ) {
			return;
		}
		foreach ( $ids as $id ) {
			clean_post_cache( $id );
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || 'pending' !== $post->post_status ) {
				continue;
			}
			$owner = get_userdata( ReleaseOwner::id( $post ) );
			$owner_email = $owner ? strtolower( $owner->user_email ) : '';
			// A podcast release concerns one side at a time: its owner until they say yes, then the reviewers.
			$owner_first = '' !== $owner_email && OwnerApproval::missing( $post );
			$this->deliver( $url, $key, $id, 'Waiting-release', [
				'event' => 'release.pending',
				'release_id' => $id,
				'title' => wp_strip_all_tags( get_the_title( $post ) ),
				'owner_email' => '' === OwnerApproval::at( $id ) ? $owner_email : '',
				'reviewer_emails' => $owner_first ? [] : $this->reviewer_emails(),
				'site' => home_url( '/' ),
			] );
		}
		foreach ( $podcasts as $podcast ) {
			$this->deliver( $url, $key, 0, 'Podcast-request', [
				'event' => 'podcast.waiting',
				'podcast_id' => $podcast['id'],
				'title' => $podcast['name'],
				'reviewer_emails' => $this->reviewer_emails(),
				'site' => home_url( '/' ),
			] );
		}
		foreach ( $said as [ $post, $writer, $editorial ] ) {
			$owner = get_userdata( ReleaseOwner::id( $post ) );
			$owner_email = $owner ? strtolower( $owner->user_email ) : '';
			$from = strtolower( $writer->user_email );
			// A reviewer's message goes to the submitter; the submitter's and every editorial one go to the reviewers. Nobody is told of their own.
			$to = $editorial || $from === $owner_email ? $this->reviewer_emails() : [ $owner_email ];
			$to = array_values( array_diff( array_filter( $to ), [ $from ] ) );
			if ( $to ) {
				$this->deliver( $url, $key, (int) $post->ID, 'Message', [
					'event' => 'release.message',
					'release_id' => (int) $post->ID,
					'title' => wp_strip_all_tags( get_the_title( $post ) ),
					'from' => $writer->display_name,
					'editorial' => $editorial,
					'recipient_emails' => $to,
					'site' => home_url( '/' ),
				] );
			}
		}
	}

	/** Signs one notice, sends it and logs how it went. @param array<string,mixed> $notice */
	private function deliver( string $url, string $key, int $id, string $what, array $notice ): void {
		$body = (string) wp_json_encode( $notice );
		$time = (string) time();
		$answer = wp_remote_post( $url, [
			'timeout' => 8,
			'headers' => [
				'Content-Type' => 'application/json',
				self::TIME_HEADER => $time,
				// The receiver recomputes this from the time and the exact body, so neither can be changed or replayed later.
				self::SIGNATURE_HEADER => hash_hmac( 'sha256', $time . '.' . $body, $key ),
			],
			'body' => $body,
		] );
		$code = is_wp_error( $answer ) ? 0 : (int) wp_remote_retrieve_response_code( $answer );
		$sent = $code >= 200 && $code < 300;
		Activity::add( $what . ' notice ' . ( $sent ? 'sent.' : 'failed.' ), $sent ? 'success' : 'error', [ 'post_id' => $id, 'status' => $code, 'error' => is_wp_error( $answer ) ? $answer->get_error_message() : '' ], 'approvals' );
	}
}
