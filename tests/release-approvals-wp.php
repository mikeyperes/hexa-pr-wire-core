<?php
/**
 * Checks the press release feed and approval calls inside WordPress: `wp eval-file tests/release-approvals-wp.php`.
 * No existing release is changed and nothing is published. One temporary release is handed in, sent back and deleted
 * with its picture; mail and notices are held back. The switch, the key and the notice address are put back.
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

add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX );
// Summary: holds back every signed notice this process would send, until the process ends.
// Issue: the notice address was emptied only while the checks ran, but notices leave at shutdown, after it was put
// back, so each run sent "Temporary approval test release" to real phones.
// Solution: refuse the request itself by its signature header and never lift that; emptying the address longer was not
// chosen, because a run that stops half way would leave the site without its address.
add_filter( 'pre_http_request', static function ( $answer, array $request ) {
	return isset( $request['headers'][ HexaPrWire\Core\Workflow\ReleaseApprovalNotice::SIGNATURE_HEADER ] )
		? [ 'headers' => [], 'body' => '{}', 'response' => [ 'code' => 200, 'message' => 'Held back by the test' ], 'cookies' => [], 'filename' => null ]
		: $answer;
}, PHP_INT_MAX, 2 );
$temporary = 0;
$notice_before = get_option( ReleaseApprovalSettings::NOTICE_URL, null );
update_option( ReleaseApprovalSettings::NOTICE_URL, '', false );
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

	$check( 403 === $call( 'GET', '/profile', 'wrong', [ 'actor_email' => $admin->user_email ] )[0], 'a profile needs the key' );
	$check( 404 === $call( 'GET', '/profile', $key, [ 'actor_email' => 'nobody@example.com' ] )[0], 'an unknown person has no profile' );
	[ $status, $own_profile ] = $call( 'GET', '/profile', $key, [ 'actor_email' => $admin->user_email ] );
	$check( 200 === $status && $admin->display_name === $own_profile['data']['profile']['name'] && ! str_contains( (string) wp_json_encode( $own_profile ), $admin->user_email ), 'a person gets their own profile, without an email address' );
	$check( [] === array_diff( array_keys( $own_profile['data']['profile']['links'] ), \HexaPrWire\Core\Customer\AccountProfile::LINKS ), 'only public kinds of links are given' );

	[ $status, $all ] = $call( 'GET', '/releases', $key, [ 'actor_email' => $admin->user_email, 'per_page' => 5 ] );
	$check( 200 === $status && true === $all['data']['sees_all'] && count( $all['data']['releases'] ) > 0, 'an administrator sees every release (' . ( $all['data']['total'] ?? 0 ) . ')' );
	$check( (int) wp_count_posts( 'post' )->pending - count( HexaPrWire\Core\Syndication\OutletLive::ids() ) === (int) ( $all['data']['counts']['pending'] ?? -1 ), 'the waiting count is the site\'s without those an outlet already published (' . ( $all['data']['counts']['pending'] ?? '?' ) . ')' );
	[ , $waiting ] = $call( 'GET', '/releases', $key, [ 'actor_email' => $admin->user_email, 'status' => 'pending', 'per_page' => 100 ] );
	$check( [] === array_filter( $waiting['data']['releases'], static fn ( array $row ): bool => 'pending' !== $row['status'] ), 'the status filter gives only that status' );
	$check( ! str_contains( (string) wp_json_encode( $all ), '@' ), 'no email address is in the list' );

	$row = $all['data']['releases'][0];
	$check( '' !== $row['author'] && '' !== $row['paid'] && is_array( $row['categories'] ) && array_key_exists( 'image', $row ), 'a release says its author, category, picture and what was paid' );
	$check( 403 === $call( 'GET', '/published', 'wrong' )[0], 'the published list needs the key' );
	[ $status, $public ] = $call( 'GET', '/published', $key, [ 'per_page' => 100 ] );
	$check( 200 === $status && (int) wp_count_posts( 'post' )->publish === $public['data']['total'] && [ 'publish' ] === array_values( array_unique( array_column( $public['data']['releases'], 'status' ) ) ), 'the published list holds every published release and no other (' . ( $public['data']['total'] ?? '?' ) . ')' );
	$check( [] === array_intersect( [ 'owner', 'submitted_by', 'submitted_at', 'paid', 'payment', 'review_note', 'messages' ], array_keys( $public['data']['releases'][0] + $call( 'GET', '/published/' . $public['data']['releases'][0]['id'], $key )[1]['data']['release'] ) ), 'the published list says nothing about payment, owner or review' );
	$check( 404 === $call( 'GET', '/published/' . $waiting['data']['releases'][0]['id'], $key )[0], 'a waiting release cannot be read as a published one' );

	// The newest published release that goes to an outlet: one without any has no logo or live address to check.
	$live = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 1, 'tax_query' => [ [ 'taxonomy' => 'publication', 'operator' => 'EXISTS' ] ] ] )[0];
	[ $status, $one ] = $call( 'GET', '/releases/' . $live->ID, $key, [ 'actor_email' => $admin->user_email ] );
	$check( 200 === $status && '' !== (string) ( $one['data']['release']['content_html'] ?? '' ), 'one release comes with its text' );
	$full = $one['data']['release'] ?? [];
	$check( [] === array_diff( [ 'id', 'submitted_by', 'submitted_at', 'published_at', 'author', 'categories', 'tags', 'paid', 'payment', 'outlets', 'contacts', 'words', 'location', 'release_date', 'site_status', 'messages' ], array_keys( $full ) ) && '' !== $full['submitted_by'] && $full['words'] > 0, 'one release comes with every detail' );
	$check( [] === array_filter( $full['outlets'], static fn ( array $outlet ): bool => '' === $outlet['name'] || ! str_starts_with( $outlet['logo'], 'https://' ) || ! str_starts_with( $outlet['url'], 'https://' ) ) && count( $full['outlets'] ) > 0, 'each outlet comes with its logo and live address (' . count( $full['outlets'] ) . ')' );
	$paid_order = get_posts( [ 'post_type' => 'post', 'post_status' => [ 'publish', 'pending', 'draft' ], 'meta_key' => 'billing_invoice_id', 'meta_value_num' => 0, 'meta_compare' => '>', 'numberposts' => 1 ] );
	if ( $paid_order ) {
		$payment = $call( 'GET', '/releases/' . $paid_order[0]->ID, $key, [ 'actor_email' => $admin->user_email ] )[1]['data']['release']['payment'];
		$check( '' !== $payment['order'] && '' !== $payment['state'] && '' !== ( $payment['items'][0]['name'] ?? '' ), 'a paid release says what was bought: ' . wp_json_encode( $payment['items'] ) );
	}
	$check( '' !== (string) ( $call( 'GET', '/published/' . $live->ID, $key )[1]['data']['release']['content_html'] ?? '' ), 'a published release comes with its text for anyone' );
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
	$policy = new HexaPrWire\Core\Customer\AccessPolicy( new HexaPrWire\Core\Infrastructure\WordPress\WordPressCustomerPolicyRepository() );
	$limited = null;
	foreach ( get_users( [ 'role__not_in' => [ 'administrator' ], 'number' => 500 ] ) as $user ) {
		if ( ! $policy->can_publish( (int) $user->ID ) ) {
			$limited = $user;
			break;
		}
	}
	if ( $limited ) {
		$sent = [ 'owner_email' => $limited->user_email, 'title' => 'Temporary approval test release', 'content_html' => '<p>' . str_repeat( 'Temporary text. ', 40 ) . '</p>', 'source_ref' => 'podcast:temporary-test-podcast:' . wp_generate_uuid4(), 'contacts' => [ [ 'name' => 'Temporary Contact', 'url' => 'https://example.com/contact' ], [ 'name' => 'No address', 'url' => '' ] ], 'release_date' => 'January 1, 2026', 'location' => 'Austin, Texas' ];
		$test_outlets = array_slice( array_map( static fn ( WP_Term $term ): int => (int) $term->term_id, HexaPrWire\Core\Admin\PublicationPicker::outlets() ), 0, 2 );
		HexaPrWire\Core\Podcasts\PodcastRegistry::save( [ 'id' => 'temporary-test-podcast', 'name' => 'Temporary Test Podcast', 'writer_key' => 'temporary-test-podcast', 'state' => 'connected', 'outlets' => $test_outlets ] );
		$check( 422 === $call( 'POST', '/releases', $key, $sent )[0], 'a release without a picture is not called waiting' );
		$sent['image_url'] = (string) get_the_post_thumbnail_url( get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'meta_key' => '_thumbnail_id', 'numberposts' => 1 ] )[0], 'thumbnail' );
		[ $status, $made ] = $call( 'POST', '/releases', $key, $sent );
		$found = get_posts( [ 'post_type' => 'post', 'post_status' => 'any', 'meta_key' => 'hprwc_source_ref', 'meta_value' => $sent['source_ref'], 'numberposts' => 5 ] );
		$temporary = $found ? (int) $found[0]->ID : 0;
		$check( 200 === $status && 1 === count( $found ) && 'pending' === get_post_status( $temporary ), 'sent again with a picture, the same release is finished and really waiting' );
		$check( 'Austin, Texas' === $made['data']['release']['location'] && 'January 1, 2026' === $made['data']['release']['release_date'], 'its date and city are in the release fields' );
		$got = $call( 'GET', '/releases/' . $temporary, $key, [ 'actor_email' => $admin->user_email ] )[1]['data']['release'];
		$check( [ [ 'name' => 'Temporary Contact', 'url' => 'https://example.com/contact' ] ] === $got['contacts'], 'its contact is in the contact rows, and one without an address is left out' );
		$ids = array_column( $got['outlets'], 'id' );
		$terms = array_map( 'intval', wp_get_object_terms( $temporary, 'publication', [ 'fields' => 'ids' ] ) );
		$check( [] === array_diff( $test_outlets, $terms ) && 2 === count( $terms ), 'it goes to the outlets saved for its podcast (' . count( $ids ) . ')' );
		$notices = [];
		$catch = static function ( $answer, array $request, string $url ) use ( &$notices ) {
			if ( 'https://example.com/notice' !== $url ) {
				return $answer;
			}
			$notices[] = $request;

			return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 204, 'message' => '' ], 'cookies' => [], 'filename' => null ];
		};
		add_filter( 'pre_http_request', $catch, 10, 3 );
		update_option( ReleaseApprovalSettings::NOTICE_URL, 'https://example.com/notice', false );
		$notice = new HexaPrWire\Core\Workflow\ReleaseApprovalNotice();
		// From here on it is an ordinary release: what a podcast's owner approves first is checked in podcasts-wp.php.
		HexaPrWire\Core\Podcasts\PodcastRegistry::remove( 'temporary-test-podcast' );
		$notice->remember( 'pending', 'draft', get_post( $temporary ) );
		$notice->send();
		update_option( ReleaseApprovalSettings::NOTICE_URL, '', false );
		remove_filter( 'pre_http_request', $catch, 10 );
		$told = json_decode( (string) ( $notices[0]['body'] ?? '' ), true );
		$check( 1 === count( $notices ) && hash_equals( hash_hmac( 'sha256', $notices[0]['headers']['X-Hexa-Timestamp'] . '.' . $notices[0]['body'], $key ), $notices[0]['headers']['X-Hexa-Signature'] ), 'one signed notice says the release is waiting' );
		$check( in_array( strtolower( $admin->user_email ), $told['reviewer_emails'] ?? [], true ) && ! in_array( strtolower( $limited->user_email ), $told['reviewer_emails'], true ) && strtolower( $limited->user_email ) === $told['owner_email'], 'the notice names the administrators and the owner, and no other customer' );
		$check( false === $call( 'POST', '/releases', $key, $sent )[1]['data']['created'], 'the same reference makes no second release' );
		$check( 403 === $call( 'POST', '/releases/' . $temporary . '/approve', $key, [ 'actor_email' => $limited->user_email ] )[0] && 'pending' === get_post_status( $temporary ), 'a customer without publishing rights cannot approve their own release' );
		$check( 200 === $call( 'POST', '/releases/' . $temporary . '/send-back', $key, [ 'actor_email' => $admin->user_email, 'note' => 'Change the date.' ] )[0] && 'draft' === get_post_status( $temporary ), 'an administrator sends it back with a note' );
		$talk = '/releases/' . $temporary . '/messages';
		$as = static fn ( WP_User $who, array $more = [] ): array => [ 'actor_email' => $who->user_email ] + $more;
		$check( 'Change the date.' === ( $call( 'GET', $talk, $key, $as( $limited ) )[1]['data']['messages'][0]['text'] ?? '' ), 'the note opens the conversation' );
		$said = $call( 'POST', $talk, $key, $as( $limited, [ 'text' => "Done.\nPlease <b>look</b> again." ] ) )[1]['data']['messages'] ?? [];
		$check( 2 === count( $said ) && "Done.\nPlease look again." === $said[1]['text'] && $said[1]['mine'] && ! $said[1]['reviewer'] && $said[0]['reviewer'] && ! $said[0]['mine'], 'the submitter answers, and each message says whose it is' );
		$check( 422 === $call( 'POST', $talk, $key, $as( $admin, [ 'text' => '  ' ] ) )[0], 'an empty message is refused' );
		$editorial = $call( 'POST', $talk, $key, $as( $admin, [ 'text' => 'Only for editors.', 'editorial' => true ] ) )[1]['data']['messages'] ?? [];
		$check( 3 === count( $editorial ) && $editorial[2]['editorial'] && 2 === count( $call( 'GET', $talk, $key, $as( $limited ) )[1]['data']['messages'] ) && 2 === $call( 'GET', '/releases/' . $temporary, $key, $as( $limited ) )[1]['data']['release']['messages'], 'an editorial comment is seen by administrators and never by the submitter' );
		$check( 422 === $call( 'POST', $talk, $key, $as( $limited, [ 'text' => 'x', 'editorial' => true ] ) )[0], 'a submitter cannot write an editorial comment' );
		$stranger = get_users( [ 'role__not_in' => [ 'administrator' ], 'exclude' => [ $limited->ID ], 'number' => 1 ] )[0];
		$shut = [ [ 'GET', 'messages' ], [ 'POST', 'messages' ], [ 'GET', 'author' ], [ 'POST', 'author' ], [ 'GET', 'outlets' ], [ 'POST', 'outlets' ], [ 'GET', 'links' ], [ 'POST', 'links' ], [ 'POST', 'syndicate' ] ];
		$check( [] === array_filter( $shut, static fn ( array $one ): bool => 404 !== $call( $one[0], '/releases/' . $temporary . '/' . $one[1], $key, $as( $stranger, [ 'text' => 'x' ] ) )[0] ), 'another customer reaches none of it' );
		$check( [] === array_filter( [ [ 'GET', 'links' ], [ 'POST', 'links' ], [ 'POST', 'syndicate' ] ], static fn ( array $one ): bool => 403 !== $call( $one[0], '/releases/' . $temporary . '/' . $one[1], $key, $as( $limited ) )[0] ), 'only administrators send links and syndicate' );
		clean_post_cache( $temporary );
		$check( 0 === (int) get_post( $temporary )->comment_count && [] === get_comments( [ 'post_id' => $temporary ] ) && [] === get_comments( [ 'post_id' => $temporary, 'status' => 'approve' ] ), 'WordPress itself lists and counts none of it' );

		$notices = [];
		add_filter( 'pre_http_request', $catch, 10, 3 );
		update_option( ReleaseApprovalSettings::NOTICE_URL, 'https://example.com/notice', false );
		// Message notices that the calls above queued are dropped with the address they had: this asks for three of its own.
		$told_of = new HexaPrWire\Core\Workflow\ReleaseApprovalNotice();
		$told_of->heard( get_post( $temporary ), $limited );
		$told_of->heard( get_post( $temporary ), $admin );
		$told_of->heard( get_post( $temporary ), $admin, true );
		$told_of->send();
		update_option( ReleaseApprovalSettings::NOTICE_URL, '', false );
		remove_filter( 'pre_http_request', $catch, 10 );
		$to = array_map( static fn ( array $one ): array => json_decode( $one['body'], true )['recipient_emails'], $notices );
		$check( in_array( strtolower( $admin->user_email ), $to[0], true ) && [ strtolower( $limited->user_email ) ] === $to[1] && ! in_array( strtolower( $limited->user_email ), $to[2] ?? [], true ), 'a message is told to the other side, an editorial one only to other administrators' );

		$house = HexaPrWire\Core\Customer\PublicAuthor::house_id();
		$text = get_post( $temporary )->post_content;
		$offered = $call( 'GET', '/releases/' . $temporary . '/author', $key, $as( $limited ) )[1]['data'];
		$check( [ $house, (int) $limited->ID ] === array_column( $offered['authors'], 'id' ) && ! $offered['can_search'], 'a submitter may choose Hexa PR Wire or themselves' );
		$check( 200 === $call( 'POST', '/releases/' . $temporary . '/author', $key, $as( $limited, [ 'author_id' => $house ] ) )[0] && $house === (int) get_post( $temporary )->post_author && (int) $limited->ID === ReleaseOwner::id( get_post( $temporary ) ) && $text === get_post( $temporary )->post_content, 'published as Hexa PR Wire: the author changes, the owner and the text do not' );
		$check( 422 === $call( 'POST', '/releases/' . $temporary . '/author', $key, $as( $limited, [ 'author_id' => $stranger->ID ] ) )[0], 'a submitter cannot publish as someone else' );
		$check( 200 === $call( 'POST', '/releases/' . $temporary . '/author', $key, $as( $admin, [ 'author_id' => $stranger->ID ] ) )[0] && (int) $stranger->ID === (int) get_post( $temporary )->post_author, 'an administrator can choose any account' );
		$check( in_array( (int) $stranger->ID, array_column( $call( 'GET', '/releases/' . $temporary . '/author', $key, $as( $admin, [ 'q' => $stranger->display_name ] ) )[1]['data']['authors'], 'id' ), true ), 'an administrator finds an account by name' );

		$choices = $call( 'GET', '/releases/' . $temporary . '/outlets', $key, $as( $admin ) )[1]['data']['outlets'];
		$pick = array_slice( array_column( $choices, 'id' ), 0, 2 );
		$saved = $call( 'POST', '/releases/' . $temporary . '/outlets', $key, $as( $admin, [ 'outlet_ids' => $pick ] ) )[1]['data']['outlets'] ?? [];
		$check( count( $choices ) > 20 && $pick === array_column( array_filter( $saved, static fn ( array $outlet ): bool => $outlet['selected'] ), 'id' ), 'an administrator chooses the outlets (' . count( $choices ) . ' to pick from)' );
		$check( 422 === $call( 'POST', '/releases/' . $temporary . '/outlets', $key, $as( $admin, [ 'outlet_ids' => [ 999999999 ] ] ) )[0], 'an unknown outlet is refused' );
		$check( 200 === $call( 'POST', '/releases/' . $temporary . '/outlets', $key, $as( $admin, [ 'outlet_ids' => [] ] ) )[0] && [] === wp_get_object_terms( $temporary, 'publication', [ 'fields' => 'ids' ] ), 'every outlet can be taken out' );
		$check( 409 === $call( 'POST', '/releases/' . $temporary . '/links', $key, $as( $admin ) )[0] && 409 === $call( 'POST', '/releases/' . $temporary . '/syndicate', $key, $as( $admin ) )[0], 'nothing is sent or syndicated before a release is published' );

		wp_update_post( [ 'ID' => $temporary, 'post_status' => 'pending' ] );
		$counts = static fn (): array => $call( 'GET', '/releases', $key, $as( $limited ) )[1]['data']['counts'];
		$listed = static fn ( string $status ): bool => in_array( $temporary, array_column( $call( 'GET', '/releases', $key, $as( $limited, [ 'status' => $status, 'per_page' => 100 ] ) )[1]['data']['releases'], 'id' ), true );
		$before = $counts();
		$waited = $listed( 'pending' ) && ! $listed( 'publish' );
		update_post_meta( $temporary, 'hprwc_live_on', [ [ 'outlet' => 'Example', 'url' => 'https://example.com/a', 'date' => '2026-01-01T00:00:00' ] ] );
		$after = $counts();
		$check( $waited && $after['pending'] === $before['pending'] - 1 && $after['publish'] === $before['publish'] + 1 && $listed( 'publish' ) && ! $listed( 'pending' ) && 'pending' === get_post_status( $temporary ), 'a release an outlet already published is listed and counted as published, and its own status stays' );
		$check( 'Change the date.' === $call( 'GET', '/releases/' . $temporary, $key, [ 'actor_email' => $limited->user_email ] )[1]['data']['release']['review_note'], 'the owner reads the note' );
	}
} finally {
	HexaPrWire\Core\Podcasts\PodcastRegistry::remove( 'temporary-test-podcast' );
	if ( $temporary ) {
		wp_delete_attachment( (int) get_post_thumbnail_id( $temporary ), true );
		wp_delete_post( $temporary, true );
	}
	null === $notice_before ? delete_option( ReleaseApprovalSettings::NOTICE_URL ) : update_option( ReleaseApprovalSettings::NOTICE_URL, $notice_before, false );
	null === $key_before ? $store->delete( 'hexa-pr-wire-core', 'approval_api_key' ) : $store->store( 'hexa-pr-wire-core', 'approval_api_key', $key_before );
	null === $enabled_before ? delete_option( ReleaseApprovalSettings::ENABLED ) : update_option( ReleaseApprovalSettings::ENABLED, $enabled_before, false );
}
echo $failures ? "FAILED {$failures}\n" : "ALL PASS\n";
