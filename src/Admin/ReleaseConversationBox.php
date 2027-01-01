<?php

namespace HexaPrWire\Core\Admin;

use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Workflow\ReleaseConversation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Conversation box under a release in the editor: administrators and its submitter read and write here. */
final class ReleaseConversationBox implements Module {
	private const NONCE = 'hprwc_conversation';

	/** Adds the box, its one action and its script. */
	public function register(): void {
		( new AjaxActionRegistry( [ 'capability' => 'edit_posts', 'nonce_action' => self::NONCE ] ) )->register( [ 'hprwc_say' => [ 'callback' => [ $this, 'say' ] ] ] );
		add_action( 'add_meta_boxes_post', [ $this, 'box' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'assets' ] );
	}

	/** Shows the box on a saved release to the people who take part. */
	public function box( \WP_Post $post ): void {
		if ( 'auto-draft' !== $post->post_status && ReleaseConversation::allows( wp_get_current_user(), $post ) ) {
			add_meta_box( 'hprwc-conversation', 'Conversation', [ $this, 'render' ], 'post', 'normal', 'high' );
		}
	}

	/** Loads the script only in the release editor. */
	public function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( 'post.php' === $hook && $screen && 'post' === $screen->post_type ) {
			wp_enqueue_script( 'hprwc-conversation', HPRWC_URL . 'assets/admin/conversation.js', [], HPRWC_VERSION, true );
			wp_localize_script( 'hprwc-conversation', 'hprwcConversation', [ 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ) ] );
		}
	}

	/** Draws the messages and the box to write one. The field carries no name, so saving the release never sends it. */
	public function render( \WP_Post $post ): void {
		?>
		<div data-hprwc-conversation data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>">
			<p class="description">Private: only administrators and the person who submitted this release see it. It is never published.</p>
			<div data-hprwc-messages><?php echo $this->list( $post ); // phpcs:ignore WordPress.Security.EscapeOutput -- every part is escaped in list(). ?></div>
			<p><label for="hprwc-say">Your message</label><br><textarea id="hprwc-say" class="widefat" rows="3" maxlength="<?php echo esc_attr( (string) ReleaseConversation::LIMIT ); ?>"></textarea></p>
			<?php if ( ReleaseConversation::edits( wp_get_current_user() ) ) : ?>
				<p><label><input type="checkbox" data-hprwc-editorial> Editorial comment: only administrators see it, never the submitter</label></p>
			<?php endif; ?>
			<p><?php echo DynamicButton::render( [ 'label' => 'Send Message', 'success_label' => 'Message sent', 'error_label' => 'Not sent', 'class' => 'button button-primary hprwc-say' ] ); ?>
				<span data-hprwc-say-status aria-live="polite"></span></p>
		</div>
		<?php
	}

	/** Saves a message and answers with the whole conversation as it now stands. @return array<string,mixed> */
	public function say( AjaxRequest $request ): array {
		$post = get_post( absint( $request->text( 'post_id', '', 'post' ) ) );
		if ( ! $post instanceof \WP_Post ) {
			throw new AjaxFailure( 'Release not found.', 404, 'release_not_found' );
		}
		// The registry has proven the nonce; the text is read here because its line breaks must stay.
		$refusal = ReleaseConversation::say( $post, wp_get_current_user(), is_string( $_POST['text'] ?? null ) ? wp_unslash( $_POST['text'] ) : '', '1' === $request->text( 'editorial', '', 'post' ) ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		if ( '' !== $refusal ) {
			throw new AjaxFailure( $refusal, 422, 'message_refused' );
		}

		return [ 'html' => $this->list( $post ), 'message' => 'Message sent.' ];
	}

	/** The messages as HTML, one under the other. */
	private function list( \WP_Post $post ): string {
		$html = '';
		foreach ( ReleaseConversation::messages( $post, wp_get_current_user() ) as $one ) {
			$html .= sprintf(
				'<div style="border-left:3px solid %s;padding:4px 12px;margin:0 0 12px"><strong>%s</strong> <span class="description">%s, %s</span><div>%s</div></div>',
				$one['editorial'] ? '#dba617' : ( $one['reviewer'] ? '#d23b3b' : '#8c8f94' ),
				esc_html( $one['author'] ),
				$one['editorial'] ? 'Editorial comment, administrators only' : ( $one['reviewer'] ? 'Hexa PR Wire' : 'Submitter' ),
				esc_html( wp_date( 'M j, Y g:i a', (int) strtotime( $one['created_at'] ) ) ),
				nl2br( esc_html( $one['text'] ) )
			);
		}

		return '' !== $html ? $html : '<p>No messages yet.</p>';
	}
}
