<?php

namespace HexaPrWire\Core\Customer;

use HexaPrWire\Core\Admin\PublicationPicker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Which outlets a release's payment names, so whoever chooses outlets sees what was paid for and what was not. */
final class PaidOutlets {
	/** Where an order line names its outlet by ID. */
	private const LINE_TERM = '_hprwc_publication_term_id';

	/** Where a line names it in words: an outlet bought at the checkout, or an outlet sold as a service. */
	private const LINE_NAMES = [ 'Publication', 'Service' ];

	/**
	 * The paid outlets. Empty when nothing was paid, and also when the order names none: an older order only says that a
	 * release was bought, and marking outlets for it would be a guess.
	 *
	 * @return list<int>
	 */
	public static function of( int $post_id ): array {
		$order = ReleasePayment::order( $post_id );

		return $order && $order->get_date_paid() && ! self::refunded( $order ) ? self::named( $order, $post_id ) : [];
	}

	/** One sentence on what was paid for, or why that is not known. */
	public static function note( int $post_id ): string {
		$order = ReleasePayment::order( $post_id );
		$amount = ReleasePayment::amount( $post_id );
		if ( ! $order ) {
			return 'Free' === $amount ? 'This release was free; no outlet was paid for.' : ( 'No payment recorded' === $amount ? 'No payment is recorded for this release.' : 'Payment: ' . $amount . '. It does not say for which outlets.' );
		}
		$names = implode( ', ', array_map( static fn ( int $id ): string => html_entity_decode( (string) get_term_field( 'name', $id, 'publication', 'raw' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), self::named( $order, $post_id ) ) );
		if ( self::refunded( $order ) ) {
			return 'The payment was refunded' . ( '' === $names ? '.' : ': ' . $names . '.' );
		}
		if ( ! $order->get_date_paid() ) {
			return '' === $names ? 'The order is not paid yet.' : 'Ordered but not paid yet: ' . $names . '.';
		}

		return '' === $names ? $amount . ' was paid, but the order does not say for which outlets.' : 'Paid for: ' . $names . ' (' . $amount . ').';
	}

	/** The outlets an order names, each once; a group stands for its outlets. @return list<int> */
	private static function named( \WC_Order $order, int $post_id ): array {
		$outlets = [];
		foreach ( PublicationPicker::outlets() as $term ) {
			$outlets[ (int) $term->term_id ] = mb_strtolower( html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
		$found = [ (int) get_post_meta( $post_id, PublicationPicker::LOCK_META, true ) ];
		foreach ( $order->get_items() as $item ) {
			$id = absint( $item->get_meta( self::LINE_TERM ) );
			$found[] = $id;
			foreach ( $id ? [] : self::LINE_NAMES as $field ) {
				$name = $item->get_meta( $field );
				$found[] = is_string( $name ) && '' !== trim( $name ) ? (int) array_search( mb_strtolower( trim( $name ) ), $outlets, true ) : 0;
			}
		}
		$named = [];
		foreach ( array_filter( $found ) as $id ) {
			$named = array_merge( $named, isset( $outlets[ $id ] ) ? [ $id ] : array_intersect( array_map( 'intval', (array) get_term_children( $id, 'publication' ) ), array_keys( $outlets ) ) );
		}

		return array_values( array_unique( $named ) );
	}

	/** Whether everything that was paid went back. */
	private static function refunded( \WC_Order $order ): bool {
		return (float) $order->get_total_refunded() > 0 && (float) $order->get_total_refunded() >= (float) $order->get_total();
	}
}
