<?php
/**
 * wp-admin screens: Steel Marketplace menu.
 *
 *  - Overview          counts and shortcuts
 *  - Accounts          one tab per type (companies, professionals, partner engineers, clients),
 *                      detail (level, status, activities, documents, message to the member)
 *  - Verifications     pending queue with approve / reject
 *  - Rights            activity x capability matrix + minimum verification levels
 *  - Wilayas           reference list (names, active)
 *  - Settings          language, verification channel, limits
 *  - Activity journal (MailAdmin)
 *
 * @package SM\Core
 */

namespace SM\Core\Admin;

use SM\Core\Accounts\Companies;
use SM\Core\Accounts\PhoneVerification;
use SM\Core\Accounts\Wilayas;
use SM\Core\Audit\AuditLog;
use SM\Core\I18n\Language;
use SM\Core\Permissions\Permissions;
use SM\Core\Verification\Verifications;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_sm_admin_company', array( __CLASS__, 'save_company' ) );
		add_action( 'admin_post_sm_admin_message', array( __CLASS__, 'send_message' ) ); // 0.15.0
		add_action( 'admin_post_sm_admin_cover_remove', array( __CLASS__, 'remove_cover' ) ); // 0.16.0
		add_action( 'admin_post_sm_admin_decide', array( __CLASS__, 'save_decision' ) );
		add_action( 'admin_post_sm_admin_rights', array( __CLASS__, 'save_rights' ) );
		add_action( 'admin_post_sm_admin_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_enqueue_scripts', static function ( $hook ) {
			if ( false !== strpos( (string) $hook, 'sm-settings' ) ) {
				wp_enqueue_media(); // 0.13.0: default profile images.
			}
		} );
		add_action( 'admin_post_sm_admin_wilayas', array( __CLASS__, 'save_wilayas' ) );
		add_action( 'admin_head', array( __CLASS__, 'styles' ) );
	}

	public static function menu() {
		$pending = count( Verifications::pending() );
		$badge   = $pending ? ' <span class="awaiting-mod">' . (int) $pending . '</span>' : '';
		add_menu_page( sm_brand_name(), sm_brand_name() . $badge, 'sm_moderate', 'sm-core', array( __CLASS__, 'page_overview' ), 'dashicons-building', 3 );
		add_submenu_page( 'sm-core', __( 'Overview', 'sm-core' ), __( 'Overview', 'sm-core' ), 'sm_moderate', 'sm-core', array( __CLASS__, 'page_overview' ) );
		add_submenu_page( 'sm-core', __( 'Accounts', 'sm-core' ), __( 'Accounts', 'sm-core' ), 'sm_moderate', 'sm-companies', array( __CLASS__, 'page_companies' ) );
		add_submenu_page( 'sm-core', __( 'Verifications', 'sm-core' ), __( 'Verifications', 'sm-core' ) . $badge, 'sm_moderate', 'sm-verifications', array( __CLASS__, 'page_verifications' ) );
		add_submenu_page( 'sm-core', __( 'Types and categories', 'sm-core' ), __( 'Types and categories', 'sm-core' ), 'sm_manage_settings', Terms::PAGE, array( Terms::class, 'page' ) );
		add_submenu_page( 'sm-core', __( 'Rights', 'sm-core' ), __( 'Rights', 'sm-core' ), 'sm_manage_settings', 'sm-rights', array( __CLASS__, 'page_rights' ) );
		add_submenu_page( 'sm-core', __( 'Wilayas', 'sm-core' ), __( 'Wilayas', 'sm-core' ), 'sm_manage_settings', 'sm-wilayas', array( __CLASS__, 'page_wilayas' ) );
		add_submenu_page( 'sm-core', __( 'Settings', 'sm-core' ), __( 'Settings', 'sm-core' ), 'sm_manage_settings', 'sm-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( 'sm-core', __( 'Activity journal', 'sm-core' ), __( 'Activity journal', 'sm-core' ), 'sm_manage_settings', 'sm-audit', array( MailAdmin::class, 'page_activity' ) );
	}

	public static function styles() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'sm-' ) && 'toplevel_page_sm-core' !== $screen->id ) {
			return;
		}
		echo '<style>.sm-admin .sm-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin:16px 0}.sm-admin .sm-cards div{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px}.sm-admin .sm-cards strong{display:block;font-size:28px;line-height:1.2}.sm-admin .sm-matrix th,.sm-admin .sm-matrix td{text-align:center}.sm-admin .sm-matrix th:first-child,.sm-admin .sm-matrix td:first-child{text-align:start}.sm-admin .sm-lock{color:#b32d2e}.sm-admin .sm-pill{display:inline-block;padding:1px 8px;border-radius:999px;background:#f0f0f1;font-size:12px}.sm-admin .sm-pill.ok{background:#d1fae5;color:#065f46}.sm-admin .sm-pill.warn{background:#fef3c7;color:#92400e}.sm-admin .sm-pill.bad{background:#fee2e2;color:#991b1b}.sm-admin .sm-account-tabs{margin-bottom:12px}.sm-admin .sm-count{display:inline-block;min-width:18px;padding:0 6px;border-radius:9px;background:#dcdcde;font-size:12px;font-weight:400;text-align:center}.sm-admin .sm-crumb{margin:8px 0 0}.sm-admin .sm-box{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;max-width:760px}.sm-admin .sm-plan-until{display:block;font-size:12px;color:#646970}</style>';
	}

	private static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['sm_sent'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Message sent.', 'sm-core' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'sm-core' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['sm_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['sm_error'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
	}

	private static function level_pill( $level ) {
		$labels = self::level_labels();
		$class  = $level >= 2 ? 'ok' : ( 1 === (int) $level ? 'warn' : '' );
		return '<span class="sm-pill ' . esc_attr( $class ) . '">' . esc_html( $labels[ (int) $level ] ?? $level ) . '</span>';
	}

	public static function level_labels() {
		return array(
			0 => __( '0 — E-mail only', 'sm-core' ),
			1 => __( '1 — Contact verified', 'sm-core' ),
			2 => __( '2 — Verified business', 'sm-core' ),
			3 => __( '3 — Verified engineer', 'sm-core' ),
		);
	}

	private static function class_label( $class ) {
		return Companies::class_label( $class );
	}

	public static function page_overview() {
		global $wpdb;
		$count = static fn( $sql ) => (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
		$c     = sm_table( 'companies' );
		echo '<div class="wrap sm-admin"><h1>' . esc_html( sm_brand_name() ) . '</h1>';
		echo '<div class="sm-cards">';
		foreach ( Companies::class_labels() as $k => $l ) {
			printf( '<div><span>%s</span><strong>%d</strong></div>', esc_html( $l ), $count( $wpdb->prepare( "SELECT COUNT(*) FROM $c WHERE account_class=%s AND deleted_at IS NULL", $k ) ) ); // phpcs:ignore
		}
		printf( '<div><span>%s</span><strong>%d</strong></div>', esc_html__( 'Verified (level 2+)', 'sm-core' ), $count( "SELECT COUNT(*) FROM $c WHERE verification_level>=2 AND deleted_at IS NULL" ) ); // phpcs:ignore
		printf( '<div><span>%s</span><strong>%d</strong></div>', esc_html__( 'Verifications to review', 'sm-core' ), count( Verifications::pending() ) );
		printf( '<div><span>%s</span><strong>%d</strong></div>', esc_html__( 'Enquiries (30 days)', 'sm-core' ), $count( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . sm_table( 'enquiries' ) . ' WHERE created_at > %s', gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) ) ); // phpcs:ignore
		echo '</div>';
		if ( ! PhoneVerification::sms_provider() && ! \SM\Core\WhatsApp\WhatsApp::ready() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'No SMS gateway is configured: verification codes are sent by e-mail. Make sure the site can send e-mails (Hostinger: create the mailbox and set up SMTP).', 'sm-core' ) . '</p></div>';
		}
		echo '<h2>' . esc_html__( 'Modules', 'sm-core' ) . '</h2><table class="widefat striped" style="max-width:600px"><tbody>';
		foreach ( \SM\Core\Modules::instance()->all() as $slug => $m ) {
			printf( '<tr><td><code>%s</code></td><td>%s</td><td>%s</td></tr>', esc_html( $slug ), esc_html( $m['version'] ), empty( $m['error'] ) ? '<span class="sm-pill ok">OK</span>' : '<span class="sm-pill bad">' . esc_html( $m['error'] ) . '</span>' );
		}
		echo '</tbody></table></div>';
	}

	/** Tabs of the page « Accounts » (0.15.0): one per type of account. */
	public static function account_tabs() {
		return array(
			'company'      => __( 'Companies', 'sm-core' ),
			'professional' => __( 'Professionals', 'sm-core' ),
			'engineer'     => __( 'Partner engineers', 'sm-core' ),
			'client'       => __( 'Clients', 'sm-core' ),
		);
	}

	/** URL of a tab of the page « Accounts ». */
	public static function accounts_url( $class = 'company', array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => 'sm-companies', 'class' => $class ), $args ), admin_url( 'admin.php' ) );
	}

	public static function page_companies() {
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['company'] ) || ! empty( $_GET['id'] ) ) { // 0.15.0: « id » too (links of the e-mails and of SM Engineering).
			self::page_company( absint( $_GET['company'] ?? $_GET['id'] ) );
			return;
		}
		$tabs   = self::account_tabs();
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$class  = isset( $_GET['class'] ) ? sanitize_key( wp_unslash( $_GET['class'] ) ) : '';
		$class  = isset( $tabs[ $class ] ) ? $class : 'company';
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$paged  = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 );
		// phpcs:enable
		$args = array( 'search' => $search, 'class' => $class, 'status' => $status, 'per_page' => 30, 'page' => $paged );
		/**
		 * Other extensions narrow the list (SM Subscriptions: filter by plan) with the ids / exclude_ids arguments.
		 *
		 * @param array  $args  Arguments of Companies::query().
		 * @param string $class Tab shown.
		 */
		$args    = (array) apply_filters( 'sm_admin_accounts_query', $args, $class );
		$result  = Companies::query( $args );
		$labels  = Companies::activity_labels();
		/** Columns added by other extensions after « Verification »: key => title. */
		$extra   = (array) apply_filters( 'sm_admin_accounts_columns', array(), $class );
		$t       = sm_table( 'companies' );
		$counts  = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
		foreach ( (array) $wpdb->get_results( "SELECT account_class, COUNT(*) AS n FROM $t WHERE deleted_at IS NULL GROUP BY account_class" ) as $r ) {
			$counts[ $r->account_class ] = (int) $r->n;
		}

		echo '<div class="wrap sm-admin"><h1>' . esc_html__( 'Accounts', 'sm-core' ) . '</h1>';
		self::notice();
		echo '<nav class="nav-tab-wrapper sm-account-tabs">';
		foreach ( $tabs as $k => $l ) {
			printf( '<a href="%s" class="nav-tab%s">%s <span class="sm-count">%s</span></a>', esc_url( self::accounts_url( $k ) ), $k === $class ? ' nav-tab-active' : '', esc_html( $l ), esc_html( number_format_i18n( $counts[ $k ] ?? 0 ) ) );
		}
		echo '</nav>';
		echo '<form method="get"><input type="hidden" name="page" value="sm-companies"><input type="hidden" name="class" value="' . esc_attr( $class ) . '"><p class="search-box">';
		/** Filters added by other extensions (selects named like their query argument). */
		do_action( 'sm_admin_accounts_filters', $class );
		echo '<select name="status"><option value="">' . esc_html__( 'All statuses', 'sm-core' ) . '</option><option value="active"' . selected( $status, 'active', false ) . '>' . esc_html__( 'Active', 'sm-core' ) . '</option><option value="suspended"' . selected( $status, 'suspended', false ) . '>' . esc_html__( 'Suspended', 'sm-core' ) . '</option></select> ';
		echo '<input type="search" name="s" value="' . esc_attr( $search ) . '"> <button class="button">' . esc_html__( 'Filter', 'sm-core' ) . '</button></p></form>';
		$head = '<th>' . esc_html__( 'Name', 'sm-core' ) . '</th>';
		if ( in_array( $class, array( 'company', 'professional' ), true ) ) {
			$head .= '<th>' . esc_html__( 'Activities', 'sm-core' ) . '</th>';
		}
		$head .= '<th>' . esc_html__( 'Wilaya', 'sm-core' ) . '</th><th>' . esc_html__( 'Verification', 'sm-core' ) . '</th>';
		foreach ( $extra as $title ) {
			$head .= '<th>' . esc_html( $title ) . '</th>';
		}
		$head .= '<th>' . esc_html__( 'Status', 'sm-core' ) . '</th><th>' . esc_html__( 'Created', 'sm-core' ) . '</th>';
		$cols  = substr_count( $head, '<th>' );
		echo '<table class="widefat striped"><thead><tr>' . $head . '</tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput
		if ( ! $result['items'] ) {
			echo '<tr><td colspan="' . (int) $cols . '">' . esc_html__( 'No account here yet.', 'sm-core' ) . '</td></tr>';
		}
		foreach ( $result['items'] as $c ) {
			echo '<tr><td><strong><a href="' . esc_url( admin_url( 'admin.php?page=sm-companies&company=' . $c->id ) ) . '">' . esc_html( $c->name ) . '</a></strong><br><code>' . esc_html( $c->slug ) . '</code></td>';
			if ( in_array( $class, array( 'company', 'professional' ), true ) ) {
				echo '<td>' . esc_html( implode( ', ', array_map( static fn( $a ) => $labels[ $a ] ?? $a, $c->activities ) ) ) . '</td>';
			}
			echo '<td>' . esc_html( $c->wilaya . ' ' . Wilayas::name( $c->wilaya, 'fr' ) ) . '</td><td>' . self::level_pill( (int) $c->verification_level ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
			foreach ( array_keys( $extra ) as $key ) {
				echo '<td>' . wp_kses_post( (string) apply_filters( 'sm_admin_accounts_cell', '', $key, $c ) ) . '</td>';
			}
			echo '<td>' . ( 'active' === $c->status ? '<span class="sm-pill ok">' . esc_html__( 'Active', 'sm-core' ) . '</span>' : '<span class="sm-pill bad">' . esc_html__( 'Suspended', 'sm-core' ) . '</span>' ) . '</td><td>' . esc_html( get_date_from_gmt( $c->created_at, 'Y-m-d' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$pages = (int) ceil( $result['total'] / 30 );
		if ( $pages > 1 ) {
			echo '<p>' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'total' => $pages, 'current' => $paged ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}

	private static function page_company( $id ) {
		$c = Companies::get( $id );
		if ( ! $c ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Company not found.', 'sm-core' ) . '</p></div>';
			return;
		}
		$legal  = Companies::legal_numbers( $c );
		$labels = Companies::activity_labels();
		$req    = Verifications::latest( $c->id );
		$tabs = self::account_tabs();
		echo '<div class="wrap sm-admin"><p class="sm-crumb"><a href="' . esc_url( self::accounts_url( isset( $tabs[ $c->account_class ] ) ? $c->account_class : 'company' ) ) . '">← ' . esc_html( $tabs[ $c->account_class ] ?? __( 'Accounts', 'sm-core' ) ) . '</a></p><h1>' . esc_html( $c->name ) . ' <a class="page-title-action" href="' . esc_url( sm_url( 'company', array( 'c' => $c->slug ) ) ) . '" target="_blank">' . esc_html__( 'View public page', 'sm-core' ) . '</a></h1>';
		self::notice();
		echo '<table class="form-table"><tbody>';
		$rows = array(
			__( 'Type', 'sm-core' )          => esc_html( self::class_label( $c->account_class ) ) . ' <span class="description">(' . esc_html__( 'fixed at registration', 'sm-core' ) . ')</span>',
			__( 'Wilaya', 'sm-core' )        => esc_html( $c->wilaya . ' ' . Wilayas::name( $c->wilaya, 'fr' ) ),
			__( 'Phone', 'sm-core' )         => esc_html( $c->phone ),
			__( 'E-mail', 'sm-core' )        => esc_html( $c->email ),
			'RC'                             => esc_html( $legal['rc_number'] ),
			'NIF'                            => esc_html( $legal['nif'] ),
			'NIS'                            => esc_html( $legal['nis'] ),
		);
		foreach ( $rows as $k => $v ) {
			echo '<tr><th>' . esc_html( $k ) . '</th><td>' . $v . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<tr><th>' . esc_html__( 'Members', 'sm-core' ) . '</th><td>';
		foreach ( Companies::member_ids( $c->id ) as $uid ) {
			$u = get_userdata( $uid );
			if ( $u ) {
				echo esc_html( $u->display_name . ' — ' . $u->user_email . ' (' . Companies::member_role( $c->id, $uid ) . ')' ) . '<br>';
			}
		}
		echo '</td></tr></tbody></table>';

		echo '<h2>' . esc_html__( 'Moderation', 'sm-core' ) . '</h2><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sm_admin_company_' . $c->id );
		echo '<input type="hidden" name="action" value="sm_admin_company"><input type="hidden" name="company" value="' . (int) $c->id . '"><table class="form-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Verification level', 'sm-core' ) . '</th><td><select name="verification_level">';
		foreach ( self::level_labels() as $lvl => $label ) {
			if ( 3 === $lvl && 'engineer' !== $c->account_class ) {
				continue;
			}
			echo '<option value="' . (int) $lvl . '"' . selected( (int) $c->verification_level, $lvl, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Status', 'sm-core' ) . '</th><td><select name="status"><option value="active"' . selected( $c->status, 'active', false ) . '>' . esc_html__( 'Active', 'sm-core' ) . '</option><option value="suspended"' . selected( $c->status, 'suspended', false ) . '>' . esc_html__( 'Suspended', 'sm-core' ) . '</option></select></td></tr>';
		echo '<tr><th>' . esc_html__( 'Activities', 'sm-core' ) . '</th><td>';
		foreach ( Companies::activities( $c->account_class, true ) as $a ) {
			echo '<label style="display:block"><input type="checkbox" name="activities[]" value="' . esc_attr( $a ) . '"' . checked( in_array( $a, $c->activities, true ), true, false ) . '> ' . esc_html( $labels[ $a ] ?? $a ) . '</label>';
		}
		echo '</td></tr>';
		if ( Companies::is_public_class( $c->account_class ) ) {
			$until = $c->featured_until ? substr( (string) $c->featured_until, 0, 10 ) : '';
			echo '<tr><th>' . esc_html__( 'Featured on the home page', 'sm-core' ) . '</th><td><fieldset class="sm-featured">';
			echo '<label><input type="checkbox" name="featured" value="1"' . checked( '' !== Companies::featured_label( $c ), true, false ) . '> ' . esc_html__( 'Featured', 'sm-core' ) . '</label> &nbsp; ';
			echo '<label>' . esc_html__( 'Label', 'sm-core' ) . ' <select name="featured_label">';
			foreach ( Companies::featured_labels() as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $c->featured_label ? $c->featured_label : 'sponsored', $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></label> &nbsp; <label>' . esc_html__( 'Until', 'sm-core' ) . ' <input type="date" name="featured_until" value="' . esc_attr( $until ) . '"></label> &nbsp; ';
			echo '<label>' . esc_html__( 'Priority', 'sm-core' ) . ' <input type="number" class="small-text" min="0" max="999" name="featured_priority" value="' . (int) $c->featured_priority . '"></label>';
			echo '<p class="description">' . esc_html__( 'Shown first on the home page and in the directory until the end date (1 = first). Later, a subscription that includes it will set this automatically. Without any featured account, the home page shows the latest verified accounts with a logo.', 'sm-core' ) . '</p></fieldset></td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Save', 'sm-core' ) );
		echo '</form>';

		/** Sections of other extensions (SM Subscriptions: plan of the account). */
		do_action( 'sm_admin_company_sections', $c );
		self::cover_box( $c );
		self::message_box( $c );

		if ( $req ) {
			echo '<h2>' . esc_html__( 'Latest verification request', 'sm-core' ) . '</h2>';
			self::request_box( $req, $c );
		}
		echo '<h2>' . esc_html__( 'Recent activity', 'sm-core' ) . '</h2>';
		self::audit_table( AuditLog::query( array( 'company_id' => $c->id, 'per_page' => 15 ) ) );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=sm-audit&c=' . (int) $c->id ) ) . '">' . esc_html__( 'Full activity of this company', 'sm-core' ) . '</a></p>';
		echo '</div>';
	}

	/** Cover photo of the member (0.16.0): seen here, removed when it breaks the rules. */
	private static function cover_box( $c ) {
		$id = (int) ( $c->cover_id ?? 0 );
		if ( ! $id || ! Companies::is_public_class( $c->account_class ) ) {
			return;
		}
		$url = (string) wp_get_attachment_image_url( $id, 'large' );
		echo '<h2 id="sm-cover">' . esc_html__( 'Cover photo', 'sm-core' ) . '</h2><div class="sm-box">';
		if ( $url ) {
			echo '<p><img src="' . esc_url( $url ) . '" alt="" style="width:100%;max-width:720px;aspect-ratio:4/1;object-fit:cover;border-radius:8px;border:1px solid #dcdcde"></p>';
		}
		if ( ! Companies::cover_allowed( $c ) ) {
			echo '<p class="description">' . esc_html__( 'Not shown: the plan of the account does not include a cover. The photo is kept and comes back with a plan that includes it.', 'sm-core' ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sm_admin_cover_remove_' . $c->id );
		echo '<input type="hidden" name="action" value="sm_admin_cover_remove"><input type="hidden" name="company" value="' . (int) $c->id . '">';
		echo '<button class="button button-link-delete" data-sm-confirm="' . esc_attr__( 'Remove this cover? The photo is deleted and the page shows the ReuSteel cover. You can then tell the member why.', 'sm-core' ) . '">' . esc_html__( 'Remove the cover', 'sm-core' ) . '</button></form></div>';
	}

	public static function remove_cover() {
		$id = isset( $_POST['company'] ) ? absint( $_POST['company'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'sm_admin_cover_remove_' . $id );
		if ( ! current_user_can( 'sm_moderate' ) ) {
			wp_die( '', 403 );
		}
		if ( Companies::remove_cover( $id ) ) {
			AuditLog::add( 'admin.cover_removed', 'company', $id, array(), null, $id );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'sm-companies', 'company' => $id, 'sm_msg' => 'cover' ), admin_url( 'admin.php' ) ) . '#sm-message' );
		exit;
	}

	/** « Send a message to the member » (0.15.0): on the site and by e-mail, signed by the platform team. */
	private static function message_box( $c ) {
		$all   = Companies::member_ids( $c->id );
		$owner = Companies::member_ids( $c->id, array( 'owner' ) );
		echo '<h2 id="sm-message">' . esc_html__( 'Send a message to the member', 'sm-core' ) . '</h2>';
		if ( ! $all ) {
			echo '<p class="description">' . esc_html__( 'This account has no member to write to.', 'sm-core' ) . '</p>';
			return;
		}
		$subject = '';
		if ( 'cover' === ( $_GET['sm_msg'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Cover removed. You can tell the member why.', 'sm-core' ) . '</p></div>';
			$subject = __( 'Your cover photo was removed', 'sm-core' );
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="sm-box">';
		wp_nonce_field( 'sm_admin_message_' . $c->id );
		echo '<input type="hidden" name="action" value="sm_admin_message"><input type="hidden" name="company" value="' . (int) $c->id . '">';
		echo '<p><label for="sm-msg-to"><strong>' . esc_html__( 'Recipient', 'sm-core' ) . '</strong></label><br><select id="sm-msg-to" name="to">';
		/* translators: %d: number of members. */
		echo '<option value="all">' . esc_html( sprintf( _n( 'All the members of the account (%d)', 'All the members of the account (%d)', count( $all ), 'sm-core' ), count( $all ) ) ) . '</option>';
		if ( $owner && count( $owner ) < count( $all ) ) {
			echo '<option value="owner">' . esc_html__( 'The account manager only', 'sm-core' ) . '</option>';
		}
		echo '</select></p>';
		echo '<p><label for="sm-msg-subject"><strong>' . esc_html__( 'Subject', 'sm-core' ) . '</strong></label><br><input id="sm-msg-subject" name="subject" class="large-text" maxlength="150" value="' . esc_attr( $subject ) . '" required></p>';
		echo '<p><label for="sm-msg-text"><strong>' . esc_html__( 'Message', 'sm-core' ) . '</strong></label><br><textarea id="sm-msg-text" name="message" rows="5" class="large-text" maxlength="3000" required></textarea></p>';
		/* translators: %s: platform name. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Sent in the name of « The %s team »: your name and your e-mail are never shown. The member receives it in the notifications of the site and by e-mail. The message is kept in the recent activity of the account.', 'sm-core' ), sm_brand_name() ) ) . '</p>';
		submit_button( __( 'Send', 'sm-core' ), 'primary', 'submit', false );
		echo '</form>';
	}

	public static function send_message() {
		$id = isset( $_POST['company'] ) ? absint( $_POST['company'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'sm_admin_message_' . $id );
		if ( ! current_user_can( 'sm_moderate' ) ) {
			wp_die( '', 403 );
		}
		$c       = Companies::get( $id );
		$subject = mb_substr( sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) ), 0, 150 );
		$message = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) ), 0, 3000 );
		$users   = $c ? Companies::member_ids( $id, 'owner' === ( $_POST['to'] ?? '' ) ? array( 'owner' ) : array() ) : array();
		if ( ! $c || '' === $subject || '' === $message || ! $users ) {
			self::back( 'sm-companies', array( 'company' => $id, 'updated' => false, 'sm_error' => __( 'Write a subject and a message.', 'sm-core' ) ) );
		}
		\SM\Core\Notifications\Notifications::notify( $users, 'platform.message', array( 'subject' => $subject, 'message' => $message ), $id );
		AuditLog::add( 'admin.message_sent', 'company', $id, array( 'subject' => $subject, 'message' => $message, 'to' => count( $users ) ), null, $id );
		self::back( 'sm-companies', array( 'company' => $id, 'updated' => false, 'sm_sent' => 1 ) );
	}

	private static function request_box( $req, $company ) {
		$types = Verifications::document_types( $company->account_class );
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 16px;max-width:760px">';
		/* translators: 1: date, 2: status. */
		echo '<p>' . esc_html( sprintf( __( 'Submitted %1$s — status: %2$s', 'sm-core' ), get_date_from_gmt( $req->created_at, 'Y-m-d H:i' ), $req->status ) ) . '</p><ul>';
		foreach ( $req->documents as $key => $doc ) {
			printf( '<li><a href="%s" target="_blank" rel="noopener">%s</a> <span class="description">(%s, %s)</span></li>', esc_url( Verifications::document_url( $req->id, $key ) ), esc_html( $types[ $key ] ?? $key ), esc_html( $doc['original'] ), esc_html( size_format( $doc['size'] ) ) );
		}
		echo '</ul>';
		if ( $req->note ) {
			echo '<p><em>' . esc_html( $req->note ) . '</em></p>';
		}
		if ( 'pending' === $req->status ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'sm_admin_decide_' . $req->id );
			echo '<input type="hidden" name="action" value="sm_admin_decide"><input type="hidden" name="request" value="' . (int) $req->id . '">';
			echo '<p><textarea name="note" rows="2" class="large-text" placeholder="' . esc_attr__( 'Reason (sent to the company if rejected)', 'sm-core' ) . '"></textarea></p>';
			echo '<p><button class="button button-primary" name="decision" value="approve">' . esc_html__( 'Approve', 'sm-core' ) . '</button> <button class="button" name="decision" value="reject">' . esc_html__( 'Reject', 'sm-core' ) . '</button></p></form>';
		} elseif ( $req->decision_note ) {
			echo '<p>' . esc_html( $req->decision_note ) . '</p>';
		}
		echo '</div>';
	}

	public static function page_verifications() {
		echo '<div class="wrap sm-admin"><h1>' . esc_html__( 'Verifications to review', 'sm-core' ) . '</h1>';
		self::notice();
		$pending = Verifications::pending();
		if ( ! $pending ) {
			echo '<p>' . esc_html__( 'Nothing to review.', 'sm-core' ) . '</p>';
		}
		foreach ( $pending as $row ) {
			$req     = Verifications::get( $row->id );
			$company = Companies::get( $req->company_id );
			if ( ! $company ) {
				continue;
			}
			echo '<h2><a href="' . esc_url( admin_url( 'admin.php?page=sm-companies&company=' . $company->id ) ) . '">' . esc_html( $company->name ) . '</a> — ' . esc_html( self::class_label( $company->account_class ) ) . '</h2>';
			self::request_box( $req, $company );
		}
		echo '</div>';
	}

	public static function page_rights() {
		$rights = Permissions::rights();
		$levels = Permissions::min_levels();
		$caps   = Permissions::capabilities();
		$labels = Companies::activity_labels();
		echo '<div class="wrap sm-admin"><h1>' . esc_html__( 'Rights by activity', 'sm-core' ) . '</h1>';
		self::notice();
		echo '<p>' . esc_html__( 'A company gets a right when at least one of its activities has it, its verification level is high enough, and its plan allows it.', 'sm-core' ) . '</p>';
		echo '<p class="sm-lock">🔒 ' . esc_html__( 'Partner engineer accounts can never receive trading rights (buy, listings, quotations, services, mission requests). This rule is enforced in code and cannot be changed here.', 'sm-core' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sm_admin_rights' );
		echo '<input type="hidden" name="action" value="sm_admin_rights"><table class="widefat striped sm-matrix"><thead><tr><th>' . esc_html__( 'Right', 'sm-core' ) . '</th>';
		$activities = array_merge( ...array_values( Companies::activities() ) );
		foreach ( $activities as $a ) {
			echo '<th>' . esc_html( $labels[ $a ] ?? $a ) . '</th>';
		}
		echo '<th>' . esc_html__( 'Minimum level', 'sm-core' ) . '</th></tr></thead><tbody>';
		foreach ( $caps as $cap => $label ) {
			echo '<tr><td><strong>' . esc_html( $label ) . '</strong><br><code>' . esc_html( $cap ) . '</code></td>';
			foreach ( $activities as $a ) {
				$locked = 'engineer' === $a && Permissions::is_trading_capability( $cap );
				echo '<td>' . ( $locked ? '<span class="sm-lock" title="' . esc_attr__( 'Locked', 'sm-core' ) . '">—</span>' : '<input type="checkbox" name="rights[' . esc_attr( $a ) . '][]" value="' . esc_attr( $cap ) . '"' . checked( in_array( $cap, $rights[ $a ] ?? array(), true ), true, false ) . '>' ) . '</td>';
			}
			echo '<td><select name="min_levels[' . esc_attr( $cap ) . ']">';
			foreach ( array( 0, 1, 2, 3 ) as $lvl ) {
				echo '<option value="' . (int) $lvl . '"' . selected( (int) ( $levels[ $cap ] ?? 0 ), $lvl, false ) . '>' . (int) $lvl . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
		submit_button( __( 'Save rights', 'sm-core' ) );
		echo '<p><button class="button-link" name="reset" value="1">' . esc_html__( 'Restore the default rights', 'sm-core' ) . '</button></p></form></div>';
	}

	/**
	 * Company types and trades: wording in French and Arabic, active or not,
	 * and new types / trades. Codes stay fixed so that existing accounts keep
	 * their type when it is renamed or hidden.
	 */
	public static function page_wilayas() {
		echo '<div class="wrap sm-admin"><h1>' . esc_html__( 'Wilayas', 'sm-core' ) . '</h1>';
		self::notice();
		echo '<p>' . esc_html__( 'Official list (69 wilayas: loi n° 26-06 of 4 April 2026 and décret présidentiel n° 26-206 of 25 May 2026, effective 1 January 2027). Correct a spelling or hide a wilaya here.', 'sm-core' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sm_admin_wilayas' );
		echo '<input type="hidden" name="action" value="sm_admin_wilayas"><table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Code', 'sm-core' ) . '</th><th>' . esc_html__( 'French', 'sm-core' ) . '</th><th>' . esc_html__( 'Arabic', 'sm-core' ) . '</th><th>' . esc_html__( 'Active', 'sm-core' ) . '</th></tr></thead><tbody>';
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $wpdb->get_results( 'SELECT * FROM ' . sm_table( 'wilayas' ) . ' ORDER BY code' ) as $w ) {
			$code = esc_attr( $w->code );
			echo "<tr><td><strong>{$code}</strong></td><td><input name=\"w[{$code}][fr]\" value=\"" . esc_attr( $w->name_fr ) . "\"></td><td><input dir=\"rtl\" name=\"w[{$code}][ar]\" value=\"" . esc_attr( $w->name_ar ) . "\"></td><td><input type=\"checkbox\" name=\"w[{$code}][active]\" value=\"1\"" . checked( (int) $w->active, 1, false ) . '></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</tbody></table>';
		submit_button();
		echo '</form></div>';
	}

	public static function page_settings() {
		$s = get_option( 'sm_core_settings', array() );
		echo '<div class="wrap sm-admin"><h1>' . esc_html__( 'Settings', 'sm-core' ) . '</h1>';
		self::notice();
		$tab = isset( $_GET['tab'] ) && in_array( $_GET['tab'], array( 'social', 'whatsapp' ), true ) ? sanitize_key( $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		SocialAdmin::tabs( $tab );
		if ( 'social' === $tab || 'whatsapp' === $tab ) {
			'social' === $tab ? SocialAdmin::page() : WhatsAppAdmin::page();
			echo '</div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sm_admin_settings' );
		echo '<input type="hidden" name="action" value="sm_admin_settings"><table class="form-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Default language', 'sm-core' ) . '</th><td><select name="default_language">';
		foreach ( Language::languages() as $code => $lang ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $s['default_language'] ?? 'fr', $code, false ) . '>' . esc_html( $lang['label'] ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Pages in the default language have no prefix; the other language uses /ar/ (or its code).', 'sm-core' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Verification code channel', 'sm-core' ) . '</th><td>' . esc_html( PhoneVerification::sms_provider() ? __( 'SMS', 'sm-core' ) : ( \SM\Core\WhatsApp\WhatsApp::ready() ? __( 'WhatsApp (Algerian mobiles), otherwise e-mail', 'sm-core' ) : __( 'E-mail (no SMS gateway configured)', 'sm-core' ) ) ) . '<p class="description">' . esc_html__( 'An SMS gateway is added by a connector plugin through the sm_sms_provider filter.', 'sm-core' ) . '</p></td></tr>';
		$numbers = array(
			'login_attempts'    => __( 'Failed sign-ins before a 15-minute lock', 'sm-core' ),
			'register_per_hour' => __( 'Sign-ups per hour from one connection', 'sm-core' ),
			'enquiry_per_hour'  => __( 'Enquiries per hour per account', 'sm-core' ),
		);
		foreach ( $numbers as $key => $label ) {
			echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="number" min="1" max="1000" name="' . esc_attr( $key ) . '" value="' . (int) ( $s[ $key ] ?? 5 ) . '" class="small-text"></td></tr>';
		}
		// 0.13.0: default profile images (shown for an account without a logo or photo, never saved in it).
		echo '<tr><th colspan="2"><h2 style="margin:0">' . esc_html__( 'Default profile image', 'sm-core' ) . '</h2><p class="description" style="font-weight:400">' . esc_html__( 'Shown for an account without a photo or a logo. It is not saved in the accounts: a change applies to all of them at once. Square image, 400 × 400 pixels at least.', 'sm-core' ) . '</p></th></tr>';
		foreach ( array(
			'professional' => array( __( 'Professionals', 'sm-core' ), __( 'Professional accounts without a photo.', 'sm-core' ) ),
			'company'      => array( __( 'Companies', 'sm-core' ), __( 'Company accounts without a logo.', 'sm-core' ) ),
		) as $class => $txt ) {
			$id  = (int) ( $s[ 'default_avatar_' . $class ] ?? 0 );
			$own = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
			$src = Companies::default_logo_url( $class );
			echo '<tr><th>' . esc_html( $txt[0] ) . '</th><td><div class="sm-avatar-field" data-sm-avatar style="display:flex;gap:16px;align-items:center">';
			echo '<input type="hidden" name="default_avatar_' . esc_attr( $class ) . '" value="' . (int) $id . '">';
			echo '<img src="' . esc_url( $src ) . '" data-builtin="' . esc_url( SM_CORE_URL . 'assets/avatars/' . Companies::DEFAULT_AVATARS[ $class ] ) . '" alt="" width="96" height="96" style="border-radius:12px;border:1px solid #dcdcde;object-fit:cover">';
			echo '<div><button type="button" class="button" data-sm-avatar-pick data-title="' . esc_attr( $txt[0] ) . '">' . esc_html__( 'Choose an image', 'sm-core' ) . '</button> <button type="button" class="button-link" data-sm-avatar-reset' . ( $own ? '' : ' hidden' ) . '>' . esc_html__( 'Original ReuSteel image', 'sm-core' ) . '</button><p class="description">' . esc_html( $txt[1] ) . '</p></div>';
			echo '</div></td></tr>';
		}
		// 0.16.0: default covers (top of the public page of an account without its own cover).
		echo '<tr><th colspan="2"><h2 style="margin:0">' . esc_html__( 'Default cover', 'sm-core' ) . '</h2><p class="description" style="font-weight:400">' . esc_html__( 'At the top of the public page of an account without its own cover (free plan, or paid plan without a photo). Wide image, 1600 × 400 pixels at least. Like the profile image, it is not saved in the accounts.', 'sm-core' ) . '</p></th></tr>';
		foreach ( array(
			'professional' => array( __( 'Professionals', 'sm-core' ), __( 'Pages of the professionals.', 'sm-core' ) ),
			'company'      => array( __( 'Companies', 'sm-core' ), __( 'Pages of the companies.', 'sm-core' ) ),
		) as $class => $txt ) {
			$id  = (int) ( $s[ 'default_cover_' . $class ] ?? 0 );
			$own = $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : '';
			echo '<tr><th>' . esc_html( $txt[0] ) . '</th><td><div class="sm-avatar-field" data-sm-avatar style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">';
			echo '<input type="hidden" name="default_cover_' . esc_attr( $class ) . '" value="' . (int) $id . '">';
			echo '<img src="' . esc_url( Companies::default_cover_url( $class ) ) . '" data-builtin="' . esc_url( SM_CORE_URL . 'assets/covers/' . Companies::DEFAULT_COVERS[ $class ] ) . '" alt="" width="320" height="80" style="border-radius:8px;border:1px solid #dcdcde;object-fit:cover">';
			echo '<div><button type="button" class="button" data-sm-avatar-pick data-title="' . esc_attr( $txt[0] ) . '">' . esc_html__( 'Choose an image', 'sm-core' ) . '</button> <button type="button" class="button-link" data-sm-avatar-reset' . ( $own ? '' : ' hidden' ) . '>' . esc_html__( 'Original ReuSteel image', 'sm-core' ) . '</button><p class="description">' . esc_html( $txt[1] ) . '</p></div>';
			echo '</div></td></tr>';
		}
		echo '<tr><th>' . esc_html__( 'Uninstall', 'sm-core' ) . '</th><td><label><input type="checkbox" name="delete_on_uninstall" value="1"' . checked( ! empty( $s['delete_on_uninstall'] ), true, false ) . '> ' . esc_html__( 'Delete all platform data (companies, enquiries, logs) when the plugin is deleted', 'sm-core' ) . '</label></td></tr>';
		echo '</tbody></table>';
		submit_button();
		echo '</form></div>';
		?>
		<script>
		document.querySelectorAll('[data-sm-avatar]').forEach(function (box) {
			var input = box.querySelector('input[type=hidden]'), img = box.querySelector('img'), reset = box.querySelector('[data-sm-avatar-reset]'), frame;
			box.querySelector('[data-sm-avatar-pick]').addEventListener('click', function (e) {
				e.preventDefault();
				if (!window.wp || !wp.media) { return; }
				frame = frame || wp.media({ title: this.dataset.title, library: { type: 'image' }, multiple: false });
				frame.off('select').on('select', function () {
					var a = frame.state().get('selection').first().toJSON();
					input.value = a.id; img.src = (a.sizes && a.sizes.medium ? a.sizes.medium.url : a.url); reset.hidden = false;
				});
				frame.open();
			});
			reset.addEventListener('click', function (e) { e.preventDefault(); input.value = 0; img.src = img.dataset.builtin; reset.hidden = true; });
		});
		</script>
		<?php
	}

	private static function audit_table( $rows ) {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'sm-core' ) . '</th><th>' . esc_html__( 'Activity', 'sm-core' ) . '</th><th>' . esc_html__( 'User', 'sm-core' ) . '</th><th>IP</th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="4">—</td></tr>';
		}
		foreach ( $rows as $r ) {
			$e = AuditLog::entry( $r );
			$u = $e->user_id ? get_userdata( $e->user_id ) : null;
			printf(
				'<tr><td>%s</td><td>%s <code style="font-size:11px">%s</code></td><td>%s</td><td>%s</td></tr>',
				esc_html( get_date_from_gmt( $e->created_at, 'Y-m-d H:i' ) ),
				esc_html( \SM\Core\Mail\Activity::describe( $e ) ),
				esc_html( $e->action ),
				esc_html( $u ? $u->user_email : '—' ),
				esc_html( $e->ip )
			);
		}
		echo '</tbody></table>';
	}

	/* ---- Handlers ------------------------------------------------------- */

	private static function back( $page, array $args = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page, 'updated' => 1 ), $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function save_company() {
		$id = isset( $_POST['company'] ) ? absint( $_POST['company'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'sm_admin_company_' . $id );
		if ( ! current_user_can( 'sm_moderate' ) ) {
			wp_die( '', 403 );
		}
		$before = Companies::get( $id );
		Companies::set_admin_fields(
			$id,
			array(
				'verification_level' => isset( $_POST['verification_level'] ) ? absint( $_POST['verification_level'] ) : 0,
				'status'             => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'active',
			) + ( isset( $_POST['featured_label'] ) ? array(
				'featured_until'    => ! empty( $_POST['featured'] ) ? ( sanitize_text_field( wp_unslash( $_POST['featured_until'] ?? '' ) ) ?: gmdate( 'Y-m-d', time() + 30 * DAY_IN_SECONDS ) ) : '',
				'featured_label'    => sanitize_key( wp_unslash( $_POST['featured_label'] ) ),
				'featured_priority' => absint( $_POST['featured_priority'] ?? 0 ),
			) : array() )
		);
		$activities = isset( $_POST['activities'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['activities'] ) ) : array();
		Companies::set_activities( $id, $activities );
		$after = Companies::get( $id );
		AuditLog::add( 'admin.company_updated', 'company', $id, array( 'level' => array( (int) $before->verification_level, (int) $after->verification_level ), 'status' => array( $before->status, $after->status ), 'activities' => $after->activities ), null, $id );
		self::back( 'sm-companies', array( 'company' => $id ) );
	}

	public static function save_decision() {
		$id = isset( $_POST['request'] ) ? absint( $_POST['request'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'sm_admin_decide_' . $id );
		$note   = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$result = Verifications::decide( $id, isset( $_POST['decision'] ) && 'approve' === $_POST['decision'], $note );
		if ( is_wp_error( $result ) ) {
			self::back( 'sm-verifications', array( 'updated' => false, 'sm_error' => rawurlencode( $result->get_error_message() ) ) );
		}
		self::back( 'sm-verifications' );
	}

	public static function save_rights() {
		check_admin_referer( 'sm_admin_rights' );
		if ( ! current_user_can( 'sm_manage_settings' ) ) {
			wp_die( '', 403 );
		}
		$settings = get_option( 'sm_core_settings', array() );
		if ( ! empty( $_POST['reset'] ) ) {
			$settings['rights']     = Permissions::default_rights();
			$settings['min_levels'] = Permissions::default_min_levels();
		} else {
			$settings['rights'] = Permissions::sanitize_rights( isset( $_POST['rights'] ) ? map_deep( wp_unslash( $_POST['rights'] ), 'sanitize_text_field' ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$levels             = array();
			foreach ( array_keys( Permissions::capabilities() ) as $cap ) {
				$levels[ $cap ] = isset( $_POST['min_levels'][ $cap ] ) ? max( 0, min( 3, absint( $_POST['min_levels'][ $cap ] ) ) ) : 0;
			}
			$settings['min_levels'] = $levels;
		}
		update_option( 'sm_core_settings', $settings );
		AuditLog::add( 'admin.rights_updated', 'settings', 0, array( 'rights' => $settings['rights'], 'min_levels' => $settings['min_levels'] ) );
		self::back( 'sm-rights' );
	}

	public static function save_settings() {
		check_admin_referer( 'sm_admin_settings' );
		if ( ! current_user_can( 'sm_manage_settings' ) ) {
			wp_die( '', 403 );
		}
		$settings = get_option( 'sm_core_settings', array() );
		$lang     = isset( $_POST['default_language'] ) ? sanitize_key( wp_unslash( $_POST['default_language'] ) ) : 'fr';
		$settings['default_language'] = isset( Language::languages()[ $lang ] ) ? $lang : 'fr';
		foreach ( array( 'login_attempts', 'register_per_hour', 'enquiry_per_hour' ) as $key ) {
			$settings[ $key ] = isset( $_POST[ $key ] ) ? max( 1, min( 1000, absint( $_POST[ $key ] ) ) ) : 5;
		}
		$settings['delete_on_uninstall'] = ! empty( $_POST['delete_on_uninstall'] );
		foreach ( array_keys( Companies::DEFAULT_AVATARS ) as $class ) {
			$id = isset( $_POST[ 'default_avatar_' . $class ] ) ? absint( $_POST[ 'default_avatar_' . $class ] ) : 0;
			$settings[ 'default_avatar_' . $class ] = $id && wp_attachment_is_image( $id ) ? $id : 0;
		}
		foreach ( array_keys( Companies::DEFAULT_COVERS ) as $class ) { // 0.16.0
			$id = isset( $_POST[ 'default_cover_' . $class ] ) ? absint( $_POST[ 'default_cover_' . $class ] ) : 0;
			$settings[ 'default_cover_' . $class ] = $id && wp_attachment_is_image( $id ) ? $id : 0;
		}
		update_option( 'sm_core_settings', $settings );
		AuditLog::add( 'admin.settings_updated', 'settings', 0, array( 'default_language' => $settings['default_language'] ) );
		self::back( 'sm-settings' );
	}

	public static function save_wilayas() {
		check_admin_referer( 'sm_admin_wilayas' );
		if ( ! current_user_can( 'sm_manage_settings' ) ) {
			wp_die( '', 403 );
		}
		$posted = isset( $_POST['w'] ) ? map_deep( wp_unslash( $_POST['w'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( Wilayas::all( true ) as $code => $names ) {
			if ( isset( $posted[ $code ] ) ) {
				Wilayas::update( $code, $posted[ $code ]['fr'] ?? $names['fr'], $posted[ $code ]['ar'] ?? $names['ar'], ! empty( $posted[ $code ]['active'] ) );
			}
		}
		AuditLog::add( 'admin.wilayas_updated', 'settings' );
		self::back( 'sm-wilayas' );
	}
}
