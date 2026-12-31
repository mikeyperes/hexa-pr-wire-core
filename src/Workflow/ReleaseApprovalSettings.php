<?php

namespace HexaPrWire\Core\Workflow;

use Hexa\PluginCore\CredentialVault\CredentialStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The saved choices of the press release feed and approval calls: the switch, the private key and where notices go. */
final class ReleaseApprovalSettings {
	public const ENABLED = 'hprwc_approval_api_enabled';
	public const NOTICE_URL = 'hprwc_approval_notice_url';
	private const SLUG = 'hexa-pr-wire-core';
	private const KEY_NAME = 'approval_api_key';

	/** Whether the feed and the approval calls answer at all. They ship off. */
	public static function enabled(): bool {
		return (bool) get_option( self::ENABLED, false );
	}

	/** Switches them on or off and makes a key the first time they are switched on. */
	public static function set_enabled( bool $enabled ): void {
		update_option( self::ENABLED, $enabled, false );
		if ( $enabled && '' === self::key() ) {
			self::new_key();
		}
	}

	/** The private key a caller must send, or empty when none was made yet. */
	public static function key(): string {
		return class_exists( CredentialStore::class ) ? trim( (string) ( new CredentialStore() )->get( self::SLUG, self::KEY_NAME ) ) : '';
	}

	/** The key with all but its last four characters hidden, for the settings screen. */
	public static function masked_key(): string {
		return '' === self::key() ? '' : ( new CredentialStore() )->get_masked( self::SLUG, self::KEY_NAME );
	}

	/** Makes a new key, which ends the old one, and returns it so it can be shown once. */
	public static function new_key(): string {
		$key = wp_generate_password( 48, false, false );
		( new CredentialStore() )->store( self::SLUG, self::KEY_NAME, $key );

		return $key;
	}

	/** Where a notice is sent when a release starts waiting for review; empty sends none. */
	public static function notice_url(): string {
		return trim( (string) get_option( self::NOTICE_URL, '' ) );
	}

	/**
	 * Saves where notices go. Only an https address is taken.
	 *
	 * @return string The reason for a refusal, or empty when saved.
	 */
	public static function save_notice_url( string $url ): string {
		$url = trim( $url );
		if ( '' !== $url && ( ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
			return 'The notice address must be a full https address.';
		}
		update_option( self::NOTICE_URL, esc_url_raw( $url ), false );

		return '';
	}

	/** The address of the list of releases on this site. */
	public static function feed_url(): string {
		return rest_url( 'hprwc/v1/approvals/releases' );
	}
}
