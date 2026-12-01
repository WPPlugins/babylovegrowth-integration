<?php
if (!defined('ABSPATH')) exit;

/**
 * The dashboard's connection check saves a draft under this slug to prove a real
 * article would get through, then deletes it here. Only this slug can be deleted,
 * so the route can never remove the site owner's own posts.
 */
const BABYLOVEGROWTH_CONNECTION_TEST_SLUG = 'babylovegrowth-connection-test';

add_action('rest_api_init', function () {
	register_rest_route('babylovegrowth/v1', '/connection-test', [
		'methods'  => 'DELETE',
		'callback' => 'babylovegrowth_delete_connection_test_posts',
		'permission_callback' => 'babylovegrowth_verify_api_key_permission',
	]);
});

function babylovegrowth_delete_connection_test_posts() {
	$post_ids = get_posts([
		'name'        => BABYLOVEGROWTH_CONNECTION_TEST_SLUG,
		'post_type'   => 'post',
		'post_status' => ['publish', 'draft', 'pending', 'future', 'private'],
		'numberposts' => -1,
		'fields'      => 'ids',
	]);

	$deleted = 0;
	foreach ($post_ids as $post_id) {
		// Skip the trash: a test post the owner never asked for shouldn't linger there.
		if (wp_delete_post($post_id, true)) {
			$deleted++;
		}
	}

	return new WP_REST_Response(['success' => true, 'deleted' => $deleted], 200);
}
