<?php

declare(strict_types=1);

// Nạp Autoloader độc lập chuẩn PSR-4
require_once dirname(__DIR__) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

// Tải biến môi trường từ .env nếu tồn tại
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile) && is_readable($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $trimmed, 2);
        $key = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) {
            $_ENV[$key] = $value;
        }
        putenv("{$key}={$value}");
    }
}

// Tải cấu hình ứng dụng & kiểm tra cấu hình an toàn (FOL-06)
$appConfig = require dirname(__DIR__) . '/config/app.php';
$appEnv = strtolower((string)($appConfig['env'] ?? 'local'));
$appDebug = (bool)($appConfig['debug'] ?? false);
$appKey = (string)($appConfig['app_key'] ?? '');
ini_set('display_errors', ($appDebug && $appEnv !== 'production') ? '1' : '0');

if ($appEnv === 'production' && strlen($appKey) < 16) {
    error_log('Critical misconfiguration: APP_KEY is missing or too short in production.');
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo '500 Internal Server Error';
    exit;
}

// Khởi động Session bảo mật
\App\Core\Session::start();

// Thiết lập Security Headers tập trung (FOL-07)
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; form-action 'self' https://accounts.google.com; frame-ancestors 'self'; base-uri 'self'");

$isHttpsRequest = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
if ($isHttpsRequest) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

// Chuẩn hóa đường dẫn yêu cầu
$requestPath = parse_url(
    $_SERVER['REQUEST_URI'] ?? '/',
    PHP_URL_PATH
);

$path = '/' . trim(
    is_string($requestPath) ? $requestPath : '/',
    '/'
);

// Phục vụ tài nguyên tĩnh trong public/assets khi chạy PHP server
if (PHP_SAPI === 'cli-server') {
    $assetRoot = realpath(__DIR__ . '/assets');
    $assetPath = realpath(__DIR__ . rawurldecode($path));

    if (
        $assetRoot !== false
        && $assetPath !== false
        && str_starts_with(
            $assetPath,
            $assetRoot . DIRECTORY_SEPARATOR
        )
        && is_file($assetPath)
    ) {
        return false;
    }
}

// Phục vụ tài nguyên tải lên (ảnh thẻ sinh viên) qua endpoint được bảo vệ (FOL-01)
if ($path === '/student-card' || str_starts_with($path, '/uploads/')) {
    if (!\App\Core\Session::isAuthenticated() || \App\Core\Session::getUserId() === null) {
        http_response_code(401);
        header('Content-Type: text/plain; charset=UTF-8');
        echo '401 Unauthorized';
        exit;
    }

    $currentUserId = \App\Core\Session::getUserId();
    $currentUser = (new \App\Repositories\UserRepository())->findById($currentUserId);
    if ($currentUser === null || ($currentUser['trang_thai'] ?? '') === 'Khoa') {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        echo '403 Forbidden';
        exit;
    }

    $uploadRoot = realpath(dirname(__DIR__) . '/storage/uploads');
    if ($path === '/student-card') {
        $requestedFile = rawurldecode((string)($_GET['file'] ?? ''));
        $normalizedReq = str_replace('\\', '/', $requestedFile);
        if ($requestedFile === '' || str_contains($requestedFile, "\0") || str_contains($normalizedReq, '..') || str_contains($normalizedReq, '/')) {
            http_response_code(400);
            exit;
        }
        $subPath = 'student_cards/' . $requestedFile;
    } else {
        $subPath = rawurldecode(substr($path, strlen('/uploads/')));
    }

    $normalizedSub = str_replace('\\', '/', $subPath);
    if ($subPath === '' || str_contains($subPath, "\0") || str_contains($normalizedSub, '..')) {
        http_response_code(400);
        exit;
    }

    $targetFile = $uploadRoot !== false ? realpath($uploadRoot . DIRECTORY_SEPARATOR . $subPath) : false;
    if (
        $uploadRoot === false
        || $targetFile === false
        || !str_starts_with($targetFile, $uploadRoot . DIRECTORY_SEPARATOR)
        || !is_file($targetFile)
    ) {
        http_response_code(404);
        exit;
    }

    $roleCode = \App\Core\Session::getRoleCode();
    $isStaffAuthorized = ($roleCode === 'ADMIN')
        || (new \App\Services\AuthorizationService())->hasPermission($currentUserId, 'loan.confirm');

    if (!$isStaffAuthorized) {
        $ownedCard = !empty($currentUser['anh_the_sv']) ? basename((string)$currentUser['anh_the_sv']) : '';
        $isStudentCardDir = str_starts_with($normalizedSub, 'student_cards/');
        if (!$isStudentCardDir || $ownedCard === '' || basename($targetFile) !== $ownedCard) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo '403 Forbidden';
            exit;
        }
    }

    $mime = mime_content_type($targetFile) ?: '';
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($mime, $allowedMimes, true)) {
        http_response_code(403);
        exit;
    }

    header("Content-Type: {$mime}");
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($targetFile);
    exit;
}

// -----------------------------------------------------------------------------
// XỬ LÝ XÁC THỰC VÀ PHÂN QUYỀN RBAC TẠI BACKEND
// -----------------------------------------------------------------------------

// -----------------------------------------------------------------------------
// XỬ LÝ XÁC THỰC VÀ PHÂN QUYỀN RBAC TẠI BACKEND
// -----------------------------------------------------------------------------

// 1. Chống leo thang đặc quyền / giả mạo vai trò qua request (AUTH-10)
// Không chấp nhận bất kỳ thay đổi vai trò hoặc tài khoản tùy tiện từ client
if (isset($_GET['switch_role']) || isset($_POST['role']) || isset($_GET['role']) || isset($_POST['id_vai_tro'])) {
    // Quyền hạn luôn được xác định nghiêm ngặt từ CSDL và Session máy chủ
}

// 2. Xử lý Đăng xuất
if ($path === '/logout') {
    $authController = new \App\Controllers\AuthController();
    $authController->logout();
}

// 2.1. Khởi tạo luồng Google OAuth 2.0 (Redirect sang accounts.google.com)
if ($path === '/auth/google') {
    $authController = new \App\Controllers\AuthController();
    $authController->googleRedirect();
}

// 2.2. Tiếp nhận phản hồi xác thực từ Google (Google OAuth Callback)
if ($path === '/auth/google/callback') {
    $authController = new \App\Controllers\AuthController();
    $authController->googleCallback();
}

// 2.3. Điều hướng người dùng đã đăng nhập nếu truy cập trang /login hoặc /register (Guest Guard)
if (($path === '/login' || $path === '/register') && $_SERVER['REQUEST_METHOD'] === 'GET') {
    if (\App\Core\Session::isAuthenticated()) {
        $role = \App\Core\Session::getRoleCode();
        $redirectUrl = match ($role) {
            'ADMIN' => '/admin/settings',
            'LIBRARIAN' => '/librarian',
            default => '/profile',
        };
        header("Location: {$redirectUrl}");
        exit;
    }
}

// 3. Xử lý Đăng nhập POST thật (FOL-03 & FOL-04)
if ($path === '/login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = \App\Core\RateLimiter::getClientIp();
    $emailInput = strtolower(trim((string)($_POST['email'] ?? '')));
    $rateKey = "login:ip:{$ip}";
    $emailRateKey = $emailInput !== '' ? 'login:email:' . hash('sha256', $emailInput) : null;

    if (\App\Core\RateLimiter::tooManyAttempts($rateKey, 5)
        || ($emailRateKey !== null && \App\Core\RateLimiter::tooManyAttempts($emailRateKey, 5))
    ) {
        $wait = max(
            \App\Core\RateLimiter::availableIn($rateKey),
            $emailRateKey !== null ? \App\Core\RateLimiter::availableIn($emailRateKey) : 0
        );
        $email = urlencode((string)($_POST['email'] ?? ''));
        header("Location: /login?error=" . urlencode("Bạn đã thử đăng nhập quá nhiều lần. Vui lòng thử lại sau {$wait} giây.") . "&email={$email}");
        exit;
    }

    if (!\App\Core\Session::validateCsrfToken(isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null)) {
        $email = urlencode((string)($_POST['email'] ?? ''));
        header("Location: /login?error=" . urlencode("Mã bảo mật phiên làm việc (CSRF) không hợp lệ hoặc đã hết hạn.") . "&email={$email}");
        exit;
    }

    $authController = new \App\Controllers\AuthController();
    $result = $authController->login($_POST);
    if ($result['success']) {
        \App\Core\RateLimiter::clear($rateKey);
        if ($emailRateKey !== null) {
            \App\Core\RateLimiter::clear($emailRateKey);
        }
        header('Location: ' . $result['redirect']);
    } else {
        \App\Core\RateLimiter::hit($rateKey, 60);
        if ($emailRateKey !== null) {
            \App\Core\RateLimiter::hit($emailRateKey, 60);
        }
        $msg = $result['message'] ?? (!empty($result['errors']) ? reset($result['errors']) : 'Đăng nhập thất bại.');
        $email = urlencode((string)($_POST['email'] ?? ''));
        header("Location: /login?error=" . urlencode($msg) . "&email={$email}");
    }
    exit;
}

// -----------------------------------------------------------------------------
// MA TRẬN PHÂN QUYỀN ROUTE (RBAC ENFORCEMENT)
// Mặc định từ chối nếu không đủ quyền tại Backend (AUTH-01 đến AUTH-05)
// -----------------------------------------------------------------------------
$routeGuards = [
    // Trang dành riêng cho Sinh viên
    '/profile' => 'role:STUDENT',
    '/onboarding' => 'role:STUDENT',
    '/onboarding/submit' => 'role:STUDENT',
    '/api/reading-room/bookings' => 'role:STUDENT',
    '/api/reading-room/bookings/create' => 'role:STUDENT',
    '/api/reading-room/bookings/cancel' => 'role:STUDENT',
    '/api/books/reserve' => 'role:STUDENT',
    '/api/books/cancel-reservation' => 'role:STUDENT',
    '/api/loans/renew-request' => 'role:STUDENT',
    '/api/favorites/toggle' => 'role:STUDENT',

    // Trang nghiệp vụ Thủ thư
    '/librarian' => 'permission:loan.confirm',
    '/librarian/students' => 'permission:loan.confirm',
    '/librarian/students/approve' => 'permission:loan.confirm',
    '/librarian/students/reject' => 'permission:loan.confirm',
    '/librarian/books' => 'permission:book.inventory',
    '/librarian/books/detail' => 'permission:book.view',
    '/librarian/books/next-id' => 'permission:book.view',
    '/librarian/books/create' => 'permission:book.create',
    '/librarian/books/update' => 'permission:book.update',
    '/librarian/books/delete' => 'permission:book.delete',
    '/librarian/counter' => 'permission:loan.confirm',
    '/librarian/rooms' => 'permission:room.manage',
    '/librarian/reports' => 'permission:loan.confirm',
    '/api/librarian/counter/data' => 'permission:loan.confirm',
    '/api/librarian/counter/create-loan' => 'permission:loan.confirm',
    '/api/librarian/counter/create-from-hold' => 'permission:loan.confirm',
    '/api/librarian/counter/return-book' => 'permission:loan.confirm',
    '/api/librarian/counter/renew-approve' => 'permission:loan.confirm',
    '/api/librarian/counter/renew-reject' => 'permission:loan.confirm',
    '/api/librarian/counter/recall-loan' => 'permission:loan.confirm',
    '/api/librarian/counter/create-lecturer' => 'permission:loan.confirm',

    // Trang Quản trị viên
    '/admin/users' => 'permission:user.view',
    '/admin/audit' => 'permission:audit.view',
    '/admin/settings' => 'permission:setting.manage',
    '/api/admin/settings/update' => 'permission:setting.manage',
    '/api/admin/holidays/add' => 'permission:setting.manage',
    '/api/admin/holidays/delete' => 'permission:setting.manage',
];

if (isset($routeGuards[$path])) {
    $requiredGuard = $routeGuards[$path];

    // 1. Kiểm tra danh tính & trạng thái tài khoản thời gian thực (AUTH-01, AUTH-12)
    $authMiddleware = new \App\Middleware\AuthenticationMiddleware();
    if ($authMiddleware->handle()) {
        // 2. Kiểm tra phân quyền RBAC (vai trò hoặc mã quyền) (AUTH-02 đến AUTH-05)
        $rbacMiddleware = new \App\Middleware\AuthorizationMiddleware();
        $rbacMiddleware->handle($requiredGuard);
    }
}

// -----------------------------------------------------------------------------
// ĐIỀU PHỐI CONTROLLERS
// -----------------------------------------------------------------------------
if ($path === '/api/reading-room/bookings' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    (new \App\Controllers\RoomBookingController())->index();
    exit;
}

if ($path === '/api/feedback/submit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\FeedbackController())->submit();
    exit;
}

if ($path === '/api/reading-room/bookings/create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\RoomBookingController())->create();
    exit;
}

if ($path === '/api/reading-room/bookings/cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\RoomBookingController())->cancel();
    exit;
}

// -----------------------------------------------------------------------------
// ĐIỀU PHỐI API TUẦN HOÀN SÁCH: GIỮ SÁCH, MƯỢN TRẢ, GIA HẠN & CẤU HÌNH ADMIN
// -----------------------------------------------------------------------------
if ($path === '/api/books/reserve' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->reserveBook();
    exit;
}

if ($path === '/api/books/cancel-reservation' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->cancelReservation();
    exit;
}

if ($path === '/api/loans/renew-request' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->requestRenewal();
    exit;
}

if ($path === '/api/favorites/toggle' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->toggleFavorite();
    exit;
}

if ($path === '/api/librarian/counter/data' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    (new \App\Controllers\LoanController())->counterData();
    exit;
}

if ($path === '/api/librarian/counter/create-loan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->createDirectLoan();
    exit;
}

if ($path === '/api/librarian/counter/create-from-hold' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->createLoanFromHold();
    exit;
}

if ($path === '/api/librarian/counter/return-book' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->returnBook();
    exit;
}

if ($path === '/api/librarian/counter/renew-approve' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->approveRenewal();
    exit;
}

if ($path === '/api/librarian/counter/renew-reject' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->rejectRenewal();
    exit;
}

if ($path === '/api/librarian/counter/recall-loan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->recallLoan();
    exit;
}

if ($path === '/api/librarian/counter/create-lecturer' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->createLecturer();
    exit;
}

if ($path === '/api/admin/settings/update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->updateAdminSettings();
    exit;
}

if ($path === '/api/admin/holidays/add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->addHoliday();
    exit;
}

if ($path === '/api/admin/holidays/delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    (new \App\Controllers\LoanController())->deleteHoliday();
    exit;
}

if ($path === '/librarian' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->index();
    exit;
}

if ($path === '/librarian/books' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->books();
    exit;
}

if ($path === '/librarian/books/detail' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->getBookDetail();
    exit;
}

if ($path === '/librarian/books/next-id' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->getNextBookId();
    exit;
}

if ($path === '/librarian/books/create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->createBook();
    exit;
}

if ($path === '/librarian/books/update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->updateBook();
    exit;
}

if ($path === '/librarian/books/delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->deleteBook();
    exit;
}

if ($path === '/librarian/students' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->students();
    exit;
}

if ($path === '/librarian/students/approve' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->approveStudent();
    exit;
}

if ($path === '/librarian/students/reject' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $librarianController = new \App\Controllers\LibrarianController();
    $librarianController->rejectStudent();
    exit;
}

// -----------------------------------------------------------------------------
// ĐIỀU PHỐI ONBOARDING SINH VIÊN (ONBOARDING CONTROLLER)
// -----------------------------------------------------------------------------
if ($path === '/onboarding' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $onboardingController = new \App\Controllers\OnboardingController();
    $onboardingController->index();
    exit;
}

if ($path === '/onboarding/submit' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $onboardingController = new \App\Controllers\OnboardingController();
    $onboardingController->submit();
    exit;
}

// -----------------------------------------------------------------------------
// ĐIỀU PHỐI CONTROLLER TRA CỨU SÁCH (BOOK CONTROLLER)
// -----------------------------------------------------------------------------
if ($path === '/books' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $bookController = new \App\Controllers\BookController();
    $bookController->index();
    exit;
}

// -----------------------------------------------------------------------------
// ÁNH XẠ GIAO DIỆN VIEWS
// -----------------------------------------------------------------------------
$routes = [
    '/' => dirname(__DIR__) . '/resources/views/home/index.php',
    '/about' => dirname(__DIR__) . '/resources/views/about/index.php',
    '/rules' => dirname(__DIR__) . '/resources/views/rules/index.php',
    '/feedback' => dirname(__DIR__) . '/resources/views/feedback/index.php',
    '/books' => dirname(__DIR__) . '/resources/views/books/index.php',
    '/book-detail' => dirname(__DIR__) . '/resources/views/book-detail/index.php',
    '/collections' => dirname(__DIR__) . '/resources/views/collections/index.php',
    '/contact' => dirname(__DIR__) . '/resources/views/contact/index.php',
    '/login' => dirname(__DIR__) . '/resources/views/login/index.php',
    '/register' => dirname(__DIR__) . '/resources/views/register/index.php',
    '/reading-room' => dirname(__DIR__) . '/resources/views/reading-room/index.php',
    '/profile' => dirname(__DIR__) . '/resources/views/profile/index.php',
    '/onboarding' => dirname(__DIR__) . '/resources/views/onboarding/index.php',
    '/librarian' => dirname(__DIR__) . '/resources/views/librarian/index.php',
    '/librarian/students' => dirname(__DIR__) . '/resources/views/librarian-students/index.php',
    '/librarian/books' => dirname(__DIR__) . '/resources/views/librarian-books/index.php',
    '/librarian/counter' => dirname(__DIR__) . '/resources/views/librarian-counter/index.php',
    '/librarian/rooms' => dirname(__DIR__) . '/resources/views/librarian-rooms/index.php',
    '/librarian/reports' => dirname(__DIR__) . '/resources/views/librarian-reports/index.php',
    '/admin/users' => dirname(__DIR__) . '/resources/views/admin-users/index.php',
    '/admin/audit' => dirname(__DIR__) . '/resources/views/admin-audit/index.php',
    '/admin/settings' => dirname(__DIR__) . '/resources/views/admin-settings/index.php',
];

$view = $routes[$path] ?? null;

header('Content-Type: text/html; charset=UTF-8');

// Thông báo thân thiện khi route hoặc View không tồn tại
if ($view === null || !is_file($view)) {
    http_response_code(404);

    echo '<!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Không tìm thấy trang</title>
    </head>
    <body>
        <!-- Thông báo trang không tồn tại -->
        <h1>Không tìm thấy trang</h1>
        <p>Đường dẫn này chưa có trong thư viện.</p>
        <a href="/">Về trang chủ</a>
    </body>
    </html>';

    exit;
}

// Hiển thị View của trang được yêu cầu
require $view;