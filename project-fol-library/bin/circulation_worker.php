<?php

declare(strict_types=1);

/**
 * Worker chạy định kỳ (CLI Cron / Task Scheduler):
 * 1. Quét và giải phóng các yêu cầu giữ sách quá hạn nhận (HetHan)
 * 2. Quét các cuốn sách đã hoàn tất 30 phút chờ độc quyền sau khi trả và gửi thông báo cho danh sách Yêu thích
 * 3. Chạy thủ tục Stored Procedure sp_cap_nhat_sinh_vien_het_han để chuyển trạng thái sinh viên quá 4 năm
 * 4. Xử lý hàng đợi gửi email tự động (Outbox Pattern)
 *
 * Cách chạy thủ công:
 * php bin/circulation_worker.php
 */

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

require_once __DIR__ . '/../app/Core/Database.php';
require_once __DIR__ . '/../app/Repositories/SettingsRepository.php';
require_once __DIR__ . '/../app/Services/WorkdayService.php';
require_once __DIR__ . '/../app/Services/EmailNotificationService.php';
require_once __DIR__ . '/../app/Repositories/ReservationRepository.php';
require_once __DIR__ . '/../app/Repositories/LoanRepository.php';

use App\Core\Database;
use App\Repositories\LoanRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\SettingsRepository;
use App\Services\EmailNotificationService;

$db = Database::getConnection();
$settingsRepo = new SettingsRepository($db);
$emailService = new EmailNotificationService($db);
$reservationRepo = new ReservationRepository($db, $settingsRepo, null, $emailService);
$loanRepo = new LoanRepository($db, $settingsRepo, null, $emailService);

echo "[" . date('Y-m-d H:i:s') . "] Bắt đầu phiên quét tuần hoàn thư viện..." . PHP_EOL;

// 1. Quét yêu cầu giữ sách quá hạn
try {
    $expiredHolds = $reservationRepo->expireOverdueReservations();
    echo " - Yêu cầu giữ sách quá hạn đã giải phóng: {$expiredHolds}" . PHP_EOL;
} catch (Throwable $e) {
    echo " - [Lỗi] Quét giữ sách quá hạn: " . $e->getMessage() . PHP_EOL;
}

// 2. Quét sách đã qua 30 phút chờ sau khi trả để thông báo cho độc giả yêu thích
try {
    $delayMinutes = (int)$settingsRepo->get('returned_book_notice_delay_minutes', 30);
    $stmt = $db->prepare(
        "SELECT DISTINCT `id_dau_sach` 
         FROM `cuon_sach` 
         WHERE `trang_thai` = 'SanSang' 
           AND `ngay_tra_gan_nhat` IS NOT NULL 
           AND `ngay_tra_gan_nhat` <= DATE_SUB(NOW(), INTERVAL :delay MINUTE)"
    );
    $stmt->bindValue(':delay', $delayMinutes, PDO::PARAM_INT);
    $stmt->execute();
    $releasedTitles = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

    $notifiedCount = 0;
    foreach ($releasedTitles as $titleId) {
        $notifiedCount += $loanRepo->notifyFavoriteUsers((string)$titleId);
        // Xóa cờ ngay_tra_gan_nhat để không bắn thông báo lặp lại
        $clearStmt = $db->prepare(
            "UPDATE `cuon_sach` 
             SET `ngay_tra_gan_nhat` = NULL, `nguoi_tra_gan_nhat_id` = NULL 
             WHERE `id_dau_sach` = :book_id 
               AND `trang_thai` = 'SanSang' 
               AND `ngay_tra_gan_nhat` <= DATE_SUB(NOW(), INTERVAL :delay MINUTE)"
        );
        $clearStmt->bindValue(':book_id', $titleId, PDO::PARAM_STR);
        $clearStmt->bindValue(':delay', $delayMinutes, PDO::PARAM_INT);
        $clearStmt->execute();
    }
    echo " - Thông báo danh sách yêu thích đã gửi: {$notifiedCount} (cho " . count($releasedTitles) . " đầu sách)" . PHP_EOL;
} catch (Throwable $e) {
    echo " - [Lỗi] Quét thông báo yêu thích: " . $e->getMessage() . PHP_EOL;
}

// 3. Tự động chuyển trạng thái sinh viên quá hạn học tập (4 năm)
try {
    $db->exec("CALL sp_cap_nhat_sinh_vien_het_han()");
    echo " - Stored Procedure cập nhật sinh viên hết hạn học: Đã thực thi thành công." . PHP_EOL;
} catch (Throwable $e) {
    echo " - [Lỗi] Gọi sp_cap_nhat_sinh_vien_het_han: " . $e->getMessage() . PHP_EOL;
}

try {
    $reminders = Database::transactionWithRetry(fn() => $loanRepo->queueDueReminders());
    echo " - Thư nhắc trả sách đã xếp hàng: {$reminders}" . PHP_EOL;
} catch (Throwable $e) {
    echo " - [Lỗi] Nhắc trả sách: " . $e->getMessage() . PHP_EOL;
}

// 4. Xử lý hàng đợi email tự động
try {
    $queueResult = $emailService->processQueue(30);
    echo " - Hàng đợi Email: Quét {$queueResult['total_scanned']}, Gửi thành công: {$queueResult['processed']}, Thất bại/Chờ retry: {$queueResult['failed']}" . PHP_EOL;
} catch (Throwable $e) {
    echo " - [Lỗi] Xử lý hàng đợi email: " . $e->getMessage() . PHP_EOL;
}

echo "[" . date('Y-m-d H:i:s') . "] Hoàn tất phiên làm việc của Circulation Worker." . PHP_EOL;

