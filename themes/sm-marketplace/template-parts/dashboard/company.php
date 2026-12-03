<?php
/**
 * Profile form of a company, a professional or a client (0.13.0): logo or
 * photo, types or trades, presentation, contact. Partner engineers edit their
 * profile in the "partner" view.
 *
 * @var array $args { account: array }
 * @package SM_Marketplace
 */

defined( 'ABSPATH' ) || exit;

$account = $args['account'];
$class   = sm_account_class( $account );
$is_pro  = 'professional' === $class;
$is_cli  = 'client' === $class;
$e       = (array) ( $account['edit'] ?? array() );
$old     = static fn( $f ) => sm_theme_old( $f, $e[ $f ] ?? '' );
$types   = sm_account_types();
$labels  = (array) ( $types['classes'][ $class ]['activities'] ?? array() );
$acts    = (array) sm_theme_old( 'activities', $account['company']['activities'] );
// A type the administrator hid stays shown for the accounts that have it.
foreach ( (array) $account['company']['activities'] as $code ) {
	if ( ! isset( $labels[ $code ] ) && isset( $types['labels'][ $code ] ) && ! in_array( $code, array( 'client', 'engineer' ), true ) ) {
		$labels[ $code ] = $types['labels'][ $code ];
	}
}
// 0.67.0: the default ReuSteel image is shown but is not the account's own logo.
$shown   = (string) ( $account['company']['logo'] ?? '' );
$logo    = empty( $account['company']['logo_default'] ) ? $shown : '';

if ( empty( $account['real'] ) ) {
	sm_component( 'empty-state', array( 'icon' => 'company', 'title' => __( 'Sign in with a real account to edit the company profile.', 'sm-marketplace' ) ) );
	return;
}
if ( empty( $account['can_manage'] ) ) {
	echo '<div class="sm-notice sm-notice--warn">' . sm_get_icon( 'lock' ) . '<p>' . esc_html__( 'Only the account owner or a manager can edit the company.', 'sm-marketplace' ) . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	return;
}
?>
<?php sm_theme_form_open( 'company_save', array( 'class' => 'sm-form sm-form--dash', 'enctype' => 'multipart/form-data' ) ); ?>
	<section class="sm-panel">
		<h2 class="sm-panel__title"><?php echo esc_html( 'company' === $class ? __( 'Company', 'sm-marketplace' ) : __( 'Identity', 'sm-marketplace' ) ); ?></h2>
		<div class="sme-photo">
			<?php sm_avatar( array( 'class' => $class, 'logo' => $shown, 'initials' => $account['company']['initials'] ), 'xl' ); ?>
			<div>
				<label class="sm-upload sm-upload--small">
					<input type="file" name="logo[]" accept="image/jpeg,image/png,image/webp" data-sm-filename>
					<?php sm_icon( 'camera', 'sm-upload__icon' ); ?>
					<strong><?php echo esc_html( 'company' === $class ? ( $logo ? __( 'Change the logo', 'sm-marketplace' ) : __( 'Add your logo', 'sm-marketplace' ) ) : ( $logo ? __( 'Change the photo', 'sm-marketplace' ) : __( 'Add a photo or a logo', 'sm-marketplace' ) ) ); ?></strong>
					<small data-sm-filename-label><?php esc_html_e( 'Square image, JPG, PNG or WebP, 2 MB maximum.', 'sm-marketplace' ); ?></small>
				</label>
				<?php sm_theme_error( 'logo' ); ?>
				<?php if ( $logo ) : ?><?php sm_saved_files( array( 'ids' => array( (int) ( $account['company']['logo_id'] ?? 0 ) ), 'field' => 'logo[]', 'remove' => 'logo_remove' ) ); ?><?php if ( empty( $account['company']['logo_id'] ) ) : ?><label class="sm-check"><input type="checkbox" name="logo_remove" value="1"><span><?php esc_html_e( 'Remove the image', 'sm-marketplace' ); ?></span></label><?php endif; ?><?php endif; ?>
			</div>
		</div>
		<?php
		// 0.69.0: cover photo of the public page (companies and professionals; plans that include it).
		$co = (array) $account['company'];
		if ( in_array( $class, array( 'company', 'professional' ), true ) && '' !== (string) ( $co['cover'] ?? '' ) ) :
			$c_default = (string) ( $co['cover_default'] ?? '' );
			$c_pos     = (string) ( $co['cover_pos'] ?? 'center' );
			$c_name    = sm_t( $co['name'] );
			?>
			<div class="sm-cover-field<?php echo empty( $co['cover_allowed'] ) ? ' is-locked' : ''; ?>" data-sm-cover data-default="<?php echo esc_url( $c_default ); ?>">
				<div class="sm-cover-field__head">
					<span class="sm-cover-field__title"><?php esc_html_e( 'Cover photo', 'sm-marketplace' ); ?></span>
					<?php if ( ! empty( $co['cover_allowed'] ) && ! empty( $account['plan'] ) ) : ?>
						<span class="sm-chip sm-chip--ok"><?php /* translators: %s: plan name. */ echo esc_html( sprintf( __( 'Included in your plan %s', 'sm-marketplace' ), $account['plan'] ) ); ?></span>
					<?php endif; ?>
				</div>
				<div class="sm-cover-field__preview" data-sm-cover-preview style="<?php echo esc_attr( '--smc-cover:url("' . esc_url( (string) $co['cover'] ) . '");--smc-cover-pos:' . ( array( 'top' => 'center top', 'bottom' => 'center bottom' )[ $c_pos ] ?? 'center' ) ); ?>">
					<?php if ( empty( $co['cover_allowed'] ) ) : ?>
						<div class="sm-cover-field__lock">
							<?php sm_icon( 'lock' ); ?>
							<strong><?php esc_html_e( 'Available with a paid plan', 'sm-marketplace' ); ?></strong>
							<span><?php esc_html_e( 'Put a photo of your workshops or of your projects at the top of your page.', 'sm-marketplace' ); ?></span>
							<a class="sm-btn sm-btn--primary sm-btn--sm" href="<?php echo esc_url( sm_page_url( 'account', array( 'view' => 'plan' ) ) ); ?>"><?php esc_html_e( 'See the plans', 'sm-marketplace' ); ?></a>
						</div>
					<?php else : ?>
						<span class="sm-cover-field__name" dir="auto"><?php echo esc_html( $c_name ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( empty( $co['cover_allowed'] ) ) : ?>
					<small class="sm-muted"><?php echo esc_html( 'company' === $class ? __( 'Today your page shows the ReuSteel cover of the companies.', 'sm-marketplace' ) : __( 'Today your page shows the ReuSteel cover of the professionals.', 'sm-marketplace' ) ); ?></small>
				<?php else : ?>
					<div class="sm-cover-field__tools">
						<fieldset class="sm-seg">
							<legend><?php esc_html_e( 'Part to keep', 'sm-marketplace' ); ?></legend>
							<?php foreach ( array( 'top' => __( 'Top', 'sm-marketplace' ), 'center' => __( 'Centre', 'sm-marketplace' ), 'bottom' => __( 'Bottom', 'sm-marketplace' ) ) as $k => $l ) : ?>
								<label><input type="radio" name="cover_pos" value="<?php echo esc_attr( $k ); ?>"<?php checked( $c_pos, $k ); ?> data-sm-cover-pos><span><?php echo esc_html( $l ); ?></span></label>
							<?php endforeach; ?>
						</fieldset>
						<label class="sm-btn sm-btn--ghost sm-btn--sm sm-cover-field__pick">
							<input type="file" name="cover[]" accept="image/jpeg,image/png,image/webp" data-sm-cover-input hidden>
							<?php sm_icon( 'camera' ); ?><span><?php echo esc_html( ! empty( $co['cover_custom'] ) ? __( 'Change the photo', 'sm-marketplace' ) : __( 'Add a cover photo', 'sm-marketplace' ) ); ?></span>
						</label>
						<?php if ( ! empty( $co['cover_custom'] ) ) : ?>
							<label class="sm-check"><input type="checkbox" name="cover_remove" value="1" data-sm-cover-remove><span><?php esc_html_e( 'Remove (ReuSteel cover)', 'sm-marketplace' ); ?></span></label>
						<?php endif; ?>
					</div>
					<?php sm_theme_error( 'cover' ); ?>
					<small class="sm-muted"><?php esc_html_e( 'Wide image, 1600 × 400 pixels recommended, JPG, PNG or WebP, 5 MB maximum. No phone number or e-mail on the photo: your contact details are never public.', 'sm-marketplace' ); ?></small>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<div class="sm-field sm-field--row">
			<div><label for="c-name"><?php echo esc_html( 'company' === $class ? __( 'Company or trade name', 'sm-marketplace' ) : ( $is_pro ? __( 'Name or business name', 'sm-marketplace' ) : __( 'Your name', 'sm-marketplace' ) ) ); ?></label><input id="c-name" name="name" value="<?php echo esc_attr( $old( 'name' ) ); ?>" dir="auto" required<?php sm_theme_aria( 'name' ); ?>><?php sm_theme_error( 'name' ); ?></div>
			<div><label for="c-name-ar"><?php esc_html_e( 'Name in Arabic (optional)', 'sm-marketplace' ); ?></label><input id="c-name-ar" name="name_ar" value="<?php echo esc_attr( $old( 'name_ar' ) ); ?>" lang="ar" dir="rtl"></div>
		</div>
		<?php if ( $is_pro ) : ?>
			<div class="sm-field sm-field--row">
				<div><label for="c-title-fr"><?php esc_html_e( 'Professional title in French', 'sm-marketplace' ); ?></label><input id="c-title-fr" name="title_fr" value="<?php echo esc_attr( $old( 'title_fr' ) ); ?>" lang="fr" dir="ltr" placeholder="Soudeur qualifié — charpente métallique"></div>
				<div><label for="c-title-ar"><?php esc_html_e( 'Professional title in Arabic', 'sm-marketplace' ); ?></label><input id="c-title-ar" name="title_ar" value="<?php echo esc_attr( $old( 'title_ar' ) ); ?>" lang="ar" dir="rtl"></div>
			</div>
		<?php endif; ?>
		<?php if ( $labels ) : ?>
			<fieldset class="sm-field">
				<legend><?php echo esc_html( $is_pro ? __( 'Your trades', 'sm-marketplace' ) : __( 'Type of company', 'sm-marketplace' ) ); ?></legend>
				<div class="sm-checkgrid">
					<?php foreach ( $labels as $key => $label ) : ?>
						<label class="sm-check"><input type="checkbox" name="activities[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $acts, true ) ); ?>><span><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
				</div>
				<?php sm_theme_error( 'activities' ); ?>
				<p class="sm-help"><?php esc_html_e( 'Shown on your public page and used by the directory filters. The kind of account cannot be changed.', 'sm-marketplace' ); ?></p>
			</fieldset>
		<?php endif; ?>
		<div class="sm-field">
			<label for="c-about-fr"><?php esc_html_e( 'Presentation in French', 'sm-marketplace' ); ?></label>
			<textarea id="c-about-fr" name="about_fr" rows="4" lang="fr" dir="ltr"><?php echo esc_textarea( $old( 'about_fr' ) ); ?></textarea>
		</div>
		<div class="sm-field">
			<label for="c-about-ar"><?php esc_html_e( 'Presentation in Arabic', 'sm-marketplace' ); ?></label>
			<textarea id="c-about-ar" name="about_ar" rows="4" lang="ar" dir="rtl"><?php echo esc_textarea( $old( 'about_ar' ) ); ?></textarea>
		</div>
		<?php if ( $is_pro ) : ?>
			<div class="sm-field sm-field--row">
				<div><label for="c-qual"><?php esc_html_e( 'Qualifications (one per line)', 'sm-marketplace' ); ?></label><textarea id="c-qual" name="qualifications" rows="4" dir="auto"><?php echo esc_textarea( $old( 'qualifications' ) ); ?></textarea></div>
				<div><label for="c-spec"><?php esc_html_e( 'Specialisations (one per line)', 'sm-marketplace' ); ?></label><textarea id="c-spec" name="specialities" rows="4" dir="auto"><?php echo esc_textarea( $old( 'specialities' ) ); ?></textarea></div>
			</div>
			<div class="sm-field">
				<label for="c-exp"><?php esc_html_e( 'Years of professional experience', 'sm-marketplace' ); ?></label>
				<input id="c-exp" name="experience_years" type="number" min="0" max="70" inputmode="numeric" dir="ltr" value="<?php echo esc_attr( $old( 'experience_years' ) ); ?>" style="max-inline-size:160px">
			</div>
		<?php endif; ?>
	</section>

	<section class="sm-panel">
		<h2 class="sm-panel__title"><?php esc_html_e( 'Contact and location', 'sm-marketplace' ); ?></h2>
		<div class="sm-field sm-field--row">
			<div>
				<label for="c-wilaya"><?php esc_html_e( 'Wilaya', 'sm-marketplace' ); ?></label>
				<select id="c-wilaya" name="wilaya"<?php sm_theme_aria( 'wilaya' ); ?>>
					<?php foreach ( sm_theme_wilayas() as $code => $name ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $old( 'wilaya' ), (string) $code ); ?>><?php echo esc_html( $code . ' — ' . sm_t( $name ) ); ?></option><?php endforeach; ?>
				</select>
				<?php sm_theme_error( 'wilaya' ); ?>
			</div>
			<?php sm_component( 'commune-field', array( 'name' => 'commune', 'id' => 'c-commune', 'wilaya' => (string) $old( 'wilaya' ), 'wilaya_select' => '#c-wilaya', 'value' => (string) $old( 'commune' ), 'class' => 'sm-commune' ) ); // 0.41.0: list of the wilaya. ?>
		</div>
		<div class="sm-field"><label for="c-address"><?php esc_html_e( 'Address', 'sm-marketplace' ); ?></label><input id="c-address" name="address" value="<?php echo esc_attr( $old( 'address' ) ); ?>" dir="auto"></div>
		<?php if ( ! $is_cli ) : ?>
		<?php
		sm_component(
			'location-map',
			array(
				'mode'          => 'picker',
				'lat'           => $old( 'lat' ),
				'lng'           => $old( 'lng' ),
				'map_public'    => sm_theme_old( 'map_public', $e['map_public'] ?? 1 ),
				'wilaya_select' => '#c-wilaya',
			)
		);
		?>
		<?php endif; ?>
		<div class="sm-field sm-field--row sm-field--row3">
			<div><label for="c-phone"><?php echo esc_html( $is_cli ? __( 'Phone', 'sm-marketplace' ) : __( 'Public phone', 'sm-marketplace' ) ); ?></label><input id="c-phone" name="phone" type="tel" value="<?php echo esc_attr( $old( 'phone' ) ); ?>" dir="ltr"<?php sm_theme_aria( 'phone' ); ?>><?php sm_theme_error( 'phone' ); ?></div>
			<div><label for="c-email"><?php echo esc_html( $is_cli ? __( 'E-mail', 'sm-marketplace' ) : __( 'Public e-mail', 'sm-marketplace' ) ); ?></label><input id="c-email" name="email" type="email" value="<?php echo esc_attr( $old( 'email' ) ); ?>" dir="ltr"<?php sm_theme_aria( 'email' ); ?>><?php sm_theme_error( 'email' ); ?></div>
			<div><label for="c-web"><?php esc_html_e( 'Website', 'sm-marketplace' ); ?></label><input id="c-web" name="website" type="url" value="<?php echo esc_attr( $old( 'website' ) ); ?>" dir="ltr" placeholder="https://"></div>
		</div>
	</section>

	<?php if ( 'company' === $class ) : ?>
		<section class="sm-panel">
			<h2 class="sm-panel__title"><?php esc_html_e( 'Registration numbers', 'sm-marketplace' ); ?></h2>
			<p class="sm-help"><?php esc_html_e( 'Stored encrypted and never shown publicly. Only the platform team sees them during verification.', 'sm-marketplace' ); ?></p>
			<div class="sm-field sm-field--row sm-field--row3">
				<div><label for="c-rc"><?php esc_html_e( 'RC number', 'sm-marketplace' ); ?></label><input id="c-rc" name="rc_number" value="<?php echo esc_attr( $old( 'rc_number' ) ); ?>" dir="ltr" autocomplete="off"></div>
				<div><label for="c-nif">NIF</label><input id="c-nif" name="nif" value="<?php echo esc_attr( $old( 'nif' ) ); ?>" dir="ltr" inputmode="numeric" autocomplete="off"></div>
				<div><label for="c-nis">NIS</label><input id="c-nis" name="nis" value="<?php echo esc_attr( $old( 'nis' ) ); ?>" dir="ltr" inputmode="numeric" autocomplete="off"></div>
			</div>
		</section>
	<?php endif; ?>

	<div class="sm-stepper__nav">
		<?php if ( ! $is_cli ) : ?>
			<a class="sm-btn sm-btn--ghost" href="<?php echo esc_url( sm_page_url( 'company', array( 'c' => $account['company']['slug'] ) ) ); ?>" target="_blank" rel="noopener"><?php sm_icon( 'eye' ); ?><?php esc_html_e( 'View public page', 'sm-marketplace' ); ?></a>
		<?php else : ?>
			<p class="sm-help"><?php sm_icon( 'lock' ); ?> <?php esc_html_e( 'Client accounts have no public page. Your listings show “Private seller”.', 'sm-marketplace' ); ?></p>
		<?php endif; ?>
		<button class="sm-btn sm-btn--accent" type="submit"><?php sm_icon( 'check' ); ?><?php esc_html_e( 'Save', 'sm-marketplace' ); ?></button>
	</div>
</form>
