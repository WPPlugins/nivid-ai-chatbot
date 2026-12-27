<?php
defined( 'ABSPATH' ) || exit;

/**
 * Calls the site owner's AI provider with their own key over raw HTTP (wp_remote_post),
 * so the plugin ships with no vendor SDKs.
 */
class NividAI_Provider {

	public static function default_model( $provider ) {
		return 'anthropic' === $provider ? 'claude-haiku-5-5' : 'gpt-4.1-mini';
	}

	/**
	 * @param string $system   System prompt.
	 * @param array  $messages List of ['role' => 'user'|'assistant', 'content' => string].
	 * @return array|WP_Error  ['text' => string, 'input_tokens' => int, 'output_tokens' => int, 'model' => string]
	 */
	public static function complete( $system, array $messages ) {
		$s        = NividAI_Settings::all();
		$provider = $s['provider'];
		$model    = '' !== $s['model'] ? $s['model'] : self::default_model( $provider );

		if ( 'wordpress' === $provider ) {
			return self::wordpress_ai( $system, $messages );
		}

		if ( '' === $s['api_key'] ) {
			return new WP_Error( 'nividai_no_key', __( 'No AI API key is set.', 'nivid-ai-chatbot' ) );
		}

		return 'anthropic' === $provider
			? self::anthropic( $s['api_key'], $model, $system, $messages )
			: self::openai( $s['api_key'], $model, $system, $messages );
	}

	/**
	 * Use the AI connection the site owner set up in WordPress (7.0+), so no key is stored by this plugin.
	 * Earlier turns are passed as a short transcript before the latest question.
	 */
	private static function wordpress_ai( $system, $messages ) {
		if ( ! NividAI_Settings::core_ai_available() ) {
			return new WP_Error( 'nividai_no_core_ai', __( 'WordPress AI is not available on this site. Set up an AI provider in WordPress, or pick Anthropic or OpenAI.', 'nivid-ai-chatbot' ) );
		}
		$last   = array_pop( $messages );
		$prompt = '';
		foreach ( $messages as $m ) {
			$prompt .= ( 'assistant' === $m['role'] ? 'Assistant: ' : 'Visitor: ' ) . $m['content'] . "\n\n";
		}
		$prompt .= ( '' === $prompt ? '' : 'Visitor: ' ) . ( is_array( $last ) ? $last['content'] : '' );

		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new WP_Error( 'nividai_no_core_ai', __( 'WordPress AI needs WordPress 7.0 or later.', 'nivid-ai-chatbot' ) );
		}
		try {
			$builder = wp_ai_client_prompt( $prompt )->using_system_instruction( $system )->using_max_tokens( 2048 );
			if ( ! $builder->is_supported_for_text_generation() ) {
				return new WP_Error( 'nividai_no_core_ai', __( 'No AI provider that can write text is set up in WordPress yet.', 'nivid-ai-chatbot' ) );
			}
			$result = $builder->generate_text_result();
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$usage = $result->getTokenUsage();
			return array(
				'text'          => trim( $result->toText() ),
				'input_tokens'  => (int) $usage->getPromptTokens(),
				'output_tokens' => (int) $usage->getCompletionTokens(),
				'model'         => (string) $result->getModelMetadata()->getId(),
			);
		} catch ( Exception $e ) {
			return new WP_Error( 'nividai_core_ai', $e->getMessage() );
		}
	}

	private static function anthropic( $key, $model, $system, $messages ) {
		$body = array(
			'model'         => $model,
			'max_tokens'    => 2048,
			'system'        => $system,
			'messages'      => $messages,
			// Short support answers: keep thinking light to hold cost and latency down.
			'output_config' => array( 'effort' => 'low' ),
		);
		$res  = wp_remote_post(
			'https://api.anthropic.com/v1/messages',
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type'      => 'application/json',
					'x-api-key'         => $key,
					'anthropic-version' => '2026-10-21',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		$data = self::decode( $res );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( isset( $data['stop_reason'] ) && 'refusal' === $data['stop_reason'] ) {
			return new WP_Error( 'nividai_refusal', 'refusal' );
		}

		$text = '';
		foreach ( (array) ( $data['content'] ?? array() ) as $block ) {
			if ( isset( $block['type'] ) && 'text' === $block['type'] ) {
				$text .= $block['text'];
			}
		}
		return array(
			'text'          => trim( $text ),
			'input_tokens'  => (int) ( $data['usage']['input_tokens'] ?? 0 ),
			'output_tokens' => (int) ( $data['usage']['output_tokens'] ?? 0 ),
			'model'         => $model,
		);
	}

	private static function openai( $key, $model, $system, $messages ) {
		array_unshift(
			$messages,
			array(
				'role'    => 'system',
				'content' => $system,
			)
		);
		$res  = wp_remote_post(
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 45,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $key,
				),
				'body'    => wp_json_encode(
					array(
						'model'                 => $model,
						'messages'              => $messages,
						'max_completion_tokens' => 700,
					)
				),
			)
		);
		$data = self::decode( $res );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return array(
			'text'          => trim( (string) ( $data['choices'][0]['message']['content'] ?? '' ) ),
			'input_tokens'  => (int) ( $data['usage']['prompt_tokens'] ?? 0 ),
			'output_tokens' => (int) ( $data['usage']['completion_tokens'] ?? 0 ),
			'model'         => $model,
		);
	}

	private static function decode( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$msg = is_array( $data ) && isset( $data['error']['message'] ) ? $data['error']['message'] : 'HTTP ' . $code;
			return new WP_Error( 'nividai_provider', $msg, array( 'status' => $code ) );
		}
		return $data;
	}
}
