<?php
namespace CSVOPrep\Translations;

use WP_Error;
use WP_REST_Server;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', static function () {
	register_rest_route( 'csvoprep/v1', '/translation-drafts', array(
		'methods'             => WP_REST_Server::CREATABLE,
		'permission_callback' => static function () {
			return current_user_can( 'manage_options' ) && current_user_can( get_post_type_object( 'post' )->cap->create_posts );
		},
		'callback'            => __NAMESPACE__ . '\\import_workbook_page',
		'args'                => array(
			'offset' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
			'limit'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'default' => 5 ),
		),
	) );
} );

function import_workbook_page( $request ) {
	try {
		languages();
	} catch ( \RuntimeException $e ) {
		return new WP_Error( 'csvoprep_languages', $e->getMessage(), array( 'status' => 503 ) );
	}
	try {
		$files = $request->get_file_params();
		$articles = read_upload( $files['workbook'] ?? array() );
	} catch ( \RuntimeException $e ) {
		return new WP_Error( 'csvoprep_workbook', $e->getMessage(), array( 'status' => 400 ) );
	}
	$offset = (int) $request['offset'];
	$total = count( $articles );
	$results = array();
	foreach ( array_slice( $articles, $offset, (int) $request['limit'] ) as $article ) {
		$result = array( 'source_post_id' => $article['id'] );
		try {
			// Clients of /translation-drafts explicitly request unpublished drafts.
			$result['translations'] = import_article( $article, false );
		} catch ( \RuntimeException $e ) {
			$result['error'] = $e->getMessage();
		}
		$results[] = $result;
	}
	$next = $offset + count( $results );
	return new WP_REST_Response( array(
		'total' => $total, 'results' => $results, 'next_offset' => $next < $total ? $next : null,
	) );
}
