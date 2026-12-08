<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/**
 * Admin-only export of the site's *structure* (plugins, roles, LearnPress settings, meta keys) so the app can mirror
 * it. No passwords, tokens, API keys or personal data: option values whose name looks sensitive are dropped, and
 * only meta KEYS (plus _lp_* settings) are listed.
 */
class Diagnostics {

	public static function init() {
		add_action( 'admin_post_teach_app_diagnostics', array( self::class, 'download' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
	}

	public static function menu() {
		add_submenu_page( 'teach-app-announce', 'Diagnostics', 'Diagnostics', 'manage_options', 'teach-app-diagnostics', array( self::class, 'render' ) );
	}

	public static function render() {
		echo '<div class="wrap"><h1>TEACH app: diagnostics</h1><p>Downloads a JSON file describing how the site is configured (active plugins, roles, LearnPress settings, field names). It contains no passwords, keys or personal data. Send the file to whoever maintains the app.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="teach_app_diagnostics">';
		wp_nonce_field( 'teach_app_diagnostics' );
		echo '<p><button class="button button-primary">Download diagnostics</button></p></form></div>';
	}

	private static function sensitive( $name ) {
		return (bool) preg_match( '/key|secret|token|password|passwd|salt|api|client_id|auth|license|nonce|paypal|stripe|smtp/i', $name );
	}

	private static function sample_meta( $post_type ) {
		$ids = get_posts( array( 'post_type' => $post_type, 'post_status' => 'any', 'numberposts' => 3, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC' ) );
		$out = array();
		foreach ( $ids as $id ) {
			$row = array( 'status' => get_post_status( $id ), 'keys' => array() );
			foreach ( (array) get_post_meta( $id ) as $k => $v ) {
				if ( self::sensitive( $k ) ) {
					continue;
				}
				// Values only for plugin settings; other keys are listed by name.
				$row['keys'][ $k ] = ( 0 === strpos( $k, '_lp_' ) || 0 === strpos( $k, '_teach' ) ) ? mb_substr( (string) maybe_serialize( $v[0] ?? '' ), 0, 160 ) : '(present)';
			}
			$out[ $id ] = $row;
		}
		return $out;
	}

	public static function download() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'teach_app_diagnostics' ) ) {
			wp_die( 'Not allowed.' );
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $p ) {
			$d         = get_plugin_data( WP_PLUGIN_DIR . '/' . $p, false, false );
			$plugins[] = array( 'file' => $p, 'name' => $d['Name'] ?? $p, 'version' => $d['Version'] ?? '' );
		}
		$roles = array();
		foreach ( wp_roles()->roles as $slug => $r ) {
			$caps = array_keys( array_filter( $r['capabilities'] ) );
			$roles[ $slug ] = array(
				'name'  => $r['name'],
				'users' => (int) ( count_users()['avail_roles'][ $slug ] ?? 0 ),
				'caps'  => array_values( array_filter( $caps, static function ( $c ) {
					return preg_match( '/lp_|learn|course|lesson|quiz|assign|moderat|manage_options|edit_others|read|buddy|bp_|woocommerce|tribe/i', $c );
				} ) ),
			);
		}
		$lp_options = array();
		foreach ( (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'learn_press%' OR option_name LIKE 'learnpress%' OR option_name LIKE 'lp_%' OR option_name LIKE '_lp_%'" ) as $name ) { // phpcs:ignore WordPress.DB
			if ( self::sensitive( $name ) ) {
				continue;
			}
			$v                    = get_option( $name );
			$lp_options[ $name ] = is_scalar( $v ) ? mb_substr( (string) $v, 0, 200 ) : ( is_array( $v ) ? '(array of ' . count( $v ) . ')' : '(object)' );
		}
		$user_meta_keys = (array) $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key NOT LIKE 'session_tokens' AND meta_key NOT LIKE '%capabilities%' LIMIT 400" ); // phpcs:ignore WordPress.DB
		$types          = array();
		foreach ( array( 'lp_course', 'lp_lesson', 'lp_quiz', 'lp_question', 'lp_assignment', 'teach_resource', 'tribe_events', 'product', 'qsm_quiz' ) as $t ) {
			$counts        = (array) wp_count_posts( $t );
			$types[ $t ] = array_filter( array_map( 'intval', $counts ) );
		}
		$data = array(
			'generated'     => gmdate( 'c' ),
			'wp_version'    => get_bloginfo( 'version' ),
			'php'           => PHP_VERSION,
			'plugins'       => $plugins,
			'roles'         => $roles,
			'post_counts'   => $types,
			'learnpress'    => $lp_options,
			'user_meta_keys' => array_values( array_filter( $user_meta_keys, static function ( $k ) {
				return ! self::sensitive( $k );
			} ) ),
			'sample_meta'   => array(
				'lp_course' => self::sample_meta( 'lp_course' ),
				'lp_lesson' => self::sample_meta( 'lp_lesson' ),
				'lp_quiz'   => self::sample_meta( 'lp_quiz' ),
				'teach_resource' => self::sample_meta( 'teach_resource' ),
			),
			'tables'        => array_values( array_filter( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ), static function ( $t ) { // phpcs:ignore WordPress.DB
				return (bool) preg_match( '/learnpress|lp_|qsm|mlw|bm_|bp_|better|tribe|approve|user_status|wc_|woocommerce_order/i', $t );
			} ) ),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="teach-diagnostics.json"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
}
