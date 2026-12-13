<?php

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Repositories\AuditLogRepository;

$auditRepo = new AuditLogRepository();
$logs = $auditRepo->getFilteredLogs(100);

// Bảng ánh xạ nhãn hành động cho thân thiện
$knownActionLabels = [
    'MuonSach' => 'Mượn sách',
    'TraSach' => 'Trả sách',
    'TaoDauSach' => 'Thêm đầu sách',
    'SuaDauSach' => 'Cập nhật sách',
    'XoaDauSach' => 'Xóa đầu sách',
    'DangNhap' => 'Đăng nhập',
    'DangXuat' => 'Đăng xuất',
    'DatCho' => 'Đặt chỗ',
    'HuyDatCho' => 'Hủy đặt chỗ',
    'DiemDanh' => 'Điểm danh',
    'create-book' => 'Thêm sách',
    'update-book' => 'Cập nhật sách',
    'borrow' => 'Xác nhận mượn',
    'return' => 'Xác nhận trả',
];

$actions = [];
foreach ($logs as $logItem) {
    $act = (string)($logItem['action'] ?? '');
    if ($act !== '' && !isset($actions[$act])) {
        $actions[$act] = $knownActionLabels[$act] ?? $act;
    }
}
if (empty($actions)) {
    $actions = [
        'borrow' => 'Xác nhận mượn',
        'return' => 'Xác nhận trả',
        'create-book' => 'Thêm sách',
        'update-book' => 'Cập nhật sách',
    ];
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nhật ký hệ thống · Thư viện Khoa Văn học</title>

    <!-- Favicon biểu trưng Khoa Văn học -->
    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/librarian.css">
    <link rel="stylesheet" href="/assets/css/admin-audit.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
    <link rel="stylesheet" href="/assets/css/admin-ui.css">
</head>
<body class="admin-ui">
    <?php
    $headerCurrentPath = '/admin/audit';
    require __DIR__ . '/../partials/header.php';
    ?>

    <main class="staff-layout">
        <!-- Điều hướng quản trị -->
        <nav class="staff-sidebar" aria-label="Điều hướng quản trị">
            <span class="staff-menu-label">QUẢN TRỊ HỆ THỐNG</span>

            <a href="/admin/users">Người dùng</a>
            <a href="/admin/audit" aria-current="page">Nhật ký</a>
            <a href="/admin/settings">Cấu hình</a>
        </nav>

        <div class="staff-content">
            <!-- Tiêu đề nhật ký -->
            <section class="staff-intro">
                <span class="staff-eyebrow">LỊCH SỬ THAO TÁC</span>
                <h1>Nhật ký hệ thống</h1>
            </section>

            <section class="staff-panel" aria-labelledby="audit-title">
                <h2 id="audit-title">Lịch sử hoạt động</h2>

                <!-- Tìm theo cán bộ, mã đối tượng hoặc nội dung -->
                <form class="staff-search" id="audit-search-form">
                    <input
                        id="audit-keyword"
                        type="search"
                        aria-label="Tìm cán bộ, mã sách, mã phiếu hoặc nội dung"
                        placeholder="Tìm cán bộ, mã sách, mã phiếu hoặc nội dung…"
                    >
                    <button type="submit">Tìm kiếm</button>
                </form>

                <!-- Lọc kết hợp ngày và loại thao tác -->
                <div class="audit-filters">
                    <div>
                        <label for="audit-date">Ngày thao tác</label>
                        <input id="audit-date" type="date">
                    </div>

                    <div>
                        <label for="audit-action">Loại thao tác</label>
                        <select id="audit-action">
                            <option value="">Tất cả thao tác</option>

                            <?php foreach ($actions as $value => $label): ?>
                                <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>">
                                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button
                        class="staff-action-button"
                        id="audit-reset"
                        type="button"
                    >
                        Xóa bộ lọc
                    </button>
                </div>

                <!-- Kết quả và trạng thái rỗng -->
                <p class="staff-note" id="audit-count" role="status"></p>

                <p class="staff-note" id="audit-empty" hidden>
                    Không có nhật ký phù hợp.
                </p>

                <!-- Bảng lịch sử hoạt động -->
                <div
                    class="staff-table-wrap"
                    tabindex="0"
                    role="region"
                    aria-label="Bảng nhật ký hệ thống"
                >
                    <table class="staff-table" id="admin-audit-table">
                        <thead>
                            <tr>
                                <th scope="col">Thời gian</th>
                                <th scope="col">Cán bộ / Người dùng</th>
                                <th scope="col">Hành động</th>
                                <th scope="col">Đối tượng</th>
                                <th scope="col">Chi tiết</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($logs as $log): ?>
                                <?php $actionLabel = $actions[$log['action']] ?? $log['action']; ?>
                                <!-- Bản ghi nhật ký hệ thống -->
                                <tr
                                    data-audit-row
                                    data-date="<?= htmlspecialchars((string)($log['date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                    data-action="<?= htmlspecialchars((string)($log['action'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                    data-search="<?= htmlspecialchars(
                                        (string)($log['staff'] ?? '') . ' ' . (string)($log['target'] ?? '') . ' ' .
                                        (string)($log['detail'] ?? '') . ' ' . $actionLabel,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                >
                                    <td class="audit-time">
                                        <?= htmlspecialchars(
                                            implode('/', array_reverse(explode('-', (string)($log['date'] ?? '')))),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                        <br>
                                        <?= htmlspecialchars((string)($log['time'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td><?= htmlspecialchars(
                                        (string)($log['staff'] ?? ''),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></td>

                                    <td><?= htmlspecialchars(
                                        $actionLabel,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></td>

                                    <td><?= htmlspecialchars(
                                        (string)($log['target'] ?? ''),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></td>

                                    <td><?= htmlspecialchars(
                                        (string)($log['detail'] ?? ''),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Ghi chú nhật ký -->
            </section>
        </div>
    </main>

    <!-- Tương tác tìm kiếm và lọc nhật ký -->
    <script src="/assets/js/admin-audit.js" defer></script>
    <script src="/assets/js/admin-controls.js" defer></script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>