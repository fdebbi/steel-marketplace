<?php
/**
 * Test only (copied into mu-plugins by tests/e2e-social.py, removed after):
 * answers the calls of SM Core to Google and Facebook. The « code » sent back
 * by the fake provider page is base64 JSON of the identity (with the nonce).
 * Google ID tokens are really signed (RS256) with a test key.
 */
defined( 'ABSPATH' ) || exit;

function sm_fake_social_key() {
	$pem = get_option( 'sm_fake_social_key' );
	if ( ! $pem ) {
		$k = openssl_pkey_new( array( 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ) );
		openssl_pkey_export( $k, $pem );
		update_option( 'sm_fake_social_key', $pem, false );
	}
	return openssl_pkey_get_private( $pem );
}
function sm_fake_b64u( $raw ) {
	return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
}
function sm_fake_out( $body, $code = 200 ) {
	return array( 'code' => $code, 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'type' => 'application/json' );
}
add_filter(
	'sm_social_http',
	static function ( $pre, $method, $url, $args ) {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( 'www.googleapis.com' === $host ) {
			$d = openssl_pkey_get_details( sm_fake_social_key() );
			return sm_fake_out( array( 'keys' => array( array( 'kid' => 'test-kid', 'kty' => 'RSA', 'alg' => 'RS256', 'n' => sm_fake_b64u( $d['rsa']['n'] ), 'e' => sm_fake_b64u( $d['rsa']['e'] ) ) ) ) );
		}
		if ( 'oauth2.googleapis.com' === $host ) {
			$id = json_decode( base64_decode( strtr( (string) $args['body']['code'], '-_', '+/' ) ), true );
			if ( ! is_array( $id ) || ! empty( $id['fail'] ) ) {
				return sm_fake_out( array( 'error' => 'invalid_grant' ), 400 );
			}
			$claims = array(
				'iss'            => 'https://accounts.google.com',
				'aud'            => $args['body']['client_id'],
				'sub'            => $id['sub'],
				'email'          => $id['email'],
				'email_verified' => $id['verified'] ?? true,
				'name'           => $id['name'],
				'given_name'     => $id['first'] ?? '',
				'family_name'    => $id['last'] ?? '',
				'picture'        => 'https://lh3.googleusercontent.com/a/test-photo=s96-c',
				'nonce'          => $id['nonce'] ?? '',
				'iat'            => time(),
				'exp'            => time() + 3600,
			);
			$head = sm_fake_b64u( wp_json_encode( array( 'alg' => 'RS256', 'kid' => 'test-kid', 'typ' => 'JWT' ) ) );
			$body = sm_fake_b64u( wp_json_encode( $claims ) );
			openssl_sign( $head . '.' . $body, $sig, sm_fake_social_key(), OPENSSL_ALGO_SHA256 );
			$sig = ! empty( $id['badsig'] ) ? strrev( $sig ) : $sig;
			return sm_fake_out( array( 'access_token' => 'x', 'id_token' => $head . '.' . $body . '.' . sm_fake_b64u( $sig ) ) );
		}
		if ( 'graph.facebook.com' === $host ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			if ( false !== strpos( $url, '/oauth/access_token' ) ) {
				return sm_fake_out( array( 'access_token' => $q['code'], 'token_type' => 'bearer' ) );
			}
			$id = json_decode( base64_decode( strtr( (string) $q['access_token'], '-_', '+/' ) ), true );
			$ok = hash_equals( hash_hmac( 'sha256', $q['access_token'], \SM\Core\Accounts\Social::secret( 'facebook' ) ), (string) $q['appsecret_proof'] );
			if ( ! $ok ) {
				return sm_fake_out( array( 'error' => 'proof' ), 400 );
			}
			return sm_fake_out( array( 'id' => $id['sub'], 'name' => $id['name'], 'first_name' => $id['first'] ?? '', 'last_name' => $id['last'] ?? '', 'email' => $id['email'] ?? null, 'picture' => array( 'data' => array( 'url' => 'https://scontent.xx.fbcdn.net/test.jpg', 'is_silhouette' => false ) ) ) );
		}
		if ( preg_match( '/googleusercontent\.com|fbcdn\.net/', $host ) ) {
			$im = imagecreatetruecolor( 400, 400 );
			imagefill( $im, 0, 0, imagecolorallocate( $im, 6, 206, 119 ) );
			ob_start();
			imagejpeg( $im, null, 80 );
			return array( 'code' => 200, 'body' => ob_get_clean(), 'type' => 'image/jpeg' );
		}
		return $pre;
	},
	10,
	4
);
