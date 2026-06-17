<?php
/**
 * CDI Email Handler
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class CDI_Email {

    private $admin_email;
    private $from_name;
    private $from_email;

    public function __construct() {
        $this->admin_email = get_option( 'cdi_da_admin_email', CDI_DA_ADMIN_EMAIL );
        $this->from_name   = 'CDI Creative Displays & Designs';
        $this->from_email  = get_option( 'cdi_da_from_email', 'noreply@cdi25.com' );
    }

    /**
     * Set custom from headers
     */
    private function get_headers() {
        return array(
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $this->from_name . ' <' . $this->from_email . '>',
        );
    }

    /**
     * Send admin notification with approve/reject buttons
     */
    public function send_admin_notification( $app ) {
        $subject = 'New Wholesale Application - ' . $app->app_number . ' - ' . $app->company_name;

        $approve_url = add_query_arg( array(
            'cdi_action' => 'approve',
            'token'      => $app->approval_token,
        ), home_url( '/' ) );

        $reject_url = add_query_arg( array(
            'cdi_action' => 'reject',
            'token'      => $app->rejection_token,
        ), home_url( '/' ) );

        $dashboard_url = admin_url( 'admin.php?page=cdi-applications&action=view&id=' . $app->id );

        $body = $this->get_email_header( 'New Wholesale Account Application' );
        $body .= '
        <div style="padding: 20px 30px;">
            <p style="color:#555;font-size:15px;">A new wholesale/designer account application has been submitted.</p>

            <!-- App Number Banner -->
            <div style="background:#4b5b71;color:white;padding:15px 20px;border-radius:6px;margin:20px 0;">
                <table width="100%" cellpadding="0" cellspacing="0">
                    <tr>
                        <td><strong style="font-size:18px;">' . esc_html( $app->app_number ) . '</strong></td>
                        <td align="right" style="font-size:13px;">' . esc_html( date( 'F j, Y g:i A', strtotime( $app->created_at ) ) ) . '</td>
                    </tr>
                </table>
            </div>

            <!-- Quick Action Buttons -->
            <table width="100%" cellpadding="0" cellspacing="0" style="margin:25px 0;">
                <tr>
                    <td align="center" width="50%" style="padding-right:10px;">
                        <a href="' . esc_url( $approve_url ) . '" style="display:block;background:#2e7d32;color:white;text-decoration:none;padding:16px 24px;border-radius:6px;font-size:16px;font-weight:bold;text-align:center;">
                            APPROVE APPLICATION
                        </a>
                    </td>
                    <td align="center" width="50%" style="padding-left:10px;">
                        <a href="' . esc_url( $reject_url ) . '" style="display:block;background:#c62828;color:white;text-decoration:none;padding:16px 24px;border-radius:6px;font-size:16px;font-weight:bold;text-align:center;">
                            REJECT APPLICATION
                        </a>
                    </td>
                </tr>
            </table>
            <p style="color:#888;font-size:12px;text-align:center;">These links expire in 7 days. Use the admin dashboard for permanent access.</p>

            <!-- Business Information -->
            ' . $this->email_section( 'Business Information', array(
                'Company Name'    => $app->company_name,
                'DBA Name'        => $app->dba_name,
                'Business Type'   => $app->business_type,
                'Industry'        => $app->industry,
                'Years in Business' => $app->years_in_business,
                'Website'         => $app->website_url,
                'Social Media'    => $app->social_media,
            ) ) . '

            <!-- Contact Information -->
            ' . $this->email_section( 'Contact Information', array(
                'Contact Name'  => $app->contact_name,
                'Email'         => $app->email,
                'Phone'         => $app->phone,
                'Mobile'        => $app->mobile,
            ) ) . '

            <!-- Business Address -->
            ' . $this->email_section( 'Business Address', array(
                'Address' => $app->address,
                'City'    => $app->city,
                'State'   => $app->state,
                'Country' => $app->country,
                'Zip'     => $app->zip,
            ) ) . '

            <!-- Verification -->
            ' . $this->email_section( 'Business Verification', array(
                'Tax ID / EIN'                => $app->tax_id,
                'Resale Certificate'          => $app->resale_certificate,
                'Business Registration'       => $app->business_reg_number,
                'License Number'              => $app->license_number,
                'Location'                    => strtoupper( $app->location ),
            ) ) . '

            ' . ( $app->location === 'nj' ? $this->email_section( 'NJ ST-3 Certificate', array(
                'Seller Name'              => $app->st3_seller_name,
                'Seller Address'           => $app->st3_seller_address,
                'Purchaser Name'           => $app->st3_purchaser_name,
                'Purchaser Address'        => $app->st3_purchaser_address,
                'NJ Cert of Authority #'   => $app->st3_cert_authority_number,
                'Property Description'     => $app->st3_property_desc,
            ) ) : $this->email_section( 'Non-NJ Resale Information', array(
                'Nature of Property'       => $app->internal_nature,
                'Property Description'     => $app->internal_property_desc,
                'Purchase Category'        => $app->internal_purchase_category,
                'ST-3NR Purchaser Name'    => $app->st3nr_purchaser_name,
                'State of Registration'    => $app->st3nr_state,
                'Registration Number'      => $app->st3nr_reg_number,
                'ST-3NR Business Type'     => $app->st3nr_business_type,
                'Property Description'     => $app->st3nr_description,
            ) ) ) . '

            <!-- Additional Info -->
            ' . $this->email_section( 'Additional Information', array(
                'Products of Interest' => $app->products_of_interest,
                'Estimated Volume'     => $app->estimated_volume,
                'How Heard'            => $app->how_heard,
                'Notes'                => $app->notes,
            ) ) . '

            <!-- Technical / IP Info -->
            ' . $this->email_section( 'Technical Information', array(
                'IP Address'   => $app->ip_address,
                'Browser'      => $app->browser,
                'OS'           => $app->os,
                'Device Type'  => $app->device_type,
                'Referrer'     => $app->referrer_url,
                'Submitted At' => date( 'F j, Y g:i A', strtotime( $app->created_at ) ),
            ) ) . '

            <!-- Signature note -->
            <div style="margin:20px 0;padding:15px;background:#f9f9f9;border-radius:6px;border:1px solid #eee;">
                <strong style="color:#4b5b71;">Digital Signature:</strong>
                <p style="margin:5px 0;">Typed Name: <strong>' . esc_html( $app->typed_name ) . '</strong></p>
                ' . ( ! empty( $app->signature ) ? '<p style="margin:5px 0;"><img src="' . esc_attr( $app->signature ) . '" alt="Applicant Signature" style="max-width:300px;border:1px solid #ddd;border-radius:4px;background:white;"></p>' : '' ) . '
            </div>

            <!-- Dashboard Link -->
            <div style="text-align:center;margin:30px 0;">
                <a href="' . esc_url( $dashboard_url ) . '" style="display:inline-block;background:#4b5b71;color:white;text-decoration:none;padding:12px 28px;border-radius:6px;font-size:14px;">
                    View Full Application in Dashboard
                </a>
            </div>
        </div>';

        $body .= $this->get_email_footer();

        wp_mail( $this->admin_email, $subject, $body, $this->get_headers() );
    }

    /**
     * Send confirmation to applicant
     */
    public function send_applicant_confirmation( $app ) {
        $subject = 'Application Received - ' . $app->app_number . ' - CDI Creative Displays & Designs';

        $body = $this->get_email_header( 'Application Received' );
        $body .= '
        <div style="padding: 20px 30px;">
            <p style="font-size:16px;color:#333;">Dear ' . esc_html( $app->contact_name ) . ',</p>
            <p style="color:#555;">Thank you for applying for a CDI Wholesale/Designer Account. We have received your application and our team will review it shortly.</p>

            <div style="background:#f0f4f8;border-left:4px solid #d4af37;padding:20px;margin:25px 0;border-radius:4px;">
                <p style="margin:0;font-size:14px;color:#666;">Your Application Number</p>
                <p style="margin:5px 0 0;font-size:28px;font-weight:bold;color:#4b5b71;letter-spacing:1px;">' . esc_html( $app->app_number ) . '</p>
                <p style="margin:10px 0 0;font-size:13px;color:#888;">Submitted: ' . esc_html( date( 'F j, Y', strtotime( $app->created_at ) ) ) . '</p>
            </div>

            <h3 style="color:#4b5b71;border-bottom:2px solid #d4af37;padding-bottom:8px;">Application Summary</h3>
            ' . $this->email_section( '', array(
                'Company'      => $app->company_name,
                'Contact Name' => $app->contact_name,
                'Email'        => $app->email,
                'Phone'        => $app->phone,
                'Business Type'=> $app->business_type,
                'Location'     => strtoupper( $app->location ) . ' Customer',
            ), false ) . '

            <h3 style="color:#4b5b71;border-bottom:2px solid #d4af37;padding-bottom:8px;">What Happens Next?</h3>
            <ol style="color:#555;line-height:1.9;">
                <li>Our team will review your application within <strong>2-3 business days</strong>.</li>
                <li>We may contact you if we need any additional information.</li>
                <li>You will receive an email notification with our decision.</li>
                <li>If approved, you will receive your login credentials to access wholesale pricing.</li>
            </ol>

            <p style="color:#555;">If you have any questions in the meantime, please contact us:</p>
            <ul style="color:#555;">
                <li>Email: <a href="mailto:info@cdi25.com" style="color:#4b5b71;">info@cdi25.com</a></li>
                <li>Website: <a href="https://www.cdi25.com" style="color:#4b5b71;">www.cdi25.com</a></li>
            </ul>

            <p style="color:#555;">Thank you for your interest in CDI Creative Displays &amp; Designs!</p>
            <p style="color:#555;">Warm regards,<br><strong>The CDI Team</strong></p>
        </div>';
        $body .= $this->get_email_footer();

        wp_mail( $app->email, $subject, $body, $this->get_headers() );
    }

    /**
     * Send approval email with credentials
     */
    public function send_approval_email( $app, $username, $password ) {
        $subject = 'Welcome! Your CDI Wholesale Account Has Been Approved - ' . $app->app_number;

        $login_url     = wp_login_url();
        $dashboard_url = CDI_DA_DASHBOARD_URL;

        $body = $this->get_email_header( 'Your Application Has Been Approved!' );
        $body .= '
        <div style="padding: 20px 30px;">
            <p style="font-size:16px;color:#333;">Dear ' . esc_html( $app->contact_name ) . ',</p>

            <p style="color:#555;font-size:15px;">Congratulations! We are pleased to inform you that your CDI Wholesale/Designer Account application has been <strong style="color:#2e7d32;">approved</strong>.</p>

            <div style="background:#e8f5e9;border:2px solid #2e7d32;padding:20px;border-radius:8px;margin:25px 0;text-align:center;">
                <p style="margin:0;font-size:22px;font-weight:bold;color:#2e7d32;">Application Approved</p>
                <p style="margin:8px 0 0;color:#555;">Application: ' . esc_html( $app->app_number ) . '</p>
            </div>

            <h3 style="color:#4b5b71;border-bottom:2px solid #d4af37;padding-bottom:8px;">Your Login Credentials</h3>
            <div style="background:#f0f4f8;padding:20px;border-radius:6px;margin:15px 0;">';

        if ( ! empty( $username ) ) {
            $body .= '<table cellpadding="8" cellspacing="0" width="100%">
                <tr>
                    <td style="color:#666;width:140px;"><strong>Login URL:</strong></td>
                    <td><a href="' . esc_url( $login_url ) . '" style="color:#4b5b71;">' . esc_html( $login_url ) . '</a></td>
                </tr>
                <tr>
                    <td style="color:#666;"><strong>Username:</strong></td>
                    <td style="font-family:monospace;font-size:15px;color:#333;">' . esc_html( $username ) . '</td>
                </tr>';
            if ( ! empty( $password ) ) {
                $body .= '<tr>
                    <td style="color:#666;"><strong>Password:</strong></td>
                    <td style="font-family:monospace;font-size:15px;color:#333;">' . esc_html( $password ) . '</td>
                </tr>';
            }
            $body .= '</table>';
        } else {
            $body .= '<p style="color:#555;">Your existing account has been upgraded to a wholesale account. Please use your existing login credentials.</p>';
        }

        $body .= '</div>
            ' . ( ! empty( $password ) ? '<p style="color:#c62828;font-size:13px;">Please save these credentials and change your password after first login.</p>' : '' ) . '

            <h3 style="color:#4b5b71;border-bottom:2px solid #d4af37;padding-bottom:8px;">Getting Started</h3>
            <ul style="color:#555;line-height:1.9;">
                <li>Log in to access exclusive wholesale pricing on all CDI products.</li>
                <li>Visit your member dashboard for order history and account management.</li>
                <li>Contact us for product catalogs, custom quotes, or bulk orders.</li>
            </ul>

            <div style="text-align:center;margin:30px 0;">
                <a href="' . esc_url( $dashboard_url ) . '" style="display:inline-block;background:#d4af37;color:#333;text-decoration:none;padding:14px 32px;border-radius:6px;font-size:16px;font-weight:bold;">
                    Access Your Dashboard
                </a>
            </div>

            <p style="color:#555;">If you have any questions about your account or our products, please do not hesitate to contact us:</p>
            <ul style="color:#555;">
                <li>Email: <a href="mailto:info@cdi25.com" style="color:#4b5b71;">info@cdi25.com</a></li>
                <li>Website: <a href="https://www.cdi25.com" style="color:#4b5b71;">www.cdi25.com</a></li>
            </ul>

            <p style="color:#555;">Thank you for choosing CDI Creative Displays &amp; Designs. We look forward to a long and successful partnership!</p>
            <p style="color:#555;">Best regards,<br><strong>The CDI Team</strong></p>
        </div>';
        $body .= $this->get_email_footer();

        wp_mail( $app->email, $subject, $body, $this->get_headers() );
    }

    /**
     * Send rejection email
     */
    public function send_rejection_email( $app ) {
        $subject = 'CDI Wholesale Account Application Update - ' . $app->app_number;

        $body = $this->get_email_header( 'Application Status Update' );
        $body .= '
        <div style="padding: 20px 30px;">
            <p style="font-size:16px;color:#333;">Dear ' . esc_html( $app->contact_name ) . ',</p>

            <p style="color:#555;font-size:15px;">Thank you for your interest in CDI Creative Displays &amp; Designs and for taking the time to apply for a wholesale account.</p>

            <p style="color:#555;">After carefully reviewing your application (<strong>' . esc_html( $app->app_number ) . '</strong>), we are unable to approve it at this time.</p>';

        if ( ! empty( $app->approval_notes ) ) {
            $body .= '
            <div style="background:#fff3f3;border-left:4px solid #c62828;padding:15px 20px;margin:20px 0;border-radius:4px;">
                <strong style="color:#c62828;">Notes from our team:</strong>
                <p style="color:#555;margin:8px 0 0;">' . nl2br( esc_html( $app->approval_notes ) ) . '</p>
            </div>';
        }

        $body .= '
            <p style="color:#555;">We understand this may be disappointing, and we encourage you to:</p>
            <ul style="color:#555;line-height:1.9;">
                <li>Review the requirements on our website.</li>
                <li>Contact us directly if you believe there has been an error or if your circumstances have changed.</li>
                <li>Reapply in the future if your business situation changes.</li>
            </ul>

            <p style="color:#555;">If you have questions about this decision, please contact us at <a href="mailto:info@cdi25.com" style="color:#4b5b71;">info@cdi25.com</a>.</p>

            <p style="color:#555;">We appreciate your interest in CDI and wish you all the best with your business.</p>

            <p style="color:#555;">Sincerely,<br><strong>The CDI Team</strong><br>Creative Displays &amp; Designs, Inc.</p>
        </div>';
        $body .= $this->get_email_footer();

        wp_mail( $app->email, $subject, $body, $this->get_headers() );
    }

    /**
     * Reusable HTML email header
     */
    public function get_email_header( $title = '' ) {
        return '<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f5f5f5;padding:20px 0;">
<tr><td align="center">
<table width="650" cellpadding="0" cellspacing="0" style="max-width:650px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,0.1);">
<tr>
  <td style="background:linear-gradient(135deg,#4b5b71 0%,#364454 100%);padding:30px 30px 25px;">
    <table width="100%" cellpadding="0" cellspacing="0">
      <tr>
        <td>
          <div style="display:inline-block;background:#d4af37;color:#333;font-size:22px;font-weight:900;padding:6px 14px;border-radius:4px;letter-spacing:2px;margin-bottom:8px;">CDI</div>
          <div style="color:white;font-size:18px;font-weight:bold;margin:4px 0;">Creative Displays &amp; Designs, Inc.</div>
          <div style="color:#d4af37;font-size:13px;letter-spacing:1px;">Est. 1985 &bull; Wholesale Decor Specialists</div>
        </td>
      </tr>
    </table>
    ' . ( $title ? '<div style="color:white;font-size:20px;font-weight:bold;margin-top:20px;padding-top:20px;border-top:1px solid rgba(255,255,255,0.2);">' . esc_html( $title ) . '</div>' : '' ) . '
  </td>
</tr>
<tr><td>';
    }

    /**
     * Reusable HTML email footer
     */
    public function get_email_footer() {
        return '
</td></tr>
<tr>
  <td style="background:#4b5b71;padding:20px 30px;text-align:center;">
    <p style="color:#d4af37;font-size:13px;margin:0 0 5px;font-weight:bold;">CDI Creative Displays &amp; Designs, Inc.</p>
    <p style="color:#aab4c0;font-size:12px;margin:0 0 5px;">PO Box 303, Bayville, NJ 08721</p>
    <p style="color:#aab4c0;font-size:12px;margin:0;">
      <a href="https://www.cdi25.com" style="color:#d4af37;text-decoration:none;">www.cdi25.com</a> &bull;
      <a href="mailto:info@cdi25.com" style="color:#d4af37;text-decoration:none;">info@cdi25.com</a>
    </p>
    <p style="color:#6b7c8d;font-size:11px;margin:15px 0 0;">This email was generated automatically. Please do not reply to this email.</p>
  </td>
</tr>
</table>
</td></tr></table>
</body>
</html>';
    }

    /**
     * Build an email data section
     */
    private function email_section( $title, array $fields, $show_header = true ) {
        $html = '';
        if ( $show_header && ! empty( $title ) ) {
            $html .= '<h3 style="color:#4b5b71;border-bottom:2px solid #d4af37;padding-bottom:8px;margin-top:25px;">' . esc_html( $title ) . '</h3>';
        }
        $html .= '<table cellpadding="8" cellspacing="0" width="100%" style="border-collapse:collapse;">';
        $odd   = true;
        foreach ( $fields as $label => $value ) {
            if ( empty( $value ) && $value !== '0' ) continue;
            $bg    = $odd ? '#f9f9f9' : '#ffffff';
            $html .= '<tr style="background:' . $bg . ';">
                <td style="width:180px;color:#666;font-size:13px;vertical-align:top;padding:7px 10px;border-bottom:1px solid #eee;"><strong>' . esc_html( $label ) . '</strong></td>
                <td style="color:#333;font-size:13px;vertical-align:top;padding:7px 10px;border-bottom:1px solid #eee;">' . nl2br( esc_html( $value ) ) . '</td>
            </tr>';
            $odd   = ! $odd;
        }
        $html .= '</table>';
        return $html;
    }
}
