<?php
/**
 * API functions for the BookOrder Theme
 * 
 * @package BookOrder
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Register REST API endpoints
 */
function register_bookorder_api_routes()
{
    // Register route for importing a single partner
    register_rest_route('bookorder/v1', '/import-partner', array(
        'methods' => 'POST',
        'callback' => 'import_partner_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for updating a partner
    register_rest_route('bookorder/v1', '/update-partner/(?P<id>\d+)', array(
        'methods' => 'PUT',
        'callback' => 'update_partner_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for adding a contact for business customers
    register_rest_route('bookorder/v1', '/add-contact', array(
        'methods' => 'POST',
        'callback' => 'add_contact_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for searching partners
    register_rest_route('bookorder/v1', '/search-partners', array(
        'methods' => 'GET',
        'callback' => 'search_partners_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for getting website ID from domain name
    register_rest_route('bookorder/v1', '/get-website-id', array(
        'methods' => 'POST',
        'callback' => 'get_website_id_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for updating website active status
    register_rest_route('bookorder/v1', '/update-status', array(
        'methods' => 'POST',
        'callback' => 'update_website_status_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for logging plugin status changes
    register_rest_route('bookorder/v1', '/log-plugin-change', array(
        'methods' => 'POST',
        'callback' => 'log_plugin_change_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for getting services expiring soon or expired
    register_rest_route('bookorder/v1', '/services-expiring', array(
        'methods' => 'GET',
        'callback' => 'get_services_expiring_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for getting pending invoices
    register_rest_route('bookorder/v1', '/invoices-pending', array(
        'methods' => 'GET',
        'callback' => 'get_pending_invoices_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for updating invoice status
    register_rest_route('bookorder/v1', '/update-invoice-status', array(
        'methods' => 'POST',
        'callback' => 'update_invoice_status_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for getting domain management info
    register_rest_route('bookorder/v1', '/domain-management-info', array(
        'methods' => 'GET',
        'callback' => 'get_domain_management_info_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for getting website management info
    register_rest_route('bookorder/v1', '/website-management-info', array(
        'methods' => 'GET',
        'callback' => 'get_website_management_info_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for getting users managed by a partner
    register_rest_route('bookorder/v1', '/partner-managed-users', array(
        'methods' => 'GET',
        'callback' => 'get_partner_managed_users_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for checking remote website status
    register_rest_route('bookorder/v1', '/check-status', array(
        'methods' => 'POST',
        'callback' => 'check_website_status_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for updating domain management info
    register_rest_route('bookorder/v1', '/update-domain-management-info', array(
        'methods' => 'POST',
        'callback' => 'update_domain_management_info_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for updating website management info
    register_rest_route('bookorder/v1', '/update-website-management-info', array(
        'methods' => 'POST',
        'callback' => 'update_website_management_info_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for getting website expiry info (formatted as markdown)
    register_rest_route('bookorder/v1', '/websites-expiry-info', array(
        'methods' => array('GET', 'POST'),
        'callback' => 'get_websites_expiry_info_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for checking website permission
    register_rest_route('bookorder/v1', '/check-website-permission', array(
        'methods' => array('GET', 'POST'),
        'callback' => 'check_website_permission_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for listing managed websites
    register_rest_route('bookorder/v1', '/managed-websites', array(
        'methods' => array('GET', 'POST'),
        'callback' => 'get_managed_websites_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for updating user info
    register_rest_route('bookorder/v1', '/update-user', array(
        'methods' => 'POST',
        'callback' => 'update_user_api',
        'permission_callback' => 'validate_api_key'
    ));

    // Register route for checking domain WHOIS and auto-syncing system domains
    register_rest_route('bookorder/v1', '/check-domain-whois', array(
        'methods' => 'POST',
        'callback' => 'check_domain_whois_api',
        'permission_callback' => 'validate_api_key'
    ));
}
add_action('rest_api_init', 'register_bookorder_api_routes');

/**
 * API key validation function
 * 
 * @param WP_REST_Request $request The request object
 * @return bool True if valid API key, false otherwise
 */
function validate_api_key($request)
{
    // Get API key from request headers
    $api_key = $request->get_header('X-API-KEY');

    if (!$api_key) {
        return false;
    }

    // Define your API key or retrieve it from options
    $valid_api_key = get_option('bookorder_api_key', 'your-secure-api-key-here');

    return $api_key === $valid_api_key;
}


/**
 * API callback function for importing a single partner
 * 
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function import_partner_api($request)
{
    // Get parameters from request
    $params = $request->get_params();

    // Validate required fields
    $required_fields = ['user_code', 'user_type', 'name'];
    foreach ($required_fields as $field) {
        if (empty($params[$field])) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => "Missing required field: {$field}"
                ),
                400
            );
        }
    }

    // Validate user_type
    $valid_user_types = ['INDIVIDUAL', 'BUSINESS', 'PARTNER', 'SUPPLIER'];
    if (!in_array($params['user_type'], $valid_user_types)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Invalid user_type - must be one of: " . implode(', ', $valid_user_types)
            ),
            400
        );
    }

    // Validate email if provided
    if (!empty($params['email']) && !is_email($params['email'])) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Invalid email format"
            ),
            400
        );
    }

    global $wpdb;
    $users_table = $wpdb->prefix . 'im_users';

    // Check if user_code already exists
    $existing = $wpdb->get_var(
        $wpdb->prepare("SELECT COUNT(*) FROM $users_table WHERE user_code = %s", $params['user_code'])
    );

    if ($existing > 0) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "User code '{$params['user_code']}' already exists"
            ),
            400
        );
    }

    // Prepare data for insertion
    $insert_data = array(
        'user_code' => sanitize_text_field($params['user_code']),
        'user_type' => sanitize_text_field($params['user_type']),
        'name' => sanitize_text_field($params['name']),
        'email' => !empty($params['email']) ? sanitize_email($params['email']) : '',
        'phone_number' => !empty($params['phone_number']) ? sanitize_text_field($params['phone_number']) : '',
        'tax_code' => !empty($params['tax_code']) ? sanitize_text_field($params['tax_code']) : '',
        'address' => !empty($params['address']) ? sanitize_text_field($params['address']) : '',
        'notes' => !empty($params['notes']) ? sanitize_text_field($params['notes']) : '',
        'status' => 'ACTIVE'
    );

    // Insert into database
    $result = $wpdb->insert($users_table, $insert_data);

    if ($result) {
        $user_id = $wpdb->insert_id;
        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => "Partner imported successfully",
                'user_id' => $user_id,
                'user_data' => $insert_data
            ),
            201
        );
    } else {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Database error while inserting partner"
            ),
            500
        );
    }
}

/**
 * API callback function for updating partner information
 * 
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function update_partner_api($request)
{
    // Get parameters from request
    $params = $request->get_params();
    $user_id = $request->get_param('id');

    if (!$user_id) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Missing user ID"
            ),
            400
        );
    }

    global $wpdb;
    $users_table = $wpdb->prefix . 'im_users';

    // Check if user exists
    $user = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM $users_table WHERE id = %d", $user_id)
    );

    if (!$user) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "User with ID {$user_id} not found"
            ),
            404
        );
    }

    // Validate user_type if provided
    if (!empty($params['user_type'])) {
        $valid_user_types = ['INDIVIDUAL', 'BUSINESS', 'PARTNER', 'SUPPLIER'];
        if (!in_array($params['user_type'], $valid_user_types)) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => "Invalid user_type - must be one of: " . implode(', ', $valid_user_types)
                ),
                400
            );
        }
    }

    // Validate email if provided
    if (!empty($params['email']) && !is_email($params['email'])) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Invalid email format"
            ),
            400
        );
    }

    // Check if user_code is being updated and if it already exists
    if (!empty($params['user_code']) && $params['user_code'] !== $user->user_code) {
        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $users_table WHERE user_code = %s AND id != %d",
                $params['user_code'],
                $user_id
            )
        );

        if ($existing > 0) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => "User code '{$params['user_code']}' already exists"
                ),
                400
            );
        }
    }

    // Prepare data for update
    $update_data = array();

    // Only update fields that are provided
    if (!empty($params['user_code']))
        $update_data['user_code'] = sanitize_text_field($params['user_code']);
    if (!empty($params['user_type']))
        $update_data['user_type'] = sanitize_text_field($params['user_type']);
    if (!empty($params['name']))
        $update_data['name'] = sanitize_text_field($params['name']);
    if (isset($params['email']))
        $update_data['email'] = sanitize_email($params['email']);
    if (isset($params['phone_number']))
        $update_data['phone_number'] = sanitize_text_field($params['phone_number']);
    if (isset($params['tax_code']))
        $update_data['tax_code'] = sanitize_text_field($params['tax_code']);
    if (isset($params['address']))
        $update_data['address'] = sanitize_text_field($params['address']);
    if (isset($params['notes']))
        $update_data['notes'] = sanitize_text_field($params['notes']);
    if (isset($params['zalo_thread_id']))
        $update_data['zalo_thread_id'] = sanitize_text_field($params['zalo_thread_id']);
    if (isset($params['status']))
        $update_data['status'] = sanitize_text_field($params['status']);

    // If no data was provided to update
    if (empty($update_data)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "No data provided to update"
            ),
            400
        );
    }

    // Update the database
    $result = $wpdb->update(
        $users_table,
        $update_data,
        array('id' => $user_id)
    );

    if ($result !== false) {
        // Get the updated user data (strip sensitive MCP key columns)
        $updated_user = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM $users_table WHERE id = %d", $user_id),
            ARRAY_A
        );
        if (function_exists('im_strip_sensitive_user_fields')) {
            $updated_user = im_strip_sensitive_user_fields($updated_user);
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => "Partner updated successfully",
                'user_id' => $user_id,
                'user_data' => $updated_user
            ),
            200
        );
    } else {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Database error while updating partner"
            ),
            500
        );
    }
}

/**
 * API callback function for updating user information (more generic than update-partner)
 * 
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function update_user_api($request)
{
    $params = $request->get_params();
    $user_id = isset($params['user_id']) ? intval($params['user_id']) : 0;

    if ($user_id <= 0) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Missing or invalid user_id"
            ),
            400
        );
    }

    global $wpdb;
    $users_table = $wpdb->prefix . 'im_users';

    // Check if user exists
    $user = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM $users_table WHERE id = %d", $user_id)
    );

    if (!$user) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "User with ID {$user_id} not found"
            ),
            404
        );
    }

    // Prepare data for update
    $update_data = array();

    // Mapping fields - only update if provided and not null/empty
    $fields_to_update = [
        'user_code'      => 'sanitize_text_field',
        'user_type'      => 'sanitize_text_field',
        'name'           => 'sanitize_text_field',
        'email'          => 'sanitize_email',
        'phone_number'   => 'sanitize_text_field',
        'tax_code'       => 'sanitize_text_field',
        'address'        => 'sanitize_text_field',
        'notes'          => 'sanitize_text_field',
        'zalo_thread_id' => 'sanitize_text_field',
        'status'         => 'sanitize_text_field',
        'company_name'   => 'sanitize_text_field',
        'company_address' => 'sanitize_text_field',
        'invoice_email'  => 'sanitize_email',
        'invoice_phone'  => 'sanitize_text_field',
    ];

    foreach ($fields_to_update as $field => $sanitizer) {
        if (!empty($params[$field])) {
            $update_data[$field] = $sanitizer($params[$field]);
        }
    }

    // Special case for boolean/integer fields that might be 0 but not empty in terms of intent
    if (isset($params['requires_vat_invoice'])) {
        $update_data['requires_vat_invoice'] = $params['requires_vat_invoice'] ? 1 : 0;
    }

    if (empty($update_data)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "No data provided to update"
            ),
            400
        );
    }

    // Update the database
    $result = $wpdb->update(
        $users_table,
        $update_data,
        array('id' => $user_id)
    );

    if ($result !== false) {
        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => "User updated successfully",
                'user_id' => $user_id
            ),
            200
        );
    } else {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Database error while updating user"
            ),
            500
        );
    }
}

/**
 * API callback function for adding a contact for business customers
 * 
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function add_contact_api($request)
{
    // Get parameters from request
    $params = $request->get_params();
    $required_fields = ['owner_user_id', 'full_name'];

    // Handle backward compatibility for user_id -> owner_user_id
    if (!isset($params['owner_user_id']) && isset($params['user_id'])) {
        $params['owner_user_id'] = $params['user_id'];
    }

    foreach ($required_fields as $field) {
        if (empty($params[$field])) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => "Missing required field: {$field}"
                ),
                400
            );
        }
    }

    // Validate email if provided
    if (!empty($params['email']) && !is_email($params['email'])) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Invalid email format"
            ),
            400
        );
    }

    global $wpdb;
    $users_table = $wpdb->prefix . 'im_users';
    $contacts_table = $wpdb->prefix . 'im_contacts';

    // Check if user exists and is a business
    $user = $wpdb->get_row(
        $wpdb->prepare("SELECT * FROM $users_table WHERE id = %d", $params['owner_user_id'])
    );

    if (!$user) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "User with ID {$params['owner_user_id']} not found"
            ),
            404
        );
    }

    if ($user->user_type !== 'BUSINESS') {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Contacts can only be added to BUSINESS user types"
            ),
            400
        );
    }

    // Handle is_primary flag
    $is_primary = isset($params['is_primary']) && $params['is_primary'] ? 1 : 0;

    // If this contact is marked as primary, update all other contacts to not be primary
    if ($is_primary) {
        $wpdb->query($wpdb->prepare(
            "UPDATE $contacts_table SET is_primary = 0 WHERE user_id = %d",
            $params['owner_user_id']
        ));
    }

    // Prepare data for insertion
    $insert_data = array(
        'user_id' => intval($params['owner_user_id']),
        'full_name' => sanitize_text_field($params['full_name']),
        'email' => !empty($params['email']) ? sanitize_email($params['email']) : '',
        'phone_number' => !empty($params['phone_number']) ? sanitize_text_field($params['phone_number']) : '',
        'position' => !empty($params['position']) ? sanitize_text_field($params['position']) : '',
        'is_primary' => $is_primary
    );

    // Insert into database
    $result = $wpdb->insert($contacts_table, $insert_data);

    if ($result) {
        $contact_id = $wpdb->insert_id;
        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => "Contact added successfully",
                'contact_id' => $contact_id,
                'contact_data' => $insert_data
            ),
            201
        );
    } else {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Database error while adding contact"
            ),
            500
        );
    }
}

/**
 * API callback function for searching partners
 * 
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function search_partners_api($request)
{
    // Get search parameters
    $keyword = $request->get_param('keyword');
    $user_type = $request->get_param('user_type');
    $status = $request->get_param('status');
    $page = $request->get_param('page') ? intval($request->get_param('page')) : 1;
    $per_page = $request->get_param('per_page') ? intval($request->get_param('per_page')) : 10;

    // Calculate offset for pagination
    $offset = ($page - 1) * $per_page;

    global $wpdb;
    $users_table = $wpdb->prefix . 'im_users';

    // Start building the query
    $search_query = "SELECT * FROM $users_table WHERE 1=1";
    $count_query = "SELECT COUNT(*) FROM $users_table WHERE 1=1";
    $query_params = array();

    // Add keyword search - search across multiple columns
    if (!empty($keyword)) {
        $search_term = '%' . $wpdb->esc_like($keyword) . '%';
        $search_query .= " AND (name LIKE %s OR user_code LIKE %s OR email LIKE %s OR phone_number LIKE %s OR tax_code LIKE %s OR address LIKE %s)";
        $count_query .= " AND (name LIKE %s OR user_code LIKE %s OR email LIKE %s OR phone_number LIKE %s OR tax_code LIKE %s OR address LIKE %s)";
        array_push($query_params, $search_term, $search_term, $search_term, $search_term, $search_term, $search_term);
    }

    // Filter by user_type if provided
    if (!empty($user_type)) {
        $valid_user_types = ['INDIVIDUAL', 'BUSINESS', 'PARTNER', 'SUPPLIER'];
        if (!in_array($user_type, $valid_user_types)) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => "Invalid user_type - must be one of: " . implode(', ', $valid_user_types)
                ),
                400
            );
        }

        $search_query .= " AND user_type = %s";
        $count_query .= " AND user_type = %s";
        $query_params[] = $user_type;
    }

    // Filter by status if provided
    if (!empty($status)) {
        $valid_statuses = ['ACTIVE', 'INACTIVE', 'DELETED'];
        if (!in_array($status, $valid_statuses)) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => "Invalid status - must be one of: " . implode(', ', $valid_statuses)
                ),
                400
            );
        }

        $search_query .= " AND status = %s";
        $count_query .= " AND status = %s";
        $query_params[] = $status;
    }

    // Get total results count
    $total_results = 0;
    if (!empty($query_params)) {
        $total_results = $wpdb->get_var($wpdb->prepare($count_query, $query_params));
    } else {
        $total_results = $wpdb->get_var($count_query);
    }

    // Add ordering and pagination
    $search_query .= " ORDER BY name ASC LIMIT %d OFFSET %d";
    $query_params[] = $per_page;
    $query_params[] = $offset;

    // Execute search
    $results = array();
    if (!empty($query_params)) {
        $results = $wpdb->get_results($wpdb->prepare($search_query, $query_params), ARRAY_A);
    } else {
        $results = $wpdb->get_results($search_query, ARRAY_A);
    }

    // Calculate pagination metadata
    $total_pages = ceil($total_results / $per_page);

    // Check if we have business users and need to include their contacts
    $include_contacts = $request->get_param('include_contacts');
    if ($include_contacts && !empty($results)) {
        $contacts_table = $wpdb->prefix . 'im_contacts';

        // Get business user IDs
        $business_ids = array();
        foreach ($results as $user) {
            if ($user['user_type'] === 'BUSINESS') {
                $business_ids[] = $user['id'];
            }
        }

        // Fetch contacts for business users
        if (!empty($business_ids)) {
            $placeholders = implode(',', array_fill(0, count($business_ids), '%d'));
            $contacts_query = "SELECT * FROM $contacts_table WHERE user_id IN ($placeholders)";
            $contacts = $wpdb->get_results($wpdb->prepare($contacts_query, $business_ids), ARRAY_A);

            // Organize contacts by user_id
            $contacts_by_user = array();
            foreach ($contacts as $contact) {
                $user_id = $contact['user_id'];
                if (!isset($contacts_by_user[$user_id])) {
                    $contacts_by_user[$user_id] = array();
                }
                $contacts_by_user[$user_id][] = $contact;
            }

            // Add contacts to results
            foreach ($results as &$user) {
                if ($user['user_type'] === 'BUSINESS' && isset($contacts_by_user[$user['id']])) {
                    $user['contacts'] = $contacts_by_user[$user['id']];
                }
            }
        }
    }

    // Strip sensitive MCP key columns from search results
    if (function_exists('im_strip_sensitive_user_fields') && !empty($results)) {
        $results = array_map('im_strip_sensitive_user_fields', $results);
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'total_results' => intval($total_results),
            'total_pages' => $total_pages,
            'current_page' => $page,
            'per_page' => $per_page,
            'results' => $results
        ),
        200
    );
}

/**
 * Function to generate a new API key
 * 
 * @return string The generated API key
 */
function generate_bookorder_api_key()
{
    $api_key = wp_generate_password(32, false);
    update_option('bookorder_api_key', $api_key);
    return $api_key;
}

// OPTIONAL: Add this line to generate an initial API key when the file is first loaded
// If you want to generate a key through an admin interface instead, remove this line
// if (!get_option('bookorder_api_key')) {
//     generate_bookorder_api_key();
// }

/**
 * API callback function for getting website ID from domain name
 * Used by satellite websites to identify themselves during plugin setup
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_website_id_api($request)
{
    global $wpdb;

    // Get domain parameter
    $domain = isset($request['domain']) ? sanitize_text_field($request['domain']) : '';

    if (empty($domain)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Domain name is required'
            ),
            400
        );
    }

    // Clean domain (remove http://, https://, www., trailing slash)
    $domain = preg_replace('#^https?://(www\.)?#', '', $domain);
    $domain = rtrim($domain, '/');

    // Find website by matching domain/subdomain in name
    $websites_table = $wpdb->prefix . 'im_websites';

    // Search for website with name matching the domain/subdomain
    $query = $wpdb->prepare("
        SELECT w.id, w.name
        FROM {$websites_table} w
        WHERE w.name = %s
        AND (w.status IS NULL OR w.status != 'DELETED')
        LIMIT 1
    ", $domain);

    $website = $wpdb->get_row($query);

    if (!$website) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Website not found for domain: ' . $domain
            ),
            404
        );
    }

    // Log the setup request
    error_log("Website ID request: Domain {$domain} -> Website ID {$website->id} ({$website->name})");

    return new WP_REST_Response(
        array(
            'success' => true,
            'website_id' => intval($website->id),
            'website_name' => $website->name
        ),
        200
    );
}

/**
 * API callback function for updating website active_time
 * Called by satellite websites every 5 minutes via WP-Cron
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function update_website_status_api($request)
{
    global $wpdb;

    // Get website_id and website_name parameters
    $website_id = isset($request['website_id']) ? intval($request['website_id']) : 0;
    $website_name = isset($request['website_name']) ? sanitize_text_field($request['website_name']) : '';

    if ($website_id <= 0 && empty($website_name)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Valid website_id or website_name is required'
            ),
            400
        );
    }

    // Check if website exists
    $websites_table = $wpdb->prefix . 'im_websites';
    
    if ($website_id > 0) {
        $website = $wpdb->get_row($wpdb->prepare(
            "SELECT id, name FROM {$websites_table} WHERE id = %d",
            $website_id
        ));
    } else {
        $website = $wpdb->get_row($wpdb->prepare(
            "SELECT id, name FROM {$websites_table} WHERE name = %s AND (status IS NULL OR status != 'DELETED')",
            $website_name
        ));
        if ($website) {
            $website_id = $website->id;
        }
    }

    if (!$website) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Website not found'
            ),
            404
        );
    }

    // Update active_time to current timestamp
    $update_result = $wpdb->update(
        $websites_table,
        array('active_time' => current_time('mysql')),
        array('id' => $website_id),
        array('%s'),
        array('%d')
    );

    if ($update_result === false) {
        error_log("Failed to update active_time for website ID {$website_id}: " . $wpdb->last_error);
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Failed to update status'
            ),
            500
        );
    }

    // Get updated active_time
    $updated_website = $wpdb->get_row($wpdb->prepare(
        "SELECT active_time FROM {$websites_table} WHERE id = %d",
        $website_id
    ));

    // Opportunistically run daily log cleanup if 24h elapsed since last cleanup
    if (function_exists('maybe_run_daily_log_cleanup')) {
        maybe_run_daily_log_cleanup();
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'active_time' => $updated_website->active_time,
            'message' => 'Status updated successfully'
        ),
        200
    );
}

/**
 * API callback function for logging plugin status changes from satellite websites
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function log_plugin_change_api($request)
{
    global $wpdb;

    $plugin_logs_table = $wpdb->prefix . 'im_plugin_activity_logs';
    $websites_table = $wpdb->prefix . 'im_websites';

    // Get input parameters
    $website_id = isset($request['website_id']) ? intval($request['website_id']) : 0;
    $domain = isset($request['domain']) ? sanitize_text_field($request['domain']) : '';
    $action = isset($request['action']) ? sanitize_text_field($request['action']) : '';
    $plugin_slug = isset($request['plugin_slug']) ? sanitize_text_field($request['plugin_slug']) : '';
    $plugin_name = isset($request['plugin_name']) ? sanitize_text_field($request['plugin_name']) : '';
    $plugin_version = isset($request['plugin_version']) ? sanitize_text_field($request['plugin_version']) : null;
    $old_version = isset($request['old_version']) ? sanitize_text_field($request['old_version']) : null;
    $performed_by = isset($request['performed_by']) ? sanitize_text_field($request['performed_by']) : null;
    $ip_address = isset($request['ip_address']) ? sanitize_text_field($request['ip_address']) : null;

    if (empty($action) || empty($plugin_slug)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Action and plugin_slug are required'
            ),
            400
        );
    }

    // Resolve website_id and website_name
    $website_name = '';
    if ($website_id > 0) {
        $website = $wpdb->get_row($wpdb->prepare(
            "SELECT id, name FROM {$websites_table} WHERE id = %d",
            $website_id
        ));
        if ($website) {
            $website_name = $website->name;
        }
    }

    if (empty($website_name) && !empty($domain)) {
        $clean_domain = preg_replace('#^https?://(www\.)?#', '', $domain);
        $clean_domain = rtrim($clean_domain, '/');
        $website = $wpdb->get_row($wpdb->prepare(
            "SELECT id, name FROM {$websites_table} WHERE name LIKE %s AND (status IS NULL OR status != 'DELETED') LIMIT 1",
            '%' . $wpdb->esc_like($clean_domain) . '%'
        ));
        if ($website) {
            $website_id = intval($website->id);
            $website_name = $website->name;
        } else {
            $website_name = $domain;
        }
    }

    if (empty($website_name)) {
        $website_name = 'Website ID ' . $website_id;
    }

    // If client didn't supply IP, try to capture from request
    if (empty($ip_address)) {
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $ip_address = sanitize_text_field($_SERVER['HTTP_CF_CONNECTING_IP']);
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip_list = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip_address = sanitize_text_field(trim($ip_list[0]));
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip_address = sanitize_text_field($_SERVER['REMOTE_ADDR']);
        }
    }

    // Insert log record
    $insert_result = $wpdb->insert(
        $plugin_logs_table,
        array(
            'website_id'     => $website_id,
            'website_name'   => $website_name,
            'action'         => strtoupper($action),
            'plugin_slug'    => $plugin_slug,
            'plugin_name'    => !empty($plugin_name) ? $plugin_name : $plugin_slug,
            'plugin_version' => $plugin_version,
            'old_version'    => $old_version,
            'performed_by'   => $performed_by,
            'ip_address'     => $ip_address,
            'created_at'     => current_time('mysql')
        ),
        array('%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s')
    );

    if ($insert_result === false) {
        error_log("Failed to insert plugin activity log: " . $wpdb->last_error);
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Failed to save log to database'
            ),
            500
        );
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'log_id'  => $wpdb->insert_id,
            'message' => 'Plugin activity logged successfully'
        ),
        200
    );
}

/**
 * API callback function for checking a remote website's status
 * Call the remote website's API to see if it's active and update active_time if so
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function check_website_status_api($request)
{
    global $wpdb;

    // Get website parameter (domain or name)
    $website_input = isset($request['website']) ? sanitize_text_field($request['website']) : '';

    if (empty($website_input)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Website name (domain) is required'
            ),
            400
        );
    }

    // Clean domain (remove protocol, www., trailing slash)
    $domain = preg_replace('#^https?://(www\.)?#', '', $website_input);
    $domain = rtrim($domain, '/');

    // Find website in database by name/domain
    $websites_table = $wpdb->prefix . 'im_websites';
    $website = $wpdb->get_row($wpdb->prepare("
        SELECT id, name
        FROM {$websites_table}
        WHERE name = %s
        AND (status IS NULL OR status != 'DELETED')
        LIMIT 1
    ", $domain));

    if (!$website) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Website not found for: ' . $domain
            ),
            404
        );
    }

    // Call the satellite API (https preferred)
    $api_url = "https://" . $domain . "/wp-json/inova/v1/status";
    
    // Timeout set to 15s to allow for Cloudflare-protected sites or slow responses
    $response = wp_remote_get($api_url, array('timeout' => 15));

    // If HTTPS fails, try HTTP (optional but safer for older systems)
    if (is_wp_error($response)) {
        $api_url = "http://" . $domain . "/wp-json/inova/v1/status";
        $response = wp_remote_get($api_url, array('timeout' => 15));
    }

    if (is_wp_error($response)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Could not connect to website: ' . $response->get_error_message()
            ),
            500
        );
    }

    $http_code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);

    // Clean response body: strip UTF-8 BOM, hidden control chars, whitespace
    $clean_body = preg_replace('/^[\xEF\xBB\xBF\s\r\n\t]+/u', '', trim($body));
    $clean_body = trim($clean_body, "\xEF\xBB\xBF \t\n\r\0\x0B");
    $data = json_decode($clean_body, true);

    $is_status_true = false;
    if (is_array($data) && isset($data['status'])) {
        $is_status_true = ($data['status'] === true || $data['status'] === 'true' || $data['status'] === 1 || $data['status'] === '1');
    }

    if (intval($http_code) === 200 && $is_status_true) {
        // Website is active! Update active_time using the same logic as update_website_status_api
        $current_time = current_time('mysql');
        $update_result = $wpdb->update(
            $websites_table,
            array('active_time' => $current_time),
            array('id' => $website->id),
            array('%s'),
            array('%d')
        );

        if ($update_result === false) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => 'Website is active but failed to update database status'
                ),
                500
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'active_time' => $current_time,
                'message' => 'Website is active and status has been updated'
            ),
            200
        );
    } else {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Website responded negatively or returned an error',
                'http_code' => $http_code,
                'response_data' => $data
            ),
            200 // Success call, but status false
        );
    }
}

/**
 * API callback function for getting services expiring soon or expired
 * Lấy danh sách các dịch vụ (domain, hosting, maintenance) sắp hết hạn hoặc quá hạn
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_services_expiring_api($request)
{
    global $wpdb;

    // Get parameters
    $days_offset = isset($request['days']) ? intval($request['days']) : 0;  // +3 (3 days left), -30 (30 days overdue)
    $service_type = isset($request['service_type']) ? sanitize_text_field($request['service_type']) : '';  // 'domain', 'hosting', 'maintenance', or '' for all
    $page = isset($request['page']) ? max(1, intval($request['page'])) : 1;
    $per_page = isset($request['per_page']) ? intval($request['per_page']) : 20;
    
    // Parse owner_user_id using helper (hỗ trợ mảng, CSV, JSON)
    $owner_user_id_array = im_parse_user_ids($request->get_param('owner_user_id'));

    if ($per_page < 1 || $per_page > 100) {
        $per_page = 20;
    }

    $offset = ($page - 1) * $per_page;
    $today = date('Y-m-d');
    $target_date = date('Y-m-d', strtotime("{$days_offset} days"));

    // Determine date range for filtering
    // days >= 0: Expiring soon (today to future)
    // days < 0: Already expired within N days (past to today)
    if ($days_offset >= 0) {
        $start_date = $today;
        $end_date = $target_date;
    } else {
        $start_date = $target_date;
        $end_date = $today;
    }

    $results = array();
    $websites_table = $wpdb->prefix . 'im_websites';
    $users_table = $wpdb->prefix . 'im_users';

    // Query domains
    if (empty($service_type) || $service_type === 'domain') {
        $domains_table = $wpdb->prefix . 'im_domains';

        $domain_query = "
            SELECT
                d.id,
                d.domain_name,
                d.owner_user_id,
                d.expiry_date,
                u.name AS owner_name,
                d.status,
                'domain' AS service_type,
                w.name AS website_name
            FROM {$domains_table} d
            LEFT JOIN {$users_table} u ON d.owner_user_id = u.id
            LEFT JOIN {$websites_table} w ON w.domain_id = d.id
            WHERE d.status NOT IN ('DELETED')
        ";

        $query_params = array();

        if (!empty($owner_user_id_array)) {
            $placeholders = implode(',', array_fill(0, count($owner_user_id_array), '%d'));
            $domain_query .= " AND d.owner_user_id IN ({$placeholders})";
            $query_params = array_merge($query_params, $owner_user_id_array);
        }

        // Filter by date range (start_date to end_date)
        $domain_query .= " AND d.expiry_date >= %s AND d.expiry_date <= %s";
        $query_params[] = $start_date;
        $query_params[] = $end_date;

        $domain_results = $wpdb->get_results($wpdb->prepare($domain_query, $query_params), ARRAY_A);

        $results = array_merge($results, $domain_results ? $domain_results : array());
    }

    // Query hostings
    if (empty($service_type) || $service_type === 'hosting') {
        $hostings_table = $wpdb->prefix . 'im_hostings';

        $hosting_query = "
            SELECT
                h.id,
                h.hosting_code AS name,
                h.owner_user_id,
                h.expiry_date,
                u.name AS owner_name,
                h.status,
                'hosting' AS service_type,
                w.name AS website_name
            FROM {$hostings_table} h
            LEFT JOIN {$users_table} u ON h.owner_user_id = u.id
            LEFT JOIN {$websites_table} w ON w.hosting_id = h.id
            WHERE h.status NOT IN ('DELETED')
        ";

        $query_params = array();

        if (!empty($owner_user_id_array)) {
            $placeholders = implode(',', array_fill(0, count($owner_user_id_array), '%d'));
            $hosting_query .= " AND h.owner_user_id IN ({$placeholders})";
            $query_params = array_merge($query_params, $owner_user_id_array);
        }

        // Filter by date range (start_date to end_date)
        $hosting_query .= " AND h.expiry_date >= %s AND h.expiry_date <= %s";
        $query_params[] = $start_date;
        $query_params[] = $end_date;

        $hosting_results = $wpdb->get_results($wpdb->prepare($hosting_query, $query_params), ARRAY_A);

        $results = array_merge($results, $hosting_results ? $hosting_results : array());
    }

    // Query maintenance packages
    if (empty($service_type) || $service_type === 'maintenance') {
        $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

        $maintenance_query = "
            SELECT
                m.id,
                m.order_code AS name,
                m.owner_user_id,
                m.expiry_date,
                u.name AS owner_name,
                m.status,
                'maintenance' AS service_type,
                w.name AS website_name
            FROM {$maintenance_table} m
            LEFT JOIN {$users_table} u ON m.owner_user_id = u.id
            LEFT JOIN {$websites_table} w ON w.maintenance_package_id = m.id
            WHERE m.status NOT IN ('DELETED')
        ";

        $query_params = array();

        if (!empty($owner_user_id_array)) {
            $placeholders = implode(',', array_fill(0, count($owner_user_id_array), '%d'));
            $maintenance_query .= " AND m.owner_user_id IN ({$placeholders})";
            $query_params = array_merge($query_params, $owner_user_id_array);
        }

        // Filter by date range (start_date to end_date)
        $maintenance_query .= " AND m.expiry_date >= %s AND m.expiry_date <= %s";
        $query_params[] = $start_date;
        $query_params[] = $end_date;

        $maintenance_results = $wpdb->get_results($wpdb->prepare($maintenance_query, $query_params), ARRAY_A);

        $results = array_merge($results, $maintenance_results ? $maintenance_results : array());
    }

    // Process and Group results by website name
    $grouped_results = array();
    foreach ($results as $item) {
        $website_name = !empty($item['website_name']) ? $item['website_name'] : '';
        
        // If no website linked, use domain name or service name as identifier
        if (empty($website_name)) {
            if ($item['service_type'] === 'domain') {
                $website_name = $item['domain_name'];
            } else {
                $website_name = $item['name'] . ' (Unlinked)';
            }
        }

        if (!isset($grouped_results[$website_name])) {
            $grouped_results[$website_name] = array(
                'website_name' => $website_name,
                'owner_name' => !empty($item['owner_name']) ? $item['owner_name'] : 'N/A',
                'services_list' => array(),
                'expiry_dates' => array()
            );
        }

        // Add service to list for markdown formatting
        $service_label = '';
        switch ($item['service_type']) {
            case 'domain':
                $service_label = 'Dịch vụ tên miền ' . $website_name;
                break;
            case 'hosting':
                $service_label = 'Dịch vụ hosting ' . $website_name;
                break;
            case 'maintenance':
                $service_label = 'Dịch vụ bảo trì ' . $website_name;
                break;
        }
        $grouped_results[$website_name]['services_list'][] = $service_label;
        $grouped_results[$website_name]['expiry_dates'][] = $item['expiry_date'];
    }

    // Finalize grouped objects
    $final_results = array();
    foreach ($grouped_results as $group) {
        // Format services as markdown
        $services_md = '';
        if (!empty($group['services_list'])) {
            $services_md = implode("\n", array_map(function($s) { return "- " . $s; }, $group['services_list']));
        }

        // Handle expiry_date (single or array)
        $unique_dates = array_unique($group['expiry_dates']);
        sort($unique_dates);
        $expiry_date_val = count($unique_dates) === 1 ? reset($unique_dates) : array_values($unique_dates);

        $final_results[] = array(
            'website_name' => $group['website_name'],
            'owner_name' => $group['owner_name'],
            'services' => $services_md,
            'expiry_date' => $expiry_date_val
        );
    }

    $total = count($final_results);

    // Apply pagination to grouped results
    $paginated_results = array_slice($final_results, $offset, $per_page);
    $total_pages = ceil($total / $per_page);

    return new WP_REST_Response(
        array(
            'success' => true,
            'total_results' => $total,
            'total_pages' => $total_pages,
            'current_page' => $page,
            'per_page' => $per_page,
            'days_offset' => $days_offset,
            'target_date' => $target_date,
            'results' => $paginated_results
        ),
        200
    );
}

/**
 * API callback function for getting pending invoices
 * Lấy danh sách các hóa đơn đang chờ thanh toán
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_pending_invoices_api($request)
{
    global $wpdb;

    $invoices_table = $wpdb->prefix . 'im_invoices';
    $users_table = $wpdb->prefix . 'im_users';

    $page = isset($request['page']) ? max(1, intval($request['page'])) : 1;
    $per_page = isset($request['per_page']) ? intval($request['per_page']) : 20;
    
    $today = date('Y-m-d');
    
    // Parse user_ids using helper (hỗ trợ owner_user_id/user_id, mảng, CSV, JSON)
    $user_id_array = im_parse_user_ids($request->get_param('owner_user_id') ?: $request->get_param('user_id'));
    
    $overdue_days = isset($request['overdue_days']) ? intval($request['overdue_days']) : 0;

    if ($per_page < 1 || $per_page > 100) {
        $per_page = 20;
    }

    $offset = ($page - 1) * $per_page;

    // Build query
    $query = "
        SELECT
            i.id,
            i.invoice_code,
            i.user_id,
            i.invoice_date,
            i.due_date,
            i.sub_total,
            i.discount_total,
            i.tax_amount,
            i.total_amount,
            i.paid_amount,
            i.payment_date,
            i.payment_method,
            i.status,
            i.notes,
            i.created_at,
            u.name AS customer_name,
            u.email,
            IF(i.due_date >= %s, 0, DATEDIFF(%s, i.due_date)) AS days_overdue
        FROM {$invoices_table} i
        LEFT JOIN {$users_table} u ON i.user_id = u.id
        WHERE i.status IN ('pending', 'pending_completion')
    ";

    $query_params = array($today, $today);

    // Filter by user_ids if provided
    if (!empty($user_id_array)) {
        $placeholders = implode(',', array_fill(0, count($user_id_array), '%d'));
        $query .= " AND i.user_id IN ({$placeholders})";
        $query_params = array_merge($query_params, $user_id_array);
    }

    // Filter by overdue if specified
    if ($overdue_days > 0) {
        $query .= " AND i.due_date <= DATE_SUB(%s, INTERVAL %d DAY)";
        $query_params[] = $today;
        $query_params[] = $overdue_days;
    }

    // Add ordering and pagination
    $query .= " ORDER BY i.due_date ASC LIMIT %d OFFSET %d";
    $query_params[] = $per_page;
    $query_params[] = $offset;

    // Execute query
    $invoices = $wpdb->get_results($wpdb->prepare($query, $query_params), ARRAY_A);

    // Get invoice items for each invoice
    $invoice_items_table = $wpdb->prefix . 'im_invoice_items';
    $final_results = array();

    foreach ($invoices as $invoice) {
        $items_query = "
            SELECT description, service_type, service_id
            FROM {$invoice_items_table}
            WHERE invoice_id = %d
            ORDER BY id
        ";

        $items = $wpdb->get_results($wpdb->prepare($items_query, $invoice['id']), ARRAY_A);
        
        // Summarize items into markdown
        $items_md = "";
        if (!empty($items)) {
            $items_md = implode("\n", array_map(function($item) {
                // Get linked website names
                $website_names = get_invoice_item_website_names((object)$item);
                $description = $item['description'];
                
                if (!empty($website_names)) {
                    $description .= " cho " . implode(', ', $website_names);
                }
                
                return "- " . $description;
            }, $items));
        }

        $final_results[] = array(
            'invoice_code' => $invoice['invoice_code'],
            'total_amount' => floatval($invoice['total_amount']),
            'due_date' => $invoice['due_date'],
            'customer_name' => $invoice['customer_name'],
            'days_overdue' => intval($invoice['days_overdue']),
            'items' => $items_md,
            'link_invoice' => home_url('/public-invoice/?token=' . urlencode(base64_encode($invoice['id'] . '|' . $invoice['created_at'])))
        );
    }

    // Get total count
    $count_query = "
        SELECT COUNT(*) FROM {$invoices_table} i
        WHERE i.status IN ('pending', 'pending_completion')
    ";

    $count_params = array();

    if (!empty($user_id_array)) {
        $placeholders = implode(',', array_fill(0, count($user_id_array), '%d'));
        $count_query .= " AND i.user_id IN ({$placeholders})";
        $count_params = $user_id_array;
    }

    if ($overdue_days > 0) {
        $count_query .= " AND i.due_date <= DATE_SUB(%s, INTERVAL %d DAY)";
        $count_params[] = $today;
        $count_params[] = $overdue_days;
    }

    $total = $wpdb->get_var($wpdb->prepare($count_query, $count_params));
    $total_pages = ceil($total / $per_page);

    return new WP_REST_Response(
        array(
            'success' => true,
            'total_results' => intval($total),
            'total_pages' => intval($total_pages),
            'current_page' => $page,
            'per_page' => $per_page,
            'results' => $final_results
        ),
        200
    );
}

/**
 * API callback function for updating invoice status
 * Cập nhật trạng thái hóa đơn, nếu là PAID thì cập nhật payment_date, paid_amount, payment_method
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function update_invoice_status_api($request)
{
    global $wpdb;

    $invoices_table = $wpdb->prefix . 'im_invoices';

    $invoice_id = isset($request['invoice_id']) ? intval($request['invoice_id']) : 0;
    $status = isset($request['status']) ? sanitize_text_field($request['status']) : '';
    $payment_date = isset($request['payment_date']) ? sanitize_text_field($request['payment_date']) : null;
    $paid_amount = isset($request['paid_amount']) ? intval($request['paid_amount']) : null;
    $payment_method = isset($request['payment_method']) ? sanitize_text_field($request['payment_method']) : null;

    // Validate required fields
    if ($invoice_id <= 0) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Invoice ID is required'
            ),
            400
        );
    }

    if (empty($status)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Status is required'
            ),
            400
        );
    }

    // Validate status value - convert to lowercase for consistency
    $status = strtolower($status);
    $valid_statuses = array('draft', 'pending', 'pending_completion', 'paid', 'canceled', 'pending_vat');
    if (!in_array($status, $valid_statuses)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => "Invalid status - must be one of: " . implode(', ', $valid_statuses)
            ),
            400
        );
    }

    // Check if invoice exists
    $invoice = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$invoices_table} WHERE id = %d",
        $invoice_id
    ));

    if (!$invoice) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Invoice not found'
            ),
            404
        );
    }

    // Prepare update data
    $update_data = array('status' => $status);
    $update_formats = array('%s');

    // If status is paid or pending_vat, update payment information
    if ($status === 'paid' || $status === 'pending_vat') {
        if (!$payment_date) {
            $payment_date = current_time('mysql');
        }
        if ($paid_amount === null) {
            $paid_amount = $invoice->total_amount;
        }
        // Default payment method is bank transfer if not provided but amount is specified
        if (!$payment_method && $paid_amount > 0) {
            $payment_method = 'chuyển khoản ngân hàng';
        }

        $update_data['payment_date'] = $payment_date;
        $update_data['paid_amount'] = $paid_amount;
        if ($payment_method) {
            $update_data['payment_method'] = $payment_method;
            $update_formats[] = '%s';
        }

        $update_formats[] = '%s';
        $update_formats[] = '%d';
    }

    // Update invoice
    $result = $wpdb->update(
        $invoices_table,
        $update_data,
        array('id' => $invoice_id),
        $update_formats,
        array('%d')
    );

    if ($result === false) {
        error_log("Failed to update invoice ID {$invoice_id}: " . $wpdb->last_error);
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Failed to update invoice status'
            ),
            500
        );
    }
    
    // Set "cancelled" status to all services contained in this invoice if status is canceled
    if ($status === 'canceled' || $status === 'cancelled') {
        if (function_exists('cancel_commissions_for_invoice')) {
            cancel_commissions_for_invoice($invoice_id);
        }
        
        $domains_table = $wpdb->prefix . 'im_domains';
        $hostings_table = $wpdb->prefix . 'im_hostings';
        $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';
        $service_table = $wpdb->prefix . 'im_services';
        $invoice_items_table = $wpdb->prefix . 'im_invoice_items';
        $websites_table = $wpdb->prefix . 'im_websites';
        
        $invoice_items_to_cancel = $wpdb->get_results($wpdb->prepare("
            SELECT service_type, service_id
            FROM $invoice_items_table
            WHERE invoice_id = %d AND service_id IS NOT NULL
        ", $invoice_id));
        
        $affected_website_ids = array();
        
        foreach ($invoice_items_to_cancel as $item) {
            switch ($item->service_type) {
                case 'domain':
                    $wpdb->update($domains_table, array('status' => 'DELETED', 'updated_at' => current_time('mysql')), array('id' => $item->service_id));
                    $affected_website_ids = array_merge($affected_website_ids, $wpdb->get_col($wpdb->prepare("SELECT id FROM $websites_table WHERE domain_id = %d", $item->service_id)));
                    break;
                case 'hosting':
                    $wpdb->update($hostings_table, array('status' => 'DELETED', 'updated_at' => current_time('mysql')), array('id' => $item->service_id));
                    $affected_website_ids = array_merge($affected_website_ids, $wpdb->get_col($wpdb->prepare("SELECT id FROM $websites_table WHERE hosting_id = %d", $item->service_id)));
                    break;
                case 'maintenance':
                    $wpdb->update($maintenance_table, array('status' => 'DELETED', 'updated_at' => current_time('mysql')), array('id' => $item->service_id));
                    $affected_website_ids = array_merge($affected_website_ids, $wpdb->get_col($wpdb->prepare("SELECT id FROM $websites_table WHERE maintenance_package_id = %d", $item->service_id)));
                    break;
                case 'website_service':
                    $wpdb->update($service_table, array('status' => 'CANCELLED', 'updated_at' => current_time('mysql')), array('id' => $item->service_id));
                    break;
            }
        }
        
        // Check and soft delete affected websites
        if (!empty($affected_website_ids)) {
            $affected_website_ids = array_unique($affected_website_ids);
            foreach ($affected_website_ids as $website_id) {
                $website = $wpdb->get_row($wpdb->prepare("SELECT domain_id, hosting_id, maintenance_package_id, status FROM $websites_table WHERE id = %d", $website_id));
                if ($website && $website->status !== 'DELETED') {
                    $has_active_service = false;
                    
                    // Check domain (counts as active if managed by Inova and not DELETED)
                    if ($website->domain_id) {
                        $domain = $wpdb->get_row($wpdb->prepare("SELECT managed_by_inova, status FROM $domains_table WHERE id = %d", $website->domain_id));
                        if ($domain && $domain->managed_by_inova == 1 && $domain->status !== 'DELETED') {
                            $has_active_service = true;
                        }
                    }
                    
                    // Check hosting (counts as active if not DELETED)
                    if (!$has_active_service && $website->hosting_id) {
                        $hosting = $wpdb->get_row($wpdb->prepare("SELECT status FROM $hostings_table WHERE id = %d", $website->hosting_id));
                        if ($hosting && $hosting->status !== 'DELETED') {
                            $has_active_service = true;
                        }
                    }
                    
                    // Check maintenance (counts as active if not DELETED)
                    if (!$has_active_service && $website->maintenance_package_id) {
                        $maintenance = $wpdb->get_row($wpdb->prepare("SELECT status FROM $maintenance_table WHERE id = %d", $website->maintenance_package_id));
                        if ($maintenance && $maintenance->status !== 'DELETED') {
                            $has_active_service = true;
                        }
                    }
                    
                    if (!$has_active_service) {
                        $wpdb->update($websites_table, array('status' => 'DELETED'), array('id' => $website_id));
                    }
                }
            }
        }
    }

    // Get updated invoice
    $updated_invoice = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$invoices_table} WHERE id = %d",
        $invoice_id
    ), ARRAY_A);

    return new WP_REST_Response(
        array(
            'success' => true,
            'message' => 'Invoice status updated successfully',
            'invoice' => $updated_invoice
        ),
        200
    );
}

/**
 * API callback function for getting domain management info
 * Lấy thông tin quản lý domain (management_url, management_username, management_password)
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_domain_management_info_api($request)
{
    global $wpdb;

    $domains_table = $wpdb->prefix . 'im_domains';

    $domain_id = isset($request['domain_id']) ? intval($request['domain_id']) : 0;
    $domain_name = isset($request['domain_name']) ? sanitize_text_field($request['domain_name']) : '';
    $user_ids = im_parse_user_ids($request->get_param('owner_user_id'));

    // Validate - owner_user_id is required for security verification
    if (empty($user_ids)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'owner_user_id is required for security verification'
            ),
            400
        );
    }

    // Validate - at least one parameter required
    if ($domain_id <= 0 && empty($domain_name)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Either domain_id or domain_name is required'
            ),
            400
        );
    }

    $websites_table = $wpdb->prefix . 'im_websites';
    $hostings_table = $wpdb->prefix . 'im_hostings';
    $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';
    $placeholders = implode(',', array_fill(0, count($user_ids), '%d'));

    // Build WHERE clause for identifying domain
    if ($domain_id > 0) {
        $where_domain = "d.id = %d";
        $domain_param = $domain_id;
    } else {
        $where_domain = "d.domain_name = %s";
        $domain_param = $domain_name;
    }

    // Get domain with permission check
    $domain = $wpdb->get_row($wpdb->prepare(
        "SELECT d.id, d.domain_name, d.management_url, d.management_username, d.management_password 
         FROM {$domains_table} d
         LEFT JOIN {$websites_table} w ON w.domain_id = d.id
         LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
         LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
         WHERE ({$where_domain})
         AND (
             d.owner_user_id IN ($placeholders)
             OR w.owner_user_id IN ($placeholders)
             OR h.partner_id IN ($placeholders)
             OR m.partner_id IN ($placeholders)
         )
         LIMIT 1",
        array_merge([$domain_param], $user_ids, $user_ids, $user_ids, $user_ids)
    ), ARRAY_A);

    if (!$domain) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Domain not found or you do not have permission to view it'
            ),
            404
        );
    }

    // Decrypt password if exists
    if (!empty($domain['management_password'])) {
        $domain['management_password'] = im_decrypt_password($domain['management_password']);
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'domain' => $domain
        ),
        200
    );
}

/**
 * API callback function for getting website management info
 * Lấy thông tin quản lý website (admin_url, admin_username, admin_password)
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_website_management_info_api($request)
{
    global $wpdb;

    $websites_table = $wpdb->prefix . 'im_websites';

    $website_id = isset($request['website_id']) ? intval($request['website_id']) : 0;
    $website_name = isset($request['website_name']) ? sanitize_text_field($request['website_name']) : '';
    $user_ids = im_parse_user_ids($request->get_param('owner_user_id'));

    // Validate
    if (empty($user_ids)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'owner_user_id is required for security verification'
            ),
            400
        );
    }

    if ($website_id <= 0 && empty($website_name)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'website_id or website_name is required'
            ),
            400
        );
    }

    $hostings_table = $wpdb->prefix . 'im_hostings';
    $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

    // Build query based on provided parameter
    if ($website_id > 0) {
        $where_website = "w.id = %d";
        $website_param = $website_id;
    } else {
        $where_website = "w.name = %s";
        $website_param = $website_name;
    }

    // Build permission placeholders
    $placeholders = implode(',', array_fill(0, count($user_ids), '%d'));

    // Get website with permission check
    $website = $wpdb->get_row($wpdb->prepare(
        "SELECT w.id, w.name, w.admin_url, w.admin_username, w.admin_password 
         FROM {$websites_table} w
         LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
         LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
         WHERE {$where_website} 
         AND (w.status IS NULL OR w.status != 'DELETED')
         AND (
             w.owner_user_id IN ($placeholders)
             OR h.partner_id IN ($placeholders)
             OR m.partner_id IN ($placeholders)
         )
         LIMIT 1",
        array_merge([$website_param], $user_ids, $user_ids, $user_ids)
    ), ARRAY_A);

    if (!$website) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Website not found or you do not have permission to view it'
            ),
            404
        );
    }

    // Decrypt password if exists
    if (!empty($website['admin_password'])) {
        $website['admin_password'] = im_decrypt_password($website['admin_password']);
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'website' => $website
        ),
        200
    );
}

/**
 * API callback function for getting users managed by a partner
 * Lấy danh sách user_id mà partner đó quản lý
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_partner_managed_users_api($request)
{
    global $wpdb;

    $users_table = $wpdb->prefix . 'im_users';
    $partner_id = isset($request['partner_id']) ? intval($request['partner_id']) : 0;

    // Validate required parameter
    if ($partner_id <= 0) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Missing or invalid required parameter: partner_id'
            ),
            400
        );
    }

    // Get all users managed by this partner
    $query = "
        SELECT id, name, email, user_code, user_type, status
        FROM {$users_table}
        WHERE partner_id = %d
        ORDER BY name ASC
    ";

    $users = $wpdb->get_results($wpdb->prepare($query, $partner_id), ARRAY_A);

    // Extract user IDs and prepend partner_id at the beginning (convert all to integers)
    $managed_user_ids = array_map('intval', array_column($users, 'id'));
    $user_ids = array_merge([$partner_id], $managed_user_ids);

    // Get total count
    $total = count($users);

    return new WP_REST_Response(
        array(
            'success' => true,
            'partner_id' => $partner_id,
            'total_users' => $total,
            'user_ids' => $user_ids,
            'users' => $users
        ),
        200
    );
}

/**
 * API callback function for updating domain management info
 * Cập nhật thông tin quản lý domain (management_url, management_username, management_password)
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function update_domain_management_info_api($request)
{
    global $wpdb;

    $domains_table = $wpdb->prefix . 'im_domains';

    $domain_id = isset($request['domain_id']) ? intval($request['domain_id']) : 0;
    $domain_name = isset($request['domain_name']) ? sanitize_text_field($request['domain_name']) : '';
    $user_ids = im_parse_user_ids($request->get_param('owner_user_id'));

    // Validate - owner_user_id is required for security verification
    if (empty($user_ids)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'owner_user_id is required for security verification'
            ),
            400
        );
    }

    // Validate - at least one parameter required to identify the domain
    if ($domain_id <= 0 && empty($domain_name)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Either domain_id or domain_name is required'
            ),
            400
        );
    }

    // Check permission - User must be the owner of the domain or be a partner managing the domain
    $placeholders = implode(',', array_fill(0, count($user_ids), '%d'));
    
    // Determine where clause for identifying domain
    if ($domain_id > 0) {
        $where_domain = "d.id = %d";
        $domain_param = $domain_id;
    } else {
        $where_domain = "d.domain_name = %s";
        $domain_param = $domain_name;
    }

    $websites_table = $wpdb->prefix . 'im_websites';
    $hostings_table = $wpdb->prefix . 'im_hostings';
    $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

    $check_permission = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) 
         FROM {$domains_table} d
         LEFT JOIN {$websites_table} w ON w.domain_id = d.id
         LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
         LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
         WHERE ({$where_domain})
         AND (
             d.owner_user_id IN ($placeholders)
             OR w.owner_user_id IN ($placeholders)
             OR h.partner_id IN ($placeholders)
             OR m.partner_id IN ($placeholders)
         )",
        array_merge([$domain_param], $user_ids, $user_ids, $user_ids, $user_ids)
    ));

    if (!$check_permission) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Domain not found or you do not have permission to update it'
            ),
            404
        );
    }

    // Prepare update data
    $update_data = array();
    $update_formats = array();

    if (!empty($request['management_url'])) {
        $update_data['management_url'] = sanitize_text_field($request['management_url']);
        $update_formats[] = '%s';
    }

    if (!empty($request['management_username'])) {
        $update_data['management_username'] = sanitize_text_field($request['management_username']);
        $update_formats[] = '%s';
    }

    if (!empty($request['management_password'])) {
        $update_data['management_password'] = im_encrypt_password($request['management_password']);
        $update_formats[] = '%s';
    }

    // Check if there's anything to update
    if (empty($update_data)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'No data provided to update'
            ),
            400
        );
    }

    // Build WHERE clause for update
    $where = array();
    $where_format = array();

    if ($domain_id > 0) {
        $where['id'] = $domain_id;
        $where_format[] = '%d';
    } else {
        $where['domain_name'] = $domain_name;
        $where_format[] = '%s';
    }

    // Update database
    $result = $wpdb->update($domains_table, $update_data, $where, $update_formats, $where_format);

    if ($result === false) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Database error while updating domain info'
            ),
            500
        );
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'message' => 'Domain management info updated successfully'
        ),
        200
    );
}

/**
 * API callback function for updating website management info
 * Cập nhật thông tin quản lý website (admin_url, admin_username, admin_password)
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function update_website_management_info_api($request)
{
    global $wpdb;

    $websites_table = $wpdb->prefix . 'im_websites';

    $website_id = isset($request['website_id']) ? intval($request['website_id']) : 0;
    $website_name = isset($request['website_name']) ? sanitize_text_field($request['website_name']) : '';
    $user_ids = im_parse_user_ids($request->get_param('owner_user_id'));

    // Validate
    if (empty($user_ids)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'owner_user_id is required for security verification'
            ),
            400
        );
    }

    if ($website_id <= 0 && empty($website_name)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'website_id or website_name is required'
            ),
            400
        );
    }

    // Check permission - User must be the owner of the website or be a partner managing it
    $hostings_table = $wpdb->prefix . 'im_hostings';
    $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';
    $placeholders = implode(',', array_fill(0, count($user_ids), '%d'));

    if ($website_id > 0) {
        $where_website = "w.id = %d";
        $website_param = $website_id;
    } else {
        $where_website = "w.name = %s";
        $website_param = $website_name;
    }

    $check_permission = $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) 
         FROM {$websites_table} w
         LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
         LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
         WHERE {$where_website}
         AND (
             w.owner_user_id IN ($placeholders)
             OR h.partner_id IN ($placeholders)
             OR m.partner_id IN ($placeholders)
         )
         AND (w.status IS NULL OR w.status != 'DELETED')",
        array_merge([$website_param], $user_ids, $user_ids, $user_ids)
    ));

    if (!$check_permission) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Website not found or you do not have permission to update it'
            ),
            404
        );
    }

    // Prepare update data
    $update_data = array();
    $update_formats = array();

    if (!empty($request['admin_url'])) {
        $update_data['admin_url'] = sanitize_text_field($request['admin_url']);
        $update_formats[] = '%s';
    }

    if (!empty($request['admin_username'])) {
        $update_data['admin_username'] = sanitize_text_field($request['admin_username']);
        $update_formats[] = '%s';
    }

    if (!empty($request['admin_password'])) {
        $update_data['admin_password'] = im_encrypt_password($request['admin_password']);
        $update_formats[] = '%s';
    }

    // Check if there's anything to update
    if (empty($update_data)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'No data provided to update'
            ),
            400
        );
    }

    // Build WHERE clause for update
    $where = array();
    $where_format = array();

    if ($website_id > 0) {
        $where['id'] = $website_id;
        $where_format[] = '%d';
    } else {
        $where['name'] = $website_name;
        $where_format[] = '%s';
    }

    // Update database
    $result = $wpdb->update($websites_table, $update_data, $where, $update_formats, $where_format);

    if ($result === false) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Database error while updating website info'
            ),
            500
        );
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'message' => 'Website management info updated successfully'
        ),
        200
    );
}

/**
 * API callback function for getting website services expiry info
 * Lấy thông tin thời hạn các dịch vụ của website (trả về định dạng markdown)
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_websites_expiry_info_api($request)
{
    global $wpdb;

    $websites_table = $wpdb->prefix . 'im_websites';
    $domains_table = $wpdb->prefix . 'im_domains';
    $hostings_table = $wpdb->prefix . 'im_hostings';
    $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

    // Get parameters
    $names_param = $request->get_param('website_names');
    $user_ids = im_parse_user_ids($request->get_param('owner_user_id'));

    if (empty($user_ids)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'owner_user_id is required for security verification'
            ),
            400
        );
    }

    if (empty($names_param)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'website_names parameter is required'
            ),
            400
        );
    }

    if (is_string($names_param)) {
        $names = explode(',', $names_param);
    } else {
        $names = $names_param;
    }

    // Clean and filter names
    $names = array_map('trim', (array)$names);
    $names = array_filter($names);

    if (empty($names)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'No valid website names provided'
            ),
            400
        );
    }

    // Prepare SQL placeholders
    $names_placeholders = implode(',', array_fill(0, count($names), '%s'));
    $user_placeholders = implode(',', array_fill(0, count($user_ids), '%d'));

    // Query databases with permission filter
    $query = $wpdb->prepare("
        SELECT 
            w.id,
            w.name as website_name,
            d.domain_name, d.expiry_date as domain_expiry,
            h.hosting_code, h.expiry_date as hosting_expiry,
            m.order_code, m.expiry_date as maintenance_expiry
        FROM {$websites_table} w
        LEFT JOIN {$domains_table} d ON w.domain_id = d.id
        LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
        LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
        WHERE w.name IN ($names_placeholders)
        AND (w.status IS NULL OR w.status != 'DELETED')
        AND (
            w.owner_user_id IN ($user_placeholders)
            OR h.partner_id IN ($user_placeholders)
            OR m.partner_id IN ($user_placeholders)
        )
    ", array_merge($names, $user_ids, $user_ids, $user_ids));

    $rows = $wpdb->get_results($query, ARRAY_A);

    $results = array();
    foreach ($rows as $row) {
        $services_markdown = array();

        // 1. Domain Service
        if (!empty($row['domain_expiry'])) {
            $services_markdown[] = "- Dịch vụ tên miền {$row['website_name']} hết hạn ngày {$row['domain_expiry']}";
        }

        // 2. Hosting Service
        if (!empty($row['hosting_expiry'])) {
            $services_markdown[] = "- Dịch vụ hosting {$row['website_name']} hết hạn ngày {$row['hosting_expiry']}";
        }

        // 3. Maintenance Service
        if (!empty($row['maintenance_expiry'])) {
            $services_markdown[] = "- Dịch vụ bảo trì {$row['website_name']} hết hạn ngày {$row['maintenance_expiry']}";
        }

        $results[] = array(
            'website_name' => $row['website_name'],
            'services' => implode("\n", $services_markdown)
        );
    }

    return new WP_REST_Response(
        array(
            'success' => true,
            'data' => $results
        ),
        200
    );
}

/**
 * API callback function for checking website permission
 * Kiểm tra xem website có thuộc quyền quản lý của một danh sách người dùng hay không
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function check_website_permission_api($request)
{
    global $wpdb;

    $websites_table = $wpdb->prefix . 'im_websites';
    $hostings_table = $wpdb->prefix . 'im_hostings';
    $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

    $website_id = isset($request['website_id']) ? intval($request['website_id']) : 0;
    $website_name = isset($request['website_name']) ? sanitize_text_field($request['website_name']) : '';
    $user_ids = im_parse_user_ids($request->get_param('owner_user_id'));

    // Validate parameters
    if (empty($user_ids)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'owner_user_id parameter is required'
            ),
            400
        );
    }

    if ($website_id <= 0 && empty($website_name)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'website_id or website_name is required'
            ),
            400
        );
    }

    // Build the query to check ownership or management (via partner_id in hosting/maintenance)
    $placeholders = implode(',', array_fill(0, count($user_ids), '%d'));
    
    if ($website_id > 0) {
        $where_website = "w.id = %d";
        $website_param = $website_id;
    } else {
        // Clean website name (remove protocol and trailing slash if mistakenly provided)
        $website_name = preg_replace('#^https?://(www\.)?#', '', $website_name);
        $website_name = rtrim($website_name, '/');
        
        $where_website = "w.name = %s";
        $website_param = $website_name;
    }

    // Query to check matches
    // A website is considered 'permitted' if:
    // 1. Its owner_user_id is in the list
    // 2. OR it is linked to a hosting/maintenance package where the partner_id is in the list
    $query = $wpdb->prepare("
        SELECT COUNT(*) 
        FROM {$websites_table} w
        LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
        LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
        WHERE ({$where_website})
        AND (
            w.owner_user_id IN ($placeholders)
            OR h.partner_id IN ($placeholders)
            OR m.partner_id IN ($placeholders)
        )
        AND (w.status IS NULL OR w.status != 'DELETED')
    ", array_merge([$website_param], $user_ids, $user_ids, $user_ids));

    $count = $wpdb->get_var($query);
}

/**
 * API callback function for listing websites managed by a list of users
 * Trả về mảng tên các website mà user đó sở hữu hoặc quản lý (qua Hosting/Bảo trì)
 *
 * @param WP_REST_Request $request The request object
 * @return WP_REST_Response The response
 */
function get_managed_websites_api($request)
{
    global $wpdb;

    $websites_table = $wpdb->prefix . 'im_websites';
    $hostings_table = $wpdb->prefix . 'im_hostings';
    $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

    $user_ids = im_parse_user_ids($request->get_param('owner_user_id'));

    // Validate parameters
    if (empty($user_ids)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'owner_user_id parameter is required'
            ),
            400
        );
    }

    // Build the query to list websites
    $placeholders = implode(',', array_fill(0, count($user_ids), '%d'));
    
    // Query to get website names
    $query = $wpdb->prepare("
        SELECT DISTINCT w.name
        FROM {$websites_table} w
        LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
        LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
        WHERE (
            w.owner_user_id IN ($placeholders)
            OR h.partner_id IN ($placeholders)
            OR m.partner_id IN ($placeholders)
        )
        AND (w.status IS NULL OR w.status != 'DELETED')
        ORDER BY w.name ASC
    ", array_merge($user_ids, $user_ids, $user_ids));

    $website_names = $wpdb->get_col($query);

    return new WP_REST_Response(
        array(
            'success' => true,
            'total' => count($website_names),
            'websites' => $website_names
        ),
        200
    );
}

/**
 * API handler to check WHOIS information for any domain
 * and auto-update expiry date if domain exists in the system database
 *
 * @param WP_REST_Request $request
 * @return WP_REST_Response
 */
function check_domain_whois_api($request)
{
    $params = $request->get_json_params();
    if (empty($params)) {
        $params = $request->get_params();
    }

    $raw_domain = isset($params['domain']) ? sanitize_text_field($params['domain']) : '';
    $clean_domain = preg_replace('#^https?://#i', '', trim($raw_domain));
    $clean_domain = trim($clean_domain, '/');

    if (empty($clean_domain)) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => 'Tham số domain là bắt buộc và không được để trống.'
            ),
            400
        );
    }

    if (!function_exists('im_lookup_domain_whois_internal')) {
        require_once get_template_directory() . '/includes/ajax-handlers.php';
    }

    $lookup_res = im_lookup_domain_whois_internal($clean_domain);

    if (!$lookup_res['success']) {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => $lookup_res['message'],
                'domain'  => $clean_domain
            ),
            400
        );
    }

    global $wpdb;
    $domains_table = $wpdb->prefix . 'im_domains';

    // Search for domain in system database
    $domain_row = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$domains_table} WHERE domain_name = %s LIMIT 1",
        $clean_domain
    ));

    $is_in_system = !empty($domain_row);
    $is_updated = false;
    $domain_id = $is_in_system ? intval($domain_row->id) : null;
    $old_expiry = $is_in_system ? $domain_row->expiry_date : null;
    $new_expiry = $lookup_res['expiry_date'];
    $current_status = $is_in_system ? $domain_row->status : null;

    if ($is_in_system && !empty($new_expiry)) {
        $update_data = array();

        if ($domain_row->expiry_date !== $new_expiry) {
            $update_data['expiry_date'] = $new_expiry;
            $is_updated = true;
        }

        if (!empty($lookup_res['registration_date']) && empty($domain_row->registration_date)) {
            $update_data['registration_date'] = $lookup_res['registration_date'];
        }

        // If domain was marked EXPIRED and new expiry date is in future, reactivate
        if ($domain_row->status === 'EXPIRED' && strtotime($new_expiry) >= strtotime('today')) {
            $update_data['status'] = 'ACTIVE';
            $current_status = 'ACTIVE';
        }

        if (!empty($update_data)) {
            $wpdb->update(
                $domains_table,
                $update_data,
                array('id' => $domain_id)
            );
        }
    }

    $response_data = array(
        'success'   => true,
        'message'   => $is_in_system 
            ? ($is_updated ? 'Tra cứu WHOIS thành công và đã cập nhật ngày hết hạn mới vào hệ thống.' : 'Tra cứu WHOIS thành công (thông tin khớp với hệ thống).')
            : 'Tra cứu WHOIS thành công (tên miền không thuộc hệ thống quản lý).',
        'domain'    => $clean_domain,
        'provider'  => $lookup_res['provider'],
        'whois_data'=> array(
            'registration_date' => $lookup_res['registration_date'],
            'expiry_date'       => $lookup_res['expiry_date'],
            'registrant'        => $lookup_res['registrant'] ?? '',
            'registrar'         => $lookup_res['registrar'] ?? '',
            'status'            => $lookup_res['status'] ?? '',
            'summary_note'      => $lookup_res['summary_note'] ?? ''
        ),
        'system_domain' => array(
            'is_in_system'   => $is_in_system,
            'domain_id'      => $domain_id,
            'is_updated'     => $is_updated,
            'old_expiry_date'=> $old_expiry,
            'new_expiry_date'=> $new_expiry,
            'current_status' => $current_status
        )
    );

    return new WP_REST_Response($response_data, 200);
}

