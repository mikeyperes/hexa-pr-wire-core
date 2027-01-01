<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Support\Activity;
use HexaPrWire\Core\Syndication\OutletLive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Moves an unpublished release to the WordPress trash, where it can be restored until the site empties it. */
final class ReleaseRemoval {
	/** The states a release can be removed in. Removing a published one would also take it off every outlet, so that stays in the editor. */
	private const REMOVABLE = [ 'draft', 'pending' ];

	/** Whether this person may move this release to the trash: by the site's own right to delete it, and only while it is public nowhere. */
	public static function allowed( \WP_Post $post, \WP_User $actor ): bool {
		return in_array( $post->post_status, self::REMOVABLE, true ) && [] === OutletLive::of( $post ) && user_can( $actor, 'delete_post', $post->ID );
	}

	/** Moves it there as this person and writes it down; false when WordPress did not do it. */
	public static function trash( \WP_Post $post, \WP_User $actor ): bool {
		$was = $post->post_status;
		wp_set_current_user( (int) $actor->ID );
		wp_trash_post( $post->ID );
		clean_post_cache( $post->ID );
		if ( 'trash' !== get_post_status( $post->ID ) ) {
			return false;
		}
		Activity::add( 'Release moved to the trash through the approval calls.', 'success', [ 'post_id' => $post->ID, 'user_id' => (int) $actor->ID, 'was' => $was ], 'approvals' );

		return true;
	}
}
