<?php

declare(strict_types=1);

$today = new DateTimeImmutable(
    'today',
    new DateTimeZone('Asia/Ho_Chi_Minh')
);

// Đọc ca đọc và danh sách đặt chỗ thực tế từ CSDL
$roomRepo = new \App\Repositories\RoomRepository();
$userRepo = new \App\Repositories\UserRepository();
$pendingCount = $userRepo->countPendingStudents();

$selectedDate = isset($_GET['date']) && trim((string)$_GET['date']) !== ''
    ? trim((string)$_GET['date'])
    : $today->format('Y-m-d');

$rawShifts = $roomRepo->getShifts();
$shifts = [];
foreach ($rawShifts as $sh) {
    $shifts[(string)$sh['id_ca_doc']] = $sh['label'] . ' · ' . $sh['time'];
}

$bookings = $roomRepo->getBookingsByDate($selectedDate);

$attendanceOptions = [
    'reserved' => 'Chưa check-in',
    'checked-in' => 'Đã check-in',
    'no-show' => 'No-show',
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản lý phòng đọc · Thư viện Khoa Văn học</title>

    <!-- Favicon biểu trưng Khoa Văn học -->
    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/librarian.css">
    <link rel="stylesheet" href="/assets/css/librarian-rooms.css">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <?php
    $headerCurrentPath = '/librarian/rooms';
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
            <a href="/librarian/rooms" aria-current="page">Phòng đọc</a>
            <a href="/librarian/reports">Báo cáo</a>
        </nav>

        <div class="staff-content">
            <!-- Tiêu đề trang -->
            <section class="staff-intro">
                <h1>Quản lý phòng đọc</h1>
            </section>

            <section class="staff-panel" aria-labelledby="room-list-title">
                <h2 id="room-list-title">Danh sách đặt chỗ</h2>

                <!-- Bộ lọc ngày và ca -->
                <div class="staff-room-filters">
                    <div>
                        <label for="staff-room-date">Ngày theo dõi</label>
                        <input
                            id="staff-room-date"
                            type="date"
                            value="<?= htmlspecialchars(
                                $today->format('Y-m-d'),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="staff-room-shift">Ca đọc</label>
                        <select id="staff-room-shift">
                            <option value="">Tất cả các ca</option>

                            <?php foreach ($shifts as $value => $label): ?>
                                <option value="<?= htmlspecialchars(
                                    (string) $value,
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>">
                                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Kết quả lọc và thông báo cập nhật -->
                <p class="staff-note" id="staff-room-count" role="status"></p>
                <p class="staff-note" id="staff-room-feedback" role="status"></p>

                <p class="staff-note" id="staff-room-empty" hidden>
                    Không có lịch đặt phù hợp với ngày và ca đã chọn.
                </p>

                <!-- Bảng theo dõi có thể cuộn ngang -->
                <div
                    class="staff-table-wrap"
                    tabindex="0"
                    role="region"
                    aria-label="Danh sách sinh viên đặt phòng đọc"
                >
                    <table class="staff-table" id="staff-room-bookings-table">
                        <thead>
                            <tr>
                                <th scope="col">Mã lịch</th>
                                <th scope="col">Sinh viên</th>
                                <th scope="col">Ca</th>
                                <th scope="col">Tham dự</th>
                                <th scope="col">Vi phạm nội quy</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($bookings as $booking): ?>
                                <!-- Một lịch đặt mẫu -->
                                <tr
                                    data-room-row
                                    data-date="<?= htmlspecialchars($booking['date'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-shift="<?= htmlspecialchars($booking['shift'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-booking-code="<?= htmlspecialchars($booking['id'], ENT_QUOTES, 'UTF-8') ?>"
                                >
                                    <th scope="row">
                                        <?= htmlspecialchars($booking['id'], ENT_QUOTES, 'UTF-8') ?>
                                    </th>

                                    <td>
                                        <strong><?= htmlspecialchars(
                                            $booking['name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?></strong>
                                        <br>
                                        <?= htmlspecialchars($booking['code'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $shifts[$booking['shift']],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <!-- Trạng thái tham dự độc lập với vi phạm -->
                                    <td>
                                        <select
                                            data-attendance
                                            aria-label="<?= htmlspecialchars(
                                                'Tham dự của ' . $booking['name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>"
                                        >
                                            <?php foreach ($attendanceOptions as $value => $label): ?>
                                                <option
                                                    value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>"
                                                    <?= $booking['attendance'] === $value ? 'selected' : '' ?>
                                                >
                                                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>

                                    <!-- Đánh dấu vi phạm mẫu -->
                                    <td>
                                        <label class="staff-room-violation">
                                            <input
                                                type="checkbox"
                                                data-violation
                                                <?= $booking['violation'] ? 'checked' : '' ?>
                                            >
                                            Có vi phạm
                                        </label>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Phạm vi bản thử -->
            </section>
        </div>
    </main>

    <!-- Tương tác lọc và cập nhật tham dự -->
    <script src="/assets/js/librarian-rooms.js" defer></script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>