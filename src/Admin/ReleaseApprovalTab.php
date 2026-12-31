<?php

namespace HexaPrWire\Core\Admin;

use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Workflow\ReleaseApprovalSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Approvals tab: the switch, key and notice address of the press release feed and approval calls. */
final class ReleaseApprovalTab implements Module {
	private const NONCE = 'hprwc_approvals';

	/** Adds the tab's two actions and its script on the plugin's own screen. */
	public function register(): void {
		( new AjaxActionRegistry( [ 'capability' => 'manage_options', 'nonce_action' => self::NONCE ] ) )->register( [
			'hprwc_save_approvals' => [ 'callback' => [ $this, 'save' ] ],
			'hprwc_new_approvals_key' => [ 'callback' => [ $this, 'new_key' ] ],
		] );
		add_action( 'admin_enqueue_scripts', [ $this, 'assets' ] );
	}

	/** Loads the tab's script only on the plugin's screen. */
	public function assets( string $hook ): void {
		if ( ! str_contains( $hook, 'hexa-pr-wire-core' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_script( 'hprwc-approvals', HPRWC_URL . 'assets/admin/approvals.js', [], HPRWC_VERSION, true );
		wp_localize_script( 'hprwc-approvals', 'hprwcApprovals', [ 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ) ] );
	}

	/** Draws the tab, one setting under the other. */
	public function render(): void {
		$key = ReleaseApprovalSettings::masked_key();
		?>
		<form data-hprwc-approvals>
			<h2>Press release feed and approvals</h2>
			<p>A private list of every press release with its status, and calls that approve a waiting release or send it back with a note. The phone app's server reads it. Off until switched on here.</p>
			<h3>Feed and approval calls</h3>
			<p><label><input type="checkbox" name="enabled" value="1" <?php checked( ReleaseApprovalSettings::enabled() ); ?>> Enabled</label></p>
			<h3>Feed address</h3>
			<p><code><?php echo esc_html( ReleaseApprovalSettings::feed_url() ); ?></code></p>
			<h3>Key</h3>
			<p><code data-hprwc-approvals-key><?php echo esc_html( '' !== $key ? $key : 'Made when first enabled.' ); ?></code></p>
			<p>The caller sends this key with every request. A new key ends the old one and is shown in full once.</p>
			<p><?php echo DynamicButton::render( [ 'label' => 'Make a New Key', 'success_label' => 'New key made', 'error_label' => 'No new key', 'class' => 'button hprwc-approvals-new-key' ] ); ?></p>
			<h3>Notice address</h3>
			<p><input type="url" class="regular-text" name="notice_url" value="<?php echo esc_attr( ReleaseApprovalSettings::notice_url() ); ?>" placeholder="https://"></p>
			<p>A signed notice goes here the moment a release starts waiting for review. Leave empty to send none.</p>
			<p><?php echo DynamicButton::render( [ 'label' => 'Save Approval Settings', 'success_label' => 'Approval settings saved', 'error_label' => 'Not saved', 'class' => 'button button-primary hprwc-approvals-save' ] ); ?>
				<span data-hprwc-approvals-status aria-live="polite"></span></p>
		</form>
		<?php
	}

	/**
	 * Saves the switch and the notice address; a refused address saves nothing.
	 *
	 * @return array<string,mixed>
	 */
	public function save( AjaxRequest $request ): array {
		$refusal = ReleaseApprovalSettings::save_notice_url( $request->text( 'notice_url', '', 'post' ) );
		if ( '' !== $refusal ) {
			throw new AjaxFailure( $refusal, 422, 'approvals_refused' );
		}
		$had_key = '' !== ReleaseApprovalSettings::key();
		ReleaseApprovalSettings::set_enabled( $request->bool( 'enabled', false, 'post' ) );

		return [
			'enabled' => ReleaseApprovalSettings::enabled(),
			// A key made by this save is shown once, in full, so it can be copied.
			'key' => ! $had_key && '' !== ReleaseApprovalSettings::key() ? ReleaseApprovalSettings::key() : ReleaseApprovalSettings::masked_key(),
			'message' => 'Approval settings saved.',
		];
	}

	/**
	 * Makes a new key and returns it to be shown once.
	 *
	 * @return array<string,mixed>
	 */
	public function new_key( AjaxRequest $request ): array {
		unset( $request );

		return [ 'key' => ReleaseApprovalSettings::new_key(), 'message' => 'New key made. Copy it now; it is not shown in full again.' ];
	}
}
