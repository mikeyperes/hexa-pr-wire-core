<?php

namespace HexaPrWire\Core\Workflow;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every web address inside an article: the linked ones and the ones only typed in its text. */
final class ArticleLinks {
	/** The addresses in reading order, each once, with the words it is linked from and how often it appears. @return list<array{url:string,text:string,count:int}> */
	public static function of( string $html ): array {
		if ( '' === trim( $html ) ) {
			return [];
		}
		$page = new \DOMDocument();
		// Articles hold HTML the parser complains about but reads well; its complaints stay out of the site's error log.
		$before = libxml_use_internal_errors( true );
		$page->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $before );
		$found = [];
		$add = static function ( string $url, string $text ) use ( &$found ): void {
			$found[ $url ] ??= [ 'url' => $url, 'text' => $text, 'count' => 0 ];
			$found[ $url ]['count']++;
			if ( '' === $found[ $url ]['text'] ) {
				$found[ $url ]['text'] = $text;
			}
		};
		foreach ( ( new \DOMXPath( $page ) )->query( '//a[@href] | //text()[not(ancestor::a or ancestor::script or ancestor::style)]' ) as $node ) {
			if ( $node instanceof \DOMElement ) {
				$url = self::absolute( trim( $node->getAttribute( 'href' ) ) );
				if ( '' !== $url ) {
					$add( $url, trim( (string) preg_replace( '/\s+/u', ' ', $node->textContent ) ) );
				}
			} elseif ( preg_match_all( '#https?://[^\s<>"\']+#i', $node->nodeValue, $typed ) ) {
				foreach ( $typed[0] as $url ) {
					// The full stop or comma after an address belongs to the sentence; a closing bracket only when none was opened.
					$url = rtrim( $url, '.,;:!?' );
					$add( str_contains( $url, '(' ) ? $url : rtrim( $url, ').,' ), '' );
				}
			}
		}

		return array_values( $found );
	}

	/** A link's full web address; empty for what is no web page (an email address, a place on the same page, a script). */
	private static function absolute( string $url ): string {
		if ( str_starts_with( $url, '//' ) ) {
			return 'https:' . $url;
		}
		if ( str_starts_with( $url, '/' ) ) {
			return home_url( $url );
		}

		return preg_match( '#\Ahttps?://\S#i', $url ) ? $url : '';
	}
}
