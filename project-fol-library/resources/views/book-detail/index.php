<?php

declare(strict_types=1);

// Đọc dữ liệu sách từ cơ sở dữ liệu thật hoặc dữ liệu mẫu dự phòng
$returnUrl = '/books';
$returnCandidate = $_GET['return'] ?? null;
if (is_string($returnCandidate) && str_starts_with($returnCandidate, '/books') && !str_starts_with($returnCandidate, '//') && parse_url($returnCandidate, PHP_URL_PATH) === '/books') {
    $returnUrl = $returnCandidate;
}
$rawId = $_GET['id'] ?? 'KV-ANT-0001';
$book = null;

if (is_string($rawId) && trim($rawId) !== '') {
    try {
        $bookService = new \App\Services\BookService();
        $found = $bookService->getBookDetail(trim($rawId));
        if ($found) {
            $prefix = strtoupper(substr($found->id, 0, 6));
            $category = match ($prefix) {
                'KV-ANT' => 'Nhân học / Dân tộc',
                'KV-ESS' => 'Tiểu luận / Nghiên cứu',
                'KV-POE' => 'Thơ ca / Văn vần',
                'KV-REC' => 'Tuyển tập / Tổng hợp',
                default => 'Văn học & Ngôn ngữ'
            };
            $major = match ($prefix) {
                'KV-ANT' => 'Nhân học',
                'KV-ESS' => 'Tiểu luận',
                'KV-POE' => 'Thơ ca',
                'KV-REC' => 'Tuyển tập',
                default => 'Khoa Văn học'
            };

            $shelf = null;
            $cell = null;
            if (!empty($found->copies)) {
                foreach ($found->copies as $copy) {
                    if (!empty($copy['ma_ke'])) {
                        $shelf = (int)$copy['ma_ke'];
                    }
                    if (!empty($copy['ma_o'])) {
                        $cell = (int)$copy['ma_o'];
                    }
                    if ($shelf !== null || $cell !== null) {
                        break;
                    }
                }
            }

            $book = [
                'id' => $found->id,
                'title' => $found->title,
                'author' => $found->authorNames !== '' ? $found->authorNames : 'Chưa rõ tác giả',
                'category' => $category,
                'major' => $major,
                'genre' => 'Sách chuyên khảo',
                'publishYear' => $found->publishYear,
                'language' => $found->language ?? 'Tiếng Việt',
                'publisher' => 'NXB Đại học Quốc gia',
                'available' => $found->availableQuantity,
                'total' => $found->totalQuantity,
                'shelf' => $shelf,
                'cell' => $cell,
                'location' => $found->location ?? null,
                'description' => !empty($found->description) ? trim((string)$found->description) : null,
                'copies' => $found->copies,
                'cover_url' => $found->coverUrl ?? $found->anh_bia ?? '/assets/images/default-book-cover.jpg',
            ];
        }
    } catch (\Throwable $e) {
        $book = null;
    }
}

// Trạng thái không tìm thấy sách trong CSDL
if ($book === null) {
    http_response_code(404);
    ?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Không tìm thấy sách · Thư viện Khoa Văn học</title>
        <link rel="stylesheet" href="/assets/css/base.css">
        <link rel="stylesheet" href="/assets/css/home.css">
        <link rel="stylesheet" href="/assets/css/70years.css">
        <link rel="stylesheet" href="/assets/css/footer.css">
</head>
    <body>
        <main class="page" style="padding-top: 60px; text-align: center;">
            <h1 style="font-family: 'Literata', serif; font-size: 32px; color: #24445c;">Không tìm thấy tài liệu</h1>
            <p style="color: #64748b; margin: 16px 0 24px;">Tài liệu bạn yêu cầu không tồn tại hoặc đã được chuyển khỏi danh mục phục vụ.</p>
            <a href="<?= htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8') ?>" class="direction-link" style="color: #1a5699; font-weight: 600;"><svg class="direction-arrow direction-arrow-left" viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m0 0 7-7m-7 7 7 7"></path></svg> Trở về tra cứu sách</a> 
        </main>
    <?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
    </html>
    <?php
    return;
}

$isFavorite = false;
$loanCount = 0;
$viewCount = 0;
if ($book !== null) {
    try {
        $db = \App\Core\Database::getConnection();

        // 1. Tăng lượt xem thực tế có cơ chế chống spam theo phiên (Session-based, chống F5)
        \App\Core\Session::start();
        $viewedMap = (array)\App\Core\Session::get('viewed_books_map', []);
        $bookKey = (string)$book['id'];
        $lastViewed = isset($viewedMap[$bookKey]) ? (int)$viewedMap[$bookKey] : 0;
        $now = time();

        // Chỉ tăng lượt xem nếu chưa từng xem trong phiên hoặc lần xem trước cách hơn 2 giờ
        if ($lastViewed === 0 || ($now - $lastViewed) > 7200) {
            $db->prepare("UPDATE `dau_sach` SET `luot_xem` = `luot_xem` + 1 WHERE `id_dau_sach` = :book_id")->execute([':book_id' => $book['id']]);
            $viewedMap[$bookKey] = $now;
            \App\Core\Session::set('viewed_books_map', $viewedMap);
        }

        // 2. Truy vấn số lượt xem
        $viewStmt = $db->prepare("SELECT `luot_xem` FROM `dau_sach` WHERE `id_dau_sach` = :book_id");
        $viewStmt->execute([':book_id' => $book['id']]);
        $viewCount = (int)$viewStmt->fetchColumn();

        // 3. Truy vấn tổng số lượt mượn sách
        $loanStmt = $db->prepare("
            SELECT GREATEST(
                (SELECT COALESCE(SUM(`so_lan_muon`), 0) FROM `cuon_sach` WHERE `id_dau_sach` = :b1),
                (SELECT COUNT(*) FROM `chi_tiet_muon` ctm INNER JOIN `cuon_sach` cs ON ctm.`id_cuon_sach` = cs.`id_cuon_sach` WHERE cs.`id_dau_sach` = :b2)
            )
        ");
        $loanStmt->execute([':b1' => $book['id'], ':b2' => $book['id']]);
        $loanCount = (int)$loanStmt->fetchColumn();

        // 4. Kiểm tra trạng thái yêu thích nếu đã đăng nhập
        if (\App\Core\Session::isAuthenticated()) {
            $favStmt = $db->prepare("SELECT COUNT(*) FROM `sach_yeu_thich` WHERE `id_nguoi_dung` = :user_id AND `id_dau_sach` = :book_id");
            $favStmt->execute([
                ':user_id' => (int)\App\Core\Session::getUserId(),
                ':book_id' => $book['id'],
            ]);
            $isFavorite = ((int)$favStmt->fetchColumn()) > 0;
        }

        // 5. Nạp danh mục chi tiết các bản sách vật lý kèm hạn trả hoặc trạng thái giữ chỗ
        $copyQuery = $db->prepare("
            SELECT 
                cs.`id_cuon_sach`,
                cs.`ma_vach`,
                cs.`trang_thai`,
                cs.`ghi_chu`,
                cs.`so_lan_muon`,
                os.`ma_o`,
                ks.`ma_ke`,
                ctm.`han_tra`,
                yc.`thoi_gian_het_han` AS `han_giu`
            FROM `cuon_sach` cs
            LEFT JOIN `o_sach` os ON cs.`id_o_sach` = os.`id_o_sach`
            LEFT JOIN `ke_sach` ks ON os.`id_ke_sach` = ks.`id_ke_sach`
            LEFT JOIN `chi_tiet_muon` ctm ON cs.`id_cuon_sach` = ctm.`id_cuon_sach` AND ctm.`trang_thai` = 'DangMuon'
            LEFT JOIN `yeu_cau_giu_sach` yc ON cs.`id_cuon_sach` = yc.`id_cuon_sach` AND yc.`trang_thai` = 'ChoNhan'
            WHERE cs.`id_dau_sach` = :book_id
        ");
        $copyQuery->execute([':book_id' => $book['id']]);
        $detailedCopies = $copyQuery->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        // Ưu tiên hiển thị:
        // 1. Sách sẵn sàng phục vụ (chưa được mượn và chưa được đặt trước)
        // 2. Sách đang được đặt trước / giữ tại quầy
        // 3. Sách đang cho mượn
        // 4. Các trạng thái khác (bảo quản, mất...)
        // Trong cùng nhóm ưu tiên: sắp xếp tự nhiên theo mã cuốn sách (.1, .2, .3, ...)
        $getCopyPriority = function ($c) {
            $st = $c['trang_thai'] ?? 'SanSang';
            $hasHanTra = !empty($c['han_tra']);
            $hasHanGiu = !empty($c['han_giu']);
            if ($st === 'SanSang' && !$hasHanTra && !$hasHanGiu) {
                return 1;
            }
            if ($st === 'DangGiu' || $hasHanGiu) {
                return 2;
            }
            if ($st === 'DangMuon' || $hasHanTra) {
                return 3;
            }
            return 4;
        };

        usort($detailedCopies, function ($a, $b) use ($getCopyPriority) {
            $pA = $getCopyPriority($a);
            $pB = $getCopyPriority($b);
            if ($pA !== $pB) {
                return $pA <=> $pB;
            }
            return strnatcasecmp((string)($a['id_cuon_sach'] ?? ''), (string)($b['id_cuon_sach'] ?? ''));
        });
    } catch (\Throwable $e) {
        $isFavorite = false;
        $loanCount = 0;
        $viewCount = 0;
        $detailedCopies = $book['copies'] ?? [];
        $getCopyPriority = function ($c) {
            $st = $c['trang_thai'] ?? 'SanSang';
            return ($st === 'SanSang') ? 1 : 2;
        };
        usort($detailedCopies, function ($a, $b) use ($getCopyPriority) {
            $pA = $getCopyPriority($a);
            $pB = $getCopyPriority($b);
            if ($pA !== $pB) {
                return $pA <=> $pB;
            }
            return strnatcasecmp((string)($a['id_cuon_sach'] ?? ''), (string)($b['id_cuon_sach'] ?? ''));
        });
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= htmlspecialchars(\App\Core\Session::getCsrfToken(), ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?> · Chi tiết tài liệu</title>

    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/home.css">
    <link rel="stylesheet" href="/assets/css/books.css?v=<?= file_exists(__DIR__ . '/../../../public/assets/css/books.css') ? filemtime(__DIR__ . '/../../../public/assets/css/books.css') : time() ?>">
    <link rel="stylesheet" href="/assets/css/book-detail.css?v=<?= file_exists(__DIR__ . '/../../../public/assets/css/book-detail.css') ? filemtime(__DIR__ . '/../../../public/assets/css/book-detail.css') : time() ?>">
    <link rel="stylesheet" href="/assets/css/70years.css">
    <link rel="stylesheet" href="/assets/css/footer.css">
</head>
<body>
    <!-- Header: Nhận diện thư viện & điều hướng -->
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

            <!-- Menu thả xuống: Dịch vụ thư viện (Active) -->
            <div class="nav-dropdown is-active">
                <button type="button" class="nav-dropdown-trigger" aria-expanded="false" aria-haspopup="true">
                    <span>Dịch vụ</span>
                    <svg class="nav-dropdown-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </button>
                <div class="nav-dropdown-menu" role="menu">
                    <a href="/books" class="nav-dropdown-item active" role="menuitem">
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
            <a class="login-button" href="/login">
                Đăng nhập
            </a>
        <?php endif; ?>
    </header>

    <main class="page">
        <!-- Đường dẫn Breadcrumbs / Quay lại -->
        <nav class="detail-breadcrumb" aria-label="Đường dẫn điều hướng">
            <a class="detail-back-link" href="<?= htmlspecialchars($returnUrl, ENT_QUOTES, 'UTF-8') ?>">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="19" y1="12" x2="5" y2="12"></line>
                    <polyline points="12 19 5 12 12 5"></polyline>
                </svg>
                Trở về tra cứu sách
            </a>
            <span class="breadcrumb-sep">/</span>
            <span class="breadcrumb-current"><?= htmlspecialchars($book['id'], ENT_QUOTES, 'UTF-8') ?></span>
        </nav>

        <!-- Khung chi tiết: Bìa sách & Thông tin -->
        <section class="detail-layout" aria-labelledby="book-title">
            <!-- Cột trái: Khung bìa sách và Thống kê mượn/xem -->
            <div class="detail-aside">
                <div class="detail-cover-box">
                    <img
                        src="<?= htmlspecialchars($book['cover_url'], ENT_QUOTES, 'UTF-8') ?>"
                        alt="Bìa sách <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>"
                    >
                </div>

                <!-- Thống kê tương tác tài liệu kiểu DSpace Repository -->
                <div class="detail-stats-panel" aria-label="Thống kê tài liệu">
                    <div class="stat-block">
                        <div class="stat-label">Lượt mượn</div>
                        <div class="stat-value stat-loans"><?= number_format($loanCount) ?></div>
                        <div class="stat-chart" title="Tổng số lượt mượn: <?= $loanCount ?>">
                            <?php if ($loanCount > 0): ?>
                                <div class="stat-bar stat-bar-loans" style="height: <?= min(42, max(14, (int)($loanCount * 1.6))) ?>px;"></div>
                            <?php endif; ?>
                            <div class="stat-dotted-baseline"></div>
                        </div>
                    </div>

                    <div class="stat-block">
                        <div class="stat-label">Lượt xem</div>
                        <div class="stat-value stat-views"><?= number_format($viewCount) ?></div>
                        <div class="stat-chart" title="Tổng số lượt xem: <?= $viewCount ?>">
                            <?php if ($viewCount > 0): ?>
                                <div class="stat-bar stat-bar-views" style="height: <?= min(42, max(14, (int)($viewCount * 0.9))) ?>px;"></div>
                            <?php endif; ?>
                            <div class="stat-dotted-baseline"></div>
                        </div>
                    </div>
                </div>

                <!-- Nút thao tác: ngay dưới 2 biểu đồ cột -->
                <div class="detail-actions">
                    <button
                        class="detail-primary"
                        id="borrow-demo"
                        type="button"
                        data-book-id="<?= htmlspecialchars((string)$book['id'], ENT_QUOTES, 'UTF-8') ?>"
                        data-logged-in="<?= \App\Core\Session::isAuthenticated() ? '1' : '0' ?>"
                        <?= $book['available'] > 0 ? '' : 'disabled' ?>
                    >
                        <?= $book['available'] > 0 ? 'Đăng ký giữ tài liệu' : 'Tạm hết sách sẵn sàng' ?>
                    </button>

                    <button
                        class="detail-secondary"
                        id="favorite-demo"
                        type="button"
                        aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"
                        data-book-id="<?= htmlspecialchars((string)$book['id'], ENT_QUOTES, 'UTF-8') ?>"
                        data-book-title="<?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>"
                        data-book-author="<?= htmlspecialchars($book['author'], ENT_QUOTES, 'UTF-8') ?>"
                        data-book-cover="<?= htmlspecialchars($book['cover_url'], ENT_QUOTES, 'UTF-8') ?>"
                        data-logged-in="<?= \App\Core\Session::isAuthenticated() ? '1' : '0' ?>"
                    >
                        <?= $isFavorite ? 'Đã thêm vào yêu thích' : 'Thêm vào yêu thích' ?>
                    </button>

                    <p class="preview-note" id="detail-feedback" role="status"><?= $book['available'] > 0 ? '' : 'Hiện toàn bộ bản sách đang được mượn hoặc giữ. Bạn có thể thêm vào Yêu thích để nhận thông báo ngay khi có sách trả.' ?></p>
                </div>
            </div>

            <!-- Cột phải: Thông tin chi tiết -->
            <div class="detail-information">
                <h1 class="detail-title" id="book-title">
                    <?= htmlspecialchars($book['title'], ENT_QUOTES, 'UTF-8') ?>
                </h1>

                <!-- Bảng siêu dữ liệu unboxed với đường kẻ ngang mảnh -->
                <dl class="detail-metadata">
                    <div class="metadata-row">
                        <dt>Ký hiệu:</dt>
                        <dd><?= htmlspecialchars($book['id'], ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div class="metadata-row">
                        <dt>Tác giả:</dt>
                        <dd><strong><?= htmlspecialchars($book['author'], ENT_QUOTES, 'UTF-8') ?></strong></dd>
                    </div>
                    <div class="metadata-row">
                        <dt>Xuất bản:</dt>
                        <dd>
                            <?= htmlspecialchars($book['publisher'], ENT_QUOTES, 'UTF-8') ?>
                            <?php if (!empty($book['publishYear'])): ?>
                                · Năm <?= htmlspecialchars((string)$book['publishYear'], ENT_QUOTES, 'UTF-8') ?>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div class="metadata-row">
                        <dt>Ngôn ngữ:</dt>
                        <dd><?= htmlspecialchars($book['language'], ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div class="metadata-row">
                        <dt>Tình trạng:</dt>
                        <dd>
                            <span class="book-status-classic <?= $book['available'] > 0 ? 'is-available' : 'is-unavailable' ?>">
                                <?= $book['available'] > 0 ? 'Còn ' . (int)$book['available'] . '/' . (int)$book['total'] . ' bản sẵn sàng phục vụ' : 'Đang mượn hết' ?>
                            </span>
                        </dd>
                    </div>
                    <div class="metadata-row">
                        <dt>Vị trí:</dt>
                        <dd><?= !empty($book['location']) ? htmlspecialchars($book['location'], ENT_QUOTES, 'UTF-8') : '—' ?></dd>
                    </div>
                    <div class="metadata-row metadata-row-intro">
                        <dt>Giới thiệu:</dt>
                        <dd class="intro-cell">
                            <?php if (!empty($book['description'])): ?>
                                <div class="book-intro-container" id="bookIntroContainer">
                                    <div class="book-intro-text" id="bookIntroText">
                                        <?= nl2br(htmlspecialchars($book['description'], ENT_QUOTES, 'UTF-8')) ?>
                                    </div>
                                    <button type="button" class="btn-intro-toggle" id="btnIntroToggle" aria-expanded="false" style="display: none;">
                                        Xem thêm &darr;
                                    </button>
                                </div>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        <!-- Danh mục các bản sách vật lý (Physical Copies / Holdings Table) -->
        <section class="detail-copies-section" aria-labelledby="copies-heading">
            <div class="copies-header">
                <h2 class="copies-heading" id="copies-heading">Các bản sách vật lý</h2>
                <div class="copies-subtext">
                    Tổng số <?= count($detailedCopies) ?> bản &middot; <span style="color: #15803d; font-weight: 600;"><?= (int)$book['available'] ?> bản sẵn sàng phục vụ</span><?php if (count($detailedCopies) > 5): ?> &middot; <button type="button" id="btnToggleAllCopies" class="copies-toggle-link" aria-expanded="false">Xem tất cả (<?= count($detailedCopies) ?> bản)</button><?php endif; ?>
                </div>
            </div>

            <?php if (!empty($detailedCopies)): ?>
                <div class="copies-table-wrapper">
                    <table class="copies-table">
                        <thead>
                            <tr>
                                <th scope="col" style="width: 8%;">STT</th>
                                <th scope="col" style="width: 25%;">Mã cuốn sách</th>
                                <th scope="col" style="width: 25%;">Vị trí lưu trữ</th>
                                <th scope="col" style="width: 22%;">Tình trạng</th>
                                <th scope="col" style="width: 20%;">Hạn trả / Ghi chú</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($detailedCopies as $index => $copy): ?>
                                <?php
                                    $isExtraRow = ($index >= 5);
                                    $copyStatus = $copy['trang_thai'] ?? 'SanSang';
                                    $shelfNum = !empty($copy['ma_ke']) ? (int)$copy['ma_ke'] : null;
                                    $cellNum = !empty($copy['ma_o']) ? (int)$copy['ma_o'] : null;
                                    $locationText = ($shelfNum !== null && $cellNum !== null)
                                        ? sprintf('Kệ %02d · Ngăn %02d', $shelfNum, $cellNum)
                                        : (!empty($book['location']) ? $book['location'] : '—');

                                    // Nhãn trạng thái và màu chữ bình thường
                                    $statusColorClass = 'status-available';
                                    $statusLabel = 'Sẵn sàng phục vụ';
                                    $noteText = 'Đọc tại chỗ & Mượn về';

                                    if ($copyStatus === 'DangMuon') {
                                        $statusColorClass = 'status-borrowed';
                                        $statusLabel = 'Đang cho mượn';
                                        $noteText = !empty($copy['han_tra']) ? 'Hạn trả: ' . date('d/m/Y', strtotime((string)$copy['han_tra'])) : 'Đang trong hạn mượn';
                                    } elseif ($copyStatus === 'DangGiu' || !empty($copy['han_giu'])) {
                                        $statusColorClass = 'status-holding';
                                        $statusLabel = 'Đang giữ tại quầy';
                                        $noteText = !empty($copy['han_giu']) ? 'Hạn nhận: ' . date('H:i d/m/Y', strtotime((string)$copy['han_giu'])) : 'Chờ bạn đọc đến nhận';
                                    } elseif ($copyStatus === 'BaoQuan') {
                                        $statusColorClass = 'status-maintenance';
                                        $statusLabel = 'Đang bảo quản';
                                        $noteText = 'Tạm ngừng lưu hành';
                                    } elseif ($copyStatus === 'Mat') {
                                        $statusColorClass = 'status-lost';
                                        $statusLabel = 'Báo mất';
                                        $noteText = 'Đã lập biên bản';
                                    }
                                ?>
                                <tr class="copy-table-row<?= $isExtraRow ? ' copy-row-extra' : '' ?>"<?= $isExtraRow ? ' style="display: none;"' : '' ?>>
                                    <td class="copy-index"><?= $index + 1 ?></td>
                                    <td class="copy-barcode"><?= htmlspecialchars((string)($copy['id_cuon_sach'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($locationText, ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="copy-status-text <?= $statusColorClass ?>"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span>
                                    </td>
                                    <td class="copy-note-col"><?= htmlspecialchars($noteText, ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="copies-empty">Tài liệu hiện chưa có thông tin bản sách cụ thể trong kho.</p>
            <?php endif; ?>
        </section>
    </main>

    <!-- Tương tác mẫu của trang chi tiết -->
    <script src="/assets/js/book-detail.js?v=<?= file_exists(__DIR__ . '/../../../public/assets/js/book-detail.js') ? filemtime(__DIR__ . '/../../../public/assets/js/book-detail.js') : time() ?>" defer></script>
<?php require __DIR__ . '/../partials/footer.php'; ?>
</body>
</html>