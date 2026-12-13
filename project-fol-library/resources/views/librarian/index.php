<?php

declare(strict_types=1);

// Dữ liệu thời gian thực được cung cấp từ LibrarianController
// Tự động khởi tạo qua LibrarianDashboardService nếu được truy cập hoặc require độc lập
if (!isset($statistics) || !isset($readingShifts) || !isset($attentionLoans) || !isset($today) || !isset($pendingCount)) {
    $dashboardService = new \App\Services\LibrarianDashboardService();
    $overviewData = $dashboardService->getOverviewData();
    $today = $overviewData['today'];
    $statistics = $overviewData['statistics'];
    $readingShifts = $overviewData['readingShifts'];
    $attentionLoans = $overviewData['attentionLoans'];
    $pendingCount = $overviewData['pendingCount'] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tổng quan cán bộ · Thư viện Khoa Văn học</title>

    <!-- Favicon biểu trưng Khoa Văn học -->
    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/librarian.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <?php
    $headerCurrentPath = '/librarian';
    require __DIR__ . '/../partials/header.php';
    ?>

    <main class="staff-layout">
        <!-- Điều hướng nghiệp vụ cán bộ thư viện -->
        <nav class="staff-sidebar" aria-label="Điều hướng cán bộ">
            <a href="/librarian" aria-current="page"><span>Tổng quan</span></a>
            <a href="/librarian/students">
                <span>Duyệt thẻ sinh viên</span>
                <?php if (($pendingCount ?? 0) > 0): ?>
                    <span class="staff-nav-badge"><?= $pendingCount ?></span>
                <?php endif; ?>
            </a>
            <a href="/librarian/books"><span>Quản lý sách</span></a>
            <a href="/librarian/counter"><span>Mượn / trả</span></a>
            <a href="/librarian/rooms"><span>Phòng đọc</span></a>
            <a href="/librarian/reports"><span>Báo cáo</span></a>
        </nav>

                <div class="staff-content">
            <!-- Tiêu đề Dashboard -->
            <section class="staff-intro">
                <h1>Tổng quan thư viện</h1>
                <p>
                    Ngày <?= htmlspecialchars(
                        $today->format('d/m/Y'),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>
            </section>

            <!-- Thống kê nhanh từ dữ liệu mẫu -->
            <section class="staff-stats" aria-label="Thống kê nhanh">
                <?php foreach ($statistics as $statistic): ?>
                    <article class="staff-stat">
                        <h2><?= htmlspecialchars(
                            $statistic['label'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?></h2>

                        <strong><?= htmlspecialchars(
                            $statistic['value'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?></strong>

                        <?php if (!empty($statistic['note'])): ?>
                            <p><?= htmlspecialchars($statistic['note'], ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>

            <!-- Các ca phòng đọc mẫu -->
            <section class="staff-panel" aria-labelledby="shift-title">
                <h2 id="shift-title">Phòng đọc hôm nay</h2>

                <div class="staff-shifts">
                    <?php foreach ($readingShifts as $shift): ?>
                        <article class="staff-shift">
                            <h3><?= htmlspecialchars(
                                $shift['name'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?></h3>

                            <p><?= htmlspecialchars(
                                $shift['time'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?></p>

                            <strong>
                                <?= htmlspecialchars(
                                    (string) ($shift['booked'] ?? 0),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?> / <?= htmlspecialchars(
                                    (string) ($shift['capacity'] ?? 40),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?> chỗ đã đặt
                            </strong>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- Phiếu cần theo dõi -->
            <section class="staff-panel" aria-labelledby="attention-title">
                <h2 id="attention-title">Phiếu cần chú ý</h2>

                <?php if ($attentionLoans === []): ?>
                    <!-- Trạng thái danh sách rỗng -->
                    <p class="staff-note">Không có phiếu cần xử lý.</p>
                <?php else: ?>
                    <!-- Bảng phiếu có thể cuộn ngang -->
                    <div
                        class="staff-table-wrap"
                        tabindex="0"
                        role="region"
                        aria-label="Danh sách phiếu cần chú ý"
                    >
                        <table class="staff-table">
                            <thead>
                                <tr>
                                    <th scope="col">Mã phiếu</th>
                                    <th scope="col">Sinh viên</th>
                                    <th scope="col">Sách</th>
                                    <th scope="col">Trạng thái</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($attentionLoans as $loan): ?>
                                    <!-- Một phiếu mẫu -->
                                    <tr>
                                        <th scope="row"><?= htmlspecialchars(
                                            $loan['code'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?></th>

                                        <td><?= htmlspecialchars(
                                            $loan['student'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?></td>

                                        <td><?= htmlspecialchars(
                                            $loan['book'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?></td>

                                        <td>
                                            <?php
                                                $status = $loan['status'] ?? 'Chờ xử lý';
                                                $badgeStyle = match ($status) {
                                                    'Quá hạn' => 'background:#fee2e2;color:#b91c1c;border:1px solid #fca5a5;',
                                                    'Chờ nhận sách' => 'background:#e0f2fe;color:#0369a1;border:1px solid #7dd3fc;',
                                                    'Chờ duyệt' => 'background:#fef3c7;color:#b45309;border:1px solid #fde68a;',
                                                    'Đang mượn' => 'background:#dcfce7;color:#15803d;border:1px solid #86efac;',
                                                    default => 'background:#f1f5f9;color:#475569;border:1px solid #cbd5e1;',
                                                };
                                            ?>
                                            <span class="staff-badge" style="<?= $badgeStyle ?>font-weight:600;">
                                                <?= htmlspecialchars(
                                                    $status,
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Ghi chú vận hành -->
        </div>
    </main>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>