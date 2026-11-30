<?php
/**
 * Test only (copied into mu-plugins by tests/e2e-whatsapp.py, removed after):
 * answers the calls of SM Core to the WhatsApp Cloud API and keeps them in the
 * option sm_wa_fake_log.
 */
defined( 'ABSPATH' ) || exit;

add_filter(
	'sm_whatsapp_http',
	static function ( $pre, $method, $url, $args ) {
		if ( false === strpos( $url, 'graph.facebook.com' ) ) {
			return $pre;
		}
		$body = isset( $args['body'] ) ? json_decode( $args['body'], true ) : null;
		$log  = (array) get_option( 'sm_wa_fake_log', array() );
		$log[] = array( 'method' => $method, 'url' => $url, 'body' => $body, 'auth' => $args['headers']['Authorization'] ?? '' );
		update_option( 'sm_wa_fake_log', $log, false );
		$out = static fn( $b, $c = 200 ) => array( 'code' => $c, 'body' => wp_json_encode( $b ) );
		if ( get_option( 'sm_wa_fake_fail' ) ) {
			return $out( array( 'error' => array( 'message' => 'test failure' ) ), 400 );
		}
		if ( preg_match( '#/messages$#', $url ) ) {
			return $out( array( 'messaging_product' => 'whatsapp', 'messages' => array( array( 'id' => 'wamid.' . wp_generate_password( 8, false ) ) ) ) );
		}
		if ( false !== strpos( $url, '/message_templates' ) && 'GET' === $method ) {
			$names = array( 'rs_code', 'rs_offer_received', 'rs_offer_accepted', 'rs_visit', 'rs_rfq_offer', 'rs_mission', 'rs_plan' );
			$data  = array();
			foreach ( $names as $n ) {
				foreach ( array( 'fr', 'ar', 'en' ) as $l ) {
					$data[] = array( 'name' => $n, 'language' => $l, 'status' => ( 'rs_visit' === $n && 'ar' === $l ) ? 'REJECTED' : 'APPROVED', 'rejected_reason' => ( 'rs_visit' === $n && 'ar' === $l ) ? 'INVALID_FORMAT' : '' );
				}
			}
			return $out( array( 'data' => $data ) );
		}
		if ( false !== strpos( $url, '/message_templates' ) ) {
			return $out( array( 'id' => '1', 'status' => 'PENDING', 'category' => $body['category'] ?? '' ) );
		}
		return $out( array( 'error' => array( 'message' => 'unknown' ) ), 404 );
	},
	10,
	4
);
