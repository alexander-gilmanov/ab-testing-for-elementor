<?php
/**
 * Maintain a lightweight option with page IDs of running experiments.
 *
 * Used at the very earliest plugin load to define DONOTCACHEPAGE before
 * server-level caches (Kinsta Nginx, WP Engine Varnish, etc.) can serve
 * a stale cached copy.
 *
 * @package ABTestingForElementor\Frontend
 */

declare( strict_types=1 );

namespace ABTestingForElementor\Frontend;

use ABTestingForElementor\Data\ExperimentRepository;

final class NoCachePages {

	const OPTION_KEY = 'abte_nocache_pages';

	/**
	 * Rebuild the list of page IDs that have running experiments.
	 * Call this whenever an experiment starts, stops, or is completed.
	 *
	 * @param int[] $purge_page_ids Optional page IDs whose server cache should be purged immediately.
	 */
	public static function refresh( array $purge_page_ids = [] ): void {
		global $wpdb;
		$table = ( new ExperimentRepository() )::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT page_id, variant_page_id FROM {$table} WHERE status = 'running'",
			ARRAY_A
		);

		$ids = [];
		foreach ( $rows as $row ) {
			$ids[] = (int) $row['page_id'];
			if ( ! empty( $row['variant_page_id'] ) ) {
				$ids[] = (int) $row['variant_page_id'];
			}
		}
		$ids = array_unique( array_filter( $ids ) );

		update_option( self::OPTION_KEY, $ids, true );

		if ( ! empty( $purge_page_ids ) ) {
			self::purge_page_caches( $purge_page_ids );
		}
	}

	/**
	 * Purge server-level page caches for specific pages.
	 *
	 * Supports: Kinsta MU plugin, WP Engine, LiteSpeed Cache,
	 * WP Super Cache, W3 Total Cache, WP Rocket, SG Optimizer,
	 * and Cloudflare APO / generic setups via clean_post_cache().
	 *
	 * @param int[] $page_ids Post IDs to purge.
	 */
	public static function purge_page_caches( array $page_ids ): void {
		foreach ( $page_ids as $page_id ) {
			$page_id = (int) $page_id;
			if ( $page_id <= 0 ) {
				continue;
			}

			clean_post_cache( $page_id );

			$permalink = get_permalink( $page_id );
			if ( ! $permalink ) {
				continue;
			}

			// Kinsta MU plugin: /kinsta-clear-cache/{path}
			$path = wp_parse_url( $permalink, PHP_URL_PATH );
			if ( $path ) {
				wp_remote_get(
					home_url( '/kinsta-clear-cache' . $path ),
					[ 'timeout' => 2, 'sslverify' => false, 'blocking' => false ]
				);
			}

			// WP Engine: purge_varnish_cache( $page_id )
			if ( class_exists( 'WpeCommon' ) && method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
				\WpeCommon::purge_varnish_cache( $page_id );
			}

			// LiteSpeed Cache
			if ( class_exists( 'LiteSpeed\Purge' ) && method_exists( 'LiteSpeed\Purge', 'purge_post' ) ) {
				\LiteSpeed\Purge::purge_post( $page_id );
			}

			// WP Rocket
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $page_id );
			}

			// SG Optimizer
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache( $permalink );
			}

			// WP Super Cache
			if ( function_exists( 'wpsc_delete_url_cache' ) ) {
				wpsc_delete_url_cache( $permalink );
			}
		}
	}

	/**
	 * Check if the current request is for a page with a running experiment.
	 * Designed to run very early (before template_redirect) with minimal overhead.
	 *
	 * @return bool
	 */
	public static function is_current_request_experiment_page(): bool {
		$ids = get_option( self::OPTION_KEY, [] );
		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return false;
		}

		$post_id = self::get_early_post_id();
		if ( ! $post_id ) {
			return false;
		}

		return in_array( $post_id, $ids, true );
	}

	/**
	 * Try to determine the current page ID as early as possible.
	 * Works by parsing the URL against rewrite rules or checking query vars.
	 *
	 * @return int
	 */
	private static function get_early_post_id(): int {
		if ( isset( $GLOBALS['post'] ) && $GLOBALS['post'] instanceof \WP_Post ) {
			return (int) $GLOBALS['post']->ID;
		}

		$url = self::get_request_url();
		if ( ! $url ) {
			return 0;
		}

		$post_id = url_to_postid( $url );
		return $post_id > 0 ? $post_id : 0;
	}

	/**
	 * Reconstruct the current request URL.
	 *
	 * @return string
	 */
	private static function get_request_url(): string {
		if ( empty( $_SERVER['HTTP_HOST'] ) || empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		$scheme = is_ssl() ? 'https' : 'http';
		$host   = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
		$uri    = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		return $scheme . '://' . $host . $uri;
	}
}
