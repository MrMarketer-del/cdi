<?php
/**
 * CDI Database Handler
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class CDI_Database {

    private $table;
    private $audit_table;

    public function __construct() {
        global $wpdb;
        $this->table       = $wpdb->prefix . 'cdi_applications';
        $this->audit_table = $wpdb->prefix . 'cdi_audit_log';
    }

    /**
     * Create/upgrade database tables using dbDelta
     */
    public static function create_tables() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $table           = $wpdb->prefix . 'cdi_applications';
        $audit_table     = $wpdb->prefix . 'cdi_audit_log';

        $sql_applications = "CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  app_number varchar(20) NOT NULL DEFAULT '',
  status enum('pending','under_review','approved','rejected') NOT NULL DEFAULT 'pending',
  company_name varchar(200) NOT NULL DEFAULT '',
  dba_name varchar(200) NOT NULL DEFAULT '',
  business_type varchar(100) NOT NULL DEFAULT '',
  industry varchar(100) NOT NULL DEFAULT '',
  years_in_business varchar(20) NOT NULL DEFAULT '',
  website_url varchar(300) NOT NULL DEFAULT '',
  social_media text NOT NULL,
  contact_name varchar(150) NOT NULL DEFAULT '',
  email varchar(200) NOT NULL DEFAULT '',
  phone varchar(50) NOT NULL DEFAULT '',
  mobile varchar(50) NOT NULL DEFAULT '',
  address varchar(300) NOT NULL DEFAULT '',
  city varchar(100) NOT NULL DEFAULT '',
  state varchar(100) NOT NULL DEFAULT '',
  country varchar(100) NOT NULL DEFAULT 'USA',
  zip varchar(20) NOT NULL DEFAULT '',
  tax_id varchar(50) NOT NULL DEFAULT '',
  resale_certificate varchar(100) NOT NULL DEFAULT '',
  business_reg_number varchar(100) NOT NULL DEFAULT '',
  license_number varchar(100) NOT NULL DEFAULT '',
  products_of_interest text NOT NULL,
  estimated_volume varchar(100) NOT NULL DEFAULT '',
  how_heard varchar(200) NOT NULL DEFAULT '',
  notes text NOT NULL,
  location varchar(10) NOT NULL DEFAULT '',
  st3_seller_name varchar(200) NOT NULL DEFAULT '',
  st3_seller_address varchar(300) NOT NULL DEFAULT '',
  st3_taxpayer_id varchar(50) NOT NULL DEFAULT '',
  st3_purchaser_name varchar(200) NOT NULL DEFAULT '',
  st3_purchaser_address text NOT NULL,
  st3_cert_authority_number varchar(100) NOT NULL DEFAULT '',
  st3_property_desc text NOT NULL,
  st3nr_seller_name varchar(200) NOT NULL DEFAULT '',
  st3nr_purchaser_name varchar(200) NOT NULL DEFAULT '',
  st3nr_state varchar(100) NOT NULL DEFAULT '',
  st3nr_reg_number varchar(100) NOT NULL DEFAULT '',
  st3nr_business_type varchar(100) NOT NULL DEFAULT '',
  st3nr_description text NOT NULL,
  internal_nature text NOT NULL,
  internal_property_desc text NOT NULL,
  internal_purchase_category varchar(100) NOT NULL DEFAULT '',
  newsletter tinyint(1) NOT NULL DEFAULT 0,
  signature longtext NOT NULL,
  terms_accepted tinyint(1) NOT NULL DEFAULT 0,
  privacy_accepted tinyint(1) NOT NULL DEFAULT 0,
  typed_name varchar(100) NOT NULL DEFAULT '',
  ip_address varchar(45) NOT NULL DEFAULT '',
  user_agent text NOT NULL,
  browser varchar(100) NOT NULL DEFAULT '',
  os varchar(100) NOT NULL DEFAULT '',
  device_type varchar(50) NOT NULL DEFAULT '',
  referrer_url text NOT NULL,
  wordpress_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  customer_id varchar(30) NOT NULL DEFAULT '',
  approval_token varchar(64) NOT NULL DEFAULT '',
  approval_token_expires datetime DEFAULT NULL,
  approval_token_used tinyint(1) NOT NULL DEFAULT 0,
  rejection_token varchar(64) NOT NULL DEFAULT '',
  rejection_token_expires datetime DEFAULT NULL,
  rejection_token_used tinyint(1) NOT NULL DEFAULT 0,
  approval_notes text NOT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  approved_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY app_number (app_number),
  KEY status (status),
  KEY email (email),
  KEY approval_token (approval_token),
  KEY rejection_token (rejection_token),
  KEY created_at (created_at)
) $charset_collate;";

        $sql_audit = "CREATE TABLE {$audit_table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  app_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(100) NOT NULL DEFAULT '',
  performed_by varchar(100) NOT NULL DEFAULT '',
  notes text NOT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  KEY app_id (app_id),
  KEY created_at (created_at)
) $charset_collate;";

        dbDelta( $sql_applications );
        dbDelta( $sql_audit );

        update_option( 'cdi_da_db_version', CDI_DA_VERSION );
    }

    /**
     * Generate next application number
     */
    public function generate_app_number() {
        global $wpdb;
        $year = date( 'Y' );
        $prefix = 'CDI-' . $year . '-';

        // Get max number for this year
        $max = $wpdb->get_var( $wpdb->prepare(
            "SELECT MAX(CAST(SUBSTRING(app_number, %d) AS UNSIGNED)) FROM {$this->table} WHERE app_number LIKE %s",
            strlen( $prefix ) + 1,
            $prefix . '%'
        ) );

        $next = intval( $max ) + 1;
        return $prefix . str_pad( $next, 4, '0', STR_PAD_LEFT );
    }

    /**
     * Insert a new application
     */
    public function insert_application( array $data ) {
        global $wpdb;

        $app_number = $this->generate_app_number();
        $now        = current_time( 'mysql' );

        // Generate tokens
        $approval_token   = bin2hex( random_bytes( 32 ) );
        $rejection_token  = bin2hex( random_bytes( 32 ) );
        $token_expires    = date( 'Y-m-d H:i:s', strtotime( '+7 days' ) );

        $row = array_merge( array(
            'app_number'              => $app_number,
            'status'                  => 'pending',
            'social_media'            => '',
            'notes'                   => '',
            'products_of_interest'    => '',
            'how_heard'               => '',
            'st3_seller_name'         => '',
            'st3_seller_address'      => '',
            'st3_taxpayer_id'         => '',
            'st3_purchaser_name'      => '',
            'st3_purchaser_address'   => '',
            'st3_cert_authority_number' => '',
            'st3_property_desc'       => '',
            'st3nr_seller_name'       => '',
            'st3nr_purchaser_name'    => '',
            'st3nr_state'             => '',
            'st3nr_reg_number'        => '',
            'st3nr_business_type'     => '',
            'st3nr_description'       => '',
            'internal_nature'         => '',
            'internal_property_desc'  => '',
            'internal_purchase_category' => '',
            'signature'               => '',
            'approval_notes'          => '',
            'user_agent'              => '',
            'referrer_url'            => '',
        ), $data, array(
            'approval_token'          => $approval_token,
            'approval_token_expires'  => $token_expires,
            'approval_token_used'     => 0,
            'rejection_token'         => $rejection_token,
            'rejection_token_expires' => $token_expires,
            'rejection_token_used'    => 0,
            'created_at'              => $now,
            'updated_at'              => $now,
        ) );

        // Sanitize signature (allow base64)
        if ( isset( $row['signature'] ) && strlen( $row['signature'] ) > 0 ) {
            // Keep as-is but limit size
            if ( strlen( $row['signature'] ) > 500000 ) {
                $row['signature'] = '';
            }
        }

        $result = $wpdb->insert( $this->table, $row );

        if ( $result === false ) {
            return false;
        }

        return $wpdb->insert_id;
    }

    /**
     * Get single application
     */
    public function get_application( $id ) {
        global $wpdb;
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE id = %d",
            intval( $id )
        ) );
    }

    /**
     * Get application by token
     */
    public function get_application_by_token( $token, $type = 'approval' ) {
        global $wpdb;
        $token  = sanitize_text_field( $token );
        $column = ( $type === 'approval' ) ? 'approval_token' : 'rejection_token';
        return $wpdb->get_row( $wpdb->prepare(
            "SELECT * FROM {$this->table} WHERE {$column} = %s LIMIT 1",
            $token
        ) );
    }

    /**
     * Update application
     */
    public function update_application( $id, array $data ) {
        global $wpdb;
        $data['updated_at'] = current_time( 'mysql' );
        return $wpdb->update(
            $this->table,
            $data,
            array( 'id' => intval( $id ) )
        );
    }

    /**
     * Get list of applications with filters
     */
    public function get_applications( array $args = array() ) {
        global $wpdb;

        $defaults = array(
            'status'   => '',
            'search'   => '',
            'page'     => 1,
            'per_page' => 20,
            'orderby'  => 'created_at',
            'order'    => 'DESC',
        );
        $args = wp_parse_args( $args, $defaults );

        $where  = array( '1=1' );
        $values = array();

        if ( ! empty( $args['status'] ) ) {
            $where[]  = 'status = %s';
            $values[] = $args['status'];
        }

        if ( ! empty( $args['search'] ) ) {
            $search   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
            $where[]  = '(company_name LIKE %s OR contact_name LIKE %s OR email LIKE %s OR app_number LIKE %s)';
            $values[] = $search;
            $values[] = $search;
            $values[] = $search;
            $values[] = $search;
        }

        $where_sql = implode( ' AND ', $where );

        // Orderby whitelist
        $allowed_orderby = array( 'id', 'app_number', 'company_name', 'status', 'created_at', 'approved_at' );
        $orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
        $order           = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

        $per_page = max( 1, intval( $args['per_page'] ) );
        $offset   = ( max( 1, intval( $args['page'] ) ) - 1 ) * $per_page;

        $count_sql = "SELECT COUNT(*) FROM {$this->table} WHERE {$where_sql}";
        $rows_sql  = "SELECT * FROM {$this->table} WHERE {$where_sql} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";

        if ( ! empty( $values ) ) {
            $total = $wpdb->get_var( $wpdb->prepare( $count_sql, ...$values ) );
            $rows  = $wpdb->get_results( $wpdb->prepare( $rows_sql, ...array_merge( $values, array( $per_page, $offset ) ) ) );
        } else {
            $total = $wpdb->get_var( $count_sql );
            $rows  = $wpdb->get_results( $wpdb->prepare( $rows_sql, $per_page, $offset ) );
        }

        return array(
            'items' => $rows ?: array(),
            'total' => intval( $total ),
            'pages' => ceil( intval( $total ) / $per_page ),
        );
    }

    /**
     * Get application counts by status
     */
    public function get_counts() {
        global $wpdb;
        $rows = $wpdb->get_results(
            "SELECT status, COUNT(*) as cnt FROM {$this->table} GROUP BY status"
        );

        $counts = array(
            'total'        => 0,
            'pending'      => 0,
            'under_review' => 0,
            'approved'     => 0,
            'rejected'     => 0,
        );

        foreach ( $rows as $row ) {
            $counts[ $row->status ] = intval( $row->cnt );
            $counts['total']       += intval( $row->cnt );
        }

        return $counts;
    }

    /**
     * Check if email already has an application
     */
    public function email_exists( $email ) {
        global $wpdb;
        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$this->table} WHERE email = %s LIMIT 1",
            sanitize_email( $email )
        ) );
    }

    /**
     * Add audit log entry
     */
    public function add_audit_log( $app_id, $action, $performed_by = '', $notes = '' ) {
        global $wpdb;
        if ( empty( $performed_by ) ) {
            $user = wp_get_current_user();
            $performed_by = $user->ID ? $user->user_login : 'system';
        }
        return $wpdb->insert( $this->audit_table, array(
            'app_id'       => intval( $app_id ),
            'action'       => sanitize_text_field( $action ),
            'performed_by' => sanitize_text_field( $performed_by ),
            'notes'        => sanitize_textarea_field( $notes ),
            'created_at'   => current_time( 'mysql' ),
        ) );
    }

    /**
     * Get audit log for an application
     */
    public function get_audit_log( $app_id ) {
        global $wpdb;
        return $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$this->audit_table} WHERE app_id = %d ORDER BY created_at ASC",
            intval( $app_id )
        ) );
    }

    /**
     * Delete application (admin use)
     */
    public function delete_application( $id ) {
        global $wpdb;
        $wpdb->delete( $this->audit_table, array( 'app_id' => intval( $id ) ) );
        return $wpdb->delete( $this->table, array( 'id' => intval( $id ) ) );
    }
}
