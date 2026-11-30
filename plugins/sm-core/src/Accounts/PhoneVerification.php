<?php
/**
 * Contact verification (level 1) with a 6-digit code.
 *
 * Channel: SMS when an SMS gateway is plugged in (filter sm_sms_provider or a
 * future sm-sms plugin), otherwise e-mail. Codes are hashed, expire after 10
 * minutes, allow 5 attempts, and can be re-sent after 60 seconds (5 per hour).
 *
 * @package SM\Core
 */

namespace SM\Core\Accounts;

use SM\Core\Audit\AuditLog;
use SM\Core\Notifications\Notifications;
use SM\Core\Routing\Routes;
use SM\Core\Support\Forms;

defined( 'ABSPATH' ) || exit;

final class PhoneVerification {

	const META   = 'sm_otp';
	const TTL    = 600;
	const TRIES  = 5;
	const RESEND = 60;

	public static function init() {
		add_action( 'admin_post_sm_verify_code', array( __CLASS__, 'handle_verify' ) );
		add_action( 'admin_post_sm_resend_code', array( __CLASS__, 'handle_resend' ) );
	}

	/** Active SMS provider object or null. */
	public static function sms_provider() {
		$provider = apply_filters( 'sm_sms_provider', null );
		return ( is_object( $provider ) && method_exists( $provider, 'send' ) ) ? $provider : null;
	}

	/**
	 * "sms", "whatsapp" (0.12.0: when WhatsApp is ready and the phone is an
	 * Algerian mobile) or "email".
	 */
	public static function channel( $user_id = 0 ) {
		if ( self::sms_provider() ) {
			return 'sms';
		}
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		return $user_id && \SM\Core\WhatsApp\WhatsApp::code_ready( $user_id ) ? 'whatsapp' : 'email';
	}

	private static function hash( $code ) {
		return hash_hmac( 'sha256', (string) $code, wp_salt( 'nonce' ) );
	}

	/** @return true|\WP_Error */
	public static function send_code( $user_id, $force = '' ) {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'sm_no_user', 'No user' );
		}
		$state = (array) get_user_meta( $user_id, self::META, true );
		if ( ! empty( $state['sent_at'] ) && time() - (int) $state['sent_at'] < self::RESEND ) {
			return new \WP_Error( 'sm_wait', __( 'Wait one minute before asking for a new code.', 'sm-core' ) );
		}
		$channel = 'email' === $force ? 'email' : self::channel( $user_id );
		$code    = self::issue( $user_id, $channel );
		if ( 'whatsapp' === $channel ) {
			$sent = \SM\Core\WhatsApp\WhatsApp::send_code( $user_id, $code );
			if ( ! is_wp_error( $sent ) ) {
				return true;
			}
			// WhatsApp did not take it: the same code goes by e-mail.
			$channel = 'email';
			$state   = (array) get_user_meta( $user_id, self::META, true );
			$state['channel'] = 'email';
			update_user_meta( $user_id, self::META, $state );
		}
		$lang    = \SM\Core\I18n\Language::user_language( $user_id );
		if ( 'sms' === $channel ) {
			$phone = get_user_meta( $user_id, 'sm_phone', true );
			$text  = \SM\Core\I18n\Language::with_language(
				$lang,
				static fn() => sprintf( /* translators: 1: platform name, 2: 6-digit code. */ __( '%1$s: your verification code is %2$s. It expires in 10 minutes.', 'sm-core' ), sm_brand_name(), $code )
			);
			$result = self::sms_provider()->send( $phone, $text );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		} else {
			Notifications::email(
				$user_id,
				static fn() => __( 'Your verification code', 'sm-core' ),
				static fn() => sprintf(
					/* translators: 1: platform name, 2: 6-digit code. */
					__( 'Your %1$s verification code is %2$s. It expires in 10 minutes. If you did not create an account, ignore this message.', 'sm-core' ),
					esc_html( sm_brand_name() ),
					'<strong style="font-size:22px;letter-spacing:4px">' . $code . '</strong>'
				)
			);
		}

		return true;
	}

	/**
	 * Create and store a new code without sending it (the welcome e-mail of a
	 * new account carries it). Returns the 6-digit code.
	 */
	public static function issue( $user_id, $channel = '' ) {
		$code = (string) random_int( 100000, 999999 );
		update_user_meta(
			$user_id,
			self::META,
			array(
				'hash'     => self::hash( $code ),
				'expires'  => time() + self::TTL,
				'attempts' => 0,
				'sent_at'  => time(),
				'channel'  => $channel ? $channel : self::channel( $user_id ),
			)
		);
		// Development helper: the code is exposed to tests in a "local" environment only.
		if ( 'local' === wp_get_environment_type() ) {
			update_user_meta( $user_id, 'sm_otp_dev', $code );
		}
		return $code;
	}

	/** Translated "code sent to …" message. */
	public static function sent_message( $user_id ) {
		$state = get_user_meta( $user_id, self::META, true );
		if ( is_array( $state ) && 'whatsapp' === ( $state['channel'] ?? '' ) ) {
			$n = \SM\Core\WhatsApp\WhatsApp::user_phone( $user_id );
			/* translators: %s: masked phone number. */
			return sprintf( __( 'A 6-digit code was sent on WhatsApp to %s.', 'sm-core' ), '+213 ' . substr( $n, 3, 3 ) . ' •• •• ' . substr( $n, -2 ) );
		}
		if ( 'sms' === self::channel( $user_id ) ) {
			$phone = (string) get_user_meta( $user_id, 'sm_phone', true );
			/* translators: %s: masked phone number. */
			return sprintf( __( 'A 6-digit code was sent by SMS to %s.', 'sm-core' ), substr( $phone, 0, 4 ) . '••••' . substr( $phone, -2 ) );
		}
		$email = get_userdata( $user_id )->user_email;
		$at    = strpos( $email, '@' );
		/* translators: %s: masked e-mail address. */
		return sprintf( __( 'A 6-digit code was sent to %s.', 'sm-core' ), substr( $email, 0, 2 ) . '•••' . substr( $email, $at ) );
	}

	/** @return true|\WP_Error */
	public static function verify( $user_id, $code ) {
		$state = get_user_meta( $user_id, self::META, true );
		if ( ! is_array( $state ) || empty( $state['hash'] ) ) {
			return new \WP_Error( 'sm_no_code', __( 'Ask for a new code.', 'sm-core' ) );
		}
		if ( time() > (int) $state['expires'] ) {
			return new \WP_Error( 'sm_expired', __( 'This code has expired. Ask for a new one.', 'sm-core' ) );
		}
		if ( (int) $state['attempts'] >= self::TRIES ) {
			return new \WP_Error( 'sm_tries', __( 'Too many wrong codes. Ask for a new one.', 'sm-core' ) );
		}
		$code = preg_replace( '/\D/', '', (string) $code );
		if ( ! hash_equals( $state['hash'], self::hash( $code ) ) ) {
			$state['attempts'] = (int) $state['attempts'] + 1;
			update_user_meta( $user_id, self::META, $state );
			return new \WP_Error( 'sm_wrong', __( 'Wrong code. Check it and try again.', 'sm-core' ) );
		}

		delete_user_meta( $user_id, self::META );
		delete_user_meta( $user_id, 'sm_otp_dev' );
		update_user_meta( $user_id, 'sm_contact_verified', $state['channel'] );
		if ( 'whatsapp' === $state['channel'] ) {
			update_user_meta( $user_id, 'sm_wa_verified', \SM\Core\WhatsApp\WhatsApp::user_phone( $user_id ) ); // 0.12.0: number checked by the code.
		}
		update_user_meta( $user_id, 'sm_contact_verified_at', time() );

		$company = Companies::for_user( $user_id );
		if ( $company ) {
			Companies::raise_level( $company->id, 1 );
			AuditLog::add( 'verification.contact', 'company', $company->id, array( 'channel' => $state['channel'] ), $user_id, $company->id );
		}
		return true;
	}

	public static function handle_verify() {
		Forms::begin( 'verify_code' );
		$result = self::verify( get_current_user_id(), Forms::post( 'code' ) );
		if ( is_wp_error( $result ) ) {
			Forms::back( array( 'code' => $result->get_error_message() ) );
		}
		$company = Companies::for_user( get_current_user_id() );
		$message = ( $company && 'engineer' === $company->account_class )
			? __( 'Your account is verified.', 'sm-core' )
			: __( 'Your account is verified. You can now publish.', 'sm-core' );
		Forms::back( array(), $message, Routes::url( 'account' ) );
	}

	public static function handle_resend() {
		Forms::begin( 'resend_code' );
		if ( ! Forms::rate_limit( 'otp_resend|' . get_current_user_id(), 5, HOUR_IN_SECONDS ) ) {
			Forms::back( array( __( 'Too many codes requested. Try again in an hour.', 'sm-core' ) ) );
		}
		$sent = self::send_code( get_current_user_id(), 'email' === Forms::post( 'via' ) ? 'email' : '' );
		if ( is_wp_error( $sent ) ) {
			Forms::back( array( $sent->get_error_message() ) );
		}
		Forms::back( array(), self::sent_message( get_current_user_id() ) );
	}
}
