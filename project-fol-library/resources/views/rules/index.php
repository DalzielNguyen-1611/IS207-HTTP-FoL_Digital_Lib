<?php

declare(strict_types=1);

// Dữ liệu nội quy thư viện
$ruleCategories = [
    [
        'title' => 'I. Đối tượng & Điều kiện sử dụng',
        'items' => [
            'Cán bộ, giảng viên, sinh viên và học viên cao học thuộc Trường ĐHKHXH&NV và ĐHQG có nhu cầu học tập, nghiên cứu.',
            'Bạn đọc xuất trình Thẻ sinh viên / Thẻ cán bộ hoặc đăng nhập tài khoản trực tuyến (Google VNU) để sử dụng các tiện ích của thư viện.',
            'Trang phục lịch sự, tác phong nghiêm túc, tuân thủ hướng dẫn của cán bộ quản lý thư viện.'
        ]
    ],
    [
        'title' => 'II. Quy chế Mượn - Trả tài liệu',
        'items' => [
            'Số lượng mượn về: Mỗi bạn đọc được mượn tối đa 03 đầu sách cùng một thời điểm.',
            'Thời hạn mượn: 14 ngày kể từ ngày mượn. Được gia hạn 01 lần (thêm 07 ngày) qua cổng thông tin nếu sách chưa có người khác đặt trước.',
            'Tài liệu tra cứu đặc biệt: Luận văn, luận án, từ điển tra cứu chuyên ngành và bản thảo sách quý hiếm chỉ được phục vụ đọc tại chỗ trong phòng đọc.',
            'Kiểm tra tình trạng sách: Bạn đọc có trách nhiệm kiểm tra kỹ tình trạng bản sách trước khi mang ra khỏi quầy mượn.'
        ]
    ],
    [
        'title' => 'III. Quy định Phòng đọc & Đặt chỗ ngồi',
        'items' => [
            'Quy mô phòng đọc & chỗ ngồi: 01 phòng đọc gồm 08 chỗ học tiêu chuẩn (bàn và ghế) mở đặt trước trực tuyến và 02 ghế trống dự phòng / tự do.',
            'Thời gian & xác nhận đặt chỗ: Mở đặt trước tối đa 01 tuần, hệ thống tự động xác nhận ngay (không cần phê duyệt thủ công) và tự động gửi email thông báo xác nhận chỗ ngồi.',
            'Hình thức & giới hạn lượt đặt: Đặt theo ca, mỗi bạn đọc được đặt tối đa 01 ca trong một ngày, lịch phục vụ từ thứ Hai đến thứ Sáu.',
            'Khung giờ các ca đọc: Phục vụ 04 ca học mỗi ngày gồm: Ca 1 (08:00 – 09:40), Ca 2 (09:50 – 11:40), Ca 3 (12:45 – 14:35) và Ca 4 (14:40 – 16:30).',
            'Quy định chính chủ: Nghiêm cấm đăng ký hộ; bạn đọc phải đăng nhập và sử dụng chính tài khoản của mình để đặt chỗ.',
            'Thời gian giữ chỗ: Giữ chỗ tối đa 10 phút sau khi ca bắt đầu. Quá 10 phút nếu bạn đọc chưa check-in nhận chỗ, hệ thống sẽ tự động hủy lượt đặt để mở cho bạn đọc khác đăng ký mới.',
            'Chế tài vi phạm & Đình chỉ: Bạn đọc vi phạm nội quy hoặc đặt phòng nhiều lần (quá 03 lần trong 01 tháng) sẽ bị gửi email thông báo đình chỉ và tạm khóa quyền đăng ký mới trong vòng 30 ngày tiếp theo kể từ ngày nhận mail.',
            'Quy định hủy chỗ: Bạn đọc có thể chủ động hủy lượt đặt trên hệ thống trước thời gian bắt đầu ca đọc ít nhất 03 ngày.'
        ]
    ],
    [
        'title' => 'IV. Xử lý vi phạm & Bồi thường tài liệu',
        'items' => [
            'Trả sách trễ hạn: Phạt phí quá hạn 1.000 VNĐ / cuốn / ngày trễ hạn theo quy chế quản lý thư viện.',
            'Làm mất tài liệu: Bồi thường 01 bản sách mới cùng tên, cùng nhà xuất bản và nộp phí xử lý nghiệp vụ; hoặc đền bù giá trị theo định giá của hội đồng thư viện đối với tư liệu quý.',
            'Làm rách nát, viết vẽ bẩn lên sách: Xử phạt theo mức độ hư hại từ 50% đến 100% giá trị tài liệu.',
            'Đình chỉ quyền sử dụng: Bạn đọc có quá 3 lần vi phạm hoặc có hành vi gian lận mượn trả sẽ bị tạm đình chỉ tài khoản từ 1 đến 3 tháng.'
        ]
    ]
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nội quy thư viện · Thư viện Khoa Văn học</title>

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
    <style>
        .cta-btn-group {
            display: inline-flex;
            gap: 12px;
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
    $headerCurrentPath = '/rules';
    require __DIR__ . '/../partials/header.php';
    ?>

    <!-- Nội dung chính: Nội quy thư viện -->
    <main class="page">
        <!-- Banner tiêu đề -->
        <section class="hero" style="margin-bottom: 36px; background: #eaf3f9;">
            <div class="hero-content">
                <h1 style="margin: 16px 0;">Nội quy & <span>Quy định Thư viện</span></h1>
            </div>
            <div class="page-hero-logo">
                <img src="/assets/images/logo70.png" alt="Logo kỷ niệm 70 năm Khoa Văn học">
            </div>
        </section>

        <!-- Danh sách các điều khoản nội quy -->
        <div style="display: flex; flex-direction: column; gap: 28px; margin-bottom: 48px;">
            <?php foreach ($ruleCategories as $cat): ?>
                <section style="background: white; border: 1px solid #e2e8f0; border-radius: 18px; padding: 28px 32px; box-shadow: 0 4px 12px rgba(36, 68, 92, 0.04);">
                    <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 18px;">
<h2 style="font-family: 'Literata', serif; font-size: 20px; color: #24445c; margin: 0;"><?= htmlspecialchars($cat['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                    </div>
                    <ul style="margin: 0; padding-left: 24px; display: flex; flex-direction: column; gap: 10px;">
                        <?php foreach ($cat['items'] as $item): ?>
                            <li style="font-size: 14.5px; color: #486581; line-height: 1.75;">
                                <?= htmlspecialchars($item, ENT_QUOTES, 'UTF-8') ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endforeach; ?>
        </div>

        <!-- Khung hỗ trợ & giải đáp thắc mắc -->
        <section class="page-support-panel" style="border-radius: 18px; padding: 28px; text-align: center;">
            <h3 style="font-size: 17px; color: #24445c; margin: 0 0 8px 0;">Bạn có thắc mắc hoặc cần khiếu nại về các quy định trên?</h3>
            <p style="font-size: 14px; color: #718695; margin: 0 0 16px 0;">Cán bộ thư viện luôn tôn trọng và lắng nghe mọi ý kiến đóng góp của bạn đọc để hoàn thiện dịch vụ.</p>
            <div class="cta-btn-group">
                <a href="/feedback" class="login-button support-button-primary" style="font-weight: 600;">Gửi ý kiến đóng góp</a>
                <a href="/reading-room" class="login-button support-button-secondary" style="font-weight: 600;">Đặt chỗ phòng đọc ngay</a>
            </div>
        </section>
    </main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
