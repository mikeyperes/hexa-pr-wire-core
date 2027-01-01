<?php

namespace HexaPrWire\Core\Admin;

use Hexa\PluginCore\WpAdminAjax\AjaxActionRegistry;
use Hexa\PluginCore\WpAdminAjax\AjaxFailure;
use Hexa\PluginCore\WpAdminAjax\AjaxRequest;
use Hexa\PluginCore\WpAdminComponents\DynamicButton;
use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Podcasts\PodcastDecision;
use HexaPrWire\Core\Podcasts\PodcastRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The Podcasts tab: every podcast that asked to send press releases, the decision on it and the outlets its releases go to. */
final class PodcastsTab implements Module {
	private const NONCE = 'hprwc_podcasts';

	/** What each state is called on the screen. */
	private const STATES = [
		PodcastRegistry::WAITING => 'Waiting for your approval',
		PodcastRegistry::APPROVED => 'Approved, connects within 15 minutes',
		PodcastRegistry::CONNECTED => 'Connected',
		PodcastRegistry::DECLINED => 'Declined',
	];

	/** Adds the tab's one action and its script on the plugin's own screen. */
	public function register(): void {
		( new AjaxActionRegistry( [ 'capability' => 'manage_options', 'nonce_action' => self::NONCE ] ) )->register( [ 'hprwc_podcast_decide' => [ 'callback' => [ $this, 'decide' ] ] ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'assets' ] );
	}

	/** Loads the tab's script only on the plugin's screen. */
	public function assets( string $hook ): void {
		if ( ! str_contains( $hook, 'hexa-pr-wire-core' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_script( 'hprwc-podcasts', HPRWC_URL . 'assets/admin/podcasts.js', [], HPRWC_VERSION, true );
		wp_localize_script( 'hprwc-podcasts', 'hprwcPodcasts', [ 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ) ] );
	}

	/** Draws the tab, one podcast under the other. */
	public function render(): void {
		$podcasts = PodcastRegistry::all();
		echo '<h2>Podcasts</h2><p>Podcasts that send a press release for every new episode. A podcast asks with the "Connect to Hexa PR Wire" button on its own site. The owner approves each release first, then you do.</p>';
		if ( ! $podcasts ) {
			echo '<p>No podcast has asked yet.</p>';
		}
		foreach ( $podcasts as $podcast ) {
			$this->podcast( $podcast );
		}
	}

	/** One podcast: who it is, how it stands, its outlets and what can be done. @param array<string,mixed> $podcast */
	private function podcast( array $podcast ): void {
		$waiting = in_array( $podcast['state'], [ PodcastRegistry::WAITING, PodcastRegistry::DECLINED ], true );
		$chosen = $podcast['outlets'] ?: ( $waiting ? PodcastDecision::suggested( $podcast ) : [] );
		?>
		<form class="hprwc-panel" data-hprwc-podcast="<?php echo esc_attr( $podcast['id'] ); ?>">
			<h3><?php echo esc_html( $podcast['name'] ); ?></h3>
			<p><strong>State:</strong> <?php echo esc_html( self::STATES[ $podcast['state'] ] ); ?></p>
			<p><strong>Site:</strong> <a href="<?php echo esc_url( $podcast['site'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $podcast['site'] ); ?></a></p>
			<p><strong>Owner:</strong> <?php echo esc_html( $podcast['owner_name'] . ' (' . $podcast['owner_email'] . ')' ); ?></p>
			<h4>Outlets its releases go to</h4>
			<?php foreach ( PublicationPicker::outlets() as $term ) : ?>
				<p><label><input type="checkbox" name="outlets" value="<?php echo (int) $term->term_id; ?>" <?php checked( in_array( (int) $term->term_id, $chosen, true ) ); ?>> <?php echo esc_html( $term->name ); ?></label></p>
			<?php endforeach; ?>
			<?php if ( $waiting ) : ?>
				<p><?php echo DynamicButton::render( [ 'label' => 'Approve Podcast', 'success_label' => 'Podcast approved', 'error_label' => 'Not approved', 'class' => 'button button-primary hprwc-podcast-approve' ] ); ?></p>
			<?php else : ?>
				<p><?php echo DynamicButton::render( [ 'label' => 'Save Outlets', 'success_label' => 'Outlets saved', 'error_label' => 'Not saved', 'class' => 'button button-primary hprwc-podcast-outlets' ] ); ?></p>
			<?php endif; ?>
			<?php if ( PodcastRegistry::DECLINED !== $podcast['state'] ) : ?>
				<p><?php echo DynamicButton::render( [ 'label' => $waiting ? 'Decline Podcast' : 'Stop This Podcast', 'success_label' => 'Podcast declined', 'error_label' => 'Not declined', 'class' => 'button hprwc-podcast-decline' ] ); ?></p>
			<?php endif; ?>
			<p data-hprwc-podcast-status aria-live="polite"></p>
		</form>
		<?php
	}

	/** Runs one decision: approve (with the outlets ticked), outlets or decline. @return array<string,mixed> */
	public function decide( AjaxRequest $request ): array {
		$podcast = PodcastRegistry::find( $request->key( 'podcast', '', 'post' ) );
		if ( ! $podcast ) {
			throw new AjaxFailure( 'That podcast is gone. Load the page again.', 404, 'podcast_unknown' );
		}
		$actor = get_current_user_id();
		$outlets = array_filter( array_map( 'absint', explode( ',', $request->text( 'outlets', '', 'post' ) ) ) );
		$what = $request->key( 'decision', '', 'post' );
		if ( 'decline' === $what ) {
			$result = PodcastDecision::decline( $podcast, $actor );
		} elseif ( in_array( $what, [ 'approve', 'outlets' ], true ) ) {
			$result = PodcastDecision::set_outlets( $podcast, $outlets, $actor );
			$result = is_array( $result ) && 'approve' === $what ? PodcastDecision::approve( $result, $actor ) : $result;
		} else {
			$result = 'Choose what to do with the podcast.';
		}
		if ( is_string( $result ) ) {
			throw new AjaxFailure( $result, 422, 'podcast_not_changed' );
		}

		return [ 'message' => 'outlets' === $what ? 'Outlets saved. Coming releases go to them.' : self::STATES[ $result['state'] ] . '. Load the page again to see its new choices.' ];
	}
}
