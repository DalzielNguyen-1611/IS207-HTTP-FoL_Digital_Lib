<?php

declare(strict_types=1);

// Ngày tham chiếu theo múi giờ Việt Nam.
$today = new DateTimeImmutable(
    'today',
    new DateTimeZone('Asia/Ho_Chi_Minh')
);

// Tổng hợp số liệu mượn và trả thực tế từ CSDL
$loanRepo = new \App\Repositories\LoanRepository();
$userRepo = new \App\Repositories\UserRepository();
$pendingCount = $userRepo->countPendingStudents();
$reports = $loanRepo->getReportsSummary();

$periods = [
    'day' => 'Ngày',
    'week' => 'Tuần',
    'month' => 'Tháng',
    'quarter' => 'Quý',
    'year' => 'Năm',
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Báo cáo thống kê · Thư viện Khoa Văn học</title>

    <!-- Favicon biểu trưng Khoa Văn học -->
    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/librarian.css">
    <link rel="stylesheet" href="/assets/css/reports.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <?php
    $headerCurrentPath = '/librarian/reports';
    require __DIR__ . '/../partials/header.php';
    ?>

    <main class="staff-layout">
        <!-- Điều hướng nghiệp vụ -->
        <nav class="staff-sidebar" aria-label="Điều hướng cán bộ">
            <a href="/librarian">Tổng quan</a>
            <a href="/librarian/students">
                <span>Duyệt thẻ sinh viên</span>
                <?php if ($pendingCount > 0): ?>
                    <span class="staff-nav-badge"><?= $pendingCount ?></span>
                <?php endif; ?>
            </a>
            <a href="/librarian/books">Quản lý sách</a>
            <a href="/librarian/counter">Mượn / trả</a>
            <a href="/librarian/rooms">Phòng đọc</a>
            <a href="/librarian/reports" aria-current="page">Báo cáo</a>
        </nav>

        <div class="staff-content">
            <!-- Tiêu đề báo cáo -->
            <section class="staff-intro">
                <h1>Báo cáo thống kê</h1>
            </section>

            <!-- Bộ lọc báo cáo -->
            <section class="staff-panel" aria-labelledby="report-filter-title">
                <h2 id="report-filter-title">Chọn kỳ báo cáo</h2>

                <form class="report-filters" id="report-form">
                    <div>
                        <label for="report-period">Kỳ thống kê</label>
                        <select id="report-period">
                            <?php foreach ($periods as $value => $label): ?>
                                <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="report-date">Ngày thuộc kỳ cần xem</label>
                        <input
                            id="report-date"
                            type="date"
                            value="<?= htmlspecialchars(
                                $today->format('Y-m-d'),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            required
                        >
                    </div>

                    <button class="report-primary" type="submit">
                        Xem báo cáo
                    </button>
                </form>
            </section>

            <!-- Tổng số hoạt động trong kỳ đang hiển thị -->
            <p class="staff-note" id="report-range" role="status"></p>

            <section class="staff-stats" aria-label="Tổng hợp báo cáo">
                <article class="staff-stat">
                    <h2>Lượt mượn</h2>
                    <strong id="report-borrowed">0</strong>
                </article>

                <article class="staff-stat">
                    <h2>Lượt trả</h2>
                    <strong id="report-returned">0</strong>
                </article>

                <article class="staff-stat">
                    <h2>Ngày có dữ liệu mẫu</h2>
                    <strong id="report-days">0</strong>
                </article>
            </section>

            <!-- Bảng chi tiết & xuất báo cáo -->
            <section class="staff-panel" aria-labelledby="report-table-title">
                <div class="report-heading">
                    <h2 id="report-table-title">Hoạt động theo ngày</h2>

                    <button
                        class="staff-action-button"
                        id="export-report"
                        type="button"
                    >
                        Xuất CSV
                    </button>
                </div>

                <p class="staff-note" id="report-empty" hidden>
                    Không có dữ liệu mẫu trong kỳ đã chọn.
                </p>

                <div
                    class="staff-table-wrap"
                    tabindex="0"
                    role="region"
                    aria-label="Báo cáo hoạt động theo ngày"
                >
                    <table class="staff-table" id="report-table">
                        <thead>
                            <tr>
                                <th scope="col">Ngày</th>
                                <th scope="col">Lượt mượn</th>
                                <th scope="col">Lượt trả</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($reports as $report): ?>
                                <?php
                                $date = $report['date'] ?? $today
                                    ->modify($report['offset'] . ' days')
                                    ->format('Y-m-d');
                                ?>

                                <!-- Một ngày có dữ liệu mẫu -->
                                <tr
                                    data-report-row
                                    data-date="<?= htmlspecialchars($date, ENT_QUOTES, 'UTF-8') ?>"
                                    data-borrowed="<?= htmlspecialchars(
                                        (string) $report['borrowed'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                    data-returned="<?= htmlspecialchars(
                                        (string) $report['returned'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                >
                                    <th scope="row"><?= htmlspecialchars(
                                        implode('/', array_reverse(explode('-', $date))),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></th>

                                    <td><?= htmlspecialchars(
                                        (string) $report['borrowed'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></td>

                                    <td><?= htmlspecialchars(
                                        (string) $report['returned'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <p class="staff-note" id="report-feedback" role="status"></p>

                <!-- Phạm vi dữ liệu và xuất tệp -->
            </section>
        </div>
    </main>

    <!-- Lọc và xuất báo cáo mẫu -->
    <script src="/assets/js/reports.js" defer></script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>