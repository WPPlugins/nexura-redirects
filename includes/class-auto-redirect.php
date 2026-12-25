<?php
/**
 * Auto Redirect Class.
 * Handles automatic creation of redirects when a post URL changes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Nexura_Redirects_Auto {

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Hook into post updates.
		add_action( 'post_updated', array( $this, 'detect_url_change' ), 10, 3 );
	}

	/**
	 * Detect if a post URL has changed and create a redirect.
	 *
	 * @param int     $post_ID     Post ID.
	 * @param WP_Post $post_after  Post object following the update.
	 * @param WP_Post $post_before Post object before the update.
	 */
	public function detect_url_change( $post_ID, $post_after, $post_before ) {
		// Only care about published posts.
		if ( 'publish' !== $post_before->post_status || 'publish' !== $post_after->post_status ) {
			return;
		}

		// Don't run on revisions or autosaves.
		if ( wp_is_post_revision( $post_ID ) || wp_is_post_autosave( $post_ID ) ) {
			return;
		}

		// Check if url monitor is enabled.
		if ( ! get_option( 'nexura_url_monitor', 1 ) ) {
			return;
		}

		// Skip internal types such as menu items and templates, which have no public URL.
		if ( ! is_post_type_viewable( $post_after->post_type ) ) {
			return;
		}

		$old_url = wp_make_link_relative( get_permalink( $post_before ) );
		$new_url = wp_make_link_relative( get_permalink( $post_after ) );

		if ( $old_url === $new_url || '' === $old_url || '' === $new_url ) {
			return;
		}
		$this->create_auto_redirect( $old_url, $new_url );

		// Child pages carry the parent slug in their URL, so they moved as well.
		if ( is_post_type_hierarchical( $post_after->post_type ) && false === strpos( $old_url, '?' ) ) {
			$this->redirect_children( $post_ID, $post_after->post_type, trailingslashit( $old_url ), trailingslashit( $new_url ) );
		}
	}

	/**
	 * Create redirects for every published descendant of a moved page.
	 *
	 * @param int    $parent_id Parent post ID.
	 * @param string $post_type Post type.
	 * @param string $old_base  Old parent URL with trailing slash.
	 * @param string $new_base  New parent URL with trailing slash.
	 */
	private function redirect_children( $parent_id, $post_type, $old_base, $new_base ) {
		$children = get_posts(
			array(
				'post_type'      => $post_type,
				'post_parent'    => $parent_id,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);

		foreach ( $children as $child ) {
			if ( 'publish' === $child->post_status ) {
				$child_url = wp_make_link_relative( get_permalink( $child ) );
				if ( 0 === strpos( $child_url, $new_base ) ) {
					$this->create_auto_redirect( $old_base . substr( $child_url, strlen( $new_base ) ), $child_url );
				}
			}
			$this->redirect_children( $child->ID, $post_type, $old_base, $new_base );
		}
	}

	/**
	 * Create the automatic redirect in the database.
	 *
	 * @param string $old_url Old relative URL.
	 * @param string $new_url New relative URL.
	 */
	private function create_auto_redirect( $old_url, $new_url ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'nexura_redirects';

		// Avoid redirect loops (e.g., A -> B, then B -> A).
		if ( $old_url === $new_url ) {
			return;
		}

		// 1. Remove any reverse or obsolete redirect pointing away from the new URL
		/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter */
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table_name WHERE old_url = %s", $new_url ) );

		// 2. Check if redirect already exists for this old URL.
		/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter */
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table_name WHERE old_url = %s LIMIT 1", $old_url ) );

		if ( $existing ) {
			// Update existing redirect.
			/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
			$wpdb->update(
				$table_name,
				array( 'new_url' => $new_url ),
				array( 'id' => $existing ),
				array( '%s' ),
				array( '%d' )
			);
		} else {
			// Insert new redirect.
			/* phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching */
			$wpdb->insert(
				$table_name,
				array(
					'old_url'     => $old_url,
					'new_url'     => $new_url,
					'status_code' => 301,
					'match_type'  => 'url',
				),
				array( '%s', '%s', '%d', '%s' )
			);
		}
	}
}
