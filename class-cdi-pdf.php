<?php
/**
 * CDI PDF / Printable Application
 *
 * Renders a full-page printable HTML document styled for printing/saving as PDF.
 * No external libraries required — uses browser print functionality.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class CDI_PDF {

    /**
     * Render the printable PDF page (outputs and exits)
     */
    public function render_pdf_page( $app_id ) {
        $db  = new CDI_Database();
        $app = $db->get_application( intval( $app_id ) );

        if ( ! $app ) {
            wp_die( 'Application not found.', 'Not Found', array( 'response' => 404 ) );
        }

        // Set content type to HTML for display/print
        header( 'Content-Type: text/html; charset=utf-8' );
        header( 'X-Robots-Tag: noindex, nofollow' );

        echo $this->generate_html( $app );
        exit;
    }

    /**
     * Generate complete printable HTML
     */
    public function generate_html( $app ) {
        $submitted = date( 'F j, Y', strtotime( $app->created_at ) );
        $approved  = $app->approved_at ? date( 'F j, Y', strtotime( $app->approved_at ) ) : '';

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>CDI Application - <?php echo esc_html( $app->app_number ); ?></title>
<style>
/* Reset & Base */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
html { font-size: 12pt; }
body {
    font-family: 'Times New Roman', Times, serif;
    color: #222;
    background: #fff;
    line-height: 1.5;
}

/* Screen styles */
@media screen {
    body { background: #e8e8e8; padding: 20px; }
    .page { background: white; max-width: 850px; margin: 0 auto; padding: 40px; box-shadow: 0 2px 20px rgba(0,0,0,0.15); margin-bottom: 30px; }
    .print-actions {
        position: fixed; top: 20px; right: 20px; z-index: 100;
        background: #4b5b71; padding: 12px 16px; border-radius: 8px;
        display: flex; gap: 10px;
    }
    .print-actions button, .print-actions a {
        background: #d4af37; color: #333; border: none; padding: 8px 16px;
        border-radius: 4px; cursor: pointer; font-size: 13px; font-weight: bold;
        text-decoration: none; display: inline-block;
    }
    .print-actions a { background: rgba(255,255,255,0.2); color: white; }
}

/* Print styles */
@media print {
    body { background: white; padding: 0; font-size: 10pt; }
    .page { padding: 15mm 18mm; page-break-after: always; }
    .page:last-child { page-break-after: avoid; }
    .print-actions { display: none !important; }
    .no-print { display: none !important; }
    h2 { font-size: 13pt; }
    h3 { font-size: 11pt; }
    table { font-size: 10pt; }
}

/* Header */
.doc-header {
    border-bottom: 3px solid #4b5b71;
    padding-bottom: 16px;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
}
.doc-brand .brand-logo {
    display: inline-block;
    background: #4b5b71;
    color: #d4af37;
    font-size: 22pt;
    font-weight: 900;
    padding: 4px 10px;
    letter-spacing: 3px;
    margin-bottom: 4px;
}
.doc-brand .brand-name {
    display: block;
    font-size: 12pt;
    font-weight: bold;
    color: #4b5b71;
}
.doc-brand .brand-est {
    display: block;
    font-size: 9pt;
    color: #888;
}
.doc-meta { text-align: right; }
.doc-meta .app-number {
    font-size: 16pt;
    font-weight: bold;
    color: #4b5b71;
}
.doc-meta .app-status {
    font-size: 10pt;
    font-weight: bold;
    padding: 3px 10px;
    border-radius: 4px;
    display: inline-block;
    margin-top: 4px;
}
.status-pending { background: #fff3cd; color: #856404; border: 1px solid #ffc107; }
.status-approved { background: #d4edda; color: #155724; border: 1px solid #28a745; }
.status-rejected { background: #f8d7da; color: #721c24; border: 1px solid #dc3545; }
.status-under_review { background: #d1ecf1; color: #0c5460; border: 1px solid #17a2b8; }

/* Document Title */
.doc-title {
    text-align: center;
    margin: 15px 0 20px;
    padding: 12px;
    background: #4b5b71;
    color: white;
}
.doc-title h1 { font-size: 16pt; font-weight: bold; margin: 0; letter-spacing: 1px; }
.doc-title p { font-size: 9pt; margin: 4px 0 0; color: #d4af37; }

/* Sections */
.section { margin-bottom: 18px; }
.section-title {
    background: #4b5b71;
    color: white;
    padding: 6px 10px;
    font-size: 11pt;
    font-weight: bold;
    margin-bottom: 0;
}
.section-body { border: 1px solid #ddd; border-top: none; }

/* Data table */
.data-table { width: 100%; border-collapse: collapse; }
.data-table tr:nth-child(even) { background: #f9f9f9; }
.data-table th {
    width: 180px; text-align: left;
    padding: 6px 10px;
    color: #555; font-weight: bold;
    font-size: 9pt;
    border-right: 1px solid #e0e0e0;
    border-bottom: 1px solid #efefef;
    vertical-align: top;
}
.data-table td {
    padding: 6px 10px;
    font-size: 9.5pt;
    border-bottom: 1px solid #efefef;
    vertical-align: top;
}

/* Signature */
.signature-box {
    border: 2px solid #4b5b71;
    padding: 10px;
    margin: 10px 0;
    text-align: center;
    min-height: 80px;
}
.signature-box img { max-width: 280px; max-height: 80px; }
.signature-label { font-size: 8pt; color: #888; margin-top: 4px; }

/* ST-3 Form */
.st3-box {
    border: 2px solid #4b5b71;
    padding: 12px;
    margin: 10px 0;
}
.st3-title {
    text-align: center;
    font-size: 13pt;
    font-weight: bold;
    color: #4b5b71;
    border-bottom: 1px solid #4b5b71;
    padding-bottom: 6px;
    margin-bottom: 10px;
}
.st3-subtitle { text-align: center; font-size: 9pt; color: #666; margin-bottom: 12px; }

/* Two-column layout */
.two-col { display: flex; gap: 15px; }
.two-col .col { flex: 1; }
.field-line { border-bottom: 1px solid #333; min-height: 24px; margin: 4px 0 12px; padding: 2px 4px; font-size: 10pt; }
.field-label { font-size: 8pt; color: #666; margin-bottom: 2px; }

/* Footer */
.doc-footer {
    border-top: 2px solid #4b5b71;
    padding-top: 10px;
    margin-top: 20px;
    display: flex;
    justify-content: space-between;
    font-size: 8pt;
    color: #888;
}

/* Certification block */
.cert-block {
    border: 1px solid #4b5b71;
    padding: 12px;
    margin: 15px 0;
    background: #f8f9fa;
}
.cert-block p { font-size: 9pt; line-height: 1.6; }

/* Page 2+ header */
.page-header-mini {
    display: flex; justify-content: space-between; align-items: center;
    border-bottom: 2px solid #4b5b71; padding-bottom: 8px; margin-bottom: 15px;
}
.page-header-mini .mini-logo {
    font-size: 11pt; font-weight: bold; color: #4b5b71; letter-spacing: 2px;
}
</style>
</head>
<body>

<!-- Print/Screen Action Bar -->
<div class="print-actions no-print">
    <button onclick="window.print()">Print / Save as PDF</button>
    <a href="javascript:history.back()">&#8592; Back</a>
</div>

<!-- PAGE 1: Application Summary -->
<div class="page">
    <!-- Header -->
    <div class="doc-header">
        <div class="doc-brand">
            <div class="brand-logo">CDI</div>
            <span class="brand-name">Creative Displays &amp; Designs, Inc.</span>
            <span class="brand-est">Est. 1985 &bull; Wholesale Decor Specialists &bull; PO Box 303, Bayville, NJ 08721</span>
        </div>
        <div class="doc-meta">
            <div class="app-number"><?php echo esc_html( $app->app_number ); ?></div>
            <div class="app-status status-<?php echo esc_attr( $app->status ); ?>">
                <?php echo esc_html( ucwords( str_replace( '_', ' ', $app->status ) ) ); ?>
            </div>
            <div style="font-size:9pt;color:#888;margin-top:4px;">Submitted: <?php echo esc_html( $submitted ); ?></div>
            <?php if ( $approved ) : ?>
            <div style="font-size:9pt;color:#155724;">Approved: <?php echo esc_html( $approved ); ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="doc-title">
        <h1>WHOLESALE / DESIGNER ACCOUNT APPLICATION</h1>
        <p>This document serves as an official application record for CDI Creative Displays &amp; Designs, Inc.</p>
    </div>

    <!-- Business Information -->
    <div class="section">
        <div class="section-title">1. Business Information</div>
        <div class="section-body">
            <table class="data-table">
                <?php echo $this->data_row( 'Company Name', $app->company_name ); ?>
                <?php echo $this->data_row( 'DBA Name', $app->dba_name ); ?>
                <?php echo $this->data_row( 'Business Type', $app->business_type ); ?>
                <?php echo $this->data_row( 'Industry', $app->industry ); ?>
                <?php echo $this->data_row( 'Years in Business', $app->years_in_business ); ?>
                <?php echo $this->data_row( 'Website', $app->website_url ); ?>
                <?php echo $this->data_row( 'Social Media', $app->social_media ); ?>
            </table>
        </div>
    </div>

    <!-- Contact Information -->
    <div class="section">
        <div class="section-title">2. Contact Information</div>
        <div class="section-body">
            <table class="data-table">
                <?php echo $this->data_row( 'Contact Name', $app->contact_name ); ?>
                <?php echo $this->data_row( 'Email Address', $app->email ); ?>
                <?php echo $this->data_row( 'Phone', $app->phone ); ?>
                <?php echo $this->data_row( 'Mobile', $app->mobile ); ?>
            </table>
        </div>
    </div>

    <!-- Address -->
    <div class="section">
        <div class="section-title">3. Business Address</div>
        <div class="section-body">
            <table class="data-table">
                <?php echo $this->data_row( 'Street Address', $app->address ); ?>
                <?php echo $this->data_row( 'City', $app->city ); ?>
                <?php echo $this->data_row( 'State', $app->state ); ?>
                <?php echo $this->data_row( 'Country', $app->country ); ?>
                <?php echo $this->data_row( 'Zip Code', $app->zip ); ?>
                <?php echo $this->data_row( 'Customer Type', strtoupper( $app->location ) . ' Customer' ); ?>
            </table>
        </div>
    </div>

    <!-- Verification -->
    <div class="section">
        <div class="section-title">4. Business Verification</div>
        <div class="section-body">
            <table class="data-table">
                <?php echo $this->data_row( 'Tax ID / EIN', $app->tax_id ); ?>
                <?php echo $this->data_row( 'Resale Certificate #', $app->resale_certificate ); ?>
                <?php echo $this->data_row( 'Business Reg. Number', $app->business_reg_number ); ?>
                <?php echo $this->data_row( 'License Number', $app->license_number ); ?>
            </table>
        </div>
    </div>

    <!-- Additional Info -->
    <div class="section">
        <div class="section-title">5. Additional Information</div>
        <div class="section-body">
            <table class="data-table">
                <?php echo $this->data_row( 'Products of Interest', $app->products_of_interest ); ?>
                <?php echo $this->data_row( 'Estimated Annual Volume', $app->estimated_volume ); ?>
                <?php echo $this->data_row( 'How Heard About CDI', $app->how_heard ); ?>
                <?php echo $this->data_row( 'Notes', $app->notes ); ?>
            </table>
        </div>
    </div>

    <div class="doc-footer">
        <span><?php echo esc_html( $app->app_number ); ?> &bull; CDI Creative Displays &amp; Designs, Inc.</span>
        <span>Page 1 of <?php echo $app->location === 'nj' ? '3' : '3'; ?></span>
        <span>www.cdi25.com</span>
    </div>
</div>

<!-- PAGE 2: Tax Forms -->
<div class="page">
    <div class="page-header-mini">
        <span class="mini-logo">CDI</span>
        <span style="font-size:10pt;color:#4b5b71;font-weight:bold;"><?php echo esc_html( $app->app_number ); ?> &mdash; <?php echo esc_html( $app->company_name ); ?></span>
        <span style="font-size:9pt;color:#888;">Page 2</span>
    </div>

    <?php if ( $app->location === 'nj' ) : ?>
    <!-- NJ ST-3 Form -->
    <div class="st3-box">
        <div class="st3-title">STATE OF NEW JERSEY &mdash; DIVISION OF TAXATION</div>
        <div class="st3-title" style="font-size:14pt;margin-top:-8px;">FORM ST-3 &mdash; RESALE CERTIFICATE</div>
        <div class="st3-subtitle">
            This certificate may be used only by a purchaser who holds a valid NJ Certificate of Authority<br>
            for the collection of New Jersey Sales and Use Tax.
        </div>

        <div class="section" style="margin-bottom:15px;">
            <div class="section-title">Seller Information</div>
            <div class="section-body">
                <table class="data-table">
                    <?php echo $this->data_row( 'Seller Name', $app->st3_seller_name ?: 'Creative Displays & Designs, Inc.' ); ?>
                    <?php echo $this->data_row( 'Seller Address', $app->st3_seller_address ?: 'PO Box 303, Bayville, NJ 08721' ); ?>
                    <?php echo $this->data_row( 'NJ Taxpayer ID', $app->st3_taxpayer_id ?: '_________________ (To be completed by seller)' ); ?>
                </table>
            </div>
        </div>

        <div class="section" style="margin-bottom:15px;">
            <div class="section-title">Purchaser Information</div>
            <div class="section-body">
                <table class="data-table">
                    <?php echo $this->data_row( 'Purchaser Business Name', $app->st3_purchaser_name ?: $app->company_name ); ?>
                    <?php echo $this->data_row( 'Purchaser Address', $app->st3_purchaser_address ?: $app->address . ', ' . $app->city . ', ' . $app->state . ' ' . $app->zip ); ?>
                    <?php echo $this->data_row( 'NJ Certificate of Authority #', $app->st3_cert_authority_number ); ?>
                    <?php echo $this->data_row( 'Description of Property for Resale', $app->st3_property_desc ); ?>
                </table>
            </div>
        </div>

        <div class="cert-block">
            <p><strong>CERTIFICATION:</strong> I certify that I am in the business of selling <?php echo esc_html( $app->st3_property_desc ?: '[property description]' ); ?> and that the items of tangible personal property described above which I shall purchase from <em>Creative Displays &amp; Designs, Inc.</em> are purchased for resale in the regular course of my business. I further certify that if any property is used or consumed rather than resold, I will pay the New Jersey Sales and Use Tax directly to the State of New Jersey.</p>
        </div>

        <!-- Signature Line -->
        <div class="two-col" style="margin-top:20px;">
            <div class="col">
                <div class="field-label">Authorized Signature</div>
                <?php if ( ! empty( $app->signature ) ) : ?>
                <img src="<?php echo esc_attr( $app->signature ); ?>" alt="Signature" style="max-height:50px;max-width:250px;border-bottom:1px solid #333;">
                <?php else : ?>
                <div class="field-line" style="margin-top:30px;">&nbsp;</div>
                <?php endif; ?>
            </div>
            <div class="col">
                <div class="field-label">Printed Name &amp; Title</div>
                <div class="field-line"><?php echo esc_html( $app->typed_name ?: $app->contact_name ); ?></div>
            </div>
        </div>
        <div class="two-col">
            <div class="col">
                <div class="field-label">Date</div>
                <div class="field-line"><?php echo esc_html( $submitted ); ?></div>
            </div>
            <div class="col">
                <div class="field-label">NJ Certificate of Authority Number</div>
                <div class="field-line"><?php echo esc_html( $app->st3_cert_authority_number ); ?></div>
            </div>
        </div>
    </div>

    <?php else : ?>
    <!-- Non-NJ Resale Form -->
    <div class="section">
        <div class="section-title">Non-NJ Resale / Tax Exemption Information</div>
        <div class="section-body">
            <table class="data-table">
                <?php echo $this->data_row( 'Nature of Property Purchased', $app->internal_nature ); ?>
                <?php echo $this->data_row( 'Property Description', $app->internal_property_desc ); ?>
                <?php echo $this->data_row( 'Purchase Category', $app->internal_purchase_category ); ?>
            </table>
        </div>
    </div>

    <div class="st3-box" style="margin-top:20px;">
        <div class="st3-title">STATE OF NEW JERSEY &mdash; FORM ST-3NR</div>
        <div class="st3-title" style="font-size:13pt;margin-top:-8px;">RESALE CERTIFICATE FOR NON-NEW JERSEY PURCHASERS</div>
        <div class="st3-subtitle">To be completed by purchasers who are NOT registered for New Jersey Sales Tax</div>

        <div class="section" style="margin-bottom:15px;">
            <div class="section-title">Seller</div>
            <div class="section-body">
                <table class="data-table">
                    <?php echo $this->data_row( 'Seller Name', $app->st3nr_seller_name ?: 'Creative Displays & Designs, Inc.' ); ?>
                </table>
            </div>
        </div>

        <div class="section" style="margin-bottom:15px;">
            <div class="section-title">Purchaser</div>
            <div class="section-body">
                <table class="data-table">
                    <?php echo $this->data_row( 'Purchaser Name', $app->st3nr_purchaser_name ?: $app->company_name ); ?>
                    <?php echo $this->data_row( 'State of Registration', $app->st3nr_state ); ?>
                    <?php echo $this->data_row( 'Registration / Certificate #', $app->st3nr_reg_number ); ?>
                    <?php echo $this->data_row( 'Business Type', $app->st3nr_business_type ); ?>
                    <?php echo $this->data_row( 'Property Description', $app->st3nr_description ); ?>
                </table>
            </div>
        </div>

        <div class="cert-block">
            <p><strong>CERTIFICATION:</strong> I hereby certify that I am registered in the state of <?php echo esc_html( $app->st3nr_state ?: '[State]' ); ?> for sales tax purposes, Registration Number <?php echo esc_html( $app->st3nr_reg_number ?: '[Number]' ); ?>, and that the property purchased from Creative Displays &amp; Designs, Inc. will be resold in the regular course of business. I understand that if the property purchased is used or consumed rather than resold, I am required to remit applicable use tax to my state.</p>
        </div>

        <div class="two-col" style="margin-top:20px;">
            <div class="col">
                <div class="field-label">Authorized Signature</div>
                <?php if ( ! empty( $app->signature ) ) : ?>
                <img src="<?php echo esc_attr( $app->signature ); ?>" alt="Signature" style="max-height:50px;max-width:250px;border-bottom:1px solid #333;">
                <?php else : ?>
                <div class="field-line" style="margin-top:30px;">&nbsp;</div>
                <?php endif; ?>
            </div>
            <div class="col">
                <div class="field-label">Printed Name</div>
                <div class="field-line"><?php echo esc_html( $app->typed_name ?: $app->contact_name ); ?></div>
            </div>
        </div>
        <div class="two-col">
            <div class="col">
                <div class="field-label">Date</div>
                <div class="field-line"><?php echo esc_html( $submitted ); ?></div>
            </div>
            <div class="col">
                <div class="field-label">Title</div>
                <div class="field-line"><?php echo esc_html( $app->business_type ); ?></div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="doc-footer">
        <span><?php echo esc_html( $app->app_number ); ?> &bull; CDI Creative Displays &amp; Designs, Inc.</span>
        <span>Page 2 of 3</span>
        <span>www.cdi25.com</span>
    </div>
</div>

<!-- PAGE 3: Certification & Signature -->
<div class="page">
    <div class="page-header-mini">
        <span class="mini-logo">CDI</span>
        <span style="font-size:10pt;color:#4b5b71;font-weight:bold;"><?php echo esc_html( $app->app_number ); ?> &mdash; <?php echo esc_html( $app->company_name ); ?></span>
        <span style="font-size:9pt;color:#888;">Page 3</span>
    </div>

    <div style="text-align:center;margin-bottom:20px;">
        <h2 style="color:#4b5b71;border-bottom:2px solid #d4af37;padding-bottom:8px;display:inline-block;">Certification &amp; Signature</h2>
    </div>

    <div class="cert-block">
        <p><strong>APPLICANT CERTIFICATION:</strong> By signing below, I hereby certify that all information provided in this Wholesale/Designer Account Application is true, accurate, and complete to the best of my knowledge. I understand that providing false or misleading information may result in the rejection or revocation of my account. I agree to comply with CDI Creative Displays &amp; Designs, Inc.'s terms and conditions for wholesale purchases, including payment terms, minimum order requirements, and resale restrictions.</p>
        <br>
        <p>I further acknowledge that I have read and agree to CDI's Terms &amp; Conditions and Privacy Policy.</p>
    </div>

    <div class="section" style="margin-top:20px;">
        <div class="section-title">Applicant Acknowledgment</div>
        <div class="section-body">
            <table class="data-table">
                <tr><th>Terms &amp; Conditions Accepted</th><td><?php echo $app->terms_accepted ? 'Yes - Accepted' : 'No'; ?></td></tr>
                <tr><th>Privacy Policy Accepted</th><td><?php echo $app->privacy_accepted ? 'Yes - Accepted' : 'No'; ?></td></tr>
                <tr><th>Newsletter</th><td><?php echo $app->newsletter ? 'Yes - Subscribed' : 'No'; ?></td></tr>
                <tr><th>Typed Name (Electronic Signature)</th><td><strong><?php echo esc_html( $app->typed_name ); ?></strong></td></tr>
                <tr><th>Date of Submission</th><td><?php echo esc_html( $submitted ); ?></td></tr>
                <tr><th>IP Address</th><td><?php echo esc_html( $app->ip_address ); ?></td></tr>
            </table>
        </div>
    </div>

    <!-- Signature Display -->
    <div style="margin-top:25px;">
        <strong style="display:block;margin-bottom:8px;color:#4b5b71;">Digital Signature:</strong>
        <?php if ( ! empty( $app->signature ) ) : ?>
        <div class="signature-box">
            <img src="<?php echo esc_attr( $app->signature ); ?>" alt="Applicant Digital Signature" style="max-width:350px;max-height:100px;">
            <div class="signature-label">Electronic signature captured on <?php echo esc_html( $submitted ); ?></div>
        </div>
        <?php else : ?>
        <div class="signature-box">
            <div style="color:#999;font-style:italic;padding-top:25px;">No digital signature captured</div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Signature Line -->
    <table style="width:100%;margin-top:30px;">
        <tr>
            <td style="width:50%;padding-right:20px;">
                <div class="field-label">Authorized Signature</div>
                <div class="field-line" style="margin-top:20px;">&nbsp;</div>
            </td>
            <td style="width:50%;padding-left:20px;">
                <div class="field-label">Printed Name / Title</div>
                <div class="field-line" style="margin-top:20px;"><?php echo esc_html( $app->typed_name ?: $app->contact_name ); ?></div>
            </td>
        </tr>
        <tr>
            <td style="padding-right:20px;padding-top:15px;">
                <div class="field-label">Date</div>
                <div class="field-line"><?php echo esc_html( $submitted ); ?></div>
            </td>
            <td style="padding-left:20px;padding-top:15px;">
                <div class="field-label">Company</div>
                <div class="field-line"><?php echo esc_html( $app->company_name ); ?></div>
            </td>
        </tr>
    </table>

    <?php if ( $app->status === 'approved' && $app->approved_at ) : ?>
    <!-- Admin Approval Block -->
    <div style="margin-top:30px;border:2px solid #2e7d32;padding:15px;border-radius:6px;background:#f0fff0;">
        <strong style="color:#2e7d32;font-size:13pt;">APPROVED</strong>
        <table style="width:100%;margin-top:8px;">
            <tr>
                <td><strong>Approved Date:</strong> <?php echo esc_html( date( 'F j, Y', strtotime( $app->approved_at ) ) ); ?></td>
                <td><strong>Customer ID:</strong> <?php echo esc_html( $app->customer_id ?: $app->app_number ); ?></td>
            </tr>
        </table>
        <?php if ( $app->approval_notes ) : ?>
        <p style="margin-top:8px;font-size:9pt;"><strong>Notes:</strong> <?php echo esc_html( $app->approval_notes ); ?></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="doc-footer" style="margin-top:40px;">
        <span><?php echo esc_html( $app->app_number ); ?> &bull; CDI Creative Displays &amp; Designs, Inc.</span>
        <span>Page 3 of 3</span>
        <span>www.cdi25.com &bull; info@cdi25.com</span>
    </div>
</div>

<script>
// Auto-print if ?print=1
if (window.location.search.indexOf('print=1') !== -1) {
    window.onload = function() { window.print(); };
}
</script>
</body>
</html>
        <?php
        return ob_get_clean();
    }

    /**
     * Helper: render a data table row
     */
    private function data_row( $label, $value ) {
        if ( $value === '' || $value === null ) return '';
        return '<tr><th>' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
    }
}
