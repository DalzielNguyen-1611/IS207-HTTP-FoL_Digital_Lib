<?php

declare(strict_types=1);

$isAuthenticated = \App\Core\Session::isAuthenticated();
$navRole = $isAuthenticated ? \App\Core\Session::getRoleCode() : null;
$isStaff = $navRole === 'ADMIN' || $navRole === 'LIBRARIAN';
$isLibrarianPage = $headerCurrentPath === '/librarian' || str_starts_with($headerCurrentPath, '/librarian/');
$informationLinks = [
    '/about' => 'Giới thiệu',
    '/rules' => 'Nội quy',
    '/feedback' => 'Góp ý',
    '/contact' => 'Liên hệ',
];
if ($navRole === 'ADMIN') {
    $informationLinks['/profile'] = 'Cá nhân';
}
?>
<!-- Nhận diện thư viện và điều hướng -->
<header class="header">
    <a class="brand" href="/">
        <img
            class="brand-logo"
            src="/assets/images/logo70.png"
            alt="Logo kỷ niệm 70 năm Khoa Văn học"
        >

        <span>
            <span class="brand-label">USSH · VNU-HANOI</span>
            <strong>Thư viện Khoa Văn học</strong>
        </span>
    </a>

    <nav id="primary-navigation" class="navigation" aria-label="Điều hướng chính">
        <a href="/"<?= $headerCurrentPath === '/' ? ' class="active" aria-current="page"' : '' ?>>Trang chủ</a>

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

        <?php if ($isStaff): ?>
            <details class="nav-dropdown nav-information<?= isset($informationLinks[$headerCurrentPath]) ? ' is-active' : '' ?>">
                <summary class="nav-dropdown-trigger">
                    <span>Thông tin</span>
                    <svg class="nav-dropdown-chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </summary>
                <div class="nav-dropdown-menu">
                    <?php foreach ($informationLinks as $href => $label): ?>
                        <a href="<?= $href ?>" class="nav-dropdown-item<?= $headerCurrentPath === $href ? ' active' : '' ?>"<?= $headerCurrentPath === $href ? ' aria-current="page"' : '' ?>>
                            <span class="nav-dropdown-title"><?= $label ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </details>
        <?php else: ?>
            <?php foreach ($informationLinks as $href => $label): ?>
                <a href="<?= $href ?>"<?= $headerCurrentPath === $href ? ' class="active" aria-current="page"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($isStaff): ?>
            <a href="/librarian"<?php if ($isLibrarianPage): ?> class="active" aria-current="<?= $headerCurrentPath === '/librarian' ? 'page' : 'location' ?>"<?php endif; ?>>Cán bộ</a>
            <?php if ($navRole === 'ADMIN'): ?>
                <a href="/admin/settings"<?php if (str_starts_with($headerCurrentPath, '/admin/')): ?> class="active" aria-current="<?= $headerCurrentPath === '/admin/settings' ? 'page' : 'location' ?>"<?php endif; ?>>Quản trị</a>
            <?php endif; ?>
        <?php elseif ($isAuthenticated): ?>
            <a href="/profile"<?= $headerCurrentPath === '/profile' ? ' class="active" aria-current="page"' : '' ?>>Cá nhân</a>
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
