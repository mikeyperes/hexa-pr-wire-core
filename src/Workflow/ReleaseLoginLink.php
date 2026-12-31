<?php

namespace HexaPrWire\Core\Workflow;

use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use Hexa\PluginCore\WpAdminAjax\AjaxGuard;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\LoginLinks\LoginLinkPage;
use HexaPrWire\Core\LoginLinks\LoginLinks;

/** The 48-hour login link that opens one release, signed in as the account chosen on the Notifications tab. */
final class ReleaseLoginLink implements Module {
	public const HOURS = 48;
	private const ROUTE = 'hprwc_login_link';
	private const CANCEL = 'hprwc_cancel_login_links';

	private LoginLinks $links;
	private LoginLinkPage $page;

	/** Wires the generic login link to releases and the notification settings. */
	public function __construct( private NotificationSettings $settings ) {
		$this->links = new LoginLinks( self::ROUTE, self::HOURS * HOUR_IN_SECONDS );
		$this->page = new LoginLinkPage(
			self::ROUTE,
			$this->links,
			// Still an administrator and still the selected account, so changing the setting also stops old links.
			fn( \WP_User $user ): bool => $this->settings->login_user()?->ID === $user->ID,
			static fn( string $record ): string => self::edit_url( absint( $record ) ),
			'This one-click login link has expired or is not valid. Sign in to open the release.'
		);
	}

	/** Adds the link address and the cancel-all action. */
	public function register(): void {
		$this->page->register();
		( new AjaxActionRegistry( [ 'capability' => 'manage_options', 'nonce_action' => self::CANCEL ] ) )->register( [
			self::CANCEL => [ 'callback' => fn(): array => [ 'cancelled' => $this->links->cancel_all() ] ],
		] );
	}

	/** The release's edit screen; get_edit_post_link() would be empty while a customer's request sends the alert. */
	public static function edit_url( int $post_id ): string {
		return $post_id > 0 ? admin_url( 'post.php?post=' . $post_id . '&action=edit' ) : admin_url();
	}

	/**
	 * A new login link for a release, or null when no login account is set.
	 *
	 * @return array{url:string,expires:int}|null
	 */
	public function issue( int $post_id ): ?array {
		$user = $this->settings->login_user();
		return $user ? $this->page->issue( $user->ID, (string) $post_id ) : null;
	}

	/** Prints the cancel-all button for the Notifications tab. */
	public function render_controls(): void {
		echo '<div class="hprwc-panel"><h2>Login links</h2><p>Alerts to administrators carry a link that signs in as the login account and works for ' . (int) self::HOURS . ' hours.</p>';
		echo DynamicButton::render( [ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'id' => 'hprwc-cancel-login-links',
			'label' => 'Cancel all login links',
			'working_label' => 'Cancelling...',
			'success_label' => 'Login links cancelled',
			'error_label' => 'Cancel failed',
			'class' => 'button',
			'attrs' => [ 'data-action' => self::CANCEL, 'data-nonce' => wp_create_nonce( self::CANCEL ) ],
		] );
		?>
		</div>
		<script>
		(function () {
			var button = document.getElementById('hprwc-cancel-login-links');
			button.addEventListener('click', function () {
				var states = window.HexaWpCoreDynamicButton;
				var body = new URLSearchParams({ action: button.dataset.action, <?php echo esc_js( AjaxGuard::DEFAULT_NONCE_FIELD ); ?>: button.dataset.nonce });
				states.start(button);
				fetch(window.ajaxurl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (response) { return response.json(); })
					.then(function (result) { states[result.success ? 'success' : 'error'](button, null, 6000); })
					.catch(function () { states.error(button, null, 6000); });
			});
		})();
		</script>
		<?php
	}
}
