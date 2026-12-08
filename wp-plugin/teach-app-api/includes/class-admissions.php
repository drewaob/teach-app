<?php
/**
 * Admissions: application form (mirrors the site's registration form), documents
 * and administrator approval. Accounts stay "pending" until an admin approves.
 *
 * Accounts without the status meta (every existing user) count as approved.
 */

namespace TeachApp;

defined( 'ABSPATH' ) || defined( 'TEACH_APP_TESTING' ) || exit;

class Admissions {
	const META_STATUS = 'teach_app_status';      // pending | approved | rejected
	const META_APP    = 'teach_app_application';
	const MAX_FILE    = 5242880;                 // 5 MB per document.

	const GENDERS    = array( 'Male', 'Female', 'Prefer not to say' );
	const EMPLOYMENT = array( 'Employed', 'Undergraduate  Student', 'Postgraduate  Student', 'Unemployed', 'Retired', 'Self-Employed' );

	public static function init() {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_filter( 'wp_authenticate_user', array( self::class, 'gate_login' ), 20, 2 );
	}

	public static function init_admin() {
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 ); // After the parent menu exists.
		add_action( 'admin_post_teach_app_decide', array( self::class, 'handle_decision' ) );
		add_action( 'admin_post_teach_app_file', array( self::class, 'handle_file' ) );
	}

	public static function routes() {
		register_rest_route( TEACH_APP_API_NAMESPACE, '/auth/apply', array(
			'methods'             => 'POST',
			'callback'            => array( self::class, 'apply' ),
			'permission_callback' => '__return_true',
		) );
	}

	/* ---------- pure helpers (unit tested) ---------- */

	/** Returns 'pdf' | 'jpg' | 'png' from the file's magic bytes, else null. */
	public static function sniff( $bytes ) {
		if ( 0 === strncmp( $bytes, '%PDF-', 5 ) ) {
			return 'pdf';
		}
		if ( 0 === strncmp( $bytes, "\xFF\xD8\xFF", 3 ) ) {
			return 'jpg';
		}
		if ( 0 === strncmp( $bytes, "\x89PNG\r\n\x1a\n", 8 ) ) {
			return 'png';
		}
		return null;
	}

	/** @return array<string,string> field => error code. Empty when valid. */
	public static function validate( array $in ) {
		$e   = array();
		$str = static function ( $k ) use ( $in ) {
			return isset( $in[ $k ] ) && is_string( $in[ $k ] ) ? trim( $in[ $k ] ) : '';
		};
		foreach ( array( 'username', 'first_name', 'last_name', 'address', 'city', 'phone' ) as $k ) {
			if ( '' === $str( $k ) || strlen( $str( $k ) ) > 200 ) {
				$e[ $k ] = 'required';
			}
		}
		if ( ! preg_match( '/^[A-Za-z0-9._-]{3,60}$/', $str( 'username' ) ) ) {
			$e['username'] = 'invalid';
		}
		if ( ! preg_match( '/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $str( 'email' ) ) ) {
			$e['email'] = 'invalid';
		}
		$pw = isset( $in['password'] ) && is_string( $in['password'] ) ? $in['password'] : '';
		if ( strlen( $pw ) < 10 ) {
			$e['password'] = 'weak';
		} elseif ( ! isset( $in['password2'] ) || $in['password2'] !== $pw ) {
			$e['password2'] = 'mismatch';
		}
		if ( ! in_array( $str( 'gender' ), self::GENDERS, true ) ) {
			$e['gender'] = 'required';
		}
		if ( ! in_array( $str( 'employment' ), self::EMPLOYMENT, true ) ) {
			$e['employment'] = 'required';
		}
		if ( ! preg_match( '/^[A-Z]{2}$/', $str( 'country' ) ) ) {
			$e['country'] = 'required';
		}
		$dob = $str( 'dob' );
		$ok  = preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $dob, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		if ( ! $ok || $dob > gmdate( 'Y-m-d', time() - 13 * YEAR_IN_SECONDS ) || $dob < '1900-01-01' ) {
			$e['dob'] = 'invalid';
		}
		if ( empty( $in['terms'] ) ) {
			$e['terms'] = 'required';
		}
		return $e;
	}

	/** Decodes an uploaded document ({name,data}); returns [bytes, ext] or an error code string. */
	public static function decode_file( $file ) {
		if ( ! is_array( $file ) || empty( $file['data'] ) || ! is_string( $file['data'] ) ) {
			return 'required';
		}
		if ( strlen( $file['data'] ) > (int) ( self::MAX_FILE * 1.4 ) ) {
			return 'too_large';
		}
		$bytes = base64_decode( $file['data'], true );
		if ( false === $bytes || '' === $bytes || strlen( $bytes ) > self::MAX_FILE ) {
			return 'too_large';
		}
		$ext = self::sniff( $bytes );
		return $ext ? array( $bytes, $ext ) : 'bad_type';
	}

	public static function status_of( $user_id ) {
		$s = get_user_meta( $user_id, self::META_STATUS, true );
		return in_array( $s, array( 'pending', 'rejected' ), true ) ? $s : 'approved';
	}

	/* ---------- REST ---------- */

	public static function apply( \WP_REST_Request $request ) {
		if ( 'yes' !== get_option( 'teach_app_allow_registration', 'yes' ) ) {
			return new \WP_Error( 'registration_disabled', 'Registration is disabled.', array( 'status' => 403 ) );
		}
		$ip = Rate_Limiter::client_ip();
		if ( Rate_Limiter::is_blocked( 'apply_ip', $ip, 5 ) ) {
			return new \WP_Error( 'too_many_requests', 'Too many attempts.', array( 'status' => 429 ) );
		}
		Rate_Limiter::hit( 'apply_ip', $ip, HOUR_IN_SECONDS );

		$in = (array) $request->get_json_params();
		$in = $in ? $in : (array) $request->get_params();
		$er = self::validate( $in );
		$id = self::decode_file( isset( $in['id_file'] ) ? $in['id_file'] : null );
		$dg = self::decode_file( isset( $in['degree_file'] ) ? $in['degree_file'] : null );
		if ( is_string( $id ) ) {
			$er['id_file'] = $id;
		}
		if ( is_string( $dg ) ) {
			$er['degree_file'] = $dg;
		}
		if ( $er ) {
			return new \WP_Error( 'invalid_data', 'Invalid data.', array( 'status' => 400, 'fields' => $er ) );
		}
		$email = sanitize_email( $in['email'] );
		$login = sanitize_user( $in['username'], true );
		if ( email_exists( $email ) ) {
			return new \WP_Error( 'email_exists', 'Email already registered.', array( 'status' => 409 ) );
		}
		if ( '' === $login || username_exists( $login ) ) {
			return new \WP_Error( 'username_exists', 'Username already taken.', array( 'status' => 409 ) );
		}
		$first = sanitize_text_field( $in['first_name'] );
		$last  = sanitize_text_field( $in['last_name'] );
		$uid   = wp_insert_user( array(
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => (string) $in['password'],
			'first_name'   => $first,
			'last_name'    => $last,
			'display_name' => trim( $first . ' ' . $last ),
			'role'         => 'subscriber',
		) );
		if ( is_wp_error( $uid ) ) {
			return new \WP_Error( 'registration_failed', 'Could not create the account.', array( 'status' => 400 ) );
		}
		$files = array();
		foreach ( array( 'id' => $id, 'degree' => $dg ) as $key => $f ) {
			$name = self::store( $f[0], $f[1] );
			if ( ! $name ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $uid );
				return new \WP_Error( 'upload_failed', 'Could not store the documents.', array( 'status' => 500 ) );
			}
			$files[ $key ] = $name;
		}
		update_user_meta( $uid, self::META_STATUS, 'pending' );
		update_user_meta( $uid, self::META_APP, array(
			'gender'     => sanitize_text_field( $in['gender'] ),
			'dob'        => sanitize_text_field( $in['dob'] ),
			'address'    => sanitize_text_field( $in['address'] ),
			'city'       => sanitize_text_field( $in['city'] ),
			'country'    => sanitize_text_field( $in['country'] ),
			'phone'      => sanitize_text_field( $in['phone'] ),
			'employment' => sanitize_text_field( $in['employment'] ),
			'files'      => $files,
			'submitted'  => time(),
		) );
		wp_mail(
			get_option( 'admin_email' ),
			'[TEACH] New application: ' . $login,
			"A new student application is waiting for approval.\n\n" . admin_url( 'admin.php?page=teach-app-applications' )
		);
		return rest_ensure_response( array( 'status' => 'pending' ) );
	}

	/** Blocks pending / rejected accounts (web and API) once the password is right. */
	public static function gate_login( $user, $password ) {
		if ( ! ( $user instanceof \WP_User ) ) {
			return $user;
		}
		$status = self::status_of( $user->ID );
		if ( 'approved' === $status || ! wp_check_password( (string) $password, $user->user_pass, $user->ID ) ) {
			return $user;
		}
		return new \WP_Error(
			'pending' === $status ? 'teach_pending' : 'teach_rejected',
			'pending' === $status ? 'Your application is awaiting approval by the administration.' : 'Your application was not approved.'
		);
	}

	/* ---------- storage ---------- */

	private static function dir() {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'teach-admissions';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $dir . '/index.html', '' );
		}
		return $dir;
	}

	private static function store( $bytes, $ext ) {
		$name = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		return false !== file_put_contents( self::dir() . '/' . $name, $bytes ) ? $name : false;
	}

	/* ---------- wp-admin ---------- */

	public static function menu() {
		add_submenu_page( 'teach-app-announce', 'Applications', 'Applications', 'manage_options', 'teach-app-applications', array( self::class, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$filter = isset( $_GET['status'] ) && in_array( $_GET['status'], array( 'pending', 'rejected', 'approved' ), true ) ? $_GET['status'] : 'pending'; // phpcs:ignore WordPress.Security.NonceVerification
		$users  = get_users( array( 'meta_key' => self::META_STATUS, 'meta_value' => $filter, 'number' => 100, 'orderby' => 'ID', 'order' => 'DESC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		echo '<div class="wrap"><h1>Applications</h1><p>';
		foreach ( array( 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected' ) as $k => $label ) {
			printf( '<a class="button%s" href="%s">%s</a> ', $k === $filter ? ' button-primary' : '', esc_url( admin_url( 'admin.php?page=teach-app-applications&status=' . $k ) ), esc_html( $label ) );
		}
		echo '</p>';
		if ( ! $users ) {
			echo '<p>No applications.</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Applicant</th><th>Details</th><th>Documents</th><th>Decision</th></tr></thead><tbody>';
		foreach ( $users as $u ) {
			$a = (array) get_user_meta( $u->ID, self::META_APP, true );
			echo '<tr><td><strong>' . esc_html( $u->display_name ) . '</strong><br>' . esc_html( $u->user_login ) . '<br>' . esc_html( $u->user_email ) . '</td><td>';
			foreach ( array( 'gender' => 'Gender', 'dob' => 'Born', 'employment' => 'Status', 'phone' => 'Phone', 'address' => 'Address', 'city' => 'City', 'country' => 'Country' ) as $k => $label ) {
				if ( ! empty( $a[ $k ] ) ) {
					echo esc_html( $label ) . ': ' . esc_html( $a[ $k ] ) . '<br>';
				}
			}
			echo '</td><td>';
			foreach ( array( 'id' => 'ID document', 'degree' => 'Last degree' ) as $k => $label ) {
				if ( ! empty( $a['files'][ $k ] ) ) {
					$url = wp_nonce_url( admin_url( 'admin-post.php?action=teach_app_file&user=' . $u->ID . '&doc=' . $k ), 'teach_app_file_' . $u->ID );
					echo '<a target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a><br>';
				}
			}
			echo '</td><td>';
			foreach ( array( 'approved' => 'Approve', 'rejected' => 'Reject' ) as $d => $label ) {
				if ( $d === $filter ) {
					continue;
				}
				$url = wp_nonce_url( admin_url( 'admin-post.php?action=teach_app_decide&user=' . $u->ID . '&decision=' . $d ), 'teach_app_decide_' . $u->ID );
				printf( '<a class="button%s" href="%s">%s</a> ', 'approved' === $d ? ' button-primary' : '', esc_url( $url ), esc_html( $label ) );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function handle_decision() {
		$uid = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		$dec = isset( $_GET['decision'] ) ? sanitize_key( $_GET['decision'] ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'teach_app_decide_' . $uid ) || ! in_array( $dec, array( 'approved', 'rejected' ), true ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$u = get_userdata( $uid );
		if ( $u && '' !== (string) get_user_meta( $uid, self::META_STATUS, true ) ) {
			update_user_meta( $uid, self::META_STATUS, $dec );
			$ok = 'approved' === $dec;
			wp_mail(
				$u->user_email,
				$ok ? 'Your TEACH application was approved' : 'Your TEACH application',
				$ok ? "Good news: your application was approved. You can now sign in to the TEACH app and website.\n" : "We are sorry, your application was not approved. Please contact the administration for details.\n"
			);
		}
		wp_safe_redirect( admin_url( 'admin.php?page=teach-app-applications' ) );
		exit;
	}

	public static function handle_file() {
		$uid = isset( $_GET['user'] ) ? absint( $_GET['user'] ) : 0;
		$doc = isset( $_GET['doc'] ) ? sanitize_key( $_GET['doc'] ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'teach_app_file_' . $uid ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$a    = (array) get_user_meta( $uid, self::META_APP, true );
		$name = isset( $a['files'][ $doc ] ) ? basename( (string) $a['files'][ $doc ] ) : '';
		$path = self::dir() . '/' . $name;
		if ( '' === $name || ! is_file( $path ) ) {
			wp_die( 'File not found.', 404 );
		}
		$types = array( 'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png' );
		$ext   = pathinfo( $name, PATHINFO_EXTENSION );
		header( 'Content-Type: ' . ( isset( $types[ $ext ] ) ? $types[ $ext ] : 'application/octet-stream' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: inline; filename="' . $doc . '.' . $ext . '"' );
		readfile( $path );
		exit;
	}
}
