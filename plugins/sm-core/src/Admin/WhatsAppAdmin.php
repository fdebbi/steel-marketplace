<?php
/**
 * SM → Settings → « WhatsApp » (0.12.0): on/off, keys of Meta (encrypted),
 * webhook to copy, monthly cap and counter, templates (texts, sending to Meta
 * for validation, state per language), test message to a number.
 *
 * @package SM\Core
 */

namespace SM\Core\Admin;

use SM\Core\WhatsApp\WhatsApp;

defined( 'ABSPATH' ) || exit;

final class WhatsAppAdmin {

	const CAP = 'sm_manage_settings';

	public static function init() {
		add_action( 'admin_post_sm_whatsapp_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_sm_whatsapp_templates', array( __CLASS__, 'templates' ) );
		add_action( 'admin_post_sm_whatsapp_test', array( __CLASS__, 'test' ) );
	}

	private static function back( $msg, $ok = true ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'sm-settings', 'tab' => 'whatsapp', 'sm_wa' => rawurlencode( $msg ), 'sm_ok' => $ok ? 1 : 0 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function pill( $class, $text ) {
		return '<span class="sm-pill ' . esc_attr( $class ) . '">' . esc_html( $text ) . '</span>';
	}

	private static function state_pill( $st ) {
		$s = strtoupper( (string) ( $st['status'] ?? '' ) );
		if ( 'APPROVED' === $s ) {
			return self::pill( 'ok', __( 'Approved', 'sm-core' ) );
		}
		if ( 'REJECTED' === $s ) {
			return '<span class="sm-pill bad" title="' . esc_attr( (string) ( $st['reason'] ?? '' ) ) . '">' . esc_html__( 'Rejected', 'sm-core' ) . ( ! empty( $st['reason'] ) ? ' — ' . esc_html( $st['reason'] ) : '' ) . '</span>';
		}
		if ( '' === $s ) {
			return self::pill( '', __( 'Not sent', 'sm-core' ) );
		}
		return self::pill( 'warn', __( 'Pending', 'sm-core' ) );
	}

	public static function page() {
		$s  = WhatsApp::settings();
		$u  = WhatsApp::usage();
		$st = (array) get_option( WhatsApp::STATUSES, array() );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- message of a redirect.
		if ( isset( $_GET['sm_wa'] ) ) {
			echo '<div class="notice notice-' . ( ! empty( $_GET['sm_ok'] ) ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['sm_wa'] ) ) ) . '</p></div>';
		}
		// phpcs:enable
		if ( ! $s['on'] ) {
			$state = self::pill( '', __( 'Turned off', 'sm-core' ) );
		} elseif ( '' === $s['phone_id'] || '' === $s['token'] ) {
			$state = self::pill( 'bad', __( 'Keys missing: nothing is shown on the site', 'sm-core' ) );
		} elseif ( $s['tested'] ) {
			/* translators: %s: date. */
			$state = self::pill( 'ok', sprintf( __( 'Ready — test message received on %s', 'sm-core' ), wp_date( 'j M Y', (int) $s['tested'] ) ) );
		} else {
			$state = self::pill( 'warn', __( 'Ready — not tested yet', 'sm-core' ) );
		}
		echo '<p>' . esc_html__( 'WhatsApp alerts and verification codes through the official API of Meta (WhatsApp Business Platform). The e-mail is always sent too. Each delivered message is charged by Meta to ReuSteel.', 'sm-core' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sm_whatsapp_save' );
		echo '<input type="hidden" name="action" value="sm_whatsapp_save">';
		echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:2px 16px 8px;margin:0 0 12px"><h2>' . esc_html__( 'Connection to Meta', 'sm-core' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th>' . esc_html__( 'WhatsApp alerts and codes', 'sm-core' ) . '</th><td><label><input type="checkbox" name="wa[on]" value="1"' . checked( $s['on'], true, false ) . '> ' . esc_html__( 'Turned on', 'sm-core' ) . '</label> <span data-sm-wa-status>' . $state . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in pill().
		echo '<tr><th><label for="wa-phone">' . esc_html__( 'Phone number ID', 'sm-core' ) . '</label></th><td><input type="text" class="regular-text code" id="wa-phone" name="wa[phone_id]" value="' . esc_attr( $s['phone_id'] ) . '" autocomplete="off"></td></tr>';
		echo '<tr><th><label for="wa-waba">' . esc_html__( 'WhatsApp Business account ID', 'sm-core' ) . '</label></th><td><input type="text" class="regular-text code" id="wa-waba" name="wa[waba_id]" value="' . esc_attr( $s['waba_id'] ) . '" autocomplete="off"><p class="description">' . esc_html__( 'Needed to send the message templates to Meta and read their state.', 'sm-core' ) . '</p></td></tr>';
		foreach ( array( 'token' => __( 'Permanent access token', 'sm-core' ), 'app_secret' => __( 'App secret (signature of the webhook)', 'sm-core' ) ) as $k => $label ) {
			echo '<tr><th><label for="wa-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input type="password" class="regular-text code" id="wa-' . esc_attr( $k ) . '" name="wa[' . esc_attr( $k ) . ']" value="" placeholder="' . esc_attr( '' !== $s[ $k ] ? '••••••••••••  ' . __( '(saved — type to replace)', 'sm-core' ) : '' ) . '" autocomplete="new-password"><p class="description">' . esc_html__( 'Kept encrypted; never shown again.', 'sm-core' ) . '</p>';
			if ( '' !== $s[ $k ] ) {
				echo '<label><input type="checkbox" name="wa[' . esc_attr( $k ) . '_clear]" value="1"> ' . esc_html__( 'Delete the saved secret', 'sm-core' ) . '</label>';
			}
			echo '</td></tr>';
		}
		echo '<tr><th>' . esc_html__( 'Webhook to copy in Meta', 'sm-core' ) . '</th><td><code id="wa-hook" style="user-select:all;padding:4px 8px">' . esc_html( WhatsApp::webhook_url() ) . '</code> <button type="button" class="button button-small" data-sm-copy="wa-hook">' . esc_html__( 'Copy', 'sm-core' ) . '</button><br><span class="description">' . esc_html__( 'Verify token:', 'sm-core' ) . '</span> <code id="wa-vt" style="user-select:all;padding:4px 8px">' . esc_html( WhatsApp::verify_token() ) . '</code> <button type="button" class="button button-small" data-sm-copy="wa-vt">' . esc_html__( 'Copy', 'sm-core' ) . '</button><p class="description">' . esc_html__( 'Receives the state of the messages (failures) and the « STOP » of the users. Subscribe to the field « messages ».', 'sm-core' ) . '</p></td></tr>';
		echo '</tbody></table></div>';

		echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:2px 16px 8px;margin:0 0 12px"><h2>' . esc_html__( 'Cost', 'sm-core' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th><label for="wa-cap">' . esc_html__( 'Cap per month', 'sm-core' ) . '</label></th><td><input type="number" min="0" class="small-text" id="wa-cap" name="wa[cap]" value="' . esc_attr( (string) $s['cap'] ) . '"> ' . esc_html__( 'messages', 'sm-core' ) . '<p class="description">' . esc_html__( 'Beyond it, no more WhatsApp alerts until next month and the codes go by e-mail; you are warned at 80 %. 0 = no cap.', 'sm-core' ) . '</p></td></tr>';
		$used = $u['codes'] + $u['alerts'];
		/* translators: 1: messages this month, 2: cap, 3: codes, 4: alerts, 5: failures. */
		echo '<tr><th>' . esc_html__( 'This month', 'sm-core' ) . '</th><td data-sm-wa-usage>' . esc_html( sprintf( __( '%1$d / %2$s messages — codes: %3$d · alerts: %4$d · failures: %5$d', 'sm-core' ), $used, $s['cap'] ? number_format_i18n( $s['cap'] ) : '∞', $u['codes'], $u['alerts'], $u['failed'] ) ) . '</td></tr>';
		echo '</tbody></table></div>';

		echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:2px 16px 12px;margin:0 0 12px"><h2>' . esc_html__( 'Messages (templates validated by Meta)', 'sm-core' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Message', 'sm-core' ) . '</th><th>' . esc_html__( 'Template', 'sm-core' ) . '</th><th>FR</th><th>AR</th><th>EN</th><th>' . esc_html__( 'Send', 'sm-core' ) . '</th></tr></thead><tbody>';
		$rows = array( 'code' => array( __( 'Verification code (every new account)', 'sm-core' ), array(), WhatsApp::CODE ) ) + WhatsApp::groups();
		foreach ( $rows as $g => $def ) {
			$on = 'code' === $g ? $s['code'] : $s['groups'][ $g ];
			echo '<tr><td>' . esc_html( $def[0] ) . ( 'code' === $g ? '' : '<br><small>' . esc_html( 'mission' === $g ? __( 'Partner engineer, any plan', 'sm-core' ) : __( 'Paid plans', 'sm-core' ) ) . '</small>' ) . '</td><td><code>' . esc_html( $def[2] ) . '</code></td>';
			foreach ( WhatsApp::LANGS as $l ) {
				echo '<td data-sm-wa-tpl="' . esc_attr( $def[2] . '|' . $l ) . '">' . self::state_pill( $st[ $def[2] . '|' . $l ] ?? array() ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '<td><input type="checkbox" name="' . esc_attr( 'code' === $g ? 'wa[code]' : 'wa[groups][' . $g . ']' ) . '" value="1"' . checked( $on, true, false ) . '></td></tr>';
			if ( 'code' !== $g && isset( WhatsApp::default_texts()[ $g ] ) ) {
				echo '<tr><td colspan="6"><details><summary>' . esc_html__( 'Texts (FR, AR, EN)', 'sm-core' ) . '</summary><p class="description">' . esc_html__( '{{1}} = the subject of the alert (for example the reference and the product). A changed text is sent again to Meta for validation.', 'sm-core' ) . '</p>';
				foreach ( WhatsApp::LANGS as $l ) {
					$t = WhatsApp::text( $g, $l );
					echo '<p><strong>' . esc_html( strtoupper( $l ) ) . '</strong><br><textarea name="wa[texts][' . esc_attr( $g ) . '][' . esc_attr( $l ) . '][0]" rows="2" style="width:100%" dir="' . ( 'ar' === $l ? 'rtl' : 'ltr' ) . '">' . esc_textarea( $t[0] ) . '</textarea><input type="text" maxlength="25" name="wa[texts][' . esc_attr( $g ) . '][' . esc_attr( $l ) . '][1]" value="' . esc_attr( $t[1] ) . '" dir="' . ( 'ar' === $l ? 'rtl' : 'ltr' ) . '" title="' . esc_attr__( 'Button', 'sm-core' ) . '"></p>';
				}
				echo '</details></td></tr>';
			}
		}
		echo '</tbody></table></div>';
		submit_button();
		echo '</form>';

		echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:2px 16px 12px;margin:12px 0"><h2>' . esc_html__( 'Templates at Meta and test', 'sm-core' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
		wp_nonce_field( 'sm_whatsapp_templates' );
		echo '<input type="hidden" name="action" value="sm_whatsapp_templates"><button class="button" name="do" value="submit">' . esc_html__( 'Send the templates to Meta for validation', 'sm-core' ) . '</button> <button class="button" name="do" value="refresh">' . esc_html__( 'Refresh the state', 'sm-core' ) . '</button></form>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:12px">';
		wp_nonce_field( 'sm_whatsapp_test' );
		echo '<input type="hidden" name="action" value="sm_whatsapp_test"><label for="wa-test">' . esc_html__( 'Send a test message (a fictitious code) to', 'sm-core' ) . '</label> <input type="tel" id="wa-test" name="phone" placeholder="07 70 12 34 56" dir="ltr"> <button class="button">' . esc_html__( 'Send', 'sm-core' ) . '</button></form></div>';
		echo '<script>document.addEventListener("click",function(e){var b=e.target.closest("[data-sm-copy]");if(!b)return;var t=document.getElementById(b.getAttribute("data-sm-copy")).textContent;if(navigator.clipboard){navigator.clipboard.writeText(t).then(function(){var o=b.textContent;b.textContent="✓";setTimeout(function(){b.textContent=o},1500)},function(){})}});</script>';
	}

	public static function save() {
		check_admin_referer( 'sm_whatsapp_save' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( '', 403 );
		}
		$in = isset( $_POST['wa'] ) && is_array( $_POST['wa'] ) ? wp_unslash( $_POST['wa'] ) : array(); // phpcs:ignore WordPress.Security.ValidationSanitization.InputNotSanitized -- sanitized in save_settings().
		WhatsApp::save_settings( $in );
		self::back( __( 'Saved.', 'sm-core' ) );
	}

	public static function templates() {
		check_admin_referer( 'sm_whatsapp_templates' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( '', 403 );
		}
		if ( isset( $_POST['do'] ) && 'submit' === $_POST['do'] ) {
			list( $n, $errs ) = WhatsApp::submit_templates();
			/* translators: %d: number of templates. */
			$msg = sprintf( __( '%d templates sent to Meta for validation (usually a few minutes to a few hours).', 'sm-core' ), $n );
			self::back( $errs ? $msg . ' ' . implode( ' · ', array_slice( $errs, 0, 3 ) ) : $msg, ! $errs );
		}
		$r = WhatsApp::refresh_templates();
		self::back( is_wp_error( $r ) ? $r->get_error_message() : __( 'State of the templates read again.', 'sm-core' ), ! is_wp_error( $r ) && false !== $r );
	}

	public static function test() {
		check_admin_referer( 'sm_whatsapp_test' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( '', 403 );
		}
		$r = WhatsApp::test( isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '' );
		self::back( is_wp_error( $r ) ? $r->get_error_message() : __( 'Test message sent: check WhatsApp on this phone.', 'sm-core' ), ! is_wp_error( $r ) );
	}
}
