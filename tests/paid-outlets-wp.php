<?php
/**
 * Checks which outlets count as paid, inside WordPress: `wp eval-file tests/paid-outlets-wp.php`.
 * Reads real releases and changes nothing; prints no customer detail.
 */

use HexaPrWire\Core\Admin\PublicationPicker;
use HexaPrWire\Core\Customer\PaidOutlets;
use HexaPrWire\Core\Customer\ReleasePayment;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	$failures += $passed ? 0 : 1;
};
$outlets = array_map( static fn ( WP_Term $term ): int => (int) $term->term_id, PublicationPicker::outlets() );
$seen = [ 'named' => 0, 'unnamed' => 0, 'unpaid' => 0, 'none' => 0 ];
$wrong = [];
foreach ( get_posts( [ 'post_type' => 'post', 'post_status' => [ 'publish', 'pending', 'draft', 'future' ], 'numberposts' => -1, 'fields' => 'ids' ] ) as $id ) {
	$order = ReleasePayment::order( $id );
	$paid = PaidOutlets::of( $id );
	$note = PaidOutlets::note( $id );
	$kind = ! $order ? 'none' : ( ! $order->get_date_paid() ? 'unpaid' : ( $paid ? 'named' : 'unnamed' ) );
	$seen[ $kind ]++;
	$bought = [];
	foreach ( $order ? $order->get_items() : [] as $item ) {
		$bought[] = (int) $item->get_meta( '_hprwc_publication_term_id' );
	}
	$right = [] === array_diff( $paid, $outlets ) && '' !== $note && ( 'named' === $kind ? str_starts_with( $note, 'Paid for: ' ) && [] === array_diff( array_intersect( array_filter( $bought ), $outlets ), $paid ) : [] === $paid && ! str_starts_with( $note, 'Paid for: ' ) );
	if ( ! $right ) {
		$wrong[] = $id;
	}
}
echo wp_json_encode( $seen ) . "\n";
$check( [] === $wrong, 'every release: only outlets its paid order names are marked, and the sentence agrees ' . implode( ',', $wrong ) );
$check( $seen['named'] > 0 && $seen['unnamed'] > 0 && $seen['none'] > 0, 'the site has each kind: named, paid without a name, and no order' );
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
