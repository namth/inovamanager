<?php
/**
 * Template Name: API Settings
 * 
 * Admin page for managing API keys
 */

// Ensure logged-in admin OR mapped PARTNER/BUSINESS/INDIVIDUAL user can access this page
if (!is_user_logged_in()) {
    wp_redirect(wp_login_url(home_url('/api-settings/')));
    exit;
}

$is_admin = current_user_can('administrator');
$current_inova_user = $is_admin ? null : get_inova_user(get_current_user_id());
$allowed_non_admin_roles = ['PARTNER', 'BUSINESS', 'INDIVIDUAL'];

if (!$is_admin && (!$current_inova_user || !in_array(strtoupper((string)$current_inova_user->user_type), $allowed_non_admin_roles, true))) {
    wp_redirect(home_url());
    exit;
}

if (function_exists('im_ensure_mcp_user_columns')) {
    im_ensure_mcp_user_columns();
}

$mcp_user_nonce = wp_create_nonce('im_mcp_user_nonce');
$newly_created_mcp_token = null;

// Handle form submissions (Admin only)
if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (isset($_POST['api_settings_nonce']) && wp_verify_nonce($_POST['api_settings_nonce'], 'api_settings_action')) {
        if ($_POST['action'] === 'generate_key') {
            // Generate new API key
            $api_key = generate_bookorder_api_key();
            $notification = 'API key generated successfully!';
            $notification_type = 'success';
        } elseif ($_POST['action'] === 'revoke_key') {
            update_option('bookorder_api_key', '');
            $notification = 'API key has been revoked!';
            $notification_type = 'success';
        } elseif ($_POST['action'] === 'save_cloudflare_settings') {
            // Save Cloudflare settings
            update_option('cloudflare_api_token', sanitize_text_field($_POST['cloudflare_api_token']));
            update_option('cloudflare_account_id', sanitize_text_field($_POST['cloudflare_account_id']));
            $notification = 'Cloudflare settings saved successfully!';
            $notification_type = 'success';
        } elseif ($_POST['action'] === 'create_mcp_token') {
            $target_im_user_id = isset($_POST['im_user_id']) ? intval($_POST['im_user_id']) : 0;
            $token_label = isset($_POST['token_label']) ? sanitize_text_field(wp_unslash($_POST['token_label'])) : '';
            if (class_exists('Inova_MCP_Server')) {
                $res = Inova_MCP_Server::create_scoped_token($target_im_user_id, $token_label, get_current_user_id());
                if (!empty($res['success'])) {
                    $newly_created_mcp_token = $res;
                    $notification = 'Đã tạo Token MCP thành công cho ' . esc_html($res['scope']['user_name']) . ' (Vai trò: ' . esc_html($res['scope']['role']) . '). Vui lòng copy token ngay vì token gốc chỉ hiển thị 1 lần!';
                    $notification_type = 'success';
                } else {
                    $notification = !empty($res['message']) ? $res['message'] : 'Không thể tạo token MCP.';
                    $notification_type = 'error';
                }
            }
        } elseif ($_POST['action'] === 'toggle_mcp_token') {
            $token_id = isset($_POST['token_id']) ? intval($_POST['token_id']) : 0;
            $new_state = isset($_POST['new_active_state']) ? intval($_POST['new_active_state']) : 0;
            if (class_exists('Inova_MCP_Server') && $token_id > 0) {
                Inova_MCP_Server::set_token_active($token_id, $new_state);
                $notification = $new_state ? 'Đã kích hoạt lại Token MCP.' : 'Đã tạm khóa Token MCP.';
                $notification_type = 'success';
            }
        } elseif ($_POST['action'] === 'delete_mcp_token') {
            $token_id = isset($_POST['token_id']) ? intval($_POST['token_id']) : 0;
            if (class_exists('Inova_MCP_Server') && $token_id > 0) {
                Inova_MCP_Server::delete_token($token_id);
                $notification = 'Đã xóa Token MCP.';
                $notification_type = 'success';
            }
        }
    } else {
        $notification = 'Security check failed!';
        $notification_type = 'error';
    }
}

// Get current API key
$current_api_key = get_option('bookorder_api_key', '');
// Get current Cloudflare settings
$cloudflare_api_token = get_option('cloudflare_api_token', '');
$cloudflare_account_id = get_option('cloudflare_account_id', '');

// Load active im_users and scoped MCP tokens
global $wpdb;
$im_users_table = $wpdb->prefix . 'im_users';
$im_hostings_table = $wpdb->prefix . 'im_hostings';
$im_maint_table = $wpdb->prefix . 'im_maintenance_packages';
$mcp_eligible_users = $wpdb->get_results("
    SELECT u.id, u.user_code, u.user_type, u.name, u.email, u.mcp_api_key_hash, u.mcp_status,
           (SELECT COUNT(*) FROM {$im_users_table} c WHERE c.partner_id = u.id AND c.status = 'ACTIVE') AS managed_customers_count,
           (SELECT COUNT(*) FROM {$im_hostings_table} h WHERE h.partner_id = u.id AND (h.status IS NULL OR h.status != 'DELETED')) AS partner_hostings_count,
           (SELECT COUNT(*) FROM {$im_maint_table} m WHERE m.partner_id = u.id AND (m.status IS NULL OR m.status != 'DELETED')) AS partner_maint_count
    FROM {$im_users_table} u
    WHERE u.status = 'ACTIVE' AND u.user_type IN ('PARTNER', 'BUSINESS', 'INDIVIDUAL')
    ORDER BY (u.user_type = 'PARTNER') DESC, managed_customers_count DESC, u.name ASC
");
$scoped_mcp_tokens = ($is_admin && class_exists('Inova_MCP_Server')) ? Inova_MCP_Server::list_scoped_tokens() : [];

get_header();

if (!$is_admin):
    $my_mcp_info = im_get_user_mcp_info($current_inova_user->id);
?>
<div class="content-wrapper mt-5">
    <div class="card card-rounded">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    <h3 class="display-3 mb-1"><i class="ph ph-robot me-2"></i>Kết nối MCP Server cá nhân</h3>
                    <p class="text-muted mb-0">
                        Tài khoản: <strong><?php echo esc_html($my_mcp_info['name']); ?></strong>
                        (<code><?php echo esc_html($my_mcp_info['user_code']); ?></code> —
                        <span class="badge bg-info text-dark"><?php echo esc_html($my_mcp_info['effective_role']); ?></span>)
                    </p>
                </div>
                <span id="self-mcp-status-badge" class="badge <?php echo $my_mcp_info['mcp_status'] === 'BLOCKED' ? 'bg-danger' : ($my_mcp_info['has_key'] ? 'bg-success' : 'bg-secondary'); ?> fs-6">
                    <?php echo $my_mcp_info['mcp_status'] === 'BLOCKED' ? 'ĐÃ BỊ KHÓA' : ($my_mcp_info['has_key'] ? 'ĐANG HOẠT ĐỘNG' : 'CHƯA TẠO KEY'); ?>
                </span>
            </div>

            <div id="self-mcp-alert"></div>

            <?php if ($my_mcp_info['mcp_status'] === 'BLOCKED'): ?>
                <div class="alert alert-danger">
                    <i class="ph ph-lock-key me-1"></i> Quyền truy cập MCP của tài khoản này đang bị quản trị viên khóa. Vui lòng liên hệ hỗ trợ để mở khóa.
                </div>
            <?php else: ?>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card border-primary h-100">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="ph ph-key me-2"></i>MCP API Key của bạn</h5>
                            </div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label fw-bold">API Key cá nhân:</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="self-mcp-key-input" value="<?php echo esc_attr($my_mcp_info['api_key']); ?>" placeholder="Chưa có API Key" readonly>
                                        <button class="btn btn-outline-secondary" type="button" onclick="toggleKeyVisibility('self-mcp-key-input', this)" title="Hiện/Ẩn Key">
                                            <i class="ph ph-eye"></i>
                                        </button>
                                        <button class="btn btn-secondary" type="button" onclick="copyTextFromInput('self-mcp-key-input', this)" title="Copy Key">
                                            <i class="ph ph-copy"></i>
                                        </button>
                                    </div>
                                    <small class="text-muted d-block mt-1">
                                        Lần dùng cuối: <span id="self-mcp-last-used"><?php echo !empty($my_mcp_info['last_used_at']) ? esc_html($my_mcp_info['last_used_at']) : 'Chưa sử dụng'; ?></span>
                                    </small>
                                </div>

                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <button type="button" class="btn btn-success" id="btn-self-generate-mcp" data-user-id="<?php echo intval($my_mcp_info['inova_user_id']); ?>">
                                        <i class="ph ph-key me-1"></i> <?php echo $my_mcp_info['has_key'] ? 'Tạo lại Key mới' : 'Tạo MCP Key ngay'; ?>
                                    </button>
                                    <button type="button" class="btn btn-outline-danger <?php echo $my_mcp_info['has_key'] ? '' : 'd-none'; ?>" id="btn-self-revoke-mcp" data-user-id="<?php echo intval($my_mcp_info['inova_user_id']); ?>">
                                        <i class="ph ph-prohibit me-1"></i> Thu hồi Key
                                    </button>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label fw-bold">Endpoint JSON-RPC (Khuyên dùng):</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control" value="<?php echo esc_url($my_mcp_info['rpc_url']); ?>" readonly>
                                        <button class="btn btn-secondary" type="button" onclick="copyEndpoint(this)"><i class="ph ph-copy"></i></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card h-100">
                            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="ph ph-code me-2"></i>Cấu hình MCP JSON (Cursor / Claude / Antigravity)</h5>
                                <button type="button" class="btn btn-sm btn-light" onclick="copyPreContent('self-mcp-json-code', this)">
                                    <i class="ph ph-copy me-1"></i> Copy JSON
                                </button>
                            </div>
                            <div class="card-body">
                                <pre class="bg-light p-3 border rounded text-dark mb-3" style="font-size: 12px;"><code id="self-mcp-json-code"><?php echo esc_html($my_mcp_info['mcp_json_config']); ?></code></pre>
                                <label class="fw-bold mb-1">Danh sách Tool được phép dùng (<?php echo count($my_mcp_info['allowed_tools']); ?> tools):</label>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($my_mcp_info['allowed_tools'] as $t): ?>
                                        <span class="badge bg-light text-dark border"><?php echo esc_html($t); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function toggleKeyVisibility(inputId, btn) {
    var input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        btn.innerHTML = '<i class="ph ph-eye-slash"></i>';
    } else {
        input.type = 'password';
        btn.innerHTML = '<i class="ph ph-eye"></i>';
    }
}
function copyTextFromInput(inputId, btn) {
    var input = document.getElementById(inputId);
    if (!input || !input.value) return;
    navigator.clipboard.writeText(input.value);
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="ph ph-check"></i>';
    setTimeout(function() { btn.innerHTML = orig; }, 1800);
}
function copyPreContent(codeId, btn) {
    var el = document.getElementById(codeId);
    if (!el) return;
    navigator.clipboard.writeText(el.textContent);
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="ph ph-check me-1"></i> Đã copy';
    setTimeout(function() { btn.innerHTML = orig; }, 1800);
}
function copyEndpoint(button) {
    var input = button.previousElementSibling;
    navigator.clipboard.writeText(input.value);
    var orig = button.innerHTML;
    button.innerHTML = '<i class="ph ph-check"></i>';
    setTimeout(function() { button.innerHTML = orig; }, 1800);
}
jQuery(document).ready(function($) {
    function runSelfMcpAction(actionType, userId) {
        $('#self-mcp-alert').html('');
        $.post('<?php echo admin_url('admin-ajax.php'); ?>', {
            action: 'im_manage_user_mcp_key',
            nonce: '<?php echo esc_js($mcp_user_nonce); ?>',
            inova_user_id: userId,
            mcp_action: actionType
        }).done(function(res) {
            if (!res.success) {
                $('#self-mcp-alert').html('<div class="alert alert-danger">' + (res.data.message || 'Có lỗi xảy ra') + '</div>');
                return;
            }
            var info = res.data.info;
            $('#self-mcp-alert').html('<div class="alert alert-success">' + res.data.message + '</div>');
            $('#self-mcp-key-input').val(info.api_key || '');
            $('#self-mcp-json-code').text(info.mcp_json_config || '');
            $('#self-mcp-last-used').text(info.last_used_at || 'Chưa sử dụng');
            if (info.has_key) {
                $('#self-mcp-status-badge').removeClass('bg-secondary bg-danger').addClass('bg-success').text('ĐANG HOẠT ĐỘNG');
                $('#btn-self-generate-mcp').html('<i class="ph ph-key me-1"></i> Tạo lại Key mới');
                $('#btn-self-revoke-mcp').removeClass('d-none');
            } else {
                $('#self-mcp-status-badge').removeClass('bg-success').addClass('bg-secondary').text('ĐÃ THU HỒI');
                $('#btn-self-generate-mcp').html('<i class="ph ph-key me-1"></i> Tạo MCP Key ngay');
                $('#btn-self-revoke-mcp').addClass('d-none');
            }
        }).fail(function() {
            $('#self-mcp-alert').html('<div class="alert alert-danger">Không thể kết nối tới máy chủ.</div>');
        });
    }

    $('#btn-self-generate-mcp').on('click', function() {
        var uid = $(this).data('user-id');
        if ($('#self-mcp-key-input').val() && !confirm('Tạo lại Key mới sẽ làm vô hiệu hóa Key cũ. Bạn chắc chắn muốn tiếp tục?')) return;
        runSelfMcpAction('generate', uid);
    });
    $('#btn-self-revoke-mcp').on('click', function() {
        var uid = $(this).data('user-id');
        if (!confirm('Thu hồi Key sẽ ngắt kết nối AI Agent hiện tại. Bạn chắc chắn muốn thu hồi?')) return;
        runSelfMcpAction('revoke', uid);
    });
});
</script>
<?php
    get_footer();
    return;
endif;
?>

<div class="content-wrapper mt-5">
    <div class="card card-rounded">
        <div class="card-body">
            <div class="row">
                <div class="col-lg-12">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="display-3">API Settings</h3>
                    </div>

                    <?php if (isset($notification)): ?>
                    <div class="alert alert-<?php echo $notification_type === 'error' ? 'danger' : $notification_type; ?> alert-dismissible fade show" role="alert">
                        <?php echo esc_html($notification); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php endif; ?>

                    <div class="row mb-4">
                        <div class="col-md-8 col-lg-6">
                            <div class="card">
                                <div class="card-header btn-primary">
                                    <h4 class="mb-1 mt-1"><i class="ph ph-gear me-2"></i> API Key Management</h4>
                                </div>
                                <div class="card-body">
                                    <p class="card-text">The API key is required for authentication when using the REST API endpoints. Keep this key secure.</p>
                                    
                                    <?php if (!empty($current_api_key)): ?>
                                        <div class="mb-4">
                                            <label class="form-label fw-bold">Current API Key:</label>
                                            <div class="input-group">
                                                <input type="text" class="form-control" id="api-key-display" value="<?php echo esc_attr($current_api_key); ?>" readonly>
                                                <button class="btn btn-secondary d-flex align-items-center" type="button" onclick="copyApiKey()">
                                                    <i class="ph ph-copy"></i>
                                                </button>
                                            </div>
                                            <small class="form-text text-muted">This key should be included in the X-API-KEY header with each API request.</small>
                                        </div>
                                    <?php else: ?>
                                        <div class="alert alert-warning mb-4">
                                            No API key is currently active. Generate a new key to enable API access.
                                        </div>
                                    <?php endif; ?>

                                    <form method="post" class="d-inline-block me-2">
                                        <?php wp_nonce_field('api_settings_action', 'api_settings_nonce'); ?>
                                        <input type="hidden" name="action" value="generate_key">
                                        <button type="submit" class="btn btn-success">
                                            <i class="ph ph-key"></i> Generate New API Key
                                        </button>
                                    </form>

                                    <?php if (!empty($current_api_key)): ?>
                                    <form method="post" class="d-inline-block">
                                        <?php wp_nonce_field('api_settings_action', 'api_settings_nonce'); ?>
                                        <input type="hidden" name="action" value="revoke_key">
                                        <button type="submit" class="btn btn-danger" onclick="return confirm('Are you sure you want to revoke this API key? Any services using it will no longer work.');">
                                            <i class="ph ph-prohibit"></i> Revoke API Key
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Cloudflare API Settings -->
                        <div class="col-md-8 col-lg-6 mt-4">
                            <div class="card">
                                <div class="card-header btn-info">
                                    <h4 class="mb-1 mt-1"><i class="ph ph-cloud-arrow-up me-2"></i> Cloudflare API Settings</h4>
                                </div>
                                <div class="card-body">
                                    <p class="card-text">Enter your Cloudflare API Token and Account ID to enable website import functionality.</p>
                                    <form method="post">
                                        <?php wp_nonce_field('api_settings_action', 'api_settings_nonce'); ?>
                                        <input type="hidden" name="action" value="save_cloudflare_settings">

                                        <div class="mb-3">
                                            <label for="cloudflare_api_token" class="form-label fw-bold">API Token</label>
                                            <input type="text" class="form-control" id="cloudflare_api_token" name="cloudflare_api_token" value="<?php echo esc_attr($cloudflare_api_token); ?>" placeholder="Enter your Cloudflare API Token">
                                            <small class="form-text text-muted">Create a token with "Zone:Read" and "DNS:Read" permissions.</small>
                                        </div>

                                        <div class="mb-3">
                                            <label for="cloudflare_account_id" class="form-label fw-bold">Account ID</label>
                                            <input type="text" class="form-control" id="cloudflare_account_id" name="cloudflare_account_id" value="<?php echo esc_attr($cloudflare_account_id); ?>" placeholder="Enter your Cloudflare Account ID">
                                            <small class="form-text text-muted">You can find this on the main page of your Cloudflare dashboard.</small>
                                        </div>

                                        <button type="submit" class="btn btn-info">
                                            <i class="ph ph-floppy-disk"></i> Save Cloudflare Settings
                                        </button>
                                        <button type="button" class="btn btn-secondary ms-2" id="test-cloudflare-connection">
                                            <i class="ph ph-plugs-connected"></i> Test Connection
                                        </button>
                                    </form>
                                    <div id="cloudflare-test-result" class="mt-3"></div>
                                </div>
                            </div>
                        </div>

                        <!-- MCP Server for AI Agents -->
                        <div class="col-md-8 col-lg-6 mt-4">
                            <div class="card border-primary">
                                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                                    <h4 class="mb-1 mt-1"><i class="ph ph-robot me-2"></i> MCP Server for AI Agents</h4>
                                    <span class="badge bg-success">Active (17 Tools)</span>
                                </div>
                                <div class="card-body">
                                    <p class="card-text">
                                        Chuẩn giao thức <strong>Model Context Protocol (MCP)</strong> cho phép các AI Agents (Cursor, Claude Desktop, Antigravity, Cline...) tự động nhận diện và gọi các nghiệp vụ của Inova Manager.
                                    </p>

                                    <!-- Direct JSON-RPC Endpoint -->
                                    <div class="form-group mb-3">
                                        <label class="fw-bold">JSON-RPC / Streamable HTTP Endpoint (Khuyên dùng):</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" value="<?php echo esc_url(rest_url('inova-mcp/v1/rpc')); ?>" readonly>
                                            <button class="btn btn-secondary d-flex align-items-center" type="button" onclick="copyEndpoint(this)">
                                                <i class="ph ph-copy"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- SSE Endpoint -->
                                    <div class="form-group mb-3">
                                        <label class="fw-bold">SSE Endpoint (Server-Sent Events):</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" value="<?php echo esc_url(rest_url('inova-mcp/v1/sse')); ?>" readonly>
                                            <button class="btn btn-secondary d-flex align-items-center" type="button" onclick="copyEndpoint(this)">
                                                <i class="ph ph-copy"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Stdio script path -->
                                    <div class="form-group mb-3">
                                        <label class="fw-bold">Local Stdio Script (Claude Desktop / CLI):</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" value="<?php echo esc_attr(get_template_directory() . '/mcp-stdio.php'); ?>" readonly>
                                            <button class="btn btn-secondary d-flex align-items-center" type="button" onclick="copyEndpoint(this)">
                                                <i class="ph ph-copy"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Cursor Config Sample -->
                                    <div class="mb-3">
                                        <label class="fw-bold">Cấu hình cho Cursor (<code>.cursor/mcp.json</code>):</label>
                                        <pre class="bg-light p-3 border rounded text-dark" style="font-size: 12px;"><code>{
  "mcpServers": {
    "inova-manager": {
      "url": "<?php echo esc_url(rest_url('inova-mcp/v1/rpc')); ?>",
      "headers": {
        "X-API-KEY": "<?php echo esc_js($current_api_key ?: 'YOUR_API_KEY'); ?>"
      }
    }
  }
}</code></pre>
                                    </div>

                                    <!-- Claude Desktop Config Sample -->
                                    <div class="mb-3">
                                        <label class="fw-bold">Cấu hình cho Claude Desktop (<code>claude_desktop_config.json</code>):</label>
                                        <pre class="bg-light p-3 border rounded text-dark" style="font-size: 12px;"><code>{
  "mcpServers": {
    "inova-manager": {
      "command": "php",
      "args": [
        "<?php echo esc_js(get_template_directory() . '/mcp-stdio.php'); ?>"
      ]
    }
  }
}</code></pre>
                                    </div>

                                    <div class="form-group">
                                        <label class="fw-bold">Danh sách 17 MCP Tools đã sẵn sàng:</label>
                                        <div class="d-flex flex-wrap gap-1 mt-1">
                                            <span class="badge bg-light text-dark border">inova_search_partners</span>
                                            <span class="badge bg-light text-dark border">inova_import_partner</span>
                                            <span class="badge bg-light text-dark border">inova_update_partner</span>
                                            <span class="badge bg-light text-dark border">inova_add_contact</span>
                                            <span class="badge bg-light text-dark border">inova_get_services_expiring</span>
                                            <span class="badge bg-light text-dark border">inova_get_pending_invoices</span>
                                            <span class="badge bg-light text-dark border">inova_update_invoice_status</span>
                                            <span class="badge bg-light text-dark border">inova_create_bulk_invoice</span>
                                            <span class="badge bg-light text-dark border">inova_get_domain_info</span>
                                            <span class="badge bg-light text-dark border">inova_get_website_info</span>
                                            <span class="badge bg-light text-dark border">inova_update_domain_info</span>
                                            <span class="badge bg-light text-dark border">inova_update_website_info</span>
                                            <span class="badge bg-light text-dark border">inova_check_website_status</span>
                                            <span class="badge bg-light text-dark border">inova_partner_managed_users</span>
                                            <span class="badge bg-light text-dark border">inova_get_websites_expiry_info</span>
                                            <span class="badge bg-light text-dark border">inova_list_managed_websites</span>
                                            <span class="badge bg-light text-dark border">inova_check_domain_whois</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Per-User MCP Quick Access Manager (wp_im_users) -->
                        <div class="col-12 mt-4">
                            <div class="card border-success">
                                <div class="card-header bg-success text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <h4 class="mb-0"><i class="ph ph-users-three me-2"></i>Cấp &amp; Xem nhanh MCP Server theo Tài khoản (<code>wp_im_users</code>)</h4>
                                    <span class="badge bg-light text-dark">Độc lập với WP User &bull; Xem lại Key bất cứ lúc nào</span>
                                </div>
                                <div class="card-body">
                                    <p class="text-muted">
                                        Chọn bất kỳ <strong>Đối tác (PARTNER)</strong> hoặc <strong>Khách hàng</strong> nào bên dưới để hiển thị toàn bộ API Key, cấu hình JSON MCP sẵn sàng copy và danh sách Tool được phép dùng.
                                    </p>

                                    <div class="row g-3 align-items-end mb-3">
                                        <div class="col-md-7">
                                            <label for="im-mcp-user-selector" class="form-label fw-bold">Chọn tài khoản (<code>wp_im_users</code>):</label>
                                            <select id="im-mcp-user-selector" class="form-select">
                                                <option value="">-- Chọn khách hàng / đối tác để quản lý MCP --</option>
                                                <?php foreach ($mcp_eligible_users as $u):
                                                    $state_tag = ($u->mcp_status === 'BLOCKED') ? '[ĐÃ KHÓA]' : (!empty($u->mcp_api_key_hash) ? '[ĐÃ CÓ KEY]' : '[CHƯA CÓ KEY]');
                                                ?>
                                                    <option value="<?php echo intval($u->id); ?>">
                                                        <?php echo esc_html("{$u->user_code} - {$u->name} ({$u->user_type}) {$state_tag}"); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-5 text-md-end">
                                            <span id="admin-mcp-user-status-badge" class="badge bg-secondary d-none fs-6"></span>
                                        </div>
                                    </div>

                                    <div id="admin-mcp-user-alert"></div>
                                    <div id="admin-mcp-user-loading" class="d-none text-muted py-3">
                                        <i class="ph ph-spinner ph-spin me-1"></i> Đang tải cấu hình MCP của tài khoản...
                                    </div>

                                    <div id="admin-mcp-user-empty" class="alert alert-light border text-muted mb-0">
                                        <i class="ph ph-info me-1"></i> Chọn một tài khoản ở danh sách trên để hiển thị toàn bộ API Key, cấu hình JSON MCP và danh sách Tool được phép dùng.
                                    </div>

                                    <div id="admin-mcp-user-panel" class="d-none">
                                        <div class="row g-4">
                                            <div class="col-lg-6">
                                                <div class="mb-3">
                                                    <label class="form-label fw-bold">MCP API Key của tài khoản:</label>
                                                    <div class="input-group">
                                                        <input type="text" class="form-control" id="admin-mcp-user-key" readonly placeholder="Chưa có API Key">
                                                        <button class="btn btn-secondary" type="button" onclick="copyTextFromInput('admin-mcp-user-key', this)" title="Copy Key">
                                                            <i class="ph ph-copy"></i>
                                                        </button>
                                                    </div>
                                                    <small class="text-muted d-block mt-1">
                                                        Email: <span id="admin-mcp-user-email">-</span> |
                                                        Lần dùng cuối: <span id="admin-mcp-user-last-used">Chưa sử dụng</span>
                                                    </small>
                                                </div>

                                                <div class="d-flex flex-wrap gap-2 mb-3">
                                                    <button type="button" class="btn btn-success btn-sm" id="btn-admin-mcp-generate">
                                                        <i class="ph ph-key me-1"></i> Tạo / Tạo lại Key
                                                    </button>
                                                    <button type="button" class="btn btn-warning btn-sm" id="btn-admin-mcp-revoke">
                                                        <i class="ph ph-prohibit me-1"></i> Thu hồi Key
                                                    </button>
                                                    <button type="button" class="btn btn-danger btn-sm" id="btn-admin-mcp-block">
                                                        <i class="ph ph-lock me-1"></i> Khóa quyền MCP
                                                    </button>
                                                    <button type="button" class="btn btn-outline-success btn-sm d-none" id="btn-admin-mcp-unblock">
                                                        <i class="ph ph-lock-open me-1"></i> Mở khóa quyền MCP
                                                    </button>
                                                </div>

                                                <div>
                                                    <label class="form-label fw-bold">Danh sách Tool được phép dùng (<span id="admin-mcp-tools-count">0</span> tools):</label>
                                                    <div id="admin-mcp-tools-list" class="d-flex flex-wrap gap-1"></div>
                                                </div>
                                            </div>

                                            <div class="col-lg-6">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <label class="form-label fw-bold mb-0">Cấu hình MCP JSON cho tài khoản này:</label>
                                                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="copyPreContent('admin-mcp-user-json', this)">
                                                        <i class="ph ph-copy me-1"></i> Copy JSON
                                                    </button>
                                                </div>
                                                <pre class="bg-light p-3 border rounded text-dark mb-0" style="font-size: 12px;"><code id="admin-mcp-user-json"></code></pre>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Scoped MCP Tokens per Partner / Customer -->
                        <div class="col-12 mt-4">
                            <div class="card border-info">
                                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <h4 class="mb-1 mt-1"><i class="ph ph-shield-check me-2"></i> Phân quyền &amp; Cấp Token MCP theo Partner / Customer</h4>
                                    <span class="badge bg-dark">Role-Based &amp; Owner-Scoped</span>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive mb-4">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Vai trò</th>
                                                    <th>Phạm vi dữ liệu</th>
                                                    <th>Số Tools</th>
                                                    <th>Các nhóm chức năng được phép</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr>
                                                    <td><span class="badge bg-danger">ADMIN (Master Key)</span></td>
                                                    <td>Toàn bộ hệ thống</td>
                                                    <td><strong>17</strong></td>
                                                    <td>Toàn quyền (bao gồm tạo/sửa đối tác, thanh toán hóa đơn, tạo hóa đơn hàng loạt).</td>
                                                </tr>
                                                <tr>
                                                    <td><span class="badge bg-primary">PARTNER</span></td>
                                                    <td>Bản thân + toàn bộ Customer có <code>partner_id</code> hoặc hosting/bảo trì thuộc Partner</td>
                                                    <td><strong>11</strong></td>
                                                    <td><code>inova_partner_managed_users</code>, <code>inova_list_managed_websites</code>, <code>inova_get_services_expiring</code>, <code>inova_get_pending_invoices</code>, <code>inova_get_websites_expiry_info</code>, <code>inova_get_domain_info</code>, <code>inova_get_website_info</code>, <code>inova_update_domain_info</code>, <code>inova_update_website_info</code>, <code>inova_check_website_status</code>, <code>inova_check_domain_whois</code></td>
                                                </tr>
                                                <tr>
                                                    <td><span class="badge bg-success">CUSTOMER</span></td>
                                                    <td>Chỉ dữ liệu thuộc sở hữu của chính Customer (Read-only)</td>
                                                    <td><strong>7</strong></td>
                                                    <td><code>inova_list_managed_websites</code>, <code>inova_get_services_expiring</code>, <code>inova_get_pending_invoices</code>, <code>inova_get_websites_expiry_info</code>, <code>inova_get_domain_info</code>, <code>inova_get_website_info</code>, <code>inova_check_website_status</code></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <?php if (!empty($newly_created_mcp_token)):
                                        $raw_tok = $newly_created_mcp_token['raw_token'];
                                        $tok_scope = $newly_created_mcp_token['scope'];
                                        $rpc_url = esc_url(rest_url('inova-mcp/v1/rpc'));
                                    ?>
                                        <div class="alert alert-success border-success mb-4">
                                            <h5 class="alert-heading mb-2"><i class="ph ph-key me-1"></i> Token MCP mới đã được tạo (chỉ hiển thị 1 lần duy nhất):</h5>
                                            <p class="mb-2">
                                                <strong>Đối tượng:</strong> <?php echo esc_html(($tok_scope['user_code'] ? $tok_scope['user_code'] . ' - ' : '') . $tok_scope['user_name']); ?>
                                                | <strong>Vai trò:</strong> <span class="badge bg-dark"><?php echo esc_html($tok_scope['role']); ?></span>
                                                | <strong>Phạm vi:</strong> <?php echo count($tok_scope['allowed_user_ids']); ?> tài khoản (ID: <?php echo esc_html(implode(', ', $tok_scope['allowed_user_ids'])); ?>)
                                            </p>
                                            <div class="input-group mb-3">
                                                <input type="text" class="form-control fw-bold" id="new-mcp-token-value" value="<?php echo esc_attr($raw_tok); ?>" readonly>
                                                <button class="btn btn-dark d-flex align-items-center" type="button" onclick="copyEndpoint(this)">
                                                    <i class="ph ph-copy me-1"></i> Copy Token
                                                </button>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="fw-bold small">Cấu hình Antigravity / Claude Desktop (<code>mcp-remote</code>):</label>
                                                    <pre class="bg-white p-2 border rounded text-dark mb-0" style="font-size: 11px;"><code>{
  "mcpServers": {
    "inova-manager": {
      "command": "npx",
      "args": [
        "-y",
        "mcp-remote",
        "<?php echo $rpc_url; ?>",
        "--header",
        "X-API-KEY: <?php echo esc_html($raw_tok); ?>"
      ]
    }
  }
}</code></pre>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="fw-bold small">Cấu hình Cursor / HTTP Client (<code>.cursor/mcp.json</code>):</label>
                                                    <pre class="bg-white p-2 border rounded text-dark mb-0" style="font-size: 11px;"><code>{
  "mcpServers": {
    "inova-manager": {
      "url": "<?php echo $rpc_url; ?>",
      "headers": {
        "X-API-KEY": "<?php echo esc_html($raw_tok); ?>"
      }
    }
  }
}</code></pre>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Create Token Form -->
                                    <form method="post" class="row g-3 align-items-end mb-4 p-3 bg-light rounded border">
                                        <?php wp_nonce_field('api_settings_action', 'api_settings_nonce'); ?>
                                        <input type="hidden" name="action" value="create_mcp_token">
                                        <div class="col-md-5">
                                            <label for="mcp_im_user_id" class="form-label fw-bold">Chọn Partner / Customer <span class="text-danger">*</span></label>
                                            <select name="im_user_id" id="mcp_im_user_id" class="form-select" required>
                                                <option value="">-- Chọn đối tác hoặc khách hàng --</option>
                                                <?php foreach ($mcp_eligible_users as $u):
                                                    $is_partner_eff = ($u->user_type === 'PARTNER' || intval($u->managed_customers_count) > 0 || (intval($u->partner_hostings_count) + intval($u->partner_maint_count)) > 0);
                                                    $role_tag = $is_partner_eff
                                                        ? ('PARTNER - ' . intval($u->managed_customers_count) . ' KH')
                                                        : 'CUSTOMER';
                                                ?>
                                                    <option value="<?php echo intval($u->id); ?>">
                                                        [<?php echo esc_html($role_tag); ?>] <?php echo esc_html(($u->user_code ? $u->user_code . ' - ' : '') . $u->name); ?> (ID #<?php echo intval($u->id); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label for="mcp_token_label" class="form-label fw-bold">Nhãn gợi nhớ (tùy chọn)</label>
                                            <input type="text" name="token_label" id="mcp_token_label" class="form-control" placeholder="VD: Cursor - Đối tác Tuấn Anh">
                                        </div>
                                        <div class="col-md-3">
                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="ph ph-plus-circle me-1"></i> Cấp Token MCP
                                            </button>
                                        </div>
                                    </form>

                                    <!-- Token List Table -->
                                    <div class="table-responsive">
                                        <table class="table table-hover table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Nhãn Token</th>
                                                    <th>Partner / Customer</th>
                                                    <th>Vai trò hiệu lực</th>
                                                    <th>Phạm vi</th>
                                                    <th>Prefix</th>
                                                    <th>Lần dùng cuối</th>
                                                    <th>Trạng thái</th>
                                                    <th class="text-end">Thao tác</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($scoped_mcp_tokens)): ?>
                                                    <tr>
                                                        <td colspan="8" class="text-center text-muted py-3">Chưa có Token MCP phân quyền nào được cấp.</td>
                                                    </tr>
                                                <?php else: ?>
                                                    <?php foreach ($scoped_mcp_tokens as $tok): ?>
                                                        <tr>
                                                            <td><strong><?php echo esc_html($tok->token_label); ?></strong></td>
                                                            <td>
                                                                <?php echo esc_html(($tok->user_code ? $tok->user_code . ' - ' : '') . ($tok->user_name ?: ('User #' . $tok->im_user_id))); ?>
                                                                <small class="d-block text-muted">im_user_id: #<?php echo intval($tok->im_user_id); ?> (<?php echo esc_html($tok->user_type ?: 'N/A'); ?>)</small>
                                                            </td>
                                                            <td>
                                                                <?php if ($tok->effective_role === 'PARTNER'): ?>
                                                                    <span class="badge bg-primary">PARTNER (11 tools)</span>
                                                                <?php elseif ($tok->effective_role === 'CUSTOMER'): ?>
                                                                    <span class="badge bg-success">CUSTOMER (7 tools)</span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-secondary">INACTIVE</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <?php if ($tok->effective_role === 'PARTNER'): ?>
                                                                    Bản thân + <?php echo intval($tok->managed_count); ?> KH
                                                                <?php else: ?>
                                                                    Chỉ bản thân
                                                                <?php endif; ?>
                                                            </td>
                                                            <td><code><?php echo esc_html($tok->token_prefix); ?>...</code></td>
                                                            <td><small><?php echo $tok->last_used_at ? esc_html($tok->last_used_at) : '<span class="text-muted">Chưa dùng</span>'; ?></small></td>
                                                            <td>
                                                                <?php if (intval($tok->is_active) === 1): ?>
                                                                    <span class="badge bg-success">Hoạt động</span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-warning text-dark">Đã khóa</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="text-end text-nowrap">
                                                                <form method="post" class="d-inline">
                                                                    <?php wp_nonce_field('api_settings_action', 'api_settings_nonce'); ?>
                                                                    <input type="hidden" name="action" value="toggle_mcp_token">
                                                                    <input type="hidden" name="token_id" value="<?php echo intval($tok->id); ?>">
                                                                    <input type="hidden" name="new_active_state" value="<?php echo intval($tok->is_active) === 1 ? 0 : 1; ?>">
                                                                    <button type="submit" class="btn btn-sm <?php echo intval($tok->is_active) === 1 ? 'btn-outline-warning' : 'btn-outline-success'; ?>">
                                                                        <?php echo intval($tok->is_active) === 1 ? 'Khóa' : 'Mở khóa'; ?>
                                                                    </button>
                                                                </form>
                                                                <form method="post" class="d-inline" onsubmit="return confirm('Xác nhận xóa vĩnh viễn Token MCP này?');">
                                                                    <?php wp_nonce_field('api_settings_action', 'api_settings_nonce'); ?>
                                                                    <input type="hidden" name="action" value="delete_mcp_token">
                                                                    <input type="hidden" name="token_id" value="<?php echo intval($tok->id); ?>">
                                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Xóa</button>
                                                                </form>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- New endpoints documentation -->
                        <div class="col-md-8 col-lg-6 mt-4">
                            <div class="card">
                                <div class="card-body">
                                    <h4 class="mb-4">Additional API Endpoints</h4>
                                    
                                    <!-- Update Partner API -->
                                    <div class="mb-4">
                                        <h5 class="fw-bold">Update Partner API</h5>
                                        <p>Update an existing partner's information.</p>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Endpoint:</label>
                                            <div class="input-group">
                                                <input type="text" class="form-control" value="<?php echo esc_url(rest_url('bookorder/v1/update-partner/{id}')); ?>" readonly>
                                                <button class="btn btn-secondary d-flex align-items-center" type="button" onclick="copyEndpoint(this)">
                                                    <i class="ph ph-copy"></i>
                                                </button>
                                            </div>
                                            <small class="form-text text-muted">Replace {id} with the actual user ID</small>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Method:</label>
                                            <p><code>PUT</code></p>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Headers:</label>
                                            <pre class="bg-light p-3 border rounded"><code>X-API-KEY: your_api_key
Content-Type: application/json</code></pre>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Parameters:</label>
                                            <pre class="bg-light p-3 border rounded"><code>{
  "name": "Updated Partner Name",
  "email": "updated@example.com",
  "phone_number": "0987654321",
  "address": "New Address",
  "notes": "Updated notes"
}</code></pre>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Notes:</label>
                                            <p>Only include the fields you want to update. All fields are optional.</p>
                                        </div>
                                    </div>
                                    
                                    <!-- Add Contact API -->
                                    <div>
                                        <h5 class="fw-bold">Add Contact API</h5>
                                        <p>Add a new contact for a business customer.</p>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Endpoint:</label>
                                            <div class="input-group">
                                                <input type="text" class="form-control" value="<?php echo esc_url(rest_url('bookorder/v1/add-contact')); ?>" readonly>
                                                <button class="btn btn-secondary d-flex align-items-center" type="button" onclick="copyEndpoint(this)">
                                                    <i class="ph ph-copy"></i>
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Method:</label>
                                            <p><code>POST</code></p>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Headers:</label>
                                            <pre class="bg-light p-3 border rounded"><code>X-API-KEY: your_api_key
Content-Type: application/json</code></pre>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Parameters:</label>
                                            <pre class="bg-light p-3 border rounded"><code>{
  "user_id": 123,
  "full_name": "Contact Name",
  "email": "contact@example.com",
  "phone_number": "1234567890",
  "position": "CEO",
  "is_primary": true
}</code></pre>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="fw-bold">Required Fields:</label>
                                            <ul class="list-group">
                                                <li class="list-group-item"><code>user_id</code> - ID of the business user</li>
                                                <li class="list-group-item"><code>full_name</code> - Name of the contact person</li>
                                            </ul>
                                        </div>
                                        
                                        <div class="form-group mt-3">
                                            <label class="fw-bold">Notes:</label>
                                            <p>This API only works for users with <code>user_type</code> set to <code>BUSINESS</code>.</p>
                                        </div>
                                    </div>
                                    
                                    <!-- Search Partners API -->
                                    <div class="mt-4">
                                        <h5 class="fw-bold">Search Partners API</h5>
                                        <p>Search for partners in the database using keywords and filters.</p>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Endpoint:</label>
                                            <div class="input-group">
                                                <input type="text" class="form-control" value="<?php echo esc_url(rest_url('bookorder/v1/search-partners')); ?>" readonly>
                                                <button class="btn btn-secondary d-flex align-items-center" type="button" onclick="copyEndpoint(this)">
                                                    <i class="ph ph-copy"></i>
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Method:</label>
                                            <p><code>GET</code></p>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Headers:</label>
                                            <pre class="bg-light p-3 border rounded"><code>X-API-KEY: your_api_key</code></pre>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Parameters:</label>
                                            <ul class="list-group">
                                                <li class="list-group-item"><code>keyword</code> - Search term to match against name, user_code, email, phone_number, tax_code, address</li>
                                                <li class="list-group-item"><code>user_type</code> - Filter by user type (INDIVIDUAL, BUSINESS, PARTNER, SUPPLIER)</li>
                                                <li class="list-group-item"><code>status</code> - Filter by status (ACTIVE, INACTIVE, DELETED)</li>
                                                <li class="list-group-item"><code>page</code> - Page number for pagination (default: 1)</li>
                                                <li class="list-group-item"><code>per_page</code> - Results per page (default: 10)</li>
                                                <li class="list-group-item"><code>include_contacts</code> - Set to true to include contact details for business users</li>
                                            </ul>
                                        </div>
                                        
                                        <div class="form-group mb-3">
                                            <label class="fw-bold">Example URL:</label>
                                            <pre class="bg-light p-3 border rounded"><code><?php echo esc_url(rest_url('bookorder/v1/search-partners')); ?>?keyword=test&user_type=BUSINESS&page=1&per_page=10&include_contacts=true</code></pre>
                                        </div>
                                        
                                        <div class="form-group">
                                            <label class="fw-bold">Notes:</label>
                                            <p>All parameters are optional. If no parameters are provided, all partners will be returned (paginated).</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function copyApiKey() {
    var apiKeyInput = document.getElementById("api-key-display");
    apiKeyInput.select();
    apiKeyInput.setSelectionRange(0, 99999); // For mobile devices
    document.execCommand("copy");
    
    // Show feedback
    var originalBtnContent = event.target.innerHTML;
    event.target.innerHTML = '<i class="ph ph-check"></i>';
    setTimeout(function() {
        event.target.innerHTML = originalBtnContent;
    }, 2000);
}

function copyEndpoint(button) {
    var input = button.previousElementSibling;
    input.select();
    input.setSelectionRange(0, 99999); // For mobile devices
    document.execCommand("copy");

    // Show feedback
    var originalBtnContent = button.innerHTML;
    button.innerHTML = '<i class="ph ph-check"></i>';
    setTimeout(function() {
        button.innerHTML = originalBtnContent;
    }, 2000);
}

function copyTextFromInput(inputId, btn) {
    var input = document.getElementById(inputId);
    if (!input || !input.value) return;
    navigator.clipboard.writeText(input.value);
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="ph ph-check"></i>';
    setTimeout(function() { btn.innerHTML = orig; }, 1800);
}

function copyPreContent(codeId, btn) {
    var el = document.getElementById(codeId);
    if (!el) return;
    navigator.clipboard.writeText(el.textContent);
    var orig = btn.innerHTML;
    btn.innerHTML = '<i class="ph ph-check me-1"></i> Đã copy';
    setTimeout(function() { btn.innerHTML = orig; }, 1800);
}

// Test Cloudflare Connection & Admin Per-User MCP Manager
jQuery(document).ready(function($) {
    var selectedMcpUserId = 0;

    function renderAdminUserMcp(info) {
        selectedMcpUserId = info.inova_user_id;
        $('#admin-mcp-user-empty').addClass('d-none');
        $('#admin-mcp-user-panel').removeClass('d-none');
        $('#admin-mcp-user-key').val(info.api_key || '');
        $('#admin-mcp-user-email').text(info.email || 'N/A');
        $('#admin-mcp-user-last-used').text(info.last_used_at || 'Chưa sử dụng');
        $('#admin-mcp-user-json').text(info.mcp_json_config || '');

        var $badge = $('#admin-mcp-user-status-badge').removeClass('d-none bg-success bg-secondary bg-danger bg-warning');
        if (info.mcp_status === 'BLOCKED') {
            $badge.addClass('bg-danger').text('ĐÃ KHÓA QUYỀN MCP');
            $('#btn-admin-mcp-block').addClass('d-none');
            $('#btn-admin-mcp-unblock').removeClass('d-none');
            $('#btn-admin-mcp-revoke').addClass('d-none');
        } else if (info.has_key) {
            $badge.addClass('bg-success').text('ACTIVE — ' + info.effective_role);
            $('#btn-admin-mcp-block').removeClass('d-none');
            $('#btn-admin-mcp-unblock').addClass('d-none');
            $('#btn-admin-mcp-revoke').removeClass('d-none');
        } else {
            $badge.addClass('bg-secondary').text('CHƯA CÓ KEY — ' + info.effective_role);
            $('#btn-admin-mcp-block').removeClass('d-none');
            $('#btn-admin-mcp-unblock').addClass('d-none');
            $('#btn-admin-mcp-revoke').addClass('d-none');
        }

        var tools = info.allowed_tools || [];
        $('#admin-mcp-tools-count').text(tools.length);
        var html = '';
        tools.forEach(function(t) {
            html += '<span class="badge bg-light text-dark border">' + $('<div>').text(t).html() + '</span>';
        });
        $('#admin-mcp-tools-list').html(html);
    }

    $('#im-mcp-user-selector').on('change', function() {
        var uid = parseInt($(this).val(), 10) || 0;
        $('#admin-mcp-user-alert').html('');
        if (!uid) {
            selectedMcpUserId = 0;
            $('#admin-mcp-user-panel').addClass('d-none');
            $('#admin-mcp-user-status-badge').addClass('d-none');
            $('#admin-mcp-user-empty').removeClass('d-none');
            return;
        }
        $('#admin-mcp-user-loading').removeClass('d-none');
        $('#admin-mcp-user-panel, #admin-mcp-user-empty').addClass('d-none');

        $.post('<?php echo admin_url('admin-ajax.php'); ?>', {
            action: 'im_get_user_mcp_config',
            nonce: '<?php echo esc_js($mcp_user_nonce); ?>',
            inova_user_id: uid
        }).done(function(res) {
            $('#admin-mcp-user-loading').addClass('d-none');
            if (res.success) {
                renderAdminUserMcp(res.data);
            } else {
                $('#admin-mcp-user-alert').html('<div class="alert alert-danger">' + (res.data.message || 'Lỗi tải dữ liệu') + '</div>');
            }
        }).fail(function() {
            $('#admin-mcp-user-loading').addClass('d-none');
            $('#admin-mcp-user-alert').html('<div class="alert alert-danger">Không thể kết nối tới máy chủ.</div>');
        });
    });

    function runAdminMcpAction(mcpAction) {
        if (!selectedMcpUserId) return;
        $('#admin-mcp-user-alert').html('');
        $.post('<?php echo admin_url('admin-ajax.php'); ?>', {
            action: 'im_manage_user_mcp_key',
            nonce: '<?php echo esc_js($mcp_user_nonce); ?>',
            inova_user_id: selectedMcpUserId,
            mcp_action: mcpAction
        }).done(function(res) {
            if (res.success) {
                $('#admin-mcp-user-alert').html('<div class="alert alert-success">' + res.data.message + '</div>');
                renderAdminUserMcp(res.data.info);
            } else {
                $('#admin-mcp-user-alert').html('<div class="alert alert-danger">' + (res.data.message || 'Thao tác thất bại') + '</div>');
            }
        }).fail(function() {
            $('#admin-mcp-user-alert').html('<div class="alert alert-danger">Không thể kết nối tới máy chủ.</div>');
        });
    }

    $('#btn-admin-mcp-generate').on('click', function() {
        if ($('#admin-mcp-user-key').val() && !confirm('Tạo lại Key mới sẽ vô hiệu hóa Key cũ của tài khoản này. Tiếp tục?')) return;
        runAdminMcpAction('generate');
    });
    $('#btn-admin-mcp-revoke').on('click', function() {
        if (!confirm('Thu hồi MCP Key của tài khoản này?')) return;
        runAdminMcpAction('revoke');
    });
    $('#btn-admin-mcp-block').on('click', function() {
        if (!confirm('Khóa quyền MCP sẽ vô hiệu hóa Key hiện tại và ngăn tài khoản tự tạo lại Key. Tiếp tục?')) return;
        runAdminMcpAction('block');
    });
    $('#btn-admin-mcp-unblock').on('click', function() {
        runAdminMcpAction('unblock');
    });
    $('#test-cloudflare-connection').on('click', function() {
        var button = $(this);
        var resultDiv = $('#cloudflare-test-result');
        var apiToken = $('#cloudflare_api_token').val();
        var accountId = $('#cloudflare_account_id').val();

        if (!apiToken || !accountId) {
            resultDiv.html('<div class="alert alert-warning">Vui lòng nhập API Token và Account ID trước.</div>');
            return;
        }

        button.prop('disabled', true).html('<i class="ph ph-spinner ph-spin"></i> Testing...');
        resultDiv.html('<div class="alert alert-info">Đang kiểm tra kết nối...</div>');

        // Save temporarily to options then test
        $.ajax({
            url: '<?php echo admin_url('admin-ajax.php'); ?>',
            type: 'POST',
            data: {
                action: 'test_cloudflare_connection',
                api_token: apiToken,
                account_id: accountId,
                nonce: '<?php echo wp_create_nonce('cloudflare_test_nonce'); ?>'
            },
            success: function(response) {
                button.prop('disabled', false).html('<i class="ph ph-plugs-connected"></i> Test Connection');

                if (response.success) {
                    resultDiv.html('<div class="alert alert-success"><strong>Kết nối thành công!</strong><br>' + response.data.message + '</div>');
                } else {
                    resultDiv.html('<div class="alert alert-danger"><strong>Lỗi kết nối:</strong><br>' + response.data.message + '</div>');
                }
            },
            error: function(jqXHR) {
                button.prop('disabled', false).html('<i class="ph ph-plugs-connected"></i> Test Connection');
                console.error('Test error:', jqXHR.responseText);
                resultDiv.html('<div class="alert alert-danger"><strong>Lỗi:</strong> Không thể kết nối đến server.</div>');
            }
        });
    });
});
</script>

<?php get_footer(); ?>