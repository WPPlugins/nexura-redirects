<?php
/**
 * Helper Class.
 * Shared URL cleaning, validation and storage helpers.
 *
 * @package Nexura_Redirects
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Nexura_Redirects_Helper {

	/**
	 * Redirect status codes the plugin can send.
	 */
	const STATUS_CODES = array( 301, 302, 303, 307, 308 );

	/**
	 * Every option this plugin owns. Other Nexura plugins share the "nexura_"
	 * prefix, so options must never be removed with a wildcard.
	 */
	const OPTIONS = array(
		'nexura_redirects_version',
		'nexura_redirects_setup_completed',
		'nexura_redirects_enable_auto',
		'nexura_redirects_enable_404',
		'nexura_redirects_store_ip',
		'nexura_redirect_log_retention',
		'nexura_404_log_retention',
		'nexura_ip_logging',
		'nexura_url_monitor',
		'nexura_default_case_insensitive',
		'nexura_default_ignore_slash',
		'nexura_default_query_matching',
		'nexura_apache_htaccess_path',
		'nexura_site_relocate',
		'nexura_site_force_https',
		'nexura_site_preferred_domain',
		'nexura_site_aliases',
	);

	/**
	 * Clean a raw string without destroying percent-encoded characters or regex syntax,
	 * which sanitize_text_field() would strip. Output must still be escaped.
	 *
	 * @param mixed $value Unslashed value.
	 * @return string
	 */
	public static function clean_text( $value ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = wp_check_invalid_utf8( (string) $value );
		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', $value ) );
	}

	/**
	 * Clean a URL or path. Accepts percent-encoded and native (e.g. Bangla) characters.
	 *
	 * @param mixed $value Unslashed value.
	 * @return string
	 */
	public static function clean_url( $value ) {
		return str_replace( array( '<', '>', '"' ), '', self::clean_text( $value ) );
	}

	/**
	 * Whether a string is valid UTF-8.
	 *
	 * @param string $value String to test.
	 * @return bool
	 */
	public static function is_utf8( $value ) {
		return 1 === preg_match( '//u', $value );
	}

	/**
	 * Path of the site home, without trailing slash. Empty for a root install.
	 *
	 * @return string
	 */
	public static function home_path() {
		return untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	}

	/**
	 * Normalize a source URL for storage.
	 *
	 * @param mixed $source   Unslashed source.
	 * @param bool  $is_regex Whether the source is a pattern.
	 * @return string
	 */
	public static function normalize_source( $source, $is_regex = false ) {
		if ( $is_regex ) {
			return self::clean_text( $source );
		}

		$source = self::clean_url( $source );
		$source = (string) preg_replace( '#^(?:https?:)?//[^/?\#]*#i', '', $source, 1, $count );
		$source = (string) preg_replace( '/#.*$/', '', $source );

		if ( '' === $source ) {
			return $count ? '/' : '';
		}
		return '/' === $source[0] ? $source : '/' . $source;
	}

	/**
	 * Normalize a target URL for storage.
	 *
	 * @param mixed $target Unslashed target.
	 * @return string
	 */
	public static function normalize_target( $target ) {
		$target = self::clean_url( $target );
		if ( '' === $target ) {
			return '';
		}

		// Absolute URL: keep external ones, store internal ones as a path.
		if ( preg_match( '#^(?:https?:)?//#i', $target ) ) {
			$host = wp_parse_url( $target, PHP_URL_HOST );
			$port = wp_parse_url( $target, PHP_URL_PORT );
			if ( $host && 0 === strcasecmp( $host, (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) && wp_parse_url( home_url(), PHP_URL_PORT ) === $port ) {
				$path = (string) preg_replace( '#^(?:https?:)?//[^/?\#]*#i', '', $target );
				return ( '' === $path || '/' !== $path[0] ) ? '/' . $path : $path;
			}
			return $target;
		}

		// Other schemes such as mailto: or tel:, and patterns that start with a capture group.
		if ( preg_match( '/^[a-z][a-z0-9+.-]*:(?!\d)/i', $target ) || '$' === $target[0] ) {
			return $target;
		}

		// "example.com/page" typed without a scheme would otherwise become a broken relative redirect.
		if ( preg_match( '#^(?:[a-z0-9-]+\.)+([a-z]{2,})(?::\d+)?(?:[/?\#]|$)#i', $target, $m ) && ! in_array( strtolower( $m[1] ), array( 'html', 'htm', 'php', 'asp', 'aspx', 'jsp', 'xml', 'txt', 'pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'zip', 'doc', 'docx' ), true ) ) {
			return 'https://' . $target;
		}

		$target = '/' . ltrim( $target, '/' );

		// Paths are relative to the site home when WordPress lives in a subdirectory.
		$home_path = self::home_path();
		if ( '' !== $home_path && $target !== $home_path && ! preg_match( '#^' . preg_quote( $home_path, '#' ) . '[/?\#]#', $target ) ) {
			$target = $home_path . $target;
		}
		return $target;
	}

	/**
	 * Whether a stored match type is a regular expression.
	 *
	 * @param string $match_type Match type.
	 * @return bool
	 */
	public static function is_regex( $match_type ) {
		return false !== strpos( (string) $match_type, 'regex' );
	}

	/**
	 * Build a usable PCRE pattern from what the user typed. Patterns may be given with
	 * or without delimiters; "/blog/(.*)" is a path, not a delimited pattern.
	 *
	 * @param string $pattern Raw pattern.
	 * @return string
	 */
	public static function build_pattern( $pattern ) {
		$flags = get_option( 'nexura_default_case_insensitive', 1 ) ? 'iu' : 'u';

		if ( preg_match( '~^([@/#\~])(.+)\1[imsxuADUXJ]*$~s', $pattern, $m ) && ! preg_match( '~(?<!\\\\)' . preg_quote( $m[1], '~' ) . '~', $m[2] ) ) {
			return $pattern;
		}
		return '@' . preg_replace( '/(?<!\\\\)@/', '\\@', $pattern ) . '@' . $flags;
	}

	/**
	 * Whether a pattern compiles.
	 *
	 * @param string $pattern Raw pattern.
	 * @return bool
	 */
	public static function is_valid_pattern( $pattern ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A malformed pattern is an expected user error.
		return false !== @preg_match( self::build_pattern( $pattern ), '' );
	}

	/**
	 * Validate and store a redirect.
	 *
	 * @param array $args { source, target, status_code, group_id, regex }. Values must be unslashed.
	 * @param int   $id   Existing redirect ID when updating.
	 * @return int|WP_Error Redirect ID.
	 */
	public static function save_redirect( $args, $id = 0 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'nexura_redirects';

		$is_regex = ! empty( $args['regex'] );
		$source   = self::normalize_source( $args['source'] ?? '', $is_regex );
		$target   = self::clean_url( $args['target'] ?? '' );

		// Leave an unchanged target alone when editing.
		$current = '';
		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT new_url FROM {$table} WHERE id = %d", $id ) );
		}
		if ( $target !== $current ) {
			$target = self::normalize_target( $target );
		}

		if ( '' === $source || '' === $target ) {
			return new WP_Error( 'empty', __( 'Source and target URLs are both required.', 'nexura-redirects' ) );
		}
		if ( $is_regex && ! self::is_valid_pattern( $source ) ) {
			return new WP_Error( 'regex', __( 'The regular expression is not valid. Please check it and try again.', 'nexura-redirects' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$duplicates = $wpdb->get_col( $wpdb->prepare( "SELECT old_url FROM {$table} WHERE old_url = %s AND id <> %d", $source, $id ) );
		if ( in_array( $source, $duplicates, true ) ) {
			return new WP_Error( 'duplicate', __( 'A redirect for this source URL already exists. Edit the existing one instead.', 'nexura-redirects' ) );
		}

		$status = absint( $args['status_code'] ?? 301 );
		$data   = array(
			'old_url'     => $source,
			'new_url'     => $target,
			'status_code' => in_array( $status, self::STATUS_CODES, true ) ? $status : 301,
			'group_id'    => max( 1, absint( $args['group_id'] ?? 1 ) ),
			'match_type'  => $is_regex ? 'url_regex' : 'url',
		);
		$format = array( '%s', '%s', '%d', '%d', '%s' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $id ) {
			$saved = $wpdb->update( $table, $data, array( 'id' => $id ), $format, array( '%d' ) );
		} else {
			$saved = $wpdb->insert( $table, $data, $format );
		}
		// phpcs:enable

		if ( false === $saved ) {
			return new WP_Error( 'db', __( 'The redirect could not be saved to the database.', 'nexura-redirects' ) );
		}
		return $id ? $id : (int) $wpdb->insert_id;
	}

	/**
	 * All redirect groups.
	 *
	 * @return array
	 */
	public static function get_groups() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results( "SELECT id, name FROM {$wpdb->prefix}nexura_redirect_groups ORDER BY id ASC" );
	}

	/**
	 * Print <option> tags for every group.
	 *
	 * @param int $selected Selected group ID.
	 */
	public static function group_options( $selected = 1 ) {
		foreach ( self::get_groups() as $group ) {
			printf( '<option value="%d" %s>%s</option>', absint( $group->id ), selected( (int) $selected, (int) $group->id, false ), esc_html( $group->name ) );
		}
	}

	/**
	 * Keep the search term in list table links and drop one-off action arguments,
	 * so pagination and sorting work after a search or a delete.
	 */
	public static function prepare_list_table_request() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri = remove_query_arg( array( 'action', 'action2', 'redirect', 'group_id', 'log', 'url', '_wpnonce', '_wp_http_referer' ), esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
		if ( isset( $_POST['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only search term.
			$search = sanitize_text_field( wp_unslash( $_POST['s'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$uri    = remove_query_arg( array( 's', 'paged' ), $uri );
			if ( '' !== $search ) {
				$uri = add_query_arg( 's', rawurlencode( $search ), $uri );
			}
		}
		$_SERVER['REQUEST_URI'] = wp_slash( $uri );
	}

	/**
	 * Whether the visitor's connection is HTTPS, including behind a proxy or CDN
	 * that terminates TLS (Cloudflare Flexible SSL, load balancers).
	 *
	 * @return bool
	 */
	public static function is_https() {
		if ( is_ssl() ) {
			return true;
		}
		$proto = isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) : '';
		if ( 'https' === strtolower( trim( explode( ',', $proto )[0] ) ) ) {
			return true;
		}
		$ssl = isset( $_SERVER['HTTP_X_FORWARDED_SSL'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_SSL'] ) ) : '';
		if ( 'on' === strtolower( $ssl ) ) {
			return true;
		}
		$visitor = isset( $_SERVER['HTTP_CF_VISITOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_VISITOR'] ) ) : '';
		return false !== strpos( $visitor, '"scheme":"https"' );
	}

	/**
	 * Reduce user input such as "https://Old.com/path" to "old.com".
	 *
	 * @param mixed $value Host or URL.
	 * @return string
	 */
	public static function normalize_host( $value ) {
		$value = strtolower( self::clean_url( $value ) );
		$value = (string) preg_replace( '#^(?:[a-z]+:)?//#', '', $value );
		return (string) preg_replace( '#[/?\#:].*$#', '', $value );
	}
}
