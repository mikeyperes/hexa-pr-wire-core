<?php
/**
 * Checks moving a release to the trash inside WordPress: `wp eval-file tests/release-trash-wp.php`.
 * It works only on temporary releases of its own and deletes them; no existing release is changed and nothing is sent.
 */

use HexaPrWire\Core\Workflow\ReleaseApprovalSettings;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	$failures += $passed ? 0 : 1;
};
/** Calls one address as this person and returns its status and answer. */
$call = static function ( string $method, string $route, string $email ): array {
	$request = new WP_REST_Request( $method, '/hprwc/v1/approvals' . $route );
	$request->set_header( 'X-Hexa-Key', ReleaseApprovalSettings::key() );
	$request->set_param( 'actor_email', $email );
	$response = rest_get_server()->dispatch( $request );

	return [ (int) $response->get_status(), (array) $response->get_data() ];
};
add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX );
add_filter( 'pre_http_request', static fn () => new WP_Error( 'test', 'Nothing leaves the site in a test.' ), PHP_INT_MAX );
$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$other = get_users( [ 'role__not_in' => [ 'administrator' ], 'number' => 1 ] )[0];
$made = [];
// The site turns a waiting release without a featured image back into a draft, so each one borrows an image that exists.
$image = (int) get_posts( [ 'post_type' => 'attachment', 'post_mime_type' => 'image', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids' ] )[0];
try {
	foreach ( [ 'draft', 'pending' ] as $status ) {
		$id = (int) wp_insert_post( [ 'post_title' => 'Temporary trash check', 'post_content' => 'Test.', 'post_status' => 'draft', 'post_author' => $admin->ID ] );
		$made[] = $id;
		set_post_thumbnail( $id, $image );
		wp_update_post( [ 'ID' => $id, 'post_status' => $status ] );
		$check( $status === get_post_status( $id ), "a temporary {$status} release was made" );
		$check( true === ( $call( 'GET', "/releases/{$id}", $admin->user_email )[1]['data']['release']['can_trash'] ?? null ), "{$status}: an administrator is told it can be deleted" );
		$check( 404 === $call( 'POST', "/releases/{$id}/trash", $other->user_email )[0] && $status === get_post_status( $id ), "{$status}: somebody else cannot reach it" );
		$check( 200 === $call( 'POST', "/releases/{$id}/trash", $admin->user_email )[0] && 'trash' === get_post_status( $id ), "{$status}: it is in the trash" );
		$check( 404 === $call( 'POST', "/releases/{$id}/trash", $admin->user_email )[0], "{$status}: a second time finds nothing" );
		wp_untrash_post( $id );
		$check( in_array( get_post_status( $id ), [ 'draft', 'pending' ], true ), "{$status}: it can be restored" );
	}
	$live = (int) get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids' ] )[0];
	$check( false === ( $call( 'GET', "/releases/{$live}", $admin->user_email )[1]['data']['release']['can_trash'] ?? null ), 'a published release is not offered' );
	$check( ! HexaPrWire\Core\Workflow\ReleaseRemoval::allowed( get_post( $live ), $admin ), 'a published release is refused' );
} finally {
	foreach ( $made as $id ) {
		wp_delete_post( $id, true );
	}
}
echo $failures ? "{$failures} FAILED\n" : "ALL PASS\n";
exit( $failures ? 1 : 0 );
