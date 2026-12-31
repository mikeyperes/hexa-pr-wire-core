<?php

namespace HexaPrWire\Core\LoginLinks;

use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use Hexa\PluginCore\WpCronTasks\WpCronTask;

/**
 * The public address a login link opens. Fetching it only shows a page; that
 * page signs in with one POST, so a mail scanner that opens the link gets no
 * session and uses nothing up. It is a front-end path, so a hidden wp-admin or
 * masked login address does not block it. Generic on purpose (no release
 * code), so it can move to Hexa WP Core.
 */
final class LoginLinkPage {
	/**
	 * Takes the link's rules from the host.
	 *
	 * @param string   $route       Unique key; also names the path, the cron hook and the query flag.
	 * @param \Closure $authorize   fn( \WP_User $user ): bool, asked at the moment of use.
	 * @param \Closure $destination fn( string $record ): string, the admin screen for a record.
	 */
	public function __construct(
		private string $route,
		private LoginLinks $links,
		private \Closure $authorize,
		private \Closure $destination,
		private string $expired_message
	) {}

	/** Adds the endpoint, the sign-in screen message and the daily clean-up. */
	public function register(): void {
		add_action( 'parse_request', [ $this, 'dispatch' ], 1 );
		add_filter( 'login_message', [ $this, 'expired_notice' ] );
		add_action( $this->route . '_prune', [ $this->links, 'prune' ] );
		add_action( 'init', fn() => WpCronTask::schedule_existing( $this->route . '_prune', 'daily', time() + DAY_IN_SECONDS, [], false ) );
	}

	/**
	 * Issues a link for one user and record.
	 *
	 * @return array{url:string,expires:int}
	 */
	public function issue( int $user_id, string $record ): array {
		$link = $this->links->issue( $user_id, $record );
		return [ 'url' => add_query_arg( [ 'token' => $link['token'], 'ref' => $record ], $this->endpoint() ), 'expires' => $link['expires'] ];
	}

	/** Answers requests for the link path and leaves every other request alone. */
	public function dispatch( \WP $wp ): void {
		if ( $this->path() !== trim( (string) $wp->request, '/' ) ) {
			return;
		}
		$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' );
		$request = new AjaxRequest();
		$token = $request->text( 'token', '', $post ? 'post' : 'get' );
		$record = $request->text( 'ref', '', $post ? 'post' : 'get' );

		$this->private_headers();
		$user_id = $this->links->user_id( $token, $record );
		$user = $user_id ? get_userdata( $user_id ) : false;
		if ( ! $user instanceof \WP_User || ! ( $this->authorize )( $user ) ) {
			// The normal sign-in screen, which then continues to the record.
			wp_safe_redirect( add_query_arg( $this->route . '_expired', '1', wp_login_url( ( $this->destination )( $record ) ) ) );
			exit;
		}
		if ( ! $post ) {
			$this->page( $token, $record );
			exit;
		}
		// A normal browser session, never "remember me".
		wp_clear_auth_cookie();
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false );
		do_action( 'wp_login', $user->user_login, $user );
		wp_safe_redirect( ( $this->destination )( $record ) );
		exit;
	}

	/** Says on the sign-in screen why the link did not sign the reader in. */
	public function expired_notice( string $message ): string {
		if ( isset( $_GET[ $this->route . '_expired' ] ) ) {
			$message .= '<p class="message">' . esc_html( $this->expired_message ) . '</p>';
		}
		return $message;
	}

	/** The link path without slashes, e.g. "my-login-link". */
	private function path(): string {
		return str_replace( '_', '-', $this->route );
	}

	/** The full link address without its query. */
	private function endpoint(): string {
		return home_url( '/' . $this->path() . '/' );
	}

	/** Keeps the response out of every cache and index, and the token out of referrers. */
	private function private_headers(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'Login link' );
		nocache_headers();
		header( 'Cache-Control: no-store, private, max-age=0' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
	}

	/** Prints the page that signs in by itself, with a button for browsers without scripts. */
	private function page( string $token, string $record ): void {
		$nonce = base64_encode( random_bytes( 18 ) );
		status_header( 200 );
		header( "Content-Security-Policy: default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'" );
		header( 'Content-Type: text/html; charset=UTF-8' );
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Signing you in</title></head>'
			. '<body style="font-family:sans-serif;text-align:center;padding:64px 16px"><h1 style="font-size:22px">Signing you in</h1>'
			. '<form id="login-link" method="post" action="' . esc_url( $this->endpoint() ) . '">'
			. '<input type="hidden" name="token" value="' . esc_attr( $token ) . '"><input type="hidden" name="ref" value="' . esc_attr( $record ) . '">'
			. '<button type="submit" style="font-size:16px;padding:12px 28px">Sign in</button></form>'
			. '<script nonce="' . esc_attr( $nonce ) . '">document.getElementById("login-link").submit();</script></body></html>';
	}
}
