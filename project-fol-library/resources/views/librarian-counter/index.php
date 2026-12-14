<?php

declare(strict_types=1);

// Đọc dữ liệu sách và bạn đọc từ CSDL thực tế
$bookRepo = new \App\Repositories\BookRepository();
$userRepo = new \App\Repositories\UserRepository();

$bookData = $bookRepo->getPaginated(1, 100);
$books = [];
foreach ($bookData['items'] as $b) {
    $books[] = [
        'id' => $b['id_dau_sach'],
        'title' => $b['tieu_de'],
        'available' => (int)($b['co_the_muon'] ?? 0),
    ];
}

$rawStudents = $userRepo->getStudents();
$students = [];
foreach ($rawStudents as $st) {
    $students[$st['mssv']] = $st['name'];
}

$pendingCount = $userRepo->countPendingStudents();

$today = new DateTimeImmutable(
    'today',
    new DateTimeZone('Asia/Ho_Chi_Minh')
);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & tài nguyên giao diện -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars(\App\Core\Session::getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <title>Mượn / trả tại quầy · Thư viện Khoa Văn học</title>

    <!-- Favicon biểu trưng Khoa Văn học -->
    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/librarian.css">
    <link rel="stylesheet" href="/assets/css/counter.css?v=<?= filemtime(__DIR__ . '/../../../public/assets/css/counter.css') ?>">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <?php
    $headerCurrentPath = '/librarian/counter';
    require __DIR__ . '/../partials/header.php';
    ?>

    <main class="staff-layout">
        <!-- Điều hướng nghiệp vụ cán bộ thư viện -->
        <nav class="staff-sidebar" aria-label="Điều hướng cán bộ">
            <a href="/librarian"><span>Tổng quan</span></a>
            <a href="/librarian/students">
                <span>Duyệt thẻ sinh viên</span>
                <?php if (($pendingCount ?? 0) > 0): ?>
                    <span class="staff-nav-badge"><?= $pendingCount ?></span>
                <?php endif; ?>
            </a>
            <a href="/librarian/books"><span>Quản lý sách</span></a>
            <a href="/librarian/counter" aria-current="page"><span>Mượn / trả</span></a>
            <a href="/librarian/rooms"><span>Phòng đọc</span></a>
            <a href="/librarian/reports"><span>Báo cáo</span></a>
        </nav>

        <div class="staff-content">
            <!-- Tiêu đề màn hình & Thao tác nhanh -->
            <section class="staff-intro" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
                <div>
                    <h1>Mượn / trả sách</h1>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:10px;">
                    <a class="staff-action-button" href="#return-books">Trả sách</a>
                    <button type="button" id="btn-quick-lecturer" class="staff-action-button" style="background:#24445c;color:#fff;border-color:#24445c;font-weight:600;">
                        + Thêm hồ sơ Giảng viên
                    </button>
                </div>
            </section>

            <!-- Danh sách yêu cầu giữ sách chờ nhận tại quầy -->
            <section class="staff-panel" id="holds-panel" aria-labelledby="holds-title">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                    <h2 id="holds-title" style="margin:0;">Yêu cầu giữ sách chờ nhận</h2>
                    <span id="holds-badge" class="book-status-classic is-available" style="font-size:12px;">0 yêu cầu</span>
                </div>

                <div class="staff-table-wrap" tabindex="0" role="region" aria-label="Danh sách yêu cầu giữ sách">
                    <table class="staff-table">
                        <thead>
                            <tr>
                                <th scope="col">Mã sinh viên</th>
                                <th scope="col">Họ tên</th>
                                <th scope="col">Tên sách</th>
                                <th scope="col">Mã cuốn</th>
                                <th scope="col">Hạn chót nhận</th>
                                <th scope="col" style="text-align:center;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="counter-holds-body">
                            <tr><td colspan="6" style="text-align:center;color:#64748b;">Đang tải danh sách giữ sách...</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="staff-panel" id="renewals" aria-labelledby="renewals-title">
                <div class="renewal-heading">
                    <h2 id="renewals-title">Yêu cầu gia hạn chờ duyệt</h2>
                    <span id="renewal-count" class="book-status-classic is-available"></span>
                    <button type="button" class="staff-action-button" id="renewal-refresh">Làm mới</button>
                </div>
                <p id="renewal-status" role="status">Đang tải yêu cầu…</p>
                <div id="renewal-results" hidden>
                    <table class="renewal-table">
                        <thead>
                            <tr>
                                <th scope="col">MSSV</th>
                                <th scope="col">Họ tên</th>
                                <th scope="col">Tên sách</th>
                                <th scope="col">Hạn trả</th>
                                <th scope="col">Xin thêm</th>
                                <th scope="col">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody id="renewal-body"></tbody>
                    </table>
                    <div id="renewal-pages" hidden>
                        <button type="button" class="staff-action-button" id="renewal-prev">Trước</button>
                        <span id="renewal-page"></span>
                        <button type="button" class="staff-action-button" id="renewal-next">Sau</button>
                    </div>
                </div>
            </section>

            <!-- Biểu mẫu tạo phiếu mượn trực tiếp -->
            <section class="staff-panel" aria-labelledby="borrow-title">
                <h2 id="borrow-title">Tạo phiếu mượn trực tiếp tại quầy</h2>

                <form id="counter-form">
                    <div class="counter-fields">
                        <!-- Nhập mã hoặc nhận dữ liệu từ máy quét dạng bàn phím -->
                        <div class="counter-field">
                            <label for="counter-student">Mã số sinh viên</label>
                            <input
                                id="counter-student"
                                type="text"
                                list="counter-students"
                                placeholder="Nhập mã số sinh viên"
                                autocomplete="off"
                                required
                            >

                            <datalist id="counter-students">
                                <?php foreach ($students as $code => $name): ?>
                                    <option
                                        value="<?= htmlspecialchars((string)$code, ENT_QUOTES, 'UTF-8') ?>"
                                        data-student-name="<?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?>"
                                    >
                                        <?= htmlspecialchars((string)$name, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>

                        <!-- Chọn sách từ danh mục mẫu -->
                        <div class="counter-field">
                            <label for="counter-book">Sách cần mượn</label>

                            <select id="counter-book" required>
                                <option value="">Chọn sách</option>

                                <?php foreach ($books as $book): ?>
                                    <option
                                        value="<?= htmlspecialchars(
                                            (string) $book['id'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        data-title="<?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-available="<?= htmlspecialchars(
                                            (string) $book['available'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        <?= $book['available'] === 0 ? 'disabled' : '' ?>
                                    >
                                        <?= htmlspecialchars(
                                            $book['id'] . ' · ' .
                                            $book['title'] . ' · Còn ' .
                                            $book['available'] . ' bản',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php
                            $copiesByBook = [];
                            try {
                                $pdoCopies = \App\Core\Database::getConnection();
                                $copyRows = $pdoCopies->query("SELECT id_dau_sach, id_cuon_sach FROM cuon_sach WHERE trang_thai = 'SanSang' ORDER BY id_cuon_sach ASC")->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($copyRows as $cr) {
                                    $copiesByBook[(string)$cr['id_dau_sach']][] = (string)$cr['id_cuon_sach'];
                                }
                            } catch (\Throwable $e) {
                                $copiesByBook = [];
                            }
                        ?>
                        <div class="counter-field">
                            <label for="counter-copy">Mã cuốn sách</label>
                            <select id="counter-copy" required disabled>
                                <option value="">Chọn mã cuốn</option>
                            </select>
                        </div>
                        <script>window.COUNTER_AVAILABLE_COPIES = <?= json_encode($copiesByBook, JSON_UNESCAPED_UNICODE) ?>;</script>

                        <!-- Chọn hạn trả, chưa áp dụng chính sách số ngày mượn -->
                        <div class="counter-field">
                            <label for="counter-due">Hạn trả</label>
                            <input
                                id="counter-due"
                                type="date"
                                min="<?= htmlspecialchars(
                                    $today->format('Y-m-d'),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                                required
                            >
                        </div>
                    </div>

                    <!-- Tạo hoặc xóa dữ liệu đang nhập -->
                    <div class="counter-actions">
                        <button class="counter-primary" type="submit">
                            Tạo phiếu mẫu
                        </button>

                        <button class="staff-action-button" type="reset">
                            Nhập lại
                        </button>
                    </div>

                    <p class="staff-note" id="counter-feedback" role="status"></p>
                </form>
            </section>

            <section class="staff-panel" id="return-books" style="scroll-margin-top:110px" aria-labelledby="counter-loans-title">
                <h2 id="counter-loans-title">Trả sách</h2>
                <form id="return-search" class="counter-field">
                    <label for="return-code">Mã số sinh viên hoặc mã bạn đọc</label>
                    <div class="return-search-row">
                        <input type="search" id="return-code" placeholder="Nhập MSSV hoặc mã ND…" maxlength="255" required>
                        <button class="counter-primary" type="submit">Tra cứu</button>
                    </div>
                </form>
                <div id="borrower-profile" hidden>
                    <strong id="borrower-name"></strong>
                    <span id="borrower-info"></span>
                </div>
                <p class="staff-note" id="counter-empty" role="status"></p>

                <div
                    role="region"
                    id="return-results" hidden aria-label="Các cuốn đang mượn"
                >
                    <table id="counter-loans-table">
                        <thead>
                            <tr>
                                <th scope="col">Sách đang mượn</th>
                                <th scope="col">Hạn trả</th>
                                <th scope="col">Thao tác</th>
                            </tr>
                        </thead>

                        <tbody id="counter-loans"></tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <!-- Hộp xác nhận trả sách / ghi nhận mất, hư hỏng -->
    <dialog class="counter-dialog" id="renewal-dialog" aria-labelledby="renewal-title">
        <form id="renewal-form">
            <h2 id="renewal-title"></h2>
            <p id="renewal-summary"></p>
            <p id="renewal-note"></p>
            <div class="counter-field" id="renewal-reason-field">
                <label for="renewal-reason">Lý do từ chối gửi cho bạn đọc</label>
                <textarea id="renewal-reason" rows="3" maxlength="500"></textarea>
            </div>
            <p id="renewal-error" role="alert"></p>
            <div class="counter-actions">
                <button class="counter-primary" type="submit" id="renewal-confirm"></button>
                <button class="staff-action-button" type="button" id="renewal-cancel">Hủy</button>
            </div>
        </form>
    </dialog>

    <dialog
        class="counter-dialog"
        id="return-dialog"
        aria-labelledby="return-title"
    >
        <form id="return-form">
            <h2 id="return-title">Xử lý trả sách / ghi nhận tình trạng</h2>
            <p id="return-description" style="font-weight:600;color:#24445c;"></p>

            <input type="hidden" id="return-detail-id" value="">

            <!-- Tình trạng sách khi trả -->
            <div class="counter-field">
                <label for="return-condition">Tình trạng sách khi hoàn trả</label>
                <select id="return-condition" required>
                    <option value="SanSang">Bình thường (Sẵn sàng cho mượn lại)</option>
                    <option value="Hong">Hư hỏng (Rách, ướt, mất trang)</option>
                    <option value="Mat">Báo mất sách</option>
                </select>
            </div>

            <!-- Lý do khi sách bị hỏng hoặc mất -->
            <div class="counter-field" id="return-reason-field" hidden>
                <label for="return-reason">Lý do ghi nhận (Bắt buộc khi hỏng/mất)</label>
                <textarea id="return-reason" rows="2" placeholder="Ghi chú chi tiết lý do hoặc biên bản xử lý..."></textarea>
            </div>

            <!-- Chi tiết phí phạt nếu có -->
            <p class="counter-fee" id="return-fee" role="status"
               data-daily-fine="<?= (int)(new \App\Repositories\SettingsRepository())->get('overdue_fine_per_day', 1000) ?>"></p>

            <!-- Xác nhận hoặc hủy thao tác -->
            <div class="counter-actions">
                <button class="counter-primary" type="submit">
                    Xác nhận hoàn tất
                </button>
                <button
                    class="staff-action-button"
                    id="cancel-return"
                    type="button"
                >
                    Hủy bỏ
                </button>
            </div>
        </form>
    </dialog>

    <!-- Tương tác tạo phiếu mẫu -->
    <script src="/assets/js/loan-desk.js?v=<?= filemtime(__DIR__ . '/../../../public/assets/js/loan-desk.js') ?>" defer></script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
