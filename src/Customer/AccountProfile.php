<?php

namespace HexaPrWire\Core\Customer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An account's own profile as it stands on this site: name, title, biography, picture and public links. It never
 * holds the email address, a phone number or a link that is one (WhatsApp, Telegram).
 */
final class AccountProfile {
	/** The links given, each by the name its account field carries after "urls_". */
	public const LINKS = [ 'website', 'x', 'facebook', 'instagram', 'linkedin', 'youtube', 'tiktok' ];

	/**
	 * The profile of one account; a part the account does not have is an empty text.
	 *
	 * @return array{name:string,first_name:string,last_name:string,title:string,bio:string,photo:string,links:array<string,string>}
	 */
	public function of( \WP_User $user ): array {
		$links = [];
		foreach ( self::LINKS as $kind ) {
			$address = $this->text( $user, 'urls_' . $kind );
			// The website also has WordPress's own field, which older accounts filled in instead.
			$address = esc_url_raw( '' === $address && 'website' === $kind ? $user->user_url : $address, [ 'https', 'http' ] );
			if ( '' !== $address ) {
				$links[ $kind ] = $address;
			}
		}

		return [
			'name' => wp_strip_all_tags( $user->display_name ),
			'first_name' => $this->text( $user, 'first_name' ),
			'last_name' => $this->text( $user, 'last_name' ),
			'title' => $this->text( $user, 'subtitle' ),
			'bio' => trim( wp_strip_all_tags( (string) $user->description ) ),
			'photo' => $this->photo( $user ),
			'links' => $links,
		];
	}

	/** One text field of the account, without markup; a field that holds anything else counts as empty. */
	private function text( \WP_User $user, string $field ): string {
		$value = get_user_meta( $user->ID, $field, true );

		return is_string( $value ) ? trim( wp_strip_all_tags( $value ) ) : '';
	}

	/** The picture kept on this site, or nothing: the gray stand-in an outside service draws is no picture of anyone. */
	private function photo( \WP_User $user ): string {
		$address = (string) get_avatar_url( $user->ID, [ 'size' => 512 ] );

		return wp_parse_url( $address, PHP_URL_HOST ) === wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ? set_url_scheme( $address, 'https' ) : '';
	}
}
