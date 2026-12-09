<?php
/*
    Template Name: System Settings
*/

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_vat'])) {
    if (isset($_POST['system_settings_nonce']) && wp_verify_nonce($_POST['system_settings_nonce'], 'system_settings_action')) {
        $action = sanitize_text_field($_POST['update_vat']);

        if ($action === 'save_vat_settings') {
            $vat_rates = array();
            $service_types = array('Hosting', 'Domain', 'Website', 'Maintenance');
            foreach ($service_types as $service_type) {
                if (isset($_POST['vat_rate_' . $service_type])) {
                    $vat_rates[$service_type] = floatval($_POST['vat_rate_' . $service_type]);
                }
            }
            if (update_option('inova_vat_rates', $vat_rates)) {
                $message = 'Cập nhật cấu hình VAT thành công!';
                $message_type = 'success';
            } else {
                $message = 'Không có thay đổi nào được cập nhật cho VAT.';
                $message_type = 'info';
            }
        } elseif ($action === 'save_cloudflare_settings') {
            update_option('cloudflare_api_token', sanitize_text_field($_POST['cloudflare_api_token']));
            update_option('cloudflare_account_id', sanitize_text_field($_POST['cloudflare_account_id']));
            $message = 'Cài đặt Cloudflare đã được lưu thành công!';
            $message_type = 'success';
        } elseif ($action === 'save_apilayer_settings' || $action === 'save_whois_settings') {
            if (isset($_POST['apilayer_whois_api_key'])) {
                update_option('apilayer_whois_api_key', sanitize_text_field($_POST['apilayer_whois_api_key']));
            }
            if (isset($_POST['bkns_whois_api_key'])) {
                update_option('bkns_whois_api_key', sanitize_text_field($_POST['bkns_whois_api_key']));
            }
            $message = 'Cài đặt WHOIS đã được lưu thành công!';
            $message_type = 'success';
        } elseif ($action === 'save_payment_settings') {
            // Save payment settings for both account types
            update_option('payment_bank_code_no_vat', sanitize_text_field($_POST['payment_bank_code_no_vat']));
            update_option('payment_account_number_no_vat', sanitize_text_field($_POST['payment_account_number_no_vat']));
            update_option('payment_bank_code_with_vat', sanitize_text_field($_POST['payment_bank_code_with_vat']));
            update_option('payment_account_number_with_vat', sanitize_text_field($_POST['payment_account_number_with_vat']));

            // Also update old keys for backward compatibility (use no_vat as default)
            update_option('payment_bank_code', sanitize_text_field($_POST['payment_bank_code_no_vat']));
            update_option('payment_account_number', sanitize_text_field($_POST['payment_account_number_no_vat']));

            $message = 'Cài đặt thanh toán QR đã được lưu thành công!';
            $message_type = 'success';
        } elseif ($action === 'save_webhook_settings') {
            // Save webhook settings
            update_option('inova_webhook_url', sanitize_text_field(wp_unslash($_POST['inova_webhook_url'] ?? '')));
            update_option('inova_webhook_secret', sanitize_text_field(wp_unslash($_POST['inova_webhook_secret'] ?? '')));
            update_option('inova_webhook_enabled_renewal', isset($_POST['inova_webhook_enabled_renewal']) ? 1 : 0);
            update_option('inova_webhook_enabled_expiry', isset($_POST['inova_webhook_enabled_expiry']) ? 1 : 0);
            update_option('inova_webhook_enabled_website_status', isset($_POST['inova_webhook_enabled_website_status']) ? 1 : 0);
            update_option('inova_website_check_interval', max(5, intval($_POST['inova_website_check_interval'])));
            update_option('inova_website_max_active_hours', max(1, intval($_POST['inova_website_max_active_hours'])));
            $retention_days = max(1, intval($_POST['inova_webhook_log_retention_days']));
            update_option('inova_webhook_log_retention_days', $retention_days);
            update_option('inova_website_log_retention_days', $retention_days);

            // Re-schedule cron when interval changes
            if (function_exists('schedule_expiry_check_cron')) {
                schedule_expiry_check_cron(true);
            }

            $message = 'Cài đặt Webhook & Cronjob đã được lưu thành công!';
            $message_type = 'success';
        } elseif ($action === 'test_webhook_settings') {
            $test_url = sanitize_text_field(wp_unslash($_POST['inova_webhook_url'] ?? get_option('inova_webhook_url', '')));
            $test_secret = sanitize_text_field(wp_unslash($_POST['inova_webhook_secret'] ?? get_option('inova_webhook_secret', '')));
            $test_res = send_webhook_data(
                array('source' => 'id.inova.io.vn', 'tested_at' => current_time('Y-m-d H:i:s')),
                'test_webhook',
                array(
                    'webhook_url' => $test_url,
                    'webhook_secret' => $test_secret,
                    'return_details' => true
                )
            );
            if (!empty($test_res['success'])) {
                $sign_note = !empty($test_res['signed']) ? ' (có chữ ký HMAC-SHA256)' : ' (không ký HMAC)';
                $message = 'Gửi thử Webhook thành công! HTTP ' . intval($test_res['status_code']) . $sign_note . '.';
                $message_type = 'success';
            } else {
                $err_detail = !empty($test_res['error_message']) ? $test_res['error_message'] : 'Lỗi không xác định';
                $resp_snippet = !empty($test_res['response_body']) ? ' - Phản hồi: ' . substr(strip_tags($test_res['response_body']), 0, 200) : '';
                $message = 'Gửi thử Webhook thất bại (' . $err_detail . ')' . $resp_snippet;
                $message_type = 'error';
            }
        }
    } else {
        $message = 'Lỗi bảo mật!';
        $message_type = 'error';
    }
}

// Get current settings
$vat_rates = get_current_vat_rates();
$cloudflare_api_token = get_option('cloudflare_api_token', '');
$cloudflare_account_id = get_option('cloudflare_account_id', '');
$apilayer_whois_api_key = get_option('apilayer_whois_api_key', '');
$bkns_whois_api_key = get_option('bkns_whois_api_key', '');

// Get payment settings for both account types
$payment_bank_code_no_vat = get_option('payment_bank_code_no_vat', '');
$payment_account_number_no_vat = get_option('payment_account_number_no_vat', '');
$payment_bank_code_with_vat = get_option('payment_bank_code_with_vat', '');
$payment_account_number_with_vat = get_option('payment_account_number_with_vat', '');

// Get webhook settings
$webhook_url = get_option('inova_webhook_url', 'https://ai.inova.io.vn/webhook-test/inova-manager');
$webhook_secret = get_option('inova_webhook_secret', '');
$webhook_enabled_renewal = get_option('inova_webhook_enabled_renewal', 1);
$webhook_enabled_expiry = get_option('inova_webhook_enabled_expiry', 1);
$webhook_enabled_website_status = get_option('inova_webhook_enabled_website_status', 1);
$website_check_interval = get_option('inova_website_check_interval', 20);
$website_max_active_hours = get_option('inova_website_max_active_hours', 6);
$webhook_log_retention_days = get_option('inova_website_log_retention_days', get_option('inova_webhook_log_retention_days', 7));

// Static banks list from Sepay
$banks_list = array(
    array('name' => 'Ngân hàng TMCP Công thương Việt Nam', 'code' => 'ICB', 'bin' => '970415', 'short_name' => 'VietinBank'),
    array('name' => 'Ngân hàng TMCP Ngoại thương Việt Nam', 'code' => 'VCB', 'bin' => '970436', 'short_name' => 'Vietcombank'),
    array('name' => 'Ngân hàng TMCP Đầu tư và Phát triển Việt Nam', 'code' => 'BIDV', 'bin' => '970418', 'short_name' => 'BIDV'),
    array('name' => 'Ngân hàng Nông nghiệp và Phát triển Nông thôn Việt Nam', 'code' => 'VBA', 'bin' => '970405', 'short_name' => 'Agribank'),
    array('name' => 'Ngân hàng TMCP Á Châu', 'code' => 'ACB', 'bin' => '970416', 'short_name' => 'ACB'),
    array('name' => 'Ngân hàng TMCP Đông Á', 'code' => 'DOB', 'bin' => '970406', 'short_name' => 'DongABank'),
    array('name' => 'Ngân hàng TMCP Phương Đông', 'code' => 'OCB', 'bin' => '970448', 'short_name' => 'OCB'),
    array('name' => 'Ngân hàng TMCP Quốc tế Việt Nam', 'code' => 'VIB', 'bin' => '970441', 'short_name' => 'VIB'),
    array('name' => 'Ngân hàng TMCP Sài Gòn Thương Tín', 'code' => 'STB', 'bin' => '970403', 'short_name' => 'Sacombank'),
    array('name' => 'Ngân hàng TMCP Sài Gòn - Hà Nội', 'code' => 'SHB', 'bin' => '970443', 'short_name' => 'SHB'),
    array('name' => 'Ngân hàng TMCP Kỹ thương Việt Nam', 'code' => 'TCB', 'bin' => '970407', 'short_name' => 'Techcombank'),
    array('name' => 'Ngân hàng TMCP Việt Nam Thịnh Vượng', 'code' => 'VPB', 'bin' => '970432', 'short_name' => 'VPBank'),
    array('name' => 'Ngân hàng TMCP Tiên Phong', 'code' => 'TPB', 'bin' => '970423', 'short_name' => 'TPBank'),
    array('name' => 'Ngân hàng TMCP Bản Việt', 'code' => 'VCCB', 'bin' => '970454', 'short_name' => 'VietCapitalBank'),
    array('name' => 'Ngân hàng TMCP Xuất Nhập khẩu Việt Nam', 'code' => 'EIB', 'bin' => '970431', 'short_name' => 'Eximbank'),
    array('name' => 'Ngân hàng TMCP Hàng Hải', 'code' => 'MSB', 'bin' => '970426', 'short_name' => 'MSB'),
    array('name' => 'Ngân hàng TMCP Quân đội', 'code' => 'MBB', 'bin' => '970422', 'short_name' => 'MBBank'),
    array('name' => 'Ngân hàng TMCP Việt Á', 'code' => 'VAB', 'bin' => '970427', 'short_name' => 'VietABank'),
    array('name' => 'Ngân hàng TMCP Nam Á', 'code' => 'NAB', 'bin' => '970428', 'short_name' => 'NamABank'),
    array('name' => 'Ngân hàng TMCP Bưu điện Liên Việt', 'code' => 'LPB', 'bin' => '970449', 'short_name' => 'LienVietPostBank'),
    array('name' => 'Ngân hàng TMCP Phát triển Thành phố Hồ Chí Minh', 'code' => 'HDB', 'bin' => '970437', 'short_name' => 'HDBank'),
    array('name' => 'Ngân hàng TMCP Bảo Việt', 'code' => 'BVB', 'bin' => '970438', 'short_name' => 'BaoVietBank'),
    array('name' => 'Ngân hàng TMCP Đại Chúng Việt Nam', 'code' => 'PVCB', 'bin' => '970412', 'short_name' => 'PVcomBank'),
    array('name' => 'Ngân hàng TMCP Sài Gòn Công Thương', 'code' => 'SGICB', 'bin' => '970400', 'short_name' => 'SaigonBank'),
    array('name' => 'Ngân hàng TMCP Bắc Á', 'code' => 'BAB', 'bin' => '970409', 'short_name' => 'BacABank'),
    array('name' => 'Ngân hàng TMCP Đại Dương', 'code' => 'Oceanbank', 'bin' => '970414', 'short_name' => 'Oceanbank'),
    array('name' => 'Ngân hàng TMCP Kiên Long', 'code' => 'KLB', 'bin' => '970452', 'short_name' => 'KienLongBank'),
    array('name' => 'Ngân hàng TMCP Phương Nam', 'code' => 'VNMART', 'bin' => '970430', 'short_name' => 'PGBank'),
    array('name' => 'Ngân hàng TMCP Xăng dầu Petrolimex', 'code' => 'PGB', 'bin' => '970430', 'short_name' => 'PGBank'),
    array('name' => 'Ngân hàng TMCP Việt Nam Thương Tín', 'code' => 'CTG', 'bin' => '970446', 'short_name' => 'VietBank'),
    array('name' => 'Ngân hàng TMCP Á Châu', 'code' => 'ABB', 'bin' => '970425', 'short_name' => 'ABBank'),
    array('name' => 'Ngân hàng TMCP Sài Gòn', 'code' => 'SCB', 'bin' => '970429', 'short_name' => 'SCB'),
    array('name' => 'Ngân hàng TMCP Quốc Dân', 'code' => 'NVB', 'bin' => '970419', 'short_name' => 'NCB'),
    array('name' => 'Ngân hàng TMCP An Bình', 'code' => 'ABBank', 'bin' => '970425', 'short_name' => 'ABBANK'),
    array('name' => 'Ngân hàng TMCP Đông Nam Á', 'code' => 'SEAB', 'bin' => '970440', 'short_name' => 'SeABank'),
    array('name' => 'Ngân hàng số CAKE by VPBank', 'code' => 'CAKE', 'bin' => '546034', 'short_name' => 'CAKE'),
    array('name' => 'Ngân hàng số Ubank by VPBank', 'code' => 'Ubank', 'bin' => '546035', 'short_name' => 'Ubank'),
    array('name' => 'Ngân hàng TNHH MTV CIMB Việt Nam', 'code' => 'CIMB', 'bin' => '422589', 'short_name' => 'CIMB'),
    array('name' => 'Ngân hàng TNHH MTV Standard Chartered Bank Việt Nam', 'code' => 'SCVN', 'bin' => '970410', 'short_name' => 'StandardChartered'),
    array('name' => 'Ngân hàng TNHH MTV Public Việt Nam', 'code' => 'PBVN', 'bin' => '970439', 'short_name' => 'PublicBank'),
    array('name' => 'Ngân hàng TNHH MTV HSBC Việt Nam', 'code' => 'HSBC', 'bin' => '458761', 'short_name' => 'HSBC'),
    array('name' => 'Ngân hàng TNHH MTV Woori Việt Nam', 'code' => 'WVN', 'bin' => '970457', 'short_name' => 'Woori'),
    array('name' => 'Ngân hàng Liên doanh Việt - Nga', 'code' => 'VRB', 'bin' => '970421', 'short_name' => 'VRB'),
    array('name' => 'Ngân hàng Nonghyup - Chi nhánh Hà Nội', 'code' => 'NHB HN', 'bin' => '801011', 'short_name' => 'Nonghyup'),
    array('name' => 'Ngân hàng KEB Hana – Chi nhánh TP.HCM', 'code' => 'KEBHANAHCM', 'bin' => '970467', 'short_name' => 'KEBHanaHCM'),
    array('name' => 'Ngân hàng KEB Hana – Chi nhánh Hà Nội', 'code' => 'KEBHANAHN', 'bin' => '970466', 'short_name' => 'KEBHanaHN'),
    array('name' => 'Ngân hàng Kookmin - Chi nhánh Hà Nội', 'code' => 'KBHN', 'bin' => '970462', 'short_name' => 'KookminHN'),
    array('name' => 'Ngân hàng Kookmin - Chi nhánh TP.HCM', 'code' => 'KBHCM', 'bin' => '970463', 'short_name' => 'KookminHCM'),
    array('name' => 'Ngân hàng Shinhan Việt Nam', 'code' => 'SHBVN', 'bin' => '970424', 'short_name' => 'ShinhanBank'),
    array('name' => 'Ngân hàng TNHH MTV Hong Leong Việt Nam', 'code' => 'HLBVN', 'bin' => '970442', 'short_name' => 'HongLeong'),
    array('name' => 'Ngân hàng United Overseas - Chi nhánh TP.HCM', 'code' => 'UOB', 'bin' => '970458', 'short_name' => 'UnitedOverseas'),
    array('name' => 'Ngân hàng Đại chúng TNHH Kasikornbank', 'code' => 'Kasikornbank', 'bin' => '668888', 'short_name' => 'Kasikornbank'),
    array('name' => 'Ngân hàng TNHH Indovina', 'code' => 'IVB', 'bin' => '970434', 'short_name' => 'Indovina')
);


get_header();
?>
<div class="content-wrapper">
    <div class="row">
        <div class="col-lg-8 mx-auto">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h4 class="card-title">
                            <i class="ph ph-gear me-2"></i>
                            Cài đặt hệ thống
                        </h4>
                    </div>

                    <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                        <?php if ($message_type === 'success'): ?>
                            <i class="ph ph-check-circle me-2"></i>
                        <?php elseif ($message_type === 'info'): ?>
                            <i class="ph ph-info me-2"></i>
                        <?php else: ?>
                            <i class="ph ph-x-circle me-2"></i>
                        <?php endif; ?>
                        <?php echo $message; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php endif; ?>

                    <!-- Nav tabs -->
                    <ul class="nav nav-tabs" id="systemSettingsTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="vat-tab" data-bs-toggle="tab" data-bs-target="#vat" type="button" role="tab" aria-controls="vat" aria-selected="true">
                                <i class="ph ph-percent me-2"></i>Cấu hình VAT
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="cloudflare-tab" data-bs-toggle="tab" data-bs-target="#cloudflare" type="button" role="tab" aria-controls="cloudflare" aria-selected="false">
                                <i class="ph ph-cloud-arrow-up me-2"></i>Cloudflare API
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="whois-tab" data-bs-toggle="tab" data-bs-target="#whois" type="button" role="tab" aria-controls="whois" aria-selected="false">
                                <i class="ph ph-globe me-2"></i>Cài đặt WHOIS
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="payment-tab" data-bs-toggle="tab" data-bs-target="#payment" type="button" role="tab" aria-controls="payment" aria-selected="false">
                                <i class="ph ph-qr-code me-2"></i>Thanh toán QR
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="webhook-tab" data-bs-toggle="tab" data-bs-target="#webhook" type="button" role="tab" aria-controls="webhook" aria-selected="false">
                                <i class="ph ph-webhook me-2"></i>Webhook
                            </button>
                        </li>
                    </ul>

                    <!-- Tab panes -->
                    <div class="tab-content pt-4">
                        <!-- VAT Settings Tab -->
                        <div class="tab-pane fade show active" id="vat" role="tabpanel" aria-labelledby="vat-tab">
                            <form method="POST">
                                <?php wp_nonce_field('system_settings_action', 'system_settings_nonce'); ?>
                                <input type="hidden" name="update_vat" value="save_vat_settings">
                                <div class="alert alert-info">
                                    <i class="ph ph-info me-2"></i>
                                    <strong>Hướng dẫn:</strong> VAT được áp dụng tự động khi tạo hóa đơn.
                                </div>
                                <div class="row">
                                    <!-- Hosting VAT -->
                                    <div class="col-md-6 mb-4">
                                        <div class="card border-danger h-100">
                                            <div class="card-header bg-danger text-white"><h5 class="mb-0"><i class="ph ph-cloud me-2"></i>Hosting</h5></div>
                                            <div class="card-body">
                                                <label class="form-label fw-bold">VAT Rate (%)</label>
                                                <div class="input-group">
                                                    <input type="number" class="form-control" name="vat_rate_Hosting" value="<?php echo isset($vat_rates['Hosting']) ? $vat_rates['Hosting'] : 10.00; ?>" step="0.01" min="0" max="100">
                                                    <span class="input-group-text">%</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Domain VAT -->
                                    <div class="col-md-6 mb-4">
                                        <div class="card border-primary h-100">
                                            <div class="card-header bg-primary text-white"><h5 class="mb-0"><i class="ph ph-globe me-2"></i>Domain</h5></div>
                                            <div class="card-body">
                                                <label class="form-label fw-bold">VAT Rate (%)</label>
                                                <div class="input-group">
                                                    <input type="number" class="form-control" name="vat_rate_Domain" value="<?php echo isset($vat_rates['Domain']) ? $vat_rates['Domain'] : 10.00; ?>" step="0.01" min="0" max="100">
                                                    <span class="input-group-text">%</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Website VAT -->
                                    <div class="col-md-6 mb-4">
                                        <div class="card border-info h-100">
                                            <div class="card-header bg-info text-white"><h5 class="mb-0"><i class="ph ph-browser me-2"></i>Website</h5></div>
                                            <div class="card-body">
                                                <label class="form-label fw-bold">VAT Rate (%)</label>
                                                <div class="input-group">
                                                    <input type="number" class="form-control" name="vat_rate_Website" value="<?php echo isset($vat_rates['Website']) ? $vat_rates['Website'] : 0.00; ?>" step="0.01" min="0" max="100">
                                                    <span class="input-group-text">%</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- Maintenance VAT -->
                                    <div class="col-md-6 mb-4">
                                        <div class="card border-warning h-100">
                                            <div class="card-header bg-warning text-dark"><h5 class="mb-0"><i class="ph ph-wrench me-2"></i>Maintenance</h5></div>
                                            <div class="card-body">
                                                <label class="form-label fw-bold">VAT Rate (%)</label>
                                                <div class="input-group">
                                                    <input type="number" class="form-control" name="vat_rate_Maintenance" value="<?php echo isset($vat_rates['Maintenance']) ? $vat_rates['Maintenance'] : 0.00; ?>" step="0.01" min="0" max="100">
                                                    <span class="input-group-text">%</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-center mt-4">
                                    <button type="submit" class="btn btn-primary btn-lg"><i class="ph ph-check me-2"></i>Lưu cấu hình VAT</button>
                                </div>
                            </form>
                        </div>

                        <!-- Cloudflare Settings Tab -->
                        <div class="tab-pane fade" id="cloudflare" role="tabpanel" aria-labelledby="cloudflare-tab">
                            <form method="post">
                                <?php wp_nonce_field('system_settings_action', 'system_settings_nonce'); ?>
                                <input type="hidden" name="update_vat" value="save_cloudflare_settings">
                                <p class="card-text">Nhập Cloudflare API Token và Account ID để bật tính năng import website.</p>
                                <div class="mb-3">
                                    <label for="cloudflare_api_token" class="form-label fw-bold">API Token</label>
                                    <input type="password" class="form-control" id="cloudflare_api_token" name="cloudflare_api_token" value="<?php echo esc_attr($cloudflare_api_token); ?>" placeholder="Nhập Cloudflare API Token của bạn">
                                    <small class="form-text text-muted">Tạo token với quyền "Zone:Read" và "DNS:Read".</small>
                                </div>
                                <div class="mb-3">
                                    <label for="cloudflare_account_id" class="form-label fw-bold">Account ID</label>
                                    <input type="text" class="form-control" id="cloudflare_account_id" name="cloudflare_account_id" value="<?php echo esc_attr($cloudflare_account_id); ?>" placeholder="Nhập Cloudflare Account ID của bạn">
                                    <small class="form-text text-muted">Bạn có thể tìm thấy ID này trên trang chính của Cloudflare dashboard.</small>
                                </div>
                                <button type="submit" class="btn btn-info"><i class="ph ph-floppy-disk"></i> Lưu cài đặt Cloudflare</button>
                            </form>
                        </div>

                        <!-- WHOIS Settings Tab -->
                        <div class="tab-pane fade" id="whois" role="tabpanel" aria-labelledby="whois-tab">
                            <form method="post">
                                <?php wp_nonce_field('system_settings_action', 'system_settings_nonce'); ?>
                                <input type="hidden" name="update_vat" value="save_whois_settings">
                                <p class="card-text text-muted mb-4">Cấu hình API Key tra cứu thông tin tên miền tự động khi thêm mới hoặc chỉnh sửa tên miền trong hệ thống.</p>
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <div class="card h-100 border">
                                            <div class="card-header bg-light">
                                                <h6 class="mb-0 fw-bold"><i class="ph ph-globe me-2 text-primary"></i>BKNS WHOIS API <span class="badge bg-primary text-white ms-1">Tên miền .VN</span></h6>
                                            </div>
                                            <div class="card-body">
                                                <div class="mb-3">
                                                    <label for="bkns_whois_api_key" class="form-label fw-bold">BKNS API Key (X-API-Key)</label>
                                                    <input type="password" class="form-control" id="bkns_whois_api_key" name="bkns_whois_api_key" value="<?php echo esc_attr($bkns_whois_api_key); ?>" placeholder="Nhập API Key BKNS (X-API-Key)">
                                                    <small class="form-text text-muted">Dành cho tên miền quốc gia Việt Nam (<code>.vn</code>, <code>.com.vn</code>, <code>.edu.vn</code>,...). Dữ liệu trực tiếp từ VNNIC qua BKNS Whois API (<a href="https://whois.bkns.vn/vi/docs" target="_blank" rel="noopener">Xem tài liệu</a>).</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-3">
                                        <div class="card h-100 border">
                                            <div class="card-header bg-light">
                                                <h6 class="mb-0 fw-bold"><i class="ph ph-globe-hemisphere-west me-2 text-secondary"></i>APILayer WHOIS API <span class="badge bg-secondary text-white ms-1">Tên miền Quốc Tế</span></h6>
                                            </div>
                                            <div class="card-body">
                                                <div class="mb-3">
                                                    <label for="apilayer_whois_api_key" class="form-label fw-bold">APILayer API Key (apikey)</label>
                                                    <input type="password" class="form-control" id="apilayer_whois_api_key" name="apilayer_whois_api_key" value="<?php echo esc_attr($apilayer_whois_api_key); ?>" placeholder="Nhập API Key APILayer">
                                                    <small class="form-text text-muted">Dành cho các tên miền quốc tế (<code>.com</code>, <code>.net</code>, <code>.org</code>,...).</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-3">
                                    <button type="submit" class="btn btn-info"><i class="ph ph-floppy-disk me-1"></i> Lưu cài đặt WHOIS</button>
                                </div>
                            </form>
                        </div>

                        <!-- Payment QR Settings Tab -->
                        <div class="tab-pane fade" id="payment" role="tabpanel" aria-labelledby="payment-tab">
                            <form method="post">
                                <?php wp_nonce_field('system_settings_action', 'system_settings_nonce'); ?>
                                <input type="hidden" name="update_vat" value="save_payment_settings">

                                <div class="alert alert-info">
                                    <i class="ph ph-info me-2"></i>
                                    <strong>Hướng dẫn:</strong> Cấu hình 2 tài khoản ngân hàng riêng biệt để tự động tạo mã QR thanh toán trên hóa đơn dựa trên loại khách hàng (có/không nhận hóa đơn đỏ).
                                </div>

                                <!-- Section 1: Account for customers WITHOUT VAT invoice -->
                                <div class="card border-success mb-4">
                                    <div class="card-header bg-success text-white">
                                        <h6 class="mb-0">
                                            <i class="ph ph-file me-2"></i>Tài khoản cho khách KHÔNG nhận hóa đơn đỏ
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="payment_bank_code_no_vat" class="form-label fw-bold">Ngân hàng <span class="text-danger">*</span></label>
                                                    <select class="form-select" id="payment_bank_code_no_vat" name="payment_bank_code_no_vat">
                                                        <option value="">-- Chọn ngân hàng --</option>
                                                        <?php if (!empty($banks_list)): ?>
                                                            <?php foreach ($banks_list as $bank): ?>
                                                                <option value="<?php echo esc_attr($bank['short_name']); ?>"
                                                                        <?php selected($payment_bank_code_no_vat, $bank['short_name']); ?>>
                                                                    <?php echo esc_html($bank['name']); ?> (<?php echo esc_html($bank['short_name']); ?>)
                                                                </option>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </select>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="payment_account_number_no_vat" class="form-label fw-bold">Số tài khoản <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control" id="payment_account_number_no_vat" name="payment_account_number_no_vat" value="<?php echo esc_attr($payment_account_number_no_vat); ?>" placeholder="Nhập số tài khoản">
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <?php if (!empty($payment_account_number_no_vat) && !empty($payment_bank_code_no_vat)): ?>
                                                <div class="text-center">
                                                    <p class="fw-bold mb-2">
                                                        <i class="ph ph-eye me-2"></i>Xem trước QR Code
                                                    </p>
                                                    <img src="https://img.vietqr.io/image/<?php echo esc_attr($payment_bank_code_no_vat); ?>-<?php echo esc_attr($payment_account_number_no_vat); ?>-compact2.jpg?amount=100000&addInfo=Test"
                                                         alt="QR Code Preview"
                                                         style="max-width: 200px;"
                                                         class="img-fluid rounded border p-2">
                                                    <p class="text-muted mt-2 mb-0 small">
                                                        <i class="ph ph-info me-1"></i>Ví dụ: 100,000 VNĐ
                                                    </p>
                                                </div>
                                                <?php else: ?>
                                                <div class="alert alert-warning mb-0">
                                                    <i class="ph ph-warning me-2"></i>
                                                    Chưa cấu hình tài khoản
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Section 2: Account for customers WITH VAT invoice -->
                                <div class="card border-warning mb-4">
                                    <div class="card-header bg-warning text-dark">
                                        <h6 class="mb-0">
                                            <i class="ph ph-file-text me-2"></i>Tài khoản cho khách CÓ nhận hóa đơn đỏ
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label for="payment_bank_code_with_vat" class="form-label fw-bold">Ngân hàng <span class="text-danger">*</span></label>
                                                    <select class="form-select" id="payment_bank_code_with_vat" name="payment_bank_code_with_vat">
                                                        <option value="">-- Chọn ngân hàng --</option>
                                                        <?php if (!empty($banks_list)): ?>
                                                            <?php foreach ($banks_list as $bank): ?>
                                                                <option value="<?php echo esc_attr($bank['short_name']); ?>"
                                                                        <?php selected($payment_bank_code_with_vat, $bank['short_name']); ?>>
                                                                    <?php echo esc_html($bank['name']); ?> (<?php echo esc_html($bank['short_name']); ?>)
                                                                </option>
                                                            <?php endforeach; ?>
                                                        <?php endif; ?>
                                                    </select>
                                                </div>

                                                <div class="mb-3">
                                                    <label for="payment_account_number_with_vat" class="form-label fw-bold">Số tài khoản <span class="text-danger">*</span></label>
                                                    <input type="text" class="form-control" id="payment_account_number_with_vat" name="payment_account_number_with_vat" value="<?php echo esc_attr($payment_account_number_with_vat); ?>" placeholder="Nhập số tài khoản">
                                                </div>
                                            </div>

                                            <div class="col-md-6">
                                                <?php if (!empty($payment_account_number_with_vat) && !empty($payment_bank_code_with_vat)): ?>
                                                <div class="text-center">
                                                    <p class="fw-bold mb-2">
                                                        <i class="ph ph-eye me-2"></i>Xem trước QR Code
                                                    </p>
                                                    <img src="https://img.vietqr.io/image/<?php echo esc_attr($payment_bank_code_with_vat); ?>-<?php echo esc_attr($payment_account_number_with_vat); ?>-compact2.jpg?amount=100000&addInfo=Test"
                                                         alt="QR Code Preview"
                                                         style="max-width: 200px;"
                                                         class="img-fluid rounded border p-2">
                                                    <p class="text-muted mt-2 mb-0 small">
                                                        <i class="ph ph-info me-1"></i>Ví dụ: 100,000 VNĐ
                                                    </p>
                                                </div>
                                                <?php else: ?>
                                                <div class="alert alert-warning mb-0">
                                                    <i class="ph ph-warning me-2"></i>
                                                    Chưa cấu hình tài khoản
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-center">
                                    <button type="submit" class="btn btn-primary btn-lg">
                                        <i class="ph ph-floppy-disk me-2"></i>Lưu cấu hình thanh toán
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Webhook Settings Tab -->
                        <div class="tab-pane fade" id="webhook" role="tabpanel" aria-labelledby="webhook-tab">
                            <form method="post">
                                <?php wp_nonce_field('system_settings_action', 'system_settings_nonce'); ?>
                                <div class="alert alert-info">
                                    <i class="ph ph-info me-2"></i>
                                    <strong>Hướng dẫn:</strong> Cấu hình webhook để gửi dữ liệu tới Zalo OA (AAWS), n8n hoặc các dịch vụ tích hợp khác khi các cronjob chạy.
                                </div>

                                <div class="card border-primary mb-4">
                                    <div class="card-header bg-primary text-white">
                                        <h6 class="mb-0">
                                            <i class="ph ph-webhook me-2"></i>Cấu hình Webhook
                                        </h6>
                                    </div>
                                    <div class="card-body">
                                        <div class="mb-3">
                                            <label for="inova_webhook_url" class="form-label fw-bold">Webhook URL <span class="text-danger">*</span></label>
                                            <input type="url" class="form-control" id="inova_webhook_url" name="inova_webhook_url" 
                                                   value="<?php echo esc_attr($webhook_url); ?>" 
                                                   placeholder="http://zalo.oa.io.vn/api/v1/hooks/.../trigger"
                                                   required>
                                            <small class="form-text text-muted">URL đầu cuối để nhận dữ liệu webhook (POST request)</small>
                                        </div>

                                        <div class="mb-3">
                                            <label for="inova_webhook_secret" class="form-label fw-bold">Webhook Secret (HMAC-SHA256)</label>
                                            <div class="input-group">
                                                <input type="password" class="form-control" id="inova_webhook_secret" name="inova_webhook_secret" 
                                                       value="<?php echo esc_attr($webhook_secret); ?>" 
                                                       placeholder="whs_... (để trống nếu webhook không yêu cầu chữ ký)">
                                                <button class="btn btn-outline-secondary" type="button" onclick="var i=document.getElementById('inova_webhook_secret'); i.type=(i.type==='password'?'text':'password');">
                                                    <i class="ph ph-eye"></i>
                                                </button>
                                            </div>
                                            <small class="form-text text-muted">Khi có Secret, hệ thống tự động ký <code>HMAC-SHA256(timestamp + "." + body)</code> và gửi kèm header <code>X-AAWS-Timestamp</code>, <code>X-AAWS-Signature: sha256=...</code> và <code>Idempotency-Key</code>.</small>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label for="inova_website_check_interval" class="form-label fw-bold">Chu kỳ kiểm tra trạng thái Website (phút) <span class="text-danger">*</span></label>
                                                <input type="number" min="5" max="1440" class="form-control" id="inova_website_check_interval" name="inova_website_check_interval" 
                                                       value="<?php echo esc_attr($website_check_interval); ?>" 
                                                       required>
                                                <small class="form-text text-muted">Khoảng thời gian (tính theo phút, mặc định: 20 phút) hệ thống tự động kiểm tra active_time.</small>
                                            </div>

                                            <div class="col-md-4 mb-3">
                                                <label for="inova_website_max_active_hours" class="form-label fw-bold">Giới hạn active_time thông báo (giờ) <span class="text-danger">*</span></label>
                                                <input type="number" min="1" max="720" class="form-control" id="inova_website_max_active_hours" name="inova_website_max_active_hours" 
                                                       value="<?php echo esc_attr($website_max_active_hours); ?>" 
                                                       required>
                                                <small class="form-text text-muted">Bỏ qua thông báo Webhook cho website có active_time quá số giờ này (chặn trên, mặc định: 6 giờ).</small>
                                            </div>

                                            <div class="col-md-4 mb-3">
                                                <label for="inova_webhook_log_retention_days" class="form-label fw-bold">Thời gian lưu trữ nhật ký Log (ngày) <span class="text-danger">*</span></label>
                                                <input type="number" min="1" max="365" class="form-control" id="inova_webhook_log_retention_days" name="inova_webhook_log_retention_days" 
                                                       value="<?php echo esc_attr($webhook_log_retention_days); ?>" 
                                                       required>
                                                <small class="form-text text-muted">Hệ thống sẽ tự động xóa các bản ghi nhật ký kiểm tra trạng thái website, thay đổi plugin và webhook cũ hơn số ngày này (mặc định: 7 ngày).</small>
                                            </div>
                                        </div>

                                        <div class="card border-warning mb-4">
                                            <div class="card-header bg-light">
                                                <h6 class="mb-0">
                                                    <i class="ph ph-check-circle me-2"></i>Kích hoạt Webhook cho các sự kiện
                                                </h6>
                                            </div>
                                            <div class="card-body">
                                                <div class="d-flex gap-3 mb-2">
                                                    <input type="checkbox" id="inova_webhook_enabled_renewal" 
                                                           name="inova_webhook_enabled_renewal" value="1"
                                                           <?php checked($webhook_enabled_renewal, 1); ?>>
                                                    <label class="form-check-label" for="inova_webhook_enabled_renewal">
                                                        <strong>Tự động tạo hóa đơn gia hạn</strong>
                                                        <small class="d-block text-muted">Gửi dữ liệu khi cronjob auto_create_renewal_invoices tạo hóa đơn</small>
                                                    </label>
                                                </div>

                                                <div class="d-flex gap-3 mb-2">
                                                    <input type="checkbox" id="inova_webhook_enabled_expiry" 
                                                           name="inova_webhook_enabled_expiry" value="1"
                                                           <?php checked($webhook_enabled_expiry, 1); ?>>
                                                    <label class="form-check-label" for="inova_webhook_enabled_expiry">
                                                        <strong>Kiểm tra dịch vụ hết hạn</strong>
                                                        <small class="d-block text-muted">Gửi dữ liệu khi cronjob inovamanager_check_expiry_daily kiểm tra hóa đơn hết hạn</small>
                                                    </label>
                                                </div>

                                                <div class="d-flex gap-3">
                                                    <input type="checkbox" id="inova_webhook_enabled_website_status" 
                                                           name="inova_webhook_enabled_website_status" value="1"
                                                           <?php checked($webhook_enabled_website_status, 1); ?>>
                                                    <label class="form-check-label" for="inova_webhook_enabled_website_status">
                                                        <strong>Cảnh báo Website ngừng hoạt động / Mất kết nối</strong>
                                                        <small class="d-block text-muted">Gửi danh sách các website không phản hồi status hoặc trong khoảng thời gian active_time cho phép (không quá giới hạn giờ đã cấu hình) qua Webhook</small>
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="alert alert-secondary">
                                            <strong><i class="ph ph-info me-2"></i>Định dạng dữ liệu gửi:</strong>
                                            <ul class="mb-0 mt-2">
                                                <li><strong>Renewal Invoice:</strong> invoice_id, invoice_link, customer_id, customer_name, total_amount, items (JSON)</li>
                                                <li><strong>Expiry Check:</strong> services_expiring (array of domains, hostings, maintenances with details)</li>
                                                <li><strong>Website Status Check:</strong> check_interval_minutes, max_active_hours, total_checked, total_failed, failed_websites_markdown (Markdown format), failed_websites (array of name, last_seen_diff)</li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-center mb-4 d-flex justify-content-center gap-3 flex-wrap">
                                    <button type="submit" name="update_vat" value="save_webhook_settings" class="btn btn-primary btn-lg">
                                        <i class="ph ph-floppy-disk me-2"></i>Lưu cấu hình Webhook
                                    </button>
                                    <button type="submit" name="update_vat" value="test_webhook_settings" class="btn btn-outline-success btn-lg">
                                        <i class="ph ph-paper-plane-tilt me-2"></i>Gửi thử Webhook (Test)
                                    </button>
                                </div>
                            </form>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
get_footer();
?>
