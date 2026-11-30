<?php
/**
 * Sign-up and sign-in with Google or Facebook (0.11.0).
 *
 * Address of the two steps: /sm-auth/{google|facebook}/ (no query in the
 * address given to Google and Meta). ?go=1&ctx=… starts, the provider comes
 * back with ?code&state.
 *
 * - The provider gives the name, the e-mail and the photo only.
 * - An account already linked, or with the same e-mail confirmed by the
 *   provider, is signed in at once.
 * - Otherwise the identity waits 30 minutes (cookie + transient) while the
 *   person completes the account: type, activities, wilaya, phone, terms
 *   (register page), or the partner engineer application.
 * - The account is then verified (level 1) without a code, has no password
 *   until the person creates one, and may take the photo of the provider.
 *
 * Security: random state bound to a cookie of the browser, PKCE and nonce for
 * Google, signature of the Google ID token checked with Google's public keys,
 * appsecret_proof for Facebook, secrets encrypted in the database. HTTP calls
 * go through the filter sm_social_http (tests).
 *
 * @package SM\Core
 */

namespace SM\Core\Accounts;

use SM\Core\Audit\AuditLog;
use SM\Core\I18n\Language;
use SM\Core\Routing\Routes;
use SM\Core\Support\Crypto;
use SM\Core\Support\Forms;

defined( 'ABSPATH' ) || exit;

final class Social {

	const OPTION     = 'sm_social';
	const PATH       = 'sm-auth';
	const PROVIDERS  = array( 'google', 'facebook' );
	const CONTEXTS   = array( 'login', 'register', 'engineer', 'test' );
	const TTL        = 1800;
	const STATE      = 'sm_social_state';
	const PENDING    = 'sm_social_pending';
	const NOPASS     = 'sm_social_nopass';
	const FB_VERSION = 'v21.0';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'route' ), 1 );
		add_filter( 'sm_theme_data_social', array( __CLASS__, 'data' ), 10, 2 );
		add_action( 'after_password_reset', static fn( $user ) => delete_user_meta( $user->ID, self::NOPASS ) );
	}

	public static function label( $p ) {
		return 'facebook' === $p ? 'Facebook' : 'Google';
	}

	/* ---- Settings (SM → Settings → Google / Facebook sign-in) ------------- */

	public static function settings() {
		$s   = (array) get_option( self::OPTION, array() );
		$out = array();
		foreach ( self::PROVIDERS as $p ) {
			$out[ $p ] = wp_parse_args( (array) ( $s[ $p ] ?? array() ), array( 'on' => false, 'id' => '', 'secret' => '', 'tested' => 0 ) );
		}
		return $out;
	}

	public static function secret( $p ) {
		$s = self::settings()[ $p ]['secret'] ?? '';
		return '' === $s ? '' : Crypto::decrypt( $s );
	}

	/** Shown on the site: turned on and both keys filled. */
	public static function ready( $p ) {
		$s = self::settings()[ $p ] ?? null;
		return $s && $s['on'] && '' !== $s['id'] && '' !== $s['secret'];
	}

	/** @param array $in provider => { on, id, secret } (an empty secret keeps the saved one). */
	public static function save_settings( array $in ) {
		$cur = self::settings();
		foreach ( self::PROVIDERS as $p ) {
			$row = (array) ( $in[ $p ] ?? array() );
			$id  = preg_replace( '/[^A-Za-z0-9._-]/', '', (string) ( $row['id'] ?? '' ) );
			$sec = trim( (string) ( $row['secret'] ?? '' ) );
			if ( $id !== $cur[ $p ]['id'] ) {
				$cur[ $p ]['tested'] = 0;
			}
			$cur[ $p ]['on'] = ! empty( $row['on'] );
			$cur[ $p ]['id'] = $id;
			if ( ! empty( $row['clear'] ) ) {
				$cur[ $p ]['secret'] = '';
				$cur[ $p ]['tested'] = 0;
			} elseif ( '' !== $sec ) {
				$cur[ $p ]['secret'] = Crypto::encrypt( preg_replace( '/\s+/', '', $sec ) );
				$cur[ $p ]['tested'] = 0;
			}
		}
		update_option( self::OPTION, $cur, false );
		AuditLog::add( 'admin.social_settings', 'settings', 0, array( 'google' => $cur['google']['on'], 'facebook' => $cur['facebook']['on'] ) );
	}

	/** Address to give to Google Cloud / Meta for Developers. */
	public static function callback_url( $p ) {
		return untrailingslashit( (string) get_option( 'home' ) ) . '/' . self::PATH . '/' . $p . '/'; // Never with /ar/: the address given to the provider is fixed.
	}

	public static function start_url( $p, $ctx = 'login' ) {
		return add_query_arg( array( 'go' => 1, 'ctx' => $ctx, 'lang' => Language::current() ), self::callback_url( $p ) );
	}

	public static function cancel_url( $to = 'register' ) {
		return add_query_arg( array( 'to' => $to, 'lang' => Language::current() ), untrailingslashit( (string) get_option( 'home' ) ) . '/' . self::PATH . '/cancel/' );
	}

	/* ---- Route ----------------------------------------------------------- */

	/** Provider of the requested address ('' when it is not /sm-auth/…/). */
	public static function requested() {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		if ( preg_match( '#^' . preg_quote( $base, '#' ) . '/(?:[a-z]{2}/)?' . self::PATH . '/(google|facebook|cancel)/?$#', $path, $m ) ) {
			return $m[1];
		}
		return '';
	}

	public static function route() {
		$p = self::requested();
		if ( '' === $p ) {
			return;
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state protects the callback.
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		if ( isset( Language::languages()[ $lang ] ) ) {
			Language::force( $lang );
		}
		if ( 'cancel' === $p ) {
			self::clear_pending();
			$to = isset( $_GET['to'] ) && 'engineer' === $_GET['to'] ? 'engineer-apply' : 'register';
			wp_safe_redirect( Routes::url( $to ) );
			exit;
		}
		if ( isset( $_GET['go'] ) ) {
			$ctx = isset( $_GET['ctx'] ) ? sanitize_key( wp_unslash( $_GET['ctx'] ) ) : 'login';
			self::start( $p, in_array( $ctx, self::CONTEXTS, true ) ? $ctx : 'login', Language::current() );
		}
		self::callback( $p );
		// phpcs:enable
	}

	private static function fail( $message, $ctx = 'login', $lang = '' ) {
		if ( $lang ) {
			Language::force( $lang );
		}
		if ( 'test' === $ctx ) {
			wp_safe_redirect( add_query_arg( array( 'page' => 'sm-settings', 'tab' => 'social', 'sm_test' => rawurlencode( $message ), 'sm_ok' => 0 ), admin_url( 'admin.php' ) ) );
			exit;
		}
		$_POST = array();
		Forms::back( array( $message ), '', Routes::url( 'engineer' === $ctx ? 'engineer-apply' : ( 'register' === $ctx ? 'register' : 'login' ) ) );
	}

	private static function set_cookie( $name, $value, $ttl ) {
		$opts = array( 'expires' => $ttl ? time() + $ttl : time() - 3600, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' );
		if ( COOKIE_DOMAIN ) {
			$opts['domain'] = COOKIE_DOMAIN;
		}
		if ( ! headers_sent() ) {
			setcookie( $name, $value, $opts );
		}
		if ( $ttl ) {
			$_COOKIE[ $name ] = $value;
		} else {
			unset( $_COOKIE[ $name ] );
		}
	}

	private static function b64u( $raw ) {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}

	private static function b64u_decode( $s ) {
		return (string) base64_decode( strtr( (string) $s, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( (string) $s ) % 4 ) % 4 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function start( $p, $ctx, $lang ) {
		if ( ! self::ready( $p ) && 'test' !== $ctx ) {
			self::fail( __( 'This sign-in method is not available for the moment.', 'sm-core' ), $ctx );
		}
		if ( 'test' === $ctx ) {
			if ( ! current_user_can( 'sm_manage_settings' ) ) {
				wp_die( '', 403 );
			}
			$s = self::settings()[ $p ];
			if ( '' === $s['id'] || '' === $s['secret'] ) {
				self::fail( __( 'Fill in and save the two keys first.', 'sm-core' ), 'test' );
			}
		} elseif ( is_user_logged_in() ) {
			wp_safe_redirect( Routes::url( 'account' ) );
			exit;
		}
		$state    = wp_generate_password( 40, false );
		$verifier = wp_generate_password( 64, false );
		$nonce    = wp_generate_password( 32, false );
		set_transient( 'sm_social_s_' . hash( 'sha256', $state ), array( 'p' => $p, 'ctx' => $ctx, 'lang' => $lang, 'verifier' => $verifier, 'nonce' => $nonce ), 15 * MINUTE_IN_SECONDS );
		self::set_cookie( self::STATE, $state, 15 * MINUTE_IN_SECONDS );
		$id = self::settings()[ $p ]['id'];
		if ( 'google' === $p ) {
			$url = add_query_arg(
				array_map(
					'rawurlencode',
					array(
						'client_id'             => $id,
						'redirect_uri'          => self::callback_url( $p ),
						'response_type'         => 'code',
						'scope'                 => 'openid email profile',
						'state'                 => $state,
						'nonce'                 => $nonce,
						'code_challenge'        => self::b64u( hash( 'sha256', $verifier, true ) ),
						'code_challenge_method' => 'S256',
						'prompt'                => 'select_account',
						'hl'                    => $lang,
					)
				),
				'https://accounts.google.com/o/oauth2/v2/auth'
			);
		} else {
			$url = add_query_arg(
				array_map(
					'rawurlencode',
					array(
						'client_id'     => $id,
						'redirect_uri'  => self::callback_url( $p ),
						'response_type' => 'code',
						'scope'         => 'email,public_profile',
						'state'         => $state,
					)
				),
				'https://www.facebook.com/' . self::FB_VERSION . '/dialog/oauth'
			);
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- the provider's address.
		exit;
	}

	private static function callback( $p ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$state  = isset( $_GET['state'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_GET['state'] ) ) : '';
		$cookie = isset( $_COOKIE[ self::STATE ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_COOKIE[ self::STATE ] ) ) : '';
		$st     = $state ? get_transient( 'sm_social_s_' . hash( 'sha256', $state ) ) : false;
		if ( $state ) {
			delete_transient( 'sm_social_s_' . hash( 'sha256', $state ) );
		}
		self::set_cookie( self::STATE, '', 0 );
		if ( ! is_array( $st ) || '' === $cookie || ! hash_equals( $cookie, $state ) || $st['p'] !== $p ) {
			self::fail( __( 'The sign-in expired. Try again.', 'sm-core' ) );
		}
		Language::force( $st['lang'] );
		if ( isset( $_GET['error'] ) || empty( $_GET['code'] ) ) {
			/* translators: %s: Google or Facebook. */
			self::fail( sprintf( __( 'Sign-in with %s was cancelled.', 'sm-core' ), self::label( $p ) ), $st['ctx'], $st['lang'] );
		}
		$code = sanitize_text_field( wp_unslash( $_GET['code'] ) );
		// phpcs:enable
		$profile = 'google' === $p ? self::google( $code, $st ) : self::facebook( $code );
		if ( is_wp_error( $profile ) ) {
			AuditLog::add( 'auth.social_failed', 'user', 0, array( 'provider' => $p, 'error' => $profile->get_error_code() ) );
			/* translators: %s: Google or Facebook. */
			self::fail( sprintf( __( 'Sign-in with %s did not work. Try again, or use your e-mail.', 'sm-core' ), self::label( $p ) ), $st['ctx'], $st['lang'] );
		}
		if ( 'test' === $st['ctx'] ) {
			$s                  = (array) get_option( self::OPTION, array() );
			$s[ $p ]['tested'] = time();
			update_option( self::OPTION, $s, false );
			/* translators: 1: Google or Facebook, 2: e-mail address. */
			$msg = sprintf( __( 'The keys of %1$s work: account received (%2$s). No account was created.', 'sm-core' ), self::label( $p ), $profile['email'] ? $profile['email'] : $profile['name'] );
			wp_safe_redirect( add_query_arg( array( 'page' => 'sm-settings', 'tab' => 'social', 'sm_test' => rawurlencode( $msg ), 'sm_ok' => 1 ), admin_url( 'admin.php' ) ) );
			exit;
		}
		self::resolve( $p, $profile, $st );
	}

	/* ---- Providers -------------------------------------------------------- */

	/** HTTP call; the filter sm_social_http answers instead in tests. @return array{code:int,body:string}|\WP_Error */
	private static function http( $method, $url, array $args = array() ) {
		$pre = apply_filters( 'sm_social_http', null, $method, $url, $args );
		if ( null !== $pre ) {
			return $pre;
		}
		$args += array( 'timeout' => 15, 'redirection' => 3 );
		$r     = 'POST' === $method ? wp_remote_post( $url, $args ) : wp_remote_get( $url, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'code' => (int) wp_remote_retrieve_response_code( $r ), 'body' => (string) wp_remote_retrieve_body( $r ), 'type' => (string) wp_remote_retrieve_header( $r, 'content-type' ) );
	}

	private static function json( $r ) {
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( (string) $r['body'], true );
		if ( 200 !== (int) $r['code'] || ! is_array( $j ) ) {
			return new \WP_Error( 'sm_social_http', is_array( $j ) && isset( $j['error'] ) ? wp_json_encode( $j['error'] ) : 'HTTP ' . (int) $r['code'] );
		}
		return $j;
	}

	private static function google( $code, array $st ) {
		$tok = self::json(
			self::http(
				'POST',
				'https://oauth2.googleapis.com/token',
				array(
					'body' => array(
						'code'          => $code,
						'client_id'     => self::settings()['google']['id'],
						'client_secret' => self::secret( 'google' ),
						'redirect_uri'  => self::callback_url( 'google' ),
						'grant_type'    => 'authorization_code',
						'code_verifier' => $st['verifier'],
					),
				)
			)
		);
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$claims = self::verify_jwt( (string) ( $tok['id_token'] ?? '' ) );
		if ( is_wp_error( $claims ) ) {
			return $claims;
		}
		if ( ! in_array( $claims['iss'] ?? '', array( 'accounts.google.com', 'https://accounts.google.com' ), true )
			|| ( $claims['aud'] ?? '' ) !== self::settings()['google']['id']
			|| (int) ( $claims['exp'] ?? 0 ) < time() - 60
			|| ! hash_equals( (string) $st['nonce'], (string) ( $claims['nonce'] ?? '' ) )
			|| '' === (string) ( $claims['sub'] ?? '' ) ) {
			return new \WP_Error( 'sm_social_claims', 'claims' );
		}
		return array(
			'sub'      => (string) $claims['sub'],
			'email'    => sanitize_email( (string) ( $claims['email'] ?? '' ) ),
			'verified' => true === ( $claims['email_verified'] ?? false ) || 'true' === ( $claims['email_verified'] ?? '' ),
			'name'     => sanitize_text_field( (string) ( $claims['name'] ?? '' ) ),
			'first'    => sanitize_text_field( (string) ( $claims['given_name'] ?? '' ) ),
			'last'     => sanitize_text_field( (string) ( $claims['family_name'] ?? '' ) ),
			'picture'  => esc_url_raw( preg_replace( '/=s\d+-c$/', '=s400-c', (string) ( $claims['picture'] ?? '' ) ) ),
		);
	}

	/** Google public keys (cached 6 hours, read again once for an unknown key). */
	private static function google_keys( $refresh = false ) {
		$keys = $refresh ? false : get_transient( 'sm_social_google_jwks' );
		if ( ! is_array( $keys ) ) {
			$j = self::json( self::http( 'GET', 'https://www.googleapis.com/oauth2/v3/certs' ) );
			if ( is_wp_error( $j ) ) {
				return array();
			}
			$keys = array();
			foreach ( (array) ( $j['keys'] ?? array() ) as $k ) {
				if ( ! empty( $k['kid'] ) && ! empty( $k['n'] ) && ! empty( $k['e'] ) ) {
					$keys[ $k['kid'] ] = array( 'n' => $k['n'], 'e' => $k['e'] );
				}
			}
			set_transient( 'sm_social_google_jwks', $keys, 6 * HOUR_IN_SECONDS );
		}
		return $keys;
	}

	private static function der( $tag, $value ) {
		$len = strlen( $value );
		$l   = $len < 128 ? chr( $len ) : ( static function ( $len ) {
			$b = ltrim( pack( 'N', $len ), "\x00" );
			return chr( 0x80 | strlen( $b ) ) . $b;
		} )( $len );
		return chr( $tag ) . $l . $value;
	}

	/** RSA public key (JWK n, e) as PEM. */
	public static function jwk_pem( $n, $e ) {
		$int  = static fn( $x ) => self::der( 0x02, ord( $x[0] ) > 0x7f ? "\x00" . $x : $x );
		$rsa  = self::der( 0x30, $int( self::b64u_decode( $n ) ) . $int( self::b64u_decode( $e ) ) );
		$spki = self::der( 0x30, self::der( 0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00" ) . self::der( 0x03, "\x00" . $rsa ) );
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $spki ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	/** Claims of a Google ID token after the check of its RS256 signature. */
	private static function verify_jwt( $jwt ) {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return new \WP_Error( 'sm_social_jwt', 'format' );
		}
		$head = json_decode( self::b64u_decode( $parts[0] ), true );
		if ( ! is_array( $head ) || 'RS256' !== ( $head['alg'] ?? '' ) || empty( $head['kid'] ) ) {
			return new \WP_Error( 'sm_social_jwt', 'alg' );
		}
		$keys = self::google_keys();
		if ( ! isset( $keys[ $head['kid'] ] ) ) {
			$keys = self::google_keys( true );
		}
		if ( ! isset( $keys[ $head['kid'] ] ) ) {
			return new \WP_Error( 'sm_social_jwt', 'kid' );
		}
		$pem = self::jwk_pem( $keys[ $head['kid'] ]['n'], $keys[ $head['kid'] ]['e'] );
		if ( 1 !== openssl_verify( $parts[0] . '.' . $parts[1], self::b64u_decode( $parts[2] ), $pem, OPENSSL_ALGO_SHA256 ) ) {
			return new \WP_Error( 'sm_social_jwt', 'signature' );
		}
		$claims = json_decode( self::b64u_decode( $parts[1] ), true );
		return is_array( $claims ) ? $claims : new \WP_Error( 'sm_social_jwt', 'claims' );
	}

	private static function facebook( $code ) {
		$base = 'https://graph.facebook.com/' . self::FB_VERSION;
		$tok  = self::json(
			self::http(
				'GET',
				add_query_arg(
					array_map(
						'rawurlencode',
						array(
							'client_id'     => self::settings()['facebook']['id'],
							'redirect_uri'  => self::callback_url( 'facebook' ),
							'client_secret' => self::secret( 'facebook' ),
							'code'          => $code,
						)
					),
					$base . '/oauth/access_token'
				)
			)
		);
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$access = (string) ( $tok['access_token'] ?? '' );
		$me     = self::json(
			self::http(
				'GET',
				add_query_arg(
					array_map(
						'rawurlencode',
						array(
							'fields'          => 'id,name,first_name,last_name,email,picture.width(400).height(400)',
							'access_token'    => $access,
							'appsecret_proof' => hash_hmac( 'sha256', $access, self::secret( 'facebook' ) ),
						)
					),
					$base . '/me'
				)
			)
		);
		if ( is_wp_error( $me ) ) {
			return $me;
		}
		if ( empty( $me['id'] ) ) {
			return new \WP_Error( 'sm_social_me', 'id' );
		}
		$pic = (array) ( $me['picture']['data'] ?? array() );
		return array(
			'sub'      => preg_replace( '/\D/', '', (string) $me['id'] ),
			'email'    => sanitize_email( (string) ( $me['email'] ?? '' ) ),
			'verified' => ! empty( $me['email'] ), // Facebook gives confirmed addresses only.
			'name'     => sanitize_text_field( (string) ( $me['name'] ?? '' ) ),
			'first'    => sanitize_text_field( (string) ( $me['first_name'] ?? '' ) ),
			'last'     => sanitize_text_field( (string) ( $me['last_name'] ?? '' ) ),
			'picture'  => empty( $pic['is_silhouette'] ) ? esc_url_raw( (string) ( $pic['url'] ?? '' ) ) : '',
		);
	}

	/* ---- Account ------------------------------------------------------------ */

	/** User linked to this identity, or with the same confirmed e-mail (linked then). */
	public static function find_user( $p, array $profile ) {
		$ids = get_users( array( 'meta_key' => 'sm_social_' . $p, 'meta_value' => $profile['sub'], 'fields' => 'ID', 'number' => 1 ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		if ( $ids ) {
			return get_user_by( 'id', (int) $ids[0] );
		}
		if ( $profile['verified'] && $profile['email'] ) {
			$u = get_user_by( 'email', $profile['email'] );
			if ( $u ) {
				update_user_meta( $u->ID, 'sm_social_' . $p, $profile['sub'] );
				AuditLog::add( 'auth.social_linked', 'user', $u->ID, array( 'provider' => $p ), $u->ID );
				return $u;
			}
		}
		return null;
	}

	private static function resolve( $p, array $profile, array $st ) {
		$user = self::find_user( $p, $profile );
		if ( $user ) {
			$company = Companies::for_user( $user->ID );
			if ( $company && 'suspended' === ( $company->status ?? '' ) ) {
				self::fail( __( 'This account is suspended. Write to the platform for details.', 'sm-core' ), $st['ctx'], $st['lang'] );
			}
			self::clear_pending();
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, true, is_ssl() );
			do_action( 'wp_login', $user->user_login, $user );
			AuditLog::add( 'auth.login', 'user', $user->ID, array( 'via' => $p ), $user->ID );
			wp_safe_redirect( Language::url_for( Routes::url( 'account' ), Language::user_language( $user->ID ) ) );
			exit;
		}
		if ( '' === $profile['email'] || ! $profile['verified'] ) {
			/* translators: %s: Google or Facebook. */
			self::fail( sprintf( __( 'Your %s account does not give a confirmed e-mail address. Create your account with your e-mail.', 'sm-core' ), self::label( $p ) ), 'login' === $st['ctx'] ? 'register' : $st['ctx'], $st['lang'] );
		}
		$token = wp_generate_password( 40, false );
		set_transient( 'sm_social_p_' . hash( 'sha256', $token ), array( 'provider' => $p ) + $profile + array( 'at' => time() ), self::TTL );
		self::set_cookie( self::PENDING, $token, self::TTL );
		AuditLog::add( 'auth.social_pending', 'user', 0, array( 'provider' => $p ) );
		$_POST = array();
		wp_safe_redirect( Routes::url( 'engineer' === $st['ctx'] ? 'engineer-apply' : 'register' ) ); // The page itself says « Complete your account ».
		exit;
	}

	/** Identity waiting for the end of the sign-up (null when none). */
	public static function pending() {
		static $cache = null;
		$token = isset( $_COOKIE[ self::PENDING ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_COOKIE[ self::PENDING ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' === $token || is_user_logged_in() ) {
			return null;
		}
		if ( null !== $cache && $cache[0] === $token ) {
			return $cache[1];
		}
		$v     = get_transient( 'sm_social_p_' . hash( 'sha256', $token ) );
		$cache = array( $token, is_array( $v ) ? $v : null );
		return $cache[1];
	}

	public static function clear_pending() {
		$token = isset( $_COOKIE[ self::PENDING ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_COOKIE[ self::PENDING ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $token ) {
			delete_transient( 'sm_social_p_' . hash( 'sha256', $token ) );
		}
		self::set_cookie( self::PENDING, '', 0 );
	}

	/**
	 * End of a sign-up with a provider: link, contact verified (level 1), no
	 * password yet, photo of the provider when asked.
	 */
	public static function complete( $user_id, $company_id, array $pending, $use_photo = false ) {
		$p = $pending['provider'];
		update_user_meta( $user_id, 'sm_social_' . $p, $pending['sub'] );
		update_user_meta( $user_id, self::NOPASS, 1 );
		update_user_meta( $user_id, 'sm_contact_verified', $p );
		update_user_meta( $user_id, 'sm_contact_verified_at', time() );
		delete_user_meta( $user_id, PhoneVerification::META );
		if ( $company_id ) {
			Companies::raise_level( $company_id, 1 );
			AuditLog::add( 'verification.contact', 'company', $company_id, array( 'channel' => $p ), $user_id, $company_id );
			if ( $use_photo && ! empty( $pending['picture'] ) ) {
				$photo = self::import_photo( $pending['picture'] );
				if ( $photo ) {
					Companies::update_profile( $company_id, array( 'logo_id' => $photo ) );
				}
			}
		}
		self::clear_pending();
	}

	/** Photo of the provider into the media library (Google or Facebook hosts only). */
	public static function import_photo( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! preg_match( '/(^|\.)(googleusercontent\.com|fbcdn\.net|fbsbx\.com|facebook\.com)$/', $host ) ) {
			return 0;
		}
		$r = self::http( 'GET', $url, array( 'limit_response_size' => 4 * MB_IN_BYTES ) );
		if ( is_wp_error( $r ) || 200 !== (int) $r['code'] || '' === $r['body'] || strlen( $r['body'] ) > 4 * MB_IN_BYTES ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		$tmp = wp_tempnam( 'sm-photo' );
		file_put_contents( $tmp, $r['body'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$mimes = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' );
		$type  = wp_get_image_mime( $tmp );
		$ext   = array_search( $type, $mimes, true );
		if ( ! $ext ) {
			wp_delete_file( $tmp );
			return 0;
		}
		$id = media_handle_sideload( array( 'name' => 'photo-profil.' . explode( '|', $ext )[0], 'tmp_name' => $tmp ), 0 );
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		return (int) $id;
	}

	/** The account has no password of its own yet (made with a provider). */
	public static function no_password( $user_id ) {
		return (bool) get_user_meta( (int) $user_id, self::NOPASS, true );
	}

	/** sm_theme_data( 'social', { ctx } ): buttons, identity waiting, password state. */
	public static function data( $r, $args ) {
		$ctx     = in_array( $args['ctx'] ?? '', self::CONTEXTS, true ) ? $args['ctx'] : 'login';
		$buttons = array();
		if ( ! is_user_logged_in() ) {
			foreach ( self::PROVIDERS as $p ) {
				if ( self::ready( $p ) ) {
					$buttons[] = array( 'provider' => $p, 'label' => self::label( $p ), 'url' => self::start_url( $p, $ctx ) );
				}
			}
		}
		$pend = self::pending();
		return array(
			'buttons' => $buttons,
			'pending' => $pend ? array(
				'provider' => $pend['provider'],
				'label'    => self::label( $pend['provider'] ),
				'name'     => $pend['name'],
				'first'    => $pend['first'],
				'last'     => $pend['last'],
				'email'    => $pend['email'],
				'picture'  => $pend['picture'],
				'cancel'   => self::cancel_url( 'engineer' === $ctx ? 'engineer' : 'register' ),
			) : null,
			'nopass'  => is_user_logged_in() && self::no_password( get_current_user_id() ),
		);
	}
}
