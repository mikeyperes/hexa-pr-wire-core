<?php
/** Checks what the app server's search reads, inside WordPress: `wp eval-file tests/release-search-wp.php`. It only reads. */

use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Workflow\ReleaseApprovalSettings;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	$failures += $passed ? 0 : 1;
};
/** Reads one address the way the app server does. */
$call = static function ( string $route, array $params = [], ?string $key = null ): array {
	$request = new WP_REST_Request( 'GET', '/hprwc/v1/approvals' . $route );
	$request->set_header( 'X-Hexa-Key', $key ?? ReleaseApprovalSettings::key() );
	$request->set_query_params( $params );
	$response = rest_get_server()->dispatch( $request );

	return [ (int) $response->get_status(), (array) ( $response->get_data()['data'] ?? [] ) ];
};

$check( 403 === $call( '/search', [], 'wrong' )[0], 'the words need the key' );
$all = [];
$after = 0;
do {
	$part = $call( '/search', [ 'after' => $after, 'per_page' => 200 ] )[1];
	$all = array_merge( $all, $part['documents'] );
	$after = $part['next'];
} while ( $after > 0 );
$count = array_sum( array_intersect_key( (array) wp_count_posts( 'post' ), array_flip( [ 'publish', 'pending', 'draft', 'future' ] ) ) );
$ids = array_column( $all, 'id' );
$check( $count === count( $all ) && $ids === array_unique( $ids ), 'every release comes once (' . count( $all ) . ')' );
$check( ! preg_match( '/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/i', (string) wp_json_encode( array_column( $all, 'text' ) ) ), 'no email address is in the words' );
$check( [] === array_filter( $all, static fn ( array $one ): bool => $one['public'] && 'publish' !== get_post_status( $one['id'] ) ), 'only a published release is called public' );
$check( [] === array_filter( array_slice( $all, 0, 50 ), static fn ( array $one ): bool => ReleaseOwner::id( get_post( $one['id'] ) ) !== $one['owner'] ), 'each says its real owner' );
$newest = max( array_column( $all, 'changed_at' ) );
$changed = $call( '/search', [ 'changed_since' => $newest ] )[1]['documents'];
$check( $changed && [] === array_filter( $changed, static fn ( array $one ): bool => $one['changed_at'] < $newest ), 'only what changed since a time comes when asked (' . count( $changed ) . ')' );

$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$some = array_slice( $ids, 0, 5 );
$named = $call( '/releases', [ 'actor_email' => $admin->user_email, 'ids' => implode( ',', $some ), 'per_page' => 100 ] )[1];
$got = array_column( $named['releases'], 'id' );
sort( $got );
$check( $some === $got && (int) $admin->ID === $named['actor_id'], 'an administrator reads the named releases, and is told their own number' );
$check( [] === $call( '/releases', [ 'actor_email' => $admin->user_email, 'ids' => '' ] )[1]['releases'], 'naming none gives none, not all' );
foreach ( get_users( [ 'role__not_in' => [ 'administrator' ], 'number' => 300 ] ) as $user ) {
	$own = ReleaseOwner::post_ids( (int) $user->ID );
	$mine = array_values( array_intersect( $ids, $own ) );
	$other = array_values( array_diff( $ids, $own ) );
	if ( $mine && $other ) {
		$got = array_column( $call( '/releases', [ 'actor_email' => $user->user_email, 'ids' => $mine[0] . ',' . $other[0] ] )[1]['releases'], 'id' );
		$check( [ $mine[0] ] === $got, 'a customer who names someone else\'s release gets only their own' );
		break;
	}
}
$hidden = array_values( array_filter( $all, static fn ( array $one ): bool => ! $one['public'] ) );
$check( [] === $hidden || [] === $call( '/published', [ 'ids' => (string) $hidden[0]['id'] ] )[1]['releases'], 'the public list gives no release that is not published' );
echo 0 === $failures ? "ALL PASSED\n" : $failures . " FAILED\n";
