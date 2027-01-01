<?php

namespace HexaPrWire\Core\Podcasts;

use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Customer\RoleLifecycle;
use HexaPrWire\Core\Workflow\ReleaseApprovalApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A podcast release is approved twice: first by the podcast's owner, then by Hexa PR Wire, which publishes it. */
final class OwnerApproval {
	/** When the owner said yes, in UTC. */
	public const META = 'hprwc_owner_approved_at';
	/** An action with the release, run when its owner says yes. */
	public const GIVEN = 'hprwc_owner_approved';

	/** The podcast an automatic release belongs to, or null. @return array<string,mixed>|null */
	public static function podcast( int $post_id ): ?array {
		return PodcastRegistry::of_reference( (string) get_post_meta( $post_id, ReleaseApprovalApi::SOURCE_META, true ) );
	}

	/** Whether the owner still has to say yes: a podcast release that belongs to a customer, not to an administrator. */
	public static function missing( \WP_Post $post ): bool {
		$owner = get_userdata( ReleaseOwner::id( $post ) );

		return '' === self::at( (int) $post->ID ) && $owner && in_array( RoleLifecycle::ROLE, (array) $owner->roles, true ) && null !== self::podcast( (int) $post->ID );
	}

	/** What this reader's yes means for a release: `confirm` (the owner's own, first one), `done` (already given), or empty for an ordinary one. */
	public static function step( \WP_Post $post, \WP_User $reader ): string {
		if ( user_can( $reader, 'manage_options' ) || null === self::podcast( (int) $post->ID ) ) {
			return '';
		}

		return self::missing( $post ) ? 'confirm' : ( '' !== self::at( (int) $post->ID ) ? 'done' : '' );
	}

	/** When the owner said yes, or empty. */
	public static function at( int $post_id ): string {
		return (string) get_post_meta( $post_id, self::META, true );
	}

	/** Writes the owner's yes down and lets the reviewers be told. */
	public static function give( \WP_Post $post ): void {
		update_post_meta( $post->ID, self::META, gmdate( 'c' ) );
		do_action( self::GIVEN, $post );
	}
}
