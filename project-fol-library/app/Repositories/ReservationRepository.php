<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\EmailNotificationService;
use App\Services\WorkdayService;
use DateTimeImmutable;
use DomainException;
use PDO;
use Throwable;

/**
 * Quản lý Yêu cầu Giữ sách (Book Reservation & Fair Allocation)
 * Tuân thủ quy tắc phân bổ công bằng:
 * 1. Cuốn sách trạng thái SanSang
 * 2. Ưu tiên số lần mượn ít nhất (so_lan_muon ASC)
 * 3. Mã cuốn đứng trước theo thứ tự tăng dần (id_cuon_sach ASC)
 * 4. Khóa dòng SELECT ... FOR UPDATE chống Race Condition
 * 5. Thời hạn tính theo ngày làm việc (bỏ qua T7, CN và ngày nghỉ lễ Việt Nam)
 */
class ReservationRepository
{
    private PDO $db;
    private SettingsRepository $settingsRepo;
    private WorkdayService $workdayService;
    private EmailNotificationService $emailService;

    public function __construct(
        ?PDO $db = null,
        ?SettingsRepository $settingsRepo = null,
        ?WorkdayService $workdayService = null,
        ?EmailNotificationService $emailService = null
    ) {
        $this->db = $db ?? Database::getConnection();
        $this->settingsRepo = $settingsRepo ?? new SettingsRepository($this->db);
        $this->workdayService = $workdayService ?? new WorkdayService($this->settingsRepo);
        $this->emailService = $emailService ?? new EmailNotificationService($this->db);
    }

    /**
     * Tạo yêu cầu giữ sách cho sinh viên
     */
    public function createReservation(int $userId, string $bookTitleId): array
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            // 1. Kiểm tra tài khoản người dùng
            $userStmt = $this->db->prepare(
                "SELECT tk.`id_tai_khoan`, tk.`email`, tk.`trang_thai`, tk.`id_vai_tro`,
                        hs.`ho_ten`, hs.`mssv`, hs.`trang_thai_hoc`, hs.`ngay_het_han_hoc`, hs.`ngay_nhap_hoc`
                 FROM `tai_khoan` tk
                 LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
                 WHERE tk.`id_tai_khoan` = :user_id"
            );
            $userStmt->execute([':user_id' => $userId]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                throw new DomainException('Tài khoản người dùng không tồn tại.');
            }
            if ($user['trang_thai'] !== 'HoatDong') {
                throw new DomainException('Tài khoản của bạn chưa được kích hoạt hoặc đang bị tạm khóa.');
            }

            // Kiểm tra trạng thái học tập của sinh viên (chỉ áp dụng cho vai trò STUDENT = 3)
            if ((int)$user['id_vai_tro'] === 3) {
                if ($user['trang_thai_hoc'] === 'HetHan') {
                    throw new DomainException('Tài khoản sinh viên đã hết thời hạn học tập (4 năm). Bạn không thể giữ sách mới.');
                }
                // Kiểm tra trực tiếp nếu đã quá hạn học nhưng procedure chưa chạy
                if (!empty($user['ngay_het_han_hoc']) && strtotime($user['ngay_het_han_hoc']) < time()) {
                    throw new DomainException('Thời hạn học tập của bạn đã kết thúc. Bạn không thể yêu cầu giữ sách.');
                }
                if (empty($user['ngay_het_han_hoc']) && !empty($user['ngay_nhap_hoc'])) {
                    $fourYearsLater = strtotime('+4 years', strtotime($user['ngay_nhap_hoc']));
                    if ($fourYearsLater < time()) {
                        throw new DomainException('Thời gian học tập tối đa (4 năm) của bạn đã kết thúc. Bạn không thể yêu cầu giữ sách.');
                    }
                }
            }

            // 2. Kiểm tra sách quá hạn
            $loanRepo = new LoanRepository($this->db);
            if ($loanRepo->hasOverdueLoans($userId)) {
                throw new DomainException('Bạn đang có sách mượn quá hạn chưa trả. Vui lòng trả sách và nộp phạt trước khi giữ sách mới.');
            }

            // 3. Kiểm tra số yêu cầu giữ sách đang hiệu lực
            $maxActiveHolds = (int)$this->settingsRepo->get('max_active_holds_per_user', 2);
            $holdCountStmt = $this->db->prepare(
                "SELECT COUNT(*) FROM `yeu_cau_giu_sach` 
                 WHERE `id_nguoi_dung` = :user_id AND `trang_thai` = 'ChoNhan'"
            );
            $holdCountStmt->execute([':user_id' => $userId]);
            $currentHolds = (int)$holdCountStmt->fetchColumn();

            if ($currentHolds >= $maxActiveHolds) {
                throw new DomainException("Bạn đã đạt giới hạn tối đa {$maxActiveHolds} yêu cầu giữ sách cùng lúc.");
            }

            // 4. Kiểm tra tổng số cuốn đang mượn + đang giữ không vượt quá giới hạn mượn
            $maxLoans = (int)$this->settingsRepo->get('max_concurrent_loans', 3);
            $activeLoans = $loanRepo->getActiveLoansCount($userId);
            if (($activeLoans + $currentHolds) >= $maxLoans) {
                throw new DomainException("Tổng số sách đang mượn và đang giữ của bạn ({$activeLoans} mượn + {$currentHolds} giữ) đã đạt giới hạn {$maxLoans} cuốn.");
            }

            // 5. Kiểm tra giới hạn mượn trong 1 tháng (30 ngày)
            $monthlyLimit = (int)$this->settingsRepo->get('max_loans_per_month', 3);
            if ($monthlyLimit > 0) {
                $monthStmt = $this->db->prepare(
                    "SELECT COUNT(*) FROM `phieu_muon` 
                     WHERE `id_nguoi_dung` = :user_id 
                       AND `ngay_dang_ky` >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
                );
                $monthStmt->execute([':user_id' => $userId]);
                $loansThisMonth = (int)$monthStmt->fetchColumn();
                if (($loansThisMonth + $currentHolds) >= $monthlyLimit) {
                    throw new DomainException("Bạn đã đạt giới hạn mượn/giữ tối đa {$monthlyLimit} lượt trong 30 ngày qua.");
                }
            }

            // 6. Kiểm tra xem người dùng đã có yêu cầu giữ cuốn nào của đầu sách này chưa
            $dupStmt = $this->db->prepare(
                "SELECT COUNT(*) FROM `yeu_cau_giu_sach` 
                 WHERE `id_nguoi_dung` = :user_id 
                   AND `id_dau_sach` = :book_id 
                   AND `trang_thai` = 'ChoNhan'"
            );
            $dupStmt->execute([':user_id' => $userId, ':book_id' => $bookTitleId]);
            if (((int)$dupStmt->fetchColumn()) > 0) {
                throw new DomainException('Bạn đã có một yêu cầu giữ đang hiệu lực cho đầu sách này.');
            }

            // 7. Thuật toán phân bổ tự động cuốn sách vật lý:
            // - Trạng thái: 'SanSang'
            // - Đã qua thời gian chờ 30 phút sau khi trả (hoặc người đang giữ chính là người vừa trả)
            // - Ưu tiên so_lan_muon ASC
            // - Tiếp theo ưu tiên id_cuon_sach ASC
            // - Khóa dòng bằng FOR UPDATE
            $delayMinutes = (int)$this->settingsRepo->get('returned_book_notice_delay_minutes', 30);

            $selectCopySql = "SELECT cs.`id_cuon_sach`, cs.`id_dau_sach`, cs.`trang_thai`, cs.`so_lan_muon`, cs.`ngay_tra_gan_nhat`, cs.`nguoi_tra_gan_nhat_id`
                              FROM `cuon_sach` cs
                              WHERE cs.`id_dau_sach` = :book_id 
                                AND cs.`trang_thai` = 'SanSang'
                                AND NOT EXISTS (
                                    SELECT 1 FROM `yeu_cau_giu_sach` yc 
                                    WHERE yc.`id_cuon_sach` = cs.`id_cuon_sach` 
                                      AND yc.`trang_thai` = 'ChoNhan'
                                )
                                AND (
                                    cs.`ngay_tra_gan_nhat` IS NULL 
                                    OR cs.`ngay_tra_gan_nhat` <= DATE_SUB(NOW(), INTERVAL :delay MINUTE)
                                    OR cs.`nguoi_tra_gan_nhat_id` = :user_id
                                )
                              ORDER BY cs.`so_lan_muon` ASC, cs.`id_cuon_sach` ASC
                              LIMIT 1 
                              FOR UPDATE";

            $copyStmt = $this->db->prepare($selectCopySql);
            $copyStmt->bindValue(':book_id', $bookTitleId, PDO::PARAM_STR);
            $copyStmt->bindValue(':delay', $delayMinutes, PDO::PARAM_INT);
            $copyStmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $copyStmt->execute();
            $allocatedCopy = $copyStmt->fetch(PDO::FETCH_ASSOC);

            if (!$allocatedCopy) {
                // Kiểm tra xem có cuốn nào đang trong thời gian chờ 30 phút của độc giả khác không
                $lockedStmt = $this->db->prepare(
                    "SELECT COUNT(*) FROM `cuon_sach` 
                     WHERE `id_dau_sach` = :book_id 
                       AND `trang_thai` = 'SanSang' 
                       AND `ngay_tra_gan_nhat` > DATE_SUB(NOW(), INTERVAL :delay MINUTE)"
                );
                $lockedStmt->execute([':book_id' => $bookTitleId, ':delay' => $delayMinutes]);
                $lockedCount = (int)$lockedStmt->fetchColumn();

                if ($lockedCount > 0) {
                    throw new DomainException('Hiện không có cuốn sách sẵn sàng. Một số bản đang trong thời gian ưu tiên độc quyền cho người vừa trả (30 phút). Vui lòng thử lại sau.');
                }

                throw new DomainException('Rất tiếc, hiện tại không còn cuốn sách vật lý nào sẵn sàng cho mượn.');
            }

            $copyId = $allocatedCopy['id_cuon_sach'];

            // 8. Tính thời hạn giữ sách theo ngày làm việc
            $holdDurationWorkdays = (int)$this->settingsRepo->get('hold_duration_workdays', 3);
            $now = new DateTimeImmutable();
            $expiresAt = $this->workdayService->addWorkdays($now, $holdDurationWorkdays);
            $expiresAtStr = $expiresAt->format('Y-m-d H:i:s');

            // 9. Cập nhật trạng thái cuốn sách thành 'DangGiu'
            $updateCopyStmt = $this->db->prepare(
                "UPDATE `cuon_sach` SET `trang_thai` = 'DangGiu' WHERE `id_cuon_sach` = :copy_id"
            );
            $updateCopyStmt->execute([':copy_id' => $copyId]);

            // 10. Tạo bản ghi yêu cầu giữ sách
            $insertHoldStmt = $this->db->prepare(
                "INSERT INTO `yeu_cau_giu_sach` 
                 (`id_nguoi_dung`, `id_dau_sach`, `id_cuon_sach`, `trang_thai`, `thoi_gian_tao`, `thoi_gian_het_han`)
                 VALUES (:user_id, :book_id, :copy_id, 'ChoNhan', NOW(), :expires_at)"
            );
            $insertHoldStmt->execute([
                ':user_id' => $userId,
                ':book_id' => $bookTitleId,
                ':copy_id' => $copyId,
                ':expires_at' => $expiresAtStr,
            ]);
            $holdId = (int)$this->db->lastInsertId();

            // 11. Gửi thông báo trong hệ thống và đưa email vào outbox queue
            $bookStmt = $this->db->prepare("SELECT `tieu_de` FROM `dau_sach` WHERE `id_dau_sach` = :id");
            $bookStmt->execute([':id' => $bookTitleId]);
            $bookTitle = $bookStmt->fetchColumn() ?: $bookTitleId;

            $noticeMsg = "Yêu cầu giữ cuốn sách '{$bookTitle}' (Mã cuốn: {$copyId}) đã được xác nhận. Hạn nhận sách tại quầy thư viện: " . $expiresAt->format('H:i d/m/Y') . " (trong vòng {$holdDurationWorkdays} ngày làm việc).";
            $this->emailService->createNotification($userId, 'Xác nhận giữ sách thành công', $noticeMsg, 'GiuSach', '/profile#holds');

            if (!empty($user['email'])) {
                $emailBody = "<h3>Xác nhận yêu cầu giữ sách</h3>
                              <p>Chào <strong>" . htmlspecialchars($user['ho_ten'] ?? 'Bạn') . "</strong>,</p>
                              <p>Thư viện đã phân bổ thành công cuốn sách cho bạn:</p>
                              <ul>
                                <li><strong>Tác phẩm:</strong> " . htmlspecialchars($bookTitle) . "</li>
                                <li><strong>Mã cuốn sách:</strong> {$copyId}</li>
                                <li><strong>Hạn chót nhận sách:</strong> " . $expiresAt->format('H:i:s d/m/Y') . " ({$holdDurationWorkdays} ngày làm việc)</li>
                              </ul>
                              <p>Vui lòng xuất trình thẻ sinh viên tại Quầy mượn trả Thư viện Khoa Văn học trước thời hạn trên.</p>";
                $this->emailService->enqueueEmail(
                    $user['email'],
                    $user['ho_ten'] ?? 'Sinh viên',
                    "Xác nhận giữ sách: {$bookTitle}",
                    $emailBody,
                    'XacNhanGiuSach',
                    $holdId
                );
            }

            if ($ownsTx) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'reservation_id' => $holdId,
                'copy_id' => $copyId,
                'book_id' => $bookTitleId,
                'book_title' => $bookTitle,
                'expires_at' => $expiresAtStr,
                'workdays' => $holdDurationWorkdays,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Hủy yêu cầu giữ sách (Sinh viên tự hủy hoặc cán bộ hủy)
     */
    public function cancelReservation(int $reservationId, int $userId, string $reason = 'Sinh viên tự hủy'): array
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT * FROM `yeu_cau_giu_sach` WHERE `id` = :id FOR UPDATE"
            );
            $stmt->execute([':id' => $reservationId]);
            $hold = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$hold) {
                throw new DomainException('Không tìm thấy yêu cầu giữ sách.');
            }
            if ($hold['trang_thai'] !== 'ChoNhan') {
                throw new DomainException("Yêu cầu này không ở trạng thái Chờ nhận (Trạng thái hiện tại: {$hold['trang_thai']}).");
            }

            // Kiểm tra quyền: Người tạo hoặc Cán bộ thư viện/Admin
            if ((int)$hold['id_nguoi_dung'] !== $userId) {
                // Kiểm tra vai trò của người gọi
                $userRole = (int)($this->db->query("SELECT `id_vai_tro` FROM `tai_khoan` WHERE `id_tai_khoan` = {$userId}")->fetchColumn() ?: 0);
                if (!in_array($userRole, [1, 2], true)) {
                    throw new DomainException('Bạn không có quyền hủy yêu cầu giữ sách của độc giả khác.');
                }
            }

            // 1. Cập nhật yêu cầu sang 'DaHuy'
            $updateHold = $this->db->prepare(
                "UPDATE `yeu_cau_giu_sach` 
                 SET `trang_thai` = 'DaHuy', `thoi_gian_huy` = NOW(), `ly_do_huy` = :reason, `id_nguoi_huy` = :canceler 
                 WHERE `id` = :id"
            );
            $updateHold->execute([
                ':reason' => $reason,
                ':canceler' => $userId,
                ':id' => $reservationId,
            ]);

            // 2. Trả trạng thái cuốn sách về 'SanSang'
            $updateCopy = $this->db->prepare(
                "UPDATE `cuon_sach` SET `trang_thai` = 'SanSang' WHERE `id_cuon_sach` = :copy_id"
            );
            $updateCopy->execute([':copy_id' => $hold['id_cuon_sach']]);

            // 3. Thông báo cho người dùng
            $this->emailService->createNotification(
                (int)$hold['id_nguoi_dung'],
                'Yêu cầu giữ sách đã được hủy',
                "Yêu cầu giữ sách cuốn {$hold['id_cuon_sach']} đã được hủy. Lý do: {$reason}",
                'GiuSach'
            );

            if ($ownsTx) {
                $this->db->commit();
            }

            return ['success' => true, 'reservation_id' => $reservationId, 'copy_id' => $hold['id_cuon_sach']];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tự động quét và giải phóng các yêu cầu giữ sách đã hết hạn
     */
    public function expireOverdueReservations(): int
    {
        $stmt = $this->db->prepare(
            "SELECT `id`, `id_nguoi_dung`, `id_cuon_sach`, `id_dau_sach`, `thoi_gian_het_han`
             FROM `yeu_cau_giu_sach`
             WHERE `trang_thai` = 'ChoNhan' AND `thoi_gian_het_han` < NOW()"
        );
        $stmt->execute();
        $expiredHolds = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $count = 0;

        foreach ($expiredHolds as $hold) {
            $ownsTx = !$this->db->inTransaction();
            if ($ownsTx) {
                $this->db->beginTransaction();
            }

            try {
                // 1. Cập nhật yêu cầu sang 'HetHan'
                $this->db->prepare(
                    "UPDATE `yeu_cau_giu_sach` 
                     SET `trang_thai` = 'HetHan', `ly_do_huy` = 'Hết thời gian giữ sách quy định (quá hạn nhận)'
                     WHERE `id` = :id AND `trang_thai` = 'ChoNhan'"
                )->execute([':id' => $hold['id']]);

                // 2. Trả cuốn sách về SanSang
                $this->db->prepare(
                    "UPDATE `cuon_sach` SET `trang_thai` = 'SanSang' WHERE `id_cuon_sach` = :copy_id"
                )->execute([':copy_id' => $hold['id_cuon_sach']]);

                // 3. Thông báo cho sinh viên
                $this->emailService->createNotification(
                    (int)$hold['id_nguoi_dung'],
                    'Yêu cầu giữ sách đã hết hạn',
                    "Yêu cầu giữ cuốn sách {$hold['id_cuon_sach']} đã hết hạn do bạn không đến nhận đúng thời gian quy định.",
                    'GiuSach'
                );

                if ($ownsTx) {
                    $this->db->commit();
                }
                $count++;
            } catch (Throwable $e) {
                if ($ownsTx && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                error_log("[ReservationRepository] Lỗi expire hold {$hold['id']}: " . $e->getMessage());
            }
        }

        return $count;
    }

    /**
     * Lấy danh sách yêu cầu giữ sách của sinh viên (hiển thị trên trang cá nhân /profile)
     */
    public function getActiveHoldsByUser(int $userId): array
    {
        $sql = "SELECT 
                    ycu.`id` AS `reservation_id`,
                    ycu.`id_dau_sach`,
                    ds.`tieu_de` AS `title`,
                    GROUP_CONCAT(DISTINCT tg.`ten_tac_gia` SEPARATOR ', ') AS `author`,
                    ycu.`id_cuon_sach`,
                    ycu.`trang_thai`,
                    ycu.`thoi_gian_tao`,
                    ycu.`thoi_gian_het_han`,
                    CASE 
                        WHEN ycu.`trang_thai` = 'ChoNhan' AND ycu.`thoi_gian_het_han` > NOW() 
                        THEN TIMESTAMPDIFF(MINUTE, NOW(), ycu.`thoi_gian_het_han`)
                        ELSE 0 
                    END AS `remaining_minutes`
                FROM `yeu_cau_giu_sach` ycu
                INNER JOIN `dau_sach` ds ON ycu.`id_dau_sach` = ds.`id_dau_sach`
                LEFT JOIN `tac_gia_sach` tgs ON ds.`id_dau_sach` = tgs.`id_dau_sach`
                LEFT JOIN `tac_gia` tg ON tgs.`id_tac_gia` = tg.`id`
                WHERE ycu.`id_nguoi_dung` = :user_id
                GROUP BY ycu.`id`, ds.`id_dau_sach`, ds.`tieu_de`, ycu.`id_cuon_sach`, ycu.`trang_thai`, ycu.`thoi_gian_tao`, ycu.`thoi_gian_het_han`
                ORDER BY ycu.`thoi_gian_tao` DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Tra cứu yêu cầu giữ sách cho Quầy mượn trả (/librarian/counter) theo MSSV hoặc tất cả
     */
    public function getHoldsForCounter(?string $mssv = null): array
    {
        $params = [];
        $whereSql = "WHERE ycu.`trang_thai` = 'ChoNhan' AND ycu.`thoi_gian_het_han` > NOW()";

        if (!empty($mssv)) {
            $whereSql .= " AND (hs.`mssv` = :mssv OR tk.`email` LIKE :mssv_like)";
            $params[':mssv'] = trim($mssv);
            $params[':mssv_like'] = '%' . trim($mssv) . '%';
        }

        $sql = "SELECT 
                    ycu.`id` AS `reservation_id`,
                    ycu.`id_nguoi_dung`,
                    COALESCE(hs.`mssv`, CONCAT('ND', tk.`id_tai_khoan`)) AS `student_code`,
                    COALESCE(hs.`ho_ten`, tk.`email`) AS `student_name`,
                    ds.`tieu_de` AS `book_title`,
                    ycu.`id_cuon_sach` AS `book_copy`,
                    ycu.`id_dau_sach`,
                    ycu.`thoi_gian_tao`,
                    ycu.`thoi_gian_het_han`,
                    TIMESTAMPDIFF(HOUR, NOW(), ycu.`thoi_gian_het_han`) AS `remaining_hours`
                FROM `yeu_cau_giu_sach` ycu
                INNER JOIN `tai_khoan` tk ON ycu.`id_nguoi_dung` = tk.`id_tai_khoan`
                LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
                INNER JOIN `dau_sach` ds ON ycu.`id_dau_sach` = ds.`id_dau_sach`
                {$whereSql}
                ORDER BY ycu.`thoi_gian_het_han` ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

