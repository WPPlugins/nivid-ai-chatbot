<?php
/**
 * Plugin Name:       Nivid AI Chatbot
 * Description:       An AI assistant that answers visitors from your own pages, with a monthly AI budget and a WhatsApp handoff for questions it can't answer.
 * Version:           0.2.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Nivid AI
 * Author URI:        https://nivid.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nivid-ai-chatbot
 */

defined( 'ABSPATH' ) || exit;

define( 'NIVIDAI_VERSION', '0.2.1' );
define( 'NIVIDAI_FILE', __FILE__ );
define( 'NIVIDAI_DIR', plugin_dir_path( __FILE__ ) );
define( 'NIVIDAI_URL', plugin_dir_url( __FILE__ ) );

require_once NIVIDAI_DIR . 'includes/class-nividai-settings.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-indexer.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-budget.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-provider.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-chat.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-widget.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-admin.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-page.php';
require_once NIVIDAI_DIR . 'includes/class-nividai-maintenance.php';

register_activation_hook( __FILE__, array( 'NividAI_Indexer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'NividAI_Maintenance', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		NividAI_Indexer::init();
		NividAI_Chat::init();
		NividAI_Widget::init();
		NividAI_Page::init();
		NividAI_Maintenance::init();
		if ( is_admin() ) {
			NividAI_Admin::init();
		}
	}
);
