<?php

namespace HexaPrWire\Core\Podcasts;

use Hexa\PluginCore\PressReleaseSyndication\PodcastProtocol;
use Hexa\PluginCore\PressReleaseSyndication\Protocol;
use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Support\Activity;
use HexaPrWire\Core\Workflow\ReleaseApprovalSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where a podcast site asks to join. The site proves itself with its own press feed, and nothing happens with the
 * request until an administrator approves it.
 */
final class PodcastConnectApi implements Module {
	/** Requests one address may send in an hour, and how many podcasts may wait at once. */
	private const PER_HOUR = 20;
	private const WAITING_MOST = 50;

	/** Adds the address. */
	public function register(): void {
		add_action( 'rest_api_init', [ $this, 'route' ] );
	}

	/** It is open: the press feed's key is the proof, checked below. */
	public function route(): void {
		register_rest_route( Protocol::REST_NAMESPACE, PodcastProtocol::ROUTE, [ 'methods' => 'POST', 'callback' => [ $this, 'connect' ], 'permission_callback' => '__return_true' ] );
	}

	/** Takes a request, or answers how an earlier one from the same site stands. */
	public function connect( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! ReleaseApprovalSettings::enabled() ) {
			return $this->refusal( 'Podcasts cannot connect right now.', 503 );
		}
		$counter = 'hprwc_podcast_ask_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$count = (int) get_transient( $counter );
		if ( $count >= self::PER_HOUR ) {
			return $this->refusal( 'Too many requests. Try again in an hour.', 429 );
		}
		set_transient( $counter, $count + 1, HOUR_IN_SECONDS );
		$asked = PodcastProtocol::request( (array) $request->get_json_params() );
		if ( is_string( $asked ) ) {
			return $this->refusal( $asked, 422 );
		}
		$unproven = PodcastProtocol::prove( $asked );
		if ( '' !== $unproven ) {
			return $this->refusal( $unproven, 422 );
		}
		$id = PodcastRegistry::id_of( $asked['site'] );
		$known = PodcastRegistry::find( $id );
		if ( ! $known && count( array_filter( PodcastRegistry::all(), static fn ( array $one ): bool => PodcastRegistry::WAITING === $one['state'] ) ) >= self::WAITING_MOST ) {
			return $this->refusal( 'Too many podcasts are waiting. Try again later.', 503 );
		}
		PodcastRegistry::save_feed_key( $id, $asked['feed_key'] );
		$fresh = [ 'name' => $asked['name'], 'site' => $asked['site'], 'feed_url' => $asked['feed_url'] ];
		// Once an administrator decided, the site can no longer change whose podcast it is: releases go to that person.
		if ( ! $known || PodcastRegistry::WAITING === $known['state'] ) {
			$fresh += [ 'owner_name' => $asked['owner_name'], 'owner_email' => $asked['owner_email'] ];
		}
		$podcast = PodcastRegistry::save( $fresh + ( $known ?? [ 'id' => $id, 'state' => PodcastRegistry::WAITING, 'requested_at' => gmdate( 'c' ) ] ) );
		if ( ! $known ) {
			Activity::add( 'A podcast asked to connect.', 'success', [ 'podcast' => $id ], 'podcasts' );
			do_action( PodcastRegistry::ASKED, $podcast );
		}

		return new \WP_REST_Response( PodcastProtocol::answer( $podcast['state'], [
			PodcastRegistry::WAITING => 'Hexa PR Wire has your request. An administrator has to approve it.',
			PodcastRegistry::APPROVED => 'Approved. New episodes become press releases within 15 minutes.',
			PodcastRegistry::CONNECTED => 'Connected. Every new episode becomes a press release you approve first.',
			PodcastRegistry::DECLINED => trim( 'Hexa PR Wire did not accept this podcast. ' . $podcast['note'] ),
		][ $podcast['state'] ], $podcast['notice_url'] ) );
	}

	/** A refusal with its reason. */
	private function refusal( string $message, int $status ): \WP_REST_Response {
		return new \WP_REST_Response( [ 'success' => false, 'message' => $message ], $status );
	}
}
