<?php

declare(strict_types=1);

// Tải thông tin tài khoản sinh viên đã xác thực từ Session
$authUser = \App\Core\Session::getAuthUser();
$student = [
    'name' => $authUser['ho_ten'] ?? 'Sinh viên Văn khoa',
    'code' => $authUser['mssv'] ?? ('SV' . str_pad((string)($authUser['id_tai_khoan'] ?? 1), 6, '0', STR_PAD_LEFT)),
    'email' => $authUser['email'] ?? 'student@gm.uit.edu.vn',
    'phone' => $authUser['so_dien_thoai'] ?? '',
    'major' => $authUser['ten_nganh'] ?? 'Văn học',
];

//Các mục trong trang cá nhân
$sections = [
    'information' => 'Thông tin',
    'holds' => 'Sách đang giữ',
    'loans' => 'Sách mượn',
    'favorites' => 'Yêu thích',
    'bookings' => 'Phòng đọc',
];

// Đọc dữ liệu mượn sách, giữ sách và sách yêu thích thực tế của tài khoản từ CSDL
$userId = (int)($authUser['id_tai_khoan'] ?? \App\Core\Session::getUserId() ?? 0);
$loanRepo = new \App\Repositories\LoanRepository();
$reservationRepo = new \App\Repositories\ReservationRepository();
$activeHolds = $reservationRepo->getActiveHoldsByUser($userId);
$loanGroups = $loanRepo->getUserLoans($userId);
$favoriteCatalog = $loanRepo->getUserFavorites($userId);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <!-- Metadata & Tài nguyên giao diện -->
    <meta charset='UTF-8'>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Trang cá nhân · Thư viện Khoa Văn học</title>
    <?php
    $csrfToken = \App\Core\Session::get('csrf_token');
    if (!is_string($csrfToken) || $csrfToken === '') {
        $csrfToken = bin2hex(random_bytes(32));
        \App\Core\Session::set('csrf_token', $csrfToken);
    }
    ?>
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

    <!-- Favicon biểu trưng Khoa Văn học -->
    <link rel="icon" type="image/png" href="/assets/images/logo70.png">
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico">
    <link rel="apple-touch-icon" href="/assets/images/logo70.png">

    <link rel="stylesheet" href='/assets/css/base.css'>
    <link rel="stylesheet" href='/assets/css/home.css'>
    <link rel="stylesheet" href='/assets/css/books.css'>
    <link rel="stylesheet" href='/assets/css/profile.css'>
    <link rel="stylesheet" href='/assets/css/70years.css'>
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <!-- Header & Điều hướng -->
    <header class="header">
        <a class="brand" href="/">
            <img
                class="brand-logo"
                src="/assets/images/logo70.png"
                alt="Logo Khoa Văn học"
            >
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

            <a href="/about">Giới thiệu</a>
            <a href="/rules">Nội quy</a>
            <a href="/feedback">Góp ý</a>
            <a href="/contact">Liên hệ</a>
            <a href="/profile" class="active" aria-current="page">Cá nhân</a>
            <?php $navRole = \App\Core\Session::getRoleCode(); ?>
            <?php if ($navRole === 'ADMIN'): ?>
                <a href="/librarian">Cán bộ</a>
                <a href="/admin/settings">Quản trị</a>
            <?php elseif ($navRole === 'LIBRARIAN'): ?>
                <a href="/librarian">Cán bộ</a>
            <?php endif; ?>
        </nav>
        <button class="mobile-nav-toggle" type="button" aria-expanded="false" aria-controls="primary-navigation" aria-label="Mở menu" onclick="const nav=this.closest('header').querySelector('.navigation'); const expanded=this.getAttribute('aria-expanded')==='true'; this.setAttribute('aria-expanded',String(!expanded)); this.setAttribute('aria-label',expanded?'Mở menu':'Đóng menu'); nav.classList.toggle('is-open',!expanded);">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
        </button>

        <!-- Trạng thái xác thực & Đăng xuất -->
        <div class="user-nav-group" style="display:inline-flex;align-items:center;gap:10px;">
            <a href="/logout" class="login-button" style="display:inline-flex;align-items:center;font-size:13px;font-weight:600;padding:8px 14px;color:#dc2626;border-color:#fecaca;background:#fff5f5;text-decoration:none;" title="Đăng xuất khỏi hệ thống">
                Đăng xuất
            </a>
        </div>
    </header>

    <main class="page">
        <!-- Giới thiệu trang cá nhân -->
        <section class="profile-intro">

            <h1>Trang cá nhân</h1>
            <p>Quản lý hồ sơ và theo dõi hoạt động tại thư viện</p>
        </section>

        <div class="profile-layout">
            <!-- Điều hướng các mục hồ sơ -->
            <nav class="profile-menu" aria-label="Các mục trang cá nhân">
                <?php foreach ($sections as $key => $label): ?>
                    <button
                        type="button"
                        data-section="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                        aria-controls="panel-<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"
                        <?= $key === 'information' ? 'aria-current="true"' : '' ?>
                    >
                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                    </button>
                <?php endforeach; ?>
            </nav>

            <div>
                <!-- Thông tin cá nhân mẫu -->
                <section
                    class="profile-panel"
                    id="panel-information"
                    aria-labelledby="information-title"
                >
                    <h2 id="information-title">Thông tin cá nhân</h2>

                    <form id="profile-form">
                        <div class="profile-fields">
                            <!-- Họ tên -->
                            <div>
                                <label for="profile-name">Họ và tên</label>
                                <input
                                    id="profile-name"
                                    type="text"
                                    maxlength="100"
                                    value="<?= htmlspecialchars($student['name'], ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                            <!-- Mã sinh viên không chỉnh sửa -->
                            <div>
                                <label for="profile-code">Mã số sinh viên</label>
                                <input
                                    id="profile-code"
                                    type="text"
                                    value="<?= htmlspecialchars($student['code'], ENT_QUOTES, 'UTF-8') ?>"
                                    readonly
                                >
                            </div>

                            <!-- Email -->
                            <div>
                                <label for="profile-email">Email sinh viên</label>
                                <input
                                    id="profile-email"
                                    type="email"
                                    value="<?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?>"
                                    required
                                >
                            </div>

                            <!-- Số điện thoại -->
                            <div>
                                <label for="profile-phone">Số điện thoại</label>
                                <input
                                    id="profile-phone"
                                    type="tel"
                                    maxlength="20"
                                    value="<?= htmlspecialchars($student['phone'], ENT_QUOTES, 'UTF-8') ?>"
                                >
                            </div>
                        </div>

                        <!-- Thao tác biểu mẫu -->
                        <div class="profile-actions">
                            <button class="profile-save" type="submit">
                                Lưu thay đổi mẫu
                            </button>
                            <button class="profile-reset" type="reset">
                                Khôi phục
                            </button>
                        </div>

                        <p id="profile-feedback" role="status"></p>
                    </form>

                    <p class="preview-note">
                        Hồ sơ mẫu. Thay đổi chưa được lưu và sẽ mất khi tải lại trang. Hãy dùng thông tin giả để trải nghiệm
                    </p>
                </section>

                <!-- Sách đang giữ (Yêu cầu giữ sách trực tuyến) -->
                <section
                    class="profile-panel"
                    id="panel-holds"
                    aria-labelledby="holds-title"
                    hidden
                >
                    <h2 id="holds-title">Sách đang giữ</h2>
                    <p class="preview-note">
                        Danh sách tài liệu bạn đã đăng ký giữ trực tuyến. Vui lòng đến Thư viện Khoa Văn học nhận sách trước thời hạn quy định.
                    </p>

                    <?php if (empty($activeHolds)): ?>
                        <p class="profile-empty">Bạn hiện không có yêu cầu giữ sách nào.</p>
                        <p><a class="direction-link" href="/books">Tra cứu sách để đăng ký giữ <svg class="direction-arrow direction-arrow-right" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m0 0-7-7m7 7-7 7"></path></svg></a></p>
                    <?php else: ?>
                        <div class="profile-table-wrap" tabindex="0" role="region" aria-labelledby="holds-title">
                            <table class="profile-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Tên sách</th>
                                        <th scope="col">Mã cuốn</th>
                                        <th scope="col">Thời gian tạo</th>
                                        <th scope="col">Hạn nhận sách</th>
                                        <th scope="col">Trạng thái</th>
                                        <th scope="col" style="text-align:center;">Thao tác</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($activeHolds as $hold): ?>
                                        <tr>
                                            <th scope="row">
                                                <a href="/book-detail?id=<?= htmlspecialchars($hold['id_dau_sach'], ENT_QUOTES, 'UTF-8') ?>" style="color:#24445c;text-decoration:none;font-weight:600;">
                                                    <?= htmlspecialchars($hold['title'], ENT_QUOTES, 'UTF-8') ?>
                                                </a>
                                                <div style="font-size:12px;color:#64748b;font-weight:normal;"><?= htmlspecialchars($hold['author'] ?: 'Chưa rõ', ENT_QUOTES, 'UTF-8') ?></div>
                                            </th>
                                            <td><span class="meta-code"><?= htmlspecialchars($hold['id_cuon_sach'], ENT_QUOTES, 'UTF-8') ?></span></td>
                                            <td><?= date('H:i d/m/Y', strtotime($hold['thoi_gian_tao'])) ?></td>
                                            <td>
                                                <strong><?= date('H:i d/m/Y', strtotime($hold['thoi_gian_het_han'])) ?></strong>
                                                <?php if ($hold['trang_thai'] === 'ChoNhan' && (int)$hold['remaining_minutes'] > 0): ?>
                                                    <div style="font-size:11px;color:#b45309;">(Còn <?= round($hold['remaining_minutes'] / 60, 1) ?> giờ)</div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="loan-status <?= $hold['trang_thai'] === 'ChoNhan' ? 'is-available' : ($hold['trang_thai'] === 'HetHan' ? 'is-overdue' : '') ?>">
                                                    <?= match ($hold['trang_thai']) {
                                                        'ChoNhan' => 'Chờ nhận tại quầy',
                                                        'DaNhan' => 'Đã nhận sách',
                                                        'DaHuy' => 'Đã hủy',
                                                        'HetHan' => 'Hết hạn',
                                                        default => $hold['trang_thai']
                                                    } ?>
                                                </span>
                                            </td>
                                            <td style="text-align:center;">
                                                <?php if ($hold['trang_thai'] === 'ChoNhan'): ?>
                                                    <button type="button" class="btn-cancel-hold" data-hold-id="<?= (int)$hold['reservation_id'] ?>" style="background:#fee2e2;color:#b91c1c;border:1px solid #fecaca;padding:5px 10px;border-radius:4px;cursor:pointer;font-size:12px;font-weight:600;">
                                                        Hủy giữ
                                                    </button>
                                                <?php else: ?>
                                                    <span style="color:#94a3b8;font-size:12px;">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <!-- Sách đang mượn & lịch sử mượn -->
                <section
                    class="profile-panel"
                    id="panel-loans"
                    aria-labelledby="loans-title"
                    hidden
                >
                    <h2 id="loans-title">Sách mượn</h2>
   
                    <p class="preview-note">
                        Danh sách các tài liệu đang mượn và lịch sử hoàn trả thực tế kết nối hệ thống Quầy mượn trả Thư viện FoL.
                    </p>

                    <?php foreach ($loanGroups as $groupIndex => $group): ?>
                        <!-- Một nhóm phiếu mượn -->
                        <h3 id="loan-group-<?= htmlspecialchars(
                            (string) $groupIndex,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>">
                            <?= htmlspecialchars($group['title'], ENT_QUOTES, 'UTF-8') ?>
                        </h3>

                    <?php if ($group['items'] === []): ?>
                        <!-- Trạng thái không có phiếu -->
                        <p class="profile-empty">Chưa có phiếu mượn trong mục này.</p>
                    <?php else: ?>
                        <!-- Bảng có thể cuộn ngang trên điện thoại -->
                        <div
                            class="profile-table-wrap"
                            tabindex="0"
                            role="region"
                            aria-labelledby="loan-group-<?= htmlspecialchars(
                                (string) $groupIndex,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >
                            <table class="profile-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Tên sách</th>
                                        <th scope="col">Ngày mượn</th>
                                        <th scope="col">Hạn trả</th>
                                        <th scope="col">Ngày trả</th>
                                        <th scope="col">Trạng thái</th>
                                        <th scope="col" style="text-align:center;">Thao tác</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($group['items'] as $loan): ?>
                                        <!-- Thông tin một phiếu mượn -->
                                        <tr>
                                            <th scope="row">
                                                <?= htmlspecialchars(
                                                    $loan['title'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                                <?php if (!empty($loan['copy_id'])): ?>
                                                    <div style="font-size:12px;color:#64748b;font-weight:normal;">Mã cuốn: <?= htmlspecialchars($loan['copy_id'], ENT_QUOTES, 'UTF-8') ?></div>
                                                <?php endif; ?>
                                            </th>

                                            <td><?= htmlspecialchars(
                                                $loan['borrowed'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?></td>

                                            <td><?= htmlspecialchars(
                                                $loan['due'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?></td>

                                            <td><?= htmlspecialchars(
                                                $loan['returned'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?></td>

                                            <td>
                                                <span class="loan-status <?= $loan['overdue'] ? 'is-overdue' : '' ?>">
                                                    <?= htmlspecialchars(
                                                        $loan['status'],
                                                        ENT_QUOTES,
                                                        'UTF-8'
                                                    ) ?>
                                                </span>
                                            </td>

                                            <td style="text-align:center;">
                                                <?php if (!empty($loan['can_renew'])): ?>
                                                    <button type="button" class="btn-renew-action" data-detail-id="<?= (int)$loan['detail_id'] ?>" style="background:#fef3c7;color:#92400e;border:1px solid #fde68a;padding:5px 10px;border-radius:4px;cursor:pointer;font-size:12px;font-weight:600;">
                                                        Gia hạn
                                                    </button>
                                                <?php elseif (!empty($loan['renewal_count'])): ?>
                                                    <span style="font-size:11px;color:#64748b;">Đã gia hạn</span>
                                                <?php else: ?>
                                                    <span style="font-size:12px;color:#94a3b8;">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </section>

                <!-- Danh sách yêu thích lưu trên trình duyệt -->
                <section
                    class="profile-panel"
                    id="panel-favorites"
                    aria-labelledby="favorites-title"
                    hidden
                >
                    <h2 id="favorites-title">Sách yêu thích</h2>

                    <p class="preview-note">
                        Danh sách mẫu chỉ lưu trên trình duyệt này,
                        chưa gắn với tài khoản hoặc đồng bộ sang thiết bị khác.
                    </p>

                    <!-- Thông báo kết quả cập nhật -->
                    <p id="favorites-feedback" role="status"></p>

                    <!-- Trạng thái chưa lưu sách -->
                    <p class="profile-empty" id="favorites-empty" hidden>
                        Bạn chưa lưu sách yêu thích.
                        <a class="direction-link" href="/books">Khám phá sách <svg class="direction-arrow direction-arrow-right" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m0 0-7-7m7 7-7 7"></path></svg></a>
                    </p>

                    <!-- Các tài liệu sẽ được JavaScript lọc theo mã đã lưu -->
                    <div class="catalog-list profile-favorites">
                        <?php foreach ($favoriteCatalog as $favoriteBook): ?>
                            <article class="catalog-item profile-favorite" data-favorite-id="<?= htmlspecialchars((string)$favoriteBook['id'], ENT_QUOTES, 'UTF-8') ?>" hidden>
                                <div class="catalog-cover-box">
                                    <img src="/assets/images/default-book-cover.jpg" alt="Bìa sách <?= htmlspecialchars($favoriteBook['title'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy">
                                </div>
                                <div class="catalog-main-info">
                                    <h2 class="book-title"><a class="catalog-title-link" href="/book-detail?id=<?= htmlspecialchars((string)$favoriteBook['id'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($favoriteBook['title'], ENT_QUOTES, 'UTF-8') ?></a></h2>
                                    <p class="book-author"><?= htmlspecialchars($favoriteBook['author'], ENT_QUOTES, 'UTF-8') ?></p>
                                    <div class="catalog-card-footer"><div class="book-meta"><span><?= htmlspecialchars((string)$favoriteBook['id'], ENT_QUOTES, 'UTF-8') ?></span><span class="meta-dot">·</span><span><?= (int)($favoriteBook['available'] ?? 0) > 0 ? 'Còn ' . (int)$favoriteBook['available'] . ' bản' : 'Đang mượn hết' ?></span></div></div>
                                </div>
                                <button class="profile-reset" type="button" data-remove-favorite="<?= htmlspecialchars((string)$favoriteBook['id'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Bỏ yêu thích <?= htmlspecialchars($favoriteBook['title'], ENT_QUOTES, 'UTF-8') ?>">Bỏ yêu thích</button>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Lịch đặt phòng đọc của tài khoản -->
                <section
                    class="profile-panel"
                    id="panel-bookings"
                    aria-labelledby="bookings-title"
                    hidden
                >
                    <h2 id="bookings-title">Lịch phòng đọc</h2>

                    <p class="preview-note">
                        Lịch đặt của tài khoản. Có thể hủy khi còn ít nhất 24 giờ trước ca đọc.
                    </p>

                    <!-- Thông báo thao tác -->
                    <p id="bookings-feedback" role="status"></p>

                    <!-- Trạng thái chưa có lịch -->
                    <p class="profile-empty" id="bookings-empty" hidden>
                        Bạn chưa có lịch đặt phòng đọc.
                    </p>

                    <!-- Danh sách được tạo bằng JavaScript -->
                    <div class="profile-bookings" id="bookings-list"></div>

                    <!-- Điều hướng tới lịch ca đọc -->
                    <p><a class="direction-link" href="/reading-room">Đặt chỗ phòng đọc <svg class="direction-arrow direction-arrow-right" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m0 0-7-7m7 7-7 7"></path></svg></a></p>
                </section>
            </div>
        </div>
    </main>

    <!-- Tương tác hồ sơ mẫu -->
    <script src="/assets/js/profile.js" defer></script>

    <!-- Quản lý phòng đọc -->
    <script src="/assets/js/profile-bookings.js" defer></script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>
