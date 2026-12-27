<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tracks estimated AI spend per calendar month and enforces the hard cap.
 * Prices are estimates per million tokens; the owner's provider bill is authoritative.
 */
class NividAI_Budget {

	/** USD per 1M tokens: [input, output]. Unknown models use the 'default' row. */
	public static function prices() {
		return apply_filters(
			'nividai_model_prices',
			array(
				'claude-haiku-5-5'  => array( 0.10, 0.50 ),
				'claude-haiku-4-5'  => array( 1.00, 5.00 ),
				'claude-sonnet-5-5' => array( 2.00, 10.00 ),
				'claude-opus-5-5'   => array( 4.00, 20.00 ),
				'gpt-4.1-nano'      => array( 0.10, 0.40 ),
				'gpt-4.1-mini'      => array( 0.40, 1.60 ),
				'gpt-4o-mini'       => array( 0.15, 0.60 ),
				// Unknown models are priced high on purpose so the cap errs on the safe side.
				'default'           => array( 5.00, 25.00 ),
			)
		);
	}

	private static function key() {
		return 'nividai_spend_' . gmdate( 'Ym' );
	}

	public static function spent() {
		return (float) get_option( self::key(), 0 );
	}

	public static function cap() {
		return (float) NividAI_Settings::get( 'monthly_cap' );
	}

	public static function remaining() {
		return max( 0, self::cap() - self::spent() );
	}

	public static function over_cap() {
		return self::cap() <= 0 || self::spent() >= self::cap();
	}

	public static function cost( $model, $input_tokens, $output_tokens ) {
		$prices = self::prices();
		$row    = $prices['default'];
		foreach ( $prices as $prefix => $p ) {
			if ( 'default' !== $prefix && 0 === strpos( (string) $model, $prefix ) ) {
				$row = $p;
				break;
			}
		}
		return ( $input_tokens * $row[0] + $output_tokens * $row[1] ) / 1000000;
	}

	public static function add( $amount ) {
		$key = self::key();
		// autoload=false: one small row per month.
		if ( false === get_option( $key, false ) ) {
			add_option( $key, 0, '', false );
		}
		update_option( $key, self::spent() + (float) $amount, false );
	}
}
