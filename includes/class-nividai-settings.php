<?php
defined( 'ABSPATH' ) || exit;

/**
 * Typed access to the plugin's single settings option.
 */
class NividAI_Settings {

	const OPTION = 'nividai_settings';

	public static function defaults() {
		return array(
			'provider'        => 'openai',     // openai | anthropic | wordpress (the AI connection set up in WordPress 7.0+).
			'api_key'         => '',
			'model'           => '',           // Empty = provider's cheap default.
			'monthly_cap'     => 5.00,         // USD.
			'whatsapp_number' => '',           // International format, digits only.
			'bot_name'        => __( 'Assistant', 'nivid-ai-chatbot' ),
			'greeting'        => __( 'Hi! Ask me anything about this site.', 'nivid-ai-chatbot' ),
			'fallback'        => __( "I'm not sure about that one. Tap below to ask us on WhatsApp.", 'nivid-ai-chatbot' ),
			'post_types'      => array( 'page', 'post' ),
			'accent'          => '#FF9F1C',
			'position'        => 'auto',       // auto (follows text direction) | right | left.
			'hide_mobile'     => 0,
			'log_days'        => 0,            // Delete logged questions after N days; 0 = keep.
			'enabled'         => 1,
			'show_credit'     => 0,
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/** Whether WordPress's own AI client (WordPress 7.0+) is available on this site. */
	public static function core_ai_available() {
		return function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai();
	}

	/** Whether the bot can call an AI at all: a saved key, or WordPress's own AI connection. */
	public static function has_ai() {
		$s = self::all();
		if ( 'wordpress' === $s['provider'] ) {
			return self::core_ai_available();
		}
		return '' !== $s['api_key'];
	}

	/** Visitor-facing texts that WPML or Polylang can translate. */
	public static function text_keys() {
		return array(
			'bot_name' => 'Bot name',
			'greeting' => 'Greeting',
			'fallback' => 'Fallback message',
		);
	}

	/**
	 * A visitor-facing text in the visitor's language when WPML or Polylang is active.
	 *
	 * @param string $key bot_name, greeting or fallback.
	 * @return string
	 */
	public static function text( $key ) {
		$names = self::text_keys();
		$value = (string) self::get( $key );
		if ( ! isset( $names[ $key ] ) ) {
			return $value;
		}
		if ( function_exists( 'pll__' ) ) {
			return pll__( $value );
		}
		return (string) apply_filters( 'wpml_translate_single_string', $value, 'nivid-ai-chatbot', $names[ $key ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
	}

	/** Register the texts with WPML / Polylang string translation. */
	public static function register_strings() {
		$s = self::all();
		foreach ( self::text_keys() as $key => $name ) {
			if ( function_exists( 'pll_register_string' ) ) {
				pll_register_string( $name, $s[ $key ], 'Nivid AI Chatbot', 'bot_name' !== $key );
			}
			do_action( 'wpml_register_single_string', 'nivid-ai-chatbot', $name, $s[ $key ] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		}
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Text colour that stays readable on the chosen accent (WCAG contrast).
	 *
	 * @param string $hex Accent colour.
	 * @return string Dark ink or white.
	 */
	public static function ink_for( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $w * $c;
		}
		// Contrast with white vs with dark ink (#2B1A3F, luminance about 0.016).
		$with_white = 1.05 / ( $lum + 0.05 );
		$with_ink   = ( $lum + 0.05 ) / 0.066;
		return $with_ink >= $with_white ? '#2B1A3F' : '#ffffff';
	}

	public static function sanitize( $input ) {
		$d   = self::defaults();
		$old = self::all();
		$out = array();

		$out['provider'] = in_array( $input['provider'] ?? '', array( 'openai', 'anthropic', 'wordpress' ), true ) ? $input['provider'] : $d['provider'];

		// Keep the stored key when the field is left blank (it is never echoed back).
		$key            = trim( (string) ( $input['api_key'] ?? '' ) );
		$out['api_key'] = '' === $key ? $old['api_key'] : sanitize_text_field( $key );

		$out['model']           = sanitize_text_field( $input['model'] ?? '' );
		$out['monthly_cap']     = max( 0, round( (float) ( $input['monthly_cap'] ?? $d['monthly_cap'] ), 2 ) );
		$out['whatsapp_number'] = preg_replace( '/\D+/', '', (string) ( $input['whatsapp_number'] ?? '' ) );
		$out['bot_name']        = sanitize_text_field( $input['bot_name'] ?? $d['bot_name'] );
		$out['greeting']        = sanitize_textarea_field( $input['greeting'] ?? $d['greeting'] );
		$out['fallback']        = sanitize_textarea_field( $input['fallback'] ?? $d['fallback'] );

		$types             = isset( $input['post_types'] ) && is_array( $input['post_types'] ) ? array_map( 'sanitize_key', $input['post_types'] ) : array();
		$out['post_types'] = array_values( array_intersect( $types, array_keys( get_post_types( array( 'public' => true ) ) ) ) );

		$accent             = sanitize_hex_color( $input['accent'] ?? '' );
		$out['accent']      = $accent ? $accent : $d['accent'];
		$out['position']    = in_array( $input['position'] ?? '', array( 'auto', 'left', 'right' ), true ) ? $input['position'] : 'auto';
		$out['hide_mobile'] = empty( $input['hide_mobile'] ) ? 0 : 1;
		$out['log_days']    = min( 3650, max( 0, (int) ( $input['log_days'] ?? 0 ) ) );
		$out['enabled']     = empty( $input['enabled'] ) ? 0 : 1;
		$out['show_credit'] = empty( $input['show_credit'] ) ? 0 : 1;

		return $out;
	}
}
