<?php

namespace HexaPrWire\Core\LoginLinks;

/**
 * Timed sign-in tokens, each tied to one user and one record. A token is a
 * public selector and a random secret; only the secret's hash is stored, in one
 * non-autoloaded option per link. A link can be used until it expires.
 * Generic on purpose (no release code), so it can move to Hexa WP Core.
 */
final class LoginLinks {
	/** Takes the option name prefix, the lifetime in seconds and, for checks, a clock. */
	public function __construct( private string $prefix, private int $lifetime, private ?\Closure $clock = null ) {}

	/**
	 * Creates one link's token and stores what it stands for.
	 *
	 * @return array{token:string,expires:int}
	 */
	public function issue( int $user_id, string $record ): array {
		// Every new link also clears the dead ones, so storage cannot grow.
		$this->prune();
		$selector = bin2hex( random_bytes( 12 ) );
		$secret = bin2hex( random_bytes( 32 ) );
		$expires = $this->now() + $this->lifetime;
		$stored = add_option( $this->prefix . '_' . $selector, [
			'hash' => hash( 'sha256', $secret ),
			'user' => $user_id,
			'record' => $record,
			'expires' => $expires,
		], '', false );
		if ( ! $stored ) {
			throw new \RuntimeException( 'The login link could not be saved.' );
		}
		return [ 'token' => $selector . '.' . $secret, 'expires' => $expires ];
	}

	/** Returns the user a token signs in, or null when it is unknown, altered, for another record or expired. */
	public function user_id( string $token, string $record ): ?int {
		if ( ! preg_match( '/\A([a-f0-9]{24})\.([a-f0-9]{64})\z/D', $token, $parts ) ) {
			return null;
		}
		$name = $this->prefix . '_' . $parts[1];
		$link = get_option( $name );
		if ( ! is_array( $link ) || ! hash_equals( (string) $link['hash'], hash( 'sha256', $parts[2] ) ) ) {
			return null;
		}
		if ( (int) $link['expires'] <= $this->now() ) {
			delete_option( $name );
			return null;
		}
		return hash_equals( (string) $link['record'], $record ) ? (int) $link['user'] : null;
	}

	/** Cancels every active link and returns how many there were. */
	public function cancel_all(): int {
		$names = $this->names();
		array_map( 'delete_option', $names );
		return count( $names );
	}

	/** Removes expired links. */
	public function prune(): void {
		foreach ( $this->names() as $name ) {
			$link = get_option( $name );
			if ( ! is_array( $link ) || (int) ( $link['expires'] ?? 0 ) <= $this->now() ) {
				delete_option( $name );
			}
		}
	}

	/** @return string[] Option names of every stored link. */
	private function names(): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $this->prefix . '_' ) . '%' ) );
	}

	/** The current Unix time. */
	private function now(): int {
		return $this->clock ? ( $this->clock )() : time();
	}
}
