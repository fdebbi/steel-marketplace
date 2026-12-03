<?php
/**
 * Dashboard forms: company profile and personal settings.
 *
 * @package SM\Core
 */

namespace SM\Core\Accounts;

use SM\Core\Audit\AuditLog;
use SM\Core\I18n\Language;
use SM\Core\Support\Forms;

defined( 'ABSPATH' ) || exit;

final class CompanyForms {

	public static function init() {
		add_action( 'admin_post_sm_company_save', array( __CLASS__, 'save_company' ) );
		add_action( 'admin_post_sm_settings_save', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_sm_photo_later', array( __CLASS__, 'photo_later' ) );
	}

	/** 0.13.0: « Later » on the « Add your photo » reminder — hidden for 30 days. */
	public static function photo_later() {
		Forms::begin( 'photo_later' );
		update_user_meta( get_current_user_id(), 'sm_photo_later', time() );
		Forms::back( array(), '', \SM\Core\Routing\Routes::url( 'account' ) );
	}

	public static function save_company() {
		Forms::begin( 'company_save' );
		$user_id = get_current_user_id();
		$company = Companies::for_user( $user_id );
		if ( ! $company || ! Companies::can_manage( $company->id, $user_id ) ) {
			Forms::back( array( __( 'Only the account owner or a manager can edit the company.', 'sm-core' ) ) );
		}

		$errors = array();
		$name   = trim( Forms::post( 'name' ) );
		if ( mb_strlen( $name ) < 2 ) {
			$errors['name'] = __( 'Enter the company or office name (2 to 120 characters).', 'sm-core' );
		}
		$phone = Forms::post( 'phone' );
		if ( '' !== $phone && ! preg_match( '/^[0-9 +().-]{9,20}$/', $phone ) ) {
			$errors['phone'] = __( 'Enter a valid phone number.', 'sm-core' );
		}
		if ( ! Wilayas::exists( Forms::post( 'wilaya' ) ) ) {
			$errors['wilaya'] = __( 'Choose your wilaya.', 'sm-core' );
		}
		$email = Forms::post( 'email' );
		if ( '' !== $email && ! is_email( $email ) ) {
			$errors['email'] = __( 'Enter a valid e-mail address.', 'sm-core' );
		}

		$location = Companies::parse_location( Forms::post( 'lat' ), Forms::post( 'lng' ) );
		if ( is_wp_error( $location ) ) {
			$errors['location'] = $location->get_error_message();
		}

		$activities = array();
		if ( Companies::chooses_activities( $company->account_class ) ) {
			$activities = array_values( array_intersect( (array) Forms::post( 'activities', array() ), Companies::activities( $company->account_class ) ) );
			if ( ! $activities ) {
				$errors['activities'] = 'company' === $company->account_class ? __( 'Choose at least one type of company.', 'sm-core' ) : __( 'Choose at least one trade.', 'sm-core' );
			}
		}
		// Logo (company) or photo (other accounts).
		$logo = \SM\Core\Content\Media::upload( 'logo', array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ), 1, 2 * MB_IN_BYTES );
		if ( $logo['errors'] ) {
			$errors['logo'] = $logo['errors'][0];
		}
		// 0.16.0: cover photo, for the plans that include it.
		$cover = array( 'ids' => array(), 'errors' => array() );
		if ( Companies::is_public_class( $company->account_class ) && ! empty( $_FILES['cover']['name'][0] ) ) { // phpcs:ignore WordPress.Security
			if ( ! Companies::cover_allowed( $company ) ) {
				$errors['cover'] = __( 'The cover photo is available with a paid plan.', 'sm-core' );
			} else {
				$cover = \SM\Core\Content\Media::upload( 'cover', array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ), 1, 5 * MB_IN_BYTES );
				if ( $cover['errors'] ) {
					$errors['cover'] = $cover['errors'][0];
				}
			}
		}
		if ( $errors ) {
			foreach ( $cover['ids'] as $orphan ) {
				wp_delete_attachment( $orphan, true );
			}
			Forms::back( $errors );
		}

		$data = array(
			'name'     => $name,
			'name_ar'  => Forms::post( 'name_ar' ),
			'wilaya'   => Forms::post( 'wilaya' ),
			'commune'  => Forms::post( 'commune' ),
			'address'  => Forms::post( 'address' ),
			'location' => $location,
			'map_public' => '1' === Forms::post( 'map_public' ),
			'phone'    => $phone,
			'email'    => $email,
			'website'  => Forms::post( 'website' ),
			'about_fr' => Forms::post_textarea( 'about_fr' ),
			'about_ar' => Forms::post_textarea( 'about_ar' ),
			'rc_number' => Forms::post( 'rc_number' ),
			'nif'      => Forms::post( 'nif' ),
			'nis'      => Forms::post( 'nis' ),
		);
		if ( $logo['ids'] ) {
			$data['logo_id'] = $logo['ids'][0];
		} elseif ( Forms::post( 'logo_remove' ) ) {
			$data['logo_id'] = 0;
		}
		$old_cover = (int) ( $company->cover_id ?? 0 );
		if ( Companies::cover_allowed( $company ) ) {
			if ( $cover['ids'] ) {
				$data['cover_id'] = $cover['ids'][0];
			} elseif ( Forms::post( 'cover_remove' ) ) {
				$data['cover_id'] = 0;
			}
			$data['cover_pos'] = Forms::post( 'cover_pos' );
		}
		// Professionals present their trade: title, qualifications, specialities, experience.
		// (Partner engineers have their own profile in SM Engineering.)
		if ( 'professional' === $company->account_class ) {
			$data['title_fr'] = Forms::post( 'title_fr' );
			$data['title_ar'] = Forms::post( 'title_ar' );
			$data['profile']  = array(
				'qualifications' => preg_split( '/\r\n|\n/', Forms::post_textarea( 'qualifications' ) ),
				'specialities'   => preg_split( '/\r\n|\n/', Forms::post_textarea( 'specialities' ) ),
				'experience_years' => (int) Forms::post( 'experience_years' ),
			);
		}
		Companies::update_profile( $company->id, $data );
		if ( $old_cover && isset( $data['cover_id'] ) && $data['cover_id'] !== $old_cover ) {
			wp_delete_attachment( $old_cover, true ); // The previous cover is not kept.
		}
		if ( $activities ) {
			Companies::set_activities( $company->id, $activities );
		}
		AuditLog::add( 'company.updated', 'company', $company->id, array( 'activities' => $activities ), $user_id, $company->id );
		Forms::back( array(), __( 'Company profile saved.', 'sm-core' ) );
	}

	public static function save_settings() {
		Forms::begin( 'settings_save' );
		$user_id = get_current_user_id();
		$user    = get_userdata( $user_id );
		$errors  = array();

		$name = trim( Forms::post( 'display_name' ) );
		if ( mb_strlen( $name ) < 3 ) {
			$errors['display_name'] = __( 'Enter your full name.', 'sm-core' );
		}
		$lang = Forms::post( 'language' );
		if ( ! isset( Language::languages()[ $lang ] ) ) {
			$lang = Language::current();
		}

		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- verified in begin(); passwords are not sanitized.
		$current_pw = isset( $_POST['current_password'] ) ? (string) wp_unslash( $_POST['current_password'] ) : '';
		$new_pw     = isset( $_POST['new_password'] ) ? (string) wp_unslash( $_POST['new_password'] ) : '';
		// phpcs:enable
		if ( '' !== $new_pw ) {
			// 0.11.0: an account made with Google or Facebook creates its first password without the current one.
			if ( ! Social::no_password( $user_id ) && ! wp_check_password( $current_pw, $user->user_pass, $user_id ) ) {
				$errors['current_password'] = __( 'Your current password is not correct.', 'sm-core' );
			} elseif ( strlen( $new_pw ) < 10 ) {
				$errors['new_password'] = __( 'The password must have at least 10 characters.', 'sm-core' );
			}
		}
		if ( $errors ) {
			Forms::back( $errors );
		}
		\SM\Core\WhatsApp\WhatsApp::save_prefs( $user_id ); // 0.12.0: WhatsApp alerts.

		wp_update_user( array( 'ID' => $user_id, 'display_name' => $name, 'first_name' => $name ) );
		update_user_meta( $user_id, Language::META, $lang );
		Language::remember( $lang );
		if ( '' !== $new_pw ) {
			wp_set_password( $new_pw, $user_id );
			delete_user_meta( $user_id, Social::NOPASS );
			wp_set_auth_cookie( $user_id, true, is_ssl() );
			AuditLog::add( 'auth.password_changed', 'user', $user_id, array(), $user_id );
		}
		// Redirect to the same page in the chosen language.
		$target = Language::url_for( Forms::redirect_target(), $lang );
		Language::force( $lang );
		Forms::back( array(), __( 'Settings saved.', 'sm-core' ), $target );
	}
}
