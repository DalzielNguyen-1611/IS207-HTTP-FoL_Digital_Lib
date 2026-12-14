<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Session;
use App\Repositories\AuditLogRepository;
use App\Repositories\LoanRepository;
use App\Repositories\ReservationRepository;
use App\Repositories\SettingsRepository;
use App\Services\EmailNotificationService;
use App\Services\WorkdayService;
use DomainException;
use Throwable;

/**
 * Điều phối các yêu cầu API Tuần hoàn sách: Giữ sách, Mượn trả, Gia hạn, Ưu tiên Giảng viên & Cấu hình Admin
 */
class LoanController
{
    private LoanRepository $loanRepo;
    private ReservationRepository $reservationRepo;
    private SettingsRepository $settingsRepo;
    private EmailNotificationService $emailService;
    private AuditLogRepository $auditRepo;

    public function __construct(
        ?LoanRepository $loanRepo = null,
        ?ReservationRepository $reservationRepo = null,
        ?SettingsRepository $settingsRepo = null,
        ?EmailNotificationService $emailService = null,
        ?AuditLogRepository $auditRepo = null
    ) {
        $this->settingsRepo = $settingsRepo ?? new SettingsRepository();
        $this->emailService = $emailService ?? new EmailNotificationService();
        $workdayService = new WorkdayService($this->settingsRepo);
        $this->loanRepo = $loanRepo ?? new LoanRepository(null, $this->settingsRepo, $workdayService, $this->emailService);
        $this->reservationRepo = $reservationRepo ?? new ReservationRepository(null, $this->settingsRepo, $workdayService, $this->emailService);
        $this->auditRepo = $auditRepo ?? new AuditLogRepository();
    }

    /**
     * Sinh viên gửi yêu cầu giữ sách (POST /api/books/reserve)
     */
    public function reserveBook(): void
    {
        $this->requireAuth();
        $userId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $bookId = trim((string)($data['book_id'] ?? $_POST['book_id'] ?? ''));

        if (empty($bookId)) {
            $this->jsonResponse(['success' => false, 'message' => 'Mã đầu sách không hợp lệ.'], 400);
            return;
        }

        try {
            $result = $this->reservationRepo->createReservation($userId, $bookId);
            $this->auditRepo->log($userId, 'RESERVE_BOOK', 'cuon_sach', (string)$result['copy_id'], json_encode([
                'book_id' => $bookId,
                'reservation_id' => $result['reservation_id'],
                'expires_at' => $result['expires_at'],
            ], JSON_UNESCAPED_UNICODE));

            // Kích hoạt gửi ngay email xác nhận trong hàng đợi tới hòm thư sinh viên
            try {
                $this->emailService->processQueue(5);
            } catch (Throwable $mailErr) {
                error_log('[LoanController::reserveBook] Gửi email nền: ' . $mailErr->getMessage());
            }

            $this->jsonResponse([
                'success' => true,
                'message' => "Đã giữ thành công cuốn sách (Mã: {$result['copy_id']}). Hạn nhận: " . date('H:i d/m/Y', strtotime($result['expires_at'])),
                'data' => $result,
            ]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::reserveBook] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi hệ thống khi phân bổ cuốn sách. Vui lòng thử lại sau.'], 500);
        }
    }

    /**
     * Hủy yêu cầu giữ sách (POST /api/books/cancel-reservation)
     */
    public function cancelReservation(): void
    {
        $this->requireAuth();
        $userId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $reservationId = (int)($data['reservation_id'] ?? $_POST['reservation_id'] ?? 0);
        $reason = trim((string)($data['reason'] ?? $_POST['reason'] ?? 'Sinh viên tự hủy yêu cầu'));

        if ($reservationId <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Mã yêu cầu giữ sách không hợp lệ.'], 400);
            return;
        }

        try {
            $result = $this->reservationRepo->cancelReservation($reservationId, $userId, $reason);
            $this->auditRepo->log($userId, 'CANCEL_RESERVATION', 'yeu_cau_giu_sach', (string)$reservationId, json_encode([
                'copy_id' => $result['copy_id'],
                'reason' => $reason,
            ], JSON_UNESCAPED_UNICODE));

            try {
                $this->emailService->processQueue(5);
            } catch (Throwable $mailErr) {
                error_log('[LoanController::cancelReservation] Gửi email nền: ' . $mailErr->getMessage());
            }

            $this->jsonResponse(['success' => true, 'message' => 'Đã hủy yêu cầu giữ sách thành công.', 'data' => $result]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::cancelReservation] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi khi hủy yêu cầu giữ sách.'], 500);
        }
    }

    /**
     * Sinh viên gửi yêu cầu gia hạn sách (POST /api/loans/renew-request)
     */
    public function requestRenewal(): void
    {
        $this->requireAuth();
        $userId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $detailId = (int)($data['detail_id'] ?? $_POST['detail_id'] ?? 0);
        $days = (int)($data['days'] ?? $_POST['days'] ?? 3);
        $note = trim((string)($data['note'] ?? $_POST['note'] ?? ''));

        if ($detailId <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Mã chi tiết mượn không hợp lệ.'], 400);
            return;
        }

        try {
            $result = $this->loanRepo->requestRenewal($detailId, $userId, $days, $note);
            $this->auditRepo->log($userId, 'REQUEST_RENEWAL', 'chi_tiet_muon', (string)$detailId, json_encode([
                'requested_days' => $days,
                'proposed_due_date' => $result['proposed_due_date'],
            ], JSON_UNESCAPED_UNICODE));
            $this->jsonResponse([
                'success' => true,
                'message' => "Đã gửi yêu cầu gia hạn {$days} ngày. Đang chờ cán bộ thư viện xét duyệt.",
                'data' => $result,
            ]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::requestRenewal] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi khi gửi yêu cầu gia hạn.'], 500);
        }
    }

    /**
     * Dữ liệu quầy mượn trả: Danh sách phiếu mượn & Giữ sách (GET /api/librarian/counter/data)
     */
    public function counterData(): void
    {
        $this->requireRole([1, 2]); // ADMIN, LIBRARIAN
        $mssv = isset($_GET['mssv']) ? trim((string)$_GET['mssv']) : null;

        try {
            if (isset($_GET['renewals'])) {
                $this->jsonResponse(['success' => true, 'renewals' => $this->loanRepo->getPendingRenewals()]);
                return;
            }
            if (isset($_GET['borrower'])) {
                $code = is_string($_GET['borrower']) ? trim($_GET['borrower']) : '';
                if ($code === '' || strlen($code) > 255) {
                    $this->jsonResponse(['success' => false, 'message' => 'Mã bạn đọc không hợp lệ.'], 400);
                    return;
                }
                $borrower = $this->loanRepo->findCounterBorrower($code);
                $this->jsonResponse([
                    'success' => true,
                    'borrower' => $borrower,
                    'loans' => $borrower ? $this->loanRepo->getCounterLoans(null, (int)$borrower['id']) : [],
                ]);
                return;
            }
            $loans = isset($_GET['holds_only']) ? [] : $this->loanRepo->getCounterLoans($mssv);
            $holds = $this->reservationRepo->getHoldsForCounter($mssv);

            $this->jsonResponse([
                'success' => true,
                'loans' => $loans,
                'holds' => $holds,
                'server_time' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {
            error_log('[LoanController::counterData] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi nạp dữ liệu quầy.'], 500);
        }
    }

    /**
     * Cán bộ lập phiếu mượn từ yêu cầu giữ sách (POST /api/librarian/counter/create-from-hold)
     */
    public function createLoanFromHold(): void
    {
        $this->requireRole([1, 2]);
        $staffId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $holdId = (int)($data['reservation_id'] ?? $_POST['reservation_id'] ?? 0);
        $durationDays = isset($data['duration_days']) ? (int)$data['duration_days'] : null;

        if ($holdId <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Mã yêu cầu giữ sách không hợp lệ.'], 400);
            return;
        }

        try {
            $result = $this->loanRepo->createLoanFromReservation($holdId, $staffId, $durationDays);
            try {
                $this->emailService->processQueue(5);
            } catch (Throwable $mailErr) {
                error_log('[LoanController::createLoanFromHold] Lỗi xử lý hàng đợi email: ' . $mailErr->getMessage());
            }

            $this->auditRepo->log($staffId, 'LOAN_FROM_HOLD', 'phieu_muon', (string)$result['loan_id'], json_encode([
                'reservation_id' => $holdId,
                'copy_id' => $result['copy_id'],
                'due_date' => $result['due_date'],
            ], JSON_UNESCAPED_UNICODE));
            $this->jsonResponse(['success' => true, 'message' => "Lập phiếu mượn thành công (Mã phiếu: {$result['code']}).", 'data' => $result]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::createLoanFromHold] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi lập phiếu mượn từ giữ sách.'], 500);
        }
    }

    /**
     * Cán bộ lập phiếu mượn trực tiếp tại quầy (POST /api/librarian/counter/create-loan)
     */
    public function createDirectLoan(): void
    {
        $this->requireRole([1, 2]);
        $staffId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $mssvOrEmail = trim((string)($data['student_code'] ?? $_POST['student_code'] ?? ''));
        $copyId = trim((string)($data['copy_id'] ?? $_POST['copy_id'] ?? ''));
        $durationDays = (int)($data['duration_days'] ?? $_POST['duration_days'] ?? 30);
        $manualDueDate = !empty($data['manual_due_date']) ? trim((string)$data['manual_due_date']) : null;

        if (empty($mssvOrEmail) || empty($copyId)) {
            $this->jsonResponse(['success' => false, 'message' => 'Vui lòng cung cấp mã sinh viên/email và mã cuốn sách.'], 400);
            return;
        }

        try {
            // Tra cứu tài khoản sinh viên/giảng viên
            $db = \App\Core\Database::getConnection();
            $findUserStmt = $db->prepare(
                "SELECT tk.`id_tai_khoan`, tk.`trang_thai`
                 FROM `tai_khoan` tk
                 LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
                 WHERE hs.`mssv` = :code OR tk.`email` = :email"
            );
            $findUserStmt->execute([':code' => $mssvOrEmail, ':email' => $mssvOrEmail]);
            $user = $findUserStmt->fetch(\PDO::FETCH_ASSOC);

            if (!$user) {
                $this->jsonResponse(['success' => false, 'message' => "Không tìm thấy hồ sơ độc giả với mã '{$mssvOrEmail}'."], 404);
                return;
            }

            $userId = (int)$user['id_tai_khoan'];
            $result = $this->loanRepo->createLoan($userId, $copyId, $durationDays, $staffId, $manualDueDate);
            try {
                $this->emailService->processQueue(5);
            } catch (Throwable $mailErr) {
                error_log('[LoanController::createDirectLoan] Lỗi xử lý hàng đợi email: ' . $mailErr->getMessage());
            }
            $this->auditRepo->log($staffId, 'DIRECT_LOAN', 'phieu_muon', (string)$result['loan_id'], json_encode([
                'user_id' => $userId,
                'copy_id' => $copyId,
                'due_date' => $result['due_date'],
            ], JSON_UNESCAPED_UNICODE));

            $this->jsonResponse(['success' => true, 'message' => "Lập phiếu mượn thành công (Mã: {$result['code']}).", 'data' => $result]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::createDirectLoan] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi lập phiếu mượn trực tiếp.'], 500);
        }
    }

    /**
     * Cán bộ xác nhận trả sách (POST /api/librarian/counter/return-book)
     */
    public function returnBook(): void
    {
        $this->requireRole([1, 2]);
        $staffId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $detailId = (int)($data['detail_id'] ?? $_POST['detail_id'] ?? 0);
        $condition = trim((string)($data['condition'] ?? $_POST['condition'] ?? 'SanSang'));
        $reason = !empty($data['reason']) ? trim((string)$data['reason']) : null;

        if ($detailId <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Mã chi tiết mượn không hợp lệ.'], 400);
            return;
        }

        try {
            $result = $this->loanRepo->returnBook($detailId, $staffId, $condition, $reason);
            try {
                $this->emailService->processQueue(5);
            } catch (Throwable $mailErr) {
                error_log('[LoanController::returnBook] Lỗi xử lý hàng đợi email: ' . $mailErr->getMessage());
            }
            $this->auditRepo->log($staffId, 'RETURN_BOOK', 'chi_tiet_muon', (string)$detailId, json_encode([
                'copy_id' => $result['copy_id'],
                'condition' => $condition,
                'fine_amount' => $result['fine_amount'],
                'reason' => $reason,
            ], JSON_UNESCAPED_UNICODE));

            $msg = "Trả sách thành công.";
            if ($result['fine_amount'] > 0) {
                $msg .= " Tiền phạt quá hạn: " . number_format($result['fine_amount'], 0, ',', '.') . " VNĐ ({$result['overdue_days']} ngày).";
            }
            if ($result['grace_minutes'] > 0) {
                $msg .= " Cuốn sách được khóa ưu tiên 30 phút cho người vừa trả mượn lại.";
            }

            $this->jsonResponse(['success' => true, 'message' => $msg, 'data' => $result]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::returnBook] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi khi xử lý trả sách.'], 500);
        }
    }

    /**
     * Cán bộ duyệt yêu cầu gia hạn (POST /api/librarian/counter/renew-approve)
     */
    public function approveRenewal(): void
    {
        $this->requireRole([1, 2]);
        $staffId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $renewalId = (int)($data['renewal_id'] ?? $_POST['renewal_id'] ?? 0);
        $days = isset($data['days']) ? (int)$data['days'] : null;

        if ($renewalId <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Mã yêu cầu gia hạn không hợp lệ.'], 400);
            return;
        }

        try {
            $result = $this->loanRepo->approveRenewal($renewalId, $staffId, $days);
            $this->sendRenewalEmails();
            $this->auditRepo->log($staffId, 'APPROVE_RENEWAL', 'yeu_cau_gia_han', (string)$renewalId, json_encode([
                'new_due_date' => $result['new_due_date'],
            ], JSON_UNESCAPED_UNICODE));
            $this->jsonResponse(['success' => true, 'message' => "Đã duyệt gia hạn. Hạn trả mới: " . date('d/m/Y', strtotime($result['new_due_date'])), 'data' => $result]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::approveRenewal] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi khi duyệt gia hạn.'], 500);
        }
    }

    /**
     * Cán bộ từ chối yêu cầu gia hạn (POST /api/librarian/counter/renew-reject)
     */
    public function rejectRenewal(): void
    {
        $this->requireRole([1, 2]);
        $staffId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $renewalId = (int)($data['renewal_id'] ?? $_POST['renewal_id'] ?? 0);
        $reason = $data['reason'] ?? $_POST['reason'] ?? '';
        $reason = is_string($reason) ? trim($reason) : '';

        if ($renewalId <= 0 || $reason === '') {
            $this->jsonResponse(['success' => false, 'message' => 'Vui lòng cung cấp mã yêu cầu và lý do từ chối.'], 400);
            return;
        }

        try {
            $result = $this->loanRepo->rejectRenewal($renewalId, $staffId, $reason);
            $this->sendRenewalEmails();
            $this->auditRepo->log($staffId, 'REJECT_RENEWAL', 'yeu_cau_gia_han', (string)$renewalId, json_encode([
                'reason' => $reason,
            ], JSON_UNESCAPED_UNICODE));
            $this->jsonResponse(['success' => true, 'message' => 'Đã từ chối yêu cầu gia hạn.', 'data' => $result]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::rejectRenewal] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi khi từ chối gia hạn.'], 500);
        }
    }

    /**
     * Cán bộ thu hồi sách của sinh viên để ưu tiên cho Giảng viên (POST /api/librarian/counter/recall-loan)
     */
    public function recallLoan(): void
    {
        $this->requireRole([1, 2]);
        $staffId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $detailId = (int)($data['detail_id'] ?? $_POST['detail_id'] ?? 0);
        $reason = trim((string)($data['reason'] ?? $_POST['reason'] ?? ''));

        if ($detailId <= 0 || empty($reason)) {
            $this->jsonResponse(['success' => false, 'message' => 'Bắt buộc phải nhập chi tiết mượn và lý do thu hồi ưu tiên.'], 400);
            return;
        }

        try {
            $result = $this->loanRepo->recallStudentLoanForLecturer($detailId, $staffId, $reason);
            $this->auditRepo->log($staffId, 'RECALL_LOAN_LECTURER', 'chi_tiet_muon', (string)$detailId, json_encode([
                'copy_id' => $result['copy_id'],
                'student_id' => $result['student_id'],
                'reason' => $reason,
            ], JSON_UNESCAPED_UNICODE));
            $this->jsonResponse([
                'success' => true,
                'message' => "Đã thu hồi sách cuốn {$result['copy_id']}. Cuốn sách hiện sẵn sàng để lập phiếu mượn cho Giảng viên.",
                'data' => $result,
            ]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::recallLoan] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi khi thu hồi sách.'], 500);
        }
    }

    /**
     * Cán bộ tạo nhanh hồ sơ Giảng viên (POST /api/librarian/counter/create-lecturer)
     */
    public function createLecturer(): void
    {
        $this->requireRole([1, 2]);
        $staffId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $name = trim((string)($data['full_name'] ?? $_POST['full_name'] ?? ''));
        $email = !empty($data['email']) ? trim((string)$data['email']) : null;
        $phone = !empty($data['phone']) ? trim((string)$data['phone']) : null;

        if (empty($name)) {
            $this->jsonResponse(['success' => false, 'message' => 'Họ và tên giảng viên là bắt buộc.'], 400);
            return;
        }

        try {
            $lecturerId = $this->loanRepo->createLecturerProfile($name, $email, $phone);
            $this->auditRepo->log($staffId, 'CREATE_LECTURER', 'tai_khoan', (string)$lecturerId, json_encode([
                'name' => $name,
                'email' => $email,
            ], JSON_UNESCAPED_UNICODE));
            $this->jsonResponse([
                'success' => true,
                'message' => "Đã tạo hồ sơ Giảng viên '{$name}' thành công.",
                'data' => ['user_id' => $lecturerId, 'name' => $name],
            ]);
        } catch (DomainException $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('[LoanController::createLecturer] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi khi tạo hồ sơ Giảng viên.'], 500);
        }
    }

    /**
     * Thêm/xóa sách yêu thích (POST /api/favorites/toggle)
     */
    public function toggleFavorite(): void
    {
        $this->requireAuth();
        $userId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $bookId = trim((string)($data['book_id'] ?? $_POST['book_id'] ?? ''));

        if (empty($bookId)) {
            $this->jsonResponse(['success' => false, 'message' => 'Mã đầu sách không hợp lệ.'], 400);
            return;
        }

        try {
            $db = \App\Core\Database::getConnection();
            $stmt = $db->prepare("SELECT COUNT(*) FROM `sach_yeu_thich` WHERE `id_nguoi_dung` = :user_id AND `id_dau_sach` = :book_id");
            $stmt->execute([':user_id' => $userId, ':book_id' => $bookId]);
            $exists = ((int)$stmt->fetchColumn()) > 0;

            if ($exists) {
                $this->loanRepo->removeFavorite($userId, $bookId);
                $this->jsonResponse(['success' => true, 'is_favorite' => false, 'message' => 'Đã xóa khỏi danh sách yêu thích.']);
            } else {
                $this->loanRepo->addFavorite($userId, $bookId);
                $this->jsonResponse(['success' => true, 'is_favorite' => true, 'message' => 'Đã thêm vào danh sách yêu thích.']);
            }
        } catch (Throwable $e) {
            error_log('[LoanController::toggleFavorite] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi cập nhật danh sách yêu thích.'], 500);
        }
    }

    /**
     * Cập nhật Cấu hình hệ thống dành cho Admin (POST /api/admin/settings/update)
     */
    public function updateAdminSettings(): void
    {
        $this->requireRole([1]); // Chỉ ADMIN
        $adminId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);

        $settingBounds = [
            'hold_duration_workdays' => [1, 30],
            'max_active_holds_per_user' => [1, 10],
            'max_concurrent_loans' => [1, 20],
            'default_loan_days' => [1, 90],
            'max_loan_days' => [1, 180],
            'min_renewal_days' => [1, 15],
            'max_renewal_days' => [1, 30],
            'max_renewal_times' => [1, 5],
            'returned_book_notice_delay_minutes' => [0, 1440],
            'overdue_fine_per_day' => [0, 100000],
            'max_room_shifts_per_day' => [1, 4],
            'max_room_shifts_per_week' => [1, 20],
        ];

        $validated = [];
        foreach ($settingBounds as $key => [$min, $max]) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $parsed = filter_var($data[$key], FILTER_VALIDATE_INT);
            if ($parsed === false || $parsed < $min || $parsed > $max) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => "Giá trị cấu hình '{$key}' không hợp lệ (cho phép từ {$min} đến {$max})."
                ], 422);
                return;
            }
            $validated[$key] = (int)$parsed;
        }

        if (isset($validated['default_loan_days'], $validated['max_loan_days'])
            && $validated['default_loan_days'] > $validated['max_loan_days']
        ) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Thời hạn mượn mặc định không được lớn hơn thời hạn mượn tối đa.'
            ], 422);
            return;
        }

        if (isset($validated['min_renewal_days'], $validated['max_renewal_days'])
            && $validated['min_renewal_days'] > $validated['max_renewal_days']
        ) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Số ngày gia hạn tối thiểu không được lớn hơn số ngày gia hạn tối đa.'
            ], 422);
            return;
        }

        try {
            $updated = [];
            foreach ($validated as $key => $value) {
                $this->settingsRepo->set($key, $value);
                $updated[$key] = $value;
            }

            $this->auditRepo->log($adminId, 'UPDATE_SETTINGS', 'cai_dat_he_thong', 'circulation', json_encode($updated, JSON_UNESCAPED_UNICODE));
            $this->jsonResponse(['success' => true, 'message' => 'Đã lưu cấu hình nghiệp vụ thành công.', 'data' => $updated]);
        } catch (Throwable $e) {
            error_log('[LoanController::updateAdminSettings] ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi cập nhật cấu hình.'], 500);
        }
    }

    /**
     * Thêm ngày nghỉ lễ (POST /api/admin/holidays/add)
     */
    public function addHoliday(): void
    {
        $this->requireRole([1]);
        $adminId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $date = trim((string)($data['date'] ?? $_POST['date'] ?? ''));
        $name = trim((string)($data['name'] ?? $_POST['name'] ?? ''));
        $year = (int)($data['year'] ?? date('Y', strtotime($date)));
        $type = in_array(($data['type'] ?? ''), ['CoDinh', 'AmLich', 'DacBiet'], true) ? $data['type'] : 'CoDinh';

        if (empty($date) || empty($name)) {
            $this->jsonResponse(['success' => false, 'message' => 'Ngày nghỉ và tên ngày lễ là bắt buộc.'], 400);
            return;
        }

        try {
            $this->settingsRepo->addHoliday($date, $name, $year, $type);
            $this->auditRepo->log($adminId, 'ADD_HOLIDAY', 'ngay_nghi_le', $date, json_encode(['name' => $name, 'year' => $year], JSON_UNESCAPED_UNICODE));
            $this->jsonResponse(['success' => true, 'message' => "Đã thêm ngày nghỉ lễ '{$name}' ({$date})."]);
        } catch (Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi thêm ngày nghỉ lễ.'], 500);
        }
    }

    /**
     * Xóa ngày nghỉ lễ (POST /api/admin/holidays/delete)
     */
    public function deleteHoliday(): void
    {
        $this->requireRole([1]);
        $adminId = (int)Session::getUserId();
        $data = $this->getJsonInput();
        $this->requireCsrf($data);
        $date = trim((string)($data['date'] ?? $_POST['date'] ?? ''));

        if (empty($date)) {
            $this->jsonResponse(['success' => false, 'message' => 'Ngày nghỉ là bắt buộc.'], 400);
            return;
        }

        try {
            $this->settingsRepo->deleteHoliday($date);
            $this->auditRepo->log($adminId, 'DELETE_HOLIDAY', 'ngay_nghi_le', $date, "Xóa ngày nghỉ lễ {$date}");
            $this->jsonResponse(['success' => true, 'message' => "Đã xóa ngày nghỉ lễ {$date}."]);
        } catch (Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => 'Lỗi xóa ngày nghỉ lễ.'], 500);
        }
    }

    private function sendRenewalEmails(): void
    {
        try {
            $this->emailService->processQueue(5);
        } catch (Throwable $e) {
            error_log('[LoanController] Không thể xử lý hàng đợi email gia hạn.');
        }
    }

    private function requireAuth(): void
    {
        if (!Session::isAuthenticated()) {
            $this->jsonResponse(['success' => false, 'message' => 'Bạn cần đăng nhập để thực hiện chức năng này.'], 401);
            exit;
        }
    }

    private function requireCsrf(array $data = []): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $data['csrf_token'] ?? $_POST['csrf_token'] ?? null;
        if (!Session::validateCsrfToken(is_string($token) ? $token : null)) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Mã bảo mật phiên làm việc (CSRF) không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang.'
            ], 403);
            exit;
        }
    }

    private function requireRole(array $allowedRoles): void
    {
        $this->requireAuth();
        $userRole = (int)(Session::getRoleId() ?? 0);
        if (!in_array($userRole, $allowedRoles, true)) {
            $this->jsonResponse(['success' => false, 'message' => 'Bạn không có quyền thực hiện thao tác này.'], 403);
            exit;
        }
    }

    private function getJsonInput(): array
    {
        $raw = file_get_contents('php://input');
        if (!empty($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }

    private function jsonResponse(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

