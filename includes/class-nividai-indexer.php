<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Reads and writes this plugin's own custom tables; no core API exists for them and results are per request.

/**
 * Splits site content into chunks stored in a local table with a FULLTEXT index.
 * No external vector database and no embedding costs.
 */
class NividAI_Indexer {

	const DB_VERSION  = '1';
	const CHUNK_CHARS   = 1200;
	const BATCH_SECONDS = 15;

	public static function chunks_table() {
		global $wpdb;
		return $wpdb->prefix . 'nividai_chunks';
	}

	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'nividai_log';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			'CREATE TABLE ' . self::chunks_table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				title text NOT NULL,
				url varchar(2048) NOT NULL,
				content longtext NOT NULL,
				PRIMARY KEY  (id),
				KEY post_id (post_id),
				FULLTEXT KEY search (title,content)
			) $charset;"
		);

		dbDelta(
			'CREATE TABLE ' . self::log_table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created datetime NOT NULL,
				question text NOT NULL,
				answered tinyint(1) NOT NULL DEFAULT 0,
				cost decimal(10,6) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY created (created)
			) $charset;"
		);

		update_option( 'nividai_db_version', self::DB_VERSION );
	}

	/** On activation: create tables and index existing content so the bot works right away. */
	public static function activate() {
		self::install();
		self::rebuild();
	}

	public static function init() {
		$version = get_option( 'nividai_db_version' );
		if ( self::DB_VERSION !== $version ) {
			self::install();
			// A site that never had the tables (for example a new site on a multisite network): index it in the background.
			if ( false === $version ) {
				wp_schedule_single_event( time(), 'nividai_rebuild' );
			}
		}
		add_action( 'nividai_rebuild', array( __CLASS__, 'rebuild' ) );
		add_action( 'nividai_rebuild_batch', array( __CLASS__, 'rebuild' ) );
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'remove_post' ) );
		add_action( 'trashed_post', array( __CLASS__, 'remove_post' ) );
	}

	/** Post IDs eligible for indexing: every published item of the chosen types, newest first. */
	public static function eligible_ids() {
		$types = (array) NividAI_Settings::get( 'post_types' );
		if ( empty( $types ) ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'has_password'   => false,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Runs only when (re)indexing.
				'meta_query'     => array(
					array(
						'key'     => NividAI_Page::META_EXCLUDE,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		/**
		 * Filters the IDs that a full rebuild indexes. Add-ons can add their own items here.
		 *
		 * @param int[] $ids Post IDs.
		 */
		return array_values( array_unique( array_map( 'intval', (array) apply_filters( 'nividai_eligible_ids', $ids ) ) ) );
	}

	/**
	 * Rebuild the whole index. Large sites are indexed in batches in the background
	 * so a request never runs long.
	 *
	 * @param int $offset Position in the list of eligible items to continue from.
	 * @return int Items indexed in this run.
	 */
	public static function rebuild( $offset = 0 ) {
		global $wpdb;
		$offset = max( 0, (int) $offset );
		$ids    = self::eligible_ids();
		if ( 0 === $offset ) {
			$wpdb->query( 'TRUNCATE TABLE ' . self::chunks_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			wp_clear_scheduled_hook( 'nividai_rebuild_batch' );
		}
		$count   = 0;
		$started = microtime( true );
		$total   = count( $ids );
		for ( $i = $offset; $i < $total; $i++ ) {
			$count += self::index_post( $ids[ $i ] ) ? 1 : 0;
			if ( $i + 1 < $total && microtime( true ) - $started > self::BATCH_SECONDS ) {
				wp_schedule_single_event( time(), 'nividai_rebuild_batch', array( $i + 1 ) );
				break;
			}
		}
		$last = get_option( 'nividai_last_index' );
		update_option(
			'nividai_last_index',
			array(
				'time'  => time(),
				'posts' => ( 0 === $offset || ! is_array( $last ) ? 0 : (int) $last['posts'] ) + $count,
			)
		);
		return $count;
	}

	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$index = 'publish' === $post->post_status && in_array( $post->post_type, (array) NividAI_Settings::get( 'post_types' ), true ) && ! NividAI_Page::excluded( $post_id );
		/**
		 * Filters whether a saved item is kept in the index.
		 *
		 * @param bool    $index Whether to index it.
		 * @param WP_Post $post  The saved item.
		 */
		if ( ! apply_filters( 'nividai_should_index', $index, $post ) ) {
			self::remove_post( $post_id );
			return;
		}
		self::index_post( $post_id );
	}

	public static function remove_post( $post_id ) {
		global $wpdb;
		$wpdb->delete( self::chunks_table(), array( 'post_id' => (int) $post_id ), array( '%d' ) );
	}

	public static function index_post( $post_id ) {
		global $wpdb;
		$post = get_post( $post_id );
		if ( ! $post || ! empty( $post->post_password ) || NividAI_Page::excluded( $post_id ) ) {
			self::remove_post( $post_id );
			return false;
		}
		self::remove_post( $post_id );

		$text = self::clean( apply_filters( 'nividai_post_text', $post->post_content, $post ) );
		if ( '' === $text ) {
			return false;
		}
		$title = wp_strip_all_tags( get_the_title( $post ) );
		/**
		 * Filters the link shown as the source of an indexed item.
		 *
		 * @param string  $url  The item's permalink.
		 * @param WP_Post $post The item.
		 */
		$url = (string) apply_filters( 'nividai_item_url', get_permalink( $post ), $post );

		foreach ( self::split( $text ) as $chunk ) {
			$wpdb->insert(
				self::chunks_table(),
				array(
					'post_id' => (int) $post_id,
					'title'   => $title,
					'url'     => $url,
					'content' => $chunk,
				),
				array( '%d', '%s', '%s', '%s' )
			);
		}
		return true;
	}

	public static function clean( $html ) {
		$html = strip_shortcodes( $html );
		$html = preg_replace( '#<(script|style)[^>]*>.*?</\1>#si', ' ', $html );
		$html = preg_replace( '#</(p|div|li|h[1-6]|tr|br)\s*>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/", ' ', $text );
		$text = preg_replace( "/\n\s*\n+/", "\n\n", $text );
		return trim( $text );
	}

	/** Split on paragraph boundaries into chunks of about CHUNK_CHARS. */
	public static function split( $text ) {
		$paras  = preg_split( "/\n{2,}/", $text );
		$chunks = array();
		$buf    = '';
		foreach ( $paras as $p ) {
			$p = trim( $p );
			if ( '' === $p ) {
				continue;
			}
			if ( '' !== $buf && mb_strlen( $buf ) + mb_strlen( $p ) > self::CHUNK_CHARS ) {
				$chunks[] = $buf;
				$buf      = '';
			}
			while ( mb_strlen( $p ) > self::CHUNK_CHARS ) {
				$chunks[] = mb_substr( $p, 0, self::CHUNK_CHARS );
				$p        = mb_substr( $p, self::CHUNK_CHARS );
			}
			$buf = '' === $buf ? $p : $buf . "\n\n" . $p;
		}
		if ( '' !== $buf ) {
			$chunks[] = $buf;
		}
		return $chunks;
	}

	/**
	 * Find the most relevant chunks for a question.
	 *
	 * @return array[] Each with title, url, content.
	 */
	public static function search( $question, $limit = 4 ) {
		global $wpdb;
		$table = self::chunks_table();
		$q     = self::keywords( $question );
		if ( '' === $q ) {
			return array();
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT title, url, content, MATCH(title,content) AGAINST (%s IN NATURAL LANGUAGE MODE) AS score
				 FROM $table
				 WHERE MATCH(title,content) AGAINST (%s IN NATURAL LANGUAGE MODE)
				 ORDER BY score DESC LIMIT %d",
				$q,
				$q,
				$limit
			),
			ARRAY_A
		);

		// FULLTEXT ignores short words and very common terms; fall back to LIKE on the longest word.
		if ( empty( $rows ) ) {
			$words = explode( ' ', $q );
			usort(
				$words,
				static function ( $a, $b ) {
					return mb_strlen( $b ) - mb_strlen( $a );
				}
			);
			$like = '%' . $wpdb->esc_like( $words[0] ) . '%';
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT title, url, content FROM $table WHERE content LIKE %s OR title LIKE %s LIMIT %d", $like, $like, $limit ),
				ARRAY_A
			);
		}
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	private static function keywords( $text ) {
		$text = mb_strtolower( wp_strip_all_tags( $text ) );
		$text = preg_replace( '/[^\p{L}\p{N}\s]+/u', ' ', $text );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		return mb_substr( $text, 0, 300 );
	}
}
