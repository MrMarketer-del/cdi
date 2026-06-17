<?php
/**
 * CDI Admin Dashboard
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class CDI_Admin {

    public function init() {
        add_action( 'admin_menu', array( $this, 'register_menus' ) );
        add_action( 'admin_notices', array( $this, 'show_notices' ) );
        add_action( 'admin_init', array( $this, 'handle_bulk_actions' ) );
        add_action( 'wp_ajax_cdi_bulk_action', array( $this, 'handle_ajax_bulk' ) );
        add_action( 'wp_ajax_cdi_delete_application', array( $this, 'handle_delete' ) );
    }

    public function register_menus() {
        add_menu_page(
            'CDI Applications',
            'CDI Applications',
            'manage_options',
            'cdi-applications',
            array( $this, 'render_list_page' ),
            'dashicons-groups',
            30
        );

        add_submenu_page(
            'cdi-applications',
            'All Applications',
            'All Applications',
            'manage_options',
            'cdi-applications',
            array( $this, 'render_list_page' )
        );

        add_submenu_page(
            'cdi-applications',
            'Settings',
            'Settings',
            'manage_options',
            'cdi-settings',
            array( $this, 'render_settings_page' )
        );

        // PDF page (hidden from menu)
        add_submenu_page(
            null,
            'Application PDF',
            'Application PDF',
            'manage_options',
            'cdi-pdf',
            array( $this, 'render_pdf_page' )
        );
    }

    public function show_notices() {
        if ( ! isset( $_GET['page'] ) || strpos( $_GET['page'], 'cdi' ) === false ) return;

        $msg = isset( $_GET['cdi_msg'] ) ? sanitize_text_field( $_GET['cdi_msg'] ) : '';
        if ( ! $msg ) return;

        $messages = array(
            'approve_success'  => array( 'success', 'Application approved and welcome email sent.' ),
            'reject_success'   => array( 'success', 'Application rejected and notification sent.' ),
            'invalid_token'    => array( 'error', 'Invalid or expired action token.' ),
            'settings_saved'   => array( 'success', 'Settings saved.' ),
            'deleted'          => array( 'success', 'Application deleted.' ),
        );

        if ( isset( $messages[ $msg ] ) ) {
            $type = $messages[ $msg ][0];
            $text = $messages[ $msg ][1];
            echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $text ) . '</p></div>';
        }
    }

    /**
     * Render the main applications list page
     */
    public function render_list_page() {
        // Delegate to view page if action=view
        if ( isset( $_GET['action'] ) && $_GET['action'] === 'view' && isset( $_GET['id'] ) ) {
            $this->render_view_page( intval( $_GET['id'] ) );
            return;
        }

        $db      = new CDI_Database();
        $counts  = $db->get_counts();
        $status  = isset( $_GET['status'] ) ? sanitize_text_field( $_GET['status'] ) : '';
        $search  = isset( $_GET['s'] ) ? sanitize_text_field( $_GET['s'] ) : '';
        $paged   = isset( $_GET['paged'] ) ? max( 1, intval( $_GET['paged'] ) ) : 1;

        $result  = $db->get_applications( array(
            'status'   => $status,
            'search'   => $search,
            'page'     => $paged,
            'per_page' => 20,
        ) );

        $apps  = $result['items'];
        $total = $result['total'];
        $pages = $result['pages'];
        ?>
        <div class="wrap cdi-admin-wrap">
            <div class="cdi-admin-header">
                <div class="cdi-admin-brand">
                    <span class="cdi-admin-logo">CDI</span>
                    <div>
                        <h1>Designer Account Applications</h1>
                        <p>Creative Displays &amp; Designs, Inc. &mdash; Wholesale Management</p>
                    </div>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="cdi-stats-grid">
                <div class="cdi-stat-card">
                    <span class="cdi-stat-number"><?php echo intval( $counts['total'] ); ?></span>
                    <span class="cdi-stat-label">Total Applications</span>
                </div>
                <div class="cdi-stat-card cdi-stat-pending">
                    <span class="cdi-stat-number"><?php echo intval( $counts['pending'] ); ?></span>
                    <span class="cdi-stat-label">Pending</span>
                </div>
                <div class="cdi-stat-card cdi-stat-review">
                    <span class="cdi-stat-number"><?php echo intval( $counts['under_review'] ); ?></span>
                    <span class="cdi-stat-label">Under Review</span>
                </div>
                <div class="cdi-stat-card cdi-stat-approved">
                    <span class="cdi-stat-number"><?php echo intval( $counts['approved'] ); ?></span>
                    <span class="cdi-stat-label">Approved</span>
                </div>
                <div class="cdi-stat-card cdi-stat-rejected">
                    <span class="cdi-stat-number"><?php echo intval( $counts['rejected'] ); ?></span>
                    <span class="cdi-stat-label">Rejected</span>
                </div>
            </div>

            <!-- Filters & Search -->
            <div class="cdi-toolbar">
                <div class="cdi-status-tabs">
                    <?php
                    $tab_defs = array(
                        ''             => 'All (' . $counts['total'] . ')',
                        'pending'      => 'Pending (' . $counts['pending'] . ')',
                        'under_review' => 'Under Review (' . $counts['under_review'] . ')',
                        'approved'     => 'Approved (' . $counts['approved'] . ')',
                        'rejected'     => 'Rejected (' . $counts['rejected'] . ')',
                    );
                    foreach ( $tab_defs as $tab_status => $tab_label ) :
                        $active = ( $status === $tab_status ) ? ' active' : '';
                        $url    = admin_url( 'admin.php?page=cdi-applications' . ( $tab_status ? '&status=' . $tab_status : '' ) );
                    ?>
                    <a href="<?php echo esc_url( $url ); ?>" class="cdi-tab<?php echo $active; ?>"><?php echo esc_html( $tab_label ); ?></a>
                    <?php endforeach; ?>
                </div>

                <form method="get" class="cdi-search-form">
                    <input type="hidden" name="page" value="cdi-applications">
                    <?php if ( $status ) : ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?>
                    <input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search by company, name, email, app #..." class="cdi-search-input">
                    <button type="submit" class="cdi-btn cdi-btn-search">Search</button>
                    <?php if ( $search ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=cdi-applications' . ( $status ? '&status=' . $status : '' ) ) ); ?>" class="cdi-btn cdi-btn-clear-search">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Bulk Actions Form -->
            <form method="post" id="cdi-bulk-form">
                <?php wp_nonce_field( 'cdi_bulk_action', 'cdi_bulk_nonce' ); ?>
                <input type="hidden" name="cdi_bulk_action_submit" value="1">

                <div class="cdi-bulk-bar">
                    <select name="bulk_action" id="cdi-bulk-action">
                        <option value="">Bulk Actions</option>
                        <option value="mark_review">Mark as Under Review</option>
                        <option value="delete">Delete Selected</option>
                    </select>
                    <button type="submit" class="cdi-btn cdi-btn-secondary">Apply</button>
                    <span class="cdi-results-count"><?php echo intval( $total ); ?> application<?php echo $total !== 1 ? 's' : ''; ?></span>
                </div>

            <?php if ( empty( $apps ) ) : ?>
                <div class="cdi-empty-state">
                    <div class="cdi-empty-icon">&#128203;</div>
                    <h3>No applications found</h3>
                    <p>
                        <?php if ( $search ) : ?>
                            No applications match your search query.
                        <?php elseif ( $status ) : ?>
                            No <?php echo esc_html( str_replace( '_', ' ', $status ) ); ?> applications.
                        <?php else : ?>
                            No applications have been submitted yet.
                        <?php endif; ?>
                    </p>
                </div>
            <?php else : ?>
                <table class="cdi-applications-table widefat">
                    <thead>
                        <tr>
                            <th class="col-check"><input type="checkbox" id="cdi-check-all"></th>
                            <th>App #</th>
                            <th>Company</th>
                            <th>Contact</th>
                            <th>Email</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $apps as $app ) : ?>
                        <tr class="cdi-app-row cdi-status-<?php echo esc_attr( $app->status ); ?>">
                            <td><input type="checkbox" name="app_ids[]" value="<?php echo intval( $app->id ); ?>"></td>
                            <td class="col-appnum">
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=cdi-applications&action=view&id=' . $app->id ) ); ?>">
                                    <?php echo esc_html( $app->app_number ); ?>
                                </a>
                            </td>
                            <td><?php echo esc_html( $app->company_name ); ?>
                                <?php if ( $app->dba_name ) : ?>
                                    <br><small class="cdi-dba">DBA: <?php echo esc_html( $app->dba_name ); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html( $app->contact_name ); ?></td>
                            <td><a href="mailto:<?php echo esc_attr( $app->email ); ?>"><?php echo esc_html( $app->email ); ?></a></td>
                            <td><span class="cdi-location-badge cdi-location-<?php echo esc_attr( $app->location ); ?>"><?php echo strtoupper( esc_html( $app->location ) ); ?></span></td>
                            <td><?php echo $this->status_badge( $app->status ); ?></td>
                            <td class="col-date">
                                <?php echo esc_html( date( 'M j, Y', strtotime( $app->created_at ) ) ); ?>
                                <br><small><?php echo esc_html( date( 'g:i A', strtotime( $app->created_at ) ) ); ?></small>
                            </td>
                            <td class="col-actions">
                                <a href="<?php echo esc_url( admin_url( 'admin.php?page=cdi-applications&action=view&id=' . $app->id ) ); ?>" class="cdi-action-btn cdi-btn-view">View</a>
                                <?php if ( $app->status === 'pending' || $app->status === 'under_review' ) : ?>
                                <button type="button" class="cdi-action-btn cdi-btn-approve" data-id="<?php echo intval( $app->id ); ?>" data-name="<?php echo esc_attr( $app->company_name ); ?>">Approve</button>
                                <button type="button" class="cdi-action-btn cdi-btn-reject" data-id="<?php echo intval( $app->id ); ?>" data-name="<?php echo esc_attr( $app->company_name ); ?>">Reject</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ( $pages > 1 ) : ?>
                <div class="cdi-pagination">
                    <?php
                    $base_url = admin_url( 'admin.php?page=cdi-applications' . ( $status ? '&status=' . $status : '' ) . ( $search ? '&s=' . urlencode( $search ) : '' ) );
                    for ( $i = 1; $i <= $pages; $i++ ) :
                        $active = ( $i === $paged ) ? ' cdi-page-active' : '';
                        echo '<a href="' . esc_url( $base_url . '&paged=' . $i ) . '" class="cdi-page-btn' . $active . '">' . intval( $i ) . '</a>';
                    endfor;
                    ?>
                </div>
                <?php endif; ?>

            <?php endif; ?>
            </form>
        </div>

        <!-- Approve Modal -->
        <div id="cdi-approve-modal" class="cdi-modal" style="display:none;" role="dialog" aria-modal="true">
            <div class="cdi-modal-overlay"></div>
            <div class="cdi-modal-box">
                <div class="cdi-modal-header cdi-modal-approve-header">
                    <h3>Approve Application</h3>
                    <button class="cdi-modal-close" type="button">&times;</button>
                </div>
                <div class="cdi-modal-body">
                    <p>You are about to <strong>approve</strong> application for: <strong id="approve-company-name"></strong></p>
                    <p>This will create a WordPress user account and send welcome credentials to the applicant.</p>
                    <label for="approve-notes">Internal Notes (optional)</label>
                    <textarea id="approve-notes" class="cdi-modal-textarea" placeholder="Add any notes about this approval..."></textarea>
                </div>
                <div class="cdi-modal-footer">
                    <button type="button" id="cdi-confirm-approve" class="cdi-btn cdi-btn-approve-confirm" data-id="">Approve Application</button>
                    <button type="button" class="cdi-btn cdi-btn-cancel cdi-modal-close-btn">Cancel</button>
                </div>
            </div>
        </div>

        <!-- Reject Modal -->
        <div id="cdi-reject-modal" class="cdi-modal" style="display:none;" role="dialog" aria-modal="true">
            <div class="cdi-modal-overlay"></div>
            <div class="cdi-modal-box">
                <div class="cdi-modal-header cdi-modal-reject-header">
                    <h3>Reject Application</h3>
                    <button class="cdi-modal-close" type="button">&times;</button>
                </div>
                <div class="cdi-modal-body">
                    <p>You are about to <strong>reject</strong> application for: <strong id="reject-company-name"></strong></p>
                    <p>A rejection notification will be sent to the applicant.</p>
                    <label for="reject-notes">Reason / Notes (optional — will be included in rejection email)</label>
                    <textarea id="reject-notes" class="cdi-modal-textarea" placeholder="Reason for rejection (optional)..."></textarea>
                </div>
                <div class="cdi-modal-footer">
                    <button type="button" id="cdi-confirm-reject" class="cdi-btn cdi-btn-reject-confirm" data-id="">Reject Application</button>
                    <button type="button" class="cdi-btn cdi-btn-cancel cdi-modal-close-btn">Cancel</button>
                </div>
            </div>
        </div>

        <!-- Toast notification -->
        <div id="cdi-toast" class="cdi-toast" role="status" aria-live="polite"></div>
        <?php
    }

    /**
     * Render individual application view page
     */
    public function render_view_page( $id ) {
        $db  = new CDI_Database();
        $app = $db->get_application( $id );

        if ( ! $app ) {
            echo '<div class="wrap"><div class="notice notice-error"><p>Application not found.</p></div></div>';
            return;
        }

        $audit_log = $db->get_audit_log( $id );
        $pdf_url   = admin_url( 'admin.php?page=cdi-pdf&id=' . $id );
        $back_url  = admin_url( 'admin.php?page=cdi-applications' );
        ?>
        <div class="wrap cdi-admin-wrap">
            <div class="cdi-view-header">
                <a href="<?php echo esc_url( $back_url ); ?>" class="cdi-back-link">&larr; Back to Applications</a>
                <div class="cdi-view-title">
                    <h1><?php echo esc_html( $app->app_number ); ?></h1>
                    <?php echo $this->status_badge( $app->status ); ?>
                </div>
                <div class="cdi-view-actions">
                    <a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank" class="cdi-btn cdi-btn-pdf">Print / Save PDF</a>
                    <button type="button" class="cdi-btn cdi-btn-resend-confirm" data-id="<?php echo intval( $id ); ?>">Resend Confirmation</button>
                    <button type="button" class="cdi-btn cdi-btn-resend-admin" data-id="<?php echo intval( $id ); ?>">Resend Admin Email</button>
                    <?php if ( in_array( $app->status, array( 'pending', 'under_review' ), true ) ) : ?>
                    <button type="button" class="cdi-btn cdi-btn-approve cdi-btn-lg" data-id="<?php echo intval( $id ); ?>" data-name="<?php echo esc_attr( $app->company_name ); ?>">Approve</button>
                    <button type="button" class="cdi-btn cdi-btn-reject cdi-btn-lg" data-id="<?php echo intval( $id ); ?>" data-name="<?php echo esc_attr( $app->company_name ); ?>">Reject</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="cdi-view-grid">
                <!-- Left: Application Details -->
                <div class="cdi-view-main">

                    <?php $this->view_section( 'Business Information', array(
                        'Company Name'     => $app->company_name,
                        'DBA Name'         => $app->dba_name,
                        'Business Type'    => $app->business_type,
                        'Industry'         => $app->industry,
                        'Years in Business'=> $app->years_in_business,
                        'Website'          => $app->website_url ? '<a href="' . esc_url( $app->website_url ) . '" target="_blank">' . esc_html( $app->website_url ) . '</a>' : '',
                        'Social Media'     => nl2br( esc_html( $app->social_media ) ),
                    ) ); ?>

                    <?php $this->view_section( 'Contact Information', array(
                        'Contact Name' => $app->contact_name,
                        'Email'        => '<a href="mailto:' . esc_attr( $app->email ) . '">' . esc_html( $app->email ) . '</a>',
                        'Phone'        => $app->phone,
                        'Mobile'       => $app->mobile,
                    ) ); ?>

                    <?php $this->view_section( 'Business Address', array(
                        'Address' => $app->address,
                        'City'    => $app->city,
                        'State'   => $app->state,
                        'Country' => $app->country,
                        'Zip'     => $app->zip,
                        'Location Type' => '<span class="cdi-location-badge cdi-location-' . esc_attr( $app->location ) . '">' . strtoupper( esc_html( $app->location ) ) . '</span>',
                    ) ); ?>

                    <?php $this->view_section( 'Business Verification', array(
                        'Tax ID / EIN'              => $app->tax_id,
                        'Resale Certificate'        => $app->resale_certificate,
                        'Business Registration'     => $app->business_reg_number,
                        'License Number'            => $app->license_number,
                    ) ); ?>

                    <?php if ( $app->location === 'nj' ) : ?>
                    <?php $this->view_section( 'NJ ST-3 Certificate', array(
                        'Seller Name'              => $app->st3_seller_name,
                        'Seller Address'           => $app->st3_seller_address,
                        'Taxpayer ID'              => $app->st3_taxpayer_id,
                        'Purchaser Name'           => $app->st3_purchaser_name,
                        'Purchaser Address'        => $app->st3_purchaser_address,
                        'NJ Cert of Authority #'   => $app->st3_cert_authority_number,
                        'Property Description'     => nl2br( esc_html( $app->st3_property_desc ) ),
                    ) ); ?>
                    <?php else : ?>
                    <?php $this->view_section( 'Non-NJ Resale Form', array(
                        'Nature of Property'    => $app->internal_nature,
                        'Property Description'  => $app->internal_property_desc,
                        'Purchase Category'     => $app->internal_purchase_category,
                    ) ); ?>
                    <?php $this->view_section( 'Non-NJ ST-3NR', array(
                        'Seller Name'           => $app->st3nr_seller_name,
                        'Purchaser Name'        => $app->st3nr_purchaser_name,
                        'State of Registration' => $app->st3nr_state,
                        'Registration Number'   => $app->st3nr_reg_number,
                        'Business Type'         => $app->st3nr_business_type,
                        'Description'           => nl2br( esc_html( $app->st3nr_description ) ),
                    ) ); ?>
                    <?php endif; ?>

                    <?php $this->view_section( 'Additional Information', array(
                        'Products of Interest'  => $app->products_of_interest,
                        'Estimated Volume'      => $app->estimated_volume,
                        'How Heard'             => $app->how_heard,
                        'Notes'                 => nl2br( esc_html( $app->notes ) ),
                        'Newsletter'            => $app->newsletter ? 'Yes' : 'No',
                    ) ); ?>

                    <!-- Signature -->
                    <div class="cdi-view-section">
                        <h3>Signature &amp; Compliance</h3>
                        <table class="cdi-view-table">
                            <tr><th>Terms Accepted</th><td><?php echo $app->terms_accepted ? '<span class="cdi-yes">Yes</span>' : '<span class="cdi-no">No</span>'; ?></td></tr>
                            <tr><th>Privacy Accepted</th><td><?php echo $app->privacy_accepted ? '<span class="cdi-yes">Yes</span>' : '<span class="cdi-no">No</span>'; ?></td></tr>
                            <tr><th>Typed Name</th><td><?php echo esc_html( $app->typed_name ); ?></td></tr>
                        </table>
                        <?php if ( ! empty( $app->signature ) ) : ?>
                        <div class="cdi-signature-display">
                            <p><strong>Digital Signature:</strong></p>
                            <img src="<?php echo esc_attr( $app->signature ); ?>" alt="Applicant Signature" class="cdi-sig-img">
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php $this->view_section( 'Technical Information', array(
                        'IP Address'   => $app->ip_address,
                        'Browser'      => $app->browser,
                        'OS'           => $app->os,
                        'Device'       => $app->device_type,
                        'Referrer'     => $app->referrer_url,
                        'Submitted'    => date( 'F j, Y g:i A', strtotime( $app->created_at ) ),
                        'Updated'      => date( 'F j, Y g:i A', strtotime( $app->updated_at ) ),
                        'Approved At'  => $app->approved_at ? date( 'F j, Y g:i A', strtotime( $app->approved_at ) ) : '',
                    ) ); ?>

                    <?php if ( $app->wordpress_user_id ) : ?>
                    <?php
                    $wp_user = get_userdata( $app->wordpress_user_id );
                    $this->view_section( 'WordPress Account', array(
                        'User ID'       => $app->wordpress_user_id,
                        'Username'      => $wp_user ? $wp_user->user_login : 'Unknown',
                        'Customer ID'   => $app->customer_id,
                        'Edit User'     => $wp_user ? '<a href="' . esc_url( admin_url( 'user-edit.php?user_id=' . $app->wordpress_user_id ) ) . '">Edit User Profile</a>' : '',
                    ) ); ?>
                    <?php endif; ?>

                    <?php if ( ! empty( $app->approval_notes ) ) : ?>
                    <div class="cdi-view-section">
                        <h3>Internal Notes</h3>
                        <div class="cdi-notes-display"><?php echo nl2br( esc_html( $app->approval_notes ) ); ?></div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Right: Audit Log -->
                <div class="cdi-view-sidebar">
                    <div class="cdi-audit-card">
                        <h3>Activity Log</h3>
                        <?php if ( ! empty( $audit_log ) ) : ?>
                        <ul class="cdi-audit-log">
                            <?php foreach ( $audit_log as $entry ) : ?>
                            <li class="cdi-audit-entry cdi-audit-<?php echo esc_attr( $this->audit_action_class( $entry->action ) ); ?>">
                                <span class="cdi-audit-dot"></span>
                                <div class="cdi-audit-content">
                                    <span class="cdi-audit-action"><?php echo esc_html( $this->format_audit_action( $entry->action ) ); ?></span>
                                    <span class="cdi-audit-by">by <?php echo esc_html( $entry->performed_by ); ?></span>
                                    <?php if ( $entry->notes ) : ?>
                                    <p class="cdi-audit-notes"><?php echo esc_html( $entry->notes ); ?></p>
                                    <?php endif; ?>
                                    <span class="cdi-audit-time"><?php echo esc_html( date( 'M j, Y g:i A', strtotime( $entry->created_at ) ) ); ?></span>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php else : ?>
                        <p class="cdi-audit-empty">No activity recorded yet.</p>
                        <?php endif; ?>
                    </div>

                    <!-- Quick Status Update -->
                    <?php if ( in_array( $app->status, array( 'pending', 'under_review' ), true ) ) : ?>
                    <div class="cdi-audit-card" style="margin-top:20px;">
                        <h3>Quick Actions</h3>
                        <div class="cdi-quick-status">
                            <p>Update status:</p>
                            <button type="button" class="cdi-btn cdi-btn-status-update cdi-btn-full" data-id="<?php echo intval( $id ); ?>" data-status="under_review">Mark as Under Review</button>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Approve Modal -->
        <div id="cdi-approve-modal" class="cdi-modal" style="display:none;" role="dialog" aria-modal="true">
            <div class="cdi-modal-overlay"></div>
            <div class="cdi-modal-box">
                <div class="cdi-modal-header cdi-modal-approve-header">
                    <h3>Approve Application</h3>
                    <button class="cdi-modal-close" type="button">&times;</button>
                </div>
                <div class="cdi-modal-body">
                    <p>Approve <strong><?php echo esc_html( $app->company_name ); ?></strong>? A WP user account will be created and credentials emailed.</p>
                    <label for="approve-notes">Internal Notes (optional)</label>
                    <textarea id="approve-notes" class="cdi-modal-textarea" placeholder="Add any notes..."></textarea>
                </div>
                <div class="cdi-modal-footer">
                    <button type="button" id="cdi-confirm-approve" class="cdi-btn cdi-btn-approve-confirm" data-id="<?php echo intval( $id ); ?>">Approve Application</button>
                    <button type="button" class="cdi-btn cdi-btn-cancel cdi-modal-close-btn">Cancel</button>
                </div>
            </div>
        </div>

        <!-- Reject Modal -->
        <div id="cdi-reject-modal" class="cdi-modal" style="display:none;" role="dialog" aria-modal="true">
            <div class="cdi-modal-overlay"></div>
            <div class="cdi-modal-box">
                <div class="cdi-modal-header cdi-modal-reject-header">
                    <h3>Reject Application</h3>
                    <button class="cdi-modal-close" type="button">&times;</button>
                </div>
                <div class="cdi-modal-body">
                    <p>Reject <strong><?php echo esc_html( $app->company_name ); ?></strong>?</p>
                    <label for="reject-notes">Reason / Notes (included in email)</label>
                    <textarea id="reject-notes" class="cdi-modal-textarea" placeholder="Reason for rejection..."></textarea>
                </div>
                <div class="cdi-modal-footer">
                    <button type="button" id="cdi-confirm-reject" class="cdi-btn cdi-btn-reject-confirm" data-id="<?php echo intval( $id ); ?>">Reject Application</button>
                    <button type="button" class="cdi-btn cdi-btn-cancel cdi-modal-close-btn">Cancel</button>
                </div>
            </div>
        </div>

        <div id="cdi-toast" class="cdi-toast" role="status" aria-live="polite"></div>
        <?php
    }

    /**
     * Render PDF page
     */
    public function render_pdf_page() {
        $id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
        if ( ! $id || ! current_user_can( 'manage_options' ) ) {
            wp_die( 'Access denied.' );
        }
        $pdf = new CDI_PDF();
        $pdf->render_pdf_page( $id );
        exit;
    }

    /**
     * Render settings page
     */
    public function render_settings_page() {
        if ( isset( $_POST['cdi_settings_submit'] ) ) {
            check_admin_referer( 'cdi_settings' );
            update_option( 'cdi_da_admin_email', sanitize_email( $_POST['admin_email'] ?? '' ) );
            update_option( 'cdi_da_from_email', sanitize_email( $_POST['from_email'] ?? '' ) );
            wp_redirect( add_query_arg( array( 'page' => 'cdi-settings', 'cdi_msg' => 'settings_saved' ), admin_url( 'admin.php' ) ) );
            exit;
        }
        $admin_email = get_option( 'cdi_da_admin_email', CDI_DA_ADMIN_EMAIL );
        $from_email  = get_option( 'cdi_da_from_email', 'noreply@cdi25.com' );
        ?>
        <div class="wrap cdi-admin-wrap">
            <h1>CDI Application Settings</h1>
            <form method="post" class="cdi-settings-form">
                <?php wp_nonce_field( 'cdi_settings' ); ?>
                <table class="form-table">
                    <tr>
                        <th><label for="admin_email">Admin Notification Email</label></th>
                        <td><input type="email" id="admin_email" name="admin_email" value="<?php echo esc_attr( $admin_email ); ?>" class="regular-text">
                        <p class="description">New application notifications will be sent to this address.</p></td>
                    </tr>
                    <tr>
                        <th><label for="from_email">From Email Address</label></th>
                        <td><input type="email" id="from_email" name="from_email" value="<?php echo esc_attr( $from_email ); ?>" class="regular-text">
                        <p class="description">Emails to applicants will be sent from this address.</p></td>
                    </tr>
                </table>
                <input type="hidden" name="cdi_settings_submit" value="1">
                <?php submit_button( 'Save Settings' ); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Handle bulk actions from form POST
     */
    public function handle_bulk_actions() {
        if ( ! isset( $_POST['cdi_bulk_action_submit'] ) ) return;
        check_admin_referer( 'cdi_bulk_action', 'cdi_bulk_nonce' );
        if ( ! current_user_can( 'manage_options' ) ) return;

        $action  = sanitize_text_field( $_POST['bulk_action'] ?? '' );
        $app_ids = array_map( 'intval', $_POST['app_ids'] ?? array() );

        if ( empty( $app_ids ) || empty( $action ) ) return;

        $db = new CDI_Database();

        foreach ( $app_ids as $id ) {
            if ( $action === 'mark_review' ) {
                $db->update_application( $id, array( 'status' => 'under_review' ) );
                $db->add_audit_log( $id, 'status_changed_to_under_review', wp_get_current_user()->user_login, 'Bulk action' );
            } elseif ( $action === 'delete' ) {
                $db->delete_application( $id );
            }
        }

        wp_redirect( admin_url( 'admin.php?page=cdi-applications&cdi_msg=bulk_done' ) );
        exit;
    }

    /**
     * Handle AJAX bulk action
     */
    public function handle_ajax_bulk() {
        check_ajax_referer( 'cdi_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ) );
        }
        $action  = sanitize_text_field( $_POST['bulk_action'] ?? '' );
        $app_ids = array_map( 'intval', $_POST['app_ids'] ?? array() );
        $db      = new CDI_Database();
        $user    = wp_get_current_user();

        foreach ( $app_ids as $id ) {
            if ( $action === 'delete' ) {
                $db->delete_application( $id );
            } elseif ( $action === 'mark_review' ) {
                $db->update_application( $id, array( 'status' => 'under_review' ) );
                $db->add_audit_log( $id, 'status_changed_to_under_review', $user->user_login, 'Bulk action' );
            }
        }
        wp_send_json_success( array( 'message' => count( $app_ids ) . ' applications updated.' ) );
    }

    /**
     * Handle delete AJAX
     */
    public function handle_delete() {
        check_ajax_referer( 'cdi_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Unauthorized' ) );
        }
        $id = intval( $_POST['app_id'] ?? 0 );
        $db = new CDI_Database();
        $db->delete_application( $id );
        wp_send_json_success( array( 'message' => 'Application deleted.' ) );
    }

    /**
     * Output a view section with key-value table
     */
    private function view_section( $title, array $rows ) {
        echo '<div class="cdi-view-section">';
        if ( $title ) echo '<h3>' . esc_html( $title ) . '</h3>';
        echo '<table class="cdi-view-table">';
        foreach ( $rows as $label => $value ) {
            if ( $value === '' || $value === null ) continue;
            echo '<tr><th>' . esc_html( $label ) . '</th><td>' . wp_kses_post( $value ) . '</td></tr>';
        }
        echo '</table></div>';
    }

    /**
     * Status badge HTML
     */
    public function status_badge( $status ) {
        $labels = array(
            'pending'      => 'Pending',
            'under_review' => 'Under Review',
            'approved'     => 'Approved',
            'rejected'     => 'Rejected',
        );
        $label = isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( $status );
        return '<span class="cdi-status-badge cdi-status-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
    }

    private function format_audit_action( $action ) {
        return ucwords( str_replace( '_', ' ', $action ) );
    }

    private function audit_action_class( $action ) {
        if ( strpos( $action, 'approved' ) !== false ) return 'approved';
        if ( strpos( $action, 'rejected' ) !== false ) return 'rejected';
        if ( strpos( $action, 'submitted' ) !== false ) return 'submitted';
        return 'default';
    }
}
