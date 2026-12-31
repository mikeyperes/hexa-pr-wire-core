<?php
/**
 * Checks the press release feed and approval calls inside WordPress: `wp eval-file tests/release-approvals-wp.php`.
 * It only reads and asks for refusals: no release is approved, sent back or changed. The switch and the key are put
 * back as they were.
 */

use Hexa\PluginCore\CredentialVault\CredentialStore;
use HexaPrWire\Core\Customer\ReleaseOwner;
use HexaPrWire\Core\Workflow\ReleaseApprovalSettings;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	$failures += $passed ? 0 : 1;
};
/** Calls one address the way an outside caller does and returns its status and answer. */
$call = static function ( string $method, string $route, string $key, array $params = [] ): array {
	$request = new WP_REST_Request( $method, '/hprwc/v1/approvals' . $route );
	$request->set_header( 'X-Hexa-Key', $key );
	foreach ( $params as $name => $value ) {
		$request->set_param( $name, $value );
	}
	$response = rest_get_server()->dispatch( $request );

	return [ (int) $response->get_status(), (array) $response->get_data() ];
};

$store = new CredentialStore();
$key_before = $store->get( 'hexa-pr-wire-core', 'approval_api_key' );
$enabled_before = get_option( ReleaseApprovalSettings::ENABLED, null );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$customer = null;
foreach ( get_users( [ 'role__not_in' => [ 'administrator' ], 'number' => 200 ] ) as $user ) {
	if ( ReleaseOwner::post_ids( (int) $user->ID ) ) {
		$customer = $user;
		break;
	}
}
try {
	update_option( ReleaseApprovalSettings::ENABLED, false, false );
	$key = ReleaseApprovalSettings::new_key();
	$check( 403 === $call( 'GET', '/releases', $key, [ 'actor_email' => $admin->user_email ] )[0], 'switched off, even the right key is refused' );
	update_option( ReleaseApprovalSettings::ENABLED, true, false );
	$check( 403 === $call( 'GET', '/releases', 'wrong', [ 'actor_email' => $admin->user_email ] )[0] && 403 === $call( 'POST', '/releases/1/approve', '', [] )[0], 'a wrong or missing key is refused on every address' );
	$check( 404 === $call( 'GET', '/releases', $key, [ 'actor_email' => 'nobody@example.com' ] )[0], 'an unknown person gets nothing' );

	[ $status, $all ] = $call( 'GET', '/releases', $key, [ 'actor_email' => $admin->user_email, 'per_page' => 5 ] );
	$check( 200 === $status && true === $all['data']['sees_all'] && count( $all['data']['releases'] ) > 0, 'an administrator sees every release (' . ( $all['data']['total'] ?? 0 ) . ')' );
	$check( (int) wp_count_posts( 'post' )->pending === (int) ( $all['data']['counts']['pending'] ?? -1 ), 'the waiting count matches the site (' . ( $all['data']['counts']['pending'] ?? '?' ) . ')' );
	[ , $waiting ] = $call( 'GET', '/releases', $key, [ 'actor_email' => $admin->user_email, 'status' => 'pending', 'per_page' => 100 ] );
	$check( [] === array_filter( $waiting['data']['releases'], static fn ( array $row ): bool => 'pending' !== $row['status'] ), 'the status filter gives only that status' );
	$check( ! str_contains( (string) wp_json_encode( $all ), '@' ), 'no email address is in the list' );

	$live = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1 ] )[0];
	[ $status, $one ] = $call( 'GET', '/releases/' . $live->ID, $key, [ 'actor_email' => $admin->user_email ] );
	$check( 200 === $status && '' !== (string) ( $one['data']['release']['content_html'] ?? '' ), 'one release comes with its text' );
	$check( 409 === $call( 'POST', '/releases/' . $live->ID . '/approve', $key, [ 'actor_email' => $admin->user_email ] )[0], 'a release that is not waiting cannot be approved' );
	$check( 422 === $call( 'POST', '/releases/' . $live->ID . '/send-back', $key, [ 'actor_email' => $admin->user_email, 'note' => ' ' ] )[0], 'sending back needs a note' );
	$check( 409 === $call( 'POST', '/releases/' . $live->ID . '/send-back', $key, [ 'actor_email' => $admin->user_email, 'note' => 'Fix the date.' ] )[0], 'a release that is not waiting cannot be sent back' );
	$check( 'publish' === get_post_status( $live->ID ), 'the release tried is unchanged' );

	$check( 404 === $call( 'POST', '/releases', $key, [ 'owner_email' => 'nobody@example.com', 'title' => 'T', 'content_html' => str_repeat( 'Text. ', 60 ), 'source_ref' => 'test:1' ] )[0], 'handing in for an unknown owner is refused' );
	$check( 422 === $call( 'POST', '/releases', $key, [ 'owner_email' => $admin->user_email, 'title' => 'T', 'content_html' => 'short', 'source_ref' => 'test:1' ] )[0], 'handing in a release without enough text is refused' );
	$check( 422 === $call( 'POST', '/releases', $key, [ 'owner_email' => $admin->user_email, 'title' => 'T', 'content_html' => str_repeat( 'Text. ', 60 ) . ' write to someone@example.com', 'source_ref' => 'test:1' ] )[0], 'handing in a release that holds an email address is refused' );

	if ( $customer ) {
		$own = ReleaseOwner::post_ids( (int) $customer->ID );
		[ $status, $mine ] = $call( 'GET', '/releases', $key, [ 'actor_email' => $customer->user_email, 'per_page' => 100 ] );
		$check( 200 === $status && false === $mine['data']['sees_all'] && [] === array_diff( array_column( $mine['data']['releases'], 'id' ), $own ), 'a customer sees only their own releases (' . count( $mine['data']['releases'] ) . ')' );
		$other = get_posts( [ 'post_type' => 'post', 'post_status' => [ 'publish', 'pending', 'draft' ], 'post__not_in' => $own, 'numberposts' => 1 ] );
		if ( $other ) {
			$check( 404 === $call( 'GET', '/releases/' . $other[0]->ID, $key, [ 'actor_email' => $customer->user_email ] )[0]
				&& 404 === $call( 'POST', '/releases/' . $other[0]->ID . '/approve', $key, [ 'actor_email' => $customer->user_email ] )[0], 'a customer cannot read or approve someone else\'s release' );
		}
	} else {
		echo "SKIP no customer with a release on this site\n";
	}
} finally {
	null === $key_before ? $store->delete( 'hexa-pr-wire-core', 'approval_api_key' ) : $store->store( 'hexa-pr-wire-core', 'approval_api_key', $key_before );
	null === $enabled_before ? delete_option( ReleaseApprovalSettings::ENABLED ) : update_option( ReleaseApprovalSettings::ENABLED, $enabled_before, false );
}
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
