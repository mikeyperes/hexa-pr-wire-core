<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Customer\ReleaseOwner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The private conversation about one release between the administrators and the person who submitted it. Messages are
 * WordPress comments with a type and a status of their own: every public list, count and feed asks for approved
 * comments, so these never appear there, and they are deleted with the release. An editorial comment is the same
 * kind of message, but only administrators ever see it.
 */
final class ReleaseConversation {
	/** Fires after a message is saved: the release, its writer, and whether it is an editorial comment. */
	public const SAID = 'hprwc_release_message';
	public const TYPE = 'hprwc_message';
	public const EDITORIAL = 'hprwc_editorial';
	public const STATUS = 'hprwc_private';
	/** The longest message, in characters. */
	public const LIMIT = 4000;

	/** Whether this person takes part: an administrator in every conversation, anyone else only about their own release. */
	public static function allows( \WP_User $user, \WP_Post $post ): bool {
		return 'post' === $post->post_type && ( user_can( $user, 'manage_options' ) || ReleaseOwner::id( $post ) === (int) $user->ID );
	}

	/** Whether this person writes and reads editorial comments. */
	public static function edits( \WP_User $user ): bool {
		return user_can( $user, 'manage_options' );
	}

	/** The kinds of message this person may see. @return string[] */
	private static function kinds( \WP_User $user ): array {
		return self::edits( $user ) ? [ self::TYPE, self::EDITORIAL ] : [ self::TYPE ];
	}

	/** How many messages a release has for this reader. */
	public static function count( int $post_id, \WP_User $reader ): int {
		return (int) get_comments( [ 'post_id' => $post_id, 'type' => self::kinds( $reader ), 'status' => self::STATUS, 'count' => true ] );
	}

	/** The messages, the oldest first, as this reader sees them. @return list<array{id:int,author:string,reviewer:bool,mine:bool,editorial:bool,text:string,created_at:string}> */
	public static function messages( \WP_Post $post, \WP_User $reader ): array {
		$owner = ReleaseOwner::id( $post );

		return array_map( static fn ( \WP_Comment $one ): array => [
			'id' => (int) $one->comment_ID,
			'author' => $one->comment_author,
			'reviewer' => (int) $one->user_id !== $owner,
			'mine' => (int) $one->user_id === (int) $reader->ID,
			'editorial' => self::EDITORIAL === $one->comment_type,
			'text' => $one->comment_content,
			'created_at' => mysql2date( 'c', $one->comment_date_gmt . '+00:00', false ),
		], array_values( get_comments( [ 'post_id' => $post->ID, 'type' => self::kinds( $reader ), 'status' => self::STATUS, 'orderby' => 'comment_ID', 'order' => 'ASC' ] ) ) );
	}

	/** Saves a message. @return string the reason it was refused, or empty when it was saved */
	public static function say( \WP_Post $post, \WP_User $writer, string $text, bool $editorial = false ): string {
		$text = trim( sanitize_textarea_field( $text ) );
		if ( ! self::allows( $writer, $post ) || ( $editorial && ! self::edits( $writer ) ) ) {
			return 'You cannot write about this release.';
		}
		if ( '' === $text || mb_strlen( $text ) > self::LIMIT ) {
			return 'Write a message of at most 4,000 characters.';
		}
		$id = wp_insert_comment( wp_slash( [
			'comment_post_ID' => $post->ID,
			'comment_type' => $editorial ? self::EDITORIAL : self::TYPE,
			'comment_approved' => self::STATUS,
			'comment_author' => $writer->display_name,
			'comment_content' => $text,
			'user_id' => (int) $writer->ID,
		] ) );
		if ( ! $id ) {
			return 'The message could not be saved.';
		}
		do_action( self::SAID, $post, $writer, $editorial );

		return '';
	}
}
