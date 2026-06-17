<?php
/**
 * CDI Application Form
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class CDI_Form {

    /**
     * Render the [cdi_designer_application] shortcode
     */
    public function render_shortcode( $atts ) {
        // Check for success flag
        if ( isset( $_GET['cdi_success'] ) && isset( $_GET['app'] ) ) {
            $app_number = sanitize_text_field( $_GET['app'] );
            return $this->render_success_page( $app_number );
        }

        ob_start();
        $this->render_form();
        return ob_get_clean();
    }

    /**
     * Handle AJAX form submission
     */
    public function handle_ajax_submission() {
        // Verify nonce
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( $_POST['nonce'] ), 'cdi_application_nonce' ) ) {
            wp_send_json_error( array( 'message' => 'Security check failed. Please refresh and try again.' ) );
        }

        // Rate limiting
        $ip      = $this->get_client_ip();
        $rate_key = 'cdi_rate_' . md5( $ip );
        $count   = (int) get_transient( $rate_key );
        if ( $count >= 3 ) {
            wp_send_json_error( array( 'message' => 'Too many submissions. Please try again in an hour.' ) );
        }

        // Collect and sanitize data
        $data = $this->collect_and_sanitize();

        // Validate required fields
        $errors = $this->validate( $data );
        if ( ! empty( $errors ) ) {
            wp_send_json_error( array( 'message' => implode( '<br>', $errors ), 'errors' => $errors ) );
        }

        // Duplicate email check
        $db = new CDI_Database();
        if ( $db->email_exists( $data['email'] ) ) {
            wp_send_json_error( array( 'message' => 'An application with this email address already exists. Please contact us if you need assistance.' ) );
        }

        // Browser detection
        $ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ) : '';
        $parsed  = $this->parse_user_agent( $ua );

        $data['ip_address']   = $ip;
        $data['user_agent']   = $ua;
        $data['browser']      = $parsed['browser'];
        $data['os']           = $parsed['os'];
        $data['device_type']  = $parsed['device_type'];
        $data['referrer_url'] = isset( $_SERVER['HTTP_REFERER'] ) ? sanitize_url( $_SERVER['HTTP_REFERER'] ) : '';

        // Save
        $id = $db->insert_application( $data );
        if ( ! $id ) {
            wp_send_json_error( array( 'message' => 'Failed to save application. Please try again.' ) );
        }

        // Increment rate limit
        if ( $count === 0 ) {
            set_transient( $rate_key, 1, HOUR_IN_SECONDS );
        } else {
            set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );
        }

        $app = $db->get_application( $id );

        // Send emails
        $email = new CDI_Email();
        $email->send_admin_notification( $app );
        $email->send_applicant_confirmation( $app );

        // Audit log
        $db->add_audit_log( $id, 'submitted', $ip, 'Application submitted from ' . $ip );

        // Build redirect URL
        $redirect = add_query_arg( array(
            'cdi_success' => '1',
            'app'         => urlencode( $app->app_number ),
        ), get_permalink() );

        wp_send_json_success( array(
            'message'    => 'Application submitted successfully!',
            'app_number' => $app->app_number,
            'redirect'   => $redirect,
        ) );
    }

    /**
     * Collect and sanitize all POST data
     */
    private function collect_and_sanitize() {
        $text_fields = array(
            'company_name', 'dba_name', 'business_type', 'industry', 'years_in_business',
            'website_url', 'contact_name', 'email', 'phone', 'mobile',
            'address', 'city', 'state', 'country', 'zip',
            'tax_id', 'resale_certificate', 'business_reg_number', 'license_number',
            'estimated_volume', 'how_heard',
            'location',
            'st3_seller_name', 'st3_seller_address', 'st3_taxpayer_id',
            'st3_purchaser_name', 'st3_cert_authority_number',
            'st3nr_seller_name', 'st3nr_purchaser_name', 'st3nr_state',
            'st3nr_reg_number', 'st3nr_business_type',
            'internal_purchase_category',
            'typed_name',
        );

        $textarea_fields = array(
            'social_media', 'notes',
            'st3_purchaser_address', 'st3_property_desc',
            'st3nr_description',
            'internal_nature', 'internal_property_desc',
        );

        $data = array();

        foreach ( $text_fields as $field ) {
            $data[ $field ] = isset( $_POST[ $field ] ) ? sanitize_text_field( $_POST[ $field ] ) : '';
        }

        foreach ( $textarea_fields as $field ) {
            $data[ $field ] = isset( $_POST[ $field ] ) ? sanitize_textarea_field( $_POST[ $field ] ) : '';
        }

        // Email special
        $data['email'] = sanitize_email( $data['email'] );

        // Checkboxes
        $data['newsletter']      = ! empty( $_POST['newsletter'] ) ? 1 : 0;
        $data['terms_accepted']  = ! empty( $_POST['terms_accepted'] ) ? 1 : 0;
        $data['privacy_accepted'] = ! empty( $_POST['privacy_accepted'] ) ? 1 : 0;

        // Products of interest (array)
        if ( ! empty( $_POST['products_of_interest'] ) && is_array( $_POST['products_of_interest'] ) ) {
            $products = array_map( 'sanitize_text_field', $_POST['products_of_interest'] );
            $data['products_of_interest'] = implode( ', ', $products );
        } else {
            $data['products_of_interest'] = '';
        }

        // Signature (base64 image data)
        if ( ! empty( $_POST['signature'] ) ) {
            $sig = $_POST['signature'];
            // Validate it's a data URL
            if ( strpos( $sig, 'data:image/' ) === 0 ) {
                $data['signature'] = $sig;
            } else {
                $data['signature'] = '';
            }
        } else {
            $data['signature'] = '';
        }

        return $data;
    }

    /**
     * Validate form data
     */
    private function validate( array $data ) {
        $errors = array();

        if ( empty( $data['company_name'] ) ) {
            $errors[] = 'Company Name is required.';
        }
        if ( empty( $data['business_type'] ) ) {
            $errors[] = 'Business Type is required.';
        }
        if ( empty( $data['contact_name'] ) ) {
            $errors[] = 'Contact Name is required.';
        }
        if ( empty( $data['email'] ) || ! is_email( $data['email'] ) ) {
            $errors[] = 'A valid Email Address is required.';
        }
        if ( empty( $data['phone'] ) ) {
            $errors[] = 'Phone number is required.';
        }
        if ( empty( $data['address'] ) ) {
            $errors[] = 'Address is required.';
        }
        if ( empty( $data['city'] ) ) {
            $errors[] = 'City is required.';
        }
        if ( empty( $data['state'] ) ) {
            $errors[] = 'State is required.';
        }
        if ( empty( $data['zip'] ) ) {
            $errors[] = 'Zip code is required.';
        }
        if ( empty( $data['tax_id'] ) ) {
            $errors[] = 'Tax ID / EIN is required.';
        }
        if ( empty( $data['location'] ) ) {
            $errors[] = 'Please select your location (NJ or Non-NJ).';
        }
        if ( empty( $data['terms_accepted'] ) ) {
            $errors[] = 'You must accept the Terms & Conditions.';
        }
        if ( empty( $data['privacy_accepted'] ) ) {
            $errors[] = 'You must accept the Privacy Policy.';
        }
        if ( empty( $data['signature'] ) ) {
            $errors[] = 'Digital signature is required.';
        }
        if ( empty( $data['typed_name'] ) ) {
            $errors[] = 'Typed name confirmation is required.';
        }

        return $errors;
    }

    /**
     * Get client IP address
     */
    private function get_client_ip() {
        $headers = array(
            'HTTP_CF_CONNECTING_IP', // Cloudflare
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR',
        );
        foreach ( $headers as $header ) {
            if ( ! empty( $_SERVER[ $header ] ) ) {
                $ip = sanitize_text_field( $_SERVER[ $header ] );
                // X-Forwarded-For can be comma-separated
                if ( strpos( $ip, ',' ) !== false ) {
                    $ip = trim( explode( ',', $ip )[0] );
                }
                if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                    return $ip;
                }
            }
        }
        return '0.0.0.0';
    }

    /**
     * Simple browser/OS/device detection
     */
    private function parse_user_agent( $ua ) {
        $result = array( 'browser' => 'Unknown', 'os' => 'Unknown', 'device_type' => 'Desktop' );

        // Device
        if ( preg_match( '/Mobile|Android|iPhone|iPad/i', $ua ) ) {
            $result['device_type'] = preg_match( '/iPad/i', $ua ) ? 'Tablet' : 'Mobile';
        }

        // Browser
        if ( preg_match( '/Edg\//i', $ua ) ) {
            $result['browser'] = 'Edge';
        } elseif ( preg_match( '/Chrome\//i', $ua ) ) {
            $result['browser'] = 'Chrome';
        } elseif ( preg_match( '/Firefox\//i', $ua ) ) {
            $result['browser'] = 'Firefox';
        } elseif ( preg_match( '/Safari\//i', $ua ) ) {
            $result['browser'] = 'Safari';
        } elseif ( preg_match( '/MSIE|Trident\//i', $ua ) ) {
            $result['browser'] = 'Internet Explorer';
        }

        // OS
        if ( preg_match( '/Windows NT/i', $ua ) ) {
            $result['os'] = 'Windows';
        } elseif ( preg_match( '/Mac OS X/i', $ua ) ) {
            $result['os'] = 'macOS';
        } elseif ( preg_match( '/Linux/i', $ua ) ) {
            $result['os'] = 'Linux';
        } elseif ( preg_match( '/Android/i', $ua ) ) {
            $result['os'] = 'Android';
        } elseif ( preg_match( '/iOS|iPhone OS/i', $ua ) ) {
            $result['os'] = 'iOS';
        }

        return $result;
    }

    /**
     * Render success page
     */
    private function render_success_page( $app_number ) {
        ob_start();
        ?>
        <div class="cdi-success-page">
            <div class="cdi-success-icon">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52" width="80" height="80">
                    <circle cx="26" cy="26" r="25" fill="none" stroke="#4b5b71" stroke-width="2"/>
                    <path fill="none" stroke="#d4af37" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" d="M14 27l8 8 16-16"/>
                </svg>
            </div>
            <h2 class="cdi-success-title">Application Submitted!</h2>
            <p class="cdi-success-subtitle">Thank you for applying for a CDI Wholesale Account.</p>
            <div class="cdi-success-app-number">
                <span class="label">Your Application Number</span>
                <span class="number"><?php echo esc_html( $app_number ); ?></span>
            </div>
            <div class="cdi-success-steps">
                <h3>What Happens Next?</h3>
                <ul>
                    <li><strong>Confirmation Email:</strong> You should receive a confirmation email shortly with your application details.</li>
                    <li><strong>Review:</strong> Our team will review your application within 2–3 business days.</li>
                    <li><strong>Decision:</strong> You will receive an email with our decision. If approved, you'll receive your login credentials.</li>
                    <li><strong>Questions?</strong> Contact us at <a href="mailto:info@cdi25.com">info@cdi25.com</a></li>
                </ul>
            </div>
            <p class="cdi-success-note">Please check your email (including spam/junk folder) for your confirmation.</p>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Render the application form
     */
    private function render_form() {
        $states = $this->get_us_states();
        ?>
        <div class="cdi-application-wrapper">

            <!-- Header -->
            <div class="cdi-form-header">
                <div class="cdi-brand">
                    <div class="cdi-brand-logo">CDI</div>
                    <div class="cdi-brand-text">
                        <span class="cdi-brand-name">Creative Displays &amp; Designs, Inc.</span>
                        <span class="cdi-brand-est">Est. 1985</span>
                    </div>
                </div>
                <h1 class="cdi-form-title">Wholesale / Designer Account Application</h1>
                <p class="cdi-form-subtitle">Complete the form below to apply for a wholesale account. All fields marked with <span class="required-star">*</span> are required.</p>
            </div>

            <!-- Location Selector -->
            <div class="cdi-location-selector" id="cdi-location-selector">
                <p class="cdi-location-prompt">First, please select your business location:</p>
                <div class="cdi-location-cards">
                    <div class="cdi-location-card" data-location="nj" id="card-nj" tabindex="0" role="button" aria-pressed="false">
                        <div class="cdi-location-icon">&#127981;</div>
                        <h3>New Jersey</h3>
                        <p>For businesses located in New Jersey. Includes NJ ST-3 Resale Certificate.</p>
                        <span class="cdi-location-select-btn">Select</span>
                    </div>
                    <div class="cdi-location-card" data-location="non-nj" id="card-non-nj" tabindex="0" role="button" aria-pressed="false">
                        <div class="cdi-location-icon">&#127482;&#127480;</div>
                        <h3>Outside New Jersey</h3>
                        <p>For businesses located outside New Jersey. Includes Non-NJ Resale Certificate.</p>
                        <span class="cdi-location-select-btn">Select</span>
                    </div>
                </div>
            </div>

            <!-- Main Form (hidden until location selected) -->
            <form id="cdi-application-form" class="cdi-application-form" novalidate style="display:none;">
                <?php wp_nonce_field( 'cdi_application_nonce', '_cdi_nonce' ); ?>
                <input type="hidden" name="action" value="cdi_submit_application">
                <input type="hidden" name="nonce" id="cdi_nonce" value="<?php echo esc_attr( wp_create_nonce( 'cdi_application_nonce' ) ); ?>">
                <input type="hidden" name="location" id="cdi_location" value="">

                <!-- Section 1: Business Information -->
                <div class="cdi-form-section">
                    <div class="cdi-section-header">
                        <span class="cdi-section-number">1</span>
                        <h2>Business Information</h2>
                    </div>
                    <div class="cdi-form-grid">
                        <div class="cdi-field cdi-field-full">
                            <label for="company_name">Company Name <span class="required-star">*</span></label>
                            <input type="text" id="company_name" name="company_name" required autocomplete="organization">
                        </div>
                        <div class="cdi-field">
                            <label for="dba_name">DBA Name <span class="cdi-optional">(if different)</span></label>
                            <input type="text" id="dba_name" name="dba_name">
                        </div>
                        <div class="cdi-field">
                            <label for="business_type">Business Type <span class="required-star">*</span></label>
                            <select id="business_type" name="business_type" required>
                                <option value="">-- Select --</option>
                                <option value="Decorator">Decorator</option>
                                <option value="Retail Store">Retail Store</option>
                                <option value="Florist">Florist</option>
                                <option value="Event Planner">Event Planner</option>
                                <option value="Interior Designer">Interior Designer</option>
                                <option value="Wholesaler">Wholesaler</option>
                                <option value="Garden Center">Garden Center</option>
                                <option value="Gift Shop">Gift Shop</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="cdi-field">
                            <label for="industry">Industry</label>
                            <input type="text" id="industry" name="industry" placeholder="e.g. Holiday Decor, Floral Design">
                        </div>
                        <div class="cdi-field">
                            <label for="years_in_business">Years in Business</label>
                            <input type="text" id="years_in_business" name="years_in_business" placeholder="e.g. 5">
                        </div>
                        <div class="cdi-field">
                            <label for="website_url">Website URL</label>
                            <input type="url" id="website_url" name="website_url" placeholder="https://">
                        </div>
                        <div class="cdi-field cdi-field-full">
                            <label for="social_media">Social Media Links</label>
                            <textarea id="social_media" name="social_media" rows="2" placeholder="Instagram: @handle&#10;Facebook: /page"></textarea>
                        </div>
                    </div>
                </div>

                <!-- Section 2: Contact Information -->
                <div class="cdi-form-section">
                    <div class="cdi-section-header">
                        <span class="cdi-section-number">2</span>
                        <h2>Contact Information</h2>
                    </div>
                    <div class="cdi-form-grid">
                        <div class="cdi-field cdi-field-full">
                            <label for="contact_name">Contact Name <span class="required-star">*</span></label>
                            <input type="text" id="contact_name" name="contact_name" required autocomplete="name">
                        </div>
                        <div class="cdi-field">
                            <label for="email">Email Address <span class="required-star">*</span></label>
                            <input type="email" id="email" name="email" required autocomplete="email">
                        </div>
                        <div class="cdi-field">
                            <label for="phone">Phone <span class="required-star">*</span></label>
                            <input type="tel" id="phone" name="phone" required autocomplete="tel">
                        </div>
                        <div class="cdi-field">
                            <label for="mobile">Mobile</label>
                            <input type="tel" id="mobile" name="mobile" autocomplete="tel">
                        </div>
                    </div>
                </div>

                <!-- Section 3: Business Address -->
                <div class="cdi-form-section">
                    <div class="cdi-section-header">
                        <span class="cdi-section-number">3</span>
                        <h2>Business Address</h2>
                    </div>
                    <div class="cdi-form-grid">
                        <div class="cdi-field cdi-field-full">
                            <label for="address">Street Address <span class="required-star">*</span></label>
                            <input type="text" id="address" name="address" required autocomplete="street-address">
                        </div>
                        <div class="cdi-field">
                            <label for="city">City <span class="required-star">*</span></label>
                            <input type="text" id="city" name="city" required autocomplete="address-level2">
                        </div>
                        <div class="cdi-field">
                            <label for="state">State <span class="required-star">*</span></label>
                            <select id="state" name="state" required autocomplete="address-level1">
                                <option value="">-- Select State --</option>
                                <?php foreach ( $states as $abbr => $name ) : ?>
                                    <option value="<?php echo esc_attr( $abbr ); ?>"><?php echo esc_html( $name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cdi-field">
                            <label for="country">Country</label>
                            <input type="text" id="country" name="country" value="USA" autocomplete="country">
                        </div>
                        <div class="cdi-field">
                            <label for="zip">Zip / Postal Code <span class="required-star">*</span></label>
                            <input type="text" id="zip" name="zip" required autocomplete="postal-code">
                        </div>
                    </div>
                </div>

                <!-- Section 4: Verification -->
                <div class="cdi-form-section">
                    <div class="cdi-section-header">
                        <span class="cdi-section-number">4</span>
                        <h2>Business Verification</h2>
                    </div>
                    <div class="cdi-form-grid">
                        <div class="cdi-field">
                            <label for="tax_id">Tax ID / EIN <span class="required-star">*</span></label>
                            <input type="text" id="tax_id" name="tax_id" required placeholder="XX-XXXXXXX">
                        </div>
                        <div class="cdi-field">
                            <label for="resale_certificate">Resale Certificate Number</label>
                            <input type="text" id="resale_certificate" name="resale_certificate">
                        </div>
                        <div class="cdi-field">
                            <label for="business_reg_number">Business Registration Number</label>
                            <input type="text" id="business_reg_number" name="business_reg_number">
                        </div>
                        <div class="cdi-field">
                            <label for="license_number">License Number</label>
                            <input type="text" id="license_number" name="license_number">
                        </div>
                    </div>
                </div>

                <!-- Section 5a: NJ ST-3 (NJ only) -->
                <div class="cdi-form-section cdi-nj-only" id="section-nj-st3" style="display:none;">
                    <div class="cdi-section-header cdi-section-header--nj">
                        <span class="cdi-section-number">5</span>
                        <h2>New Jersey ST-3 Resale Certificate</h2>
                        <span class="cdi-badge cdi-badge--nj">NJ Only</span>
                    </div>
                    <p class="cdi-section-intro">Complete this NJ ST-3 form to claim exemption from NJ Sales Tax on purchases for resale.</p>
                    <div class="cdi-st3-form">
                        <div class="cdi-st3-seller">
                            <h4>Seller Information (CDI)</h4>
                            <div class="cdi-form-grid">
                                <div class="cdi-field">
                                    <label for="st3_seller_name">Seller Name</label>
                                    <input type="text" id="st3_seller_name" name="st3_seller_name" value="Creative Displays &amp; Designs, Inc." readonly>
                                </div>
                                <div class="cdi-field">
                                    <label for="st3_seller_address">Seller Address</label>
                                    <input type="text" id="st3_seller_address" name="st3_seller_address" value="PO Box 303, Bayville, NJ 08721" readonly>
                                </div>
                                <div class="cdi-field">
                                    <label for="st3_taxpayer_id">Seller NJ Taxpayer ID</label>
                                    <input type="text" id="st3_taxpayer_id" name="st3_taxpayer_id" placeholder="To be completed by CDI">
                                </div>
                            </div>
                        </div>
                        <div class="cdi-st3-purchaser">
                            <h4>Purchaser Information (Your Business)</h4>
                            <div class="cdi-form-grid">
                                <div class="cdi-field">
                                    <label for="st3_purchaser_name">Purchaser / Buyer's Business Name</label>
                                    <input type="text" id="st3_purchaser_name" name="st3_purchaser_name" placeholder="Your business name">
                                </div>
                                <div class="cdi-field">
                                    <label for="st3_purchaser_address">Purchaser Address</label>
                                    <input type="text" id="st3_purchaser_address" name="st3_purchaser_address" placeholder="Your business address">
                                </div>
                                <div class="cdi-field">
                                    <label for="st3_cert_authority_number">NJ Certificate of Authority Number</label>
                                    <input type="text" id="st3_cert_authority_number" name="st3_cert_authority_number" placeholder="NJ Sales Tax Registration Number">
                                </div>
                                <div class="cdi-field cdi-field-full">
                                    <label for="st3_property_desc">Description of Property Purchased for Resale</label>
                                    <textarea id="st3_property_desc" name="st3_property_desc" rows="3" placeholder="e.g. Holiday decorations, artificial trees, wreaths, garlands for resale"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section 5b: Non-NJ Resale / Tax Form (Non-NJ only) -->
                <div class="cdi-form-section cdi-non-nj-only" id="section-non-nj-resale" style="display:none;">
                    <div class="cdi-section-header cdi-section-header--non-nj">
                        <span class="cdi-section-number">5</span>
                        <h2>Non-NJ Resale / Tax Exemption Form</h2>
                        <span class="cdi-badge cdi-badge--non-nj">Non-NJ</span>
                    </div>
                    <div class="cdi-form-grid">
                        <div class="cdi-field cdi-field-full">
                            <label for="internal_nature">Nature of Property Purchased</label>
                            <textarea id="internal_nature" name="internal_nature" rows="2" placeholder="Describe the nature of merchandise you will purchase"></textarea>
                        </div>
                        <div class="cdi-field cdi-field-full">
                            <label for="internal_property_desc">Property Description</label>
                            <textarea id="internal_property_desc" name="internal_property_desc" rows="2" placeholder="Specific description of property"></textarea>
                        </div>
                        <div class="cdi-field">
                            <label for="internal_purchase_category">Purchase Category</label>
                            <select id="internal_purchase_category" name="internal_purchase_category">
                                <option value="">-- Select --</option>
                                <option value="Resale">Resale</option>
                                <option value="Manufacturing">Manufacturing</option>
                                <option value="Agricultural">Agricultural</option>
                                <option value="Exempt Organization">Exempt Organization</option>
                                <option value="Government">Government</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Section 6: Non-NJ ST-3NR (Non-NJ only) -->
                <div class="cdi-form-section cdi-non-nj-only" id="section-non-nj-st3nr" style="display:none;">
                    <div class="cdi-section-header cdi-section-header--non-nj">
                        <span class="cdi-section-number">6</span>
                        <h2>ST-3NR — Non-NJ Resale Certificate for Non-NJ Purchasers</h2>
                        <span class="cdi-badge cdi-badge--non-nj">Non-NJ</span>
                    </div>
                    <div class="cdi-form-grid">
                        <div class="cdi-field">
                            <label for="st3nr_seller_name">Seller Name</label>
                            <input type="text" id="st3nr_seller_name" name="st3nr_seller_name" value="Creative Displays &amp; Designs, Inc." readonly>
                        </div>
                        <div class="cdi-field">
                            <label for="st3nr_purchaser_name">Purchaser Name</label>
                            <input type="text" id="st3nr_purchaser_name" name="st3nr_purchaser_name" placeholder="Your legal business name">
                        </div>
                        <div class="cdi-field">
                            <label for="st3nr_state">State of Registration</label>
                            <select id="st3nr_state" name="st3nr_state">
                                <option value="">-- Select State --</option>
                                <?php foreach ( $states as $abbr => $name ) : ?>
                                    <option value="<?php echo esc_attr( $abbr ); ?>"><?php echo esc_html( $name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="cdi-field">
                            <label for="st3nr_reg_number">Registration / Certificate Number</label>
                            <input type="text" id="st3nr_reg_number" name="st3nr_reg_number" placeholder="Sales tax registration number in your state">
                        </div>
                        <div class="cdi-field">
                            <label for="st3nr_business_type">Business Type</label>
                            <select id="st3nr_business_type" name="st3nr_business_type">
                                <option value="">-- Select --</option>
                                <option value="Decorator">Decorator</option>
                                <option value="Retail Store">Retail Store</option>
                                <option value="Florist">Florist</option>
                                <option value="Event Planner">Event Planner</option>
                                <option value="Interior Designer">Interior Designer</option>
                                <option value="Wholesaler">Wholesaler</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="cdi-field cdi-field-full">
                            <label for="st3nr_description">Description of Property to be Purchased</label>
                            <textarea id="st3nr_description" name="st3nr_description" rows="3" placeholder="e.g. Artificial Christmas trees, wreaths, garlands, and holiday decorations for resale"></textarea>
                        </div>
                    </div>
                </div>

                <!-- Section 7: Additional Information (NJ = 6, Non-NJ = 7) -->
                <div class="cdi-form-section">
                    <div class="cdi-section-header">
                        <span class="cdi-section-number" id="additional-info-num">6</span>
                        <h2>Additional Information</h2>
                    </div>
                    <div class="cdi-form-grid">
                        <div class="cdi-field cdi-field-full">
                            <label>Products of Interest</label>
                            <div class="cdi-checkbox-group">
                                <?php
                                $products = array( 'Christmas Trees', 'Wreaths', 'Garlands', 'Florals', 'Ribbons & Bows', 'Holiday Ornaments', 'Outdoor Decor', 'Other' );
                                foreach ( $products as $p ) : ?>
                                    <label class="cdi-checkbox-label">
                                        <input type="checkbox" name="products_of_interest[]" value="<?php echo esc_attr( $p ); ?>">
                                        <?php echo esc_html( $p ); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="cdi-field">
                            <label for="estimated_volume">Estimated Annual Purchase Volume</label>
                            <select id="estimated_volume" name="estimated_volume">
                                <option value="">-- Select --</option>
                                <option value="Under $5,000">Under $5,000</option>
                                <option value="$5,000 - $10,000">$5,000 - $10,000</option>
                                <option value="$10,000 - $25,000">$10,000 - $25,000</option>
                                <option value="$25,000 - $50,000">$25,000 - $50,000</option>
                                <option value="$50,000 - $100,000">$50,000 - $100,000</option>
                                <option value="Over $100,000">Over $100,000</option>
                            </select>
                        </div>
                        <div class="cdi-field">
                            <label for="how_heard">How Did You Hear About Us?</label>
                            <select id="how_heard" name="how_heard">
                                <option value="">-- Select --</option>
                                <option value="Google Search">Google Search</option>
                                <option value="Trade Show">Trade Show</option>
                                <option value="Referral">Referral</option>
                                <option value="Social Media">Social Media</option>
                                <option value="Existing Customer">Existing Customer</option>
                                <option value="Advertisement">Advertisement</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="cdi-field cdi-field-full">
                            <label for="notes">Additional Notes / Comments</label>
                            <textarea id="notes" name="notes" rows="4" placeholder="Anything else you'd like us to know..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- Section 8: Compliance & Signature -->
                <div class="cdi-form-section cdi-section-compliance">
                    <div class="cdi-section-header">
                        <span class="cdi-section-number" id="compliance-num">7</span>
                        <h2>Compliance &amp; Signature</h2>
                    </div>

                    <div class="cdi-compliance-checks">
                        <label class="cdi-checkbox-label cdi-checkbox-full">
                            <input type="checkbox" name="newsletter" id="newsletter" value="1">
                            Subscribe to the CDI newsletter for product updates, promotions, and seasonal news.
                        </label>
                        <label class="cdi-checkbox-label cdi-checkbox-full cdi-required-check">
                            <input type="checkbox" name="terms_accepted" id="terms_accepted" value="1" required>
                            I agree to the <a href="/terms-and-conditions/" target="_blank">Terms &amp; Conditions</a> <span class="required-star">*</span>
                        </label>
                        <label class="cdi-checkbox-label cdi-checkbox-full cdi-required-check">
                            <input type="checkbox" name="privacy_accepted" id="privacy_accepted" value="1" required>
                            I agree to the <a href="/privacy-policy/" target="_blank">Privacy Policy</a> <span class="required-star">*</span>
                        </label>
                    </div>

                    <div class="cdi-signature-section">
                        <h3>Digital Signature <span class="required-star">*</span></h3>
                        <p class="cdi-signature-instructions">Please sign in the box below using your mouse or finger (on touch devices).</p>
                        <div class="cdi-signature-container">
                            <canvas id="cdi-signature-canvas" width="600" height="150" aria-label="Signature pad"></canvas>
                            <input type="hidden" name="signature" id="cdi-signature-data" value="">
                            <div class="cdi-signature-actions">
                                <button type="button" id="cdi-clear-signature" class="cdi-btn-clear">Clear Signature</button>
                                <span class="cdi-signature-status" id="cdi-signature-status">Not signed</span>
                            </div>
                        </div>
                        <div class="cdi-field" style="margin-top: 16px;">
                            <label for="typed_name">Type Your Full Name to Confirm <span class="required-star">*</span></label>
                            <input type="text" id="typed_name" name="typed_name" required placeholder="Type your full legal name" autocomplete="name">
                            <small>This serves as your electronic signature confirmation.</small>
                        </div>
                        <div class="cdi-field">
                            <label for="submission_date">Submission Date</label>
                            <input type="text" id="submission_date" name="submission_date" readonly class="cdi-readonly">
                        </div>
                    </div>

                    <!-- Error display -->
                    <div class="cdi-form-errors" id="cdi-form-errors" style="display:none;" role="alert"></div>

                    <div class="cdi-submit-area">
                        <button type="submit" id="cdi-submit-btn" class="cdi-submit-btn">
                            <span class="btn-text">Submit Application</span>
                            <span class="btn-loading" style="display:none;">Submitting...</span>
                        </button>
                        <p class="cdi-submit-note">By submitting this application, you certify that all information provided is accurate and complete.</p>
                    </div>
                </div>

            </form>
        </div>
        <?php
    }

    /**
     * US States list
     */
    private function get_us_states() {
        return array(
            'AL' => 'Alabama', 'AK' => 'Alaska', 'AZ' => 'Arizona', 'AR' => 'Arkansas',
            'CA' => 'California', 'CO' => 'Colorado', 'CT' => 'Connecticut', 'DE' => 'Delaware',
            'FL' => 'Florida', 'GA' => 'Georgia', 'HI' => 'Hawaii', 'ID' => 'Idaho',
            'IL' => 'Illinois', 'IN' => 'Indiana', 'IA' => 'Iowa', 'KS' => 'Kansas',
            'KY' => 'Kentucky', 'LA' => 'Louisiana', 'ME' => 'Maine', 'MD' => 'Maryland',
            'MA' => 'Massachusetts', 'MI' => 'Michigan', 'MN' => 'Minnesota', 'MS' => 'Mississippi',
            'MO' => 'Missouri', 'MT' => 'Montana', 'NE' => 'Nebraska', 'NV' => 'Nevada',
            'NH' => 'New Hampshire', 'NJ' => 'New Jersey', 'NM' => 'New Mexico', 'NY' => 'New York',
            'NC' => 'North Carolina', 'ND' => 'North Dakota', 'OH' => 'Ohio', 'OK' => 'Oklahoma',
            'OR' => 'Oregon', 'PA' => 'Pennsylvania', 'RI' => 'Rhode Island', 'SC' => 'South Carolina',
            'SD' => 'South Dakota', 'TN' => 'Tennessee', 'TX' => 'Texas', 'UT' => 'Utah',
            'VT' => 'Vermont', 'VA' => 'Virginia', 'WA' => 'Washington', 'WV' => 'West Virginia',
            'WI' => 'Wisconsin', 'WY' => 'Wyoming', 'DC' => 'District of Columbia',
        );
    }
}
