<?php
namespace TeachApp;

defined( 'ABSPATH' ) || exit;

/** Admin settings page (English only: TEACH staff language). */
class Admin {

	const SLUG = 'teach-app-api';

	public static function init() {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'settings' ) );
		add_action( 'admin_post_teach_app_revoke_all', array( self::class, 'revoke_all_sessions' ) );
	}

	public static function menu() {
		add_options_page( 'TEACH App API', 'TEACH App API', 'manage_options', self::SLUG, array( self::class, 'render' ) );
	}

	public static function settings() {
		register_setting( 'teach_app_api', 'teach_app_allow_registration', array(
			'type'              => 'string',
			'default'           => 'yes',
			'sanitize_callback' => static function ( $v ) {
				return 'yes' === $v ? 'yes' : 'no';
			},
		) );
	}

	public static function revoke_all_sessions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'teach_app_revoke_all' );
		$users = get_users( array( 'fields' => 'ID', 'meta_key' => Auth::META_REFRESH ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $users as $id ) {
			Auth::revoke_all( (int) $id );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'revoked' => count( $users ) ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	private static function check( $ok, $label, $hint = '' ) {
		printf(
			'<tr><td style="width:30px">%s</td><td><strong>%s</strong>%s</td></tr>',
			$ok ? '<span style="color:#1a7f37">&#10003;</span>' : '<span style="color:#b3261e">&#10007;</span>',
			esc_html( $label ),
			$hint ? '<br><span class="description">' . esc_html( $hint ) . '</span>' : ''
		);
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$endpoint = rest_url( TEACH_APP_API_NAMESPACE . '/' );
		?>
		<div class="wrap">
			<h1>TEACH App API</h1>
			<?php if ( isset( $_GET['revoked'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p><?php echo esc_html( sprintf( 'All app sessions were revoked (%d users).', (int) $_GET['revoked'] ) ); // phpcs:ignore ?></p></div>
			<?php endif; ?>

			<h2>Status</h2>
			<table class="widefat striped" style="max-width:720px"><tbody>
			<?php
			self::check( true, 'Plugin version ' . TEACH_APP_API_VERSION, 'API base: ' . $endpoint );
			self::check( function_exists( 'learn_press_get_course' ), 'LearnPress is active', 'Required for courses, curriculum and enrollment.' );
			self::check( defined( 'ICL_SITEPRESS_VERSION' ), 'WPML is active', 'Optional: used to translate category names.' );
			self::check( 'wp-config.php' === Auth::secret_source(), 'JWT secret stored in wp-config.php', 'Currently stored in: ' . Auth::secret_source() . '. Recommended: add define( \'TEACH_APP_JWT_SECRET\', \'<64+ random characters>\' ); to wp-config.php.' );
			self::check( (bool) Access::moderator_role_slugs(), 'Course Moderator role detected', 'Moderators only see the courses you grant them (course edit screen > App access: moderators).' );
			self::check( is_ssl(), 'Site is served over HTTPS' );
			?>
			</tbody></table>

			<h2>Settings</h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'teach_app_api' ); ?>
				<table class="form-table"><tr>
					<th scope="row">Account creation from the app</th>
					<td><input type="hidden" name="teach_app_allow_registration" value="no"><label><input type="checkbox" name="teach_app_allow_registration" value="yes" <?php checked( get_option( 'teach_app_allow_registration', 'yes' ), 'yes' ); ?>> Allow people to create an account in the app</label>
					<p class="description">New accounts get the site default role. Sign-up is rate limited (5 per hour per IP).</p></td>
				</tr></table>
				<?php submit_button(); ?>
			</form>

			<h2>Security</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="teach_app_revoke_all">
				<?php wp_nonce_field( 'teach_app_revoke_all' ); ?>
				<p>Signs every user out of the mobile app (access tokens stop working, refresh tokens are deleted).</p>
				<?php submit_button( 'Revoke all app sessions', 'delete', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
