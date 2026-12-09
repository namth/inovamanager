<?php
/**
 * Inova Manager MCP (Model Context Protocol) Server
 * 
 * Provides an MCP Server endpoint directly inside WordPress, exposing existing
 * Inova Manager REST APIs as standardized MCP Tools for AI Agents (Claude Desktop,
 * Cursor, Antigravity, Cline, etc.).
 * 
 * Endpoints:
 * - POST /wp-json/inova-mcp/v1/rpc      (JSON-RPC 2.0 direct streamable HTTP)
 * - GET  /wp-json/inova-mcp/v1/sse      (SSE connection endpoint)
 * - POST /wp-json/inova-mcp/v1/messages (SSE message receiver)
 * - GET  /wp-json/inova-mcp/v1/tools    (Tool inspection helper)
 * 
 * @package InovaManager
 */

if (!defined('ABSPATH')) {
    exit;
}

class Inova_MCP_Server
{
    const PROTOCOL_VERSION = '2024-11-05';
    const SERVER_NAME = 'inova-manager-mcp';
    const SERVER_VERSION = '1.0.0';

    /**
     * Current authenticated MCP context for the active HTTP request
     *
     * @var array|null
     */
    private static $current_auth = null;

    /**
     * Initialize the MCP Server hooks
     */
    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    /**
     * Get scoped MCP tokens table name
     */
    public static function get_tokens_table()
    {
        global $wpdb;
        return $wpdb->prefix . 'im_mcp_tokens';
    }

    /**
     * Check if the scoped tokens table exists
     */
    public static function tokens_table_exists()
    {
        global $wpdb;
        $table = self::get_tokens_table();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * Ensure scoped MCP tokens table exists
     */
    public static function ensure_tokens_table()
    {
        global $wpdb;
        $table = self::get_tokens_table();
        if (self::tokens_table_exists()) {
            return true;
        }

        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE IF NOT EXISTS {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            im_user_id INT NOT NULL,
            token_label VARCHAR(191) NOT NULL,
            token_prefix VARCHAR(24) NOT NULL,
            token_hash CHAR(64) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            last_used_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_token_hash (token_hash),
            KEY idx_im_user_id (im_user_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        return self::tokens_table_exists();
    }

    /**
     * Resolve effective role (PARTNER or CUSTOMER) and allowed im_user_id scope
     * dynamically from existing im_users / partner_id / service relationships.
     */
    public static function resolve_user_scope($im_user_id)
    {
        global $wpdb;
        $im_user_id = intval($im_user_id);
        if ($im_user_id <= 0) {
            return null;
        }

        $users_table = $wpdb->prefix . 'im_users';
        $hostings_table = $wpdb->prefix . 'im_hostings';
        $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

        $user = $wpdb->get_row($wpdb->prepare(
            "SELECT id, user_code, user_type, name, email, partner_id, status FROM {$users_table} WHERE id = %d AND status = 'ACTIVE' LIMIT 1",
            $im_user_id
        ));

        if (!$user) {
            return null;
        }

        $managed_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$users_table} WHERE partner_id = %d AND status = 'ACTIVE' ORDER BY id ASC",
            $im_user_id
        ));
        $managed_ids = array_values(array_unique(array_map('intval', (array) $managed_ids)));

        $hosting_partner_cnt = intval($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$hostings_table} WHERE partner_id = %d AND (status IS NULL OR status != 'DELETED')",
            $im_user_id
        )));
        $maint_partner_cnt = intval($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$maintenance_table} WHERE partner_id = %d AND (status IS NULL OR status != 'DELETED')",
            $im_user_id
        )));

        $role = ($user->user_type === 'PARTNER' || !empty($managed_ids) || ($hosting_partner_cnt + $maint_partner_cnt) > 0)
            ? 'PARTNER'
            : 'CUSTOMER';

        $allowed_user_ids = array_values(array_unique(array_merge([$im_user_id], $managed_ids)));

        return [
            'role' => $role,
            'im_user_id' => $im_user_id,
            'user_code' => $user->user_code,
            'user_name' => $user->name,
            'user_type' => $user->user_type,
            'managed_user_ids' => $managed_ids,
            'allowed_user_ids' => $allowed_user_ids
        ];
    }

    /**
     * Create a new scoped MCP token for an active im_users record
     */
    public static function create_scoped_token($im_user_id, $label = '', $created_by = 0)
    {
        global $wpdb;
        $im_user_id = intval($im_user_id);

        if (!self::ensure_tokens_table()) {
            return ['success' => false, 'message' => 'Cannot initialize im_mcp_tokens table.'];
        }

        $scope = self::resolve_user_scope($im_user_id);
        if (!$scope) {
            return ['success' => false, 'message' => 'User không tồn tại hoặc không ở trạng thái ACTIVE.'];
        }

        $raw_token = 'inova_mcp_' . bin2hex(random_bytes(20));
        $token_hash = hash('sha256', $raw_token);
        $token_prefix = substr($raw_token, 0, 16);

        $label = trim((string) $label);
        if ($label === '') {
            $label = trim(($scope['user_code'] ? $scope['user_code'] . ' - ' : '') . $scope['user_name']);
        }

        $table = self::get_tokens_table();
        $inserted = $wpdb->insert(
            $table,
            [
                'im_user_id' => $im_user_id,
                'token_label' => mb_substr($label, 0, 191),
                'token_prefix' => $token_prefix,
                'token_hash' => $token_hash,
                'is_active' => 1,
                'created_by' => intval($created_by),
                'created_at' => current_time('mysql'),
                'last_used_at' => null
            ],
            ['%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s']
        );

        if ($inserted === false) {
            return ['success' => false, 'message' => 'Lỗi lưu token vào cơ sở dữ liệu.'];
        }

        return [
            'success' => true,
            'id' => intval($wpdb->insert_id),
            'raw_token' => $raw_token,
            'token_prefix' => $token_prefix,
            'token_label' => $label,
            'scope' => $scope
        ];
    }

    /**
     * List all scoped tokens joined with user metadata and live resolved role/scope
     */
    public static function list_scoped_tokens()
    {
        global $wpdb;
        if (!self::ensure_tokens_table()) {
            return [];
        }

        $table = self::get_tokens_table();
        $users_table = $wpdb->prefix . 'im_users';

        $rows = $wpdb->get_results(
            "SELECT t.*, u.user_code, u.user_type, u.name AS user_name, u.status AS user_status
             FROM {$table} t
             LEFT JOIN {$users_table} u ON t.im_user_id = u.id
             ORDER BY t.id DESC"
        );

        if (empty($rows)) {
            return [];
        }

        foreach ($rows as $row) {
            $scope = self::resolve_user_scope(intval($row->im_user_id));
            $row->effective_role = $scope ? $scope['role'] : 'INACTIVE';
            $row->managed_count = $scope ? count($scope['managed_user_ids']) : 0;
            $row->allowed_user_ids = $scope ? $scope['allowed_user_ids'] : [];
        }

        return $rows;
    }

    /**
     * Enable or disable a scoped token
     */
    public static function set_token_active($token_id, $is_active)
    {
        global $wpdb;
        if (!self::tokens_table_exists()) {
            return false;
        }
        $table = self::get_tokens_table();
        return $wpdb->update(
            $table,
            ['is_active' => $is_active ? 1 : 0],
            ['id' => intval($token_id)],
            ['%d'],
            ['%d']
        ) !== false;
    }

    /**
     * Permanently delete a scoped token
     */
    public static function delete_token($token_id)
    {
        global $wpdb;
        if (!self::tokens_table_exists()) {
            return false;
        }
        $table = self::get_tokens_table();
        return $wpdb->delete($table, ['id' => intval($token_id)], ['%d']) !== false;
    }

    /**
     * Get allowed MCP tool names for a given role (null = all tools allowed)
     */
    public static function get_role_allowed_tools($role)
    {
        switch (strtoupper((string) $role)) {
            case 'ADMIN':
                return null;

            case 'PARTNER':
                return [
                    'inova_partner_managed_users',
                    'inova_list_managed_websites',
                    'inova_get_services_expiring',
                    'inova_get_pending_invoices',
                    'inova_get_websites_expiry_info',
                    'inova_get_domain_info',
                    'inova_get_website_info',
                    'inova_update_domain_info',
                    'inova_update_website_info',
                    'inova_check_website_status',
                    'inova_check_domain_whois'
                ];

            case 'CUSTOMER':
                return [
                    'inova_list_managed_websites',
                    'inova_get_services_expiring',
                    'inova_get_pending_invoices',
                    'inova_get_websites_expiry_info',
                    'inova_get_domain_info',
                    'inova_get_website_info',
                    'inova_check_website_status'
                ];

            default:
                return [];
        }
    }

    /**
     * Check whether a tool is permitted for the given auth context
     */
    public static function is_tool_allowed($tool_name, $auth = null)
    {
        $auth = $auth ?: self::$current_auth;
        if (!$auth) {
            return false;
        }
        $allowed = self::get_role_allowed_tools($auth['role']);
        if ($allowed === null) {
            return true;
        }
        return in_array($tool_name, $allowed, true);
    }

    /**
     * Register REST API routes for MCP
     */
    public static function register_routes()
    {
        // 1. Universal JSON-RPC 2.0 Endpoint (Streamable HTTP / POST)
        register_rest_route('inova-mcp/v1', '/rpc', [
            'methods' => ['POST', 'OPTIONS'],
            'callback' => [__CLASS__, 'handle_rpc_request'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // 2. Server-Sent Events (SSE) Endpoint
        register_rest_route('inova-mcp/v1', '/sse', [
            'methods' => ['GET', 'OPTIONS'],
            'callback' => [__CLASS__, 'handle_sse_connect'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // 3. SSE Messages Receiver
        register_rest_route('inova-mcp/v1', '/messages', [
            'methods' => ['POST', 'OPTIONS'],
            'callback' => [__CLASS__, 'handle_sse_message'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);

        // 4. Convenience endpoint to view available tools list
        register_rest_route('inova-mcp/v1', '/tools', [
            'methods' => 'GET',
            'callback' => [__CLASS__, 'handle_get_tools_info'],
            'permission_callback' => [__CLASS__, 'check_permission']
        ]);
    }

    /**
     * Validate MCP Authentication
     * Supports:
     * - Header: X-API-KEY
     * - Header: Authorization: Bearer <key>
     * - Query param: api_key
     */
    public static function check_permission($request)
    {
        // Handle preflight OPTIONS request
        if ($request->get_method() === 'OPTIONS') {
            return true;
        }

        $api_key = '';

        // 1. Check X-API-KEY header
        $header_key = $request->get_header('X-API-KEY');
        if (!empty($header_key)) {
            $api_key = trim($header_key);
        }

        // 2. Check Authorization: Bearer <key>
        if (empty($api_key)) {
            $auth_header = $request->get_header('Authorization');
            if (!empty($auth_header) && preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
                $api_key = trim($matches[1]);
            }
        }

        // 3. Check query param ?api_key=...
        if (empty($api_key)) {
            $param_key = $request->get_param('api_key');
            if (!empty($param_key)) {
                $api_key = trim($param_key);
            }
        }

        if (empty($api_key)) {
            return new WP_Error(
                'mcp_unauthorized',
                'Authentication required. Provide X-API-KEY header or Bearer token.',
                ['status' => 401]
            );
        }

        self::$current_auth = null;
        $valid_api_key = (string) get_option('bookorder_api_key', 'your-secure-api-key-here');

        // 1. Master Admin API Key (backward compatible)
        if ($valid_api_key !== '' && hash_equals($valid_api_key, $api_key)) {
            self::$current_auth = [
                'role' => 'ADMIN',
                'im_user_id' => 0,
                'user_code' => 'ADMIN',
                'user_name' => 'Administrator',
                'managed_user_ids' => [],
                'allowed_user_ids' => null,
                'token_id' => null,
                'token_hash' => hash('sha256', $api_key)
            ];
            return true;
        }

        // 2. Per-user MCP Key stored directly on wp_im_users (independent of WP user mapping)
        if (function_exists('im_ensure_mcp_user_columns')) {
            im_ensure_mcp_user_columns();
        }
        global $wpdb;
        $token_hash = hash('sha256', $api_key);
        $users_table = $wpdb->prefix . 'im_users';
        $user_row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, user_type, status, mcp_status FROM {$users_table} WHERE mcp_api_key_hash = %s LIMIT 1",
            $token_hash
        ));

        if ($user_row) {
            if (strtoupper((string) $user_row->status) !== 'ACTIVE') {
                return new WP_Error(
                    'mcp_forbidden',
                    'User account is not active.',
                    ['status' => 403]
                );
            }
            if (strtoupper((string) $user_row->mcp_status) !== 'ACTIVE') {
                return new WP_Error(
                    'mcp_forbidden',
                    'MCP access has been revoked or blocked for this account.',
                    ['status' => 403]
                );
            }

            $scope = self::resolve_user_scope(intval($user_row->id));
            if ($scope === null) {
                return new WP_Error(
                    'mcp_forbidden',
                    'Associated user account is inactive or not found.',
                    ['status' => 403]
                );
            }

            $wpdb->update(
                $users_table,
                ['mcp_last_used_at' => current_time('mysql')],
                ['id' => intval($user_row->id)],
                ['%s'],
                ['%d']
            );

            self::$current_auth = array_merge($scope, [
                'token_id' => null,
                'token_hash' => $token_hash
            ]);
            return true;
        }

        // 3. Scoped Partner/Customer Token (legacy wp_im_mcp_tokens backward compatibility)
        if (self::tokens_table_exists()) {
            $table = self::get_tokens_table();

            $token_row = $wpdb->get_row($wpdb->prepare(
                "SELECT id, im_user_id, token_hash, is_active FROM {$table} WHERE token_hash = %s LIMIT 1",
                $token_hash
            ));

            if (!$token_row || intval($token_row->is_active) !== 1) {
                return new WP_Error(
                    'mcp_forbidden',
                    'Invalid or revoked MCP token.',
                    ['status' => 403]
                );
            }

            $scope = self::resolve_user_scope(intval($token_row->im_user_id));
            if ($scope === null) {
                return new WP_Error(
                    'mcp_forbidden',
                    'Associated user account is inactive or not found.',
                    ['status' => 403]
                );
            }

            $wpdb->update(
                $table,
                ['last_used_at' => current_time('mysql')],
                ['id' => intval($token_row->id)],
                ['%s'],
                ['%d']
            );

            self::$current_auth = array_merge($scope, [
                'token_id' => intval($token_row->id),
                'token_hash' => $token_row->token_hash
            ]);
            return true;
        }

        return new WP_Error(
            'mcp_forbidden',
            'Invalid API key provided.',
            ['status' => 403]
        );
    }

    /**
     * Handle Direct JSON-RPC Request (POST /wp-json/inova-mcp/v1/rpc)
     */
    public static function handle_rpc_request($request)
    {
        $raw_body = $request->get_body();
        $payload = json_decode($raw_body, true);

        if (empty($payload) || !is_array($payload)) {
            return new WP_REST_Response([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32700,
                    'message' => 'Parse error: Invalid JSON payload'
                ]
            ], 400);
        }

        // Support batch JSON-RPC requests
        if (isset($payload[0]) && is_array($payload[0])) {
            $responses = [];
            foreach ($payload as $item) {
                $responses[] = self::handle_jsonrpc($item);
            }
            return new WP_REST_Response($responses, 200);
        }

        $response = self::handle_jsonrpc($payload);
        return new WP_REST_Response($response, 200);
    }

    /**
     * Handle SSE Connection (GET /wp-json/inova-mcp/v1/sse)
     */
    public static function handle_sse_connect($request)
    {
        // Generate or retrieve session ID
        $session_id = $request->get_param('sessionId') ?: wp_generate_uuid4();
        $api_key = $request->get_param('api_key') ?: $request->get_header('X-API-KEY');

        // Prevent buffering
        if (function_exists('apache_setenv')) {
            apache_setenv('no-gzip', '1');
        }
        ini_set('zlib.output_compression', '0');
        ini_set('implicit_flush', '1');

        header('Content-Type: text/event-stream; charset=UTF-8');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        // Bind sessionId to the authenticated token hash to prevent session hijacking
        if (!empty(self::$current_auth['token_hash'])) {
            set_transient('inova_mcp_sse_auth_' . $session_id, self::$current_auth['token_hash'], 120);
        }

        // Build endpoint URL for client to POST messages to
        $messages_url = rest_url('inova-mcp/v1/messages?sessionId=' . urlencode($session_id));
        if (!empty($api_key)) {
            $messages_url .= '&api_key=' . urlencode($api_key);
        }

        // Send endpoint event according to MCP SSE specification
        echo "event: endpoint\n";
        echo "data: " . $messages_url . "\n\n";
        if (ob_get_level() > 0) {
            ob_flush();
        }
        flush();

        // Listen for queued messages in transient for up to 55 seconds (or until aborted)
        $start_time = time();
        $timeout = 55;

        while ((time() - $start_time) < $timeout && !connection_aborted()) {
            $transient_key = 'inova_mcp_sse_' . $session_id;
            $queued = get_transient($transient_key);

            if (!empty($queued) && is_array($queued)) {
                delete_transient($transient_key);
                foreach ($queued as $msg) {
                    echo "event: message\n";
                    echo "data: " . json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                }
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }

            // Keep connection alive with heartbeat comment every 15s
            if ((time() - $start_time) % 15 === 0) {
                echo ": keepalive\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }

            usleep(250000); // sleep 250ms
        }

        exit;
    }

    /**
     * Handle SSE Messages Receiver (POST /wp-json/inova-mcp/v1/messages)
     */
    public static function handle_sse_message($request)
    {
        $session_id = $request->get_param('sessionId');
        if (!empty($session_id)) {
            $bound_hash = get_transient('inova_mcp_sse_auth_' . $session_id);
            $cur_hash = !empty(self::$current_auth['token_hash']) ? self::$current_auth['token_hash'] : '';
            if (empty($bound_hash) || empty($cur_hash) || !hash_equals((string) $bound_hash, (string) $cur_hash)) {
                return new WP_REST_Response([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => ['code' => -32001, 'message' => 'Forbidden: SSE session does not match authenticated token']
                ], 403);
            }
        }
        $raw_body = $request->get_body();
        $payload = json_decode($raw_body, true);

        if (empty($payload)) {
            return new WP_REST_Response([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => -32700, 'message' => 'Invalid JSON']
            ], 400);
        }

        $result = self::handle_jsonrpc($payload);

        // If session_id is provided, queue into transient for SSE delivery
        if (!empty($session_id)) {
            $transient_key = 'inova_mcp_sse_' . $session_id;
            $queue = get_transient($transient_key) ?: [];
            $queue[] = $result;
            set_transient($transient_key, $queue, 60);

            // Also return 202 Accepted or direct result for dual compatibility
            return new WP_REST_Response([
                'status' => 'accepted',
                'result' => $result
            ], 202);
        }

        return new WP_REST_Response($result, 200);
    }

    /**
     * Helper endpoint to inspect tools as JSON
     */
    public static function handle_get_tools_info($request)
    {
        $auth = self::$current_auth ?: [
            'role' => 'ADMIN',
            'im_user_id' => 0,
            'user_name' => 'Administrator'
        ];
        $tools = self::get_tools_definitions($auth);

        return new WP_REST_Response([
            'server' => self::SERVER_NAME,
            'version' => self::SERVER_VERSION,
            'protocol' => self::PROTOCOL_VERSION,
            'auth' => [
                'role' => $auth['role'],
                'im_user_id' => intval($auth['im_user_id']),
                'user_name' => $auth['user_name']
            ],
            'total_tools' => count($tools),
            'tools' => $tools
        ], 200);
    }

    /**
     * Core JSON-RPC 2.0 Dispatcher
     * 
     * Handles methods:
     * - initialize
     * - notifications/initialized
     * - ping
     * - tools/list
     * - tools/call
     * - resources/list
     * - prompts/list
     */
    public static function handle_jsonrpc($request)
    {
        $id = isset($request['id']) ? $request['id'] : null;
        $method = isset($request['method']) ? $request['method'] : '';
        $params = isset($request['params']) && is_array($request['params']) ? $request['params'] : [];

        switch ($method) {
            case 'initialize':
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'protocolVersion' => self::PROTOCOL_VERSION,
                        'capabilities' => [
                            'tools' => [
                                'listChanged' => false
                            ]
                        ],
                        'serverInfo' => [
                            'name' => self::SERVER_NAME,
                            'version' => self::SERVER_VERSION
                        ]
                    ]
                ];

            case 'notifications/initialized':
                // Client initialized notification - no response required in standard JSON-RPC notification,
                // but if an id was provided, return empty result
                if ($id !== null) {
                    return [
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'result' => new stdClass()
                    ];
                }
                return null;

            case 'ping':
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => new stdClass()
                ];

            case 'tools/list':
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'tools' => self::get_tools_definitions()
                    ]
                ];

            case 'tools/call':
                $tool_name = isset($params['name']) ? $params['name'] : '';
                $arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : [];

                $call_result = self::execute_tool($tool_name, $arguments);

                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => $call_result
                ];

            case 'resources/list':
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'resources' => []
                    ]
                ];

            case 'prompts/list':
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'prompts' => []
                    ]
                ];

            default:
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => [
                        'code' => -32601,
                        'message' => "Method not found: {$method}"
                    ]
                ];
        }
    }

    /**
     * Dispatch and execute a tool via internal REST API call
     */
    public static function execute_tool($tool_name, $arguments)
    {
        $tools = self::get_tools_registry();

        if (!isset($tools[$tool_name])) {
            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => "Error: Unknown tool '{$tool_name}'."
                    ]
                ],
                'isError' => true
            ];
        }

        // Resolve auth context (local stdio CLI runs without HTTP auth as ADMIN)
        $auth = self::$current_auth ?: [
            'role' => 'ADMIN',
            'im_user_id' => 0,
            'user_name' => 'Local CLI Administrator',
            'allowed_user_ids' => null
        ];

        // Enforce role-based tool permission
        if (!self::is_tool_allowed($tool_name, $auth)) {
            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => "Forbidden: Tool '{$tool_name}' is not permitted for role '{$auth['role']}'."
                    ]
                ],
                'isError' => true
            ];
        }

        if (!is_array($arguments)) {
            $arguments = [];
        }

        // Normalize websites-expiry-info alias parameter
        if ($tool_name === 'inova_get_websites_expiry_info' && empty($arguments['website_names']) && !empty($arguments['domain'])) {
            $arguments['website_names'] = $arguments['domain'];
        }

        // Enforce strict data ownership scope for non-ADMIN roles
        if ($auth['role'] !== 'ADMIN') {
            global $wpdb;
            $allowed_ids = !empty($auth['allowed_user_ids']) ? array_map('intval', $auth['allowed_user_ids']) : [];
            if (empty($allowed_ids)) {
                return [
                    'content' => [['type' => 'text', 'text' => 'Forbidden: No permitted user scope found for this token.']],
                    'isError' => true
                ];
            }

            $owner_scoped_tools = [
                'inova_list_managed_websites',
                'inova_get_services_expiring',
                'inova_get_pending_invoices',
                'inova_get_websites_expiry_info',
                'inova_get_domain_info',
                'inova_get_website_info',
                'inova_update_domain_info',
                'inova_update_website_info'
            ];

            if ($tool_name === 'inova_partner_managed_users') {
                // Force server-authenticated partner_id (ignore any caller-supplied partner_id)
                $arguments['partner_id'] = intval($auth['im_user_id']);
            } elseif (in_array($tool_name, $owner_scoped_tools, true)) {
                $raw_requested = null;
                if (isset($arguments['owner_user_id']) && $arguments['owner_user_id'] !== '') {
                    $raw_requested = $arguments['owner_user_id'];
                } elseif ($tool_name === 'inova_get_pending_invoices' && isset($arguments['user_id']) && $arguments['user_id'] !== '') {
                    $raw_requested = $arguments['user_id'];
                }

                if ($raw_requested !== null) {
                    $requested_ids = function_exists('im_parse_user_ids')
                        ? im_parse_user_ids($raw_requested)
                        : array_values(array_filter(array_map('intval', explode(',', (string) $raw_requested))));

                    if (empty($requested_ids)) {
                        return [
                            'content' => [['type' => 'text', 'text' => 'Forbidden: Requested owner_user_id is outside your permitted scope.']],
                            'isError' => true
                        ];
                    }

                    foreach ($requested_ids as $req_id) {
                        if (!in_array(intval($req_id), $allowed_ids, true)) {
                            return [
                                'content' => [['type' => 'text', 'text' => 'Forbidden: Requested owner_user_id is outside your permitted scope.']],
                                'isError' => true
                            ];
                        }
                    }

                    $arguments['owner_user_id'] = implode(',', $requested_ids);
                    unset($arguments['user_id']);
                } else {
                    $arguments['owner_user_id'] = implode(',', $allowed_ids);
                    unset($arguments['user_id']);
                }
            } elseif ($tool_name === 'inova_check_website_status') {
                $website_input = isset($arguments['website']) ? sanitize_text_field($arguments['website']) : '';
                $clean_domain = preg_replace('#^https?://(www\.)?#i', '', trim($website_input));
                $clean_domain = rtrim($clean_domain, '/');

                $placeholders = implode(',', array_fill(0, count($allowed_ids), '%d'));
                $websites_table = $wpdb->prefix . 'im_websites';
                $hostings_table = $wpdb->prefix . 'im_hostings';
                $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

                $owned_count = intval($wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$websites_table} w
                     LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
                     LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
                     WHERE w.name = %s
                     AND (w.status IS NULL OR w.status != 'DELETED')
                     AND (
                         w.owner_user_id IN ({$placeholders})
                         OR h.partner_id IN ({$placeholders})
                         OR m.partner_id IN ({$placeholders})
                     )",
                    array_merge([$clean_domain], $allowed_ids, $allowed_ids, $allowed_ids)
                )));

                if ($owned_count <= 0) {
                    return [
                        'content' => [['type' => 'text', 'text' => "Forbidden: Website '{$clean_domain}' is not in your permitted scope."]],
                        'isError' => true
                    ];
                }
            } elseif ($tool_name === 'inova_check_domain_whois') {
                $raw_domain = isset($arguments['domain']) ? sanitize_text_field($arguments['domain']) : '';
                $clean_domain = preg_replace('#^https?://(www\.)?#i', '', trim($raw_domain));
                $clean_domain = rtrim($clean_domain, '/');

                $placeholders = implode(',', array_fill(0, count($allowed_ids), '%d'));
                $domains_table = $wpdb->prefix . 'im_domains';
                $websites_table = $wpdb->prefix . 'im_websites';
                $hostings_table = $wpdb->prefix . 'im_hostings';
                $maintenance_table = $wpdb->prefix . 'im_maintenance_packages';

                $owned_count = intval($wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$domains_table} d
                     LEFT JOIN {$websites_table} w ON w.domain_id = d.id
                     LEFT JOIN {$hostings_table} h ON w.hosting_id = h.id
                     LEFT JOIN {$maintenance_table} m ON w.maintenance_package_id = m.id
                     WHERE d.domain_name = %s
                     AND (d.status IS NULL OR d.status != 'DELETED')
                     AND (
                         d.owner_user_id IN ({$placeholders})
                         OR w.owner_user_id IN ({$placeholders})
                         OR h.partner_id IN ({$placeholders})
                         OR m.partner_id IN ({$placeholders})
                     )",
                    array_merge([$clean_domain], $allowed_ids, $allowed_ids, $allowed_ids, $allowed_ids)
                )));

                if ($owned_count <= 0) {
                    return [
                        'content' => [['type' => 'text', 'text' => "Forbidden: Domain '{$clean_domain}' is not in your permitted scope."]],
                        'isError' => true
                    ];
                }
            }
        }

        $config = $tools[$tool_name];
        $method = $config['method'];
        $path = $config['path'];

        // Replace path placeholders like {id} if any
        if (preg_match_all('/\{([a-zA-Z0-9_]+)\}/', $path, $matches)) {
            foreach ($matches[1] as $placeholder) {
                if (isset($arguments[$placeholder])) {
                    $path = str_replace('{' . $placeholder . '}', $arguments[$placeholder], $path);
                    unset($arguments[$placeholder]);
                }
            }
        }

        // Execute internal WordPress REST Request in-memory
        $exec_result = self::dispatch_internal_rest_request($method, $path, $arguments);

        $is_error = $exec_result['status'] >= 400;
        $formatted_output = is_string($exec_result['data'])
            ? $exec_result['data']
            : json_encode($exec_result['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [
            'content' => [
                [
                    'type' => 'text',
                    'text' => $formatted_output
                ]
            ],
            'isError' => $is_error
        ];
    }

    /**
     * Execute WordPress REST Route in-memory using rest_do_request()
     */
    public static function dispatch_internal_rest_request($method, $path, $params = [])
    {
        $request = new WP_REST_Request($method, $path);

        // Attach system API key to header so existing validate_api_key in api.php passes
        $valid_api_key = get_option('bookorder_api_key', 'your-secure-api-key-here');
        $request->set_header('X-API-KEY', $valid_api_key);
        $request->set_header('Content-Type', 'application/json');

        if (strtoupper($method) === 'GET') {
            $request->set_query_params($params);
        } else {
            $request->set_body_params($params);
            // Also set JSON body for endpoints reading raw body
            $request->set_body(json_encode($params));
        }

        $response = rest_do_request($request);
        $server = rest_get_server();
        $data = $server ? $server->response_to_data($response, false) : $response->get_data();
        $status = $response->get_status();

        return [
            'status' => $status,
            'data' => $data
        ];
    }

    /**
     * Registry of all MCP Tools with route mapping and JSON Schema
     */
    public static function get_tools_registry()
    {
        return [
            'inova_search_partners' => [
                'method' => 'GET',
                'path' => '/bookorder/v1/search-partners',
                'description' => 'Search for partners, customers, or suppliers in Inova Manager by keyword, type, or status.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => [
                            'type' => 'string',
                            'description' => 'Search keyword for name, email, or user_code.'
                        ],
                        'user_type' => [
                            'type' => 'string',
                            'enum' => ['INDIVIDUAL', 'BUSINESS', 'PARTNER', 'SUPPLIER'],
                            'description' => 'Filter by customer type.'
                        ],
                        'status' => [
                            'type' => 'string',
                            'enum' => ['ACTIVE', 'INACTIVE', 'DELETED'],
                            'description' => 'Filter by status (default ACTIVE).'
                        ],
                        'page' => [
                            'type' => 'integer',
                            'description' => 'Page number (default 1).'
                        ],
                        'per_page' => [
                            'type' => 'integer',
                            'description' => 'Number of results per page (default 20).'
                        ],
                        'include_contacts' => [
                            'type' => 'boolean',
                            'description' => 'Whether to include contacts for business customers.'
                        ]
                    ]
                ]
            ],

            'inova_import_partner' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/import-partner',
                'description' => 'Create or import a new partner/customer into Inova Manager.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'user_code' => [
                            'type' => 'string',
                            'description' => 'Unique code for customer (e.g. KH001, DT-INOVA).'
                        ],
                        'user_type' => [
                            'type' => 'string',
                            'enum' => ['INDIVIDUAL', 'BUSINESS', 'PARTNER', 'SUPPLIER'],
                            'description' => 'Customer classification.'
                        ],
                        'name' => [
                            'type' => 'string',
                            'description' => 'Full name or company name.'
                        ],
                        'email' => [
                            'type' => 'string',
                            'description' => 'Primary email address.'
                        ],
                        'phone_number' => [
                            'type' => 'string',
                            'description' => 'Primary phone number.'
                        ],
                        'tax_code' => [
                            'type' => 'string',
                            'description' => 'Tax identification code.'
                        ],
                        'address' => [
                            'type' => 'string',
                            'description' => 'Physical or billing address.'
                        ],
                        'notes' => [
                            'type' => 'string',
                            'description' => 'Internal notes regarding this partner.'
                        ]
                    ],
                    'required' => ['user_code', 'user_type', 'name']
                ]
            ],

            'inova_update_partner' => [
                'method' => 'PUT',
                'path' => '/bookorder/v1/update-partner/{id}',
                'description' => 'Update an existing partner or customer by their ID.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'id' => [
                            'type' => 'integer',
                            'description' => 'ID of the partner to update.'
                        ],
                        'name' => [
                            'type' => 'string',
                            'description' => 'Updated name.'
                        ],
                        'email' => [
                            'type' => 'string',
                            'description' => 'Updated email.'
                        ],
                        'phone_number' => [
                            'type' => 'string',
                            'description' => 'Updated phone.'
                        ],
                        'tax_code' => [
                            'type' => 'string',
                            'description' => 'Updated tax code.'
                        ],
                        'address' => [
                            'type' => 'string',
                            'description' => 'Updated address.'
                        ],
                        'zalo_thread_id' => [
                            'type' => 'string',
                            'description' => 'Zalo group/thread ID associated with this partner.'
                        ],
                        'notes' => [
                            'type' => 'string',
                            'description' => 'Updated notes.'
                        ]
                    ],
                    'required' => ['id']
                ]
            ],

            'inova_add_contact' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/add-contact',
                'description' => 'Add a contact person for a business customer.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'integer',
                            'description' => 'ID of the business customer.'
                        ],
                        'full_name' => [
                            'type' => 'string',
                            'description' => 'Full name of the contact person.'
                        ],
                        'email' => [
                            'type' => 'string',
                            'description' => 'Email of the contact person.'
                        ],
                        'phone_number' => [
                            'type' => 'string',
                            'description' => 'Phone number of the contact person.'
                        ],
                        'position' => [
                            'type' => 'string',
                            'description' => 'Job title/position (e.g. Director, Accountant).'
                        ],
                        'is_primary' => [
                            'type' => 'boolean',
                            'description' => 'Set as primary contact.'
                        ]
                    ],
                    'required' => ['owner_user_id', 'full_name']
                ]
            ],

            'inova_get_services_expiring' => [
                'method' => 'GET',
                'path' => '/bookorder/v1/services-expiring',
                'description' => 'Get a list of services (domains, hosting, maintenance) expiring soon or already expired.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'days' => [
                            'type' => 'integer',
                            'description' => 'Day offset (+3: in next 3 days, -30: expired within last 30 days, default 30).'
                        ],
                        'service_type' => [
                            'type' => 'string',
                            'enum' => ['domain', 'hosting', 'maintenance'],
                            'description' => 'Filter by service type.'
                        ],
                        'owner_user_id' => [
                            'type' => 'integer',
                            'description' => 'Filter by owner user ID.'
                        ],
                        'page' => [
                            'type' => 'integer',
                            'description' => 'Page number.'
                        ],
                        'per_page' => [
                            'type' => 'integer',
                            'description' => 'Results per page (default 20).'
                        ]
                    ]
                ]
            ],

            'inova_get_pending_invoices' => [
                'method' => 'GET',
                'path' => '/bookorder/v1/invoices-pending',
                'description' => 'Get pending or overdue invoices with detailed items, total amounts, and overdue days.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'string',
                            'description' => 'Filter by owner user ID (single ID "5", CSV "1,2,3", or JSON "[1,2]").'
                        ],
                        'overdue_days' => [
                            'type' => 'integer',
                            'description' => 'Filter invoices overdue by at least this number of days.'
                        ],
                        'page' => [
                            'type' => 'integer',
                            'description' => 'Page number.'
                        ],
                        'per_page' => [
                            'type' => 'integer',
                            'description' => 'Items per page.'
                        ]
                    ]
                ]
            ],

            'inova_update_invoice_status' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/update-invoice-status',
                'description' => 'Update the status of an invoice (e.g. mark as paid, pending, canceled). When marking paid, payment date and amount auto-fill if not supplied.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'invoice_id' => [
                            'type' => 'integer',
                            'description' => 'Invoice ID to update.'
                        ],
                        'status' => [
                            'type' => 'string',
                            'enum' => ['draft', 'pending', 'pending_completion', 'paid', 'canceled'],
                            'description' => 'New invoice status.'
                        ],
                        'payment_date' => [
                            'type' => 'string',
                            'description' => 'Payment date in YYYY-MM-DD HH:MM:SS format.'
                        ],
                        'paid_amount' => [
                            'type' => 'number',
                            'description' => 'Amount paid (defaults to total amount if paid).'
                        ],
                        'payment_method' => [
                            'type' => 'string',
                            'description' => 'Payment method (e.g. chuyển khoản ngân hàng).'
                        ]
                    ],
                    'required' => ['invoice_id', 'status']
                ]
            ],

            'inova_create_bulk_invoice' => [
                'method' => 'POST',
                'path' => '/inova/v1/bulk-invoice',
                'description' => 'Create a bulk invoice containing multiple renewal or new services for a customer.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'integer',
                            'description' => 'Customer user ID.'
                        ],
                        'services' => [
                            'type' => 'array',
                            'description' => 'List of services to include in the invoice.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'service_type' => ['type' => 'string', 'enum' => ['domain', 'hosting', 'maintenance']],
                                    'service_id' => ['type' => 'integer'],
                                    'quantity' => ['type' => 'integer'],
                                    'unit_price' => ['type' => 'number'],
                                    'description' => ['type' => 'string']
                                ],
                                'required' => ['service_type', 'service_id']
                            ]
                        ],
                        'invoice_date' => [
                            'type' => 'string',
                            'description' => 'Invoice date (YYYY-MM-DD).'
                        ],
                        'due_date' => [
                            'type' => 'string',
                            'description' => 'Due date (YYYY-MM-DD).'
                        ],
                        'notes' => [
                            'type' => 'string',
                            'description' => 'Invoice notes.'
                        ]
                    ],
                    'required' => ['owner_user_id', 'services']
                ]
            ],

            'inova_get_domain_info' => [
                'method' => 'GET',
                'path' => '/bookorder/v1/domain-management-info',
                'description' => 'Get domain management credentials and registrar URL (password is automatically decrypted).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'string',
                            'description' => 'Owner user ID for permission check.'
                        ],
                        'domain_id' => [
                            'type' => 'integer',
                            'description' => 'Domain ID.'
                        ],
                        'domain_name' => [
                            'type' => 'string',
                            'description' => 'Domain name (e.g. example.com).'
                        ]
                    ],
                    'required' => ['owner_user_id']
                ]
            ],

            'inova_get_website_info' => [
                'method' => 'GET',
                'path' => '/bookorder/v1/website-management-info',
                'description' => 'Get website admin URL, username, and decrypted management password.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'string',
                            'description' => 'Owner user ID for permission check.'
                        ],
                        'website_id' => [
                            'type' => 'integer',
                            'description' => 'Website ID.'
                        ],
                        'website_name' => [
                            'type' => 'string',
                            'description' => 'Website name or domain.'
                        ]
                    ],
                    'required' => ['owner_user_id']
                ]
            ],

            'inova_update_domain_info' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/update-domain-management-info',
                'description' => 'Update domain management registrar URL, username, and password.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'string',
                            'description' => 'Owner user ID.'
                        ],
                        'domain_id' => [
                            'type' => 'integer',
                            'description' => 'Domain ID.'
                        ],
                        'domain_name' => [
                            'type' => 'string',
                            'description' => 'Domain name.'
                        ],
                        'management_url' => [
                            'type' => 'string',
                            'description' => 'New registrar URL.'
                        ],
                        'management_username' => [
                            'type' => 'string',
                            'description' => 'New username.'
                        ],
                        'management_password' => [
                            'type' => 'string',
                            'description' => 'New password (will be automatically encrypted).'
                        ]
                    ],
                    'required' => ['owner_user_id']
                ]
            ],

            'inova_update_website_info' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/update-website-management-info',
                'description' => 'Update website admin URL, username, and password.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'string',
                            'description' => 'Owner user ID.'
                        ],
                        'website_id' => [
                            'type' => 'integer',
                            'description' => 'Website ID.'
                        ],
                        'website_name' => [
                            'type' => 'string',
                            'description' => 'Website name.'
                        ],
                        'admin_url' => [
                            'type' => 'string',
                            'description' => 'New WordPress admin URL.'
                        ],
                        'admin_username' => [
                            'type' => 'string',
                            'description' => 'New admin username.'
                        ],
                        'admin_password' => [
                            'type' => 'string',
                            'description' => 'New admin password (will be automatically encrypted).'
                        ]
                    ],
                    'required' => ['owner_user_id']
                ]
            ],

            'inova_check_website_status' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/check-status',
                'description' => 'Ping and verify real-time online status of a satellite website and update database.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'website' => [
                            'type' => 'string',
                            'description' => 'Domain or website name to check (e.g. example.com).'
                        ]
                    ],
                    'required' => ['website']
                ]
            ],

            'inova_partner_managed_users' => [
                'method' => 'GET',
                'path' => '/bookorder/v1/partner-managed-users',
                'description' => 'Get the list of customer user IDs managed by a partner agency.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'partner_id' => [
                            'type' => 'integer',
                            'description' => 'Partner user ID.'
                        ]
                    ],
                    'required' => ['partner_id']
                ]
            ],

            'inova_get_websites_expiry_info' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/websites-expiry-info',
                'description' => 'Get a structured markdown summary of expiration dates for all services of a website.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'website_names' => [
                            'type' => 'string',
                            'description' => 'Comma-separated website names/domains (e.g. example.com,site2.com).'
                        ],
                        'owner_user_id' => [
                            'type' => 'string',
                            'description' => 'Owner user ID (auto-filled for scoped Partner/Customer tokens).'
                        ],
                        'website_id' => [
                            'type' => 'integer',
                            'description' => 'Website ID.'
                        ],
                        'domain' => [
                            'type' => 'string',
                            'description' => 'Domain name.'
                        ]
                    ]
                ]
            ],

            'inova_list_managed_websites' => [
                'method' => 'GET',
                'path' => '/bookorder/v1/managed-websites',
                'description' => 'List all websites managed in Inova Manager with status and owner information.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'owner_user_id' => [
                            'type' => 'integer',
                            'description' => 'Filter by owner user ID.'
                        ],
                        'status' => [
                            'type' => 'string',
                            'description' => 'Filter by website status.'
                        ],
                        'page' => [
                            'type' => 'integer',
                            'description' => 'Page number.'
                        ],
                        'per_page' => [
                            'type' => 'integer',
                            'description' => 'Results per page.'
                        ]
                    ]
                ]
            ],

            'inova_check_domain_whois' => [
                'method' => 'POST',
                'path' => '/bookorder/v1/check-domain-whois',
                'description' => 'Query domain WHOIS data and automatically synchronize expiry date in Inova Manager.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'domain' => [
                            'type' => 'string',
                            'description' => 'Domain name to check (e.g. inovasolutions.vn).'
                        ]
                    ],
                    'required' => ['domain']
                ]
            ]
        ];
    }

    /**
     * Get tools definitions array formatted for MCP protocol (tools/list),
     * filtered by the authenticated token's role.
     */
    public static function get_tools_definitions($auth = null)
    {
        $auth = $auth ?: self::$current_auth;
        $registry = self::get_tools_registry();
        $definitions = [];

        $allowed_tools = ($auth && isset($auth['role'])) ? self::get_role_allowed_tools($auth['role']) : null;
        $is_scoped_role = ($auth && isset($auth['role']) && $auth['role'] !== 'ADMIN');

        foreach ($registry as $tool_name => $config) {
            if ($allowed_tools !== null && !in_array($tool_name, $allowed_tools, true)) {
                continue;
            }

            $schema = $config['inputSchema'];
            if ($is_scoped_role && !empty($schema['required']) && is_array($schema['required'])) {
                $filtered_req = array_values(array_diff($schema['required'], ['owner_user_id', 'partner_id']));
                if (empty($filtered_req)) {
                    unset($schema['required']);
                } else {
                    $schema['required'] = $filtered_req;
                }
            }

            $definitions[] = [
                'name' => $tool_name,
                'description' => $config['description'],
                'inputSchema' => $schema
            ];
        }

        return $definitions;
    }
}

// Boot server
Inova_MCP_Server::init();
