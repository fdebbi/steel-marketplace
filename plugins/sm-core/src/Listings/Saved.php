<?php
/**
 * Saved listings (0.14.0): the ♥ of a member is kept in the account, so the list
 * follows him on every device.
 *
 * A visitor's ♥ stays in his browser (theme, localStorage). At his next page as a
 * member, the theme sends that list once (op « merge ») and empties the browser.
 *
 * The pages are served by a page cache, so nothing of the member is written in
 * them: the theme asks admin-ajax.php?action=sm_saved for the list and a security
 * code, then saves or removes one listing at a time.
 *
 * The seller sees how many times a listing was saved, never by whom.
 *
 * @package SM\Core
 */

namespace SM\Core\Listings;

use SM\Core\Support\Forms;

defined( 'ABSPATH' ) || exit;

final class Saved {

	const MAX   = 200; // Listings kept per member; the oldest go first.
	const NONCE = 'sm_saved';

	public static function init() {
		add_action( 'wp_ajax_sm_saved', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_sm_saved', array( __CLASS__, 'ajax_visitor' ) );
		add_action( 'admin_post_sm_saved_remove', array( __CLASS__, 'form_remove' ) );
		add_action( 'deleted_user', array( __CLASS__, 'forget_user' ) );
		add_filter( 'sm_theme_data_saved', array( __CLASS__, 'theme_rows' ), 10, 2 );
	}

	private static function table() {
		return sm_table( 'saved_listings' );
	}

	/** Only a published listing can be saved. */
	public static function add( $user_id, $listing_id ) {
		global $wpdb;
		$user_id    = (int) $user_id;
		$listing_id = (int) $listing_id;
		$row        = $listing_id ? Index::get( $listing_id ) : null;
		if ( ! $user_id || ! $row || 'published' !== (string) $row->status ) {
			return false;
		}
		if ( self::has( $user_id, $listing_id ) ) {
			return true;
		}
		$wpdb->insert( self::table(), array( 'user_id' => $user_id, 'listing_id' => $listing_id, 'created_at' => current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::trim( $user_id );
		return true;
	}

	public static function remove( $user_id, $listing_id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'user_id' => (int) $user_id, 'listing_id' => (int) $listing_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function has( $user_id, $listing_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM ' . self::table() . ' WHERE user_id = %d AND listing_id = %d', $user_id, $listing_id ) ); // phpcs:ignore WordPress.DB
	}

	/** Listing numbers of a member, the last saved first. */
	public static function ids( $user_id ) {
		return array_map( 'intval', wp_list_pluck( self::rows( $user_id ), 'listing_id' ) );
	}

	/** [ listing_id, saved_at (UTC) ], the last saved first. */
	public static function rows( $user_id ) {
		global $wpdb;
		if ( ! $user_id ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT listing_id, created_at FROM ' . self::table() . ' WHERE user_id = %d ORDER BY created_at DESC, id DESC', $user_id ), ARRAY_A ); // phpcs:ignore WordPress.DB
		return array_map( static fn( $r ) => array( 'listing_id' => (int) $r['listing_id'], 'saved_at' => (string) $r['created_at'] ), $rows );
	}

	/** How many members saved each listing: [ listing_id => n ]. */
	public static function counts( array $listing_ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $listing_ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', $ids );
		$rows = (array) $wpdb->get_results( 'SELECT listing_id, COUNT(*) AS n FROM ' . self::table() . " WHERE listing_id IN ($in) GROUP BY listing_id", ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r['listing_id'] ] = (int) $r['n'];
		}
		return $out;
	}

	/** A visitor's list, sent once after signing in. Unknown or unpublished listings are left out. */
	public static function merge( $user_id, array $listing_ids ) {
		foreach ( array_slice( array_unique( array_map( 'intval', $listing_ids ) ), - self::MAX ) as $id ) { // Saved in the order of the clicks.
			self::add( $user_id, $id );
		}
		return self::ids( $user_id );
	}

	/** A listing deleted for good leaves every list. */
	public static function forget_listing( $listing_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'listing_id' => (int) $listing_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function forget_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private static function trim( $user_id ) {
		global $wpdb;
		$keep = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE user_id = %d ORDER BY created_at DESC, id DESC LIMIT 1 OFFSET %d', $user_id, self::MAX - 1 ) ); // phpcs:ignore WordPress.DB
		if ( $keep ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::table() . ' WHERE user_id = %d AND id < %d', $user_id, $keep ) ); // phpcs:ignore WordPress.DB
		}
	}

	/**
	 * admin-ajax.php?action=sm_saved
	 *   op=list              → { in: true, ids, nonce }
	 *   op=add|remove, id    → { ids, saved }
	 *   op=merge, ids (1,2,3) → { ids }
	 */
	public static function ajax() {
		nocache_headers();
		$user = get_current_user_id();
		$op   = sanitize_key( (string) ( $_POST['op'] ?? 'list' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'list' === $op ) {
			wp_send_json_success( array( 'in' => true, 'ids' => self::ids( $user ), 'nonce' => wp_create_nonce( self::NONCE ) ) );
		}
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		if ( 'merge' === $op ) {
			$ids = array_filter( array_map( 'intval', explode( ',', (string) wp_unslash( $_POST['ids'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			wp_send_json_success( array( 'ids' => self::merge( $user, $ids ) ) );
		}
		$id = (int) ( $_POST['id'] ?? 0 );
		if ( 'add' === $op ) {
			$ok = self::add( $user, $id );
			if ( ! $ok ) {
				wp_send_json_error( array( 'code' => 'unavailable', 'ids' => self::ids( $user ) ), 400 );
			}
		} elseif ( 'remove' === $op ) {
			self::remove( $user, $id );
		} else {
			wp_send_json_error( null, 400 );
		}
		wp_send_json_success( array( 'ids' => self::ids( $user ), 'saved' => 'add' === $op ) );
	}

	/** A visitor keeps his list in the browser. */
	public static function ajax_visitor() {
		nocache_headers();
		wp_send_json_success( array( 'in' => false ) );
	}

	/** « Remove » on the page « Saved listings » (works without JavaScript). */
	public static function form_remove() {
		Forms::begin( 'saved_remove' );
		if ( ! is_user_logged_in() ) {
			Forms::back();
		}
		self::remove( get_current_user_id(), (int) Forms::post( 'listing_id' ) );
		Forms::back( array(), __( 'Removed from saved listings', 'sm-core' ) );
	}

	/** Theme: rows of the member (sm_theme_data('saved')). */
	public static function theme_rows( $result ) {
		return null !== $result ? $result : self::rows( get_current_user_id() );
	}
}
