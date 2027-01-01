<?php

namespace HexaPrWire\Core\Podcasts;

use Hexa\PluginCore\CredentialVault\CredentialStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The podcasts that send their press releases here: each one's site, owner, state and the outlets its releases go to.
 * One setting holds them all, named by the podcast site's own address, so one site is one podcast.
 */
final class PodcastRegistry {
	public const OPTION = 'hprwc_podcasts';
	private const SLUG = 'hexa-pr-wire-core';

	/** Asked to join; an administrator has not answered yet. */
	public const WAITING = 'waiting';
	/** Accepted; the release writer has not taken it over yet. */
	public const APPROVED = 'approved';
	/** Its new episodes become press releases. */
	public const CONNECTED = 'connected';
	/** Refused by an administrator. */
	public const DECLINED = 'declined';

	/** An action with the podcast, run when a new one asks to join. */
	public const ASKED = 'hprwc_podcast_asked';

	/** Every field a podcast has, with its empty value. */
	private const EMPTY = [
		'id' => '', 'name' => '', 'site' => '', 'feed_url' => '', 'owner_name' => '', 'owner_email' => '', 'state' => self::WAITING,
		'outlets' => [], 'writer_key' => '', 'notice_url' => '', 'note' => '', 'requested_at' => '', 'decided_at' => '', 'decided_by' => 0,
	];

	/** Every podcast, the newest request first. @return list<array<string,mixed>> */
	public static function all(): array {
		$rows = array_values( array_map( [ self::class, 'shaped' ], array_filter( (array) get_option( self::OPTION, [] ), 'is_array' ) ) );
		usort( $rows, static fn ( array $a, array $b ): int => strcmp( $b['requested_at'], $a['requested_at'] ) );

		return $rows;
	}

	/** One podcast, or null. @return array<string,mixed>|null */
	public static function find( string $id ): ?array {
		$row = ( (array) get_option( self::OPTION, [] ) )[ $id ] ?? null;

		return is_array( $row ) ? self::shaped( $row ) : null;
	}

	/** The podcast an automatic release came from: its reference is "podcast:<the writer's name for it>:<episode>". @return array<string,mixed>|null */
	public static function of_reference( string $reference ): ?array {
		if ( 1 !== preg_match( '/\Apodcast:([a-z0-9-]+):/', $reference, $found ) ) {
			return null;
		}
		foreach ( self::all() as $row ) {
			if ( $row['writer_key'] === $found[1] ) {
				return $row;
			}
		}

		return null;
	}

	/** The ID of the podcast at one site: its host name with dashes for dots. */
	public static function id_of( string $site ): string {
		return sanitize_title( str_replace( '.', '-', strtolower( (string) wp_parse_url( $site, PHP_URL_HOST ) ) ) );
	}

	/** Whether this account owns a podcast that was accepted. */
	public static function owned_by( \WP_User $user ): bool {
		foreach ( self::all() as $row ) {
			if ( in_array( $row['state'], [ self::APPROVED, self::CONNECTED ], true ) && strtolower( $user->user_email ) === $row['owner_email'] ) {
				return true;
			}
		}

		return false;
	}

	/** The key that opens a podcast's private press feed. It is kept apart from the list, encrypted. */
	public static function feed_key( string $id ): string {
		return (string) ( new CredentialStore() )->get( self::SLUG, 'podcast_feed_' . $id );
	}

	/** Saves that key. */
	public static function save_feed_key( string $id, string $key ): void {
		( new CredentialStore() )->store( self::SLUG, 'podcast_feed_' . $id, $key );
	}

	/** Saves one podcast and gives it back as saved. @param array<string,mixed> $row @return array<string,mixed> */
	public static function save( array $row ): array {
		$row = self::shaped( $row );
		$rows = self::fresh();
		$rows[ $row['id'] ] = $row;
		update_option( self::OPTION, $rows, false );

		return $row;
	}

	/** Removes one podcast and its feed key. Its releases and its owner's account stay. */
	public static function remove( string $id ): void {
		$rows = self::fresh();
		unset( $rows[ $id ] );
		( new CredentialStore() )->delete( self::SLUG, 'podcast_feed_' . $id );
		update_option( self::OPTION, $rows, false );
	}

	/**
	 * The list as it is in the database right before a change.
	 *
	 * Summary: reads the saved podcasts again before one of them is changed.
	 * Issue: two requests at the same time each wrote the list they had read at their start, so the later one brought
	 *   back a removed podcast or undid a decision.
	 * Solution: the remembered copy is dropped first, so only the changed podcast differs from what is saved.
	 * Test: podcasts-wp.php, "a change made meanwhile by another request is kept".
	 *
	 * @return array<string,mixed>
	 */
	private static function fresh(): array {
		wp_cache_delete( self::OPTION, 'options' );

		return (array) get_option( self::OPTION, [] );
	}

	/** One podcast with exactly the known fields; an outlet that no longer exists is left out. @param array<string,mixed> $row @return array<string,mixed> */
	private static function shaped( array $row ): array {
		$row = array_intersect_key( $row, self::EMPTY ) + self::EMPTY;
		$row['outlets'] = array_values( array_filter( array_unique( array_map( 'absint', (array) $row['outlets'] ) ), static fn ( int $id ): bool => (bool) term_exists( $id, 'publication' ) ) );

		return $row;
	}
}
