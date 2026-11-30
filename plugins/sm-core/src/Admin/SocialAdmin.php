<?php
/**
 * SM → Settings → « Google / Facebook sign-in » (0.11.0): turn each button
 * on or off, its two keys (secret kept encrypted, never shown), the return
 * address to copy, and a test with the administrator's own account.
 *
 * @package SM\Core
 */

namespace SM\Core\Admin;

use SM\Core\Accounts\Social;

defined( 'ABSPATH' ) || exit;

final class SocialAdmin {

	public static function init() {
		add_action( 'admin_post_sm_social_save', array( __CLASS__, 'save' ) );
	}

	/** Tabs of SM → Settings. */
	public static function tabs( $current ) {
		$tabs = array(
			'general' => __( 'General', 'sm-core' ),
			'social'   => __( 'Google / Facebook sign-in', 'sm-core' ),
			'whatsapp' => 'WhatsApp', // 0.12.0
		);
		echo '<nav class="nav-tab-wrapper" style="margin-bottom:12px">';
		foreach ( $tabs as $k => $label ) {
			$url = add_query_arg( array( 'page' => 'sm-settings', 'tab' => $k ), admin_url( 'admin.php' ) );
			echo '<a class="nav-tab' . ( $k === $current ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	private static function status( $p, array $s ) {
		if ( ! $s['on'] ) {
			return array( '', __( 'Turned off', 'sm-core' ) );
		}
		if ( '' === $s['id'] || '' === $s['secret'] ) {
			return array( 'bad', __( 'Keys missing: the button is not shown', 'sm-core' ) );
		}
		if ( $s['tested'] ) {
			/* translators: %s: date. */
			return array( 'ok', sprintf( __( 'Ready — tested on %s', 'sm-core' ), wp_date( 'j M Y', (int) $s['tested'] ) ) );
		}
		return array( 'warn', __( 'Ready — not tested yet', 'sm-core' ) );
	}

	public static function page() {
		$all   = Social::settings();
		$names = array(
			'google'   => array( __( 'Client ID', 'sm-core' ), __( 'Client secret', 'sm-core' ), 'Google Cloud Console', 'https://console.cloud.google.com/apis/credentials' ),
			'facebook' => array( __( 'App ID', 'sm-core' ), __( 'App secret', 'sm-core' ), 'Meta for Developers', 'https://developers.facebook.com/apps/' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- message of a redirect.
		if ( isset( $_GET['sm_test'] ) ) {
			$ok = ! empty( $_GET['sm_ok'] );
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['sm_test'] ) ) ) . '</p></div>';
		}
		// phpcs:enable
		echo '<p>' . esc_html__( 'Sign-up and sign-in in one click. A button is shown on the site only when it is turned on and its two keys are filled in. The person then completes the account (type, activities, wilaya, phone, terms).', 'sm-core' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sm_social_save' );
		echo '<input type="hidden" name="action" value="sm_social_save">';
		foreach ( Social::PROVIDERS as $p ) {
			$s  = $all[ $p ];
			$st = self::status( $p, $s );
			$n  = $names[ $p ];
			echo '<div style="background:#fff;border:1px solid #c3c4c7;padding:2px 16px 8px;margin:0 0 12px"><h2>' . esc_html( Social::label( $p ) ) . '</h2><table class="form-table" role="presentation"><tbody>';
			/* translators: %s: Google or Facebook. */
			echo '<tr><th>' . esc_html( sprintf( __( 'Sign-up and sign-in with %s', 'sm-core' ), Social::label( $p ) ) ) . '</th><td><label><input type="checkbox" name="social[' . esc_attr( $p ) . '][on]" value="1"' . checked( $s['on'], true, false ) . '> ' . esc_html__( 'Turned on', 'sm-core' ) . '</label> <span class="sm-pill ' . esc_attr( $st[0] ) . '" data-sm-social-status="' . esc_attr( $p ) . '">' . esc_html( $st[1] ) . '</span></td></tr>';
			echo '<tr><th><label for="sms-' . esc_attr( $p ) . '-id">' . esc_html( $n[0] ) . '</label></th><td><input type="text" class="regular-text code" id="sms-' . esc_attr( $p ) . '-id" name="social[' . esc_attr( $p ) . '][id]" value="' . esc_attr( $s['id'] ) . '" autocomplete="off" spellcheck="false"></td></tr>';
			echo '<tr><th><label for="sms-' . esc_attr( $p ) . '-secret">' . esc_html( $n[1] ) . '</label></th><td><input type="password" class="regular-text code" id="sms-' . esc_attr( $p ) . '-secret" name="social[' . esc_attr( $p ) . '][secret]" value="" placeholder="' . esc_attr( '' !== $s['secret'] ? '••••••••••••  ' . __( '(saved — type to replace)', 'sm-core' ) : '' ) . '" autocomplete="new-password">';
			echo '<p class="description">' . esc_html__( 'Kept encrypted; never shown again.', 'sm-core' ) . '</p>';
			if ( '' !== $s['secret'] ) {
				echo '<label><input type="checkbox" name="social[' . esc_attr( $p ) . '][clear]" value="1"> ' . esc_html__( 'Delete the saved secret', 'sm-core' ) . '</label>';
			}
			echo '</td></tr>';
			/* translators: %s: Google Cloud Console or Meta for Developers. */
			echo '<tr><th>' . esc_html( sprintf( __( 'Return address to copy in %s', 'sm-core' ), $n[2] ) ) . '</th><td><code style="user-select:all;display:inline-block;padding:4px 8px" id="sms-' . esc_attr( $p ) . '-uri">' . esc_html( Social::callback_url( $p ) ) . '</code> <button type="button" class="button button-small" data-sm-copy="sms-' . esc_attr( $p ) . '-uri">' . esc_html__( 'Copy', 'sm-core' ) . '</button>';
			echo '<p class="description"><a href="' . esc_url( $n[3] ) . '" target="_blank" rel="noopener">' . esc_html( $n[2] ) . '</a></p></td></tr>';
			if ( '' !== $s['id'] && '' !== $s['secret'] ) {
				echo '<tr><th>' . esc_html__( 'Test', 'sm-core' ) . '</th><td><a class="button" href="' . esc_url( Social::start_url( $p, 'test' ) ) . '">' . esc_html__( 'Test the keys with my account', 'sm-core' ) . '</a><p class="description">' . esc_html__( 'Opens the provider page, then comes back here with the result. No account is created or changed.', 'sm-core' ) . '</p></td></tr>';
			}
			echo '</tbody></table></div>';
		}
		submit_button();
		echo '</form>';
		echo '<script>document.addEventListener("click",function(e){var b=e.target.closest("[data-sm-copy]");if(!b)return;var t=document.getElementById(b.getAttribute("data-sm-copy")).textContent;var done=function(){var o=b.textContent;b.textContent="✓";setTimeout(function(){b.textContent=o},1500)};if(navigator.clipboard){navigator.clipboard.writeText(t).then(done,function(){})}else{done()}});</script>';
	}

	public static function save() {
		check_admin_referer( 'sm_social_save' );
		if ( ! current_user_can( 'sm_manage_settings' ) ) {
			wp_die( '', 403 );
		}
		$in = isset( $_POST['social'] ) && is_array( $_POST['social'] ) ? map_deep( wp_unslash( $_POST['social'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidationSanitization.InputNotSanitized
		Social::save_settings( $in );
		wp_safe_redirect( add_query_arg( array( 'page' => 'sm-settings', 'tab' => 'social', 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}
}
