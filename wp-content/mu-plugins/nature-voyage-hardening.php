<?php
/**
 * Plugin Name: Nature Voyage Hardening
 * Description: Closes account-creation, username-discovery and XML-RPC holes. Loads automatically and survives theme/plugin updates.
 * Version: 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/* The Tevily theme's registration endpoint ignores the "Anyone can register" setting. */
function nvh_block_registration() {
	if ( ! get_option( 'users_can_register' ) ) {
		wp_send_json( array( 'message' => '<div class="alert alert-warning">Registration is disabled.</div>' ), 403 );
	}
}
add_action( 'wp_ajax_nopriv_register_user_frontend', 'nvh_block_registration', 0 );
add_action( 'wp_ajax_register_user_frontend', 'nvh_block_registration', 0 );

/* Replace the theme's lost-password handler, which reveals whether an account exists. */
function nvh_lost_password() {
	check_ajax_referer( 'tevily-ajax-security-nonce', 'security' );
	$login = isset( $_POST['user_login'] ) && is_string( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
	// Only real accounts go further, so other plugins can't answer differently for unknown names.
	$user = is_email( $login ) ? get_user_by( 'email', $login ) : get_user_by( 'login', $login );
	if ( $user ) {
		retrieve_password( $user->user_login );
	}
	wp_send_json( array( 'message' => '<div class="alert alert-success">If that account exists, a reset link has been sent.</div>' ) );
}
add_action( 'wp_ajax_nopriv_tevily_lost_password', 'nvh_lost_password', 0 );
add_action( 'wp_ajax_tevily_lost_password', 'nvh_lost_password', 0 );

/* Same for the standard wp-login.php lost-password form. */
add_action(
	'lostpassword_post',
	function ( $errors, $user_data = false ) {
		global $pagenow;
		if ( ! $user_data && 'wp-login.php' === $pagenow && ! empty( $_POST['user_login'] ) ) {
			wp_safe_redirect( wp_login_url() . '?checkemail=confirm' );
			exit;
		}
	},
	10,
	2
);

/* Identical message for a wrong username and a wrong password. */
add_filter(
	'authenticate',
	function ( $user ) {
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new WP_Error( 'incorrect_password', 'Incorrect username or password.' );
		}
		return $user;
	},
	9999
);

/* XML-RPC, pingbacks and application passwords. */
add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', '__return_empty_array' );
add_filter( 'wp_is_application_passwords_available', '__return_false' );
add_filter( 'pings_open', '__return_false', 9999 );
remove_action( 'wp_head', 'rsd_link' );

/* Username discovery: REST user routes and ?author=N. */
add_filter(
	'rest_pre_dispatch',
	function ( $result, $server, $request ) {
		if ( preg_match( '#^/wp/v2/users(/|$)#i', $request->get_route() ) && ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'rest_forbidden', 'Not allowed.', array( 'status' => rest_authorization_required_code() ) );
		}
		return $result;
	},
	10,
	3
);
add_action(
	'template_redirect',
	function () {
		if ( isset( $_GET['author'] ) && ! is_user_logged_in() ) {
			wp_safe_redirect( home_url( '/' ), 302 );
			exit;
		}
	},
	0
);

/* Version tags. */
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

/* Browser security headers. */
add_filter(
	'wp_headers',
	function ( $headers ) {
		unset( $headers['X-Pingback'] );
		$headers['X-Content-Type-Options'] = 'nosniff';
		$headers['X-Frame-Options']        = 'SAMEORIGIN';
		$headers['Referrer-Policy']        = 'strict-origin-when-cross-origin';
		return $headers;
	}
);
