<?php

namespace HexaPrWire\Core\Syndication;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How a release stands on one outlet, in words: read from the last Force Sync result. The editor and the phone app show the same. */
final class SyncState {
	/**
	 * One display state for a stored or fresh Force Sync result.
	 *
	 * @param array<string,mixed>|null $result
	 * @return array{state:string,label:string,detail:string}
	 */
	public static function of( ?array $result ): array {
		if ( empty( $result ) ) {
			return self::state( 'unchecked', 'Not checked', '' );
		}

		$when = '';
		if ( ! empty( $result['time_gmt'] ) ) {
			$time = strtotime( (string) $result['time_gmt'] . ' UTC' );
			$when = false !== $time ? 'Checked ' . human_time_diff( $time ) . ' ago' : '';
		}
		$http = (int) ( $result['public_status'] ?? 0 );
		// Every checked row shows the outlet server's actual answer to the release URL.
		$response = $http > 0 ? 'Server response: HTTP ' . $http : 'Server response: none (' . (string) ( $result['message'] ?? 'no answer' ) . ')';
		$detail = static fn( string ...$parts ): string => implode( ' · ', array_filter( $parts, static fn( string $part ): bool => '' !== $part ) );

		if ( 'post_not_published' === ( $result['error_code'] ?? '' ) ) {
			return self::state( 'waiting', 'Waiting', 'Sent once the release is published.' );
		}
		if ( ! empty( $result['ok'] ) ) {
			return self::state( 'live', 'Live', $detail( $response, $when ) );
		}
		if ( isset( $result['endpoint_ok'] ) && empty( $result['endpoint_ok'] ) ) {
			$endpoint = ! empty( $result['endpoint_http'] ) ? 'Distributor answered HTTP ' . (int) $result['endpoint_http'] : '';
			return self::state( 'error', 'Sync failed', $detail( $endpoint, (string) ( $result['message'] ?? '' ), $response, $when ) );
		}
		if ( in_array( $http, [ 404, 410 ], true ) ) {
			return self::state( 'missing', 'Not created', $detail( $response, $when ) );
		}
		if ( 200 === $http && empty( $result['title_found'] ) ) {
			return self::state( 'missing', 'Not created', $detail( $response, 'page loads without the release title', $when ) );
		}

		return self::state( 'error', 'Error', $detail( $response, $when ) );
	}

	/** One state with its words. @return array{state:string,label:string,detail:string} */
	public static function state( string $state, string $label, string $detail ): array {
		return [ 'state' => $state, 'label' => $label, 'detail' => sanitize_text_field( $detail ) ];
	}
}
