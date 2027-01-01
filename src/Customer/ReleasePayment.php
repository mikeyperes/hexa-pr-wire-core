<?php

namespace HexaPrWire\Core\Customer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What was paid for a release: its shop order, the amount the order portal noted, or that it was free. */
final class ReleasePayment {
	/** The fields that have held a release's order, the one in use first. */
	private const ORDER_FIELDS = [ 'billing_invoice_id', 'invoice_id', 'order_id' ];

	/** The shop order linked to a release, or null. */
	public static function order( int $post_id ): ?\WC_Order {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return null;
		}
		foreach ( self::ORDER_FIELDS as $field ) {
			$id = get_post_meta( $post_id, $field, true );
			$order = is_scalar( $id ) && ctype_digit( (string) $id ) && (int) $id > 0 ? wc_get_order( (int) $id ) : false;
			if ( $order instanceof \WC_Order && ! $order instanceof \WC_Order_Refund ) {
				return $order;
			}
		}

		return null;
	}

	/** The amount in words a person reads: "$49.00 USD", "Not paid ($49.00 USD)", "Free" or "No payment recorded". */
	public static function amount( int $post_id ): string {
		$order = self::order( $post_id );
		if ( $order ) {
			$left = (float) $order->get_total() - (float) $order->get_total_refunded();
			$sum = self::money( $left, $order->get_currency() );

			return $order->get_date_paid() ? $sum : 'Not paid (' . $sum . ')';
		}
		$portal = get_post_meta( $post_id, 'hpr_portal_amount_display', true );
		if ( is_string( $portal ) && '' !== trim( $portal ) ) {
			return trim( wp_strip_all_tags( $portal ) );
		}
		$cents = get_post_meta( $post_id, '_hpr_portal_amount_cents', true );
		if ( is_scalar( $cents ) && ctype_digit( (string) $cents ) ) {
			return self::money( (int) $cents / 100, 'USD' );
		}

		return 'free' === get_post_meta( $post_id, 'invoice_id', true ) ? 'Free' : 'No payment recorded';
	}

	/**
	 * The whole payment: what was bought (each line with the outlet or other choice made for it), how and when it was
	 * paid, and the order's number. Empty parts are left empty, never guessed.
	 *
	 * @return array{amount:string,state:string,order:string,method:string,paid_at:string,items:list<array{name:string,amount:string,details:string}>}
	 */
	public static function details( int $post_id ): array {
		$order = self::order( $post_id );
		$items = [];
		foreach ( $order ? $order->get_items() : [] as $item ) {
			$chosen = [];
			foreach ( $item->get_formatted_meta_data() as $meta ) {
				$chosen[] = trim( wp_strip_all_tags( $meta->display_key . ': ' . $meta->display_value ) );
			}
			$items[] = [ 'name' => wp_strip_all_tags( $item->get_name() ) . ( $item->get_quantity() > 1 ? ' x ' . $item->get_quantity() : '' ), 'amount' => self::money( (float) $item->get_total(), $order->get_currency() ), 'details' => implode( ', ', $chosen ) ];
		}
		$refunded = $order ? (float) $order->get_total_refunded() : 0.0;

		return [
			'amount' => self::amount( $post_id ),
			'state' => ! $order ? '' : ( $refunded > 0 ? 'Refunded ' . self::money( $refunded, $order->get_currency() ) : ( $order->get_date_paid() ? 'Paid' : 'Not paid' ) ),
			'order' => $order ? (string) $order->get_order_number() : '',
			'method' => $order ? wp_strip_all_tags( (string) $order->get_payment_method_title() ) : '',
			'paid_at' => $order && $order->get_date_paid() ? gmdate( 'c', $order->get_date_paid()->getTimestamp() ) : '',
			'items' => $items,
		];
	}

	/** An amount with its currency's sign and name, as plain text. */
	private static function money( float $amount, string $currency ): string {
		$sign = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol( $currency ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';

		return $sign . number_format( $amount, 2 ) . ' ' . $currency;
	}
}
