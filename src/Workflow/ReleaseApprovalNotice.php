<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Support\Activity;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Tells the saved notice address, with a signature, the moment a release starts waiting for review. */
final class ReleaseApprovalNotice implements Module {
	public const SIGNATURE_HEADER = 'X-Hexa-Signature';
	public const TIME_HEADER = 'X-Hexa-Timestamp';

	/** @var array<int,true> Releases that started waiting in this request. */
	private array $waiting = [];

	/** Watches status changes and sends after the request's saves are finished. */
	public function register(): void {
		add_action( 'transition_post_status', [ $this, 'remember' ], 20, 3 );
		add_action( 'shutdown', [ $this, 'send' ] );
	}

	/** Remembers a release that just started waiting. */
	public function remember( string $new_status, string $old_status, \WP_Post $post ): void {
		if ( 'post' === $post->post_type && 'pending' === $new_status && 'pending' !== $old_status ) {
			$this->waiting[ (int) $post->ID ] = true;
		}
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

	/** Sends one notice per release that is still waiting. A failure is logged and never breaks the save. */
	public function send(): void {
		$url = ReleaseApprovalSettings::notice_url();
		$key = ReleaseApprovalSettings::key();
		$ids = array_keys( $this->waiting );
		$this->waiting = [];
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
			$body = (string) wp_json_encode( [
				'event' => 'release.pending',
				'release_id' => $id,
				'title' => wp_strip_all_tags( get_the_title( $post ) ),
				'owner_email' => $owner ? strtolower( $owner->user_email ) : '',
				'reviewer_emails' => $this->reviewer_emails(),
				'site' => home_url( '/' ),
			] );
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
			Activity::add( 'Waiting-release notice ' . ( $sent ? 'sent.' : 'failed.' ), $sent ? 'success' : 'error', [ 'post_id' => $id, 'status' => $code, 'error' => is_wp_error( $answer ) ? $answer->get_error_message() : '' ], 'approvals' );
		}
	}
}
