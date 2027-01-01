<?php

namespace HexaPrWire\Core\Syndication;

use Hexa\PluginCore\WpCronTasks\WpCronTask;
use HexaPrWire\Core\Contracts\Module;
use HexaPrWire\Core\Contracts\PublicationRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Where a release that is still pending here is already published. An outlet can publish a release on its own, and
 * this site is never told; then it goes on calling the release pending. The outlets are asked, a few releases at a
 * time, and the answer is kept with the release. The release's own WordPress status is never changed.
 */
final class OutletLive implements Module {
	public const META = 'hprwc_live_on';
	private const CHECKED = 'hprwc_live_checked';
	private const HOOK = 'hprwc_outlet_live_check';
	/** Releases checked in one run, so a run stays short. */
	private const PER_RUN = 4;
	/** Outlets asked at the same moment. */
	private const AT_ONCE = 12;

	/** Takes the list of outlets. */
	public function __construct( private PublicationRepository $publications ) {}

	/** Checks the pending releases that were checked longest ago, every hour. */
	public function register(): void {
		add_action( self::HOOK, [ $this, 'run' ] );
		add_action( 'init', static fn() => WpCronTask::schedule_existing( self::HOOK, 'hourly', time() + HOUR_IN_SECONDS, [], false ) );
	}

	/** Where a pending release is already live. @return list<array{outlet:string,url:string,date:string}> */
	public static function of( \WP_Post $post ): array {
		$found = 'pending' === $post->post_status ? get_post_meta( $post->ID, self::META, true ) : [];

		return is_array( $found ) ? array_values( $found ) : [];
	}

	/** The pending releases that are live on an outlet. @return int[] */
	public static function ids(): array {
		return array_map( 'intval', get_posts( [ 'post_type' => 'post', 'post_status' => 'pending', 'meta_key' => self::META, 'fields' => 'ids', 'posts_per_page' => -1 ] ) );
	}

	/** One scheduled run. */
	public function run(): void {
		$last = [];
		foreach ( get_posts( [ 'post_type' => 'post', 'post_status' => 'pending', 'fields' => 'ids', 'posts_per_page' => -1 ] ) as $id ) {
			$last[ (int) $id ] = (int) get_post_meta( $id, self::CHECKED, true );
		}
		asort( $last );
		foreach ( array_slice( array_keys( $last ), 0, self::PER_RUN ) as $id ) {
			$this->check( $id );
		}
	}

	/** Asks a release's outlets for it and keeps where it is. An outlet that gives no answer keeps what was known. @return list<array{outlet:string,url:string,date:string}> */
	public function check( int $post_id ): array {
		$post = get_post( $post_id );
		$slug = $post instanceof \WP_Post ? sanitize_title( $post->post_name ?: $post->post_title ) : '';
		if ( '' === $slug || 'pending' !== $post->post_status ) {
			return [];
		}
		$known = array_column( self::of( $post ), null, 'outlet' );
		$ask = [];
		foreach ( $this->publications->for_release( $post_id ) as $publication ) {
			$site = wp_parse_url( (string) ( $publication['prefix'] ?: $publication['url'] ) );
			if ( 'https' === ( $site['scheme'] ?? '' ) && ! empty( $site['host'] ) ) {
				$name = html_entity_decode( (string) $publication['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$ask[ $name ] = [ 'type' => 'GET', 'url' => 'https://' . $site['host'] . '/wp-json/wp/v2/press-release?' . http_build_query( [ 'slug' => $slug, '_fields' => 'date_gmt,link,slug' ] ) ];
			}
		}
		$live = [];
		foreach ( array_chunk( $ask, self::AT_ONCE, true ) as $some ) {
			foreach ( \WpOrg\Requests\Requests::request_multiple( $some, [ 'timeout' => 12, 'useragent' => 'HexaPRWire/' . HPRWC_VERSION ] ) as $outlet => $answer ) {
				$rows = $answer instanceof \WpOrg\Requests\Response && 200 === (int) $answer->status_code ? json_decode( $answer->body, true ) : null;
				if ( ! is_array( $rows ) ) {
					if ( isset( $known[ $outlet ] ) ) {
						$live[] = $known[ $outlet ];
					}
				} elseif ( isset( $rows[0]['link'] ) && $slug === ( $rows[0]['slug'] ?? '' ) ) {
					$live[] = [ 'outlet' => (string) $outlet, 'url' => esc_url_raw( (string) $rows[0]['link'] ), 'date' => (string) ( $rows[0]['date_gmt'] ?? '' ) ];
				}
			}
		}
		$live ? update_post_meta( $post_id, self::META, $live ) : delete_post_meta( $post_id, self::META );
		update_post_meta( $post_id, self::CHECKED, time() );

		return $live;
	}
}
