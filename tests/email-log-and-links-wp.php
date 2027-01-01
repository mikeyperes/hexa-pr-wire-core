<?php
/**
 * Checks the email log and the article links inside WordPress: `wp eval-file tests/email-log-and-links-wp.php`.
 * Works on one temporary draft that is deleted at the end; no email leaves the site.
 */

use HexaPrWire\Core\Workflow\ArticleLinks;
use HexaPrWire\Core\Workflow\ReleaseEmailLog;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	$failures += $passed ? 0 : 1;
};
$html = '<!-- wp:paragraph {"x":"https://hidden.example"} --><p>See <a href="https://a.example/p?x=1&amp;y=2">our <b>page</b></a>, <a href="http://b.example/">B</a> and https://c.example/one. Also (https://d.example/x), <a href="https://b.example/"></a>.</p><p><a href="mailto:x@y.example">mail</a> <a href="#top">top</a> <a href="javascript:alert(1)">js</a> <a href="/about/">About</a> <a href="https://a.example/p?x=1&amp;y=2">again</a> https://e.example/w_(z)</p>';
$links = ArticleLinks::of( $html );
$check( [ 'https://a.example/p?x=1&y=2', 'http://b.example/', 'https://c.example/one', 'https://d.example/x', 'https://b.example/', home_url( '/about/' ), 'https://e.example/w_(z)' ] === array_column( $links, 'url' ), 'every web address once, in reading order; mail, page marks and scripts left out' );
$check( 'our page' === $links[0]['text'] && 2 === $links[0]['count'] && '' === $links[2]['text'], 'each has its words and how often it appears' );
$check( [] === ArticleLinks::of( '' ) && [] === ArticleLinks::of( '<p>No links</p>' ), 'an article without links gives none' );

// The mail is stopped before it leaves; what the site would answer is chosen here.
$answer = true;
$asked = 0;
add_filter( 'pre_wp_mail', static function () use ( &$answer, &$asked ): bool {
	$asked++;
	return $answer;
}, PHP_INT_MAX );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$id = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Temporary email log check', 'post_content' => $html, 'post_author' => $admin->ID ] );
try {
	$mailer = null;
	foreach ( (array) ( $GLOBALS['wp_filter']['wp_ajax_hprwc_send_delivery_links']->callbacks ?? [] ) as $hooks ) {
		foreach ( $hooks as $hook ) {
			$mailer = $hook['function'][0];
		}
	}
	$check( [] === ReleaseEmailLog::of( $id ), 'a new release has an empty log' );
	$start = time();
	$mailer->deliver( 'live', get_post( $id ), $admin );
	$answer = false;
	$mailer->deliver( 'live', get_post( $id ), $admin );
	$log = ReleaseEmailLog::of( $id );
	$check( 2 <= $asked && 2 === count( $log ) && ! $log[0]['sent'] && $log[1]['sent'], 'each send is its own row, the newest first, a failed one marked' );
	$check( abs( strtotime( $log[1]['at'] ) - $start ) < 30 && $admin->display_name === $log[1]['by'] && in_array( $admin->user_email, $log[1]['to'], true ), 'a row has its moment, its sender and its recipients' );
	$shown = ReleaseEmailLog::html( $id );
	$check( str_contains( $shown, 'Live links sent' ) && str_contains( $shown, 'NOT sent' ) && str_contains( $shown, wp_date( 'M j, Y' ) ), 'the editor shows the log with its date' );
	ob_start();
	( new HexaPrWire\Core\Admin\ArticleLinksBox() )->render( get_post( $id ) );
	$box = (string) ob_get_clean();
	$check( 7 === substr_count( $box, 'target="_blank" rel="noopener noreferrer"' ) && str_contains( $box, '>https://a.example/p?x=1&amp;y=2</a>' ), 'the editor shows each full address as a link to a new tab' );
} finally {
	wp_delete_post( $id, true );
}
$check( [] === get_post_meta( $id, ReleaseEmailLog::META ), 'the log goes with its release' );
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
