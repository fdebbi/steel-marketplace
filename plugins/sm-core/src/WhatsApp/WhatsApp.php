<?php
/**
 * WhatsApp alerts and verification codes (0.12.0) through the official
 * WhatsApp Business Platform (Cloud API of Meta).
 *
 * - Turned on in SM → Settings → WhatsApp; nothing is shown on the site while
 *   it is off or its keys are missing (codes then go by e-mail).
 * - Verification code (authentication template) for every new account whose
 *   phone is an Algerian mobile; « Receive by e-mail » stays possible.
 * - Alerts (utility templates) only for the important notifications, only to
 *   people who ticked the box, never after « STOP », per group of alerts,
 *   and only when the plan allows it (filter sm_whatsapp_allowed; sm-subscriptions
 *   answers with the « WhatsApp alerts » box of the plans). A new mission for a
 *   partner engineer is always sent (24 hours to answer).
 * - A monthly cap (the administrators are warned at 80 %); the e-mail is always sent too.
 * - Webhook /sm-whatsapp/webhook/ : delivery failures and « STOP » / « START »,
 *   checked with the signature of Meta (app secret).
 * HTTP calls go through the filter sm_whatsapp_http (tests).
 *
 * @package SM\Core
 */

namespace SM\Core\WhatsApp;

use SM\Core\Accounts\Companies;
use SM\Core\Audit\AuditLog;
use SM\Core\I18n\Language;
use SM\Core\Mail\Mailer;
use SM\Core\Mail\Settings as MailSettings;
use SM\Core\Support\Crypto;

defined( 'ABSPATH' ) || exit;

final class WhatsApp {

	const OPTION    = 'sm_whatsapp';
	const USAGE     = 'sm_whatsapp_usage';
	const STATUSES  = 'sm_whatsapp_templates';
	const PATH      = 'sm-whatsapp';
	const VERSION   = 'v21.0';
	const OPTIN     = 'sm_wa_optin';
	const STOP      = 'sm_wa_stop';
	const OFF       = 'sm_wa_off';
	const LANGS     = array( 'fr', 'ar', 'en' );
	const CODE      = 'rs_code';

	/** @var array[] messages to send at the end of the request */
	private static $queue = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'route' ), 1 );
		add_action( 'sm_notification_created', array( __CLASS__, 'on_notification' ), 10, 4 );
		add_filter( 'sm_theme_data_whatsapp', array( __CLASS__, 'data' ), 10, 2 );
		add_action( 'sm_core_daily', array( __CLASS__, 'refresh_templates' ) );
	}

	/* ---- Groups of alerts and their templates ------------------------------- */

	/** group => [ label, notification types, template name ]. The code is apart. */
	public static function groups() {
		return apply_filters(
			'sm_whatsapp_groups',
			array(
				'offer_received' => array( __( 'New purchase or new offer on my listings', 'sm-core' ), array( 'trade.order', 'trade.offer', 'trade.countered' ), 'rs_offer_received' ),
				'offer_accepted' => array( __( 'Offer accepted (contact details available)', 'sm-core' ), array( 'trade.accepted', 'rfq.offer_accepted' ), 'rs_offer_accepted' ),
				'visit'          => array( __( 'Visit request and answer', 'sm-core' ), array( 'visit.requested', 'visit.accepted', 'visit.proposed', 'visit.refused', 'visit.confirmed' ), 'rs_visit' ),
				'rfq_offer'      => array( __( 'Offer received on my request for quotation', 'sm-core' ), array( 'rfq.offer_received' ), 'rs_rfq_offer' ),
				'mission'        => array( __( 'New mission (partner engineer)', 'sm-core' ), array( 'mission.offered' ), 'rs_mission' ),
				'plan'           => array( __( 'Plan activated or ending soon', 'sm-core' ), array( 'sub.paid', 'sub.ending' ), 'rs_plan' ),
			)
		);
	}

	/** Default texts of the alerts: group => lang => [ body ({{1}} = the subject of the notification), button ]. */
	public static function default_texts() {
		return array(
			'offer_received' => array(
				'fr' => array( '🔔 Nouvel achat ou nouvelle offre sur vos annonces ReuSteel : {{1}}. Répondez depuis votre compte.', 'Voir l’offre' ),
				'ar' => array( '🔔 طلب شراء أو عرض جديد على إعلاناتك في ReuSteel: {{1}}. ردّ من حسابك.', 'عرض العرض' ),
				'en' => array( '🔔 New purchase or new offer on your ReuSteel listings: {{1}}. Answer from your account.', 'See the offer' ),
			),
			'offer_accepted' => array(
				'fr' => array( '✅ Bonne nouvelle : {{1}}. Les coordonnées sont dans votre compte ReuSteel.', 'Voir la commande' ),
				'ar' => array( '✅ خبر سار: {{1}}. معلومات الاتصال موجودة في حسابك على ReuSteel.', 'عرض الطلب' ),
				'en' => array( '✅ Good news: {{1}}. The contact details are in your ReuSteel account.', 'See the order' ),
			),
			'visit'          => array(
				'fr' => array( '📅 Visite d’un bâtiment sur ReuSteel : {{1}}. Ouvrez votre compte pour la suite.', 'Ouvrir' ),
				'ar' => array( '📅 زيارة مبنى على ReuSteel: {{1}}. افتح حسابك للمتابعة.', 'فتح' ),
				'en' => array( '📅 Visit of a building on ReuSteel: {{1}}. Open your account for the next step.', 'Open' ),
			),
			'rfq_offer'      => array(
				'fr' => array( '📨 Nouvelle offre sur votre demande de devis ReuSteel : {{1}}. Comparez les offres dans votre compte.', 'Voir l’offre' ),
				'ar' => array( '📨 عرض جديد على طلب عرض الأسعار الخاص بك في ReuSteel: {{1}}. قارن العروض في حسابك.', 'عرض العرض' ),
				'en' => array( '📨 New offer on your ReuSteel request for quotation: {{1}}. Compare the offers in your account.', 'See the offer' ),
			),
			'mission'        => array(
				'fr' => array( '🛠️ Nouvelle mission proposée sur ReuSteel : {{1}}. Vous avez 24 heures pour répondre.', 'Voir la mission' ),
				'ar' => array( '🛠️ مهمة جديدة مقترحة على ReuSteel: {{1}}. لديك 24 ساعة للرد.', 'عرض المهمة' ),
				'en' => array( '🛠️ New mission offered on ReuSteel: {{1}}. You have 24 hours to answer.', 'See the mission' ),
			),
			'plan'           => array(
				'fr' => array( 'ReuSteel, votre abonnement : {{1}}. Les détails sont dans votre compte.', 'Mon abonnement' ),
				'ar' => array( 'ReuSteel، اشتراكك: {{1}}. التفاصيل موجودة في حسابك.', 'اشتراكي' ),
				'en' => array( 'ReuSteel, your plan: {{1}}. The details are in your account.', 'My plan' ),
			),
		);
	}

	public static function footer( $lang ) {
		return array(
			'fr' => 'Répondez STOP pour ne plus recevoir ces alertes.',
			'ar' => 'أرسل STOP لإيقاف هذه التنبيهات.',
			'en' => 'Reply STOP to stop these alerts.',
		)[ $lang ] ?? 'Reply STOP to stop these alerts.';
	}

	/** Text of an alert (the administrator's version, or the default one). */
	public static function text( $group, $lang ) {
		$saved = self::settings()['texts'][ $group ][ $lang ] ?? null;
		$def   = self::default_texts()[ $group ][ $lang ] ?? self::default_texts()[ $group ]['fr'];
		return is_array( $saved ) && '' !== trim( (string) ( $saved[0] ?? '' ) ) ? array( (string) $saved[0], '' !== trim( (string) ( $saved[1] ?? '' ) ) ? (string) $saved[1] : $def[1] ) : $def;
	}

	/* ---- Settings ------------------------------------------------------------ */

	public static function settings() {
		$s = wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array( 'on' => false, 'phone_id' => '', 'waba_id' => '', 'token' => '', 'app_secret' => '', 'verify_token' => '', 'cap' => 2000, 'groups' => array(), 'code' => true, 'texts' => array(), 'tested' => 0 )
		);
		foreach ( array_keys( self::groups() ) as $g ) {
			$s['groups'][ $g ] = ! isset( $s['groups'][ $g ] ) || ! empty( $s['groups'][ $g ] );
		}
		return $s;
	}

	public static function secret( $key ) {
		$v = self::settings()[ $key ] ?? '';
		return '' === $v ? '' : Crypto::decrypt( $v );
	}

	/** Verify token of the webhook (made once). */
	public static function verify_token() {
		$s = (array) get_option( self::OPTION, array() );
		if ( empty( $s['verify_token'] ) ) {
			$s['verify_token'] = 'rs-' . wp_generate_password( 24, false );
			update_option( self::OPTION, $s, false );
		}
		return $s['verify_token'];
	}

	/** Turned on and the number and token filled in. */
	public static function ready() {
		$s = self::settings();
		return $s['on'] && '' !== $s['phone_id'] && '' !== $s['token'];
	}

	/** @param array $in on, phone_id, waba_id, token, app_secret (empty = keep), cap, code, groups[], texts[group][lang][0|1] */
	public static function save_settings( array $in ) {
		$cur = (array) get_option( self::OPTION, array() );
		$s   = self::settings();
		$s['on']       = ! empty( $in['on'] );
		$s['phone_id'] = preg_replace( '/\D/', '', (string) ( $in['phone_id'] ?? '' ) );
		$s['waba_id']  = preg_replace( '/\D/', '', (string) ( $in['waba_id'] ?? '' ) );
		foreach ( array( 'token', 'app_secret' ) as $k ) {
			$v = preg_replace( '/\s+/', '', (string) ( $in[ $k ] ?? '' ) );
			if ( ! empty( $in[ $k . '_clear' ] ) ) {
				$s[ $k ] = '';
			} elseif ( '' !== $v ) {
				$s[ $k ] = Crypto::encrypt( $v );
			}
		}
		$s['cap']  = max( 0, (int) ( $in['cap'] ?? 2000 ) );
		$s['code'] = ! empty( $in['code'] );
		foreach ( array_keys( self::groups() ) as $g ) {
			$s['groups'][ $g ] = ! empty( $in['groups'][ $g ] );
		}
		$texts = array();
		foreach ( (array) ( $in['texts'] ?? array() ) as $g => $langs ) {
			if ( ! isset( self::groups()[ $g ] ) ) {
				continue;
			}
			foreach ( self::LANGS as $l ) {
				$body = trim( preg_replace( "/\s*\n\s*/", ' ', wp_strip_all_tags( (string) ( $langs[ $l ][0] ?? '' ) ) ) );
				$btn  = trim( wp_strip_all_tags( (string) ( $langs[ $l ][1] ?? '' ) ) );
				$def  = self::default_texts()[ $g ][ $l ];
				if ( ( '' !== $body && $body !== $def[0] && 1 === substr_count( $body, '{{1}}' ) ) || ( '' !== $btn && $btn !== $def[1] ) ) {
					$texts[ $g ][ $l ] = array( 1 === substr_count( $body, '{{1}}' ) ? $body : $def[0], mb_substr( '' !== $btn ? $btn : $def[1], 0, 25 ) );
				}
			}
		}
		$s['texts']        = $texts;
		$s['verify_token'] = $cur['verify_token'] ?? '';
		update_option( self::OPTION, $s, false );
		AuditLog::add( 'admin.whatsapp_settings', 'settings', 0, array( 'on' => $s['on'] ) );
	}

	/* ---- Usage and cap ------------------------------------------------------- */

	public static function usage() {
		$u = (array) get_option( self::USAGE, array() );
		if ( ( $u['month'] ?? '' ) !== gmdate( 'Y-m' ) ) {
			$u = array( 'month' => gmdate( 'Y-m' ), 'codes' => 0, 'alerts' => 0, 'failed' => 0, 'warned' => 0 );
		}
		return $u + array( 'codes' => 0, 'alerts' => 0, 'failed' => 0, 'warned' => 0 );
	}

	public static function count( $kind ) {
		$u          = self::usage();
		$u[ $kind ] = (int) ( $u[ $kind ] ?? 0 ) + 1;
		$cap        = (int) self::settings()['cap'];
		if ( $cap > 0 && ! $u['warned'] && ( $u['codes'] + $u['alerts'] ) >= 0.8 * $cap ) {
			$u['warned'] = 1;
			self::warn_admins( $u['codes'] + $u['alerts'], $cap );
		}
		update_option( self::USAGE, $u, false );
	}

	public static function cap_reached() {
		$cap = (int) self::settings()['cap'];
		$u   = self::usage();
		return $cap > 0 && ( $u['codes'] + $u['alerts'] ) >= $cap;
	}

	private static function warn_admins( $used, $cap ) {
		$lang = 'fr';
		foreach ( MailSettings::admin_emails() as $to ) {
			Language::with_language(
				$lang,
				static function () use ( $to, $lang, $used, $cap ) {
					/* translators: 1: messages sent, 2: monthly cap. */
					$body = sprintf( __( 'WhatsApp: %1$d messages sent this month out of a cap of %2$d. When the cap is reached, the alerts stop until next month and the codes go by e-mail. Change the cap in SM → Settings → WhatsApp.', 'sm-core' ), $used, $cap );
					Mailer::send( $to, $lang, __( 'WhatsApp: 80 % of the monthly cap', 'sm-core' ), '<p>' . esc_html( $body ) . '</p>', array( 'event' => 'whatsapp:cap' ) );
				}
			);
		}
	}

	/* ---- Numbers --------------------------------------------------------------- */

	/** Algerian mobile number as 213XXXXXXXXX ('' when it is not one). */
	public static function normalize( $phone ) {
		$d = preg_replace( '/\D/', '', (string) $phone );
		if ( preg_match( '/^0([567]\d{8})$/', $d, $m ) || preg_match( '/^(?:00)?213([567]\d{8})$/', $d, $m ) ) {
			return '213' . $m[1];
		}
		return '';
	}

	/** Mobile of an account: the phone of its company (kept up to date in the profile), else the one of the sign-up. */
	public static function user_phone( $user_id ) {
		$c = Companies::for_user( (int) $user_id );
		$n = $c ? self::normalize( $c->phone ) : '';
		return '' !== $n ? $n : self::normalize( get_user_meta( (int) $user_id, 'sm_phone', true ) );
	}

	/** +213 779 81 62 42 */
	public static function pretty( $n ) {
		return '' === $n ? '' : '+213 ' . substr( $n, 3, 3 ) . ' ' . substr( $n, 6, 2 ) . ' ' . substr( $n, 8, 2 ) . ' ' . substr( $n, 10, 2 );
	}

	/* ---- Calls to Meta ------------------------------------------------------- */

	/** @return array{code:int,body:string}|\WP_Error */
	private static function http( $method, $url, array $args = array() ) {
		$pre = apply_filters( 'sm_whatsapp_http', null, $method, $url, $args );
		if ( null !== $pre ) {
			return $pre;
		}
		$args += array( 'timeout' => 10, 'method' => $method );
		$r     = wp_remote_request( $url, $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'code' => (int) wp_remote_retrieve_response_code( $r ), 'body' => (string) wp_remote_retrieve_body( $r ) );
	}

	/** Call of the Graph API with the token. @return array|\WP_Error */
	public static function api( $method, $path, ?array $body = null ) {
		$args = array( 'headers' => array( 'Authorization' => 'Bearer ' . self::secret( 'token' ), 'Content-Type' => 'application/json' ) );
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$r = self::http( $method, 'https://graph.facebook.com/' . self::VERSION . '/' . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$j = json_decode( $r['body'], true );
		if ( $r['code'] < 200 || $r['code'] >= 300 || ! is_array( $j ) ) {
			$msg = is_array( $j ) && isset( $j['error']['message'] ) ? (string) $j['error']['message'] : 'HTTP ' . $r['code'];
			return new \WP_Error( 'sm_whatsapp_api', $msg, array( 'status' => $r['code'], 'body' => $j ) );
		}
		return $j;
	}

	/** Language of a template to send: the person's one if approved, else French. */
	private static function lang_for( $name, $lang ) {
		$st = (array) get_option( self::STATUSES, array() );
		if ( ! $st ) {
			return $lang; // States never read: try, Meta answers.
		}
		foreach ( array_unique( array( $lang, 'fr', 'en', 'ar' ) ) as $l ) {
			if ( 'APPROVED' === ( $st[ $name . '|' . $l ]['status'] ?? '' ) ) {
				return $l;
			}
		}
		return '';
	}

	/** Send an approved template. @return string|\WP_Error message id */
	public static function send_template( $to, $name, $lang, array $components, $kind ) {
		$l = self::lang_for( $name, $lang );
		if ( '' === $l ) {
			return new \WP_Error( 'sm_whatsapp_template', 'template not approved: ' . $name );
		}
		$r = self::api(
			'POST',
			self::settings()['phone_id'] . '/messages',
			array(
				'messaging_product' => 'whatsapp',
				'recipient_type'    => 'individual',
				'to'                => $to,
				'type'              => 'template',
				'template'          => array( 'name' => $name, 'language' => array( 'code' => $l ), 'components' => $components ),
			)
		);
		if ( is_wp_error( $r ) ) {
			self::count( 'failed' );
			AuditLog::add( 'whatsapp.failed', 'settings', 0, array( 'template' => $name, 'error' => mb_substr( $r->get_error_message(), 0, 200 ) ) );
			return $r;
		}
		self::count( $kind );
		return (string) ( $r['messages'][0]['id'] ?? '' );
	}

	/* ---- Verification code --------------------------------------------------- */

	/** The code can go by WhatsApp to this account. */
	public static function code_ready( $user_id ) {
		$s = self::settings();
		return self::ready() && $s['code'] && ! self::cap_reached() && '' !== self::user_phone( $user_id );
	}

	/** @return true|\WP_Error */
	public static function send_code( $user_id, $code ) {
		$to = self::user_phone( $user_id );
		if ( '' === $to ) {
			return new \WP_Error( 'sm_whatsapp_phone', 'no mobile' );
		}
		$r = self::send_template(
			$to,
			self::CODE,
			Language::user_language( $user_id ),
			array(
				array( 'type' => 'body', 'parameters' => array( array( 'type' => 'text', 'text' => (string) $code ) ) ),
				array( 'type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => array( array( 'type' => 'text', 'text' => (string) $code ) ) ),
			),
			'codes'
		);
		return is_wp_error( $r ) ? $r : true;
	}

	/* ---- Alerts ------------------------------------------------------------------ */

	public static function group_of( $type ) {
		foreach ( self::groups() as $g => $def ) {
			if ( in_array( $type, $def[1], true ) ) {
				return $g;
			}
		}
		return '';
	}

	/** Groups a person can choose (engineer: missions; others: the rest). */
	public static function user_groups( $user_id ) {
		$c   = Companies::for_user( (int) $user_id );
		$eng = $c && 'engineer' === $c->account_class;
		$out = array();
		foreach ( self::groups() as $g => $def ) {
			if ( self::settings()['groups'][ $g ] && ( 'mission' === $g ) === $eng ) {
				$out[ $g ] = $def[0];
			}
		}
		return $out;
	}

	/** The plan allows the alerts (missions of engineers always). */
	public static function allowed( $user_id, $group = '' ) {
		$c = Companies::for_user( (int) $user_id );
		if ( 'mission' === $group || ( $c && 'engineer' === $c->account_class ) ) {
			return true;
		}
		return (bool) apply_filters( 'sm_whatsapp_allowed', true, $c, $group );
	}

	/** Why an alert would not be sent ('' = it is sent). */
	public static function refusal( $user_id, $group ) {
		$s = self::settings();
		if ( ! self::ready() ) {
			return 'off';
		}
		if ( empty( $s['groups'][ $group ] ) ) {
			return 'group';
		}
		if ( self::cap_reached() ) {
			return 'cap';
		}
		if ( ! get_user_meta( $user_id, self::OPTIN, true ) || get_user_meta( $user_id, self::STOP, true ) ) {
			return 'optin';
		}
		if ( in_array( $group, (array) get_user_meta( $user_id, self::OFF, true ), true ) ) {
			return 'user';
		}
		if ( '' === self::user_phone( $user_id ) ) {
			return 'phone';
		}
		if ( ! self::allowed( $user_id, $group ) ) {
			return 'plan';
		}
		return '';
	}

	/** Hooked on sm_notification_created: queue the WhatsApp alert of an important notification. */
	public static function on_notification( $user_id, $type, $payload, $def ) {
		$group = self::group_of( $type );
		if ( '' === $group || ! is_array( $def ) || '' !== self::refusal( (int) $user_id, $group ) ) {
			return;
		}
		$lang = Language::user_language( (int) $user_id );
		list( $param, $link ) = Language::with_language(
			$lang,
			static fn() => array(
				(string) ( $def['subject'] )( (array) $payload ),
				! empty( $def['link'] ) ? (string) ( $def['link'] )( (array) $payload ) : '',
			)
		);
		self::queue( (int) $user_id, $group, $param, $link, $lang );
	}

	/** Part of the link after the address of the site (the button of the template adds it). */
	public static function suffix( $link ) {
		$home = untrailingslashit( (string) get_option( 'home' ) ) . '/';
		return 0 === strpos( (string) $link, $home ) ? substr( $link, strlen( $home ) ) : 'compte/';
	}

	public static function queue( $user_id, $group, $param, $link, $lang ) {
		if ( ! self::$queue ) {
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );
		}
		$param                   = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $param, ENT_QUOTES, 'UTF-8' ) ) ) );
		// One message per number (members of a company share its phone).
		self::$queue[ self::user_phone( $user_id ) . '|' . $group . '|' . md5( $param ) ] = array( $user_id, $group, mb_substr( '' !== $param ? $param : '—', 0, 180 ), self::suffix( $link ), $lang );
	}

	/** Messages of the request, sent after the answer to the browser. */
	public static function flush() {
		$q           = self::$queue;
		self::$queue = array();
		if ( ! $q ) {
			return;
		}
		if ( function_exists( 'fastcgi_finish_request' ) && ! defined( 'WP_CLI' ) ) {
			fastcgi_finish_request();
		}
		foreach ( $q as $m ) {
			self::send_alert( ...$m );
		}
	}

	/** @return string|\WP_Error */
	public static function send_alert( $user_id, $group, $param, $suffix, $lang ) {
		if ( self::cap_reached() ) {
			return new \WP_Error( 'sm_whatsapp_cap', 'cap' );
		}
		return self::send_template(
			self::user_phone( $user_id ),
			self::groups()[ $group ][2],
			$lang,
			array(
				array( 'type' => 'body', 'parameters' => array( array( 'type' => 'text', 'text' => $param ) ) ),
				array( 'type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => array( array( 'type' => 'text', 'text' => $suffix ) ) ),
			),
			'alerts'
		);
	}

	/* ---- Templates at Meta ------------------------------------------------------ */

	/** The template definitions sent to Meta: name|lang => payload. */
	public static function template_payloads() {
		$home = untrailingslashit( (string) get_option( 'home' ) );
		$out  = array();
		foreach ( self::LANGS as $l ) {
			$out[ self::CODE . '|' . $l ] = array(
				'name'       => self::CODE,
				'language'   => $l,
				'category'   => 'AUTHENTICATION',
				'components' => array(
					array( 'type' => 'BODY', 'add_security_recommendation' => true ),
					array( 'type' => 'FOOTER', 'code_expiration_minutes' => 10 ),
					array( 'type' => 'BUTTONS', 'buttons' => array( array( 'type' => 'OTP', 'otp_type' => 'COPY_CODE', 'text' => array( 'fr' => 'Copier le code', 'ar' => 'نسخ الرمز', 'en' => 'Copy code' )[ $l ] ) ) ),
				),
			);
			foreach ( self::groups() as $g => $def ) {
				if ( ! isset( self::default_texts()[ $g ] ) ) {
					continue;
				}
				$t                          = self::text( $g, $l );
				$out[ $def[2] . '|' . $l ] = array(
					'name'       => $def[2],
					'language'   => $l,
					'category'   => 'UTILITY',
					'components' => array(
						array( 'type' => 'BODY', 'text' => $t[0], 'example' => array( 'body_text' => array( array( 'ACH-2026-00012 · IPE 200' ) ) ) ),
						array( 'type' => 'FOOTER', 'text' => self::footer( $l ) ),
						array( 'type' => 'BUTTONS', 'buttons' => array( array( 'type' => 'URL', 'text' => $t[1], 'url' => $home . '/{{1}}', 'example' => array( $home . '/compte/' ) ) ) ),
					),
				);
			}
		}
		return $out;
	}

	/** Send the templates not yet known by Meta for validation. @return array [ sent, errors[] ] */
	public static function submit_templates() {
		$waba = self::settings()['waba_id'];
		if ( '' === $waba ) {
			return array( 0, array( __( 'Fill in the WhatsApp Business account ID first.', 'sm-core' ) ) );
		}
		self::refresh_templates();
		$st   = (array) get_option( self::STATUSES, array() );
		$sent = 0;
		$errs = array();
		foreach ( self::template_payloads() as $key => $payload ) {
			if ( isset( $st[ $key ] ) && 'REJECTED' !== $st[ $key ]['status'] ) {
				continue;
			}
			$r = self::api( 'POST', $waba . '/message_templates', $payload );
			if ( is_wp_error( $r ) ) {
				$errs[] = $key . ' : ' . $r->get_error_message();
				continue;
			}
			$st[ $key ] = array( 'status' => strtoupper( (string) ( $r['status'] ?? 'PENDING' ) ), 'reason' => '' );
			++$sent;
		}
		update_option( self::STATUSES, $st, false );
		return array( $sent, $errs );
	}

	/** Read the state of the templates at Meta (approved, pending, rejected). */
	public static function refresh_templates() {
		$s = self::settings();
		if ( '' === $s['waba_id'] || '' === $s['token'] ) {
			return false;
		}
		$r = self::api( 'GET', $s['waba_id'] . '/message_templates?fields=name,language,status,rejected_reason&limit=200' );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$names = array_merge( array( self::CODE ), array_column( self::groups(), 2 ) );
		$st    = array();
		foreach ( (array) ( $r['data'] ?? array() ) as $t ) {
			if ( in_array( $t['name'] ?? '', $names, true ) ) {
				$st[ $t['name'] . '|' . substr( (string) $t['language'], 0, 2 ) ] = array( 'status' => (string) $t['status'], 'reason' => (string) ( $t['rejected_reason'] ?? '' ) );
			}
		}
		update_option( self::STATUSES, $st, false );
		return true;
	}

	/** Test by the administrator: a (fictitious) code to a number. @return true|\WP_Error */
	public static function test( $phone ) {
		$to = self::normalize( $phone );
		if ( '' === $to ) {
			return new \WP_Error( 'sm_whatsapp_phone', __( 'Enter an Algerian mobile number (05, 06 or 07).', 'sm-core' ) );
		}
		$r = self::send_template(
			$to,
			self::CODE,
			'fr',
			array(
				array( 'type' => 'body', 'parameters' => array( array( 'type' => 'text', 'text' => '123456' ) ) ),
				array( 'type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => array( array( 'type' => 'text', 'text' => '123456' ) ) ),
			),
			'codes'
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$s           = (array) get_option( self::OPTION, array() );
		$s['tested'] = time();
		update_option( self::OPTION, $s, false );
		return true;
	}

	/* ---- Webhook --------------------------------------------------------------- */

	public static function webhook_url() {
		return untrailingslashit( (string) get_option( 'home' ) ) . '/' . self::PATH . '/webhook/';
	}

	public static function route() {
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = rtrim( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		if ( ! preg_match( '#^' . preg_quote( $base, '#' ) . '/' . self::PATH . '/webhook/?$#', $path ) ) {
			return;
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Meta checks with the verify token and the signature.
		if ( 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			$mode  = isset( $_GET['hub_mode'] ) ? sanitize_text_field( wp_unslash( $_GET['hub_mode'] ) ) : '';
			$token = isset( $_GET['hub_verify_token'] ) ? sanitize_text_field( wp_unslash( $_GET['hub_verify_token'] ) ) : '';
			if ( 'subscribe' === $mode && '' !== $token && hash_equals( self::verify_token(), $token ) ) {
				status_header( 200 );
				echo esc_html( preg_replace( '/[^A-Za-z0-9_-]/', '', isset( $_GET['hub_challenge'] ) ? wp_unslash( $_GET['hub_challenge'] ) : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
				exit;
			}
			status_header( 403 );
			exit;
		}
		// phpcs:enable
		$raw    = (string) file_get_contents( 'php://input' );
		$sig    = isset( $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ) ) : '';
		$secret = self::secret( 'app_secret' );
		if ( '' === $secret || ! hash_equals( 'sha256=' . hash_hmac( 'sha256', $raw, $secret ), $sig ) ) {
			status_header( 403 );
			exit;
		}
		self::handle_webhook( (array) json_decode( $raw, true ) );
		status_header( 200 );
		echo 'ok';
		exit;
	}

	/** Delivery failures, « STOP » and « START » sent by the people. */
	public static function handle_webhook( array $data ) {
		foreach ( (array) ( $data['entry'] ?? array() ) as $entry ) {
			foreach ( (array) ( $entry['changes'] ?? array() ) as $ch ) {
				$v = (array) ( $ch['value'] ?? array() );
				foreach ( (array) ( $v['statuses'] ?? array() ) as $st ) {
					if ( 'failed' === ( $st['status'] ?? '' ) ) {
						self::count( 'failed' );
					}
				}
				foreach ( (array) ( $v['messages'] ?? array() ) as $m ) {
					$word = mb_strtoupper( trim( (string) ( $m['text']['body'] ?? $m['button']['text'] ?? '' ) ) );
					$stop = in_array( $word, array( 'STOP', 'ARRET', 'ARRÊT', 'توقف', 'إيقاف' ), true );
					if ( ! $stop && ! in_array( $word, array( 'START', 'REPRENDRE' ), true ) ) {
						continue;
					}
					foreach ( self::users_of( self::normalize( '+' . ( $m['from'] ?? '' ) ) ) as $uid ) {
						if ( $stop ) {
							update_user_meta( $uid, self::STOP, time() );
						} else {
							delete_user_meta( $uid, self::STOP );
						}
						AuditLog::add( $stop ? 'whatsapp.stop' : 'whatsapp.start', 'user', $uid, array(), $uid );
					}
				}
			}
		}
	}

	/** Accounts with this number (among those who chose WhatsApp). */
	private static function users_of( $number ) {
		if ( '' === $number ) {
			return array();
		}
		$out = array();
		foreach ( get_users( array( 'meta_key' => self::OPTIN, 'fields' => 'ID', 'number' => 2000 ) ) as $id ) { // phpcs:ignore WordPress.DB.SlowDBQuery
			if ( self::user_phone( (int) $id ) === $number ) {
				$out[] = (int) $id;
			}
		}
		return $out;
	}

	/* ---- Account ---------------------------------------------------------------- */

	/** Box « WhatsApp » of the sign-up: shown when the alerts can be sent. */
	public static function signup_box() {
		return self::ready() && in_array( true, self::settings()['groups'], true );
	}

	/** Choices of the settings page (form settings_save). */
	public static function save_prefs( $user_id ) {
		if ( ! self::ready() || ! isset( $_POST['wa_shown'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked by Forms::begin().
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification
		$on   = ! empty( $_POST['wa_optin'] );
		$keep = isset( $_POST['wa_alerts'] ) && is_array( $_POST['wa_alerts'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['wa_alerts'] ) ) : array();
		// phpcs:enable
		$was = (bool) get_user_meta( $user_id, self::OPTIN, true );
		if ( $on ) {
			update_user_meta( $user_id, self::OPTIN, time() );
			delete_user_meta( $user_id, self::STOP );
		} else {
			delete_user_meta( $user_id, self::OPTIN );
		}
		update_user_meta( $user_id, self::OFF, array_values( array_diff( array_keys( self::user_groups( $user_id ) ), $keep ) ) );
		if ( $was !== $on ) {
			AuditLog::add( $on ? 'whatsapp.optin' : 'whatsapp.optout', 'user', $user_id, array(), $user_id );
		}
	}

	/** sm_theme_data( 'whatsapp' ): state for the account settings and the sign-up. */
	public static function data( $r, $args ) {
		if ( ! self::ready() ) {
			return array( 'ready' => false );
		}
		$out = array( 'ready' => true, 'signup' => self::signup_box() );
		if ( ! is_user_logged_in() ) {
			return $out;
		}
		$uid    = get_current_user_id();
		$groups = self::user_groups( $uid );
		$off    = (array) get_user_meta( $uid, self::OFF, true );
		$alerts = array();
		foreach ( $groups as $g => $label ) {
			$alerts[] = array( 'key' => $g, 'label' => $label, 'on' => ! in_array( $g, $off, true ) );
		}
		$phone = self::user_phone( $uid );
		return $out + array(
			'allowed'  => self::allowed( $uid, isset( $groups['mission'] ) ? 'mission' : '' ),
			'optin'    => (bool) get_user_meta( $uid, self::OPTIN, true ) && ! get_user_meta( $uid, self::STOP, true ),
			'stopped'  => (bool) get_user_meta( $uid, self::STOP, true ),
			'phone'    => self::pretty( $phone ),
			'mobile'   => '' !== $phone,
			'verified' => '' !== $phone && get_user_meta( $uid, 'sm_wa_verified', true ) === $phone,
			'alerts'   => $alerts,
		);
	}
}
