<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reads and writes this plugin's own custom tables; no core API exists for them and results are per request.

/**
 * One settings screen: key, budget, WhatsApp, content, look. Plus a usage box.
 */
class NividAI_Admin {

	const PRO_URL = 'https://nivid.ai/chatbot/#pricing';

	const SLUG = 'nivid-ai-chatbot';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_nividai_reindex', array( __CLASS__, 'reindex' ) );
		add_action( 'admin_post_nividai_test_key', array( __CLASS__, 'test_key' ) );
		add_action( 'admin_init', array( 'NividAI_Settings', 'register_strings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( NIVIDAI_FILE ), array( __CLASS__, 'links' ) );
		add_action( 'nividai_admin_after_settings', array( __CLASS__, 'pro_note' ), 99 );
	}

	public static function menu() {
		add_options_page( __( 'Nivid AI Chatbot', 'nivid-ai-chatbot' ), __( 'Nivid AI Chatbot', 'nivid-ai-chatbot' ), 'manage_options', self::SLUG, array( __CLASS__, 'page' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'nivid-ai-chatbot' ) . '</a>' );
		if ( ! defined( 'NIVIDAIPRO_VERSION' ) ) {
			$links[] = '<a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'nivid-ai-chatbot' ) . '</a>';
		}
		return $links;
	}

	/**
	 * One quiet line about Pro, on this plugin's own settings page only. Hidden once Pro is active.
	 */
	public static function pro_note() {
		if ( defined( 'NIVIDAIPRO_VERSION' ) ) {
			return;
		}
		echo '<p class="description" style="margin:1em 0 2em">';
		echo esc_html__( 'Want a lead form when the bot can\'t answer, WooCommerce price and stock answers, or a full question history? The separate Nivid AI Chatbot Pro add-on adds them.', 'nivid-ai-chatbot' ) . ' ';
		echo '<a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'See Pro', 'nivid-ai-chatbot' ) . '</a></p>';
	}

	public static function register() {
		register_setting(
			'nividai',
			NividAI_Settings::OPTION,
			array( 'sanitize_callback' => array( 'NividAI_Settings', 'sanitize' ) )
		);
	}

	/** Send one tiny request to the AI provider so the owner knows the key works before visitors try it. */
	public static function test_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'nivid-ai-chatbot' ) );
		}
		check_admin_referer( 'nividai_test_key' );
		$res = NividAI_Provider::complete(
			'You are testing a connection. Reply with the single word OK.',
			array(
				array(
					'role'    => 'user',
					'content' => 'Test',
				),
			)
		);
		set_transient(
			'nividai_key_test_' . get_current_user_id(),
			is_wp_error( $res )
				? array(
					'ok'      => false,
					'message' => mb_substr( $res->get_error_message(), 0, 300 ),
				)
				: array(
					'ok'    => true,
					'model' => $res['model'],
				),
			MINUTE_IN_SECONDS
		);
		if ( ! is_wp_error( $res ) ) {
			delete_option( 'nividai_last_error' );
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG ) );
		exit;
	}

	public static function reindex() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'nivid-ai-chatbot' ) );
		}
		check_admin_referer( 'nividai_reindex' );
		$n = NividAI_Indexer::rebuild();
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SLUG,
					'indexed' => $n,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	private static function stats() {
		global $wpdb;
		$t     = NividAI_Indexer::log_table();
		$since = gmdate( 'Y-m-01 00:00:00' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, SUM(answered) AS answered FROM $t WHERE created >= %s", $since ), ARRAY_A );
		$missed = $wpdb->get_col( $wpdb->prepare( "SELECT question FROM $t WHERE answered = 0 AND created >= %s ORDER BY id DESC LIMIT 20", $since ) );
		// phpcs:enable
		return array(
			'total'    => (int) ( $row['total'] ?? 0 ),
			'answered' => (int) ( $row['answered'] ?? 0 ),
			'missed'   => $missed,
		);
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = NividAI_Settings::all();
		$o     = NividAI_Settings::OPTION;
		$last  = get_option( 'nividai_last_index' );
		$stats = self::stats();
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Nivid AI Chatbot', 'nivid-ai-chatbot' ); ?></h1>

			<?php if ( isset( $_GET['indexed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success"><p>
					<?php
					/* translators: %d: number of pages indexed. */
					printf( esc_html__( 'Indexed %d pages and posts.', 'nivid-ai-chatbot' ), absint( $_GET['indexed'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					?>
				</p></div>
			<?php endif; ?>

			<?php $nividai_test = get_transient( 'nividai_key_test_' . get_current_user_id() ); ?>
			<?php if ( is_array( $nividai_test ) ) : ?>
				<?php delete_transient( 'nividai_key_test_' . get_current_user_id() ); ?>
				<div class="notice <?php echo $nividai_test['ok'] ? 'notice-success' : 'notice-error'; ?>"><p>
					<?php
					if ( $nividai_test['ok'] ) {
						/* translators: %s: AI model name. */
						printf( esc_html__( 'Your API key works. The bot will answer with %s.', 'nivid-ai-chatbot' ), esc_html( $nividai_test['model'] ) );
					} else {
						/* translators: %s: error message from the AI provider. */
						printf( esc_html__( 'The key test failed: %s. Check the key, the provider you picked, and that your provider account has credit.', 'nivid-ai-chatbot' ), esc_html( $nividai_test['message'] ) );
					}
					?>
				</p></div>
			<?php endif; ?>

			<?php $err = get_option( 'nividai_last_error' ); ?>
			<?php if ( is_array( $err ) ) : ?>
				<div class="notice notice-error"><p>
					<?php
					printf(
						/* translators: 1: time ago, 2: error message from the AI provider. */
						esc_html__( 'The AI provider returned an error %1$s ago: %2$s. Visitors are being offered WhatsApp instead. Check your API key and account credit.', 'nivid-ai-chatbot' ),
						esc_html( human_time_diff( (int) $err['time'] ) ),
						esc_html( $err['message'] )
					);
					?>
				</p></div>
			<?php endif; ?>

			<div class="card" style="max-width:720px">
				<h2><?php esc_html_e( 'This month', 'nivid-ai-chatbot' ); ?></h2>
				<p>
					<?php
					printf(
						/* translators: 1: spent USD, 2: cap USD, 3: questions, 4: answered. */
						esc_html__( 'AI spend (estimate): $%1$s of $%2$s cap. Questions: %3$d, answered by AI: %4$d.', 'nivid-ai-chatbot' ),
						esc_html( number_format( NividAI_Budget::spent(), 4 ) ),
						esc_html( number_format( NividAI_Budget::cap(), 2 ) ),
						(int) $stats['total'],
						(int) $stats['answered']
					);
					?>
				</p>
				<?php if ( $stats['missed'] ) : ?>
					<p><strong><?php esc_html_e( 'Recent questions the bot could not answer (add these to your pages):', 'nivid-ai-chatbot' ); ?></strong></p>
					<ul style="list-style:disc;margin-left:20px">
						<?php foreach ( $stats['missed'] as $q ) : ?>
							<li><?php echo esc_html( $q ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'nividai' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Chat widget', 'nivid-ai-chatbot' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[enabled]" value="1" <?php checked( $s['enabled'] ); ?>> <?php esc_html_e( 'Show on the site', 'nivid-ai-chatbot' ); ?></label></td></tr>

					<tr><th scope="row"><label for="sa-provider"><?php esc_html_e( 'AI provider', 'nivid-ai-chatbot' ); ?></label></th>
						<td><select id="sa-provider" name="<?php echo esc_attr( $o ); ?>[provider]">
							<option value="anthropic" <?php selected( $s['provider'], 'anthropic' ); ?>>Anthropic (Claude)</option>
							<option value="openai" <?php selected( $s['provider'], 'openai' ); ?>>OpenAI</option>
							<?php if ( NividAI_Settings::core_ai_available() ) : ?>
								<option value="wordpress" <?php selected( $s['provider'], 'wordpress' ); ?>><?php esc_html_e( 'WordPress AI (the provider set up for this site)', 'nivid-ai-chatbot' ); ?></option>
							<?php endif; ?>
						</select></td></tr>

					<tr><th scope="row"><label for="sa-key"><?php esc_html_e( 'API key', 'nivid-ai-chatbot' ); ?></label></th>
						<td><input id="sa-key" type="password" class="regular-text" autocomplete="off" name="<?php echo esc_attr( $o ); ?>[api_key]" value="" placeholder="<?php echo $s['api_key'] ? esc_attr__( 'Saved. Leave blank to keep.', 'nivid-ai-chatbot' ) : ''; ?>">
						<p class="description"><?php esc_html_e( 'Your own key. You pay your provider directly. Not needed when you pick WordPress AI.', 'nivid-ai-chatbot' ); ?></p></td></tr>

					<tr><th scope="row"><label for="sa-model"><?php esc_html_e( 'Model', 'nivid-ai-chatbot' ); ?></label></th>
						<td><input id="sa-model" type="text" class="regular-text" name="<?php echo esc_attr( $o ); ?>[model]" value="<?php echo esc_attr( $s['model'] ); ?>" placeholder="<?php echo esc_attr( NividAI_Provider::default_model( $s['provider'] ) ); ?>">
						<p class="description"><?php esc_html_e( 'Leave blank for a low-cost default.', 'nivid-ai-chatbot' ); ?></p></td></tr>

					<tr><th scope="row"><label for="sa-cap"><?php esc_html_e( 'Monthly AI budget (USD)', 'nivid-ai-chatbot' ); ?></label></th>
						<td><input id="sa-cap" type="number" min="0" step="0.5" name="<?php echo esc_attr( $o ); ?>[monthly_cap]" value="<?php echo esc_attr( $s['monthly_cap'] ); ?>">
						<p class="description"><?php esc_html_e( 'The plugin estimates the cost of each answer from the provider\'s published prices. When the estimate reaches this amount, the bot stops calling the AI and offers WhatsApp until next month. Your provider\'s bill is final, so you can also set a spending limit in your provider account.', 'nivid-ai-chatbot' ); ?></p></td></tr>

					<tr><th scope="row"><label for="sa-wa"><?php esc_html_e( 'WhatsApp number', 'nivid-ai-chatbot' ); ?></label></th>
						<td><input id="sa-wa" type="text" name="<?php echo esc_attr( $o ); ?>[whatsapp_number]" value="<?php echo esc_attr( $s['whatsapp_number'] ); ?>" placeholder="919812345678">
						<p class="description"><?php esc_html_e( 'With country code, digits only. Visitors get a WhatsApp button with their question filled in when the bot cannot answer.', 'nivid-ai-chatbot' ); ?></p></td></tr>

					<tr><th scope="row"><?php esc_html_e( 'Answer from', 'nivid-ai-chatbot' ); ?></th>
						<td>
							<?php foreach ( $types as $type ) : ?>
								<label style="margin-right:12px"><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $type->labels->name ); ?></label>
							<?php endforeach; ?>
							<p class="description">
								<?php esc_html_e( 'Every published item of the ticked types is used, except pages you leave out in the page editor.', 'nivid-ai-chatbot' ); ?>
							</p>
						</td></tr>

					<tr><th scope="row"><label for="sa-name"><?php esc_html_e( 'Bot name', 'nivid-ai-chatbot' ); ?></label></th>
						<td><input id="sa-name" type="text" name="<?php echo esc_attr( $o ); ?>[bot_name]" value="<?php echo esc_attr( $s['bot_name'] ); ?>"></td></tr>

					<tr><th scope="row"><label for="sa-greet"><?php esc_html_e( 'Greeting', 'nivid-ai-chatbot' ); ?></label></th>
						<td><textarea id="sa-greet" class="large-text" rows="2" name="<?php echo esc_attr( $o ); ?>[greeting]"><?php echo esc_textarea( $s['greeting'] ); ?></textarea></td></tr>

					<tr><th scope="row"><label for="sa-fb"><?php esc_html_e( 'When the bot cannot answer', 'nivid-ai-chatbot' ); ?></label></th>
						<td><textarea id="sa-fb" class="large-text" rows="2" name="<?php echo esc_attr( $o ); ?>[fallback]"><?php echo esc_textarea( $s['fallback'] ); ?></textarea></td></tr>

					<tr><th scope="row"><label for="sa-accent"><?php esc_html_e( 'Colour', 'nivid-ai-chatbot' ); ?></label></th>
						<td><input id="sa-accent" type="color" name="<?php echo esc_attr( $o ); ?>[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>">
						<select name="<?php echo esc_attr( $o ); ?>[position]" aria-label="<?php esc_attr_e( 'Position', 'nivid-ai-chatbot' ); ?>">
							<option value="auto" <?php selected( $s['position'], 'auto' ); ?>><?php esc_html_e( 'Bottom corner, following the site language direction', 'nivid-ai-chatbot' ); ?></option>
							<option value="right" <?php selected( $s['position'], 'right' ); ?>><?php esc_html_e( 'Bottom right', 'nivid-ai-chatbot' ); ?></option>
							<option value="left" <?php selected( $s['position'], 'left' ); ?>><?php esc_html_e( 'Bottom left', 'nivid-ai-chatbot' ); ?></option>
						</select></td></tr>

					<tr><th scope="row"><?php esc_html_e( 'Phones', 'nivid-ai-chatbot' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[hide_mobile]" value="1" <?php checked( $s['hide_mobile'] ); ?>> <?php esc_html_e( 'Hide the chat on small screens', 'nivid-ai-chatbot' ); ?></label>
						<p class="description"><?php esc_html_e( 'To hide it on one page, tick "Hide the chat on this page" in that page\'s editor.', 'nivid-ai-chatbot' ); ?></p></td></tr>

					<tr><th scope="row"><label for="sa-days"><?php esc_html_e( 'Keep questions for', 'nivid-ai-chatbot' ); ?></label></th>
						<td><input id="sa-days" type="number" min="0" max="3650" step="1" class="small-text" name="<?php echo esc_attr( $o ); ?>[log_days]" value="<?php echo esc_attr( $s['log_days'] ); ?>"> <?php esc_html_e( 'days', 'nivid-ai-chatbot' ); ?>
						<p class="description"><?php esc_html_e( 'Questions visitors typed are deleted after this many days. 0 keeps them. Only the question text is stored, never names or IP addresses.', 'nivid-ai-chatbot' ); ?></p></td></tr>

					<tr><th scope="row"><?php esc_html_e( 'Credit link', 'nivid-ai-chatbot' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[show_credit]" value="1" <?php checked( $s['show_credit'] ); ?>> <?php esc_html_e( 'Show a small "Powered by" line (optional, off is fine)', 'nivid-ai-chatbot' ); ?></label></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<?php if ( NividAI_Settings::has_ai() ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:-8px 0 16px">
					<input type="hidden" name="action" value="nividai_test_key">
					<?php wp_nonce_field( 'nividai_test_key' ); ?>
					<?php submit_button( __( 'Test my API key', 'nivid-ai-chatbot' ), 'secondary', 'submit', false ); ?>
					<span class="description"><?php esc_html_e( 'Sends one tiny request to your AI provider (costs a fraction of a cent).', 'nivid-ai-chatbot' ); ?></span>
				</form>
			<?php endif; ?>

			<?php do_action( 'nividai_admin_after_settings' ); ?>

			<h2><?php esc_html_e( 'Content index', 'nivid-ai-chatbot' ); ?></h2>
			<p>
				<?php
				if ( is_array( $last ) ) {
					/* translators: 1: number of items, 2: time ago. */
					printf( esc_html__( 'Last full index: %1$d items, %2$s ago. Pages you publish or update are re-indexed automatically.', 'nivid-ai-chatbot' ), (int) $last['posts'], esc_html( human_time_diff( (int) $last['time'] ) ) );
				} else {
					esc_html_e( 'New and updated pages are added automatically. Click below to add your existing pages too.', 'nivid-ai-chatbot' );
				}
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nividai_reindex">
				<?php wp_nonce_field( 'nividai_reindex' ); ?>
				<?php submit_button( __( 'Build index now', 'nivid-ai-chatbot' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
