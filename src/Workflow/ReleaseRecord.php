<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Admin\ReleaseStatus;
use HexaPrWire\Core\Contracts\PublicationRepository;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Customer\ReleasePayment;
use HexaPrWire\Core\ForceSyncService;
use HexaPrWire\Core\Podcasts\OwnerApproval;
use HexaPrWire\Core\Syndication\OutletLive;
use HexaPrWire\Core\Syndication\OutletPush;
use HexaPrWire\Core\Syndication\SyncState;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One release as the approval calls give it. Every field is described in docs/approval-calls.md. */
final class ReleaseRecord {
	/** What belongs only to a release's owner and the reviewers. */
	private const PRIVATE = [ 'owner', 'submitted_by', 'submitted_at', 'paid', 'payment', 'review_note', 'messages', 'site_status', 'podcast', 'owner_approved_at', 'owner_approval_missing', 'owner_step' ];

	/** Takes the list of outlets. */
	public function __construct( private PublicationRepository $publications ) {}

	/** A release as a row of a list. @return array<string,mixed> */
	public function row( \WP_Post $post, \WP_User $reader ): array {
		$owner = get_userdata( ReleaseOwner::id( $post ) );
		// Eight old releases name a submitter whose account is gone; then the release's author stands in.
		$submitter = get_userdata( (int) get_post_meta( $post->ID, 'submitted_by', true ) ) ?: get_userdata( (int) $post->post_author );
		$live = OutletLive::of( $post );
		// WordPress leaves the UTC date of a release that was never published at zero; its local date is real.
		$dated = str_starts_with( $post->post_date_gmt, '0000' ) ? get_gmt_from_date( $post->post_date ) : $post->post_date_gmt;
		$published = 'publish' === $post->post_status ? $dated : ( $live[0]['date'] ?? '' );

		return [
			'id' => (int) $post->ID,
			'title' => html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'status' => $live ? 'publish' : $post->post_status,
			'site_status' => $post->post_status,
			'live_on' => $live,
			'owner' => $owner ? [ 'id' => (int) $owner->ID, 'name' => $owner->display_name ] : null,
			'submitted_by' => $submitter ? $submitter->display_name : '',
			'submitted_at' => $this->time( $this->submitted( $post, $dated ) ),
			'author' => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
			'categories' => $this->terms( $post, 'category' ),
			'paid' => ReleasePayment::amount( (int) $post->ID ),
			'created_at' => $this->time( $dated ),
			'published_at' => '' !== $published ? $this->time( $published ) : '',
			'updated_at' => $this->time( $post->post_modified_gmt ),
			'excerpt' => wp_trim_words( wp_strip_all_tags( $post->post_content ), 40 ),
			'image' => (string) get_the_post_thumbnail_url( $post, 'medium_large' ),
			'url' => 'publish' === $post->post_status ? (string) get_permalink( $post ) : ( $live[0]['url'] ?? '' ),
			'release_date' => (string) get_post_meta( $post->ID, 'press_release_date', true ),
			'location' => (string) get_post_meta( $post->ID, 'press_release_location', true ),
			'review_note' => (string) get_post_meta( $post->ID, ReleaseApprovalApi::NOTE_META, true ),
			'messages' => ReleaseConversation::count( (int) $post->ID, $reader ),
			'podcast' => (string) ( OwnerApproval::podcast( (int) $post->ID )['name'] ?? '' ),
			'owner_approved_at' => OwnerApproval::at( (int) $post->ID ),
			'owner_approval_missing' => OwnerApproval::missing( $post ),
			'owner_step' => OwnerApproval::step( $post, $reader ),
		];
	}

	/** A release with everything about it. @return array<string,mixed> */
	public function full( \WP_Post $post, \WP_User $reader ): array {
		// The emails are sent by administrators, so only they read whom each one went to.
		$emails = user_can( $reader, 'manage_options' ) ? [ 'emails' => ReleaseEmailLog::of( (int) $post->ID ) ] : [];

		return $this->row( $post, $reader ) + $this->text( $post ) + [ 'payment' => ReleasePayment::details( (int) $post->ID ), 'can_trash' => ReleaseRemoval::allowed( $post, $reader ) ] + $emails;
	}

	/** A published release for anyone, as a row or with its text. @return array<string,mixed> */
	public function public( \WP_Post $post, bool $full ): array {
		$row = array_diff_key( $this->row( $post, new \WP_User() ), array_flip( self::PRIVATE ) );

		return $full ? $row + $this->text( $post ) : $row;
	}

	/** What only a release's own page shows. @return array<string,mixed> */
	private function text( \WP_Post $post ): array {
		return [
			'tags' => $this->terms( $post, 'post_tag' ),
			'words' => ReleaseStatus::stats( $post->post_content, '' )['words'],
			'outlets' => $this->outlets( $post ),
			'contacts' => $this->contacts( (int) $post->ID ),
			'links' => ArticleLinks::of( $post->post_content ),
			'content_html' => wp_kses_post( (string) apply_filters( 'the_content', $post->post_content ) ),
		];
	}

	/**
	 * The outlets a release is set to go to, each with its logo, its live address and how it stands there.
	 *
	 * @return list<array{id:int,name:string,logo:string,url:string,state:string,label:string,detail:string,sending:bool}>
	 */
	public function outlets( \WP_Post $post ): array {
		$live = array_column( OutletLive::of( $post ), 'url', 'outlet' );
		$stored = get_post_meta( $post->ID, ForceSyncService::RESULT_META, true );
		$rows = [];
		foreach ( $this->publications->for_release( (int) $post->ID ) as $outlet ) {
			$name = html_entity_decode( (string) $outlet['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$published = 'publish' === $post->post_status;
			$state = isset( $live[ $name ] ) ? SyncState::state( 'live', 'Live', '' )
				: SyncState::of( $published ? ( is_array( $stored ) ? ( $stored[ $outlet['id'] ] ?? null ) : null ) : [ 'error_code' => 'post_not_published' ] );
			$rows[] = [
				'id' => (int) $outlet['id'],
				'name' => $name,
				'logo' => (string) ( get_the_post_thumbnail_url( (int) $outlet['id'], 'medium' ) ?: wp_get_attachment_image_url( (int) $outlet['icon_id'], 'medium' ) ),
				'url' => $live[ $name ] ?? ( $published && '' !== (string) $outlet['prefix'] ? trailingslashit( (string) $outlet['prefix'] ) . $post->post_name . '/' : '' ),
				'sending' => $published && OutletPush::sending( (int) $post->ID, (int) $outlet['id'] ),
			] + $state;
		}

		return $rows;
	}

	/** The release's own contact rows: a name and its web, email or phone address, as its public page shows them. @return list<array{name:string,url:string}> */
	private function contacts( int $post_id ): array {
		$rows = [];
		$count = min( 50, absint( get_post_meta( $post_id, 'contact_information', true ) ) );
		for ( $index = 0; $index < $count; $index++ ) {
			$row = [];
			foreach ( [ 'name', 'url' ] as $part ) {
				$row[ $part ] = trim( wp_strip_all_tags( (string) get_post_meta( $post_id, "contact_information_{$index}_{$part}", true ) ) );
			}
			if ( '' !== $row['name'] . $row['url'] ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/** When a release was first handed in, in UTC: publishing can move its date, its first saved version keeps the real one. */
	private function submitted( \WP_Post $post, string $dated ): string {
		global $wpdb;
		$first = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(post_date_gmt) FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision' AND post_date_gmt > '1971-01-01'", $post->ID ) );

		return '' !== $first && $first < $dated ? $first : $dated;
	}

	/** The names of a release's terms of one kind. @return string[] */
	private function terms( \WP_Post $post, string $taxonomy ): array {
		$names = wp_get_object_terms( $post->ID, $taxonomy, [ 'fields' => 'names' ] );

		return is_wp_error( $names ) ? [] : array_map( static fn ( string $name ): string => html_entity_decode( $name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $names );
	}

	/** A stored UTC date as a full time. */
	private function time( string $gmt ): string {
		return gmdate( 'c', (int) strtotime( $gmt . ' UTC' ) );
	}
}
