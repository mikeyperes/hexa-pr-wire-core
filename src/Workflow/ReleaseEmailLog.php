<?php

namespace HexaPrWire\Core\Workflow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every customer email about one release, with its moment: one row of post meta per email, so two people sending at
 * once never overwrite each other, and the log lives exactly as long as the release.
 */
final class ReleaseEmailLog {
	/** The leading underscore keeps it out of WordPress's own custom fields box. */
	public const META = '_hprwc_email_log';
	/** The kinds of email, as people say them. */
	private const KINDS = [ 'live' => 'Live links', 'draft' => 'Draft update' ];

	/** Writes one email down. A failed one is kept too, so nobody takes it for sent. @param string[] $to @param string[] $bcc */
	public static function add( int $post_id, string $kind, bool $sent, array $to, array $bcc, string $by ): void {
		add_post_meta( $post_id, self::META, wp_slash( [ 'at' => gmdate( 'c' ), 'kind' => $kind, 'sent' => $sent, 'to' => array_values( $to ), 'bcc' => array_values( $bcc ), 'by' => $by ] ) );
	}

	/** The emails of a release, the newest first. @return list<array{at:string,kind:string,label:string,sent:bool,to:string[],bcc:string[],by:string}> */
	public static function of( int $post_id ): array {
		$rows = [];
		foreach ( array_reverse( (array) get_post_meta( $post_id, self::META ) ) as $row ) {
			if ( is_array( $row ) && isset( $row['at'], $row['kind'] ) ) {
				$rows[] = [
					'at' => (string) $row['at'],
					'kind' => (string) $row['kind'],
					'label' => self::KINDS[ $row['kind'] ] ?? 'Email',
					'sent' => (bool) ( $row['sent'] ?? false ),
					'to' => array_values( (array) ( $row['to'] ?? [] ) ),
					'bcc' => array_values( (array) ( $row['bcc'] ?? [] ) ),
					'by' => (string) ( $row['by'] ?? '' ),
				];
			}
		}

		return $rows;
	}

	/** The log as HTML for the editor, in the site's own time zone. */
	public static function html( int $post_id ): string {
		$html = '';
		foreach ( self::of( $post_id ) as $row ) {
			$html .= sprintf(
				'<li><strong>%s %s</strong><br>%s<br>To: %s%s%s</li>',
				esc_html( $row['label'] ),
				$row['sent'] ? 'sent' : 'NOT sent',
				esc_html( wp_date( 'M j, Y g:i:s a T', (int) strtotime( $row['at'] ) ) ),
				esc_html( implode( ', ', $row['to'] ) ?: 'nobody' ),
				$row['bcc'] ? '<br>BCC: ' . esc_html( implode( ', ', $row['bcc'] ) ) : '',
				'' !== $row['by'] ? '<br>By: ' . esc_html( $row['by'] ) : ''
			);
		}

		return '' !== $html ? '<ul style="overflow-wrap:anywhere">' . $html . '</ul>' : '<p>No email logged yet.</p>';
	}
}
