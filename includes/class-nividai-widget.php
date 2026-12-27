<?php
defined( 'ABSPATH' ) || exit;

/**
 * Loads the front-end chat widget. Small, dependency-free JS and CSS.
 */
class NividAI_Widget {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		$s = NividAI_Settings::all();
		if ( ! $s['enabled'] || ( ! NividAI_Settings::has_ai() && '' === $s['whatsapp_number'] ) ) {
			return;
		}
		$show = ! ( is_singular() && NividAI_Page::hidden( get_queried_object_id() ) );
		if ( ! apply_filters( 'nividai_show_widget', $show ) ) {
			return;
		}

		wp_enqueue_style( 'nivid-ai-chatbot', NIVIDAI_URL . 'assets/widget.css', array(), NIVIDAI_VERSION );
		wp_enqueue_script( 'nivid-ai-chatbot', NIVIDAI_URL . 'assets/widget.js', array(), NIVIDAI_VERSION, true );
		wp_localize_script(
			'nivid-ai-chatbot',
			'NividAIChat',
			apply_filters(
				'nividai_widget_config',
				array(
					'endpoint'  => esc_url_raw( rest_url( 'nivid-ai-chatbot/v1/chat' ) ),
					'nonce'     => wp_create_nonce( 'wp_rest' ),
					'botName'    => NividAI_Settings::text( 'bot_name' ),
					'greeting'   => NividAI_Settings::text( 'greeting' ),
					'accent'    => $s['accent'],
					'accentInk' => NividAI_Settings::ink_for( $s['accent'] ),
					'position'   => 'auto' === $s['position'] ? ( is_rtl() ? 'left' : 'right' ) : $s['position'],
					'hideMobile' => (bool) $s['hide_mobile'],
					'hasAI'      => NividAI_Settings::has_ai(),
					'whatsapp'  => NividAI_Chat::whatsapp_link( '' ),
					'credit'    => (bool) $s['show_credit'],
					'i18n'      => array(
						'placeholder' => __( 'Type your question…', 'nivid-ai-chatbot' ),
						'send'        => __( 'Send', 'nivid-ai-chatbot' ),
						'open'        => __( 'Open chat', 'nivid-ai-chatbot' ),
						'close'       => __( 'Close chat', 'nivid-ai-chatbot' ),
						'whatsapp'    => __( 'Chat with us on WhatsApp', 'nivid-ai-chatbot' ),
						'sources'     => __( 'From:', 'nivid-ai-chatbot' ),
						'error'       => __( 'Something went wrong. Please try again.', 'nivid-ai-chatbot' ),
						'thinking'    => __( 'Thinking…', 'nivid-ai-chatbot' ),
						'credit'      => __( 'Powered by Nivid AI', 'nivid-ai-chatbot' ),
					),
				)
			)
		);
	}
}
