<?php
defined( 'ABSPATH' ) || exit;

/**
 * Per-page controls in the editor: hide the chat on a page, or leave a page out of answers.
 */
class NividAI_Page {

	const META_HIDE    = '_nividai_hide_widget';
	const META_EXCLUDE = '_nividai_exclude';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		// Priority 10: before the indexer (20) reads the "leave out" flag on the same save.
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
	}

	public static function add_box() {
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			if ( 'attachment' === $type ) {
				continue;
			}
			add_meta_box( 'nividai-page', __( 'Nivid AI Chatbot', 'nivid-ai-chatbot' ), array( __CLASS__, 'render' ), $type, 'side', 'low' );
		}
	}

	public static function render( $post ) {
		wp_nonce_field( 'nividai_page_' . $post->ID, 'nividai_page_nonce' );
		?>
		<p><label><input type="checkbox" name="nividai_hide_widget" value="1" <?php checked( self::hidden( $post->ID ) ); ?>> <?php esc_html_e( 'Hide the chat on this page', 'nivid-ai-chatbot' ); ?></label></p>
		<p><label><input type="checkbox" name="nividai_exclude" value="1" <?php checked( self::excluded( $post->ID ) ); ?>> <?php esc_html_e( 'Leave this page out of answers', 'nivid-ai-chatbot' ); ?></label></p>
		<?php
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['nividai_page_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nividai_page_nonce'] ) ), 'nividai_page_' . $post_id ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		foreach ( array(
			'nividai_hide_widget' => self::META_HIDE,
			'nividai_exclude'     => self::META_EXCLUDE,
		) as $field => $key ) {
			if ( ! empty( $_POST[ $field ] ) ) {
				update_post_meta( $post_id, $key, 1 );
			} else {
				delete_post_meta( $post_id, $key );
			}
		}
	}

	public static function hidden( $post_id ) {
		return (bool) get_post_meta( (int) $post_id, self::META_HIDE, true );
	}

	public static function excluded( $post_id ) {
		return (bool) get_post_meta( (int) $post_id, self::META_EXCLUDE, true );
	}
}
