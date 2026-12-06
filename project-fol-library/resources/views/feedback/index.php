<?php

declare(strict_types=1);

$feedbackTypes = [
    'book_request' => 'Đề xuất bổ sung đầu sách mới',
    'reading_room' => 'Góp ý về cơ sở vật chất & phòng đọc',
    'service' => 'Đóng góp ý kiến về dịch vụ mượn - trả',
    'other' => 'Ý kiến đóng góp khác',
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Góp ý & Đề xuất sách · Thư viện Khoa Văn học</title>

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <style>
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 20px;
        }
        .form-label {
            font-size: 13.5px;
            font-weight: 600;
            color: #24445c;
        }
        .form-input, .form-select, .form-textarea {
            width: 100%;
            padding: 11px 14px;
            border: 1px solid #dce7ef;
            border-radius: 10px;
            font-size: 14px;
            color: #24445c;
            background: #ffffff;
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .form-input:focus, .form-select:focus, .form-textarea:focus {
            outline: none;
            border-color: #1e5c8c;
            box-shadow: 0 0 0 3px rgba(30, 92, 140, 0.12);
        }
        .form-textarea {
            resize: vertical;
            min-height: 120px;
        }
        .submit-btn {
            background: #1e5c8c;
            color: #ffffff;
            border: none;
            border-radius: 10px;
            padding: 13px 28px;
            font-size: 14.5px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s, transform 0.1s;
        }
        .submit-btn:hover {
            background: #174a70;
            transform: translateY(-1px);
        }
        .toast-success {
            display: none;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 16px 20px;
            border-radius: 12px;
            margin-bottom: 24px;
            font-size: 14px;
            line-height: 1.6;
        }
        .feedback-layout {
            display: grid;
            grid-template-columns: 1.3fr 1fr;
            gap: 32px;
            align-items: flex-start;
            margin-bottom: 48px;
        }
        .feedback-form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 860px) {
            .feedback-layout {
                grid-template-columns: 1fr;
                gap: 28px;
            }
        }
        @media (max-width: 540px) {
            .feedback-form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
        }
    </style>
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <!-- Header: Nhận diện thư viện & điều hướng -->
    <header class="header">
        <a class="brand" href="/">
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
                <a href="/feedback" class="active" aria-current="page">Góp ý</a>
                <a href="/contact">Liên hệ</a>
            <?php endif; ?>

            <?php if ($isAuthenticated): ?>
                <?php if ($navRole === 'ADMIN'): ?>
                    <a href="/librarian">Cán bộ</a>
                    <a href="/admin/settings">Quản trị</a>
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

        <!-- Trạng thái xác thực người dùng / Đăng nhập -->
        <?php if ($isAuthenticated): ?>
            <div class="user-nav-group" style="display:inline-flex;align-items:center;gap:10px;">
                <a href="/logout" class="login-button" style="display:inline-flex;align-items:center;font-size:13px;font-weight:600;padding:8px 14px;color:#dc2626;border-color:#fecaca;background:#fff5f5;text-decoration:none;" title="Đăng xuất khỏi hệ thống">
                    Đăng xuất
                </a>
            </div>
        <?php else: ?>
            <a class="login-button" href="/login">Đăng nhập</a>
        <?php endif; ?>
    </header>

    <!-- Nội dung chính: Góp ý & Đề xuất tài liệu -->
    <main class="page">
        <!-- Banner tiêu đề -->
        <section class="hero" style="margin-bottom: 36px; background: #eaf3f9;">
            <div class="hero-content">
                
                <h1 style="margin: 16px 0;">Góp ý & <span>Đề xuất Sách mới</span></h1>
                <p style="font-size: 15px; color: #486581; line-height: 1.8;">
                    Mọi ý kiến đóng góp của bạn đọc là cơ sở quý báu để Thư viện Khoa Văn học không ngừng nâng cao chất lượng phục vụ, bổ sung nguồn học liệu thiết thực và hoàn thiện cơ sở vật chất phòng đọc.
                </p>
            </div>
            <div class="page-hero-logo">
                <img src="/assets/images/logo70.png" alt="Logo kỷ niệm 70 năm Khoa Văn học">
            </div>
        </section>

        <!-- Khối Form & Khối Hướng dẫn -->
        <div class="feedback-layout">
            <!-- Cột trái: Form gửi ý kiến -->
            <div style="background: white; border: 1px solid #e2e8f0; border-radius: 18px; padding: 32px; box-shadow: 0 4px 12px rgba(36, 68, 92, 0.04);">
                <?php if (!$isAuthenticated): ?>
                    <div style="padding: 16px 0; text-align: center;">
                        <h2 style="font-size: 18px; color: #24445c; margin: 0 0 10px 0;">Yêu cầu đăng nhập</h2>
                        <p style="font-size: 14px; color: #486581; line-height: 1.7; margin: 0 0 22px 0;">
                            Vui lòng đăng nhập bằng tài khoản thư viện của bạn để gửi góp ý hoặc đề xuất bổ sung sách mới.
                        </p>
                        <a href="/login?redirect=%2Ffeedback" class="submit-btn page-support-action" style="display: inline-block; text-decoration: none;">Đăng nhập</a>
                    </div>
                <?php else: ?>
                    <?php
                        $authUser = \App\Core\Session::getAuthUser() ?? [];
                        $userName = (string)($authUser['ho_ten'] ?? $authUser['name'] ?? '');
                        $userEmail = (string)($authUser['email'] ?? '');
                        $csrfToken = \App\Core\Session::getCsrfToken();
                    ?>
                    <div id="feedback-alert" class="toast-success">
                        <strong>Cảm ơn bạn đã gửi ý kiến đóng góp!</strong><br>
                        Thông tin của bạn đã được chuyển tới Ban Quản lý Thư viện Khoa Văn học. Chúng tôi sẽ phản hồi qua email trong vòng 24 - 48 giờ làm việc.
                    </div>
                    <div id="feedback-error" class="toast-success" style="display: none; background: #fef2f2; border-color: #fecaca; color: #991b1b;"></div>

                    <form id="feedback-form" onsubmit="handleFeedbackSubmit(event)">
                        <input type="hidden" id="fb-csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-group">
                        <label id="fb-type-label" class="form-label">Chủ đề đóng góp <span style="color:#dc2626;">*</span></label>
                        <div class="feedback-topic-dropdown" id="feedback-topic-dropdown">
                            <button type="button" class="feedback-topic-trigger" aria-haspopup="listbox" aria-expanded="false" aria-labelledby="fb-type-label">
                                <span class="feedback-topic-value"><?= htmlspecialchars(reset($feedbackTypes), ENT_QUOTES, 'UTF-8') ?></span>
                                <svg class="feedback-topic-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                            </button>
                            <div class="feedback-topic-menu" role="listbox" aria-label="Chủ đề đóng góp">
                                <?php foreach ($feedbackTypes as $key => $title): ?>
                                    <button type="button" class="feedback-topic-option<?= $key === array_key_first($feedbackTypes) ? ' is-selected' : '' ?>" role="option" aria-selected="<?= $key === array_key_first($feedbackTypes) ? 'true' : 'false' ?>" data-value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></button>
                                <?php endforeach; ?>
                            </div>
                            <select id="fb-type" class="feedback-topic-native" tabindex="-1" aria-hidden="true">
                                <?php foreach ($feedbackTypes as $key => $title): ?>
                                    <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="feedback-form-row">
                        <div class="form-group">
                            <label for="fb-name" class="form-label">Họ và tên <span style="color:#dc2626;">*</span></label>
                            <input type="text" id="fb-name" class="form-input" value="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>" readonly required>
                        </div>
                        <div class="form-group">
                            <label for="fb-email" class="form-label">Email liên hệ <span style="color:#dc2626;">*</span></label>
                            <input type="email" id="fb-email" class="form-input" value="<?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>" readonly required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="fb-title" class="form-label">Tiêu đề ý kiến / Tên sách đề xuất <span style="color:#dc2626;">*</span></label>
                        <input type="text" id="fb-title" class="form-input" placeholder="Ví dụ: Đề xuất bổ sung giáo trình Lý luận Văn học tập 2..." required>
                    </div>

                    <div class="form-group">
                        <label for="fb-content" class="form-label">Nội dung chi tiết <span style="color:#dc2626;">*</span></label>
                        <textarea id="fb-content" class="form-textarea" placeholder="Mô tả chi tiết ý kiến góp ý của bạn, hoặc thông tin tác giả/nhà xuất bản nếu bạn muốn đề xuất mua sách mới..." required></textarea>
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                        <button type="submit" class="submit-btn page-support-action">Gửi ý kiến đóng góp</button>
                    </div>
                </form>
                <?php endif; ?>
            </div>

            <!-- Cột phải: Thông tin tiếp nhận & Quy trình phản hồi -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <div class="page-support-card" style="border-radius: 18px; padding: 28px; box-shadow: 0 4px 12px rgba(36, 68, 92, 0.04);">
                    <h3 style="font-size: 16px; color: #24445c; margin-top: 0; margin-bottom: 14px; display: flex; align-items: center; gap: 8px;">
                        Quy trình tiếp nhận & xử lý
                    </h3>
                    <ul style="margin: 0; padding-left: 20px; color: #486581; font-size: 13.5px; line-height: 1.8; display: flex; flex-direction: column; gap: 8px;">
                        <li><strong>Bước 1:</strong> Bạn đọc điền thông tin và gửi phiếu góp ý/đề xuất sách trực tuyến.</li>
                        <li><strong>Bước 2:</strong> Thủ thư phụ trách tiếp nhận, phân loại và chuyển đến Bộ phận Chuyên môn/Hội đồng Thư viện.</li>
                        <li><strong>Bước 3:</strong> Phản hồi kết quả tiếp nhận hoặc kế hoạch mua sắm tài liệu qua email của bạn đọc trong 1-2 ngày làm việc.</li>
                    </ul>
                </div>

                <div class="page-support-card" style="border-radius: 18px; padding: 24px;">
                    <h3 style="font-size: 15px; color: #24445c; margin-top: 0; margin-bottom: 10px;">Kênh liên hệ trực tiếp</h3>
                    <p style="font-size: 13.5px; color: #6a8090; line-height: 1.7; margin: 0 0 12px 0;">
                        Nếu cần phản ánh các sự cố khẩn cấp tại phòng đọc, bạn đọc có thể liên hệ trực tiếp:
                    </p>
                    <div style="font-size: 13.5px; color: #24445c; line-height: 1.8;">
                        • <strong>Địa chỉ:</strong> Tầng 2, Nhà B, 336 Nguyễn Trãi, Thanh Xuân, Hà Nội<br>
                        • <strong>Hotline:</strong> (024) 3858 3799<br>
                        • <strong>Email:</strong> <a class="contact-email-link" href="mailto:khoavan@ussh.edu.vn">khoavan@ussh.edu.vn</a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script>
        (function () {
            var dropdown = document.getElementById('feedback-topic-dropdown');
            if (!dropdown) return;
            var trigger = dropdown.querySelector('.feedback-topic-trigger');
            var value = dropdown.querySelector('.feedback-topic-value');
            var select = dropdown.querySelector('#fb-type');
            var options = dropdown.querySelectorAll('.feedback-topic-option');
            function setOpen(open) {
                dropdown.classList.toggle('is-open', open);
                trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            trigger.addEventListener('click', function () {
                setOpen(!dropdown.classList.contains('is-open'));
            });
            options.forEach(function (option) {
                option.addEventListener('click', function () {
                    select.value = option.dataset.value;
                    value.textContent = option.textContent;
                    options.forEach(function (item) {
                        var selected = item === option;
                        item.classList.toggle('is-selected', selected);
                        item.setAttribute('aria-selected', selected ? 'true' : 'false');
                    });
                    setOpen(false);
                    option.blur();
                });
            });
            document.addEventListener('click', function (event) {
                if (!dropdown.contains(event.target)) setOpen(false);
                });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') setOpen(false);
                });
        })();
        function handleFeedbackSubmit(e) {
            e.preventDefault();
            var alertBox = document.getElementById('feedback-alert');
            var errorBox = document.getElementById('feedback-error');
            var form = document.getElementById('feedback-form');
            var submitBtn = form ? form.querySelector('button[type="submit"]') : null;
            if (!form) return;

            if (alertBox) alertBox.style.display = 'none';
            if (errorBox) errorBox.style.display = 'none';
            if (submitBtn) submitBtn.disabled = true;

            fetch('/api/feedback/submit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    csrf_token: document.getElementById('fb-csrf') ? document.getElementById('fb-csrf').value : '',
                    type: document.getElementById('fb-type').value,
                    title: document.getElementById('fb-title').value,
                    content: document.getElementById('fb-content').value
                })
            })
            .then(function (res) {
                return res.json().then(function (data) {
                    return { status: res.status, data: data };
                });
            })
            .then(function (result) {
                if (result.status >= 200 && result.status < 300 && result.data.success) {
                    if (alertBox) {
                        alertBox.style.display = 'block';
                        window.scrollTo({ top: form.offsetTop - 80, behavior: 'smooth' });
                    }
                    document.getElementById('fb-title').value = '';
                    document.getElementById('fb-content').value = '';
                } else {
                    if (errorBox) {
                        errorBox.textContent = (result.data && result.data.message) ? result.data.message : 'Không thể gửi góp ý.';
                        errorBox.style.display = 'block';
                    }
                }
            })
            .catch(function () {
                if (errorBox) {
                    errorBox.textContent = 'Lỗi kết nối máy chủ. Vui lòng thử lại.';
                    errorBox.style.display = 'block';
                }
            })
            .finally(function () {
                if (submitBtn) submitBtn.disabled = false;
            });
        }
    </script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
