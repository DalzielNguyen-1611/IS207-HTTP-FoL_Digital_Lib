<?php

declare(strict_types=1);

$contactCards = [
    [
        'title' => 'Địa chỉ phòng đọc',
        'detail' => 'Tầng 2, Nhà B, Trường Đại học Khoa học Xã hội và Nhân văn',
        'sub' => '336 Nguyễn Trãi, Quận Thanh Xuân, Hà Nội'
    ],
    [
        'title' => 'Thời gian mở cửa',
        'detail' => 'Thứ 2 đến Thứ 6: 07:30 - 21:00',
        'sub' => 'Thứ 7: 08:00 - 17:00 (Nghỉ Chủ nhật & ngày lễ)'
    ],
    [
        'title' => 'Điện thoại liên hệ',
        'detail' => '(024) 3858 3799',
        'sub' => 'Hotline hỗ trợ: (024) 3858 5282'
    ],
    [
        'title' => 'Hộp thư điện tử',
        'detail' => 'khoavan@ussh.edu.vn',
        'sub' => 'thuvien.khoavan@ussh.edu.vn'
    ]
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Liên hệ · Thư viện Khoa Văn học</title>

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
    <style>
        .cta-btn-group {
            display: inline-flex;
            gap: 14px;
            justify-content: center;
            flex-wrap: wrap;
        }
        @media (max-width: 480px) {
            .cta-btn-group {
                flex-direction: column;
                width: 100%;
            }
            .cta-btn-group .login-button {
                width: 100%;
                text-align: center;
                box-sizing: border-box;
            }
        }
    </style>
</head>
<body>
    <?php
    $headerCurrentPath = '/contact';
    require __DIR__ . '/../partials/header.php';
    ?>

    <!-- Nội dung chính: Thông tin liên hệ -->
    <main class="page">
        <!-- Banner tiêu đề -->
        <section class="hero" style="margin-bottom: 36px; background: #eaf3f9;">
            <div class="hero-content">
                
                <h1 style="margin: 16px 0;">Thông tin <span>Liên hệ Thư viện</span></h1>
            </div>
            <div class="page-hero-logo">
                <img src="/assets/images/logo70.png" alt="Logo kỷ niệm 70 năm Khoa Văn học">
            </div>
        </section>

        <!-- Lưới thẻ thông tin liên hệ -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 24px; margin-bottom: 48px;">
            <?php foreach ($contactCards as $card): ?>
                <div class="page-support-card" style="border-radius: 18px; padding: 28px; box-shadow: 0 4px 12px rgba(36, 68, 92, 0.04); display: flex; flex-direction: column; gap: 8px;">
                    <h3 style="margin: 0; font-size: 16px; color: #24445c;"><?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <?php if ($card['title'] === 'Hộp thư điện tử'): ?>
                        <div style="font-size: 14.5px; font-weight: 600; color: #1e5c8c; line-height: 1.5;"><a class="contact-email-link" href="mailto:<?= htmlspecialchars($card['detail'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($card['detail'], ENT_QUOTES, 'UTF-8') ?></a></div>
                        <div style="font-size: 13px; color: #718695; line-height: 1.5;"><a class="contact-email-link" href="mailto:<?= htmlspecialchars($card['sub'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($card['sub'], ENT_QUOTES, 'UTF-8') ?></a></div>
                    <?php else: ?>
                        <div style="font-size: 14.5px; font-weight: 600; color: #1e5c8c; line-height: 1.5;"><?= htmlspecialchars($card['detail'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div style="font-size: 13px; color: #718695; line-height: 1.5;"><?= htmlspecialchars($card['sub'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Khung gửi tin nhắn nhanh -->
        <section class="page-support-panel" style="border-radius: 20px; padding: 36px; box-shadow: 0 4px 16px rgba(36, 68, 92, 0.04);">
            <div style="max-width: 680px; margin: 0 auto; text-align: center;">
                <h2 style="font-family: 'Literata', serif; font-size: 24px; color: #24445c; margin: 0 0 10px 0;">Gửi thư hỏi đáp hoặc yêu cầu hỗ trợ</h2>
                <p style="font-size: 14px; color: #718695; margin: 0 0 24px 0;">
                    Bạn cần liên hệ mượn tài liệu lưu trữ đặc biệt, đăng ký hướng dẫn sử dụng thư viện hoặc đề xuất mượn liên thư viện?
                </p>
                <div class="cta-btn-group">
                    <a href="mailto:khoavan@ussh.edu.vn" class="login-button support-button-primary" style="font-weight: 600; padding: 12px 24px;">Gửi email trực tiếp</a>
                    <a href="/feedback" class="login-button support-button-secondary" style="font-weight: 600; padding: 12px 24px;">Gửi biểu mẫu góp ý & đề xuất</a>
                </div>
            </div>
        </section>
    </main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
