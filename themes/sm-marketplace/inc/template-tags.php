<?php
/**
 * Presentation helpers. No business rules here: formatting and markup only.
 *
 * @package SM_Marketplace
 */

defined( 'ABSPATH' ) || exit;

/**
 * Echo an inline SVG icon from the sprite.
 *
 * Directional icons (chevrons, arrows) carry .sm-icon--dir so CSS mirrors them in RTL.
 */
function sm_icon( $name, $class = '', $label = '' ) {
	$directional = array( 'chevron-end', 'chevron-start', 'arrow-end' );
	$classes     = trim( 'sm-icon ' . ( in_array( $name, $directional, true ) ? 'sm-icon--dir ' : '' ) . $class );
	$a11y        = $label ? 'role="img" aria-label="' . esc_attr( $label ) . '"' : 'aria-hidden="true" focusable="false"';
	printf( '<svg class="%1$s" %2$s><use href="#i-%3$s"></use></svg>', esc_attr( $classes ), $a11y, esc_attr( $name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/** Return the icon markup instead of printing it. */
function sm_get_icon( $name, $class = '', $label = '' ) {
	ob_start();
	sm_icon( $name, $class, $label );
	return ob_get_clean();
}

/**
 * The "✦ AI" mark (0.44.0): one look, in the AI colour only, on every tool that
 * uses the AI assistant (sm-ai), so users know what goes through the AI.
 * Never on the weight engine or other plain calculations.
 */
/**
 * Attributes of a form whose answer comes from the AI (0.51.0): on submit, a common
 * waiting screen covers the tool (or $scope, a CSS selector): « ✦ » animated, the
 * title, « up to a minute », seconds counter, button blocked (one credit only).
 */
function sm_ai_wait_attrs( $title, $scope = '' ) {
	return array_filter(
		array(
			'data-sm-ai-wait'  => $title,
			'data-sm-ai-sub'   => __( 'It can take up to a minute. Do not close the page.', 'sm-marketplace' ),
			'data-sm-ai-slow'  => __( 'The answer is taking longer: please wait a little more.', 'sm-marketplace' ),
			'data-sm-ai-scope' => $scope,
		)
	);
}

/**
 * Price of an AI tool where it is used (0.55.0): « 1 credit », « 3 credits », or
 * « Free ». The price is set by the administrator (sm-ai 0.7.0).
 */
function sm_ai_price( $credits ) {
	$credits = (int) $credits;
	if ( $credits <= 0 ) {
		return __( 'Free', 'sm-marketplace' );
	}
	/* translators: %d: AI credits. */
	return sprintf( _n( '%d credit', '%d credits', $credits, 'sm-marketplace' ), $credits );
}

function sm_ai_badge( $class = '' ) {
	printf(
		'<span class="%1$s" title="%2$s">%3$s<span>%4$s</span></span>',
		esc_attr( trim( 'sm-ai-badge ' . $class ) ),
		esc_attr__( 'Uses artificial intelligence: suggestions to check', 'sm-marketplace' ),
		sm_get_icon( 'ai' ), // phpcs:ignore WordPress.Security.EscapeOutput
		esc_html__( 'AI', 'sm-marketplace' )
	);
}

/**
 * Render a component from template-parts/components/{name}.php with $args.
 * Plugins and child themes can override a component through the sm_component_path filter.
 */
function sm_component( $name, $args = array() ) {
	$path = apply_filters( 'sm_component_path', '', $name, $args );
	if ( $path && file_exists( $path ) ) {
		load_template( $path, false, $args );
		return;
	}
	get_template_part( 'template-parts/components/' . $name, null, $args );
}

/**
 * Pick the current language value of a multilingual field.
 *
 * @param array|string $field Either a plain string or array( 'fr' => ..., 'ar' => ... ).
 * @return array{text:string,lang:string,fallback:bool}
 */
function sm_field( $field ) {
	if ( ! is_array( $field ) ) {
		return array( 'text' => (string) $field, 'lang' => '', 'fallback' => false );
	}
	$lang = sm_theme_current_language();
	if ( ! empty( $field[ $lang ] ) ) {
		return array( 'text' => $field[ $lang ], 'lang' => $lang, 'fallback' => false );
	}
	// English: the platform's default data is translated from its French text (sm-core 0.8.0).
	if ( 'en' === $lang && ! empty( $field['fr'] ) && function_exists( 'sm_en' ) && sm_en( $field['fr'] ) !== $field['fr'] ) {
		return array( 'text' => sm_en( $field['fr'] ), 'lang' => 'en', 'fallback' => false );
	}
	foreach ( $field as $code => $text ) {
		if ( '' !== $text ) {
			return array( 'text' => $text, 'lang' => $code, 'fallback' => true );
		}
	}
	return array( 'text' => '', 'lang' => '', 'fallback' => false );
}

/** Shortcut: translated text of a multilingual field. */
function sm_t( $field ) {
	return sm_field( $field )['text'];
}

/**
 * Echo a multilingual field. When it falls back to another language, the text keeps
 * its own lang/dir attributes so Arabic inside French (or the reverse) renders correctly.
 */
function sm_e( $field, $tag = 'span' ) {
	$f = sm_field( $field );
	if ( $f['fallback'] ) {
		$languages = sm_theme_languages();
		$dir       = $languages[ $f['lang'] ]['dir'] ?? 'auto';
		printf( '<%1$s lang="%2$s" dir="%3$s">%4$s</%1$s>', tag_escape( $tag ), esc_attr( $f['lang'] ), esc_attr( $dir ), esc_html( $f['text'] ) );
		return;
	}
	echo esc_html( $f['text'] );
}

/**
 * Number formatting with Western digits in every language (decision 2 of Phase 0).
 * French style: narrow no-break space as thousands separator, comma as decimal mark.
 */
function sm_number( $value, $decimals = 0 ) {
	return number_format( (float) $value, $decimals, ',', "\u{202F}" );
}

/** Currency suffix for DZD in the current language. */
function sm_currency_label() {
	return 'ar' === sm_theme_current_language() ? 'دج' : 'DA';
}

/** Money: "1 234 567 DA" / "1 234 567 دج". */
function sm_money( $value, $decimals = 0 ) {
	return sm_number( $value, $decimals ) . "\u{00A0}" . sm_currency_label();
}

/**
 * Price per unit as one bidi-safe block: "245 DA/kg" in French, "245 دج/kg" in Arabic.
 * Returns HTML (escaped). $small wraps the unit in <small>.
 */
function sm_per_unit( $value, $unit = 'kg', $small = false, $decimals = 0 ) {
	$dir  = 'rtl' === sm_theme_dir() ? 'rtl' : 'ltr';
	$text = sm_currency_label() . '/' . $unit;
	$u    = '<bdi dir="' . $dir . '" class="sm-unit">' . esc_html( $text ) . '</bdi>';
	return '<bdi class="sm-perunit">' . esc_html( sm_number( $value, $decimals ) ) . "\u{00A0}" . ( $small ? '<small>' . $u . '</small>' : $u ) . '</bdi>';
}

/** Short unit of a price ("kg", "m²", "ml", "pièce"). */
function sm_price_unit_label( $unit ) {
	$labels = array(
		'kg'   => 'kg',
		'm2'   => 'm²',
		'ml'   => 'ml',
		'unit' => __( 'piece', 'sm-marketplace' ),
		'lot'  => __( 'lot', 'sm-marketplace' ),
	);
	return $labels[ $unit ] ?? 'kg';
}

/** Main price of a listing: price per kg, or per its own unit (m², piece…). */
function sm_listing_price( array $item, $small = true ) {
	$unit = $item['price_unit'] ?? 'kg';
	if ( 'kg' !== $unit && ! empty( $item['price'] ) ) {
		return sm_per_unit( $item['price'], sm_price_unit_label( $unit ), $small );
	}
	return sm_per_unit( $item['price_per_kg'], 'kg', $small );
}

/** Allowed markup for pre-formatted technical values (spec tables). */
function sm_kses_tech( $html ) {
	return wp_kses(
		$html,
		array(
			'bdi'    => array( 'dir' => true, 'class' => true ),
			'small'  => array(),
			'strong' => array(),
			'a'      => array( 'href' => true ), // 0.60.0: link to the page « type × wilaya ».
		)
	);
}

/**
 * Sizes of a family grouped for the size list (0.36.0): tubes by outside size
 * (40 × 40, 80 × 40, Ø 48,3), flats by width. Other families: one group.
 *
 * @param array $family Family from sm_theme_data( 'weight_family' ).
 * @return array label => list of sections ('' = no group label).
 */
function sm_size_groups( array $family ) {
	$groups = array();
	$shape  = (string) ( $family['shape'] ?? '' );
	$n      = static fn( $x ) => sm_number( $x, fmod( (float) $x, 1 ) ? 1 : 0 );
	foreach ( (array) ( $family['sections'] ?? array() ) as $s ) {
		$d = (array) $s['dims'];
		if ( 'rhs' === $shape && isset( $d['h'], $d['b'] ) ) {
			$key = $n( $d['h'] ) . ' × ' . $n( $d['b'] );
		} elseif ( 'chs' === $shape && isset( $d['d'] ) ) {
			$key = 'Ø ' . $n( $d['d'] );
		} elseif ( 'flat' === $shape && isset( $d['b'] ) ) {
			/* translators: %s: width of a flat bar in mm. */
			$key = sprintf( __( 'Width %s mm', 'sm-marketplace' ), $n( $d['b'] ) );
		} else {
			$key = '';
		}
		$groups[ $key ][] = $s;
	}
	return $groups;
}

/** Technical value kept left-to-right inside any sentence (IPE 200, 12 m, S275JR). */
function sm_tech( $text ) {
	return '<bdi dir="ltr" class="sm-tech">' . esc_html( $text ) . '</bdi>';
}

/**
 * Weight with unit (0.20.0): under 1 000 kg in kg ("850 kg"); from 1 000 kg in
 * tonnes, with the kilograms in small ("1,25 t — (1 250 kg)"). Tonnes keep at
 * most two decimals, without trailing zeros. Display only: inputs and
 * calculations stay in kg.
 */
function sm_kg( $value, $decimals = 0 ) {
	$value = (float) $value;
	if ( abs( $value ) < 1000 ) {
		return sm_tech( sm_number( $value, $decimals ) . "\u{00A0}kg" );
	}
	// 0.32.0: "41,79 t — (41 789 kg)".
	return '<span class="sm-weight">' . sm_tech( sm_tonnes( $value ) ) . ' <small class="sm-weight__kg">— (' . sm_tech( sm_number( $value, $decimals ) . "\u{00A0}kg" ) . ')</small></span>';
}

/** Tonnes as text, e.g. "1,25 t" ("1,25 طن" in Arabic). */
function sm_tonnes( $kg ) {
	$t    = round( (float) $kg / 1000, 2 );
	$text = sm_number( $t, 2 );
	$text = preg_replace( '/,?0+$/', '', $text ); // 12,50 -> 12,5 ; 32,00 -> 32
	return $text . "\u{00A0}" . ( 'ar' === sm_theme_current_language() ? 'طن' : 't' );
}

/**
 * Logical page URLs. Plugins replace them via the sm_page_url filter once they own
 * real routes; the demo installer maps them to WordPress pages meanwhile.
 */
function sm_page_url( $key, $args = array() ) {
	$url = apply_filters( 'sm_page_url', '', $key, $args );
	if ( $url ) {
		return $url; // 0.58.0: the routing plugins already place the arguments (/annonce/{name}-552/, not /annonce/552/?id=552).
	}
	$map     = get_option( 'sm_theme_pages', array() );
	$page_id = $map[ $key ] ?? 0;
	$url     = $page_id ? get_permalink( $page_id ) : home_url( '/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

/** Labels of reuse condition levels (the five classes of the brief). */
function sm_condition_labels() {
	return array(
		'new_surplus' => __( 'New unused surplus', 'sm-marketplace' ),
		'excellent'   => __( 'Excellent used condition', 'sm-marketplace' ),
		'good'        => __( 'Good used condition', 'sm-marketplace' ),
		'inspection'  => __( 'Requires inspection or treatment', 'sm-marketplace' ),
		'scrap'       => __( 'Scrap / recycling only', 'sm-marketplace' ),
	);
}

/** Position of a condition on the 5-step scale (1 = best). */
function sm_condition_level( $code ) {
	if ( 'new' === $code ) {
		return 1; // Buildings: new.
	}
	$keys = array_keys( sm_condition_labels() );
	$pos  = array_search( $code, $keys, true );
	return false === $pos ? 0 : $pos + 1;
}

/** Label of a weight source. */
function sm_weight_source_label( $source ) {
	$labels = array(
		'actual'    => __( 'Actual weight', 'sm-marketplace' ),
		'estimated' => __( 'Estimated weight', 'sm-marketplace' ),
		'partial'   => __( 'Weight of the declared elements', 'sm-marketplace' ), // Buildings (0.31.0): not the whole structure.
	);
	return $labels[ $source ] ?? __( 'Theoretical weight', 'sm-marketplace' );
}

/** Short label of a weight source, for cards. */
function sm_weight_source_short( $source ) {
	$labels = array(
		'actual'    => __( 'actual', 'sm-marketplace' ),
		'estimated' => __( 'estimated', 'sm-marketplace' ),
		'partial'   => __( 'declared elements', 'sm-marketplace' ),
	);
	return $labels[ $source ] ?? __( 'theoretical', 'sm-marketplace' );
}

/** Market labels. */
function sm_market_labels() {
	return array(
		'products'  => __( 'Steel products', 'sm-marketplace' ),
		'reuse'     => __( 'Steel reuse', 'sm-marketplace' ),
		'buildings' => __( 'Steel buildings', 'sm-marketplace' ),
		'services'  => __( 'Fabrication & installation', 'sm-marketplace' ),
		'engineers' => __( 'Engineering', 'sm-marketplace' ),
	);
}

/**
 * Account classes with their types (companies) and trades (professionals), as
 * set by the administrator in SM Core. Fallback for the demo without plugins.
 *
 * @return array{classes: array, labels: array}
 */
function sm_account_types() {
	static $types = null;
	if ( null !== $types ) {
		return $types;
	}
	$data = sm_theme_data( 'account_types' );
	if ( is_array( $data ) && ! empty( $data['classes'] ) ) {
		$types = $data;
		return $types;
	}
	$company = array(
		'construction' => __( 'Steel construction contractor', 'sm-marketplace' ),
		'manufacturer' => __( 'Manufacturing', 'sm-marketplace' ),
		'supplier'     => __( 'Supply and distribution', 'sm-marketplace' ),
		'recycler'     => __( 'Recycling and scrap', 'sm-marketplace' ),
		'dismantler'   => __( 'Dismantling and second-hand resale', 'sm-marketplace' ),
	);
	$trades  = array(
		'trade_fabricator'  => __( 'Structural steel fabricator', 'sm-marketplace' ),
		'trade_erector'     => __( 'Steel structure erector', 'sm-marketplace' ),
		'trade_roofing'     => __( 'Roofing and cladding installer', 'sm-marketplace' ),
		'trade_welder'      => __( 'Welder', 'sm-marketplace' ),
		'trade_boilermaker' => __( 'Boilermaker', 'sm-marketplace' ),
		'trade_metalworker' => __( 'Metalworker (locksmith)', 'sm-marketplace' ),
		'trade_lifting'     => __( 'Lifting and handling', 'sm-marketplace' ),
		'trade_painting'    => __( 'Sandblasting and painting', 'sm-marketplace' ),
	);
	$types = array(
		'classes' => array(
			'company'      => array( 'label' => __( 'Company', 'sm-marketplace' ), 'public' => true, 'chooses' => true, 'activities' => $company ),
			'professional' => array( 'label' => __( 'Professional', 'sm-marketplace' ), 'public' => true, 'chooses' => true, 'activities' => $trades ),
			'client'       => array( 'label' => __( 'Client', 'sm-marketplace' ), 'public' => false, 'chooses' => false, 'activities' => array() ),
			'engineer'     => array( 'label' => __( 'Partner engineer', 'sm-marketplace' ), 'public' => false, 'chooses' => false, 'activities' => array() ),
		),
		'labels'  => $company + $trades + array( 'client' => __( 'Client', 'sm-marketplace' ), 'engineer' => __( 'Partner engineer', 'sm-marketplace' ) ),
	);
	return $types;
}

/** Account class of an account or company array ('company', 'professional', 'client', 'engineer'); maps the demo's former names. */
function sm_account_class( $data ) {
	$class = (string) ( $data['class'] ?? 'company' );
	$map   = array( 'commercial' => 'company', 'engineering' => 'engineer' );
	return $map[ $class ] ?? $class;
}

/** Label of an account class. */
function sm_class_label( $class ) {
	$types = sm_account_types();
	return $types['classes'][ $class ]['label'] ?? $class;
}

/** Labels of the types and trades (code => label), in the current language. */
function sm_activity_labels() {
	return sm_account_types()['labels'];
}

/**
 * Avatar of an account: its logo / photo, or its initials.
 *
 * @param array  $company Company (theme shape: logo, initials, class).
 * @param string $size    sm (32), md (48, default), lg (88).
 */
function sm_avatar( $company, $size = 'md' ) {
	$class = sm_account_class( $company );
	$logo  = (string) ( $company['logo'] ?? ( $company['photo'] ?? '' ) );
	$cls   = 'sm-avatar sm-avatar--' . $class . ( 'md' !== $size ? ' sm-avatar--' . $size : '' ) . ( $logo ? ' sm-avatar--img' : '' );
	if ( $logo ) {
		printf( '<span class="%s" aria-hidden="true"><img src="%s" alt="" loading="lazy" decoding="async"></span>', esc_attr( $cls ), esc_url( $logo ) );
		return;
	}
	printf( '<span class="%s" aria-hidden="true">%s</span>', esc_attr( $cls ), esc_html( (string) ( $company['initials'] ?? 'SM' ) ) );
}

/** Verification level labels. */
function sm_verification_label( $level, $class = '' ) {
	$labels = array(
		0 => __( 'Not verified', 'sm-marketplace' ),
		1 => __( 'Account verified', 'sm-marketplace' ),
		2 => sm_verified_label( $class ),
		3 => __( 'Verified engineer', 'sm-marketplace' ),
	);
	return $labels[ (int) $level ] ?? $labels[0];
}

/**
 * Badge of an account whose registry / documents the platform checked:
 * "Verified company" or "Verified professional".
 */
function sm_verified_label( $class = '' ) {
	return 'professional' === $class ? __( 'Verified professional', 'sm-marketplace' ) : __( 'Verified company', 'sm-marketplace' );
}

/** Relative date ("3 days ago"), translated by the theme itself. */
function sm_ago( $date ) {
	$diff = max( 0, time() - strtotime( $date ) );
	if ( $diff < HOUR_IN_SECONDS ) {
		return __( 'just now', 'sm-marketplace' );
	}
	if ( $diff < DAY_IN_SECONDS ) {
		$n = (int) floor( $diff / HOUR_IN_SECONDS );
		/* translators: %s: number of hours. */
		return sprintf( _n( '%s hour ago', '%s hours ago', $n, 'sm-marketplace' ), $n );
	}
	$n = (int) floor( $diff / DAY_IN_SECONDS );
	/* translators: %s: number of days. */
	return sprintf( _n( '%s day ago', '%s days ago', $n, 'sm-marketplace' ), $n );
}

/** Brand block (logo or name). */
function sm_brand() {
	echo '<a class="sm-brand" href="' . esc_url( home_url( '/' ) ) . '" rel="home">';
	if ( has_custom_logo() ) {
		$logo_id = get_theme_mod( 'custom_logo' );
		echo wp_get_attachment_image( $logo_id, 'full', false, array( 'class' => 'sm-brand__logo', 'alt' => esc_attr( sm_theme_brand_name() ) ) );
	} else {
		echo '<span class="sm-brand__mark" aria-hidden="true"><svg viewBox="0 0 32 32"><path d="M5 7h22v4H18.5v10H27v4H5v-4h8.5V11H5z" fill="currentColor"/></svg></span>';
		// "ReuSteel" -> "Reu" + accented "Steel" (any CamelCase name is split the same way).
		$name = sm_theme_brand_name();
		if ( preg_match( '/^(\p{Lu}\p{Ll}+)(\p{Lu}.*)$/u', $name, $m ) ) {
			echo '<span class="sm-brand__name">' . esc_html( $m[1] ) . '<span class="sm-brand__accent">' . esc_html( $m[2] ) . '</span></span>';
		} else {
			echo '<span class="sm-brand__name">' . esc_html( $name ) . '</span>';
		}
	}
	echo '</a>';
}

/** Breadcrumb from an array of [label, url]. The last item is the current page. */
function sm_breadcrumb( array $items ) {
	echo '<nav class="sm-breadcrumb" aria-label="' . esc_attr__( 'Breadcrumb', 'sm-marketplace' ) . '"><ol>';
	echo '<li><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( 'Home', 'sm-marketplace' ) . '</a></li>';
	$last = count( $items ) - 1;
	foreach ( $items as $i => $item ) {
		if ( $i === $last || empty( $item[1] ) ) {
			echo '<li aria-current="page">' . esc_html( $item[0] ) . '</li>';
		} else {
			echo '<li><a href="' . esc_url( $item[1] ) . '">' . esc_html( $item[0] ) . '</a></li>';
		}
	}
	echo '</ol></nav>';
}

/** Image URL for a listing (demo images are SVG illustrations). */
function sm_image_url( $image ) {
	if ( is_numeric( $image ) ) {
		return wp_get_attachment_image_url( (int) $image, 'sm-card' );
	}
	if ( is_string( $image ) && 0 === strpos( $image, 'demo:' ) ) {
		return SM_THEME_URI . '/assets/demo/' . substr( $image, 5 ) . '.svg';
	}
	return is_string( $image ) ? $image : '';
}

/** Labels of the quantity units of a request for quotation. */
function sm_rfq_unit_label( $unit, $qty = 2 ) {
	$labels = array(
		'pieces' => _n( 'piece', 'pieces', max( 1, (int) ceil( (float) $qty ) ), 'sm-marketplace' ),
		'kg'     => 'kg',
		't'      => 't',
		'm'      => 'm',
		'm2'     => 'm²',
		'lot'    => __( 'lot', 'sm-marketplace' ),
	);
	return $labels[ $unit ] ?? $unit;
}

/** Status labels of a request for quotation. */
function sm_rfq_status_labels() {
	return array(
		'pending'  => __( 'Waiting for review', 'sm-marketplace' ),
		'open'     => __( 'Open for offers', 'sm-marketplace' ),
		'awarded'  => __( 'Awarded', 'sm-marketplace' ),
		'closed'   => __( 'Closed', 'sm-marketplace' ),
		'expired'  => __( 'Deadline passed', 'sm-marketplace' ),
		'rejected' => __( 'Changes requested', 'sm-marketplace' ),
	);
}

/** Status labels of an offer. */
function sm_offer_status_labels() {
	return array(
		'submitted'   => __( 'Sent', 'sm-marketplace' ),
		'shortlisted' => __( 'Shortlisted', 'sm-marketplace' ),
		'accepted'    => __( 'Accepted', 'sm-marketplace' ),
		'declined'    => __( 'Not retained', 'sm-marketplace' ),
		'withdrawn'   => __( 'Withdrawn', 'sm-marketplace' ),
	);
}

/** Date as "12 nov. 2026" in the current language. */
function sm_date( $ymd ) {
	if ( ! $ymd || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', (string) $ymd, $m ) ) {
		return '';
	}
	$months = array(
		'fr' => array( 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.' ),
		'ar' => array( 'جانفي', 'فيفري', 'مارس', 'أفريل', 'ماي', 'جوان', 'جويلية', 'أوت', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر' ),
		'en' => array( 'Jan.', 'Feb.', 'March', 'April', 'May', 'June', 'July', 'Aug.', 'Sept.', 'Oct.', 'Nov.', 'Dec.' ), // 0.63.0
	);
	$lang = sm_theme_current_language();
	$lang = isset( $months[ $lang ] ) ? $lang : 'fr';
	return (int) $m[3] . "\u{00A0}" . $months[ $lang ][ (int) $m[2] - 1 ] . "\u{00A0}" . $m[1];
}

/** Public number of the request being viewed on the RFQ page (0 = the board). */
function sm_theme_current_rfq_id() {
	$id = get_query_var( 'sm_id' );
	return absint( $id ? $id : sm_theme_query_arg( 'id', 0 ) );
}

/** Units of an indicative service price. */
function sm_service_unit_label( $unit ) {
	$labels = array(
		'project' => __( 'project', 'sm-marketplace' ),
		'kg'      => 'kg',
		't'       => 't',
		'm2'      => 'm²',
		'ml'      => 'ml',
		'piece'   => __( 'piece', 'sm-marketplace' ),
		'hour'    => __( 'hour', 'sm-marketplace' ),
		'day'     => __( 'day', 'sm-marketplace' ),
	);
	return $labels[ $unit ] ?? $unit;
}

/** "On quotation" or "From 180 DA/kg" (safe HTML). */
function sm_service_price( array $service ) {
	if ( 'from' !== ( $service['price_mode'] ?? '' ) || empty( $service['price_from'] ) ) {
		return esc_html__( 'On quotation', 'sm-marketplace' );
	}
	/* translators: %s: price with unit. */
	return sprintf( esc_html__( 'From %s', 'sm-marketplace' ), sm_per_unit( $service['price_from'], sm_service_unit_label( $service['price_unit'] ) ) );
}

/** Status labels of a service request. */
function sm_service_request_labels() {
	return array(
		'new'               => __( 'New', 'sm-marketplace' ),
		'quoted'            => __( 'Quote sent', 'sm-marketplace' ),
		'accepted'          => __( 'Accepted', 'sm-marketplace' ),
		'declined'          => __( 'Quote declined', 'sm-marketplace' ),
		'declined_provider' => __( 'Declined by the provider', 'sm-marketplace' ),
		'cancelled'         => __( 'Cancelled', 'sm-marketplace' ),
	);
}

/** Lines of a free text as a list ("one per line" fields). */
function sm_lines( $text ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\n/', (string) $text ) ) ) );
}

/** Status pill of a mission (tone from SM Engineering: action, progress, review, done, off). */
function sm_mission_status( array $mission ) {
	$tones = array( 'action' => 'warn', 'progress' => 'info', 'review' => 'info', 'done' => 'ok', 'off' => 'muted' );
	printf( '<span class="sm-status sm-status--%s">%s</span>', esc_attr( $tones[ $mission['tone'] ?? 'off' ] ?? 'muted' ), esc_html( (string) ( $mission['label'] ?? '' ) ) );
}

/**
 * Files already saved on a form (0.15.0): thumbnail or file icon, name, and —
 * with JavaScript — "Replace" and "Delete" buttons (delete can be undone until
 * the form is saved). Without JavaScript the plain checkbox stays usable.
 *
 * @param array $args {
 *     @type int[]  $ids    Attachment ids.
 *     @type string $field  Name of the file input of the form (e.g. "photos[]"), used by "Replace".
 *     @type string $keep   Name of the "keep" checkboxes (checked = kept), e.g. "keep_photos[]".
 *     @type string $remove Or: name of a single "remove" checkbox (checked = deleted), e.g. "logo_remove".
 * }
 */
function sm_saved_files( array $args ) {
	$args = wp_parse_args( $args, array( 'ids' => array(), 'field' => '', 'keep' => '', 'remove' => '' ) );
	$ids  = array_values( array_filter( array_map( 'absint', (array) $args['ids'] ) ) );
	if ( ! $ids ) {
		return;
	}
	$mode = $args['remove'] ? 'remove' : 'keep';
	echo '<ul class="sm-saved" role="list" data-sm-saved data-sm-saved-field="' . esc_attr( $args['field'] ) . '" data-sm-saved-mode="' . esc_attr( $mode ) . '">';
	foreach ( $ids as $aid ) {
		$file  = (string) get_attached_file( $aid );
		$name  = $file ? wp_basename( $file ) : get_the_title( $aid );
		$ext   = strtoupper( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		$image = wp_attachment_is_image( $aid ) ? wp_get_attachment_image_src( $aid, 'thumbnail' ) : false;
		echo '<li class="sm-saved__item">';
		echo '<span class="sm-saved__thumb">' . ( $image ? '<img src="' . esc_url( $image[0] ) . '" alt="" loading="lazy">' : sm_get_icon( 'file' ) . '<small>' . esc_html( $ext ) . '</small>' ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<span class="sm-saved__info"><span class="sm-saved__name">' . esc_html( $name ) . '</span>';
		echo '<span class="sm-saved__state" data-sm-saved-state>' . esc_html__( 'Saved', 'sm-marketplace' ) . '</span></span>';
		if ( 'keep' === $mode ) {
			echo '<label class="sm-check sm-saved__check"><input type="checkbox" name="' . esc_attr( $args['keep'] ) . '" value="' . esc_attr( $aid ) . '" checked><span>' . esc_html__( 'Keep', 'sm-marketplace' ) . '</span></label>';
		} else {
			echo '<label class="sm-check sm-saved__check"><input type="checkbox" name="' . esc_attr( $args['remove'] ) . '" value="1"><span>' . esc_html__( 'Delete', 'sm-marketplace' ) . '</span></label>';
		}
		echo '<span class="sm-saved__actions" data-sm-saved-actions hidden>';
		if ( $args['field'] ) {
			echo '<button type="button" class="sm-btn sm-btn--ghost sm-btn--sm" data-sm-saved-replace>' . sm_get_icon( 'upload' ) . esc_html__( 'Replace', 'sm-marketplace' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '<button type="button" class="sm-btn sm-btn--ghost sm-btn--sm sm-saved__del" data-sm-saved-delete>' . sm_get_icon( 'trash' ) . '<span>' . esc_html__( 'Delete', 'sm-marketplace' ) . '</span></button>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</span></li>';
	}
	echo '</ul>';
}

/** Service tags without the one that is already the title (0.15.3: the title is the service name). */
function sm_service_tags( array $service ) {
	$title = sm_t( (array) ( $service['title'] ?? array() ) );
	return array_values( array_filter( (array) ( $service['tags'] ?? array() ), static fn( $t ) => sm_t( (array) $t ) !== $title ) );
}

/**
 * One limit of a plan for display (Phase 10). -1 = unlimited; contacts and
 * featured are yes / no. Returns plain text.
 */
function sm_plan_value( $key, $value ) {
	if ( in_array( $key, array( 'contacts', 'featured', 'stock_tools' ), true ) ) {
		return $value ? __( 'Yes', 'sm-marketplace' ) : __( 'No', 'sm-marketplace' );
	}
	if ( -1 === (int) $value ) {
		return __( 'Unlimited', 'sm-marketplace' );
	}
	return in_array( $key, array( 'weight_t', 'stock_t' ), true ) ? sm_tonnes( (float) $value * 1000 ) : sm_number( $value );
}

/** Saving of the yearly price against twelve months, or 0. */
function sm_plan_saving( array $plan ) {
	return max( 0, (float) $plan['price_month'] * 12 - (float) $plan['price_year'] );
}

/**
 * Search arguments of a marketplace page from the query string (0.24.0):
 * shared by the results page and the live count of the filter panel.
 */
function sm_theme_listing_query( $market, $page_num = 1 ) {
	$query = array(
		'market'     => 'search' === $market ? sm_theme_query_arg( 'market' ) : $market,
		'category'   => sm_theme_query_arg( 'category' ),
		'condition'  => sm_theme_query_arg( 'condition' ),
		'mode'       => sm_theme_query_arg( 'mode' ),
		'length_min' => sm_theme_query_arg( 'length_min' ),
		'qty_min'    => sm_theme_query_arg( 'qty_min' ),
		'area_min'   => sm_theme_query_arg( 'area_min' ),
		'height_min' => sm_theme_query_arg( 'height_min' ),
		'verified'   => '1' === sm_theme_query_arg( 'verified' ) ? 1 : 0,
		'family'      => sm_theme_query_arg( 'family' ),
		'designation' => sm_theme_query_arg( 'designation' ),
		'weight_min'  => sm_theme_query_arg( 'weight_min' ),
		'sale'        => sm_theme_query_arg( 'sale' ),
		'spec'        => sm_theme_query_spec(),
		'wilaya'     => sm_theme_query_arg( 'wilaya' ),
		'q'          => sm_theme_query_arg( 'q' ),
		'min_price'  => sm_theme_query_arg( 'price_min' ),
		'max_price'  => sm_theme_query_arg( 'max_price', sm_theme_query_arg( 'price_max' ) ),
		'sort'       => sm_theme_query_arg( 'sort', 'recent' ),
		'per_page'   => 12,
		'page'       => max( 1, (int) $page_num ),
	);
	if ( 'search' === $market && '' === $query['market'] ) {
		$query['market'] = array( 'products', 'reuse', 'buildings' );
	}
	return $query;
}

/**
 * Live count of the filter panel (0.24.0): admin-ajax.php?action=sm_count&base=products&…
 * Returns { total, label } so the button says how many results the chosen filters give.
 */
function sm_theme_ajax_count() {
	$base = sanitize_key( (string) sm_theme_query_arg( 'base' ) );
	$lang = sanitize_key( (string) sm_theme_query_arg( 'sm_lang' ) );
	if ( $lang && class_exists( '\\SM\\Core\\I18n\\Language' ) ) {
		\SM\Core\I18n\Language::force( $lang );
	}
	if ( ! in_array( $base, array( 'products', 'reuse', 'buildings', 'search' ), true ) ) {
		wp_send_json_error( null, 400 );
	}
	$q             = sm_theme_listing_query( $base );
	$q['per_page'] = 1;
	$r             = sm_theme_listings( $q );
	$total         = (int) ( $r['total'] ?? 0 );
	/* translators: %s: number of results. */
	wp_send_json_success( array( 'total' => $total, 'label' => sprintf( _n( 'Show %s result', 'Show %s results', $total, 'sm-marketplace' ), sm_number( $total ) ) ) );
}
add_action( 'wp_ajax_sm_count', 'sm_theme_ajax_count' );
add_action( 'wp_ajax_nopriv_sm_count', 'sm_theme_ajax_count' );

/** Custom list fields of a category in the address: spec[key]=value (0.25.0). */
function sm_theme_query_spec() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters.
	$raw = isset( $_GET['spec'] ) && is_array( $_GET['spec'] ) ? wp_unslash( $_GET['spec'] ) : array();
	$out = array();
	foreach ( $raw as $k => $v ) {
		$k = sanitize_key( (string) $k );
		$v = sanitize_text_field( (string) $v );
		if ( '' !== $k && '' !== $v ) {
			$out[ $k ] = $v;
		}
	}
	return $out;
}

/**
 * Address of a type tab of a results page (0.25.0): keeps the filters common to every
 * type (keyword, wilaya, price, sale mode, verified sellers, sort, display) and drops
 * those of the previous type.
 */
function sm_theme_tab_url( $action, $category ) {
	$keep = array();
	foreach ( array( 'q', 'wilaya', 'price_min', 'price_max', 'sale', 'verified', 'sort', 'display', 'lang' ) as $k ) {
		$v = sm_theme_query_arg( $k );
		if ( '' !== $v ) {
			$keep[ $k ] = $v;
		}
	}
	if ( '' !== (string) $category ) {
		$keep['category'] = $category;
	}
	return add_query_arg( $keep, $action );
}

/**
 * True when the visitor is signed in as a partner engineer (0.30.0): a partner
 * carries out the studies, so the "Ask for a study" buttons are not shown to him.
 */
function sm_theme_is_partner_engineer() {
	static $is = null;
	if ( null === $is ) {
		$is = is_user_logged_in() && 'engineer' === sm_account_class( (array) sm_theme_account() );
	}
	return $is;
}

/**
 * "Contact" (0.38.0): opens the contact window for signed-in accounts; a visitor is
 * sent to sign in and comes back to the same page with the window open.
 *
 * @param string $dialog Id of the <dialog>.
 * @param string $label  Button text.
 * @param string $class  Button classes.
 * @param string $back   Page to come back to (defaults to the current one).
 */
function sm_contact_button( $dialog, $label, $class = 'sm-btn sm-btn--accent', $back = '' ) {
	if ( is_user_logged_in() ) {
		printf( '<button type="button" class="%1$s" data-smc-open="%2$s">', esc_attr( $class ), esc_attr( $dialog ) );
		sm_icon( 'message' );
		echo esc_html( $label ) . '</button>';
		return;
	}
	if ( '' === $back && sm_theme_core_active() && class_exists( 'SM\\Core\\I18n\\Language' ) ) {
		$back = SM\Core\I18n\Language::url_for( SM\Core\I18n\Language::current_unprefixed_url(), sm_theme_current_language() );
	}
	if ( '' === $back ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$back = set_url_scheme( '//' . wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' ) . $uri );
	}
	$url = add_query_arg( 'redirect_to', rawurlencode( strtok( $back, '#' ) . '#' . $dialog ), sm_page_url( 'login' ) );
	printf( '<a class="%1$s" href="%2$s" title="%3$s">', esc_attr( $class ), esc_url( $url ), esc_attr__( 'Sign in to contact', 'sm-marketplace' ) );
	sm_icon( 'message' );
	echo esc_html( $label ) . '</a>';
}

/** Labels of the indicative sketch of a study request (0.39.0), for assets/js/study-sketch.js. */
function sm_study_sketch_i18n() {
	// 0.42.0: the sketch and its words belong to SM Engineering (used on the site and in the administration).
	return class_exists( '\\SM\\Engineering\\Brief' ) && method_exists( '\\SM\\Engineering\\Brief', 'sketch_i18n' ) ? \SM\Engineering\Brief::sketch_i18n() : array();
}

/**
 * The communes of every wilaya for the commune lists (0.41.0), printed once per page:
 * { code: [ [ value, label, lat, lng ], … ] } with the label in the visitor's language.
 */
function sm_theme_communes_data() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done  = true;
	$is_ar = 0 === strpos( determine_locale(), 'ar' );
	$out   = array();
	foreach ( (array) sm_theme_data( 'communes' ) as $w => $list ) {
		$out[ $w ] = array_map( static fn( $c ) => array( $c[0], $is_ar ? $c[1] : $c[0], $c[2] ?? null, $c[3] ?? null ), (array) $list );
	}
	echo '<script type="application/json" id="sm-communes-data">' . wp_json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
}

/** Names of the pages of the site a guide links to (0.61.0, sm-guides). */
function sm_guide_tool_labels() {
	return array(
		'reuse'     => __( 'Steel reuse listings', 'sm-marketplace' ),
		'products'  => __( 'Steel products listings', 'sm-marketplace' ),
		'buildings' => __( 'Steel buildings listings', 'sm-marketplace' ),
		'weight'    => __( 'Weight calculator', 'sm-marketplace' ),
		'catalogue' => __( 'Catalogue of sections', 'sm-marketplace' ),
		'cutting'   => __( 'Cutting optimiser', 'sm-marketplace' ),
		'engineers' => __( 'Engineering: request an inspection', 'sm-marketplace' ),
		'services'  => __( 'Fabrication & installation', 'sm-marketplace' ),
		'rfq'       => __( 'Requests for quotation', 'sm-marketplace' ),
	);
}

/** Short names of the same pages (cards of the guides). */
function sm_guide_tool_short() {
	return array(
		'reuse'     => __( 'Steel reuse', 'sm-marketplace' ),
		'products'  => __( 'Steel products', 'sm-marketplace' ),
		'buildings' => __( 'Steel buildings', 'sm-marketplace' ),
		'weight'    => __( 'Weight calculator', 'sm-marketplace' ),
		'catalogue' => __( 'Catalogue of sections', 'sm-marketplace' ),
		'cutting'   => __( 'Cutting optimiser', 'sm-marketplace' ),
		'engineers' => __( 'Engineering', 'sm-marketplace' ),
		'services'  => __( 'Fabrication & installation', 'sm-marketplace' ),
		'rfq'       => __( 'Requests for quotation', 'sm-marketplace' ),
	);
}

/** Text of the main button of a guide (its first tool). */
function sm_guide_cta_labels() {
	return array(
		'reuse'     => __( 'See the reuse listings', 'sm-marketplace' ),
		'products'  => __( 'See the steel products', 'sm-marketplace' ),
		'buildings' => __( 'See the steel buildings', 'sm-marketplace' ),
		'weight'    => __( 'Open the weight calculator', 'sm-marketplace' ),
		'catalogue' => __( 'See the catalogue of sections', 'sm-marketplace' ),
		'cutting'   => __( 'Open the cutting optimiser', 'sm-marketplace' ),
		'engineers' => __( 'Request an engineering study', 'sm-marketplace' ),
		'services'  => __( 'Find a service', 'sm-marketplace' ),
		'rfq'       => __( 'See the requests for quotation', 'sm-marketplace' ),
	);
}

/** « Guide: … » links under the title of a page of the site (0.61.0). $key: sm_page_url key of the page. */
function sm_guide_links( $key ) {
	$list = sm_theme_data( 'guides', array( 'for' => $key ) );
	if ( empty( $list ) || ! is_array( $list ) || isset( $list['kind'] ) ) {
		return;
	}
	echo '<p class="sm-guidelinks">' . sm_get_icon( 'file' ); // phpcs:ignore WordPress.Security.EscapeOutput
	echo '<span>' . esc_html( _n( 'Guide:', 'Guides:', count( $list ), 'sm-marketplace' ) ) . '</span> ';
	$links = array();
	foreach ( $list as $g ) {
		$links[] = '<a href="' . esc_url( $g['url'] ) . '">' . esc_html( $g['title'] ) . '</a>';
	}
	echo implode( '<span aria-hidden="true"> · </span>', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
}

/** HTML allowed in the answers of the questions (0.62.0, sm-guides 0.2.0). */
function sm_faq_kses( $html ) {
	return wp_kses(
		(string) $html,
		array(
			'p'      => array(),
			'ul'     => array( 'class' => true ),
			'ol'     => array(),
			'li'     => array(),
			'strong' => array(),
			'em'     => array(),
			'a'      => array( 'href' => true ),
			'bdi'    => array(),
			'br'     => array(),
		)
	);
}

/** A question and its answer, opened with a click (no script). $q: item of sm_theme_data( 'faq' ). */
function sm_faq_question( array $q ) {
	$attrs = ! empty( $q['fallback'] ) ? ' lang="fr" dir="ltr"' : '';
	echo '<details class="sm-faq__q" id="' . esc_attr( $q['id'] ) . '"' . $attrs . '>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed attributes.
	echo '<summary><span>' . sm_faq_kses( $q['q_html'] ) . '</span></summary>'; // phpcs:ignore WordPress.Security.EscapeOutput -- filtered.
	echo '<div class="sm-faq__a">' . sm_faq_kses( $q['answer'] ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- filtered.
	echo '</details>';
}

/** Titles of the blocks of questions at the bottom of the pages (0.62.0). */
function sm_faq_block_titles() {
	return array(
		'reuse'     => __( 'Frequently asked questions about steel reuse', 'sm-marketplace' ),
		'buildings' => __( 'Frequently asked questions about steel buildings', 'sm-marketplace' ),
		'engineers' => __( 'Frequently asked questions about engineering', 'sm-marketplace' ),
		'rfq'       => __( 'Frequently asked questions about requests for quotation', 'sm-marketplace' ),
	);
}

/** The questions linked to a page of the site, at its bottom (0.62.0). $key: sm_page_url key of the page. */
function sm_faq_block( $key ) {
	$d = sm_theme_data( 'faq', array( 'for' => $key ) );
	if ( empty( $d['items'] ) || ! is_array( $d['items'] ) ) {
		return;
	}
	$titles = sm_faq_block_titles();
	echo '<section class="sm-faqblock" aria-labelledby="sm-faqblock-t">';
	echo '<div class="sm-faqblock__head"><h2 id="sm-faqblock-t">' . esc_html( $titles[ $key ] ?? __( 'Frequently asked questions', 'sm-marketplace' ) ) . '</h2>';
	if ( ! empty( $d['url'] ) ) {
		echo '<a href="' . esc_url( $d['url'] ) . '">' . esc_html__( 'All the questions', 'sm-marketplace' ) . sm_get_icon( 'arrow-end' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icon markup.
	}
	echo '</div>';
	foreach ( $d['items'] as $q ) {
		sm_faq_question( $q );
	}
	echo '</section>';
}

/** HTML allowed in the texts of the legal pages (0.63.0, sm-core 0.10.0). */
function sm_legal_kses( $html ) {
	return wp_kses(
		(string) $html,
		array(
			'h2'         => array( 'id' => true ),
			'h3'         => array(),
			'p'          => array(),
			'ul'         => array( 'class' => true ),
			'ol'         => array(),
			'li'         => array(),
			'strong'     => array(),
			'em'         => array(),
			'a'          => array( 'href' => true ),
			'bdi'        => array(),
			'br'         => array(),
			'blockquote' => array(),
			'dl'         => array( 'class' => true ),
			'dt'         => array(),
			'dd'         => array(),
			'div'        => array( 'class' => true ),
			'table'      => array(),
			'thead'      => array(),
			'tbody'      => array(),
			'tr'         => array(),
			'th'         => array( 'scope' => true ),
			'td'         => array(),
		)
	);
}

/** Address of a legal page ('terms' or 'privacy'), '' when it does not exist yet. */
function sm_legal_url( $key ) {
	$map = (array) get_option( 'sm_theme_pages', array() );
	$id  = (int) ( $map[ $key ] ?? 0 );
	return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
}

/** A link to a legal page, opened in a new tab (the text alone when the page does not exist). */
function sm_legal_link( $key, $text ) {
	$url = sm_legal_url( $key );
	return '' === $url ? esc_html( $text ) : '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '</a>';
}

/** Text of the required checkbox of the sign-up forms (0.63.0). */
function sm_legal_consent_text() {
	return sprintf(
		/* translators: 1: link "Terms of use", 2: link "Privacy policy". */
		esc_html__( 'I have read and accept the %1$s and the %2$s, and I confirm that I am at least 18 years old.', 'sm-marketplace' ),
		sm_legal_link( 'terms', __( 'Terms of use', 'sm-marketplace' ) ),
		sm_legal_link( 'privacy', __( 'Privacy policy', 'sm-marketplace' ) )
	);
}

/** Information line under a form that collects personal data (0.63.0). */
function sm_legal_notice() {
	echo '<p class="sm-help sm-legal__notice">' . sprintf(
		/* translators: %s: link "Privacy policy". */
		esc_html__( 'Your data is only used to handle your request. See the %s.', 'sm-marketplace' ),
		sm_legal_link( 'privacy', __( 'Privacy policy', 'sm-marketplace' ) )
	) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
}

/**
 * The page of a key exists and is published (0.64.0): the footer shows its link only
 * then, instead of a link that would lead to the home page.
 */
function sm_theme_page_ready( $key ) {
	$map = (array) get_option( 'sm_theme_pages', array() );
	$id  = (int) ( $map[ $key ] ?? 0 );
	return $id > 0 && 'publish' === get_post_status( $id );
}

/* ---- Sign-in with Google / Facebook (0.65.0, sm-core 0.11.0) ---------------- */

/** Data of the sign-in buttons: { buttons, pending, nopass }. */
function sm_social( $ctx = 'login' ) {
	static $cache = array();
	if ( ! isset( $cache[ $ctx ] ) ) {
		$d             = sm_theme_data( 'social', array( 'ctx' => $ctx ) );
		$cache[ $ctx ] = is_array( $d ) ? $d + array( 'buttons' => array(), 'pending' => null, 'nopass' => false ) : array( 'buttons' => array(), 'pending' => null, 'nopass' => false );
	}
	return $cache[ $ctx ];
}

/** Official mark of the provider (colours required by Google and Meta). */
function sm_social_mark( $provider ) {
	if ( 'facebook' === $provider ) {
		return '<svg class="sm-social__mark" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="12" fill="#fff"/><path fill="#1877F2" d="M16.7 15.5l.5-3.5h-3.3V9.8c0-1 .5-1.9 2-1.9h1.5V4.9s-1.4-.2-2.7-.2c-2.8 0-4.6 1.7-4.6 4.7V12H7v3.5h3.1V24h3.8v-8.5z"/></svg>';
	}
	return '<svg class="sm-social__mark" viewBox="0 0 48 48" width="20" height="20" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>';
}

/**
 * Buttons « Continue with Google / Facebook » and the separator « or with your
 * e-mail » (nothing when no button is turned on). @return bool shown.
 */
function sm_social_buttons( $ctx = 'login', $separator = true ) {
	$d = sm_social( $ctx );
	if ( ! $d['buttons'] || $d['pending'] ) {
		return false;
	}
	echo '<div class="sm-social">';
	foreach ( $d['buttons'] as $b ) {
		/* translators: %s: Google or Facebook. */
		echo '<a class="sm-social__btn sm-social__btn--' . esc_attr( $b['provider'] ) . '" href="' . esc_url( $b['url'] ) . '" rel="nofollow">' . sm_social_mark( $b['provider'] ) . '<span>' . esc_html( sprintf( __( 'Continue with %s', 'sm-marketplace' ), $b['label'] ) ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed SVG.
	}
	echo '</div>';
	if ( $separator ) {
		echo '<p class="sm-social__or"><span>' . esc_html__( 'or with your e-mail', 'sm-marketplace' ) . '</span></p>';
	}
	return true;
}

/** Identity received from the provider, at the top of « Complete your account ». */
function sm_social_identity( array $p, $photo_choice = true ) {
	$initial = function_exists( 'mb_substr' ) ? mb_substr( $p['name'], 0, 1 ) : substr( $p['name'], 0, 1 );
	echo '<div class="sm-social__who">';
	// The initial stays under the photo: shown if the photo cannot be loaded.
	echo '<span class="sm-social__av" aria-hidden="true">' . esc_html( $initial );
	if ( '' !== $p['picture'] ) {
		echo '<img src="' . esc_url( $p['picture'] ) . '" alt="" width="56" height="56" referrerpolicy="no-referrer" onerror="this.remove()">';
	}
	echo '</span>';
	echo '<div><b dir="auto">' . esc_html( $p['name'] ) . '</b><bdi class="sm-social__mail">' . esc_html( $p['email'] ) . '</bdi>';
	/* translators: %s: Google or Facebook. */
	echo '<span class="sm-social__ok">' . sm_get_icon( 'check' ) . esc_html( sprintf( __( 'Address verified by %s', 'sm-marketplace' ), $p['label'] ) ) . '</span></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- icon.
	echo '<a class="sm-social__other" href="' . esc_url( $p['cancel'] ) . '">' . esc_html__( 'Not you?', 'sm-marketplace' ) . '</a></div>';
	if ( $photo_choice && '' !== $p['picture'] ) {
		echo '<label class="sm-check sm-social__photo"><input type="checkbox" name="social_photo" value="1" checked><span>' . esc_html__( 'Use this photo as profile photo', 'sm-marketplace' ) . '<small>' . esc_html__( 'You can change it at any time in your profile.', 'sm-marketplace' ) . '</small></span></label>';
	}
}

/* ---- WhatsApp alerts (0.66.0, sm-core 0.12.0) ---------------------------------- */

/** State of WhatsApp: { ready, signup, allowed, optin, stopped, phone, mobile, verified, alerts[] }. */
function sm_whatsapp() {
	static $d = null;
	if ( null === $d ) {
		$x = sm_theme_data( 'whatsapp' );
		$d = is_array( $x ) && ! empty( $x['ready'] ) ? $x : array( 'ready' => false );
	}
	return $d;
}

/** Official WhatsApp mark. */
function sm_whatsapp_mark( $size = 22 ) {
	return '<svg class="sm-wa__mark" viewBox="0 0 32 32" width="' . (int) $size . '" height="' . (int) $size . '" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#25D366"/><path fill="#fff" d="M23.2 18.9c-.4-.2-2.3-1.1-2.6-1.2-.4-.1-.6-.2-.9.2-.3.4-1 1.2-1.2 1.5-.2.3-.4.3-.8.1-.4-.2-1.6-.6-3-1.9-1.1-1-1.9-2.2-2.1-2.6-.2-.4 0-.6.2-.8l.6-.7c.2-.2.3-.4.4-.7.1-.3.1-.5 0-.7l-1.2-2.8c-.3-.7-.6-.6-.9-.6h-.7c-.3 0-.7.1-1 .5-.4.4-1.4 1.3-1.4 3.2s1.4 3.7 1.6 4c.2.3 2.7 4.2 6.6 5.8.9.4 1.7.6 2.2.8.9.3 1.8.2 2.4.1.7-.1 2.3-.9 2.6-1.9.3-.9.3-1.7.2-1.9-.1-.1-.3-.2-.7-.4z"/></svg>';
}

/** Box of the sign-up (never ticked in advance). */
function sm_whatsapp_signup_box( $engineer = false ) {
	$w = sm_whatsapp();
	if ( empty( $w['signup'] ) ) {
		return;
	}
	$text = $engineer
		? __( 'Also send me the new missions on WhatsApp.', 'sm-marketplace' )
		: __( 'Also send me the important alerts on WhatsApp (with a paid plan).', 'sm-marketplace' );
	echo '<label class="' . ( $engineer ? 'wz__check' : 'sm-check' ) . ' sm-wa__signup"><input type="checkbox" name="whatsapp" value="1"' . checked( (bool) sm_theme_old( 'whatsapp' ), true, false ) . '><span>' . esc_html( $text ) . ' ' . esc_html__( 'The verification code also arrives on WhatsApp.', 'sm-marketplace' ) . '</span></label>';
}

/**
 * 0.66.2: on a phone, two buttons inside a photo zone (.sm-upload): « Take a photo »
 * (opens the camera) and « Choose from the gallery » (the zone's own field).
 * Hidden on a computer and without JavaScript; main.js adds the camera photos
 * to the zone's field.
 */
function sm_photo_choice() {
	echo '<span class="sm-upload__choice" data-sm-photo-choice hidden>';
	echo '<span class="sm-upload__btn sm-upload__btn--cam">';
	echo '<input type="file" accept="image/*" capture="environment" data-sm-camera data-sm-files-off tabindex="-1" aria-label="' . esc_attr__( 'Take a photo', 'sm-marketplace' ) . '">';
	sm_icon( 'camera' );
	echo '<span>' . esc_html__( 'Take a photo', 'sm-marketplace' ) . '</span></span>';
	echo '<span class="sm-upload__btn">';
	sm_icon( 'image' );
	echo '<span>' . esc_html__( 'Choose from the gallery', 'sm-marketplace' ) . '</span></span>';
	echo '</span>';
}
