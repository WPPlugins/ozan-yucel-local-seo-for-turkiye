<?php
/**
 * Plugin Name:       Ozan Yücel Local SEO for Türkiye
 * Plugin URI:        https://ozanyucel.tr/ucretsiz-araclar/
 * Description:       Local SEO for businesses in Türkiye: LocalBusiness schema built for Turkish addresses (il, ilçe) and +90 phone numbers, plus an llms.txt file for AI assistants.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Ozan Yücel
 * Author URI:        https://ozanyucel.tr/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ozan-yucel-local-seo-for-turkiye
 *
 * @package OzanYucelLocalSeoForTurkiye
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSLT_VERSION', '1.0.0' );
define( 'LSLT_OPTION', 'lslt_settings' );
define( 'LSLT_CACHE', 'lslt_llms_cache' );

/**
 * Default settings.
 *
 * @return array
 */
function lslt_defaults() {
	return array(
		'enable_llms'   => 1,
		'summary'       => '',
		'details'       => '',
		'post_types'    => array( 'page', 'post' ),
		'max_items'     => 50,
		'exclude_ids'   => '',
		'enable_schema' => 0,
		'type'          => 'LocalBusiness',
		'name'          => '',
		'description'   => '',
		'phone'         => '',
		'email'         => '',
		'street'        => '',
		'district'      => '',
		'city'          => '',
		'postal'        => '',
		'lat'           => '',
		'lng'           => '',
		'map_url'       => '',
		'logo'          => '',
		'image'         => '',
		'hours'         => '',
		'same_as'       => '',
		'area_served'   => '',
	);
}

/**
 * Current settings merged with defaults.
 *
 * @return array
 */
function lslt_get() {
	$saved = get_option( LSLT_OPTION, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), lslt_defaults() );
}

/**
 * Supported schema.org business types.
 *
 * @return array
 */
function lslt_types() {
	return array(
		'LocalBusiness'       => __( 'Local business (general)', 'ozan-yucel-local-seo-for-turkiye' ),
		'ProfessionalService' => __( 'Professional service / agency', 'ozan-yucel-local-seo-for-turkiye' ),
		'Restaurant'          => __( 'Restaurant', 'ozan-yucel-local-seo-for-turkiye' ),
		'CafeOrCoffeeShop'    => __( 'Cafe', 'ozan-yucel-local-seo-for-turkiye' ),
		'Dentist'             => __( 'Dental clinic', 'ozan-yucel-local-seo-for-turkiye' ),
		'MedicalClinic'       => __( 'Medical clinic', 'ozan-yucel-local-seo-for-turkiye' ),
		'BeautySalon'         => __( 'Beauty salon', 'ozan-yucel-local-seo-for-turkiye' ),
		'HairSalon'           => __( 'Hair salon', 'ozan-yucel-local-seo-for-turkiye' ),
		'AutoRepair'          => __( 'Car service', 'ozan-yucel-local-seo-for-turkiye' ),
		'RealEstateAgent'     => __( 'Real estate agency', 'ozan-yucel-local-seo-for-turkiye' ),
		'LegalService'        => __( 'Law office', 'ozan-yucel-local-seo-for-turkiye' ),
		'Hotel'               => __( 'Hotel / guesthouse', 'ozan-yucel-local-seo-for-turkiye' ),
		'ExerciseGym'         => __( 'Gym', 'ozan-yucel-local-seo-for-turkiye' ),
		'JewelryStore'        => __( 'Jewellery store', 'ozan-yucel-local-seo-for-turkiye' ),
		'Store'               => __( 'Store', 'ozan-yucel-local-seo-for-turkiye' ),
	);
}

/**
 * Public content types that make sense in llms.txt (skips builder templates such as Elementor library).
 *
 * @return array Post type name => object.
 */
function lslt_content_types() {
	$types = get_post_types(
		array(
			'public'            => true,
			'show_in_nav_menus' => true,
		),
		'objects'
	);
	unset( $types['attachment'] );
	return $types;
}

/* -------------------------------------------------------------------------
 * Setup
 * ---------------------------------------------------------------------- */

register_activation_hook( __FILE__, 'lslt_activate' );
/**
 * Seed defaults from the site on activation.
 */
function lslt_activate() {
	if ( false === get_option( LSLT_OPTION ) ) {
		$d            = lslt_defaults();
		$d['summary'] = get_bloginfo( 'description' );
		$d['name']    = get_bloginfo( 'name' );
		add_option( LSLT_OPTION, $d );
	}
	delete_transient( LSLT_CACHE );
}

/* -------------------------------------------------------------------------
 * llms.txt
 * ---------------------------------------------------------------------- */

add_action( 'parse_request', 'lslt_maybe_serve_llms', 0 );
/**
 * Serve /llms.txt when requested.
 *
 * @param WP $wp Current WordPress environment.
 */
function lslt_maybe_serve_llms( $wp ) {
	if ( 'llms.txt' !== trim( (string) $wp->request, '/' ) ) {
		return;
	}
	$s = lslt_get();
	if ( empty( $s['enable_llms'] ) ) {
		return;
	}
	$body = get_transient( LSLT_CACHE );
	if ( false === $body ) {
		$body = lslt_build_llms( $s );
		set_transient( LSLT_CACHE, $body, 12 * HOUR_IN_SECONDS );
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text file built from sanitized values.
	exit;
}

/**
 * Whether a post is marked noindex by Yoast SEO or Rank Math.
 *
 * @param int $id Post ID.
 * @return bool
 */
function lslt_is_noindex( $id ) {
	if ( '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
		return true;
	}
	$rm = get_post_meta( $id, 'rank_math_robots', true );
	return is_array( $rm ) && in_array( 'noindex', $rm, true );
}

/**
 * Clean text for one Markdown line.
 *
 * @param string $text Text.
 * @return string
 */
function lslt_line( $text ) {
	$text = wp_strip_all_tags( (string) $text );
	$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	return trim( preg_replace( '/\s+/u', ' ', $text ) );
}

/**
 * Business details block for llms.txt, using the same Turkish-formatted data as the schema.
 *
 * @param array $s Settings.
 * @return array Lines.
 */
function lslt_llms_business( $s ) {
	$lines = array( '- ' . __( 'Website', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . home_url( '/' ) );
	$types = lslt_types();
	if ( isset( $types[ $s['type'] ] ) && 'LocalBusiness' !== $s['type'] ) {
		$lines[] = '- ' . __( 'Business type', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . lslt_line( $types[ $s['type'] ] );
	}
	if ( $s['phone'] ) {
		$lines[] = '- ' . __( 'Phone', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . lslt_phone( $s['phone'] );
	}
	if ( $s['email'] ) {
		$lines[] = '- ' . __( 'Email', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . sanitize_email( $s['email'] );
	}
	$region = trim( lslt_line( $s['district'] ) . ( $s['district'] && $s['city'] ? ' / ' : '' ) . lslt_line( $s['city'] ) );
	$addr   = implode( ', ', array_filter( array( lslt_line( $s['street'] ), trim( lslt_line( $s['postal'] ) . ' ' . $region ), $region || $s['street'] ? __( 'Türkiye', 'ozan-yucel-local-seo-for-turkiye' ) : '' ) ) );
	if ( $addr ) {
		$lines[] = '- ' . __( 'Address', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . $addr;
	}
	if ( $s['map_url'] ) {
		$lines[] = '- ' . __( 'Map', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . esc_url_raw( $s['map_url'] );
	}
	$hours = lslt_lines( $s['hours'] );
	if ( $hours ) {
		$lines[] = '- ' . __( 'Opening hours', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . lslt_line( implode( ', ', $hours ) );
	}
	$areas = lslt_lines( $s['area_served'] );
	if ( $areas ) {
		$lines[] = '- ' . __( 'Service areas', 'ozan-yucel-local-seo-for-turkiye' ) . ': ' . lslt_line( implode( ', ', $areas ) );
	}
	return array_merge( array( '## ' . __( 'Business details', 'ozan-yucel-local-seo-for-turkiye' ), '' ), $lines, array( '' ) );
}

/**
 * Build the llms.txt body.
 *
 * @param array $s Settings.
 * @return string
 */
function lslt_build_llms( $s ) {
	$name    = lslt_line( $s['name'] ? $s['name'] : get_bloginfo( 'name' ) );
	$summary = lslt_line( $s['summary'] ? $s['summary'] : get_bloginfo( 'description' ) );
	$out     = array( '# ' . $name, '' );
	if ( $summary ) {
		$out[] = '> ' . $summary;
		$out[] = '';
	}
	if ( $s['details'] ) {
		$out[] = trim( wp_strip_all_tags( $s['details'] ) );
		$out[] = '';
	}

	$out = array_merge( $out, lslt_llms_business( $s ) );

	$exclude = array_filter( array_map( 'absint', explode( ',', (string) $s['exclude_ids'] ) ) );
	$types   = array_intersect( (array) $s['post_types'], array_keys( lslt_content_types() ) );

	foreach ( $types as $type ) {
		$obj = get_post_type_object( $type );
		if ( ! $obj ) {
			continue;
		}
		$posts = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'posts_per_page'   => max( 1, min( 500, (int) $s['max_items'] ) ),
				'orderby'          => 'page' === $type ? 'menu_order title' : 'date',
				'order'            => 'page' === $type ? 'ASC' : 'DESC',
				'post__not_in'     => $exclude, // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- small admin-defined list.
				'has_password'     => false,
				'suppress_filters' => false,
			)
		);
		$lines = array();
		foreach ( $posts as $p ) {
			if ( lslt_is_noindex( $p->ID ) ) {
				continue;
			}
			$title = lslt_line( $p->post_title ); // Raw title: themes often shorten get_the_title() output.
			if ( '' === $title ) {
				continue;
			}
			$desc = lslt_line( has_excerpt( $p ) ? $p->post_excerpt : wp_trim_words( $p->post_content, 20, '…' ) );
			$line = '- [' . str_replace( array( '[', ']' ), '', $title ) . '](' . esc_url_raw( get_permalink( $p ) ) . ')';
			if ( $desc ) {
				$line .= ': ' . $desc;
			}
			$lines[] = $line;
		}
		if ( $lines ) {
			$out[] = '## ' . lslt_line( $obj->labels->name );
			$out[] = '';
			$out   = array_merge( $out, $lines );
			$out[] = '';
		}
	}

	/**
	 * Filter the llms.txt body before it is cached and served.
	 *
	 * @param string $body     Markdown text.
	 * @param array  $settings Plugin settings.
	 */
	return apply_filters( 'lslt_llms_txt', rtrim( implode( "\n", $out ) ) . "\n", $s );
}

add_action( 'save_post', 'lslt_flush_cache' );
add_action( 'deleted_post', 'lslt_flush_cache' );
add_action( 'update_option_' . LSLT_OPTION, 'lslt_flush_cache' );
/**
 * Clear the cached llms.txt.
 */
function lslt_flush_cache() {
	delete_transient( LSLT_CACHE );
}

/* -------------------------------------------------------------------------
 * LocalBusiness schema
 * ---------------------------------------------------------------------- */

/**
 * Normalise a Turkish phone number to +90 format.
 *
 * @param string $phone Raw phone.
 * @return string
 */
function lslt_phone( $phone ) {
	$d = preg_replace( '/[^\d+]/', '', (string) $phone );
	if ( '' === $d || '+' === $d[0] ) {
		return $d;
	}
	if ( 0 === strpos( $d, '90' ) && 12 === strlen( $d ) ) {
		return '+' . $d;
	}
	if ( '0' === $d[0] ) {
		return '+90' . substr( $d, 1 );
	}
	return 10 === strlen( $d ) ? '+90' . $d : $d;
}

/**
 * Split a textarea into clean lines.
 *
 * @param string $text Text.
 * @return array
 */
function lslt_lines( $text ) {
	return array_values( array_filter( array_map( 'trim', preg_split( '/\R/u', (string) $text ) ) ) );
}

/**
 * Build the LocalBusiness schema array.
 *
 * @param array $s Settings.
 * @return array
 */
function lslt_schema( $s ) {
	$url = home_url( '/' );
	$o   = array(
		'@context' => 'https://schema.org',
		'@type'    => array_key_exists( $s['type'], lslt_types() ) ? $s['type'] : 'LocalBusiness',
		'@id'      => $url . '#localbusiness',
		'name'     => lslt_line( $s['name'] ? $s['name'] : get_bloginfo( 'name' ) ),
		'url'      => $url,
	);
	if ( $s['description'] ) {
		$o['description'] = lslt_line( $s['description'] );
	}
	if ( $s['phone'] ) {
		$o['telephone'] = lslt_phone( $s['phone'] );
	}
	if ( $s['email'] ) {
		$o['email'] = sanitize_email( $s['email'] );
	}
	if ( $s['logo'] ) {
		$o['logo'] = esc_url_raw( $s['logo'] );
	}
	$image = $s['image'] ? $s['image'] : $s['logo'];
	if ( $image ) {
		$o['image'] = esc_url_raw( $image );
	}
	$address = array_filter(
		array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => lslt_line( $s['street'] ),
			'addressLocality' => lslt_line( $s['district'] ),
			'addressRegion'   => lslt_line( $s['city'] ),
			'postalCode'      => lslt_line( $s['postal'] ),
			'addressCountry'  => 'TR',
		)
	);
	if ( count( $address ) > 2 ) {
		$o['address'] = $address;
	}
	if ( is_numeric( $s['lat'] ) && is_numeric( $s['lng'] ) ) {
		$o['geo'] = array(
			'@type'     => 'GeoCoordinates',
			'latitude'  => (float) $s['lat'],
			'longitude' => (float) $s['lng'],
		);
	}
	if ( $s['map_url'] ) {
		$o['hasMap'] = esc_url_raw( $s['map_url'] );
	}
	$hours = lslt_lines( $s['hours'] );
	if ( $hours ) {
		$o['openingHours'] = count( $hours ) > 1 ? $hours : $hours[0];
	}
	$same = array_map( 'esc_url_raw', lslt_lines( $s['same_as'] ) );
	if ( $same ) {
		$o['sameAs'] = $same;
	}
	$areas = lslt_lines( $s['area_served'] );
	if ( $areas ) {
		$o['areaServed'] = array_map(
			function ( $a ) {
				return array(
					'@type' => 'Place',
					'name'  => lslt_line( $a ),
				);
			},
			$areas
		);
	}
	/**
	 * Filter the LocalBusiness schema before output.
	 *
	 * @param array $o        Schema data.
	 * @param array $settings Plugin settings.
	 */
	return apply_filters( 'lslt_schema', $o, $s );
}

add_action( 'wp_head', 'lslt_print_schema', 20 );
/**
 * Print the schema on the front page.
 */
function lslt_print_schema() {
	if ( ! is_front_page() ) {
		return;
	}
	$s = lslt_get();
	if ( empty( $s['enable_schema'] ) ) {
		return;
	}
	$json = wp_json_encode( lslt_schema( $s ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG );
	if ( $json ) {
		wp_print_inline_script_tag(
			$json,
			array(
				'type'  => 'application/ld+json',
				'class' => 'lslt-schema',
			)
		);
	}
}

/* -------------------------------------------------------------------------
 * Admin
 * ---------------------------------------------------------------------- */

add_action( 'admin_menu', 'lslt_menu' );
/**
 * Register the settings page.
 */
function lslt_menu() {
	add_options_page(
		__( 'Local Schema & llms.txt', 'ozan-yucel-local-seo-for-turkiye' ),
		__( 'Local Schema & llms.txt', 'ozan-yucel-local-seo-for-turkiye' ),
		'manage_options',
		'ozan-yucel-local-seo-for-turkiye',
		'lslt_render_page'
	);
}

add_action( 'admin_init', 'lslt_register' );
/**
 * Register the setting.
 */
function lslt_register() {
	register_setting(
		'lslt',
		LSLT_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'lslt_sanitize',
			'default'           => lslt_defaults(),
		)
	);
}

/**
 * Sanitize settings.
 *
 * @param array $in Raw input.
 * @return array
 */
function lslt_sanitize( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$out = lslt_defaults();

	$out['enable_llms']   = empty( $in['enable_llms'] ) ? 0 : 1;
	$out['enable_schema'] = empty( $in['enable_schema'] ) ? 0 : 1;
	$out['post_types']    = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $in['post_types'] ?? array() ) ), array_keys( lslt_content_types() ) ) );
	$out['max_items']     = max( 1, min( 500, absint( $in['max_items'] ?? 50 ) ) );
	$out['exclude_ids']   = implode( ',', array_filter( array_map( 'absint', explode( ',', (string) ( $in['exclude_ids'] ?? '' ) ) ) ) );
	$out['type']          = array_key_exists( $in['type'] ?? '', lslt_types() ) ? $in['type'] : 'LocalBusiness';

	foreach ( array( 'summary', 'name', 'phone', 'street', 'district', 'city', 'postal' ) as $k ) {
		$out[ $k ] = sanitize_text_field( $in[ $k ] ?? '' );
	}
	foreach ( array( 'details', 'description', 'hours', 'same_as', 'area_served' ) as $k ) {
		$out[ $k ] = sanitize_textarea_field( $in[ $k ] ?? '' );
	}
	$out['email'] = sanitize_email( $in['email'] ?? '' );
	foreach ( array( 'map_url', 'logo', 'image' ) as $k ) {
		$out[ $k ] = esc_url_raw( $in[ $k ] ?? '' );
	}
	foreach ( array( 'lat', 'lng' ) as $k ) {
		$v         = str_replace( ',', '.', (string) ( $in[ $k ] ?? '' ) );
		$out[ $k ] = is_numeric( $v ) ? (string) (float) $v : '';
	}
	$links          = array_filter(
		lslt_lines( $out['same_as'] ),
		function ( $l ) {
			return (bool) preg_match( '#^https?://#i', $l );
		}
	);
	$out['same_as'] = implode( "\n", array_map( 'esc_url_raw', $links ) );
	return $out;
}

/**
 * Field helpers.
 *
 * @param string $key   Setting key.
 * @param string $label Label.
 * @param string $help  Help text.
 * @param string $kind  input|textarea.
 */
function lslt_field( $key, $label, $help = '', $kind = 'input' ) {
	$s    = lslt_get();
	$id   = 'lslt-' . $key;
	$name = LSLT_OPTION . '[' . $key . ']';
	echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
	if ( 'textarea' === $kind ) {
		echo '<textarea class="large-text" rows="4" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">' . esc_textarea( $s[ $key ] ) . '</textarea>';
	} else {
		echo '<input type="text" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $s[ $key ] ) . '">';
	}
	if ( $help ) {
		echo '<p class="description">' . esc_html( $help ) . '</p>';
	}
	echo '</td></tr>';
}

/**
 * Checkbox helper.
 *
 * @param string $key   Setting key.
 * @param string $label Label.
 */
function lslt_check( $key, $label ) {
	$s = lslt_get();
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( LSLT_OPTION . '[' . $key . ']' ) . '" value="1" ' . checked( 1, (int) $s[ $key ], false ) . '> ' . esc_html__( 'Enabled', 'ozan-yucel-local-seo-for-turkiye' ) . '</label></td></tr>';
}

/**
 * Render the settings page.
 */
function lslt_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s       = lslt_get();
	$llmsurl = home_url( '/llms.txt' );
	echo '<div class="wrap"><h1>' . esc_html__( 'Local Business Schema & llms.txt', 'ozan-yucel-local-seo-for-turkiye' ) . '</h1>';

	if ( file_exists( ABSPATH . 'llms.txt' ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'A physical llms.txt file exists in your site root. Your server will show that file instead of the one generated by this plugin. Delete or rename it to use the generated version.', 'ozan-yucel-local-seo-for-turkiye' ) . '</p></div>';
	}
	if ( ! get_option( 'permalink_structure' ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'llms.txt needs pretty permalinks. Choose any structure other than "Plain" under Settings > Permalinks.', 'ozan-yucel-local-seo-for-turkiye' ) . '</p></div>';
	}

	echo '<form method="post" action="options.php">';
	settings_fields( 'lslt' );

	echo '<h2>llms.txt</h2><p>' . esc_html__( 'llms.txt is a plain text summary of your site that AI assistants such as ChatGPT, Gemini, Claude and Perplexity can read.', 'ozan-yucel-local-seo-for-turkiye' ) . ' <a href="' . esc_url( $llmsurl ) . '" target="_blank" rel="noopener">' . esc_html( $llmsurl ) . '</a></p><table class="form-table" role="presentation">';
	lslt_check( 'enable_llms', __( 'Serve llms.txt', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'summary', __( 'Short summary', 'ozan-yucel-local-seo-for-turkiye' ), __( 'One or two sentences: what you do and where.', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'details', __( 'Extra details', 'ozan-yucel-local-seo-for-turkiye' ), __( 'Opening hours, service areas, languages, year founded.', 'ozan-yucel-local-seo-for-turkiye' ), 'textarea' );
	echo '<tr><th scope="row">' . esc_html__( 'Content to list', 'ozan-yucel-local-seo-for-turkiye' ) . '</th><td>';
	foreach ( lslt_content_types() as $pt ) {
		echo '<label style="margin-right:16px"><input type="checkbox" name="' . esc_attr( LSLT_OPTION ) . '[post_types][]" value="' . esc_attr( $pt->name ) . '" ' . checked( in_array( $pt->name, (array) $s['post_types'], true ), true, false ) . '> ' . esc_html( $pt->labels->name ) . '</label>';
	}
	echo '<p class="description">' . esc_html__( 'Pages marked noindex in Yoast SEO or Rank Math are skipped automatically.', 'ozan-yucel-local-seo-for-turkiye' ) . '</p></td></tr>';
	lslt_field( 'max_items', __( 'Maximum items per type', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'exclude_ids', __( 'Exclude IDs', 'ozan-yucel-local-seo-for-turkiye' ), __( 'Comma-separated post or page IDs.', 'ozan-yucel-local-seo-for-turkiye' ) );
	echo '</table>';

	echo '<h2>' . esc_html__( 'LocalBusiness schema', 'ozan-yucel-local-seo-for-turkiye' ) . '</h2><p>' . esc_html__( 'Added to your home page as JSON-LD. Keep it identical to your Google Business Profile.', 'ozan-yucel-local-seo-for-turkiye' ) . '</p><table class="form-table" role="presentation">';
	lslt_check( 'enable_schema', __( 'Add schema', 'ozan-yucel-local-seo-for-turkiye' ) );
	echo '<tr><th scope="row"><label for="lslt-type">' . esc_html__( 'Business type', 'ozan-yucel-local-seo-for-turkiye' ) . '</label></th><td><select id="lslt-type" name="' . esc_attr( LSLT_OPTION ) . '[type]">';
	foreach ( lslt_types() as $k => $label ) {
		echo '<option value="' . esc_attr( $k ) . '" ' . selected( $s['type'], $k, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></td></tr>';
	lslt_field( 'name', __( 'Business name', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'description', __( 'Description', 'ozan-yucel-local-seo-for-turkiye' ), '', 'textarea' );
	lslt_field( 'phone', __( 'Phone', 'ozan-yucel-local-seo-for-turkiye' ), __( 'Any Turkish format; converted to +90 automatically.', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'email', __( 'Email', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'street', __( 'Street address', 'ozan-yucel-local-seo-for-turkiye' ), __( 'Neighbourhood, street and number, e.g. Alsancak Mah. Atatürk Cad. No:10', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'district', __( 'District (ilçe)', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'city', __( 'Province (il)', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'postal', __( 'Postal code', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'lat', __( 'Latitude', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'lng', __( 'Longitude', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'map_url', __( 'Google Maps link', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'logo', __( 'Logo URL', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'image', __( 'Image URL', 'ozan-yucel-local-seo-for-turkiye' ) );
	lslt_field( 'hours', __( 'Opening hours', 'ozan-yucel-local-seo-for-turkiye' ), __( 'One per line, e.g. Mo-Fr 09:00-19:00 or Mo-Su 00:00-23:59 for 24/7.', 'ozan-yucel-local-seo-for-turkiye' ), 'textarea' );
	lslt_field( 'same_as', __( 'Social profiles', 'ozan-yucel-local-seo-for-turkiye' ), __( 'One link per line.', 'ozan-yucel-local-seo-for-turkiye' ), 'textarea' );
	lslt_field( 'area_served', __( 'Service areas', 'ozan-yucel-local-seo-for-turkiye' ), __( 'One district or city per line.', 'ozan-yucel-local-seo-for-turkiye' ), 'textarea' );
	echo '</table>';

	submit_button();
	echo '</form>';

	$pre = 'background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:900px;max-height:420px;overflow:auto;white-space:pre-wrap';
	echo '<h2>' . esc_html__( 'llms.txt preview', 'ozan-yucel-local-seo-for-turkiye' ) . '</h2><pre style="' . esc_attr( $pre ) . '">' . esc_html( lslt_build_llms( $s ) ) . '</pre>';
	echo '<h2>' . esc_html__( 'Schema preview', 'ozan-yucel-local-seo-for-turkiye' ) . '</h2>';
	if ( empty( $s['enable_schema'] ) ) {
		echo '<p class="description">' . esc_html__( 'Not added to your site yet. Tick "Add schema" and save to publish it.', 'ozan-yucel-local-seo-for-turkiye' ) . '</p>';
	}
	echo '<pre style="' . esc_attr( $pre ) . '">' . esc_html( wp_json_encode( lslt_schema( $s ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</pre>';
	if ( ! empty( $s['enable_schema'] ) ) {
		echo '<p><a class="button" href="https://search.google.com/test/rich-results?url=' . rawurlencode( home_url( '/' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Test with Google', 'ozan-yucel-local-seo-for-turkiye' ) . '</a></p>';
	}
	echo '</div>';
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'lslt_action_links' );
/**
 * Settings link on the Plugins screen.
 *
 * @param array $links Links.
 * @return array
 */
function lslt_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=ozan-yucel-local-seo-for-turkiye' ) ) . '">' . esc_html__( 'Settings', 'ozan-yucel-local-seo-for-turkiye' ) . '</a>' );
	return $links;
}
