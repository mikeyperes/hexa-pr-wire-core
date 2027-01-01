<?php

namespace HexaPrWire\Core\Podcasts;

use HexaPrWire\Core\Admin\PublicationPicker;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Customer\RoleLifecycle;
use HexaPrWire\Core\Support\Activity;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What an administrator decides about a podcast: yes, no, and where its releases go. The app and the admin screen both decide here. */
final class PodcastDecision {
	/**
	 * Accepts a podcast. Its owner gets a customer account when they have none; no email is sent.
	 *
	 * @param array<string,mixed> $podcast
	 * @return array<string,mixed>|string The podcast as saved, or why it was not accepted.
	 */
	public static function approve( array $podcast, int $actor ): array|string {
		if ( in_array( $podcast['state'], [ PodcastRegistry::APPROVED, PodcastRegistry::CONNECTED ], true ) ) {
			return 'This podcast was already approved.';
		}
		if ( ! get_user_by( 'email', $podcast['owner_email'] ) ) {
			$made = self::account( $podcast );
			if ( is_wp_error( $made ) ) {
				return 'The owner\'s account could not be made. ' . $made->get_error_message();
			}
			Activity::add( 'Customer account made for a podcast owner.', 'success', [ 'user_id' => $made, 'podcast' => $podcast['id'] ], 'podcasts' );
		}
		$podcast['outlets'] = $podcast['outlets'] ?: self::suggested( $podcast );

		return self::decided( $podcast, PodcastRegistry::APPROVED, $actor );
	}

	/** Refuses a podcast, or ends one that was running. Its releases and its owner's account stay. @param array<string,mixed> $podcast @return array<string,mixed> */
	public static function decline( array $podcast, int $actor, string $note = '' ): array {
		return self::decided( [ 'note' => mb_substr( sanitize_textarea_field( $note ), 0, 500 ) ] + $podcast, PodcastRegistry::DECLINED, $actor );
	}

	/**
	 * Saves which outlets the podcast's coming releases go to. Releases already here keep theirs.
	 *
	 * @param array<string,mixed> $podcast
	 * @param int[] $outlets
	 * @return array<string,mixed>|string The podcast as saved, or why it was not.
	 */
	public static function set_outlets( array $podcast, array $outlets, int $actor ): array|string {
		$outlets = array_values( array_unique( array_map( 'absint', $outlets ) ) );
		if ( array_diff( $outlets, self::outlet_ids() ) ) {
			return 'One of those outlets does not exist any more.';
		}
		Activity::add( 'Outlets of a podcast changed.', 'success', [ 'podcast' => $podcast['id'], 'outlets' => count( $outlets ), 'user_id' => $actor ], 'podcasts' );

		return PodcastRegistry::save( [ 'outlets' => $outlets ] + $podcast );
	}

	/** The outlets of the owner's newest published release that has any: the likeliest choice for a podcast that has none. @param array<string,mixed> $podcast @return int[] */
	public static function suggested( array $podcast ): array {
		$owner = get_user_by( 'email', $podcast['owner_email'] );
		$ids = $owner ? ReleaseOwner::post_ids( (int) $owner->ID ) : [];
		$found = $ids ? get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'post__in' => $ids, 'numberposts' => 1, 'fields' => 'ids', 'tax_query' => [ [ 'taxonomy' => 'publication', 'operator' => 'EXISTS' ] ] ] ) : [];
		$terms = $found ? wp_get_object_terms( $found[0], 'publication', [ 'fields' => 'ids' ] ) : [];

		return is_wp_error( $terms ) ? [] : array_values( array_intersect( self::outlet_ids(), array_map( 'intval', $terms ) ) );
	}

	/** Every outlet that can be chosen. @return int[] */
	private static function outlet_ids(): array {
		return array_map( static fn ( \WP_Term $term ): int => (int) $term->term_id, PublicationPicker::outlets() );
	}

	/** Makes the owner's customer account with a password nobody knows; they sign in to the app with a code sent to their email. @param array<string,mixed> $podcast */
	private static function account( array $podcast ): int|\WP_Error {
		$base = sanitize_user( (string) strtok( $podcast['owner_email'], '@' ), true ) ?: 'podcast';
		for ( $login = $base, $number = 2; username_exists( $login ); $number++ ) {
			$login = $base . $number;
		}
		$names = explode( ' ', $podcast['owner_name'], 2 );

		return wp_insert_user( [
			'user_login' => $login,
			'user_email' => $podcast['owner_email'],
			'user_pass' => wp_generate_password( 32, true, true ),
			'display_name' => $podcast['owner_name'],
			'first_name' => $names[0],
			'last_name' => $names[1] ?? '',
			'role' => RoleLifecycle::ROLE,
		] );
	}

	/** Writes a decision down. @param array<string,mixed> $podcast @return array<string,mixed> */
	private static function decided( array $podcast, string $state, int $actor ): array {
		Activity::add( PodcastRegistry::APPROVED === $state ? 'Podcast approved.' : 'Podcast declined.', 'success', [ 'podcast' => $podcast['id'], 'user_id' => $actor ], 'podcasts' );

		return PodcastRegistry::save( [ 'state' => $state, 'decided_at' => gmdate( 'c' ), 'decided_by' => $actor ] + $podcast );
	}
}
