<?php
/**
 * SM → Accounts (SM Core 0.15.0), 0.7.0:
 *  - column « Plan » (plan in force, end date, founding member) for companies and professionals;
 *  - filter by plan;
 *  - on the page of an account: plan in force, « Change the plan » (paid plan for N months,
 *    or back to the free plan), member told or not, history of the plans.
 *
 * Partner engineers and clients have no plan: nothing is added for them.
 *
 * @package SM\Subscriptions
 */

namespace SM\Subscriptions\Admin;

use SM\Core\Accounts\Companies;
use SM\Core\Audit\AuditLog;
use SM\Core\Notifications\Notifications as Notify;
use SM\Subscriptions\Limits;
use SM\Subscriptions\Notifications;
use SM\Subscriptions\Orders;
use SM\Subscriptions\Plans;
use SM\Subscriptions\Subscriptions;

defined( 'ABSPATH' ) || exit;

final class Accounts {

	const MONTHS = array( 1, 3, 6, 12, 24 );

	public static function init() {
		add_filter( 'sm_admin_accounts_columns', array( __CLASS__, 'columns' ), 10, 2 );
		add_filter( 'sm_admin_accounts_cell', array( __CLASS__, 'cell' ), 10, 3 );
		add_action( 'sm_admin_accounts_filters', array( __CLASS__, 'filter_select' ) );
		add_filter( 'sm_admin_accounts_query', array( __CLASS__, 'filter_query' ), 10, 2 );
		add_action( 'sm_admin_company_sections', array( __CLASS__, 'section' ) );
		add_action( 'admin_post_smsub_change', array( __CLASS__, 'handle_change' ) );
		add_filter( 'sm_notification_types', array( __CLASS__, 'types' ) );
		add_filter( 'sm_activity_labels', array( __CLASS__, 'labels' ) );
	}

	public static function columns( $cols, $class ) {
		if ( Plans::for_class( $class ) ) {
			$cols['plan'] = __( 'Subscription plan', 'sm-subscriptions' );
		}
		return $cols;
	}

	public static function cell( $html, $key, $company ) {
		if ( 'plan' !== $key ) {
			return $html;
		}
		$plan = Subscriptions::plan_of( $company );
		if ( ! $plan['has_plans'] ) {
			return '—';
		}
		if ( ! $plan['sub'] ) {
			return '<span style="color:#646970">' . esc_html( self::free_name( (string) $company->account_class ) ) . '</span>';
		}
		$out = '<strong>' . esc_html( $plan['name'] ) . '</strong>';
		if ( $plan['sub']->founder ) {
			$out .= ' <span class="sm-pill warn">' . esc_html__( 'founding member', 'sm-subscriptions' ) . '</span>';
		}
		/* translators: %s: date. */
		return $out . '<span class="sm-plan-until">' . esc_html( sprintf( __( 'until %s', 'sm-subscriptions' ), self::day( $plan['sub']->paid_until ?: $plan['sub']->ends_at ) ) ) . '</span>';
	}

	public static function filter_select( $class ) {
		$plans = Plans::for_class( $class );
		if ( ! $plans ) {
			return;
		}
		$cur = isset( $_GET['plan'] ) ? sanitize_key( wp_unslash( $_GET['plan'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<select name="plan"><option value="">' . esc_html__( 'All plans', 'sm-subscriptions' ) . '</option>';
		foreach ( array_keys( $plans ) as $code ) {
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $cur, $code, false ) . '>' . esc_html( Plans::name( $code, $class ) ) . '</option>';
		}
		echo '</select> ';
	}

	/** Accounts of a plan: the paid ones have an active period now, the free ones have none. */
	public static function filter_query( $args, $class ) {
		$code = isset( $_GET['plan'] ) ? sanitize_key( wp_unslash( $_GET['plan'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $code || ! Plans::get( $class, $code ) ) {
			return $args;
		}
		if ( 'free' === $code ) {
			$args['exclude_ids'] = self::active_ids();
		} else {
			$args['ids'] = self::active_ids( $code );
		}
		return $args;
	}

	private static function active_ids( $code = '' ) {
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$sql = 'SELECT DISTINCT company_id FROM ' . Subscriptions::table() . " WHERE status = 'active' AND starts_at <= %s AND ends_at > %s";
		$sql = $code ? $wpdb->prepare( $sql . ' AND plan = %s', $now, $now, $code ) : $wpdb->prepare( $sql, $now, $now ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( 'intval', (array) $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB
	}

	/* ---- Page of an account ---------------------------------------------- */

	public static function section( $company ) {
		$plans = Plans::for_class( (string) $company->account_class );
		if ( ! $plans ) {
			return;
		}
		$class = (string) $company->account_class;
		$plan  = Subscriptions::plan_of( $company );
		$sub   = $plan['sub'];
		echo '<h2 id="sm-plan">' . esc_html__( 'Subscription plan', 'sm-subscriptions' ) . '</h2><div class="sm-box">';
		if ( isset( $_GET['smsub_changed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Plan changed.', 'sm-subscriptions' ) . '</p></div>';
		}
		echo '<p style="display:flex;gap:28px;flex-wrap:wrap;background:#f6f7f7;padding:10px 12px;border-radius:4px">';
		echo '<span><span class="description">' . esc_html__( 'Plan in force', 'sm-subscriptions' ) . '</span><br><strong style="font-size:15px">' . esc_html( $plan['name'] ) . '</strong>' . ( $sub && $sub->founder ? ' <span class="sm-pill warn">' . esc_html__( 'founding member', 'sm-subscriptions' ) . '</span>' : '' ) . '</span>';
		if ( $sub ) {
			echo '<span><span class="description">' . esc_html__( 'Until', 'sm-subscriptions' ) . '</span><br><strong style="font-size:15px">' . esc_html( self::day( $sub->paid_until ?: $sub->ends_at ) ) . '</strong></span>';
			echo '<span><span class="description">' . esc_html__( 'Origin', 'sm-subscriptions' ) . '</span><br>' . esc_html( self::origin( $sub ) ) . '</span>';
		} else {
			echo '<span><span class="description">' . esc_html__( 'Until', 'sm-subscriptions' ) . '</span><br>' . esc_html__( 'no end (free plan)', 'sm-subscriptions' ) . '</span>';
		}
		echo '</p>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-smsub-change>';
		wp_nonce_field( 'smsub_change_' . (int) $company->id );
		echo '<input type="hidden" name="action" value="smsub_change"><input type="hidden" name="company_id" value="' . (int) $company->id . '">';
		echo '<p style="display:flex;gap:16px;flex-wrap:wrap"><label style="flex:2;min-width:220px"><strong>' . esc_html__( 'New plan', 'sm-subscriptions' ) . '</strong><br><select name="plan" style="width:100%">';
		foreach ( $plans as $code => $p ) {
			$label = Plans::name( $code, $class );
			if ( 'free' === $code ) {
				/* translators: %s: name of the free plan. */
				$label = sprintf( __( '%s — stops the paid plan', 'sm-subscriptions' ), self::free_name( $class ) );
			} else {
				/* translators: 1: plan name, 2: price. */
				$label = sprintf( __( '%1$s — %2$s DA/month', 'sm-subscriptions' ), $label, number_format_i18n( (float) $p['price_month'] ) );
			}
			echo '<option value="' . esc_attr( $code ) . '"' . selected( $plan['code'], $code, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label><label style="flex:1;min-width:140px"><strong>' . esc_html__( 'Length', 'sm-subscriptions' ) . '</strong><br><select name="months" style="width:100%">';
		foreach ( self::MONTHS as $m ) {
			/* translators: %d: number of months. */
			echo '<option value="' . (int) $m . '"' . selected( 12, $m, false ) . '>' . esc_html( sprintf( _n( '%d month', '%d months', $m, 'sm-subscriptions' ), $m ) ) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p class="description">' . esc_html__( 'Same plan as now: the months are added after its end. Another plan: it starts today and replaces the current one. A lower plan pauses what goes beyond its limits; nothing is deleted.', 'sm-subscriptions' ) . '</p>';
		echo '<p><label><strong>' . esc_html__( 'Internal note (the member does not see it)', 'sm-subscriptions' ) . '</strong><br><input name="note" class="large-text" maxlength="200"></label></p>';
		echo '<p><label><input type="checkbox" name="notify" value="1" checked> ' . esc_html__( 'Tell the member (notification on the site and e-mail)', 'sm-subscriptions' ) . '</label></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Change the plan', 'sm-subscriptions' ) . '</button></p></form>';
		// The length means nothing for the free plan.
		echo "<script>document.querySelectorAll('[data-smsub-change]').forEach(function(f){var p=f.querySelector('[name=plan]'),m=f.querySelector('[name=months]');function u(){m.disabled=p.value==='free';}p.addEventListener('change',u);u();});</script>";

		$history = Subscriptions::history( (int) $company->id, 20 );
		echo '<h3>' . esc_html__( 'History of the plans', 'sm-subscriptions' ) . '</h3>';
		if ( ! $history ) {
			echo '<p class="description">' . esc_html__( 'No paid plan yet: the account has always been on the free plan.', 'sm-subscriptions' ) . '</p>';
		} else {
			$states = array(
				'active'    => __( 'In force', 'sm-subscriptions' ),
				'replaced'  => __( 'Replaced', 'sm-subscriptions' ),
				'cancelled' => __( 'Stopped', 'sm-subscriptions' ),
				'expired'   => __( 'Ended', 'sm-subscriptions' ),
			);
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Plan', 'sm-subscriptions' ) . '</th><th>' . esc_html__( 'From', 'sm-subscriptions' ) . '</th><th>' . esc_html__( 'To', 'sm-subscriptions' ) . '</th><th>' . esc_html__( 'Origin', 'sm-subscriptions' ) . '</th><th>' . esc_html__( 'State', 'sm-subscriptions' ) . '</th><th>' . esc_html__( 'Note', 'sm-subscriptions' ) . '</th></tr></thead><tbody>';
			foreach ( $history as $h ) {
				printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( Plans::name( $h->plan, $class ) ), esc_html( self::day( $h->starts_at ) ), esc_html( self::day( $h->ends_at ) ), esc_html( self::origin( $h ) ), esc_html( $states[ $h->status ] ?? $h->status ), esc_html( (string) $h->note ) );
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	public static function handle_change() {
		$id = absint( $_POST['company_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'smsub_change_' . $id );
		if ( ! current_user_can( 'sm_moderate' ) ) {
			wp_die( '', 403 );
		}
		$company = Companies::get( $id );
		$code    = sanitize_key( wp_unslash( $_POST['plan'] ?? '' ) );
		$back    = add_query_arg( array( 'page' => 'sm-companies', 'company' => $id ), admin_url( 'admin.php' ) );
		if ( ! $company || ! Plans::get( (string) $company->account_class, $code ) ) {
			wp_safe_redirect( add_query_arg( 'sm_error', rawurlencode( __( 'This plan is not for this type of account.', 'sm-subscriptions' ) ), $back ) );
			exit;
		}
		$months = (int) ( $_POST['months'] ?? 12 );
		$months = in_array( $months, self::MONTHS, true ) ? $months : 12;
		$note   = mb_substr( sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ), 0, 200 );
		$notify = ! empty( $_POST['notify'] );
		$before = Subscriptions::plan_of( $company );
		$result = self::change( $company, $code, $months, $note, $notify );
		AuditLog::add( 'subscription.changed', 'company', $id, array( 'from' => $before['code'], 'to' => $code, 'months' => 'free' === $code ? 0 : $months, 'note' => $note, 'told' => $notify ), null, $id );
		wp_safe_redirect( add_query_arg( 'smsub_changed', $result ? 1 : 0, $back ) . '#sm-plan' );
		exit;
	}

	/**
	 * Change the plan of an account by hand. Free plan: the paid period stops now.
	 * The member gets one notification « Your plan has changed » (when $notify), never the
	 * automatic « Your plan has ended ». Listings beyond a lower plan are paused (as at the end of a plan).
	 */
	public static function change( $company, $code, $months, $note = '', $notify = true ) {
		$class = (string) $company->account_class;
		$id    = (int) $company->id;
		remove_action( 'sm_subscription_ended', array( Notifications::class, 'on_ended' ), 20 );
		if ( 'free' === $code ) {
			Subscriptions::cancel( $id, '' !== $note ? $note : 'changed by the platform' );
		} else {
			Subscriptions::activate( $id, $code, $months, array( 'period' => 'manual', 'note' => $note ) );
			Limits::enforce( $id );
		}
		add_action( 'sm_subscription_ended', array( Notifications::class, 'on_ended' ), 20, 2 );
		if ( $notify ) {
			$plan = Subscriptions::plan_of( Companies::get( $id ) );
			Notify::notify_company(
				$id,
				'sub.changed',
				array(
					'plan_name' => Plans::name( $code, $class ),
					'until'     => $plan['sub'] ? wp_date( 'd/m/Y', strtotime( ( $plan['sub']->paid_until ?: $plan['sub']->ends_at ) . ' UTC' ) ) : '',
				)
			);
		}
		return true;
	}

	public static function types( $types ) {
		$types['sub.changed'] = array(
			'email'   => true,
			'subject' => static fn( $p ) => __( 'Your plan has changed', 'sm-subscriptions' ),
			'body'    => static fn( $p ) => '' !== (string) ( $p['until'] ?? '' )
				/* translators: 1: plan name, 2: date. */
				? sprintf( __( 'The platform team changed your plan: you are now on the plan %1$s until %2$s.', 'sm-subscriptions' ), (string) ( $p['plan_name'] ?? '' ), (string) $p['until'] )
				/* translators: %s: plan name. */
				: sprintf( __( 'The platform team changed your plan: your account is now on the free plan %s.', 'sm-subscriptions' ), (string) ( $p['plan_name'] ?? '' ) ),
			'link'    => static fn( $p ) => Notifications::plan_link(),
		);
		return $types;
	}

	public static function labels( $labels ) {
		return array_merge(
			$labels,
			array(
				'subscription.changed'  => __( 'Plan changed by the platform team', 'sm-subscriptions' ),
				'subscription.assigned' => __( 'Plan given by hand', 'sm-subscriptions' ),
				'subscription.stopped'  => __( 'Plan stopped by the platform team', 'sm-subscriptions' ),
			)
		);
	}

	private static function origin( $sub ) {
		if ( (int) $sub->order_id && ( $o = Orders::get( (int) $sub->order_id ) ) ) {
			/* translators: %s: order reference. */
			return sprintf( __( 'Order %s', 'sm-subscriptions' ), $o->ref );
		}
		if ( $sub->founder ) {
			return __( 'Founding member offer', 'sm-subscriptions' );
		}
		return 'manual' === $sub->period ? __( 'Given by the platform team', 'sm-subscriptions' ) : '—';
	}

	/** « Discovery (free) » for companies; the free plan of the professionals is already called « Free ». */
	private static function free_name( $class ) {
		$name = Plans::name( 'free', $class );
		/* translators: %s: name of the free plan. */
		return 'company' === $class ? sprintf( __( '%s (free)', 'sm-subscriptions' ), $name ) : $name;
	}

	private static function day( $d ) {
		return $d ? wp_date( 'd/m/Y', strtotime( $d . ' UTC' ) ) : '—';
	}
}
