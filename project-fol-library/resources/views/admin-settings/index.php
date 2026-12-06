<?php

declare(strict_types=1);

$settingsRepo = new \App\Repositories\SettingsRepository();
$allSettings = $settingsRepo->getAll();
$holidays = $settingsRepo->getHolidays();

$db = \App\Core\Database::getConnection();
$queueStats = $db->query("SELECT `trang_thai`, COUNT(*) as cnt FROM `lich_su_email` GROUP BY `trang_thai`")->fetchAll(\PDO::FETCH_KEY_PAIR) ?: [];
$recentEmails = $db->query("SELECT * FROM `lich_su_email` ORDER BY `thoi_gian_tao` DESC LIMIT 10")->fetchAll(\PDO::FETCH_ASSOC) ?: [];

$val = fn($k, $default) => $allSettings[$k]['parsed_value'] ?? $default;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cấu hình hệ thống · Thư viện Khoa Văn học</title>

    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/librarian.css">
    <link rel="stylesheet" href="/assets/css/admin-settings.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
    <link rel="stylesheet" href="/assets/css/admin-ui.css">
</head>
<body class="admin-ui">
    <header class="header">
        <a class="brand" href="/" title="Về trang chủ Thư viện">
            <img class="brand-logo" src="/assets/images/logo70.png" alt="Logo Khoa Văn học">
            <span>
                <span class="brand-label">USSH · VNU-HANOI</span>
                <strong>Thư viện Khoa Văn học</strong>
            </span>
        </a>

        <nav id="primary-navigation" class="navigation" aria-label="Điều hướng chính">
            <a href="/">Trang chủ</a>

            <!-- Menu thả xuống: Dịch vụ thư viện -->
            <div class="nav-dropdown">
                <button type="button" class="nav-dropdown-trigger" aria-expanded="false" aria-haspopup="true">
                    <span>Dịch vụ</span>
                    <svg class="nav-dropdown-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </button>
                <div class="nav-dropdown-menu" role="menu">
                    <a href="/books" class="nav-dropdown-item" role="menuitem">
                        <span class="nav-dropdown-title">Tra cứu sách</span>
                    </a>
                    <a href="/reading-room" class="nav-dropdown-item" role="menuitem">
                        <span class="nav-dropdown-title">Phòng đọc & Chỗ ngồi</span>
                    </a>
                </div>
            </div>

            <?php 
                $isAuthenticated = \App\Core\Session::isAuthenticated();
                $navRole = $isAuthenticated ? \App\Core\Session::getRoleCode() : null;
            ?>

            <?php if ($navRole !== 'ADMIN' && $navRole !== 'LIBRARIAN'): ?>
                <a href="/about">Giới thiệu</a>
                <a href="/rules">Nội quy</a>
                <a href="/feedback">Góp ý</a>
                <a href="/contact">Liên hệ</a>
            <?php endif; ?>

            <?php if ($isAuthenticated): ?>
                <?php if ($navRole === 'ADMIN'): ?>
                    <a href="/librarian">Cán bộ</a>
                    <a href="/admin/settings" class="active" aria-current="page">Quản trị</a>
                <?php elseif ($navRole === 'LIBRARIAN'): ?>
                    <a href="/librarian">Cán bộ</a>
                <?php else: ?>
                    <a href="/profile">Cá nhân</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <button class="mobile-nav-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" aria-label="Mở menu" onclick="const nav=this.closest('header').querySelector('.navigation'); const expanded=this.getAttribute('aria-expanded')==='true'; this.setAttribute('aria-expanded',String(!expanded)); this.setAttribute('aria-label',expanded?'Mở menu':'Đóng menu'); nav.classList.toggle('is-open',!expanded);">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
        </button>

        <!-- Trạng thái xác thực người dùng / Đăng xuất -->
        <?php if ($isAuthenticated): ?>
            <?php
                $currentUser = \App\Core\Session::getAuthUser();
                $userName = htmlspecialchars($currentUser['ho_ten'] ?? $currentUser['email'] ?? 'Người dùng', ENT_QUOTES, 'UTF-8');
            ?>
            <div class="user-nav-group" style="display:inline-flex;align-items:center;gap:10px;">
                <span class="login-button" style="display:inline-flex;align-items:center;gap:8px;font-size:13px;font-weight:600;padding:8px 16px;background:#f8fafc;border-color:#cbd5e1;cursor:default;" title="Tài khoản quản trị">
                    <span style="display:inline-block;width:8px;height:8px;background:#10b981;border-radius:50%;box-shadow:0 0 0 2px rgba(16,185,129,0.2);"></span>
                    <span><?= $userName ?></span>
                </span>
                <a href="/logout" class="login-button" style="display:inline-flex;align-items:center;font-size:13px;font-weight:600;padding:8px 14px;color:#dc2626;border-color:#fecaca;background:#fff5f5;text-decoration:none;" title="Đăng xuất">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px;"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                    Đăng xuất
                </a>
            </div>
        <?php else: ?>
            <a class="login-button" href="/login">Đăng nhập</a>
        <?php endif; ?>
    </header>

    <main class="staff-layout">
        <nav class="staff-sidebar" aria-label="Menu quản trị hệ thống">
            <span class="staff-menu-label">QUẢN TRỊ HỆ THỐNG</span>
            <a href="/admin/users">Người dùng</a>
            <a href="/admin/audit">Nhật ký</a>
            <a href="/admin/settings" aria-current="page">Cấu hình</a>
            <a href="/librarian">Giao diện cán bộ</a>
            <a href="/profile">Giao diện cá nhân (SV)</a>
        </nav>

        <div class="staff-content">
            <section class="staff-intro">
                <span class="staff-eyebrow">QUY TẮC NGHIỆP VỤ & THAM SỐ TOÀN CỤC</span>
                <h1>Cấu hình hệ thống thư viện</h1>
                <p>Điều chỉnh các thông số mượn, giữ, trả sách, ngày nghỉ lễ và theo dõi hàng đợi email tự động.</p>
            </section>

            <!-- 1. Biểu mẫu cấu hình quy tắc tuần hoàn sách -->
            <form id="circulation-settings-form">
                <section class="staff-panel" aria-labelledby="circulation-title">
                    <h2 id="circulation-title">Quy tắc Mượn, Giữ và Gia hạn sách</h2>
                    <p class="staff-note">
                        Tất cả các giá trị dưới đây được lưu tập trung trong bảng <code>cai_dat_he_thong</code> và áp dụng ngay lập tức cho các giao dịch tại quầy và trực tuyến.
                    </p>

                    <div class="settings-grid" style="display:grid;grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));gap:16px;">
                        <div class="settings-field">
                            <label for="set-hold-workdays">Thời hạn giữ sách (ngày làm việc)</label>
                            <input id="set-hold-workdays" name="hold_duration_workdays" type="number" min="1" max="30" value="<?= htmlspecialchars((string)$val('hold_duration_workdays', 3), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-max-holds">Số yêu cầu giữ tối đa cùng lúc</label>
                            <input id="set-max-holds" name="max_active_holds_per_user" type="number" min="1" max="10" value="<?= htmlspecialchars((string)$val('max_active_holds_per_user', 2), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-max-loans">Số cuốn mượn tối đa cùng lúc</label>
                            <input id="set-max-loans" name="max_concurrent_loans" type="number" min="1" max="20" value="<?= htmlspecialchars((string)$val('max_concurrent_loans', 3), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-month-loans">Giới hạn mượn trong 1 tháng (30 ngày)</label>
                            <input id="set-month-loans" name="max_loans_per_month" type="number" min="0" max="50" value="<?= htmlspecialchars((string)$val('max_loans_per_month', 3), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-default-days">Thời hạn mượn mặc định (ngày)</label>
                            <input id="set-default-days" name="default_loan_days" type="number" min="1" max="90" value="<?= htmlspecialchars((string)$val('default_loan_days', 30), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-max-loan-days">Thời hạn mượn tối đa cán bộ chọn (ngày)</label>
                            <input id="set-max-loan-days" name="max_loan_days" type="number" min="1" max="180" value="<?= htmlspecialchars((string)$val('max_loan_days', 45), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-min-renewal">Số ngày gia hạn tối thiểu</label>
                            <input id="set-min-renewal" name="min_renewal_days" type="number" min="1" max="15" value="<?= htmlspecialchars((string)$val('min_renewal_days', 3), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-max-renewal">Số ngày gia hạn tối đa</label>
                            <input id="set-max-renewal" name="max_renewal_days" type="number" min="1" max="30" value="<?= htmlspecialchars((string)$val('max_renewal_days', 5), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-renewal-times">Số lần được gia hạn tối đa</label>
                            <input id="set-renewal-times" name="max_renewal_times" type="number" min="1" max="5" value="<?= htmlspecialchars((string)$val('max_renewal_times', 1), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-delay-mins">Thời gian chờ sau khi trả (phút)</label>
                            <input id="set-delay-mins" name="returned_book_notice_delay_minutes" type="number" min="0" max="1440" value="<?= htmlspecialchars((string)$val('returned_book_notice_delay_minutes', 30), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-fine-day">Tiền phạt quá hạn mỗi ngày (VNĐ)</label>
                            <input id="set-fine-day" name="overdue_fine_per_day" type="number" min="0" max="100000" step="500" value="<?= htmlspecialchars((string)$val('overdue_fine_per_day', 1000), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-room-shifts-day">Số ca phòng đọc tối đa trong 1 ngày (n)</label>
                            <input id="set-room-shifts-day" name="max_room_shifts_per_day" type="number" min="1" max="4" value="<?= htmlspecialchars((string)$val('max_room_shifts_per_day', 1), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>

                        <div class="settings-field">
                            <label for="set-room-shifts-week">Số ca phòng đọc tối đa trong 1 tuần (m)</label>
                            <input id="set-room-shifts-week" name="max_room_shifts_per_week" type="number" min="1" max="20" value="<?= htmlspecialchars((string)$val('max_room_shifts_per_week', 5), ENT_QUOTES, 'UTF-8') ?>" required>
                        </div>
                    </div>

                    <div class="settings-actions" style="margin-top:20px;">
                        <button class="settings-save counter-primary" type="submit" style="background:#24445c;color:#fff;border:none;padding:10px 20px;border-radius:4px;font-weight:600;cursor:pointer;">
                            Lưu cấu hình nghiệp vụ
                        </button>
                    </div>
                    <p class="staff-note" id="settings-feedback" role="status" style="margin-top:10px;"></p>
                </section>
            </form>

            <!-- 2. Quản lý Danh mục Ngày nghỉ lễ Việt Nam -->
            <section class="staff-panel" aria-labelledby="holiday-title">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:12px;">
                    <div>
                        <h2 id="holiday-title" style="margin:0;">Lịch nghỉ lễ Việt Nam</h2>
                        <p class="staff-note" style="margin:4px 0 0;">Dùng để trừ ngày nghỉ khi tính hạn giữ sách làm việc và tính hạn trả sách.</p>
                    </div>
                </div>

                <div class="staff-table-wrap" tabindex="0" role="region" aria-label="Danh mục ngày nghỉ lễ">
                    <table class="staff-table">
                        <thead>
                            <tr>
                                <th scope="col">Ngày nghỉ</th>
                                <th scope="col">Tên ngày lễ</th>
                                <th scope="col">Năm</th>
                                <th scope="col">Loại lễ</th>
                                <th scope="col" style="text-align:center;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($holidays as $h): ?>
                                <tr>
                                    <th scope="row"><strong><?= date('d/m/Y', strtotime($h['ngay'])) ?></strong> (<?= htmlspecialchars($h['ngay'], ENT_QUOTES, 'UTF-8') ?>)</th>
                                    <td><?= htmlspecialchars($h['ten_le'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= (int)$h['nam'] ?></td>
                                    <td><span class="meta-code"><?= htmlspecialchars($h['loai'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td style="text-align:center;">
                                        <button type="button" class="btn-delete-holiday staff-action-button" data-date="<?= htmlspecialchars($h['ngay'], ENT_QUOTES, 'UTF-8') ?>" style="color:#dc2626;border-color:#fca5a5;padding:4px 10px;font-size:12px;cursor:pointer;">
                                            Xóa
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Biểu mẫu thêm ngày lễ -->
                <form id="add-holiday-form" style="margin-top:16px;background:#f8fafc;padding:16px;border-radius:6px;border:1px solid #e2e8f0;">
                    <h3 style="margin-top:0;font-size:15px;color:#24445c;">+ Thêm ngày nghỉ lễ mới</h3>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));gap:12px;align-items:end;">
                        <div>
                            <label for="hol-date" style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Ngày nghỉ</label>
                            <input id="hol-date" type="date" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:4px;">
                        </div>
                        <div>
                            <label for="hol-name" style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Tên ngày lễ</label>
                            <input id="hol-name" type="text" placeholder="VD: Nghỉ bù Quốc khánh" required style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:4px;">
                        </div>
                        <div>
                            <label for="hol-type" style="display:block;font-size:13px;font-weight:600;margin-bottom:4px;">Phân loại</label>
                            <select id="hol-type" style="width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:4px;">
                                <option value="CoDinh">Dương lịch cố định</option>
                                <option value="AmLich">Âm lịch (Tết, Giỗ tổ)</option>
                                <option value="DacBiet">Nghỉ bù / Đặc biệt</option>
                            </select>
                        </div>
                        <div>
                            <button type="submit" class="staff-action-button" style="background:#24445c;color:#fff;border-color:#24445c;padding:8px 16px;font-weight:600;cursor:pointer;width:100%;">
                                Lưu ngày nghỉ
                            </button>
                        </div>
                    </div>
                </form>
            </section>

            <!-- 3. Hàng đợi Email & Tiến trình tự động (Outbox Queue) -->
            <section class="staff-panel" aria-labelledby="email-queue-title">
                <h2 id="email-queue-title">Hàng đợi Email & Worker tự động</h2>
                <p class="staff-note">
                    Hệ thống áp dụng mô hình <strong>Outbox Pattern</strong>: Mọi giao dịch mượn, giữ, trả sách đều xếp hàng email vào bảng <code>lich_su_email</code> để tiến trình chạy ngầm gửi qua SMTP mà không làm trễ hoặc lỗi giao dịch của người dùng.
                </p>

                <div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(180px, 1fr));gap:12px;margin-bottom:16px;">
                    <div style="background:#f0fdf4;border:1px solid #bbf7d0;padding:12px;border-radius:6px;text-align:center;">
                        <span style="font-size:24px;font-weight:bold;color:#166534;"><?= (int)($queueStats['ThanhCong'] ?? 0) ?></span>
                        <div style="font-size:12px;color:#15803d;font-weight:600;">ĐÃ GỬI THÀNH CÔNG</div>
                    </div>
                    <div style="background:#eff6ff;border:1px solid #bfdbfe;padding:12px;border-radius:6px;text-align:center;">
                        <span style="font-size:24px;font-weight:bold;color:#1e40af;"><?= (int)($queueStats['ChoGui'] ?? 0) ?></span>
                        <div style="font-size:12px;color:#1d4ed8;font-weight:600;">CHỜ GỬI TRONG QUEUE</div>
                    </div>
                    <div style="background:#fefce8;border:1px solid #fef08a;padding:12px;border-radius:6px;text-align:center;">
                        <span style="font-size:24px;font-weight:bold;color:#854d0e;"><?= (int)($queueStats['DangGui'] ?? 0) ?></span>
                        <div style="font-size:12px;color:#a16207;font-weight:600;">ĐANG XỬ LÝ</div>
                    </div>
                    <div style="background:#fef2f2;border:1px solid #fecaca;padding:12px;border-radius:6px;text-align:center;">
                        <span style="font-size:24px;font-weight:bold;color:#991b1b;"><?= (int)($queueStats['ThatBai'] ?? 0) ?></span>
                        <div style="font-size:12px;color:#b91c1c;font-weight:600;">THẤT BÀI / CHỜ RETRY</div>
                    </div>
                </div>

                <div class="staff-table-wrap" tabindex="0" role="region" aria-label="10 email gần nhất">
                    <table class="staff-table">
                        <thead>
                            <tr>
                                <th scope="col">ID</th>
                                <th scope="col">Người nhận</th>
                                <th scope="col">Tiêu đề email</th>
                                <th scope="col">Loại</th>
                                <th scope="col">Trạng thái</th>
                                <th scope="col">Thời gian</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentEmails)): ?>
                                <tr><td colspan="6" style="text-align:center;color:#64748b;">Hàng đợi email hiện đang trống.</td></tr>
                            <?php else: ?>
                                <?php foreach ($recentEmails as $em): ?>
                                    <tr>
                                        <td>#<?= (int)$em['id'] ?></td>
                                        <td><strong><?= htmlspecialchars($em['email_nguoi_nhan'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars($em['ten_nguoi_nhan'] ?: '—', ENT_QUOTES, 'UTF-8') ?>)</td>
                                        <td><?= htmlspecialchars($em['tieu_de'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><span class="meta-code"><?= htmlspecialchars($em['loai_email'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                        <td>
                                            <span class="loan-status <?= $em['trang_thai'] === 'ThanhCong' ? 'is-available' : ($em['trang_thai'] === 'ThatBai' ? 'is-overdue' : '') ?>">
                                                <?= htmlspecialchars($em['trang_thai'], ENT_QUOTES, 'UTF-8') ?>
                                            </span>
                                        </td>
                                        <td><?= date('H:i d/m/Y', strtotime($em['thoi_gian_tao'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <p class="staff-note" style="margin-top:12px;">
                    Lệnh CLI chạy tiến trình nền định kỳ: <code>php bin/circulation_worker.php</code> (có thể cấu hình trong Windows Task Scheduler hoặc Crontab mỗi 5 phút).
                </p>
            </section>
        </div>
    </main>

    <script>
    // Xử lý lưu cấu hình nghiệp vụ
    document.querySelector('#circulation-settings-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const feedback = document.querySelector('#settings-feedback');
        const form = e.target;
        const formData = new FormData(form);
        const payload = {};
        formData.forEach((v, k) => { payload[k] = parseInt(v, 10); });

        try {
            const res = await fetch('/api/admin/settings/update', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (data.success) {
                if (feedback) {
                    feedback.innerHTML = '<strong style="color:#166534;">✓ Đã lưu thành công các quy tắc nghiệp vụ vào CSDL.</strong>';
                }
                folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message });
            } else {
                if (feedback) {
                    feedback.innerHTML = '<strong style="color:#dc2626;">Lỗi: ' + data.message + '</strong>';
                }
                folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message });
            }
        } catch (err) {
            folToast({ type: (String('Lỗi kết nối khi cập nhật cấu hình.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi cập nhật cấu hình.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi cập nhật cấu hình.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi cập nhật cấu hình.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi cập nhật cấu hình.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi cập nhật cấu hình.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi cập nhật cấu hình.' });
        }
    });

    // Xử lý thêm ngày nghỉ lễ
    document.querySelector('#add-holiday-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const date = document.querySelector('#hol-date').value;
        const name = document.querySelector('#hol-name').value;
        const type = document.querySelector('#hol-type').value;

        try {
            const res = await fetch('/api/admin/holidays/add', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ date, name, type })
            });
            const data = await res.json();
            if (data.success) {
                folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message });
                location.reload();
            } else {
                folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message });
            }
        } catch (err) {
            folToast({ type: (String('Lỗi kết nối khi thêm ngày nghỉ lễ.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi thêm ngày nghỉ lễ.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi thêm ngày nghỉ lễ.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi thêm ngày nghỉ lễ.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi thêm ngày nghỉ lễ.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi thêm ngày nghỉ lễ.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi thêm ngày nghỉ lễ.' });
        }
    });

    // Xử lý xóa ngày nghỉ lễ
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.btn-delete-holiday');
        if (!btn) return;
        const date = btn.dataset.date;
        if (!date) return;

        if (!confirm(`Bạn có chắc chắn muốn xóa ngày nghỉ lễ ${date}?`)) return;

        try {
            const res = await fetch('/api/admin/holidays/delete', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ date })
            });
            const data = await res.json();
            if (data.success) {
                folToast({ type: (String(data.message).toLowerCase().includes("thành công") || String(data.message).toLowerCase().includes("hoàn tất") || String(data.message).toLowerCase().includes("đã lưu") || String(data.message).toLowerCase().includes("đã thêm") || String(data.message).toLowerCase().includes("đã xóa") || String(data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: data.message });
                location.reload();
            } else {
                folToast({ type: (String('Lỗi: ' + data.message).toLowerCase().includes("thành công") || String('Lỗi: ' + data.message).toLowerCase().includes("hoàn tất") || String('Lỗi: ' + data.message).toLowerCase().includes("đã lưu") || String('Lỗi: ' + data.message).toLowerCase().includes("đã thêm") || String('Lỗi: ' + data.message).toLowerCase().includes("đã xóa") || String('Lỗi: ' + data.message).toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi: ' + data.message });
            }
        } catch (err) {
            folToast({ type: (String('Lỗi kết nối khi xóa ngày nghỉ lễ.').toLowerCase().includes("thành công") || String('Lỗi kết nối khi xóa ngày nghỉ lễ.').toLowerCase().includes("hoàn tất") || String('Lỗi kết nối khi xóa ngày nghỉ lễ.').toLowerCase().includes("đã lưu") || String('Lỗi kết nối khi xóa ngày nghỉ lễ.').toLowerCase().includes("đã thêm") || String('Lỗi kết nối khi xóa ngày nghỉ lễ.').toLowerCase().includes("đã xóa") || String('Lỗi kết nối khi xóa ngày nghỉ lễ.').toLowerCase().includes("đã cập nhật")) ? "success" : "error", message: 'Lỗi kết nối khi xóa ngày nghỉ lễ.' });
        }
    });
    </script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
