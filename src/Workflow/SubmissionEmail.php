<?php

namespace HexaPrWire\Core\Workflow;

use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Frontend\PressReleaseContent;

/**
 * The submission alert's HTML, in the layout of Publish's approval email:
 * intro, one summary line, button, title, photo, the whole release, button.
 * Everything is styled inline because mail clients drop stylesheets.
 */
final class SubmissionEmail {
	private const STYLES = [
		'P' => 'margin:0 0 16px;',
		'H2' => 'font-family:Georgia,Cambria,serif;font-size:22px;line-height:1.3;margin:32px 0 12px;color:#0f172a;',
		'H3' => 'font-family:Georgia,Cambria,serif;font-size:18px;line-height:1.35;margin:28px 0 10px;color:#0f172a;',
		'A' => 'color:#2563eb;word-break:break-word;',
		'IMG' => 'display:block;max-width:100%;height:auto;border-radius:8px;margin:0 auto;',
		'FIGURE' => 'max-width:100%;margin:24px 0;',
		'FIGCAPTION' => 'font-style:italic;font-size:13px;line-height:1.5;color:#64748b;margin:8px 0 0;text-align:center;',
		'BLOCKQUOTE' => 'margin:24px 0;padding:4px 18px;border-left:3px solid #0f172a;font-style:italic;color:#334155;',
		'UL' => 'margin:0 0 16px;padding-left:22px;',
		'OL' => 'margin:0 0 16px;padding-left:22px;',
		'TABLE' => 'width:100%;border-collapse:collapse;',
		'ASIDE' => 'color:#64748b;font-size:13px;',
	];

	/** Takes the site's own release content builder, so the email reads like the page. */
	public function __construct( private PressReleaseContent $content, private NotificationSettings $settings ) {}

	/**
	 * The whole message.
	 *
	 * @param string $intro  Already-escaped saved message.
	 * @param string $status Plain status words for the summary line.
	 * @param string $note   Optional line under each button.
	 */
	public function render( \WP_Post $post, string $intro, string $status, string $button_url, string $button_label, string $note = '' ): string {
		$owner = get_userdata( ReleaseOwner::id( $post ) );
		$outlets = implode( ', ', $this->settings->outlets( $post ) ) ?: 'None selected';
		$button = '<div style="margin:24px 0;text-align:center;"><a href="' . esc_url( $button_url ) . '" style="display:inline-block;background:#0f172a;color:#ffffff;padding:14px 28px;border-radius:8px;font-size:16px;font-weight:600;text-decoration:none;">' . esc_html( $button_label ) . '</a>'
			. ( '' !== $note ? '<p style="margin:8px 0 0;font-size:12px;color:#64748b;">' . esc_html( $note ) . '</p>' : '' ) . '</div>';

		return '<div style="max-width:680px;margin:0 auto;padding:16px;background:#ffffff;color:#111827;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:16px;line-height:1.7;">'
			. '<p style="margin:0 0 16px;">' . $intro . '</p>'
			. '<p style="margin:0;font-size:14px;color:#64748b;">Customer: ' . esc_html( $owner ? $owner->display_name : 'Unknown' ) . ' · Outlets: ' . esc_html( $outlets ) . ' · Status: ' . esc_html( $status ) . '</p>'
			. $button
			. '<h1 style="font-family:Georgia,Cambria,serif;font-size:28px;line-height:1.2;margin:0 0 16px;color:#0f172a;">' . esc_html( get_the_title( $post ) ) . '</h1>'
			. $this->photo( $post )
			. $this->article( $post )
			. $button
			. '</div>';
	}

	/** The featured photo with its caption, or its alt text when it has no caption. */
	private function photo( \WP_Post $post ): string {
		$id = (int) get_post_thumbnail_id( $post );
		$url = $id ? wp_get_attachment_image_url( $id, 'large' ) : false;
		if ( ! $url ) {
			return '';
		}
		$alt = trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$caption = trim( (string) wp_get_attachment_caption( $id ) ) ?: $alt;
		return '<div style="margin:0 0 24px;"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" width="648" style="' . esc_attr( self::STYLES['IMG'] . 'width:100%;' ) . '">'
			. ( '' !== $caption ? '<p style="' . esc_attr( self::STYLES['FIGCAPTION'] ) . '">' . esc_html( $caption ) . '</p>' : '' ) . '</div>';
	}

	/** The release as the site renders it (dateline, body, contacts, disclaimer), with absolute links and inline styles. */
	private function article( \WP_Post $post ): string {
		$html = $this->content->compose( $post->ID, $post->post_content );
		// The same order WordPress applies these to the_content.
		foreach ( [ 'do_blocks', 'wptexturize', 'wpautop', 'shortcode_unautop', 'do_shortcode' ] as $filter ) {
			$html = $filter( $html );
		}

		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			foreach ( [ 'href', 'src' ] as $attribute ) {
				$value = $tags->get_attribute( $attribute );
				if ( is_string( $value ) && '' !== $value && '#' !== $value[0] ) {
					$tags->set_attribute( $attribute, \WP_Http::make_absolute_url( $value, home_url( '/' ) ) );
				}
			}
			if ( 'IMG' === $tags->get_tag() ) {
				$tags->remove_attribute( 'srcset' );
				$tags->remove_attribute( 'sizes' );
			}
			// A WordPress caption box carries a fixed pixel width that would overflow a phone, so it is replaced.
			$caption_box = (bool) $tags->has_class( 'wp-caption' );
			$style = $caption_box ? self::STYLES['FIGURE'] : ( self::STYLES[ $tags->get_tag() ] ?? '' );
			if ( '' !== $style ) {
				$own = $caption_box ? '' : trim( (string) $tags->get_attribute( 'style' ), '; ' );
				$tags->set_attribute( 'style', ( '' !== $own ? $own . ';' : '' ) . $style );
			}
		}
		return $tags->get_updated_html();
	}
}
