<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Contracts\PublicationRepository;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Syndication\OutletLive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The words of every release, for the app server's search. The server keeps them in an index of its own and asks for
 * the found releases again as the person who searches, so what it shows is always decided here.
 */
final class ReleaseSearchApi extends ApprovalRoutes {
	/** Takes the list of outlets. */
	public function __construct( private PublicationRepository $publications ) {}

	/** One address: the releases by ID, a part at a time. */
	protected function addresses(): array {
		return [ [ '/search', 'GET', 'documents' ] ];
	}

	/** The releases after an ID, or only those changed since a time; `next` is the ID to go on from, 0 at the end. */
	public function documents( \WP_REST_Request $request ): \WP_REST_Response {
		$after = absint( $request->get_param( 'after' ) );
		$size = min( 200, max( 1, absint( $request->get_param( 'per_page' ) ) ?: 100 ) );
		$since = absint( $request->get_param( 'changed_since' ) );
		// WordPress has no "ID above" of its own, and paging by number would skip a release when one is deleted meanwhile.
		$above = static fn ( string $where ): string => $where . $GLOBALS['wpdb']->prepare( " AND {$GLOBALS['wpdb']->posts}.ID > %d", $after );
		add_filter( 'posts_where', $above );
		$query = new \WP_Query( [
			'post_type' => 'post',
			'post_status' => self::STATUSES,
			'posts_per_page' => $size,
			'orderby' => 'ID',
			'order' => 'ASC',
			'no_found_rows' => true,
			'ignore_sticky_posts' => true,
		] + ( $since > 0 ? [ 'date_query' => [ [ 'column' => 'post_modified_gmt', 'after' => gmdate( 'Y-m-d H:i:s', $since ), 'inclusive' => true ] ] ] : [] ) );
		remove_filter( 'posts_where', $above );
		$posts = $query->posts;

		return $this->success( [
			'documents' => array_map( $this->document( ... ), $posts ),
			'next' => count( $posts ) === $size ? (int) end( $posts )->ID : 0,
		] );
	}

	/** One release's words and what it can be filtered by. No address, payment, note or message is in it. @return array<string,mixed> */
	private function document( \WP_Post $post ): array {
		$live = OutletLive::of( $post );
		$dated = str_starts_with( $post->post_date_gmt, '0000' ) ? get_gmt_from_date( $post->post_date ) : $post->post_date_gmt;
		$published = 'publish' === $post->post_status ? $dated : ( $live[0]['date'] ?? '' );
		$submitter = get_userdata( (int) get_post_meta( $post->ID, 'submitted_by', true ) ) ?: get_userdata( (int) $post->post_author );
		$text = $this->plain( wp_strip_all_tags( strip_shortcodes( str_replace( '<', ' <', $post->post_content ) ) ) );

		return [
			'id' => (int) $post->ID,
			'owner' => ReleaseOwner::id( $post ),
			'public' => 'publish' === $post->post_status && '' === $post->post_password,
			'status' => $live ? 'publish' : $post->post_status,
			'title' => $this->plain( wp_strip_all_tags( get_the_title( $post ) ) ),
			'text' => trim( (string) preg_replace( [ '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '/\s+/u' ], ' ', $text ) ),
			'author' => (string) get_the_author_meta( 'display_name', (int) $post->post_author ),
			'submitted_by' => $submitter ? $submitter->display_name : '',
			'location' => (string) get_post_meta( $post->ID, 'press_release_location', true ),
			'categories' => array_map( $this->plain( ... ), wp_get_post_terms( $post->ID, 'category', [ 'fields' => 'names' ] ) ),
			'tags' => array_map( $this->plain( ... ), wp_get_post_terms( $post->ID, 'post_tag', [ 'fields' => 'names' ] ) ),
			'outlets' => array_map( fn ( array $outlet ): string => $this->plain( (string) $outlet['title'] ), $this->publications->for_release( (int) $post->ID ) ),
			'created_at' => (int) strtotime( $dated . ' UTC' ),
			'published_at' => '' !== $published ? (int) strtotime( $published . ' UTC' ) : 0,
			'changed_at' => (int) strtotime( $post->post_modified_gmt . ' UTC' ),
		];
	}

	/** Text with its written-out signs as the letters they stand for. */
	private function plain( string $text ): string {
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}
