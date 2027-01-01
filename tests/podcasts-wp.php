<?php
/**
 * Checks a podcast from its request to its first release, inside WordPress: `wp eval-file tests/podcasts-wp.php`.
 * The podcast, its owner and the release are made up and removed again. No email, notice or other web request leaves.
 */

use Hexa\PluginCore\PressReleaseSyndication\PodcastProtocol;
use HexaPrWire\Core\Customer\RoleLifecycle;
use HexaPrWire\Core\Podcasts\OwnerApproval;
use HexaPrWire\Core\Podcasts\PodcastRegistry;
use HexaPrWire\Core\Workflow\ReleaseApprovalNotice;
use HexaPrWire\Core\Workflow\ReleaseApprovalSettings;

$failures = 0;
/** Prints one check's result and counts a failure. */
$check = static function ( bool $passed, string $label ) use ( &$failures ): void {
	echo ( $passed ? 'PASS ' : 'FAIL ' ) . $label . "\n";
	$failures += $passed ? 0 : 1;
};
/** Calls one address the way its caller does. */
$call = static function ( string $method, string $route, array $params = [], ?string $key = null ): array {
	$request = new WP_REST_Request( $method, '/hprwc/v1' . $route );
	$request->set_header( 'X-Hexa-Key', $key ?? ReleaseApprovalSettings::key() );
	$request->set_header( 'Content-Type', 'application/json' );
	'GET' === $method ? $request->set_query_params( $params ) : $request->set_body( (string) wp_json_encode( $params ) );
	$answer = rest_do_request( $request );

	return [ $answer->get_status(), (array) $answer->get_data() ];
};

$sent = [];
$mails = 0;
$feed = [ 200, '<rss xmlns:hexa="' . PodcastProtocol::FEED_NAMESPACE . '"></rss>' ];
add_filter( 'pre_http_request', static function ( $answer, array $request, string $url ) use ( &$sent, &$feed ) {
	if ( isset( $request['headers'][ ReleaseApprovalNotice::SIGNATURE_HEADER ] ) ) {
		$sent[] = json_decode( (string) $request['body'], true );
	}

	return [ 'headers' => [], 'body' => $feed[1], 'response' => [ 'code' => $feed[0], 'message' => '' ], 'cookies' => [], 'filename' => null ];
}, PHP_INT_MAX, 3 );
add_filter( 'pre_wp_mail', static function () use ( &$mails ) { $mails++; return true; }, PHP_INT_MAX );
// The notices of this run are sent by hand below; the site's own sender stays quiet.
remove_all_actions( 'shutdown' );
$notice = new ReleaseApprovalNotice();
$notice->register();
remove_action( 'shutdown', [ $notice, 'send' ] );
$tell = static function () use ( $notice, &$sent ): array { $sent = []; $notice->send(); return $sent; };

$admin = get_users( [ 'role' => 'administrator', 'number' => 1 ] )[0];
$customer = get_users( [ 'role' => RoleLifecycle::ROLE, 'number' => 1 ] )[0];
$email = 'podcast-owner-' . wp_generate_password( 8, false ) . '@example.com';
$email = strtolower( $email );
$ask = [ 'name' => 'Temporary Test Show', 'site' => 'https://temporary-test-show.example.com/', 'feed_url' => 'https://temporary-test-show.example.com/feed/podcast-press/', 'feed_key' => str_repeat( 'k', 40 ), 'owner_name' => 'Nora Example', 'owner_email' => $email ];
$id = 'temporary-test-show-example-com';
$release = 0;
$counter = 'hprwc_podcast_ask_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
try {
	$feed[0] = 403;
	$check( 422 === $call( 'POST', '/podcasts/connect', $ask, '' )[0] && ! PodcastRegistry::find( $id ), 'a request whose feed refuses its key is not taken' );
	$feed[0] = 200;
	$answer = $call( 'POST', '/podcasts/connect', $ask, '' );
	$check( 200 === $answer[0] && 'waiting' === $answer[1]['state'], 'a proven request waits for approval' );
	$told = $tell();
	$check( 1 === count( $told ) && 'podcast.waiting' === $told[0]['event'] && in_array( strtolower( $admin->user_email ), $told[0]['reviewer_emails'], true ), 'the administrators are told once' );
	$call( 'POST', '/podcasts/connect', $ask, '' );
	$check( [] === $tell() && ! get_user_by( 'email', $email ), 'asking again tells nobody, and no account exists before approval' );

	$check( 404 === $call( 'GET', '/approvals/podcasts', [ 'actor_email' => $customer->user_email ] )[0] && 404 === $call( 'POST', "/approvals/podcasts/$id/approve", [ 'actor_email' => $customer->user_email ] )[0], 'a customer can neither see nor approve podcasts' );
	$check( 403 === $call( 'GET', '/approvals/podcast-writer', [], 'wrong' )[0], 'the hand-over needs the key' );
	$row = $call( 'GET', "/approvals/podcasts/$id", [ 'actor_email' => $admin->user_email ] )[1]['data']['podcast'];
	$check( 'Temporary Test Show' === $row['name'] && ! str_contains( (string) wp_json_encode( $row ), $ask['feed_key'] ) && count( $row['outlets'] ) > 1, 'an administrator sees it with every outlet, never its feed key' );
	$picked = array_slice( array_column( $row['outlets'], 'id' ), 0, 2 );
	$check( 409 === $call( 'POST', "/approvals/podcasts/$id/outlets", [ 'actor_email' => $admin->user_email, 'outlet_ids' => [ 999999999 ] ] )[0], 'an unknown outlet is refused' );
	$call( 'POST', "/approvals/podcasts/$id/outlets", [ 'actor_email' => $admin->user_email, 'outlet_ids' => $picked ] );
	$before = $mails;
	$answer = $call( 'POST', "/approvals/podcasts/$id/approve", [ 'actor_email' => $admin->user_email ] );
	$owner = get_user_by( 'email', $email );
	$check( 200 === $answer[0] && 'approved' === $answer[1]['data']['podcast']['state'] && $owner && [ RoleLifecycle::ROLE ] === array_values( $owner->roles ), 'approval makes the owner\'s customer account' );
	$check( $mails === $before, 'no email is sent for it' );
	$check( 409 === $call( 'POST', "/approvals/podcasts/$id/approve", [ 'actor_email' => $admin->user_email ] )[0], 'it is approved once' );
	$call( 'POST', '/podcasts/connect', [ 'owner_email' => 'someone-else@example.com' ] + $ask, '' );
	$check( $email === PodcastRegistry::find( $id )['owner_email'], 'the site cannot change the owner after approval' );

	// Another request adds a podcast straight in the database while this one still remembers the old list.
	$list = (array) get_option( PodcastRegistry::OPTION, [] );
	$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, [ 'option_value' => serialize( $list + [ 'temporary-other-show' => [ 'id' => 'temporary-other-show', 'state' => 'declined' ] ] ) ], [ 'option_name' => PodcastRegistry::OPTION ] );
	PodcastRegistry::save( PodcastRegistry::find( $id ) );
	$check( null !== PodcastRegistry::find( 'temporary-other-show' ), 'a change made meanwhile by another request is kept' );
	PodcastRegistry::remove( 'temporary-other-show' );

	$rows = array_column( $call( 'GET', '/approvals/podcast-writer' )[1]['data']['podcasts'], null, 'id' );
	$check( $ask['feed_key'] === $rows[ $id ]['feed_key'] && $email === $rows[ $id ]['owner_email'], 'the release writer gets the feed and its key' );
	$call( 'POST', "/approvals/podcast-writer/$id", [ 'writer_key' => 'temporary-test-show', 'notice_url' => 'https://writer.example.com/notice' ] );
	$answer = $call( 'POST', '/podcasts/connect', $ask, '' );
	$check( 'connected' === $answer[1]['state'] && 'https://writer.example.com/notice' === $answer[1]['notice_url'], 'the podcast site then learns it is connected and where to send notices' );

	$image = get_posts( [ 'post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'fields' => 'ids' ] )[0];
	$release = wp_insert_post( [ 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => 'Temporary podcast release', 'post_content' => str_repeat( 'Test text. ', 30 ), 'post_author' => $owner->ID, 'meta_input' => [ 'submitted_by' => $owner->ID, 'hprwc_source_ref' => 'podcast:temporary-test-show:1', '_thumbnail_id' => $image ] ] );
	wp_update_post( [ 'ID' => $release, 'post_status' => 'pending' ] );
	$told = $tell();
	$check( 1 === count( $told ) && $email === $told[0]['owner_email'] && [] === $told[0]['reviewer_emails'], 'its release is announced to the owner first' );
	$list = $call( 'GET', '/approvals/releases', [ 'actor_email' => $email ] )[1]['data'];
	$check( [ $release ] === array_column( $list['releases'], 'id' ) && false === $list['sees_all'] && true === $list['can_approve'], 'the owner sees only their own release and may approve it' );
	$check( 'confirm' === $list['releases'][0]['owner_step'], 'the owner is told that theirs is the first yes' );
	$answer = $call( 'POST', "/approvals/releases/$release/approve", [ 'actor_email' => $email ] );
	$check( 200 === $answer[0] && 'pending' === get_post_status( $release ) && 'done' === $answer[1]['data']['release']['owner_step'], 'the owner\'s yes is kept and nothing is published' );
	$told = $tell();
	$check( 1 === count( $told ) && '' === $told[0]['owner_email'] && in_array( strtolower( $admin->user_email ), $told[0]['reviewer_emails'], true ), 'then the administrators are told' );
	$check( 409 === $call( 'POST', "/approvals/releases/$release/approve", [ 'actor_email' => $email ] )[0] && ! OwnerApproval::missing( get_post( $release ) ), 'the owner approves once' );
	$call( 'POST', "/approvals/podcasts/$id/decline", [ 'actor_email' => $admin->user_email, 'note' => 'Not now.' ] );
	$answer = $call( 'POST', '/podcasts/connect', $ask, '' );
	$rows = array_column( $call( 'GET', '/approvals/podcast-writer' )[1]['data']['podcasts'], null, 'id' );
	$check( 'declined' === $answer[1]['state'] && str_contains( $answer[1]['message'], 'Not now.' ) && ! isset( $rows[ $id ]['feed_key'] ), 'a declined podcast is told why and is not handed to the writer' );
} finally {
	if ( $release ) {
		delete_post_meta( $release, '_thumbnail_id' );
		wp_delete_post( $release, true );
	}
	PodcastRegistry::remove( $id );
	$made = get_user_by( 'email', $email );
	if ( $made ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $made->ID );
	}
	delete_transient( $counter );
}
$check( ! PodcastRegistry::find( $id ) && ! get_user_by( 'email', $email ) && ! get_post( $release ), 'everything made up is removed again' );
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
