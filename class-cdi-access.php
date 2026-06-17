<?php
/**
 * CDI Role & Access Control
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class CDI_Access {

    /**
     * Register the cdi_designer role
     */
    public static function register_role() {
        add_role(
            'cdi_designer',
            'CDI Designer',
            array(
                'read' => true,
                // NO admin caps, NO editor caps
            )
        );

        // Ensure admin bar is hidden for this role
        // This is handled via show_admin_bar hook
    }

    /**
     * Remove the cdi_designer role (deactivation)
     */
    public static function remove_role() {
        remove_role( 'cdi_designer' );
    }

    /**
     * Prevent cdi_designer users from accessing wp-admin
     * Hooked to admin_init
     */
    public function prevent_admin_access() {
        if ( ! is_user_logged_in() ) return;

        $user = wp_get_current_user();
        if ( ! in_array( 'cdi_designer', (array) $user->roles, true ) ) return;

        // Allow AJAX requests
        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) return;

        // Redirect away from admin
        wp_redirect( CDI_DA_DASHBOARD_URL );
        exit;
    }

    /**
     * Hide the admin bar for cdi_designer users
     * Hooked to show_admin_bar filter
     */
    public function hide_admin_bar( $show ) {
        if ( ! is_user_logged_in() ) return $show;

        $user = wp_get_current_user();
        if ( in_array( 'cdi_designer', (array) $user->roles, true ) ) {
            return false;
        }

        return $show;
    }

    /**
     * Redirect cdi_designer users after login
     * Hooked to login_redirect filter
     */
    public function redirect_after_login( $redirect, $request, $user ) {
        if ( ! is_a( $user, 'WP_User' ) ) return $redirect;

        if ( in_array( 'cdi_designer', (array) $user->roles, true ) ) {
            return CDI_DA_DASHBOARD_URL;
        }

        return $redirect;
    }

    /**
     * Check if current user has wholesale access
     */
    public static function check_wholesale_access() {
        if ( ! is_user_logged_in() ) return false;

        $user = wp_get_current_user();

        // Admins and editors also have access
        if ( current_user_can( 'manage_options' ) || current_user_can( 'edit_posts' ) ) {
            return true;
        }

        return in_array( 'cdi_designer', (array) $user->roles, true );
    }

    /**
     * Shortcode: [cdi_wholesale_price price="99.00" sale_price="79.00" label="Wholesale Price"]
     */
    public function wholesale_price_shortcode( $atts ) {
        $atts = shortcode_atts( array(
            'price'      => '',
            'sale_price' => '',
            'label'      => 'Wholesale Price',
            'currency'   => '$',
        ), $atts, 'cdi_wholesale_price' );

        if ( self::check_wholesale_access() ) {
            // Show wholesale price
            $html = '<span class="cdi-wholesale-price">';
            $html .= '<span class="cdi-price-label">' . esc_html( $atts['label'] ) . ': </span>';

            if ( ! empty( $atts['sale_price'] ) ) {
                $html .= '<span class="cdi-price-regular cdi-price-struck">' . esc_html( $atts['currency'] ) . esc_html( $atts['price'] ) . '</span> ';
                $html .= '<span class="cdi-price-sale">' . esc_html( $atts['currency'] ) . esc_html( $atts['sale_price'] ) . '</span>';
            } else {
                $html .= '<span class="cdi-price-amount">' . esc_html( $atts['currency'] ) . esc_html( $atts['price'] ) . '</span>';
            }

            $html .= '</span>';
            return $html;
        }

        // Not a member — show login/apply CTA
        $login_url = wp_login_url( get_permalink() );
        $apply_url = apply_filters( 'cdi_application_url', home_url( '/wholesale-application/' ) );

        return '<span class="cdi-wholesale-locked">'
            . '<span class="cdi-lock-icon">&#128274;</span> '
            . '<a href="' . esc_url( $login_url ) . '" class="cdi-login-link">Login</a> or '
            . '<a href="' . esc_url( $apply_url ) . '" class="cdi-apply-link">Apply for Wholesale Access</a> to view pricing.'
            . '</span>';
    }

    /**
     * Shortcode: [cdi_members_only]...[/cdi_members_only]
     */
    public function members_only_shortcode( $atts, $content = '' ) {
        $atts = shortcode_atts( array(
            'message' => '',
        ), $atts, 'cdi_members_only' );

        if ( self::check_wholesale_access() ) {
            return do_shortcode( $content );
        }

        // Show restricted message
        $login_url = wp_login_url( get_permalink() );
        $apply_url = apply_filters( 'cdi_application_url', home_url( '/wholesale-application/' ) );

        $default_message = '<div class="cdi-members-only-locked">'
            . '<div class="cdi-locked-icon">&#128274;</div>'
            . '<h3>Wholesale Members Only</h3>'
            . '<p>This content is available to approved CDI wholesale/designer account holders.</p>'
            . '<div class="cdi-locked-actions">'
            . '<a href="' . esc_url( $login_url ) . '" class="cdi-btn-login">Login to Your Account</a>'
            . '<a href="' . esc_url( $apply_url ) . '" class="cdi-btn-apply">Apply for Wholesale Access</a>'
            . '</div>'
            . '</div>';

        if ( ! empty( $atts['message'] ) ) {
            return '<div class="cdi-members-only-locked"><p>' . esc_html( $atts['message'] ) . '</p></div>';
        }

        return $default_message;
    }
}
