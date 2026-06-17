<?php
/**
 * Plugin Name: CDI Designer Application
 * Plugin URI: https://www.cdi25.com
 * Description: Wholesale/Designer account application system for Creative Displays & Designs, Inc.
 * Version: 2.0.0
 * Author: CDI Creative Displays & Designs
 * Text Domain: cdi-designer-application
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Constants
define( 'CDI_DA_VERSION', '2.0.0' );
define( 'CDI_DA_PATH', plugin_dir_path( __FILE__ ) );
define( 'CDI_DA_URL', plugin_dir_url( __FILE__ ) );
define( 'CDI_DA_PLUGIN_FILE', __FILE__ );
define( 'CDI_DA_ADMIN_EMAIL', 'marketingadsclique@gmail.com' );
define( 'CDI_DA_DASHBOARD_URL', 'https://www.cdi25.com/user-dashboard/' );

// Includes
require_once CDI_DA_PATH . 'includes/class-cdi-database.php';
require_once CDI_DA_PATH . 'includes/class-cdi-email.php';
require_once CDI_DA_PATH . 'includes/class-cdi-pdf.php';
require_once CDI_DA_PATH . 'includes/class-cdi-access.php';
require_once CDI_DA_PATH . 'includes/class-cdi-form.php';
require_once CDI_DA_PATH . 'includes/class-cdi-admin.php';

// Activation
register_activation_hook( __FILE__, 'cdi_da_activate' );
function cdi_da_activate() {
    CDI_Database::create_tables();
    CDI_Access::register_role();
    flush_rewrite_rules();
}

// Deactivation
register_deactivation_hook( __FILE__, 'cdi_da_deactivate' );
function cdi_da_deactivate() {
    flush_rewrite_rules();
}

// Uninstall — registered separately for safety
// register_uninstall_hook( __FILE__, 'cdi_da_uninstall' );

/**
 * Main plugin init
 */
function cdi_da_init() {
    // Frontend form shortcode
    $form = new CDI_Form();
    add_shortcode( 'cdi_designer_application', array( $form, 'render_shortcode' ) );

    // Access / pricing shortcodes
    $access = new CDI_Access();
    add_shortcode( 'cdi_wholesale_price', array( $access, 'wholesale_price_shortcode' ) );
    add_shortcode( 'cdi_members_only', array( $access, 'members_only_shortcode' ) );

    // Role protection
    add_action( 'admin_init', array( $access, 'prevent_admin_access' ) );
    add_filter( 'show_admin_bar', array( $access, 'hide_admin_bar' ) );
    add_filter( 'login_redirect', array( $access, 'redirect_after_login' ), 10, 3 );

    // Token-based approve/reject from email links
    cdi_da_handle_token_action();
}
add_action( 'init', 'cdi_da_init' );

/**
 * Handle one-click approve/reject links from admin emails
 */
function cdi_da_handle_token_action() {
    if ( ! isset( $_GET['cdi_action'] ) || ! isset( $_GET['token'] ) ) {
        return;
    }

    $action = sanitize_text_field( $_GET['cdi_action'] );
    $token  = sanitize_text_field( $_GET['token'] );

    if ( ! in_array( $action, array( 'approve', 'reject' ), true ) ) {
        return;
    }

    $db  = new CDI_Database();
    $app = $db->get_application_by_token( $token, $action === 'approve' ? 'approval' : 'rejection' );

    if ( ! $app ) {
        // Invalid token — redirect to admin with error if logged in, else show message
        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            wp_redirect( add_query_arg( array( 'page' => 'cdi-applications', 'cdi_msg' => 'invalid_token' ), admin_url( 'admin.php' ) ) );
            exit;
        }
        wp_die( esc_html__( 'This link is invalid or has expired.', 'cdi-designer-application' ), esc_html__( 'Invalid Link', 'cdi-designer-application' ), array( 'response' => 400 ) );
    }

    // Check expiry
    $expires_field = $action === 'approve' ? 'approval_token_expires' : 'rejection_token_expires';
    $used_field    = $action === 'approve' ? 'approval_token_used' : 'rejection_token_used';

    if ( $app->$used_field ) {
        wp_die( esc_html__( 'This link has already been used.', 'cdi-designer-application' ), esc_html__( 'Link Already Used', 'cdi-designer-application' ), array( 'response' => 400 ) );
    }

    if ( strtotime( $app->$expires_field ) < time() ) {
        wp_die( esc_html__( 'This link has expired. Please log into the admin dashboard to take action.', 'cdi-designer-application' ), esc_html__( 'Link Expired', 'cdi-designer-application' ), array( 'response' => 400 ) );
    }

    if ( $action === 'approve' ) {
        $result = cdi_da_process_approval( $app, '', 'email_link' );
    } else {
        $result = cdi_da_process_rejection( $app, '', 'email_link' );
    }

    if ( is_wp_error( $result ) ) {
        wp_die( esc_html( $result->get_error_message() ), esc_html__( 'Error', 'cdi-designer-application' ), array( 'response' => 500 ) );
    }

    if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
        wp_redirect( add_query_arg( array( 'page' => 'cdi-applications', 'action' => 'view', 'id' => $app->id, 'cdi_msg' => $action . '_success' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    // Not logged in — show simple confirmation page
    $label = $action === 'approve' ? 'approved' : 'rejected';
    wp_die(
        '<div style="font-family:Arial,sans-serif;max-width:500px;margin:80px auto;text-align:center;">'
        . '<h2 style="color:#4b5b71;">Application ' . ucfirst( esc_html( $label ) ) . '</h2>'
        . '<p>Application <strong>' . esc_html( $app->app_number ) . '</strong> has been ' . esc_html( $label ) . '.</p>'
        . '<p><a href="' . esc_url( admin_url( 'admin.php?page=cdi-applications' ) ) . '" style="color:#4b5b71;">View in Dashboard</a></p>'
        . '</div>',
        'Application ' . ucfirst( $label ),
        array( 'response' => 200 )
    );
}

/**
 * Process approval (shared between token link and AJAX)
 */
function cdi_da_process_approval( $app, $notes = '', $performed_by = '' ) {
    $db    = new CDI_Database();
    $email = new CDI_Email();

    if ( empty( $performed_by ) ) {
        $user        = wp_get_current_user();
        $performed_by = $user->ID ? $user->user_login : 'system';
    }

    // Mark token used
    $db->update_application( $app->id, array(
        'approval_token_used' => 1,
        'status'              => 'approved',
        'approval_notes'      => sanitize_textarea_field( $notes ),
        'approved_at'         => current_time( 'mysql' ),
    ) );

    // Create WP user
    $username = cdi_da_generate_username( $app->email, $app->contact_name );
    $password = wp_generate_password( 14, true, true );

    $user_id = wp_insert_user( array(
        'user_login'   => $username,
        'user_email'   => $app->email,
        'user_pass'    => $password,
        'display_name' => $app->contact_name,
        'role'         => 'cdi_designer',
    ) );

    if ( is_wp_error( $user_id ) ) {
        // If user already exists (email conflict), get existing user
        $existing = get_user_by( 'email', $app->email );
        if ( $existing ) {
            $user_id = $existing->ID;
            $existing->set_role( 'cdi_designer' );
            $password = ''; // Cannot resend password for existing user
        } else {
            return $user_id;
        }
    }

    // User meta
    update_user_meta( $user_id, 'cdi_customer_id', $app->app_number );
    update_user_meta( $user_id, 'cdi_company_name', $app->company_name );
    update_user_meta( $user_id, 'cdi_approved', 1 );
    update_user_meta( $user_id, 'cdi_approved_at', current_time( 'mysql' ) );

    // Update application with user ID
    $db->update_application( $app->id, array(
        'wordpress_user_id' => $user_id,
        'customer_id'       => $app->app_number,
    ) );

    // Reload app
    $app = $db->get_application( $app->id );

    // Send emails
    $email->send_approval_email( $app, $username, $password );

    // Audit log
    $db->add_audit_log( $app->id, 'approved', $performed_by, $notes );

    return true;
}

/**
 * Process rejection
 */
function cdi_da_process_rejection( $app, $notes = '', $performed_by = '' ) {
    $db    = new CDI_Database();
    $email = new CDI_Email();

    if ( empty( $performed_by ) ) {
        $user        = wp_get_current_user();
        $performed_by = $user->ID ? $user->user_login : 'system';
    }

    $db->update_application( $app->id, array(
        'rejection_token_used' => 1,
        'status'               => 'rejected',
        'approval_notes'       => sanitize_textarea_field( $notes ),
    ) );

    $app = $db->get_application( $app->id );
    $email->send_rejection_email( $app );

    $db->add_audit_log( $app->id, 'rejected', $performed_by, $notes );

    return true;
}

/**
 * Generate unique WP username
 */
function cdi_da_generate_username( $email, $contact_name = '' ) {
    // Try email prefix first
    $base = strtolower( sanitize_user( strstr( $email, '@', true ) ) );
    if ( strlen( $base ) < 3 ) {
        // Fall back to name-based
        $base = strtolower( sanitize_user( str_replace( ' ', '.', $contact_name ) ) );
    }
    $base     = preg_replace( '/[^a-z0-9._-]/', '', $base );
    $username = $base;
    $i        = 1;
    while ( username_exists( $username ) ) {
        $username = $base . $i;
        $i++;
    }
    return $username;
}

/**
 * Admin init — load admin class
 */
function cdi_da_admin_init() {
    if ( is_admin() ) {
        $admin = new CDI_Admin();
        $admin->init();
    }
}
add_action( 'plugins_loaded', 'cdi_da_admin_init' );

/**
 * AJAX: Submit application
 */
add_action( 'wp_ajax_cdi_submit_application', 'cdi_da_ajax_submit' );
add_action( 'wp_ajax_nopriv_cdi_submit_application', 'cdi_da_ajax_submit' );
function cdi_da_ajax_submit() {
    $form = new CDI_Form();
    $form->handle_ajax_submission();
}

/**
 * AJAX: Admin approve
 */
add_action( 'wp_ajax_cdi_approve_application', 'cdi_da_ajax_approve' );
function cdi_da_ajax_approve() {
    check_ajax_referer( 'cdi_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    $id    = intval( $_POST['app_id'] ?? 0 );
    $notes = sanitize_textarea_field( $_POST['notes'] ?? '' );
    $db    = new CDI_Database();
    $app   = $db->get_application( $id );
    if ( ! $app ) {
        wp_send_json_error( array( 'message' => 'Application not found' ) );
    }
    $result = cdi_da_process_approval( $app, $notes );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }
    wp_send_json_success( array( 'message' => 'Application approved successfully.' ) );
}

/**
 * AJAX: Admin reject
 */
add_action( 'wp_ajax_cdi_reject_application', 'cdi_da_ajax_reject' );
function cdi_da_ajax_reject() {
    check_ajax_referer( 'cdi_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    $id    = intval( $_POST['app_id'] ?? 0 );
    $notes = sanitize_textarea_field( $_POST['notes'] ?? '' );
    $db    = new CDI_Database();
    $app   = $db->get_application( $id );
    if ( ! $app ) {
        wp_send_json_error( array( 'message' => 'Application not found' ) );
    }
    $result = cdi_da_process_rejection( $app, $notes );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }
    wp_send_json_success( array( 'message' => 'Application rejected.' ) );
}

/**
 * AJAX: Resend confirmation
 */
add_action( 'wp_ajax_cdi_resend_confirmation', 'cdi_da_ajax_resend_confirmation' );
function cdi_da_ajax_resend_confirmation() {
    check_ajax_referer( 'cdi_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    $id  = intval( $_POST['app_id'] ?? 0 );
    $db  = new CDI_Database();
    $app = $db->get_application( $id );
    if ( ! $app ) {
        wp_send_json_error( array( 'message' => 'Application not found' ) );
    }
    $email = new CDI_Email();
    $email->send_applicant_confirmation( $app );
    wp_send_json_success( array( 'message' => 'Confirmation email resent.' ) );
}

/**
 * AJAX: Resend admin notification
 */
add_action( 'wp_ajax_cdi_resend_admin_notification', 'cdi_da_ajax_resend_admin' );
function cdi_da_ajax_resend_admin_notification() {
    check_ajax_referer( 'cdi_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    $id  = intval( $_POST['app_id'] ?? 0 );
    $db  = new CDI_Database();
    $app = $db->get_application( $id );
    if ( ! $app ) {
        wp_send_json_error( array( 'message' => 'Application not found' ) );
    }
    $email = new CDI_Email();
    $email->send_admin_notification( $app );
    wp_send_json_success( array( 'message' => 'Admin notification resent.' ) );
}

/**
 * AJAX: Update status
 */
add_action( 'wp_ajax_cdi_update_status', 'cdi_da_ajax_update_status' );
function cdi_da_ajax_update_status() {
    check_ajax_referer( 'cdi_admin_nonce', 'nonce' );
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'Unauthorized' ) );
    }
    $id     = intval( $_POST['app_id'] ?? 0 );
    $status = sanitize_text_field( $_POST['status'] ?? '' );
    if ( ! in_array( $status, array( 'pending', 'under_review', 'approved', 'rejected' ), true ) ) {
        wp_send_json_error( array( 'message' => 'Invalid status' ) );
    }
    $db = new CDI_Database();
    $db->update_application( $id, array( 'status' => $status ) );
    $user = wp_get_current_user();
    $db->add_audit_log( $id, 'status_changed_to_' . $status, $user->user_login, '' );
    wp_send_json_success( array( 'message' => 'Status updated.' ) );
}

/**
 * Enqueue frontend assets
 */
add_action( 'wp_enqueue_scripts', 'cdi_da_enqueue_frontend' );
function cdi_da_enqueue_frontend() {
    global $post;
    // Only load on pages with our shortcode
    if ( is_a( $post, 'WP_Post' ) && (
        has_shortcode( $post->post_content, 'cdi_designer_application' ) ||
        has_shortcode( $post->post_content, 'cdi_wholesale_price' ) ||
        has_shortcode( $post->post_content, 'cdi_members_only' )
    ) ) {
        wp_enqueue_style( 'cdi-da-frontend', CDI_DA_URL . 'assets/css/frontend.css', array(), CDI_DA_VERSION );
        wp_enqueue_script( 'cdi-da-frontend', CDI_DA_URL . 'assets/js/frontend.js', array(), CDI_DA_VERSION, true );
        wp_localize_script( 'cdi-da-frontend', 'CDI_DA', array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'cdi_application_nonce' ),
        ) );
    }
}

/**
 * Enqueue admin assets
 */
add_action( 'admin_enqueue_scripts', 'cdi_da_enqueue_admin' );
function cdi_da_enqueue_admin( $hook ) {
    $screen = get_current_screen();
    if ( ! $screen ) return;
    if ( strpos( $screen->id, 'cdi' ) === false && strpos( $hook, 'cdi' ) === false ) {
        return;
    }
    wp_enqueue_style( 'cdi-da-admin', CDI_DA_URL . 'assets/css/admin.css', array(), CDI_DA_VERSION );
    wp_enqueue_script( 'cdi-da-admin', CDI_DA_URL . 'assets/js/admin.js', array( 'jquery' ), CDI_DA_VERSION, true );
    wp_localize_script( 'cdi-da-admin', 'CDI_DA_Admin', array(
        'ajax_url' => admin_url( 'admin-ajax.php' ),
        'nonce'    => wp_create_nonce( 'cdi_admin_nonce' ),
    ) );
}
