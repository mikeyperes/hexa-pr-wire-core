<?php

namespace HexaPrWire\Core\Admin;

use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Workflow\ArticleLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The "Links in this article" box in the release editor: every address in the saved text, one per row. */
final class ArticleLinksBox implements Module {
	/** Adds the box. */
	public function register(): void {
		add_action( 'add_meta_boxes_post', [ $this, 'box' ] );
	}

	/** Shows it on a saved release. */
	public function box( \WP_Post $post ): void {
		if ( 'auto-draft' !== $post->post_status ) {
			add_meta_box( 'hprwc-article-links', 'Links in this article', [ $this, 'render' ], 'post', 'normal', 'high' );
		}
	}

	/** Each full address on its own row, opening in a new tab, with the words it is linked from under it. */
	public function render( \WP_Post $post ): void {
		$links = ArticleLinks::of( $post->post_content );
		echo '<p class="description">' . esc_html( $links ? count( $links ) . ( 1 === count( $links ) ? ' address' : ' addresses' ) . ' in the saved article. Each opens in a new tab.' : 'The saved article has no links.' ) . '</p>';
		foreach ( $links as $link ) {
			printf(
				'<div style="padding:8px 0;border-top:1px solid #dcdcde;overflow-wrap:anywhere"><a href="%s" target="_blank" rel="noopener noreferrer">%s</a><br><span class="description">%s%s</span></div>',
				esc_url( $link['url'] ),
				esc_html( $link['url'] ),
				esc_html( '' !== $link['text'] ? 'Linked from: ' . $link['text'] : 'No link text' ),
				$link['count'] > 1 ? esc_html( ', ' . $link['count'] . ' times' ) : ''
			);
		}
	}
}
