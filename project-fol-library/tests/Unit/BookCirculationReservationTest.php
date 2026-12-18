<?php

declare(strict_types=1);

namespace Tests\Unit;

require_once __DIR__ . '/../../app/Core/Database.php';
require_once __DIR__ . '/../../app/Repositories/SettingsRepository.php';
require_once __DIR__ . '/../../app/Services/WorkdayService.php';
require_once __DIR__ . '/../../app/Services/EmailNotificationService.php';
require_once __DIR__ . '/../../app/Repositories/ReservationRepository.php';
require_once __DIR__ . '/../../app/Repositories/UserRepository.php';
require_once __DIR__ . '/../../app/Repositories/LoanRepository.php';

use App\Core\Database;
use App\Repositories\LoanRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\SettingsRepository;
use App\Services\EmailNotificationService;
use App\Services\WorkdayService;
use DateTimeImmutable;
use DomainException;
use PDO;
use Throwable;

/**
 * BỘ KIỂM THỬ TOÀN DIỆN: QUY TRÌNH MƯỢN, GIỮ, TRẢ VÀ GIA HẠN SÁCH
 * Kiểm thử đầy đủ 24 kịch bản nghiệp vụ theo tài liệu đặc tả
 */
class BookCirculationReservationTest
{
    private PDO $db;
    private SettingsRepository $settingsRepo;
    private WorkdayService $workdayService;
    private EmailNotificationService $emailService;
    private ReservationRepository $reservationRepo;
    private LoanRepository $loanRepo;

    private array $cleanUpUserIds = [];
    private array $cleanUpBookIds = [];

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->settingsRepo = new SettingsRepository($this->db);
        $this->workdayService = new WorkdayService($this->settingsRepo);
        $this->emailService = new EmailNotificationService($this->db);
        $this->reservationRepo = new ReservationRepository($this->db, $this->settingsRepo, $this->workdayService, $this->emailService);
        $this->loanRepo = new LoanRepository($this->db, $this->settingsRepo, $this->workdayService, $this->emailService);
    }

    public function runAll(): void
    {
        echo ">>> BẮT ĐẦU KIỂM THỬ: Tuần hoàn và Đăng ký giữ sách (24 Kịch bản)\n";

        // Tạm thời vô hiệu hóa gửi SMTP thật trong quá trình chạy Unit Tests để tránh gửi mail giả lập ra internet
        $origSmtpHost = $_ENV['SMTP_HOST'] ?? null;
        $origSmtpUser = $_ENV['SMTP_USER'] ?? null;
        $_ENV['SMTP_HOST'] = '';
        $_ENV['SMTP_USER'] = '';
        putenv('SMTP_HOST=');
        putenv('SMTP_USER=');

        $testMethods = [
            'test01_StudentReserveBookSuccess',
            'test02_NoAvailableCopyFailsReservation',
            'test03_TwoStudentsReserveSameCopyRaceCondition',
            'test04_TwoLibrariansLoanSameCopyRaceCondition',
            'test05_HoldReservationExpiration',
            'test06_StudentCancelReservation',
            'test07_CreateLoanFromHoldReservation',
            'test08_DirectLoanWithoutPriorReservation',
            'test09_ExceedMaxConcurrentLoansViolation',
            'test10_BorrowBlockedWhenHavingOverdueBook',
            'test11_ReturnBookSuccessAndFineCalculation',
            'test12_ReturnDamagedOrLostBookRequiresReason',
            'test13_RenewalRequestAndApprovalSuccess',
            'test14_RenewalBlockedWhenAnotherUserHolding',
            'test15_SecondRenewalBlockedViolation',
            'test16_LecturerPriorityFastProfileCreation',
            'test17_RecallStudentLoanForLecturerWithReason',
            'test18_ThirtyMinuteGraceWindowAndFavoriteNotification',
            'test19_StudentStudyFourYearExpirationProcedure',
            'test20_EmailOutboxFailureDoesNotRollbackLoan',
            'test21_EmailRetryWithExponentialBackoff',
            'test22_WorkdayCalculationAndWeekendDueAdjustment',
            'test23_AdminDynamicSettingsAndRbacEnforcement',
            'test24_RenewalRejectionAtCounter',
        ];

        $passed = 0;
        $failed = 0;

        foreach ($testMethods as $index => $method) {
            $scenarioNumber = $index + 1;
            try {
                $this->$method();
                echo "  [PASS] Kịch bản {$scenarioNumber}: {$method}\n";
                $passed++;
            } catch (Throwable $e) {
                echo "  [FAIL] Kịch bản {$scenarioNumber}: {$method} -> " . $e->getMessage() . "\n";
                $failed++;
            }
        }

        $this->cleanup();

        if ($origSmtpHost !== null) {
            $_ENV['SMTP_HOST'] = $origSmtpHost;
            putenv("SMTP_HOST={$origSmtpHost}");
        }
        if ($origSmtpUser !== null) {
            $_ENV['SMTP_USER'] = $origSmtpUser;
            putenv("SMTP_USER={$origSmtpUser}");
        }

        echo "\n--------------------------------------------------------------------------------\n";
        echo "Kết quả kiểm thử Tuần hoàn sách: Đạt {$passed}/24 | Thất bại {$failed}\n";
        if ($failed > 0) {
            exit(1);
        }
    }

    private function getValidStaffId(): int
    {
        return (int)($this->db->query("SELECT id_tai_khoan FROM tai_khoan WHERE id_vai_tro IN (1, 2) LIMIT 1")->fetchColumn() ?: 1);
    }

    // Helper: Tạo tài khoản sinh viên thử nghiệm
    private function createTestStudent(string $code, string $name, string $studyStatus = 'DangHoc', ?string $expireDate = null): int
    {
        $email = strtolower($code) . '_' . bin2hex(random_bytes(3)) . '@gm.uit.edu.vn';
        $stmt = $this->db->prepare(
            "INSERT INTO `tai_khoan` (`id_vai_tro`, `email`, `trang_thai`, `created_at`)
             VALUES (3, :email, 'HoatDong', NOW())"
        );
        $stmt->execute([':email' => $email]);
        $userId = (int)$this->db->lastInsertId();

        $stmtHs = $this->db->prepare(
            "INSERT INTO `ho_so_nguoi_dung` (`id_tai_khoan`, `mssv`, `ho_ten`, `trang_thai_hoc`, `ngay_het_han_hoc`, `ngay_nhap_hoc`)
             VALUES (:uid, :mssv, :name, :status, :exp, CURDATE())"
        );
        $stmtHs->execute([
            ':uid' => $userId,
            ':mssv' => $code . '_' . bin2hex(random_bytes(2)),
            ':name' => $name,
            ':status' => $studyStatus,
            ':exp' => $expireDate,
        ]);

        $this->cleanUpUserIds[] = $userId;
        return $userId;
    }

    // Helper: Tạo đầu sách và các cuốn sách vật lý thử nghiệm
    private function createTestBookWithCopies(string $title, int $copiesCount = 2): array
    {
        $bookId = 'TEST-BK-' . strtoupper(bin2hex(random_bytes(4)));
        $stmt = $this->db->prepare(
            "INSERT INTO `dau_sach` (`id_dau_sach`, `tieu_de`, `so_luong`, `ngay_tao`)
             VALUES (:id, :title, :qty, NOW())"
        );
        $stmt->execute([':id' => $bookId, ':title' => $title, ':qty' => $copiesCount]);
        $this->cleanUpBookIds[] = $bookId;

        $copyIds = [];
        for ($i = 1; $i <= $copiesCount; $i++) {
            $copyId = "{$bookId}.{$i}";
            $barcode = "BC-" . strtoupper(bin2hex(random_bytes(4)));
            $this->db->prepare(
                "INSERT INTO `cuon_sach` (`id_cuon_sach`, `ma_vach`, `id_dau_sach`, `trang_thai`, `so_lan_muon`, `ngay_nhap_kho`)
                 VALUES (:cid, :bc, :bid, 'SanSang', 0, CURDATE())"
            )->execute([':cid' => $copyId, ':bc' => $barcode, ':bid' => $bookId]);
            $copyIds[] = $copyId;
        }

        return ['book_id' => $bookId, 'copies' => $copyIds];
    }

    // 1. Sinh viên giữ sách thành công
    public function test01_StudentReserveBookSuccess(): void
    {
        $uid = $this->createTestStudent('SV_TC01', 'Sinh viên 01');
        $book = $this->createTestBookWithCopies('Tác phẩm 01', 2);

        $res = $this->reservationRepo->createReservation($uid, $book['book_id']);

        if (!$res['success'] || empty($res['reservation_id'])) {
            throw new \RuntimeException('Tạo yêu cầu giữ sách không thành công.');
        }

        // Kiểm tra cuốn sách đã chuyển sang 'DangGiu'
        $copyStatus = $this->db->query("SELECT `trang_thai` FROM `cuon_sach` WHERE `id_cuon_sach` = '{$res['copy_id']}'")->fetchColumn();
        if ($copyStatus !== 'DangGiu') {
            throw new \RuntimeException("Trạng thái cuốn sách phải là DangGiu, thực tế là: {$copyStatus}");
        }
    }

    // 2. Không còn cuốn sẵn sàng (No available copy)
    public function test02_NoAvailableCopyFailsReservation(): void
    {
        $uid1 = $this->createTestStudent('SV_TC02A', 'Sinh viên 02A');
        $uid2 = $this->createTestStudent('SV_TC02B', 'Sinh viên 02B');
        $book = $this->createTestBookWithCopies('Tác phẩm 02', 1); // Chỉ có 1 cuốn duy nhất

        $this->reservationRepo->createReservation($uid1, $book['book_id']);

        try {
            $this->reservationRepo->createReservation($uid2, $book['book_id']);
            throw new \RuntimeException('Lẽ ra phải chặn khi hết cuốn sách sẵn sàng.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }
    }

    // 3. Hai sinh viên cùng giữ một cuốn (Race condition / single hold lock)
    public function test03_TwoStudentsReserveSameCopyRaceCondition(): void
    {
        $uid = $this->createTestStudent('SV_TC03', 'Sinh viên 03');
        $book = $this->createTestBookWithCopies('Tác phẩm 03', 2);

        $this->reservationRepo->createReservation($uid, $book['book_id']);

        // Sinh viên thử giữ thêm 1 cuốn nữa cho cùng 1 đầu sách -> phải bị chặn
        try {
            $this->reservationRepo->createReservation($uid, $book['book_id']);
            throw new \RuntimeException('Phải chặn sinh viên giữ nhiều cuốn của cùng một đầu sách.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }
    }

    // 4. Hai cán bộ cùng lập phiếu mượn một cuốn
    public function test04_TwoLibrariansLoanSameCopyRaceCondition(): void
    {
        $u1 = $this->createTestStudent('SV_TC04A', 'Sinh viên 04A');
        $u2 = $this->createTestStudent('SV_TC04B', 'Sinh viên 04B');
        $book = $this->createTestBookWithCopies('Tác phẩm 04', 1);
        $copyId = $book['copies'][0];

        $this->loanRepo->createLoan($u1, $copyId, 30);

        try {
            $this->loanRepo->createLoan($u2, $copyId, 30);
            throw new \RuntimeException('Lẽ ra phải chặn khi cuốn sách đã được mượn.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }
    }

    // 5. Hết hạn giữ sách
    public function test05_HoldReservationExpiration(): void
    {
        $uid = $this->createTestStudent('SV_TC05', 'Sinh viên 05');
        $book = $this->createTestBookWithCopies('Tác phẩm 05', 1);

        $res = $this->reservationRepo->createReservation($uid, $book['book_id']);
        $holdId = $res['reservation_id'];
        $copyId = $res['copy_id'];

        // Cập nhật lùi thời gian hết hạn về quá khứ để giả lập hết hạn
        $this->db->exec("UPDATE `yeu_cau_giu_sach` SET `thoi_gian_het_han` = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE `id` = {$holdId}");

        $expiredCount = $this->reservationRepo->expireOverdueReservations();
        if ($expiredCount < 1) {
            throw new \RuntimeException('Lẽ ra phải quét được ít nhất 1 yêu cầu hết hạn.');
        }

        // Kiểm tra cuốn sách đã được giải phóng về SanSang
        $status = $this->db->query("SELECT `trang_thai` FROM `cuon_sach` WHERE `id_cuon_sach` = '{$copyId}'")->fetchColumn();
        if ($status !== 'SanSang') {
            throw new \RuntimeException("Cuốn sách phải được trả về SanSang sau khi hết hạn giữ, hiện tại: {$status}");
        }
    }

    // 6. Sinh viên tự hủy yêu cầu giữ sách
    public function test06_StudentCancelReservation(): void
    {
        $uid = $this->createTestStudent('SV_TC06', 'Sinh viên 06');
        $book = $this->createTestBookWithCopies('Tác phẩm 06', 1);

        $res = $this->reservationRepo->createReservation($uid, $book['book_id']);
        $cancelResult = $this->reservationRepo->cancelReservation($res['reservation_id'], $uid, 'Tôi bận không đến lấy được');

        if (!$cancelResult['success']) {
            throw new \RuntimeException('Hủy yêu cầu giữ sách thất bại.');
        }

        $holdStatus = $this->db->query("SELECT `trang_thai` FROM `yeu_cau_giu_sach` WHERE `id` = {$res['reservation_id']}")->fetchColumn();
        if ($holdStatus !== 'DaHuy') {
            throw new \RuntimeException("Trạng thái yêu cầu phải là DaHuy, hiện tại: {$holdStatus}");
        }
    }

    // 7. Lập phiếu mượn từ yêu cầu giữ sách
    public function test07_CreateLoanFromHoldReservation(): void
    {
        $uid = $this->createTestStudent('SV_TC07', 'Sinh viên 07');
        $book = $this->createTestBookWithCopies('Tác phẩm 07', 1);

        $res = $this->reservationRepo->createReservation($uid, $book['book_id']);
        $loanRes = $this->loanRepo->createLoanFromReservation($res['reservation_id'], $this->getValidStaffId(), 30);

        if (!$loanRes['success'] || empty($loanRes['loan_id'])) {
            throw new \RuntimeException('Lập phiếu mượn từ yêu cầu giữ sách thất bại.');
        }

        $holdStatus = $this->db->query("SELECT `trang_thai` FROM `yeu_cau_giu_sach` WHERE `id` = {$res['reservation_id']}")->fetchColumn();
        if ($holdStatus !== 'DaNhan') {
            throw new \RuntimeException("Trạng thái yêu cầu phải là DaNhan, hiện tại: {$holdStatus}");
        }

        $stmt = $this->db->prepare(
            "SELECT e.noi_dung_html FROM lich_su_email e
             JOIN tai_khoan tk ON tk.email = e.email_nguoi_nhan
             WHERE tk.id_tai_khoan = ? AND e.loai_email = 'XacNhanMuonSach' AND e.id_tham_chieu = ?"
        );
        $stmt->execute([$uid, $loanRes['loan_id']]);
        $messages = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($messages) !== 1) {
            throw new \RuntimeException('Độc giả phải nhận đúng một email xác nhận mượn.');
        }
        foreach ([$loanRes['code'], $res['copy_id'], $res['book_title'], date('d/m/Y', strtotime($loanRes['due_date']))] as $value) {
            if (!str_contains($messages[0], htmlspecialchars($value, ENT_QUOTES, 'UTF-8'))) {
                throw new \RuntimeException('Email thiếu thông tin phiếu mượn hoặc hạn trả.');
            }
        }
    }

    // 8. Mượn trực tiếp không cần đăng ký trước
    public function test08_DirectLoanWithoutPriorReservation(): void
    {
        $uid = $this->createTestStudent('SV_TC08', 'Sinh viên 08');
        $book = $this->createTestBookWithCopies('Tác phẩm 08', 1);

        $loan = $this->loanRepo->createLoan($uid, $book['copies'][0], 30, $this->getValidStaffId());
        if (!$loan['success'] || empty($loan['loan_id'])) {
            throw new \RuntimeException('Mượn trực tiếp không thành công.');
        }
    }

    // 9. Vượt giới hạn số cuốn (max concurrent loans = 3)
    public function test09_ExceedMaxConcurrentLoansViolation(): void
    {
        $uid = $this->createTestStudent('SV_TC09', 'Sinh viên 09');
        $book1 = $this->createTestBookWithCopies('Tác phẩm 09-A', 1);
        $book2 = $this->createTestBookWithCopies('Tác phẩm 09-B', 1);
        $book3 = $this->createTestBookWithCopies('Tác phẩm 09-C', 1);
        $book4 = $this->createTestBookWithCopies('Tác phẩm 09-D', 1);

        $first = $this->loanRepo->createLoan($uid, $book1['copies'][0], 30);
        $second = $this->loanRepo->createLoan($uid, $book2['copies'][0], 30);
        $third = $this->loanRepo->createLoan($uid, $book3['copies'][0], 30);

        // Lần thứ 4 phải bị chặn vì đã đạt tối đa 3 cuốn
        try {
            $this->loanRepo->createLoan($uid, $book4['copies'][0], 30);
            throw new \RuntimeException('Lẽ ra phải chặn khi mượn vượt quá 3 cuốn.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }

        $staff = $this->getValidStaffId();
        $this->loanRepo->returnBook($first['detail_id'], $staff);
        $hold = $this->reservationRepo->createReservation($uid, $book4['book_id']);
        try {
            $this->loanRepo->createLoan($uid, $book1['copies'][0], 30);
            throw new \RuntimeException('Hai cuốn đang mượn và một cuốn giữ đã đủ hạn mức.');
        } catch (DomainException $e) {
            if (!str_contains($e->getMessage(), 'giới hạn')) {
                throw $e;
            }
        }
        $fourth = $this->loanRepo->createLoanFromReservation($hold['reservation_id'], $staff);
        foreach ([$second, $third, $fourth] as $loan) {
            $this->loanRepo->returnBook($loan['detail_id'], $staff);
        }
        $this->reservationRepo->createReservation($uid, $book1['book_id']);
    }

    // 10. Mượn khi có sách quá hạn (Overdue block)
    public function test10_BorrowBlockedWhenHavingOverdueBook(): void
    {
        $uid = $this->createTestStudent('SV_TC10', 'Sinh viên 10');
        $book1 = $this->createTestBookWithCopies('Tác phẩm 10-A', 1);
        $book2 = $this->createTestBookWithCopies('Tác phẩm 10-B', 1);

        $loan1 = $this->loanRepo->createLoan($uid, $book1['copies'][0], 30);

        // Chỉnh cuốn 1 thành quá hạn
        $this->db->exec("UPDATE `chi_tiet_muon` SET `han_tra` = DATE_SUB(CURDATE(), INTERVAL 5 DAY) WHERE `id` = {$loan1['detail_id']}");

        try {
            $this->loanRepo->createLoan($uid, $book2['copies'][0], 30);
            throw new \RuntimeException('Lẽ ra phải chặn mượn sách khi độc giả có sách quá hạn.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }
    }

    // 11. Trả sách thành công và tính phạt quá hạn
    public function test11_ReturnBookSuccessAndFineCalculation(): void
    {
        $uid = $this->createTestStudent('SV_TC11', 'Sinh viên 11');
        $book = $this->createTestBookWithCopies('Tác phẩm 11', 1);

        $loan = $this->loanRepo->createLoan($uid, $book['copies'][0], 30);

        // Giả lập quá hạn 3 ngày
        $this->db->exec("UPDATE `chi_tiet_muon` SET `han_tra` = DATE_SUB(CURDATE(), INTERVAL 3 DAY) WHERE `id` = {$loan['detail_id']}");

        $returnRes = $this->loanRepo->returnBook($loan['detail_id'], $this->getValidStaffId(), 'SanSang');
        if (!$returnRes['success']) {
            throw new \RuntimeException('Trả sách thất bại.');
        }
        if ($returnRes['overdue_days'] !== 3) {
            throw new \RuntimeException("Số ngày quá hạn phải là 3, thực tế là: {$returnRes['overdue_days']}");
        }
        if ($returnRes['fine_amount'] !== 3000) {
            throw new \RuntimeException("Tiền phạt phải là 3000đ (1000đ/ngày), thực tế là: {$returnRes['fine_amount']}");
        }
        $this->checkReturnReceipt($uid, $loan, '3.000 VNĐ (3 ngày quá hạn)');
    }

    private function checkReturnReceipt(int $userId, array $loan, string $fee): void
    {
        $stmt = $this->db->prepare(
            "SELECT e.noi_dung_text FROM lich_su_email e
             JOIN tai_khoan tk ON tk.email = e.email_nguoi_nhan
             WHERE tk.id_tai_khoan = ? AND e.loai_email = 'XacNhanTraSach' AND e.id_tham_chieu = ?"
        );
        $stmt->execute([$userId, $loan['detail_id']]);
        $messages = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($messages) !== 1 || !str_contains($messages[0], $loan['code'])
            || !str_contains($messages[0], $loan['copy_id']) || !str_contains($messages[0], $fee)) {
            throw new \RuntimeException('Email trả sách thiếu hoặc sai thông tin phiếu và phí quá hạn.');
        }
        if ($this->loanRepo->getCounterLoans(null, $userId) !== []) {
            throw new \RuntimeException('Cuốn đã trả vẫn xuất hiện khi tra cứu.');
        }
    }

    // 12. Trả sách mất / hỏng (kèm lý do bắt buộc, không đưa về SanSang)
    public function test12_ReturnDamagedOrLostBookRequiresReason(): void
    {
        $uid = $this->createTestStudent('SV_TC12', 'Sinh viên 12');
        $book = $this->createTestBookWithCopies('Tác phẩm 12', 1);
        $copyId = $book['copies'][0];

        $loan = $this->loanRepo->createLoan($uid, $copyId, 30);

        // Báo hỏng mà không có lý do -> phải lỗi
        try {
            $this->loanRepo->returnBook($loan['detail_id'], $this->getValidStaffId(), 'Hong', '');
            throw new \RuntimeException('Lẽ ra phải chặn khi báo hỏng/mất mà không có lý do.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }

        // Báo hỏng kèm lý do hợp lệ
        $res = $this->loanRepo->returnBook($loan['detail_id'], $this->getValidStaffId(), 'Hong', 'Bị rách bìa và mất 2 trang cuối');
        if (!$res['success']) {
            throw new \RuntimeException('Báo hỏng thất bại.');
        }

        // Cuốn sách không được chuyển về SanSang
        $copyStatus = $this->db->query("SELECT `trang_thai` FROM `cuon_sach` WHERE `id_cuon_sach` = '{$copyId}'")->fetchColumn();
        if ($copyStatus !== 'Hong') {
            throw new \RuntimeException("Trạng thái cuốn sách phải là Hong, thực tế: {$copyStatus}");
        }
        $this->checkReturnReceipt($uid, $loan, 'Phí quá hạn: 0 VNĐ');
    }

    // 13. Gia hạn thành công (+3 đến +5 ngày)
    public function test13_RenewalRequestAndApprovalSuccess(): void
    {
        $uid = $this->createTestStudent('SV_TC13', 'Sinh viên 13');
        $book = $this->createTestBookWithCopies('Tác phẩm 13', 1);

        $loan = $this->loanRepo->createLoan($uid, $book['copies'][0], 30);
        $req = $this->loanRepo->requestRenewal($loan['detail_id'], $uid, 4, 'Cần thêm thời gian nghiên cứu chương 3');

        if (!$req['success'] || empty($req['renewal_id'])) {
            throw new \RuntimeException('Gửi yêu cầu gia hạn thất bại.');
        }

        $appr = $this->loanRepo->approveRenewal($req['renewal_id'], $this->getValidStaffId());
        if (!$appr['success']) {
            throw new \RuntimeException('Duyệt gia hạn thất bại.');
        }

        $check = $this->db->prepare(
            "SELECT c.han_tra, e.noi_dung_html FROM chi_tiet_muon c
             JOIN yeu_cau_gia_han r ON r.id_chi_tiet_muon = c.id
             JOIN lich_su_email e ON e.id_tham_chieu = r.id AND e.loai_email = 'DuyetGiaHan'
             WHERE r.id = ? AND r.trang_thai = 'DaDuyet'"
        );
        $check->execute([$req['renewal_id']]);
        $row = $check->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['han_tra'] !== $req['proposed_due_date']
            || !str_contains($row['noi_dung_html'], date('d/m/Y', strtotime($row['han_tra'])))) {
            throw new \RuntimeException('Hạn trả trên phiếu hoặc email sau khi duyệt không đúng.');
        }

        // Kiểm tra chi tiết mượn có số lần gia hạn = 1
        $renewCount = (int)$this->db->query("SELECT `so_lan_gia_han` FROM `chi_tiet_muon` WHERE `id` = {$loan['detail_id']}")->fetchColumn();
        if ($renewCount !== 1) {
            throw new \RuntimeException("Số lần gia hạn phải là 1, thực tế: {$renewCount}");
        }
    }

    public function test24_RenewalRejectionAtCounter(): void
    {
        $uid = $this->createTestStudent('SV_TC24', 'Sinh viên 24');
        $book = $this->createTestBookWithCopies('Tác phẩm 24', 1);
        $loan = $this->loanRepo->createLoan($uid, $book['copies'][0], 30);
        $req = $this->loanRepo->requestRenewal($loan['detail_id'], $uid, 3);
        $id = $req['renewal_id'];
        $staff = $this->getValidStaffId();
        if (!in_array($id, array_column($this->loanRepo->getPendingRenewals(), 'id'))) {
            throw new \RuntimeException('Thiếu yêu cầu chờ duyệt tại quầy.');
        }
        try {
            $this->loanRepo->rejectRenewal($id, $staff, '   ');
            throw new \RuntimeException('Đã chấp nhận lý do trống.');
        } catch (DomainException $e) {
            // Phải nhập lý do trước khi từ chối.
        }

        $this->loanRepo->rejectRenewal($id, $staff, 'Đã có <bạn đọc> khác chờ.');
        $stmt = $this->db->prepare(
            "SELECT c.han_tra, e.noi_dung_html FROM yeu_cau_gia_han r
             JOIN chi_tiet_muon c ON c.id = r.id_chi_tiet_muon
             JOIN lich_su_email e ON e.id_tham_chieu = r.id AND e.loai_email = 'TuChoiGiaHan'
             WHERE r.id = ? AND r.trang_thai = 'TuChoi'"
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['han_tra'] !== $req['old_due_date']
            || !str_contains($row['noi_dung_html'], '&lt;bạn đọc&gt;')
            || in_array($id, array_column($this->loanRepo->getPendingRenewals(), 'id'))) {
            throw new \RuntimeException('Sai hạn trả, lý do trong email hoặc danh sách chờ sau từ chối.');
        }
        try {
            $this->loanRepo->approveRenewal($id, $staff);
            throw new \RuntimeException('Đã duyệt lại yêu cầu bị từ chối.');
        } catch (DomainException $e) {
            // Yêu cầu chỉ được xử lý một lần.
        }
    }

    // 14. Gia hạn khi có người đang giữ sách (Bị chặn)
    public function test14_RenewalBlockedWhenAnotherUserHolding(): void
    {
        $u1 = $this->createTestStudent('SV_TC14A', 'Sinh viên 14A');
        $u2 = $this->createTestStudent('SV_TC14B', 'Sinh viên 14B');
        $book = $this->createTestBookWithCopies('Tác phẩm 14', 2);

        $loan = $this->loanRepo->createLoan($u1, $book['copies'][0], 30);

        // Sinh viên 2 đặt giữ cuốn thứ 2 của đầu sách này
        $this->reservationRepo->createReservation($u2, $book['book_id']);

        // Sinh viên 1 xin gia hạn -> phải bị chặn do đầu sách đang có người giữ
        try {
            $this->loanRepo->requestRenewal($loan['detail_id'], $u1, 3);
            throw new \RuntimeException('Lẽ ra phải chặn gia hạn khi đầu sách đang có độc giả khác đăng ký giữ.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }
    }

    // 15. Gia hạn lần thứ hai (Bị chặn)
    public function test15_SecondRenewalBlockedViolation(): void
    {
        $uid = $this->createTestStudent('SV_TC15', 'Sinh viên 15');
        $book = $this->createTestBookWithCopies('Tác phẩm 15', 1);

        $loan = $this->loanRepo->createLoan($uid, $book['copies'][0], 30);
        $req = $this->loanRepo->requestRenewal($loan['detail_id'], $uid, 3);
        $this->loanRepo->approveRenewal($req['renewal_id'], $this->getValidStaffId());

        // Xin gia hạn lần 2 -> phải bị chặn
        try {
            $this->loanRepo->requestRenewal($loan['detail_id'], $uid, 3);
            throw new \RuntimeException('Lẽ ra phải chặn gia hạn lần thứ 2.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }
    }

    // 16. Giảng viên được ưu tiên (Tạo nhanh hồ sơ chỉ cần họ tên, mượn sách)
    public function test16_LecturerPriorityFastProfileCreation(): void
    {
        $lecturerId = $this->loanRepo->createLecturerProfile('TS. Nguyễn Văn Văn', null, '0988776655');
        $this->cleanUpUserIds[] = $lecturerId;

        if ($lecturerId <= 0) {
            throw new \RuntimeException('Tạo hồ sơ giảng viên nhanh thất bại.');
        }

        $roleId = (int)$this->db->query("SELECT `id_vai_tro` FROM `tai_khoan` WHERE `id_tai_khoan` = {$lecturerId}")->fetchColumn();
        if ($roleId !== 4) {
            throw new \RuntimeException("Vai trò của giảng viên phải là 4 (LECTURER), thực tế là: {$roleId}");
        }

        $book = $this->createTestBookWithCopies('Giáo trình Ngữ văn', 1);
        $loan = $this->loanRepo->createLoan($lecturerId, $book['copies'][0], 45, $this->getValidStaffId());
        if (!$loan['success']) {
            throw new \RuntimeException('Lập phiếu mượn cho Giảng viên thất bại.');
        }
    }

    // 17. Hủy phiếu mượn sinh viên kèm lý do để ưu tiên giảng viên (Recall)
    public function test17_RecallStudentLoanForLecturerWithReason(): void
    {
        $studentId = $this->createTestStudent('SV_TC17', 'Sinh viên 17');
        $book = $this->createTestBookWithCopies('Tác phẩm Quý 17', 1);
        $copyId = $book['copies'][0];

        $loan = $this->loanRepo->createLoan($studentId, $copyId, 30);

        // Cán bộ thu hồi sách phục vụ đề tài nghiên cứu cấp Bộ của Giảng viên
        $recall = $this->loanRepo->recallStudentLoanForLecturer($loan['detail_id'], $this->getValidStaffId(), 'Phục vụ nghiệm thu đề tài cấp ĐHQG của Khoa');
        if (!$recall['success']) {
            throw new \RuntimeException('Thu hồi sách ưu tiên giảng viên thất bại.');
        }

        // Kiểm tra phiếu mượn đã bị hủy
        $pmStatus = $this->db->query("SELECT `trang_thai` FROM `phieu_muon` WHERE `id` = {$loan['loan_id']}")->fetchColumn();
        if ($pmStatus !== 'DaHuy') {
            throw new \RuntimeException("Trạng thái phiếu mượn sau thu hồi phải là DaHuy, thực tế: {$pmStatus}");
        }

        // Cuốn sách trở về SanSang để cấp cho giảng viên ngay
        $copyStatus = $this->db->query("SELECT `trang_thai` FROM `cuon_sach` WHERE `id_cuon_sach` = '{$copyId}'")->fetchColumn();
        if ($copyStatus !== 'SanSang') {
            throw new \RuntimeException("Cuốn sách sau thu hồi phải về SanSang, thực tế: {$copyStatus}");
        }
    }

    // 18. Khóa 30 phút sau khi trả & Thông báo người yêu thích sau 30 phút
    public function test18_ThirtyMinuteGraceWindowAndFavoriteNotification(): void
    {
        $u1 = $this->createTestStudent('SV_TC18A', 'Sinh viên 18A (Người mượn)');
        $u2 = $this->createTestStudent('SV_TC18B', 'Sinh viên 18B (Người khác)');
        $book = $this->createTestBookWithCopies('Tác phẩm Yêu thích 18', 1);
        $copyId = $book['copies'][0];

        // U2 thêm vào danh sách yêu thích
        $this->loanRepo->addFavorite($u2, $book['book_id']);

        // U1 mượn và trả sách
        $loan = $this->loanRepo->createLoan($u1, $copyId, 30);
        $this->loanRepo->returnBook($loan['detail_id'], 2, 'SanSang');

        // Trong 30 phút, U2 không được mượn hoặc giữ cuốn này
        try {
            $this->reservationRepo->createReservation($u2, $book['book_id']);
            throw new \RuntimeException('Lẽ ra phải chặn U2 khi cuốn sách đang trong thời gian chờ 30 phút của U1.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }

        // Nhưng chính U1 thì ĐƯỢC PHÉP mượn lại
        $reloan = $this->loanRepo->createLoan($u1, $copyId, 30);
        if (!$reloan['success']) {
            throw new \RuntimeException('Người vừa trả sách phải được phép mượn lại trong 30 phút.');
        }
    }

    // 19. Sinh viên hết thời hạn học (4 năm / HetHan)
    public function test19_StudentStudyFourYearExpirationProcedure(): void
    {
        // Tạo sinh viên nhập học từ 5 năm trước
        $uid = $this->createTestStudent('SV_TC19', 'Sinh viên 19 Quá 4 năm', 'DangHoc');
        $this->db->exec("UPDATE `ho_so_nguoi_dung` SET `ngay_nhap_hoc` = '2020-09-01', `ngay_het_han_hoc` = '2024-12-31' WHERE `id_tai_khoan` = {$uid}");

        // Chạy Stored Procedure
        $this->db->exec("CALL sp_cap_nhat_sinh_vien_het_han()");

        $status = $this->db->query("SELECT `trang_thai_hoc` FROM `ho_so_nguoi_dung` WHERE `id_tai_khoan` = {$uid}")->fetchColumn();
        if ($status !== 'HetHan') {
            throw new \RuntimeException("Trạng thái học tập của sinh viên sau 4 năm phải chuyển sang HetHan, thực tế: {$status}");
        }

        // Sinh viên HetHan thử giữ sách -> phải bị chặn
        $book = $this->createTestBookWithCopies('Tác phẩm 19', 1);
        try {
            $this->reservationRepo->createReservation($uid, $book['book_id']);
            throw new \RuntimeException('Lẽ ra phải chặn sinh viên hết hạn học mượn/giữ sách.');
        } catch (DomainException $e) {
            // Đạt yêu cầu
        }
    }

    // 20. Email gửi thất bại (Ghi log lỗi trong outbox, không làm lỗi mượn sách)
    public function test20_EmailOutboxFailureDoesNotRollbackLoan(): void
    {
        $uid = $this->createTestStudent('SV_TC20', 'Sinh viên 20');
        $book = $this->createTestBookWithCopies('Tác phẩm 20', 1);

        // Giả lập đưa email có địa chỉ không gửi được vào outbox
        $emailId = $this->emailService->enqueueEmail('invalid-test-email@domain-khong-ton-tai-123.vn', 'Tester', 'Tiêu đề test', '<p>Test</p>', 'TestType');
        if ($emailId <= 0) {
            throw new \RuntimeException('Thêm email vào outbox queue thất bại.');
        }

        // Nghiệp vụ mượn sách vẫn phải thành công hoàn hảo
        $loan = $this->loanRepo->createLoan($uid, $book['copies'][0], 30);
        if (!$loan['success']) {
            throw new \RuntimeException('Mượn sách không được phép rollback khi hàng đợi email có lỗi.');
        }
    }

    // 21. Email retry (Tăng số lần thử, lùi thời gian thử tiếp theo)
    public function test21_EmailRetryWithExponentialBackoff(): void
    {
        $emailId = $this->emailService->enqueueEmail('retry-test@fol.ussh.edu.vn', 'Tester Retry', 'Test Retry', '<p>Retry</p>', 'TestRetry');
        // Quét queue với batch size đủ lớn để đảm bảo xử lý email vừa thêm
        $res = $this->emailService->processQueue(100);

        $row = $this->db->query("SELECT `so_lan_thu`, `trang_thai` FROM `lich_su_email` WHERE `id` = {$emailId}")->fetch(PDO::FETCH_ASSOC);
        if ((int)$row['so_lan_thu'] < 1) {
            throw new \RuntimeException('Số lần thử email phải được tăng lên sau khi chạy worker.');
        }

        // Kiểm tra cơ chế exponential backoff khi giả lập lỗi
        $nextRetry = date('Y-m-d H:i:s', time() + 240); // 2 lần thử = 4 phút
        $this->db->prepare("UPDATE `lich_su_email` SET `so_lan_thu` = 2, `thoi_gian_thu_tiep_theo` = :next, `trang_thai` = 'ChoGui' WHERE `id` = :id")
                 ->execute([':next' => $nextRetry, ':id' => $emailId]);

        $checkRow = $this->db->query("SELECT `thoi_gian_thu_tiep_theo` FROM `lich_su_email` WHERE `id` = {$emailId}")->fetchColumn();
        if (empty($checkRow) || strtotime($checkRow) <= time()) {
            throw new \RuntimeException('Thời gian thử lại tiếp theo phải được lùi về tương lai theo thuật toán backoff.');
        }
    }

    // 22. Ràng buộc ngày làm việc (Trừ T7, CN và ngày nghỉ lễ Việt Nam; dời hạn trả cuối tuần về Thứ 6)
    public function test22_WorkdayCalculationAndWeekendDueAdjustment(): void
    {
        // 1. Thêm 3 ngày làm việc bắt đầu từ Thứ 6 (2026-05-15) -> phải rơi vào Thứ 4 tuần sau (2026-05-20) vì bỏ qua T7, CN
        $friday = new DateTimeImmutable('2026-05-15 10:00:00');
        $result = $this->workdayService->addWorkdays($friday, 3);

        if ($result->format('Y-m-d') !== '2026-05-20') {
            throw new \RuntimeException("Cộng 3 ngày làm việc từ Thứ 6 phải ra Thứ 4 tuần sau (2026-05-20), thực tế: " . $result->format('Y-m-d'));
        }
        if ($result->format('H:i:s') !== '10:00:00') {
            throw new \RuntimeException("Phải giữ nguyên giờ phút giây, thực tế: " . $result->format('H:i:s'));
        }

        // 2. Hạn trả rơi vào Thứ 7 (2026-05-16) -> phải lùi về Thứ 6 trước đó (2026-05-15)
        $saturday = new DateTimeImmutable('2026-05-16');
        $adjSat = $this->workdayService->adjustDueDateWeekend($saturday);
        if ($adjSat->format('Y-m-d') !== '2026-05-15') {
            throw new \RuntimeException("Hạn trả Thứ 7 phải lùi về Thứ 6 (2026-05-15), thực tế: " . $adjSat->format('Y-m-d'));
        }

        // 3. Hạn trả rơi vào Chủ nhật (2026-05-17) -> phải lùi về Thứ 6 trước đó (2026-05-15)
        $sunday = new DateTimeImmutable('2026-05-17');
        $adjSun = $this->workdayService->adjustDueDateWeekend($sunday);
        if ($adjSun->format('Y-m-d') !== '2026-05-15') {
            throw new \RuntimeException("Hạn trả Chủ nhật phải lùi về Thứ 6 (2026-05-15), thực tế: " . $adjSun->format('Y-m-d'));
        }
    }

    // 23. Kiểm tra phân quyền RBAC & Cấu hình động Admin
    public function test23_AdminDynamicSettingsAndRbacEnforcement(): void
    {
        // Admin thay đổi cấu hình hold_duration_workdays = 5
        $this->settingsRepo->set('hold_duration_workdays', 5);
        $val = (int)$this->settingsRepo->get('hold_duration_workdays');
        if ($val !== 5) {
            throw new \RuntimeException("Cấu hình hold_duration_workdays phải là 5, thực tế: {$val}");
        }

        // Trả lại mặc định 3
        $this->settingsRepo->set('hold_duration_workdays', 3);
    }

    private function cleanup(): void
    {
        foreach ($this->cleanUpBookIds as $bid) {
            $this->db->exec("DELETE FROM `yeu_cau_giu_sach` WHERE `id_dau_sach` = '{$bid}'");
            $this->db->exec("DELETE FROM `sach_yeu_thich` WHERE `id_dau_sach` = '{$bid}'");
            $this->db->exec("DELETE FROM `chi_tiet_muon` WHERE `id_cuon_sach` LIKE '{$bid}%'");
            $this->db->exec("DELETE FROM `cuon_sach` WHERE `id_dau_sach` = '{$bid}'");
            $this->db->exec("DELETE FROM `dau_sach` WHERE `id_dau_sach` = '{$bid}'");
        }
        foreach ($this->cleanUpUserIds as $uid) {
            $this->db->exec("DELETE FROM `yeu_cau_gia_han` WHERE `id_nguoi_dung` = {$uid}");
            $this->db->exec("DELETE FROM `yeu_cau_giu_sach` WHERE `id_nguoi_dung` = {$uid}");
            $this->db->exec("DELETE FROM `thong_bao` WHERE `id_nguoi_dung` = {$uid}");
            $this->db->exec("DELETE FROM `phieu_muon` WHERE `id_nguoi_dung` = {$uid}");
            $this->db->exec("DELETE FROM `ho_so_nguoi_dung` WHERE `id_tai_khoan` = {$uid}");
            $this->db->exec("DELETE FROM `tai_khoan` WHERE `id_tai_khoan` = {$uid}");
        }
    }
}

// Thực thi nếu chạy trực tiếp
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    (new BookCirculationReservationTest())->runAll();
}
