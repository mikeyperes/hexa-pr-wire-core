<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Contracts\CustomerPolicyRepository;
use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Contracts\Mailer;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Support\Activity;

/**
 * Alerts about every customer submission: a release entering review, or a
 * release a customer published directly. Each recipient gets their own copy of
 * the whole release; only administrators' copies carry the login link.
 */
final class SubmissionNotifications implements Module {
	private const LABELS = [
		'pending' => 'Pending-review',
		'published' => 'Customer-published',
	];
	private const LIVE = [ 'publish', 'future' ];

	/** @var array<int,string> Alerts waiting for the request to finish saving, by release ID. */
	private array $queued = [];

	/** Takes the settings, mail, customer rules, email builder and login link. */
	public function __construct(
		private NotificationSettings $settings,
		private Mailer $mailer,
		private CustomerPolicyRepository $policies,
		private SubmissionEmail $email,
		private ReleaseLoginLink $login_link
	) {}

	/** Watches status changes and sends once the request has finished saving. */
	public function register(): void {
		add_action( 'transition_post_status', [ $this, 'queue' ], 20, 3 );
		add_action( 'shutdown', [ $this, 'send_queued' ] );
	}

	/**
	 * Summary: remembers which alert a status change calls for, to send after the save.
	 * Issue: the status changes before the release's fields, photo and outlets are saved, so an
	 * alert built here could not hold the whole release.
	 * Solution: queue by release ID and send on shutdown, after every save route (editor, REST,
	 * orders) has finished; several saves in one request still give one alert.
	 */
	public function queue( string $new_status, string $old_status, \WP_Post $post ): void {
		$kind = $this->submission_kind( $new_status, $old_status, $post );
		if ( null !== $kind ) {
			$this->queued[ $post->ID ] = $kind;
		}
	}

	/** Sends the queued alerts; a failure is logged and never breaks the request. */
	public function send_queued(): void {
		$queued = $this->queued;
		$this->queued = [];
		foreach ( $queued as $post_id => $kind ) {
			try {
				$this->send( (int) $post_id, $kind );
			} catch ( \Throwable $error ) {
				$this->log( $kind, false, (int) $post_id, $error->getMessage() );
			}
		}
	}

	/** Reads the release fresh and, if it is still in the alerting status, sends one copy to each recipient. */
	private function send( int $post_id, string $kind ): void {
		clean_post_cache( $post_id );
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_status, 'pending' === $kind ? [ 'pending' ] : self::LIVE, true ) ) {
			return;
		}
		$marker = '_hprwc_' . $kind . '_notice_' . md5( $post->post_modified_gmt . '|' . $post->post_status );
		if ( get_post_meta( $post->ID, $marker, true ) ) {
			return;
		}
		$config = $this->settings->all();
		$subject = $this->settings->interpolate( (string) $config[ $kind . '_subject' ], $post );
		$intro = nl2br( esc_html( $this->settings->interpolate( (string) $config[ $kind . '_message' ], $post ) ) );
		$status = 'pending' === $kind ? 'Waiting for review' : ( 'future' === $post->post_status ? 'Scheduled by customer' : 'Published by customer' );

		// A customer-published release also goes to that customer's own account email.
		$author = 'published' === $kind ? get_userdata( ReleaseOwner::id( $post ) ) : false;
		$customer = $author instanceof \WP_User && is_email( $author->user_email ) ? strtolower( $author->user_email ) : '';
		$recipients = array_map( 'strtolower', $this->settings->admin_emails() );
		if ( '' !== $customer ) {
			$recipients[] = $customer;
		}

		$sent = [];
		foreach ( array_unique( $recipients ) as $recipient ) {
			$account = get_user_by( 'email', $recipient );
			$is_customer = $recipient === $customer || ( $account && $this->policies->is_customer( $account->ID ) );
			$sent[] = $this->mailer->send( [ $recipient ], $subject, $this->body( $post, $intro, $status, $is_customer ), [], false );
		}

		$all_sent = [] !== $sent && ! in_array( false, $sent, true );
		if ( $all_sent ) {
			update_post_meta( $post->ID, $marker, gmdate( 'c' ) );
		}
		$this->log( $kind, $all_sent, $post->ID );
	}

	/** One recipient's copy. A login link never goes to the release's customer or to any customer account. */
	private function body( \WP_Post $post, string $intro, string $status, bool $is_customer ): string {
		if ( $is_customer ) {
			return $this->email->render( $post, $intro, $status, (string) get_permalink( $post ), 'View the release' );
		}
		$link = $this->login_link->issue( $post->ID );
		if ( ! $link ) {
			return $this->email->render( $post, $intro, $status, ReleaseLoginLink::edit_url( $post->ID ), 'Open the release' );
		}
		// Times shown to people are EST, a fixed UTC-05:00.
		$note = 'This button signs you in. It works until ' . gmdate( 'Y-m-d H:i:s', $link['expires'] - 5 * HOUR_IN_SECONDS ) . ' EST.';
		return $this->email->render( $post, $intro, $status, $link['url'], 'Log in and open the release', $note );
	}

	/** Records the outcome of one alert in the activity log. */
	private function log( string $kind, bool $sent, int $post_id, string $error = '' ): void {
		Activity::add( self::LABELS[ $kind ] . ' notification ' . ( $sent ? 'sent.' : 'failed.' . ( '' !== $error ? ' ' . $error : '' ) ), $sent ? 'success' : 'error', [ 'post_id' => $post_id ], 'notifications' );
	}

	/** The notification a status change calls for, or null when none is due. */
	private function submission_kind( string $new_status, string $old_status, \WP_Post $post ): ?string {
		if ( 'post' !== $post->post_type || $new_status === $old_status ) {
			return null;
		}
		if ( 'pending' === $new_status ) {
			return 'pending';
		}
		if ( in_array( $new_status, self::LIVE, true ) && ! in_array( $old_status, self::LIVE, true ) && $this->policies->is_customer( get_current_user_id() ) ) {
			return 'published';
		}
		return null;
	}
}
