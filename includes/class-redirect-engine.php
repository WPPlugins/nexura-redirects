<?php
/**
 * Redirect Engine Class.
 * Handles the actual interception and redirection of URLs.
 *
 * @package Nexura_Redirects
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Nexura_Redirects_Engine {

	/**
	 * How many internal hops are followed when looking for a redirect loop.
	 */
	const MAX_HOPS = 10;

	/**
	 * Regex rules, loaded at most once per request.
	 *
	 * @var array|null
	 */
	private $regex_rules = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Priority 1 to run before standard WP routing (like 404 detection).
		add_action( 'template_redirect', array( $this, 'process_redirects' ), 1 );
	}

	/**
	 * Check current URL against database and redirect if a match is found.
	 */
	public function process_redirects() {
		if ( is_admin() ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		if ( '' === $request_uri ) {
			$request_uri = '/';
		}
		$host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '';

		$this->process_site_settings( $request_uri, $host );

		$redirect = $this->find_rule( $request_uri, $host );
		if ( ! $redirect || $this->is_loop( $redirect, $request_uri, $host ) ) {
			return;
		}

		$this->perform_redirect( $redirect );
	}

	/**
	 * Apply the settings of the Site tab: relocation, aliases, HTTPS and preferred domain.
	 *
	 * @param string $request_uri Requested path and query.
	 * @param string $host        Requested host, including any port.
	 */
	private function process_site_settings( $request_uri, $host ) {
		if ( '' === $host ) {
			return;
		}

		$protocol = Nexura_Redirects_Helper::is_https() ? 'https://' : 'http://';
		$full_url = $protocol . $host . $request_uri;

		$relocate = (string) get_option( 'nexura_site_relocate', '' );
		if ( '' !== $relocate ) {
			$relocate_to = untrailingslashit( $relocate ) . $request_uri;
			// Compare hosts and scheme case-insensitively so a site is never relocated to itself.
			if ( 0 !== strcasecmp( $full_url, $relocate_to ) ) {
				// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The administrator configured this domain.
				wp_redirect( esc_url_raw( $relocate_to ), 301, 'Nexura Redirects' );
				exit;
			}
			return;
		}

		$new_protocol = get_option( 'nexura_site_force_https', 0 ) ? 'https://' : $protocol;
		$new_host     = $host;
		$bare_host    = Nexura_Redirects_Helper::normalize_host( $host );
		$main_host    = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$main_port    = wp_parse_url( home_url(), PHP_URL_PORT );

		// Aliases.
		$aliases = array_map( array( 'Nexura_Redirects_Helper', 'normalize_host' ), (array) get_option( 'nexura_site_aliases', array() ) );
		if ( $bare_host !== $main_host && in_array( $bare_host, array_filter( $aliases ), true ) ) {
			$new_host  = $main_host . ( $main_port ? ':' . $main_port : '' );
			$bare_host = $main_host;
		}

		// Preferred domain. WordPress itself always redirects to the host in the Site Address
		// setting, so a preference that contradicts it would loop forever and is ignored.
		$preferred = get_option( 'nexura_site_preferred_domain', 'none' );
		if ( 'add_www' === $preferred && 'www.' . $bare_host === $main_host ) {
			$new_host = 'www.' . $new_host;
		} elseif ( 'remove_www' === $preferred && 'www.' . $main_host === $bare_host ) {
			$new_host = substr( $new_host, 4 );
		}

		$canonical_url = $new_protocol . $new_host . $request_uri;
		if ( $full_url !== $canonical_url ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Host comes from the site settings.
			wp_redirect( esc_url_raw( $canonical_url ), 301, 'Nexura Redirects' );
			exit;
		}
	}

	/**
	 * Find the redirect rule for a URL, with the final target already resolved.
	 *
	 * @param string $request_uri Path and query, as requested.
	 * @param string $host        Request host.
	 * @return object|null
	 */
	private function find_rule( $request_uri, $host ) {
		global $wpdb;
		$table_name = $wpdb->prefix . 'nexura_redirects';

		if ( ! Nexura_Redirects_Helper::is_utf8( $request_uri ) ) {
			return null;
		}

		$parts     = explode( '?', $request_uri, 2 );
		$path      = '' === $parts[0] ? '/' : $parts[0];
		$query     = isset( $parts[1] ) ? $parts[1] : '';
		$home_path = Nexura_Redirects_Helper::home_path();

		// The path as requested, and relative to the site home for subdirectory installs.
		$paths = array( $path );
		if ( '' !== $home_path && 0 === stripos( $path . '/', $home_path . '/' ) ) {
			$paths[] = '/' . ltrim( substr( $path, strlen( $home_path ) ), '/' );
		}

		// Every spelling a rule may have been stored with.
		$spellings = array();
		foreach ( $paths as $candidate ) {
			$variants = array( $candidate );
			$decoded  = rawurldecode( $candidate );
			if ( $decoded !== $candidate && Nexura_Redirects_Helper::is_utf8( $decoded ) && ! preg_match( '/[\x00-\x1F\x7F]/', $decoded ) ) {
				$variants[] = $decoded;
				// Same characters, encoded the way WordPress and browsers write them.
				$variants[] = implode( '/', array_map( 'rawurlencode', explode( '/', $decoded ) ) );
			}
			foreach ( $variants as $variant ) {
				$spellings[] = $variant;
				if ( get_option( 'nexura_default_ignore_slash', 1 ) ) {
					$spellings[] = untrailingslashit( $variant );
					$spellings[] = trailingslashit( $variant );
				}
			}
		}
		$spellings = array_values( array_unique( array_filter( $spellings, 'strlen' ) ) );

		$urls = $spellings;
		if ( '' !== $host ) {
			foreach ( $spellings as $spelling ) {
				$urls[] = 'http://' . $host . $spelling;
				$urls[] = 'https://' . $host . $spelling;
			}
		}

		$where  = 'old_url IN (' . implode( ', ', array_fill( 0, count( $urls ), '%s' ) ) . ')';
		$values = $urls;
		if ( '' !== $query ) {
			// Rules that name query parameters, in any order.
			foreach ( $urls as $url ) {
				$where   .= ' OR old_url LIKE %s';
				$values[] = $wpdb->esc_like( $url . '?' ) . '%';
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE ({$where}) AND status_code > 0 ORDER BY id ASC LIMIT 500", $values ) );

		$rule = $this->pick_best_rule( (array) $rows, $urls, $query );
		if ( ! $rule ) {
			$rule = $this->match_regex( $request_uri, $paths, $query, $host );
		}
		if ( ! $rule ) {
			return null;
		}

		// Pass query parameters to the target if enabled.
		if ( '' !== $query && 'pass' === get_option( 'nexura_default_query_matching', 'exact' ) ) {
			$rule->new_url = $this->append_query( $rule->new_url, $query );
		}
		return $rule;
	}

	/**
	 * Choose between database matches: a rule naming the query parameters beats a plain path,
	 * then the oldest rule wins. The database collation is looser than URL equality (it ignores
	 * case and accents), so every row is compared again here.
	 *
	 * @param array  $rows  Database rows.
	 * @param array  $urls  Accepted spellings without query.
	 * @param string $query Requested query string.
	 * @return object|null
	 */
	private function pick_best_rule( $rows, $urls, $query ) {
		if ( empty( $rows ) ) {
			return null;
		}

		$accepted = array_flip( array_map( array( $this, 'fold' ), $urls ) );
		$wanted   = $this->parse_query( $query );
		$fallback = null;

		foreach ( $rows as $row ) {
			if ( Nexura_Redirects_Helper::is_regex( $row->match_type ) ) {
				continue;
			}
			$parts = explode( '?', $row->old_url, 2 );
			if ( ! isset( $accepted[ $this->fold( $parts[0] ) ] ) ) {
				continue;
			}
			if ( isset( $parts[1] ) && '' !== $parts[1] ) {
				if ( $this->parse_query( $parts[1] ) === $wanted ) {
					return $row;
				}
			} elseif ( null === $fallback ) {
				$fallback = $row;
			}
		}
		return $fallback;
	}

	/**
	 * Bring a URL into a comparable form, honouring the case setting.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	private function fold( $url ) {
		$url = rawurldecode( $url );
		if ( get_option( 'nexura_default_case_insensitive', 1 ) ) {
			$url = function_exists( 'mb_strtolower' ) ? mb_strtolower( $url, 'UTF-8' ) : strtolower( $url );
		}
		return $url;
	}

	/**
	 * Parse a query string into a sorted array, so parameter order does not matter.
	 *
	 * @param string $query Query string.
	 * @return array
	 */
	private function parse_query( $query ) {
		$args = array();
		wp_parse_str( $this->fold_query( $query ), $args );
		ksort( $args );
		return $args;
	}

	/**
	 * Apply the case setting to a query string without decoding it.
	 *
	 * @param string $query Query string.
	 * @return string
	 */
	private function fold_query( $query ) {
		return get_option( 'nexura_default_case_insensitive', 1 ) ? strtolower( $query ) : $query;
	}

	/**
	 * Append a raw query string to a target; parameters the target already has are kept.
	 *
	 * @param string $target Target URL.
	 * @param string $query  Raw query string.
	 * @return string
	 */
	private function append_query( $target, $query ) {
		$fragment = '';
		$position = strpos( $target, '#' );
		if ( false !== $position ) {
			$fragment = substr( $target, $position );
			$target   = substr( $target, 0, $position );
		}

		$existing = array();
		$parts    = explode( '?', $target, 2 );
		if ( isset( $parts[1] ) ) {
			wp_parse_str( $parts[1], $existing );
		}
		foreach ( explode( '&', $query ) as $pair ) {
			$parsed = array();
			wp_parse_str( $pair, $parsed );
			if ( '' === $pair || array_intersect_key( $parsed, $existing ) ) {
				continue;
			}
			$target .= ( false === strpos( $target, '?' ) ? '?' : '&' ) . $pair;
		}
		return $target . $fragment;
	}

	/**
	 * Match the URL against the regular expression rules.
	 *
	 * @param string $request_uri Path and query.
	 * @param array  $paths       Full and home-relative path.
	 * @param string $query       Query string.
	 * @param string $host        Request host.
	 * @return object|null
	 */
	private function match_regex( $request_uri, $paths, $query, $host ) {
		global $wpdb;

		if ( null === $this->regex_rules ) {
			$table_name = $wpdb->prefix . 'nexura_redirects';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$this->regex_rules = (array) $wpdb->get_results( "SELECT * FROM {$table_name} WHERE match_type IN ('url_regex', 'regex') AND status_code > 0 ORDER BY id ASC" );
		}
		if ( ! $this->regex_rules ) {
			return null;
		}

		$suffix    = '' !== $query ? '?' . $query : '';
		$test_urls = array( $request_uri );
		foreach ( $paths as $path ) {
			$test_urls[] = $path . $suffix;
			$test_urls[] = $path;
			$decoded     = rawurldecode( $path );
			if ( Nexura_Redirects_Helper::is_utf8( $decoded ) ) {
				$test_urls[] = $decoded;
			}
			if ( get_option( 'nexura_default_ignore_slash', 1 ) ) {
				$test_urls[] = untrailingslashit( $path );
				$test_urls[] = trailingslashit( $path );
			}
		}
		if ( '' !== $host ) {
			$test_urls[] = ( Nexura_Redirects_Helper::is_https() ? 'https://' : 'http://' ) . $host . $request_uri;
		}
		$test_urls = array_unique( $test_urls );

		foreach ( $this->regex_rules as $rule ) {
			$pattern = Nexura_Redirects_Helper::build_pattern( $rule->old_url );
			foreach ( $test_urls as $url ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Imported patterns may be malformed.
				if ( ! @preg_match( $pattern, $url, $matches ) ) {
					continue;
				}
				$redirect          = clone $rule;
				$redirect->new_url = preg_replace_callback(
					'/\$(\d{1,2})/',
					function ( $m ) use ( $matches ) {
						if ( isset( $matches[ (int) $m[1] ] ) ) {
							return $matches[ (int) $m[1] ];
						}
						// "$10" with a single group means group 1 followed by a zero.
						return isset( $m[1][1], $matches[ (int) $m[1][0] ] ) ? $matches[ (int) $m[1][0] ] . $m[1][1] : '';
					},
					$rule->new_url
				);
				// A captured value must not turn a local target into another host ("//evil.com").
				if ( preg_match( '#^/(?![/\\\\])#', $rule->new_url ) ) {
					$redirect->new_url = '/' . ltrim( $redirect->new_url, '/\\' );
				}
				return $redirect;
			}
		}
		return null;
	}

	/**
	 * Follow internal targets through the rules and report whether redirecting would
	 * go in circles, or lead straight back to the requested URL.
	 *
	 * @param object $redirect    Matched rule.
	 * @param string $request_uri Requested path and query.
	 * @param string $host        Request host.
	 * @return bool
	 */
	private function is_loop( $redirect, $request_uri, $host ) {
		$current   = $this->loop_key( $request_uri );
		$visited   = array( $current => true );
		$home_path = Nexura_Redirects_Helper::home_path();
		$hosts     = array( Nexura_Redirects_Helper::normalize_host( $host ), strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );

		for ( $hop = 0; $hop < self::MAX_HOPS; $hop++ ) {
			$target      = $redirect->new_url;
			$target_host = wp_parse_url( $target, PHP_URL_HOST );
			if ( $target_host && ! in_array( strtolower( $target_host ), $hosts, true ) ) {
				return false;
			}

			$uri = (string) preg_replace( array( '#^(?:https?:)?//[^/?\#]*#i', '/#.*$/' ), '', $target );
			if ( '' === $uri || '/' !== $uri[0] ) {
				$uri = '/' . $uri;
			}
			$key = $this->loop_key( $uri );
			if ( $key === $current ) {
				// A rule pointing at the URL itself ends the chain there.
				return 0 === $hop;
			}
			if ( isset( $visited[ $key ] ) ) {
				return true;
			}
			// A target outside this WordPress install is not handled by these rules.
			if ( '' !== $home_path && 0 !== stripos( $uri . '/', $home_path . '/' ) ) {
				return false;
			}

			$visited[ $key ] = true;
			$current         = $key;
			$redirect        = $this->find_rule( $uri, $host );
			if ( ! $redirect ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Key used to recognise a URL that was already visited. Case is significant here,
	 * so a rule may still redirect "/Page" to "/page".
	 *
	 * @param string $uri Path and query.
	 * @return string
	 */
	private function loop_key( $uri ) {
		$parts = explode( '?', $uri, 2 );
		return rawurldecode( untrailingslashit( $parts[0] ) ) . '?' . ( isset( $parts[1] ) ? $parts[1] : '' );
	}

	/**
	 * Perform the actual HTTP redirect and log it.
	 *
	 * @param object $redirect The redirect database row.
	 */
	private function perform_redirect( $redirect ) {
		global $wpdb;

		$new_url     = $redirect->new_url;
		$status_code = (int) $redirect->status_code;
		if ( ! in_array( $status_code, Nexura_Redirects_Helper::STATUS_CODES, true ) ) {
			$status_code = 301;
		}

		// Update hit count and last accessed time.
		$table_name = $wpdb->prefix . 'nexura_redirects';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->query( $wpdb->prepare( "UPDATE {$table_name} SET hits = hits + 1, last_accessed = %s WHERE id = %d", current_time( 'mysql' ), $redirect->id ) );

		Nexura_Redirects_Logger::log_redirect( $redirect->id );

		// The administrator chose this target, so allow its host.
		$target_host = wp_parse_url( $new_url, PHP_URL_HOST );
		if ( $target_host ) {
			add_filter(
				'allowed_redirect_hosts',
				function ( $hosts ) use ( $target_host ) {
					$hosts   = (array) $hosts;
					$hosts[] = $target_host;
					return $hosts;
				}
			);
		}

		wp_safe_redirect( esc_url_raw( $new_url ), $status_code, 'Nexura Redirects' );
		exit;
	}
}
