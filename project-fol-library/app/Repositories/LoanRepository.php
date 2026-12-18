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
 * Tầng truy vấn dữ liệu Mượn trả sách, Gia hạn & Báo cáo thống kê (Loan Repository)
 * Tuân thủ 100% Prepared Statements qua PDO, Row-level locking SELECT ... FOR UPDATE
 */
class LoanRepository
{
    public function queueDueReminders(): int
    {
        $stmt = $this->db->query(
            "SELECT ct.id, ct.id_cuon_sach, ct.han_tra, DATEDIFF(ct.han_tra, CURDATE()) AS days_left,
                    pm.ma_phieu, ds.tieu_de, tk.email, hs.ho_ten
             FROM chi_tiet_muon ct
             JOIN phieu_muon pm ON pm.id = ct.id_phieu_muon
             JOIN cuon_sach cs ON cs.id_cuon_sach = ct.id_cuon_sach
             JOIN dau_sach ds ON ds.id_dau_sach = cs.id_dau_sach
             JOIN tai_khoan tk ON tk.id_tai_khoan = pm.id_nguoi_dung
             LEFT JOIN ho_so_nguoi_dung hs ON hs.id_tai_khoan = tk.id_tai_khoan
             WHERE ct.trang_thai = 'DangMuon' AND tk.email <> ''
               AND ct.han_tra BETWEEN CURDATE() + INTERVAL 1 DAY AND CURDATE() + INTERVAL 3 DAY
               AND NOT EXISTS (SELECT 1 FROM lich_su_email e WHERE e.id_tham_chieu = ct.id
                   AND e.loai_email = CONCAT('NhacTraSach-', ct.han_tra))
             FOR UPDATE"
        );
        $count = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $title = htmlspecialchars($row['tieu_de'], ENT_QUOTES, 'UTF-8');
            $copy = htmlspecialchars($row['id_cuon_sach'], ENT_QUOTES, 'UTF-8');
            $code = htmlspecialchars($row['ma_phieu'], ENT_QUOTES, 'UTF-8');
            $due = date('d/m/Y', strtotime($row['han_tra']));
            $queued = $this->emailService->queueLibraryEmail(
                $row['email'], $row['ho_ten'], "Nhắc lịch trả sách: {$row['tieu_de']}",
                "<p>Hy vọng bạn đã có những trải nghiệm thú vị cùng cuốn sách <strong>{$title}</strong>. Thư viện gửi lời nhắc nhẹ rằng cuốn sách bạn đang mượn chỉ còn <strong>{$row['days_left']} ngày</strong> nữa là đến hạn hoàn trả:</p>
                <ul>
                    <li><strong>Mã phiếu:</strong> {$code}</li>
                    <li><strong>Tác phẩm:</strong> {$title}</li>
                    <li><strong>Mã cuốn sách:</strong> {$copy}</li>
                    <li><strong>Hạn trả sách: {$due}</strong></li>
                </ul>
                <p>Bạn vui lòng sắp xếp thời gian mang sách đến <strong>Quầy mượn trả – Thư viện Khoa Văn học</strong> đúng hạn để tránh phát sinh phí quá hạn và giúp các bạn sinh viên khác sớm có cơ hội tiếp cận tài liệu này nhé. <em>(Nếu bạn đã hoàn trả sách trước khi nhận được thông báo này, vui lòng bỏ qua email.)</em></p>
                <p>Cảm ơn bạn đã đồng hành cùng thư viện!</p>",
                'NhacTraSach-' . $row['han_tra'], (int)$row['id']
            );
            if ($queued) {
                $count++;
            }
        }
        return $count;
    }

    public function getActiveHoldsCount(int $userId, ?string $receivingCopy = null): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM yeu_cau_giu_sach
             WHERE id_nguoi_dung = ? AND trang_thai = 'ChoNhan' AND thoi_gian_het_han > NOW()
               AND (? IS NULL OR id_cuon_sach <> ?)"
        );
        $stmt->execute([$userId, $receivingCopy, $receivingCopy]);
        return (int)$stmt->fetchColumn();
    }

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
     * Lấy các nhóm phiếu mượn (Đang mượn & Lịch sử mượn) của một độc giả
     */
    public function getUserLoans(int $userId): array
    {
        $sql = "SELECT 
                    pm.`ma_phieu`,
                    ds.`id_dau_sach`,
                    ds.`tieu_de` AS `title`,
                    GROUP_CONCAT(DISTINCT tg.`ten_tac_gia` SEPARATOR ', ') AS `author`,
                    ctm.`id` AS `detail_id`,
                    ctm.`id_cuon_sach`,
                    ctm.`ngay_muon`,
                    ctm.`han_tra`,
                    ctm.`ngay_tra_thuc_te`,
                    ctm.`trang_thai`,
                    ctm.`so_lan_gia_han`,
                    CASE 
                        WHEN ctm.`trang_thai` = 'DangMuon' AND ctm.`han_tra` < CURDATE() THEN 1
                        ELSE 0
                    END AS `is_overdue`
                FROM `phieu_muon` pm
                INNER JOIN `chi_tiet_muon` ctm ON pm.`id` = ctm.`id_phieu_muon`
                INNER JOIN `cuon_sach` cs ON ctm.`id_cuon_sach` = cs.`id_cuon_sach`
                INNER JOIN `dau_sach` ds ON cs.`id_dau_sach` = ds.`id_dau_sach`
                LEFT JOIN `tac_gia_sach` tgs ON ds.`id_dau_sach` = tgs.`id_dau_sach`
                LEFT JOIN `tac_gia` tg ON tgs.`id_tac_gia` = tg.`id`
                WHERE pm.`id_nguoi_dung` = :user_id
                GROUP BY ctm.`id`, pm.`ma_phieu`, ds.`id_dau_sach`, ds.`tieu_de`, ctm.`id_cuon_sach`, ctm.`ngay_muon`, ctm.`han_tra`, ctm.`ngay_tra_thuc_te`, ctm.`trang_thai`, ctm.`so_lan_gia_han`
                ORDER BY ctm.`id` DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $activeItems = [];
        $historyItems = [];

        foreach ($rows as $row) {
            $borrowedStr = $row['ngay_muon'] ? date('d/m/Y', strtotime($row['ngay_muon'])) : 'Chờ nhận';
            $dueStr = $row['han_tra'] ? date('d/m/Y', strtotime($row['han_tra'])) : '—';
            $returnedStr = $row['ngay_tra_thuc_te'] ? date('d/m/Y', strtotime($row['ngay_tra_thuc_te'])) : 'Chưa trả';

            $isOverdue = (bool)$row['is_overdue'];
            $statusText = match ($row['trang_thai']) {
                'DangMuon' => $isOverdue ? 'Quá hạn' : 'Trong hạn',
                'DaTra' => 'Đã trả',
                'ChoNhan' => 'Chờ nhận tại quầy',
                'Mat' => 'Báo mất',
                'Hong' => 'Hỏng',
                default => $row['trang_thai']
            };

            $canRenew = ($row['trang_thai'] === 'DangMuon' && !$isOverdue && (int)$row['so_lan_gia_han'] === 0);

            $formatted = [
                'detail_id' => (int)$row['detail_id'],
                'title' => $row['title'],
                'author' => $row['author'] ?: 'Chưa rõ',
                'copy_id' => $row['id_cuon_sach'],
                'borrowed' => $borrowedStr,
                'due' => $dueStr,
                'status' => $statusText,
                'returned' => $returnedStr,
                'overdue' => $isOverdue,
                'can_renew' => $canRenew,
                'renewal_count' => (int)$row['so_lan_gia_han'],
            ];

            if ($row['trang_thai'] === 'DangMuon' || $row['trang_thai'] === 'ChoNhan') {
                $activeItems[] = $formatted;
            } else {
                $historyItems[] = $formatted;
            }
        }

        return [
            [
                'title' => 'Đang mượn',
                'items' => $activeItems,
            ],
            [
                'title' => 'Lịch sử mượn',
                'items' => $historyItems,
            ],
        ];
    }

    /**
     * Lấy danh sách sách yêu thích của người dùng từ CSDL
     */
    public function getUserFavorites(int $userId): array
    {
        $sql = "SELECT 
                    ds.`id_dau_sach` AS `id`,
                    ds.`tieu_de` AS `title`,
                    GROUP_CONCAT(DISTINCT tg.`ten_tac_gia` SEPARATOR ', ') AS `author`,
                    'Tài liệu văn học' AS `category`,
                    'Văn học' AS `major`,
                    'Nghiên cứu' AS `genre`,
                    COUNT(DISTINCT CASE WHEN cs.`trang_thai` = 'SanSang' THEN cs.`id_cuon_sach` END) AS `available`,
                    1 AS `shelf`,
                    1 AS `cell`,
                    'Kho lưu trữ Thư viện FoL' AS `location`,
                    COALESCE(ds.`mo_ta`, 'Tài liệu lưu trữ tại Thư viện FoL') AS `description`
                FROM `sach_yeu_thich` syt
                INNER JOIN `dau_sach` ds ON syt.`id_dau_sach` = ds.`id_dau_sach`
                LEFT JOIN `tac_gia_sach` tgs ON ds.`id_dau_sach` = tgs.`id_dau_sach`
                LEFT JOIN `tac_gia` tg ON tgs.`id_tac_gia` = tg.`id`
                LEFT JOIN `cuon_sach` cs ON ds.`id_dau_sach` = cs.`id_dau_sach`
                WHERE syt.`id_nguoi_dung` = :user_id
                GROUP BY ds.`id_dau_sach`, ds.`tieu_de`, ds.`mo_ta`
                ORDER BY syt.`ngay_them` DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':user_id' => $userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $map = [];
        foreach ($rows as $r) {
            $map[$r['id']] = $r;
        }

        return $map;
    }

    /**
     * Thêm sách vào danh sách yêu thích
     */
    public function addFavorite(int $userId, string $bookTitleId): bool
    {
        $stmt = $this->db->prepare(
            "INSERT IGNORE INTO `sach_yeu_thich` (`id_nguoi_dung`, `id_dau_sach`, `ngay_them`)
             VALUES (:user_id, :book_id, NOW())"
        );
        return $stmt->execute([':user_id' => $userId, ':book_id' => $bookTitleId]);
    }

    /**
     * Xóa sách khỏi danh sách yêu thích
     */
    public function removeFavorite(int $userId, string $bookTitleId): bool
    {
        $stmt = $this->db->prepare(
            "DELETE FROM `sach_yeu_thich` WHERE `id_nguoi_dung` = :user_id AND `id_dau_sach` = :book_id"
        );
        return $stmt->execute([':user_id' => $userId, ':book_id' => $bookTitleId]);
    }

    /**
     * Lấy danh sách phiếu mượn chờ xử lý cho Quầy mượn trả (/librarian/counter)
     */
    public function getCounterLoans(?string $searchMSSV = null, ?int $borrowerId = null): array
    {
        $where = "WHERE pm.`trang_thai` IN ('ChoDuyet', 'DaDuyet')";
        $params = [];

        $limit = 'LIMIT 50';
        if ($borrowerId !== null) {
            $where .= " AND pm.id_nguoi_dung = :borrower AND ctm.trang_thai = 'DangMuon'";
            $params[':borrower'] = $borrowerId;
            $limit = '';
        } elseif (!empty($searchMSSV)) {
            $where .= " AND (hs.`mssv` = :mssv OR (hs.mssv IS NULL AND tk.id_tai_khoan = :reader_id) OR tk.`email` LIKE :email_like OR hs.`ho_ten` LIKE :name_like)";
            $params[':mssv'] = trim($searchMSSV);
            $params[':reader_id'] = UserRepository::fallbackReaderId($searchMSSV);
            $params[':email_like'] = '%' . trim($searchMSSV) . '%';
            $params[':name_like'] = '%' . trim($searchMSSV) . '%';
        }

        $sql = "SELECT 
                    pm.`id` AS `loan_id`,
                    pm.`ma_phieu`,
                    pm.`id_nguoi_dung`,
                    " . UserRepository::READER_CODE_SQL . " AS `student_code`,
                    COALESCE(hs.`ho_ten`, tk.`email`) AS `student_name`,
                    tk.`id_vai_tro`,
                    ds.`tieu_de` AS `book_title`,
                    cs.`id_cuon_sach` AS `book_copy`,
                    ctm.`id` AS `detail_id`,
                    ctm.`han_tra`,
                    ctm.`trang_thai`,
                    pm.`ngay_dang_ky`,
                    CASE 
                        WHEN ctm.`trang_thai` = 'DangMuon' AND ctm.`han_tra` < CURDATE() 
                        THEN DATEDIFF(CURDATE(), ctm.`han_tra`)
                        ELSE 0 
                    END AS `overdue_days`
                FROM `phieu_muon` pm
                INNER JOIN `tai_khoan` tk ON pm.`id_nguoi_dung` = tk.`id_tai_khoan`
                LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
                INNER JOIN `chi_tiet_muon` ctm ON pm.`id` = ctm.`id_phieu_muon`
                INNER JOIN `cuon_sach` cs ON ctm.`id_cuon_sach` = cs.`id_cuon_sach`
                INNER JOIN `dau_sach` ds ON cs.`id_dau_sach` = ds.`id_dau_sach`
                {$where}
                ORDER BY pm.`ngay_dang_ky` DESC
                {$limit}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function findCounterBorrower(string $code): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT tk.id_tai_khoan AS id, tk.email, COALESCE(hs.ho_ten, tk.email) AS name,
                    " . UserRepository::READER_CODE_SQL . " AS code
             FROM tai_khoan tk LEFT JOIN ho_so_nguoi_dung hs ON hs.id_tai_khoan = tk.id_tai_khoan
             WHERE hs.mssv = :code OR (hs.mssv IS NULL AND tk.id_tai_khoan = :fallback)
             ORDER BY hs.mssv IS NULL LIMIT 1"
        );
        $stmt->execute([':code' => trim($code), ':fallback' => UserRepository::fallbackReaderId($code)]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Báo cáo tổng hợp số liệu mượn và trả theo ngày
     */
    public function getReportsSummary(): array
    {
        $datesStmt = $this->db->query("
            SELECT DISTINCT `ngay_muon` AS `dt` FROM `chi_tiet_muon` WHERE `ngay_muon` IS NOT NULL
            UNION
            SELECT DISTINCT `ngay_tra_thuc_te` AS `dt` FROM `chi_tiet_muon` WHERE `ngay_tra_thuc_te` IS NOT NULL
        ");
        $existingDates = $datesStmt ? ($datesStmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [];

        $standardOffsets = [0, -1, -7, -20, -35, -100, -365];
        foreach ($standardOffsets as $off) {
            $d = date('Y-m-d', strtotime("{$off} days"));
            if (!in_array($d, $existingDates, true)) {
                $existingDates[] = $d;
            }
        }

        rsort($existingDates);
        $topDates = array_slice($existingDates, 0, 15);

        if (empty($topDates)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($topDates), '?'));

        $borrowSql = "SELECT `ngay_muon` AS `dt`, COUNT(*) AS `cnt` 
                      FROM `chi_tiet_muon` 
                      WHERE `ngay_muon` IN ({$placeholders}) 
                      GROUP BY `ngay_muon`";
        $borrowStmt = $this->db->prepare($borrowSql);
        $borrowStmt->execute($topDates);
        $borrowMap = $borrowStmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $returnSql = "SELECT `ngay_tra_thuc_te` AS `dt`, COUNT(*) AS `cnt` 
                      FROM `chi_tiet_muon` 
                      WHERE `ngay_tra_thuc_te` IN ({$placeholders}) 
                      GROUP BY `ngay_tra_thuc_te`";
        $returnStmt = $this->db->prepare($returnSql);
        $returnStmt->execute($topDates);
        $returnMap = $returnStmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $todayTs = strtotime('today');
        $reports = [];

        foreach ($topDates as $date) {
            $diffDays = (int)round((strtotime($date) - $todayTs) / 86400);

            $reports[] = [
                'date' => $date,
                'offset' => $diffDays,
                'borrowed' => (int)($borrowMap[$date] ?? 0),
                'returned' => (int)($returnMap[$date] ?? 0),
            ];
        }

        return $reports;
    }

    /**
     * Đếm số cuốn sách đang mượn của một độc giả
     */
    public function getActiveLoansCount(int $userId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) 
             FROM `chi_tiet_muon` ctm
             INNER JOIN `phieu_muon` pm ON ctm.`id_phieu_muon` = pm.`id`
             WHERE pm.`id_nguoi_dung` = :user_id 
               AND ctm.`trang_thai` IN ('DangMuon', 'ChoNhan')"
        );
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Kiểm tra độc giả có sách quá hạn chưa trả không
     */
    public function hasOverdueLoans(int $userId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) 
             FROM `chi_tiet_muon` ctm
             INNER JOIN `phieu_muon` pm ON ctm.`id_phieu_muon` = pm.`id`
             WHERE pm.`id_nguoi_dung` = :user_id 
               AND ctm.`trang_thai` = 'DangMuon' 
               AND ctm.`han_tra` < CURDATE()"
        );
        $stmt->execute([':user_id' => $userId]);
        return ((int)$stmt->fetchColumn()) > 0;
    }

    /**
     * Lập phiếu mượn sách trực tiếp tại quầy hoặc từ hệ thống
     * Hỗ trợ cấu hình ngày mượn (mặc định 30 ngày, tối đa 45 ngày)
     * Tự động điều chỉnh nếu hạn trả rơi vào Thứ 7 hoặc Chủ nhật (lùi về Thứ 6 trước đó)
     * Tăng số lần mượn (so_lan_muon) của cuốn sách
     */
    public function createLoan(
        int $userId,
        string $copyId,
        int $durationDays = 30,
        ?int $librarianId = null,
        ?string $manualDueDate = null,
        bool $fromReservation = false
    ): array {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            // 1. Kiểm tra tài khoản
            $userStmt = $this->db->prepare(
                "SELECT tk.`id_tai_khoan`, tk.`email`, tk.`trang_thai`, tk.`id_vai_tro`,
                        hs.`ho_ten`, hs.`mssv`, hs.`trang_thai_hoc`, hs.`ngay_het_han_hoc`, hs.`ngay_nhap_hoc`
                 FROM `tai_khoan` tk
                 LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
                 WHERE tk.`id_tai_khoan` = :id FOR UPDATE"
            );
            $userStmt->execute([':id' => $userId]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                throw new DomainException('Tài khoản người dùng không tồn tại.');
            }
            if ($user['trang_thai'] !== 'HoatDong') {
                throw new DomainException('Tài khoản chưa được kích hoạt hoặc đang bị tạm khóa.');
            }

            // Sinh viên (id_vai_tro = 3) phải kiểm tra thời hạn học tập
            if ((int)$user['id_vai_tro'] === 3) {
                if ($user['trang_thai_hoc'] === 'HetHan') {
                    throw new DomainException('Tài khoản sinh viên đã hết thời hạn đào tạo (4 năm). Không thể mượn sách mới.');
                }
                if (!empty($user['ngay_het_han_hoc']) && strtotime($user['ngay_het_han_hoc']) < time()) {
                    throw new DomainException('Thời hạn học tập của sinh viên đã kết thúc.');
                }
            }

            // 2. Kiểm tra giới hạn mượn (Giảng viên được miễn hoặc giới hạn riêng, sinh viên tối đa theo cấu hình)
            $isLecturer = ((int)$user['id_vai_tro'] === 4);
            $maxLoans = $isLecturer ? 10 : (int)$this->settingsRepo->get('max_concurrent_loans', 3);

            $activeLoans = $this->getActiveLoansCount($userId);
            $holds = $this->getActiveHoldsCount($userId, $fromReservation ? $copyId : null);
            if ($activeLoans + $holds >= $maxLoans) {
                throw new DomainException("Độc giả đã đạt giới hạn {$maxLoans} cuốn đang mượn và giữ cùng lúc.");
            }

            // 3. Kiểm tra sách quá hạn
            if ($this->hasOverdueLoans($userId)) {
                throw new DomainException('Độc giả có sách quá hạn chưa hoàn trả. Vui lòng thanh toán và trả sách trước khi mượn tiếp.');
            }

            // 4. Khóa và kiểm tra cuốn sách (SELECT ... FOR UPDATE)
            $copyStmt = $this->db->prepare(
                "SELECT `id_cuon_sach`, `id_dau_sach`, `trang_thai`, `ngay_tra_gan_nhat`, `nguoi_tra_gan_nhat_id`
                 FROM `cuon_sach` 
                 WHERE `id_cuon_sach` = :copy_id 
                 FOR UPDATE"
            );
            $copyStmt->execute([':copy_id' => $copyId]);
            $copy = $copyStmt->fetch(PDO::FETCH_ASSOC);

            if (!$copy) {
                $fallbackStmt = $this->db->prepare(
                    "SELECT `id_cuon_sach`, `id_dau_sach`, `trang_thai`, `ngay_tra_gan_nhat`, `nguoi_tra_gan_nhat_id`
                     FROM `cuon_sach`
                     WHERE `id_dau_sach` = :book_id AND `trang_thai` = 'SanSang'
                     ORDER BY `id_cuon_sach` ASC
                     LIMIT 1
                     FOR UPDATE"
                );
                $fallbackStmt->execute([':book_id' => $copyId]);
                $copy = $fallbackStmt->fetch(PDO::FETCH_ASSOC);
                if ($copy) {
                    $copyId = (string)$copy['id_cuon_sach'];
                }
            }

            if (!$copy) {
                throw new DomainException("Không tìm thấy cuốn sách sẵn sàng có mã {$copyId}.");
            }

            // Kiểm tra trạng thái cuốn sách
            if ($copy['trang_thai'] !== 'SanSang' && $copy['trang_thai'] !== 'DangGiu') {
                throw new DomainException("Cuốn sách {$copyId} hiện không sẵn sàng cho mượn (Trạng thái: {$copy['trang_thai']}).");
            }

            // Nếu đang trong thời gian chờ 30 phút sau khi trả, chỉ người vừa trả mới được mượn
            $delayMinutes = (int)$this->settingsRepo->get('returned_book_notice_delay_minutes', 30);
            if (!empty($copy['ngay_tra_gan_nhat'])) {
                $releasedAt = strtotime($copy['ngay_tra_gan_nhat']) + ($delayMinutes * 60);
                if (time() < $releasedAt && (int)$copy['nguoi_tra_gan_nhat_id'] !== $userId) {
                    throw new DomainException("Cuốn sách đang trong thời gian chờ độc quyền 30 phút dành cho người vừa trả. Vui lòng chọn cuốn khác hoặc chờ đến " . date('H:i:s', $releasedAt));
                }
            }

            // 5. Kiểm tra giao dịch mượn dở dang
            $activeLoanStmt = $this->db->prepare(
                "SELECT COUNT(*) FROM `chi_tiet_muon` 
                 WHERE `id_cuon_sach` = :copy_id AND `trang_thai` IN ('DangMuon', 'ChoNhan')"
            );
            $activeLoanStmt->execute([':copy_id' => $copyId]);
            if (((int)$activeLoanStmt->fetchColumn()) > 0) {
                throw new DomainException("Cuốn sách {$copyId} đang có giao dịch mượn chưa hoàn tất.");
            }

            // 6. Tính toán hạn trả:
            // Giới hạn thời gian: mặc định từ cấu hình (default_loan_days = 30), tối đa (max_loan_days = 45)
            $maxLoanDays = (int)$this->settingsRepo->get('max_loan_days', 45);
            if ($durationDays > $maxLoanDays) {
                $durationDays = $maxLoanDays;
            }

            if (!empty($manualDueDate)) {
                $dueDateTime = new DateTimeImmutable($manualDueDate);
            } else {
                $dueDateTime = new DateTimeImmutable("+{$durationDays} days");
            }

            // Không cho phép chọn hạn trả vào Thứ 7 hoặc Chủ nhật (hoặc tự động lùi về Thứ 6 trước đó)
            if ($this->workdayService->isWeekend($dueDateTime)) {
                $dueDateTime = $this->workdayService->adjustDueDateWeekend($dueDateTime);
            }
            $finalDueDate = $dueDateTime->format('Y-m-d');

            // 7. Tạo phiếu mượn (phieu_muon)
            $loanCode = 'PM-' . strtoupper(bin2hex(random_bytes(6)));
            $createPmStmt = $this->db->prepare(
                "INSERT INTO `phieu_muon` (`ma_phieu`, `id_nguoi_dung`, `id_can_bo`, `ngay_dang_ky`, `ngay_duyet`, `trang_thai`, `ghi_chu`)
                 VALUES (:code, :user_id, :staff_id, NOW(), NOW(), 'DaDuyet', :note)"
            );
            $note = $isLecturer ? 'Mượn ưu tiên Giảng viên' : 'Mượn trực tiếp tại quầy';
            $createPmStmt->execute([
                ':code' => $loanCode,
                ':user_id' => $userId,
                ':staff_id' => $librarianId,
                ':note' => $note,
            ]);
            $pmId = (int)$this->db->lastInsertId();

            // 8. Tạo chi tiết mượn (chi_tiet_muon)
            $createCtmStmt = $this->db->prepare(
                "INSERT INTO `chi_tiet_muon` (`id_phieu_muon`, `id_cuon_sach`, `ngay_muon`, `han_tra`, `han_tra_goc`, `trang_thai`, `ghi_chu`)
                 VALUES (:pm_id, :copy_id, CURDATE(), :due_date, :due_date_goc, 'DangMuon', :note)"
            );
            $createCtmStmt->execute([
                ':pm_id' => $pmId,
                ':copy_id' => $copyId,
                ':due_date' => $finalDueDate,
                ':due_date_goc' => $finalDueDate,
                ':note' => "Thời hạn mượn: {$durationDays} ngày",
            ]);
            $ctmId = (int)$this->db->lastInsertId();

            // 9. Cập nhật cuốn sách: trang_thai = 'DangMuon', tăng so_lan_muon
            $updateCopyStmt = $this->db->prepare(
                "UPDATE `cuon_sach` 
                 SET `trang_thai` = 'DangMuon', 
                     `so_lan_muon` = `so_lan_muon` + 1,
                     `ngay_tra_gan_nhat` = NULL,
                     `nguoi_tra_gan_nhat_id` = NULL
                 WHERE `id_cuon_sach` = :copy_id"
            );
            $updateCopyStmt->execute([':copy_id' => $copyId]);

            // 10. Gửi thông báo xác nhận mượn
            $bookStmt = $this->db->prepare("SELECT `tieu_de` FROM `dau_sach` WHERE `id_dau_sach` = :id");
            $bookStmt->execute([':id' => $copy['id_dau_sach']]);
            $bookTitle = $bookStmt->fetchColumn() ?: $copy['id_dau_sach'];

            $this->emailService->createNotification(
                $userId,
                'Lập phiếu mượn sách thành công',
                "Bạn đã mượn thành công cuốn sách '{$bookTitle}' (Mã cuốn: {$copyId}). Hạn hoàn trả: " . date('d/m/Y', strtotime($finalDueDate)),
                'MuonSach',
                '/profile'
            );

            if (!empty($user['email'])) {
                $title = htmlspecialchars($bookTitle, ENT_QUOTES, 'UTF-8');
                $copyLabel = htmlspecialchars($copyId, ENT_QUOTES, 'UTF-8');
                $dueLabel = $dueDateTime->format('d/m/Y');
                $this->emailService->queueLibraryEmail(
                    $user['email'], $user['ho_ten'] ?? null, "Xác nhận mượn sách – Phiếu {$loanCode}",
                    "<p>Thư viện Khoa Văn học xác nhận bạn đã nhận sách thành công tại quầy. Dưới đây là thông tin phiếu mượn để bạn tiện theo dõi:</p>
                    <ul>
                        <li><strong>Mã phiếu:</strong> {$loanCode}</li>
                        <li><strong>Tác phẩm:</strong> {$title}</li>
                        <li><strong>Mã cuốn sách:</strong> {$copyLabel}</li>
                        <li><strong>Hạn trả sách: {$dueLabel}</strong></li>
                    </ul>
                    <p>Mong bạn giữ gìn sách cẩn thận trong quá trình đọc và hoàn trả tại quầy chậm nhất vào ngày <strong>{$dueLabel}</strong> để tránh phát sinh phí quá hạn.</p>
                    <p>Chúc bạn có những giờ phút đọc sách và nghiên cứu thật trọn vẹn!</p>",
                    'XacNhanMuonSach', $pmId
                );
            }

            if ($ownsTx) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'loan_id' => $pmId,
                'detail_id' => $ctmId,
                'code' => $loanCode,
                'copy_id' => $copyId,
                'due_date' => $finalDueDate,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Lập phiếu mượn từ Yêu cầu giữ sách có sẵn
     */
    public function createLoanFromReservation(int $reservationId, int $librarianId, ?int $durationDays = null): array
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
            if (strtotime($hold['thoi_gian_het_han']) < time()) {
                throw new DomainException('Yêu cầu giữ sách đã quá hạn nhận. Vui lòng giải phóng và tạo yêu cầu mới.');
            }

            $userId = (int)$hold['id_nguoi_dung'];
            $copyId = (string)$hold['id_cuon_sach'];

            // Lập phiếu mượn
            $days = $durationDays ?? (int)$this->settingsRepo->get('default_loan_days', 30);
            $loanResult = $this->createLoan($userId, $copyId, $days, $librarianId, fromReservation: true);

            // Cập nhật trạng thái yêu cầu giữ sách sang 'DaNhan'
            $updateHold = $this->db->prepare(
                "UPDATE `yeu_cau_giu_sach` 
                 SET `trang_thai` = 'DaNhan', `thoi_gian_nhan` = NOW(), `id_can_bo_xu_ly` = :staff_id 
                 WHERE `id` = :id"
            );
            $updateHold->execute([':staff_id' => $librarianId, ':id' => $reservationId]);

            if ($ownsTx) {
                $this->db->commit();
            }

            $loanResult['reservation_id'] = $reservationId;
            return $loanResult;
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Xử lý trả sách, ghi nhận hư hỏng/mất, phạt quá hạn và kích hoạt thời gian chờ 30 phút
     */
    public function returnBook(
        int $detailId,
        ?int $librarianId = null,
        string $condition = 'SanSang',
        ?string $reason = null
    ): array {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            // 1. Khóa bản ghi chi tiết mượn
            $stmt = $this->db->prepare(
                "SELECT ctm.*, pm.`id_nguoi_dung`, pm.`ma_phieu`, cs.`id_dau_sach`, ds.tieu_de, tk.email, hs.ho_ten
                 FROM `chi_tiet_muon` ctm
                 INNER JOIN `phieu_muon` pm ON ctm.`id_phieu_muon` = pm.`id`
                 INNER JOIN tai_khoan tk ON tk.id_tai_khoan = pm.id_nguoi_dung
                 LEFT JOIN ho_so_nguoi_dung hs ON hs.id_tai_khoan = tk.id_tai_khoan
                 INNER JOIN `cuon_sach` cs ON ctm.`id_cuon_sach` = cs.`id_cuon_sach`
                 INNER JOIN `dau_sach` ds ON cs.`id_dau_sach` = ds.`id_dau_sach`
                 WHERE ctm.`id` = :id 
                 FOR UPDATE"
            );
            $stmt->execute([':id' => $detailId]);
            $ctm = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$ctm) {
                throw new DomainException('Không tìm thấy bản ghi chi tiết mượn sách.');
            }
            if ($ctm['trang_thai'] === 'DaTra') {
                throw new DomainException('Cuốn sách này đã được trả trước đó.');
            }
            if ($ctm['trang_thai'] !== 'DangMuon') {
                throw new DomainException("Không thể trả cuốn sách ở trạng thái {$ctm['trang_thai']}.");
            }

            $userId = (int)$ctm['id_nguoi_dung'];
            $copyId = (string)$ctm['id_cuon_sach'];
            $bookTitleId = (string)$ctm['id_dau_sach'];
            $bookTitle = (string)$ctm['tieu_de'];

            // 2. Tính số ngày quá hạn và tiền phạt (mặc định 1.000 VNĐ / ngày từ settings)
            $today = date('Y-m-d');
            $overdueDays = max(0, (int)round((strtotime($today) - strtotime($ctm['han_tra'])) / 86400));
            $finePerDay = (int)$this->settingsRepo->get('overdue_fine_per_day', 1000);
            $fineAmount = $overdueDays * $finePerDay;

            // 3. Xử lý trạng thái trả: 'SanSang', 'Hong', 'Mat'
            $copyStatus = in_array($condition, ['Hong', 'Mat'], true) ? $condition : 'SanSang';
            if ($copyStatus !== 'SanSang' && empty($reason)) {
                throw new DomainException('Bắt buộc phải ghi nhận lý do khi sách bị hỏng hoặc mất.');
            }

            // Cập nhật chi tiết mượn
            $detailNote = $ctm['ghi_chu'] ? $ctm['ghi_chu'] . "; " : "";
            if ($copyStatus !== 'SanSang') {
                $detailNote .= "Tình trạng khi trả: {$copyStatus} (Lý do: {$reason})";
            }
            if ($fineAmount > 0) {
                $detailNote .= "Phạt quá hạn {$overdueDays} ngày: " . number_format($fineAmount, 0, ',', '.') . " VNĐ";
            }

            $updateCtm = $this->db->prepare(
                "UPDATE `chi_tiet_muon` 
                 SET `trang_thai` = 'DaTra', 
                     `ngay_tra_thuc_te` = CURDATE(),
                     `ghi_chu` = :note
                 WHERE `id` = :id"
            );
            $updateCtm->execute([':note' => $detailNote, ':id' => $detailId]);

            $this->db->prepare(
                "UPDATE yeu_cau_gia_han SET trang_thai = 'DaHuy'
                 WHERE id_chi_tiet_muon = ? AND trang_thai = 'ChoDuyet'"
            )->execute([$detailId]);

            // Cập nhật cuốn sách:
            // Nếu SanSang -> đặt ngay_tra_gan_nhat = NOW() và nguoi_tra_gan_nhat_id = $userId để kích hoạt thời gian chờ 30 phút
            // Nếu Hong/Mat -> không chuyển về SanSang, không kích hoạt thời gian chờ
            if ($copyStatus === 'SanSang') {
                $updateCopy = $this->db->prepare(
                    "UPDATE `cuon_sach` 
                     SET `trang_thai` = 'SanSang', 
                         `ngay_tra_gan_nhat` = NOW(), 
                         `nguoi_tra_gan_nhat_id` = :user_id 
                     WHERE `id_cuon_sach` = :copy_id"
                );
                $updateCopy->execute([':user_id' => $userId, ':copy_id' => $copyId]);
            } else {
                $updateCopy = $this->db->prepare(
                    "UPDATE `cuon_sach` 
                     SET `trang_thai` = :status, 
                         `ghi_chu` = CONCAT(COALESCE(`ghi_chu`, ''), ' [', :reason, ']'),
                         `ngay_tra_gan_nhat` = NULL,
                         `nguoi_tra_gan_nhat_id` = NULL
                     WHERE `id_cuon_sach` = :copy_id"
                );
                $updateCopy->execute([':status' => $copyStatus, ':reason' => $reason, ':copy_id' => $copyId]);
            }

            // 4. Nếu toàn bộ sách trong phiếu mượn đã trả, cập nhật phiếu mượn sang 'HoanTat'
            $checkRemaining = $this->db->prepare(
                "SELECT COUNT(*) FROM `chi_tiet_muon` 
                 WHERE `id_phieu_muon` = :pm_id AND `trang_thai` != 'DaTra'"
            );
            $checkRemaining->execute([':pm_id' => $ctm['id_phieu_muon']]);
            if (((int)$checkRemaining->fetchColumn()) === 0) {
                $this->db->prepare(
                    "UPDATE `phieu_muon` SET `trang_thai` = 'HoanTat' WHERE `id` = :pm_id"
                )->execute([':pm_id' => $ctm['id_phieu_muon']]);
            }

            // 5. Gửi thông báo cho sinh viên
            $msg = "Bạn đã hoàn tất trả cuốn sách '{$bookTitle}' (Mã cuốn: {$copyId}).";
            if ($fineAmount > 0) {
                $msg .= " Tiền phạt quá hạn ({$overdueDays} ngày): " . number_format($fineAmount, 0, ',', '.') . " VNĐ.";
            }
            $this->emailService->createNotification($userId, 'Xác nhận trả sách thành công', $msg, 'TraSach');
            if (!empty($ctm['email'])) {
                $title = htmlspecialchars($bookTitle, ENT_QUOTES, 'UTF-8');
                $copyLabel = htmlspecialchars($copyId, ENT_QUOTES, 'UTF-8');
                $code = htmlspecialchars($ctm['ma_phieu'], ENT_QUOTES, 'UTF-8');
                $returned = date('d/m/Y', strtotime($today));
                $due = date('d/m/Y', strtotime($ctm['han_tra']));
                $status = ['SanSang' => 'Bình thường', 'Hong' => 'Hư hỏng', 'Mat' => 'Báo mất'][$copyStatus];
                $fee = number_format($fineAmount, 0, ',', '.') . ' VNĐ';
                if ($overdueDays > 0) {
                    $fee .= " ({$overdueDays} ngày quá hạn)";
                }
                $this->emailService->queueLibraryEmail(
                    $ctm['email'], $ctm['ho_ten'] ?? null, "Xác nhận trả sách thành công – Phiếu {$ctm['ma_phieu']}",
                    "<p>Thư viện Khoa Văn học xác nhận đã tiếp nhận lại cuốn sách bạn hoàn trả vào ngày <strong>{$returned}</strong>. Chi tiết phiếu trả như sau:</p>
                    <ul>
                        <li><strong>Mã phiếu:</strong> {$code}</li>
                        <li><strong>Tác phẩm:</strong> {$title}</li>
                        <li><strong>Mã cuốn sách:</strong> {$copyLabel}</li>
                        <li><strong>Hạn trả theo phiếu:</strong> {$due}</li>
                        <li><strong>Tình trạng sách:</strong> {$status}</li>
                        <li><strong>Phí quá hạn:</strong> {$fee}</li>
                    </ul>
                    <p>Cảm ơn bạn đã bảo quản tài liệu và hoàn tất thủ tục trả sách. Chào đón bạn tiếp tục khám phá những đầu sách mới tại Thư viện Khoa Văn học trong thời gian tới!</p>",
                    'XacNhanTraSach', $detailId
                );
            }

            if ($ownsTx) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'detail_id' => $detailId,
                'copy_id' => $copyId,
                'book_id' => $bookTitleId,
                'overdue_days' => $overdueDays,
                'fine_amount' => $fineAmount,
                'condition' => $copyStatus,
                'grace_minutes' => ($copyStatus === 'SanSang') ? (int)$this->settingsRepo->get('returned_book_notice_delay_minutes', 30) : 0,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function getPendingRenewals(): array
    {
        return $this->db->query(
            "SELECT r.id, " . UserRepository::READER_CODE_SQL . " AS student_code, COALESCE(hs.ho_ten, tk.email) AS student_name,
                    d.tieu_de AS book_title, c.id_cuon_sach AS book_copy,
                    r.han_tra_cu AS due_date, r.han_tra_de_xuat AS proposed_date,
                    r.so_ngay_yeu_cau AS days, r.ghi_chu_sinh_vien AS note
             FROM yeu_cau_gia_han r
             JOIN chi_tiet_muon c ON c.id = r.id_chi_tiet_muon
             JOIN cuon_sach s ON s.id_cuon_sach = c.id_cuon_sach
             JOIN dau_sach d ON d.id_dau_sach = s.id_dau_sach
             JOIN tai_khoan tk ON tk.id_tai_khoan = r.id_nguoi_dung
             LEFT JOIN ho_so_nguoi_dung hs ON hs.id_tai_khoan = tk.id_tai_khoan
             WHERE r.trang_thai = 'ChoDuyet' AND c.trang_thai = 'DangMuon'
             ORDER BY r.created_at, r.id"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    private function validateRenewalDaysAndHolds(array $ctm, int $userId, int $requestedDays): void
    {
        // Kiểm tra số ngày yêu cầu (tối thiểu 3, tối đa 5 ngày)
        $minDays = (int)$this->settingsRepo->get('min_renewal_days', 3);
        $maxDays = (int)$this->settingsRepo->get('max_renewal_days', 5);
        if ($requestedDays < $minDays || $requestedDays > $maxDays) {
            throw new DomainException("Số ngày gia hạn phải nằm trong khoảng từ {$minDays} đến {$maxDays} ngày.");
        }

        // Kiểm tra xem cuốn sách hoặc đầu sách có người khác đang giữ không
        $holdStmt = $this->db->prepare(
            "SELECT COUNT(*) FROM `yeu_cau_giu_sach`
             WHERE (`id_cuon_sach` = :copy_id OR `id_dau_sach` = :book_id)
               AND `trang_thai` = 'ChoNhan' AND `thoi_gian_het_han` > NOW()
               AND `id_nguoi_dung` != :user_id"
        );
        $holdStmt->execute([
            ':copy_id' => $ctm['id_cuon_sach'],
            ':book_id' => $ctm['id_dau_sach'],
            ':user_id' => $userId,
        ]);
        if (((int)$holdStmt->fetchColumn()) > 0) {
            throw new DomainException('Cuốn sách này hiện có độc giả khác đang đăng ký giữ chờ mượn. Quy chế thư viện không cho phép gia hạn.');
        }
    }

    /**
     * Sinh viên gửi yêu cầu gia hạn sách mượn
     * - Chỉ 1 lần duy nhất cho mỗi lượt mượn
     * - Tối thiểu 3 ngày, tối đa 5 ngày
     * - Không cho gia hạn nếu sách đã quá hạn
     * - Không cho gia hạn nếu cuốn sách đang có người khác yêu cầu giữ
     */
    public function requestRenewal(int $detailId, int $userId, int $requestedDays = 3, ?string $studentNote = null): array
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT ctm.*, pm.`id_nguoi_dung`, cs.`id_dau_sach`, ds.`tieu_de`
                 FROM `chi_tiet_muon` ctm
                 INNER JOIN `phieu_muon` pm ON ctm.`id_phieu_muon` = pm.`id`
                 INNER JOIN `cuon_sach` cs ON ctm.`id_cuon_sach` = cs.`id_cuon_sach`
                 INNER JOIN `dau_sach` ds ON cs.`id_dau_sach` = ds.`id_dau_sach`
                 WHERE ctm.`id` = :id FOR UPDATE"
            );
            $stmt->execute([':id' => $detailId]);
            $ctm = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$ctm) {
                throw new DomainException('Không tìm thấy thông tin lượt mượn sách.');
            }
            if ((int)$ctm['id_nguoi_dung'] !== $userId) {
                throw new DomainException('Bạn không sở hữu lượt mượn cuốn sách này.');
            }
            if ($ctm['trang_thai'] !== 'DangMuon') {
                throw new DomainException('Chỉ có thể gia hạn cuốn sách đang trong trạng thái mượn.');
            }

            // 1. Kiểm tra quá hạn
            $today = date('Y-m-d');
            if ($ctm['han_tra'] < $today) {
                throw new DomainException('Sách đã quá hạn hoàn trả. Vui lòng đến thư viện trả sách và nộp phí phạt, không thể gia hạn.');
            }

            // 2. Kiểm tra số lần gia hạn (tối đa 1 lần theo cấu hình)
            $maxRenewalTimes = (int)$this->settingsRepo->get('max_renewal_times', 1);
            if ((int)$ctm['so_lan_gia_han'] >= $maxRenewalTimes || str_contains((string)$ctm['ghi_chu'], 'DaGiaHan')) {
                throw new DomainException("Cuốn sách này đã được gia hạn tối đa {$maxRenewalTimes} lần. Không thể gia hạn thêm.");
            }

            // 3. Kiểm tra xem có yêu cầu gia hạn nào đang chờ duyệt không
            $pendingStmt = $this->db->prepare(
                "SELECT COUNT(*) FROM `yeu_cau_gia_han` 
                 WHERE `id_chi_tiet_muon` = :ctm_id AND `trang_thai` = 'ChoDuyet'"
            );
            $pendingStmt->execute([':ctm_id' => $detailId]);
            if (((int)$pendingStmt->fetchColumn()) > 0) {
                throw new DomainException('Bạn đã có một yêu cầu gia hạn đang chờ cán bộ xét duyệt.');
            }

            $this->validateRenewalDaysAndHolds($ctm, $userId, $requestedDays);

            // 6. Tính ngày hạn trả đề xuất (điều chỉnh lùi về Thứ 6 nếu rơi vào cuối tuần)
            $proposedDue = new DateTimeImmutable($ctm['han_tra'] . " +{$requestedDays} days");
            if ($this->workdayService->isWeekend($proposedDue)) {
                $proposedDue = $this->workdayService->adjustDueDateWeekend($proposedDue);
            }
            $proposedDueStr = $proposedDue->format('Y-m-d');

            // 7. Tạo bản ghi yêu cầu gia hạn
            $insertStmt = $this->db->prepare(
                "INSERT INTO `yeu_cau_gia_han` 
                 (`id_chi_tiet_muon`, `id_nguoi_dung`, `so_ngay_yeu_cau`, `han_tra_cu`, `han_tra_de_xuat`, `trang_thai`, `ghi_chu_sinh_vien`, `created_at`)
                 VALUES (:ctm_id, :user_id, :days, :old_due, :new_due, 'ChoDuyet', :note, NOW())"
            );
            $insertStmt->execute([
                ':ctm_id' => $detailId,
                ':user_id' => $userId,
                ':days' => $requestedDays,
                ':old_due' => $ctm['han_tra'],
                ':new_due' => $proposedDueStr,
                ':note' => $studentNote,
            ]);
            $renewalId = (int)$this->db->lastInsertId();

            // 8. Thông báo
            $this->emailService->createNotification(
                $userId,
                'Đã gửi yêu cầu gia hạn sách',
                "Yêu cầu gia hạn thêm {$requestedDays} ngày cho cuốn '{$ctm['tieu_de']}' đang chờ cán bộ thư viện xét duyệt.",
                'GiaHan',
                '/profile'
            );

            if ($ownsTx) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'renewal_id' => $renewalId,
                'old_due_date' => $ctm['han_tra'],
                'proposed_due_date' => $proposedDueStr,
                'requested_days' => $requestedDays,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function lockPendingRenewal(int $renewalRequestId): array
    {
        $stmt = $this->db->prepare(
            "SELECT ygh.*, ctm.id_cuon_sach, cs.id_dau_sach, ctm.trang_thai AS loan_status,
                    ctm.han_tra AS current_due, ctm.so_lan_gia_han, ds.`tieu_de`, tk.`email`, hs.`ho_ten`
             FROM `yeu_cau_gia_han` ygh
             INNER JOIN `chi_tiet_muon` ctm ON ygh.`id_chi_tiet_muon` = ctm.`id`
             INNER JOIN `cuon_sach` cs ON ctm.`id_cuon_sach` = cs.`id_cuon_sach`
             INNER JOIN `dau_sach` ds ON cs.`id_dau_sach` = ds.`id_dau_sach`
             INNER JOIN `tai_khoan` tk ON ygh.`id_nguoi_dung` = tk.`id_tai_khoan`
             LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
             WHERE ygh.`id` = :id FOR UPDATE"
        );
        $stmt->execute([':id' => $renewalRequestId]);
        $req = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$req) {
            throw new DomainException('Không tìm thấy yêu cầu gia hạn.');
        }
        if ($req['trang_thai'] !== 'ChoDuyet') {
            throw new DomainException("Yêu cầu này không ở trạng thái Chờ duyệt (Trạng thái hiện tại: {$req['trang_thai']}).");
        }
        return $req;
    }

    /**
     * Cán bộ duyệt yêu cầu gia hạn
     */
    public function approveRenewal(int $renewalRequestId, int $librarianId, ?int $approvedDays = null): array
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            $req = $this->lockPendingRenewal($renewalRequestId);
            if ($req['loan_status'] !== 'DangMuon' || $req['current_due'] !== $req['han_tra_cu']
                || $req['current_due'] < date('Y-m-d') || (int)$req['so_lan_gia_han'] > 0) {
                throw new DomainException('Phiếu đã thay đổi hoặc quá hạn, không thể duyệt gia hạn.');
            }

            $days = $approvedDays ?? (int)$req['so_ngay_yeu_cau'];
            $this->validateRenewalDaysAndHolds($req, (int)$req['id_nguoi_dung'], $days);
            $newDueDate = new DateTimeImmutable($req['han_tra_cu'] . " +{$days} days");
            if ($this->workdayService->isWeekend($newDueDate)) {
                $newDueDate = $this->workdayService->adjustDueDateWeekend($newDueDate);
            }
            $finalDueDate = $newDueDate->format('Y-m-d');

            // 1. Cập nhật chi tiết mượn
            $updateCtm = $this->db->prepare(
                "UPDATE `chi_tiet_muon` 
                 SET `han_tra` = :new_due, 
                     `so_lan_gia_han` = `so_lan_gia_han` + 1, 
                     `gia_han_boi` = :staff_id, 
                     `thoi_gian_gia_han` = NOW(),
                     `ghi_chu` = CONCAT(COALESCE(`ghi_chu`, ''), ' [DaGiaHan +', :days, 'd]')
                 WHERE `id` = :ctm_id"
            );
            $updateCtm->execute([
                ':new_due' => $finalDueDate,
                ':staff_id' => $librarianId,
                ':days' => $days,
                ':ctm_id' => $req['id_chi_tiet_muon'],
            ]);

            // 2. Cập nhật yêu cầu gia hạn
            $updateReq = $this->db->prepare(
                "UPDATE `yeu_cau_gia_han` 
                 SET `trang_thai` = 'DaDuyet', 
                     `han_tra_duoc_duyet` = :approved_due, 
                     `id_can_bo_duyet` = :staff_id, 
                     `thoi_gian_duyet` = NOW() 
                 WHERE `id` = :id"
            );
            $updateReq->execute([
                ':approved_due' => $finalDueDate,
                ':staff_id' => $librarianId,
                ':id' => $renewalRequestId,
            ]);

            // 3. Thông báo cho sinh viên
            $this->emailService->createNotification(
                (int)$req['id_nguoi_dung'],
                'Yêu cầu gia hạn được duyệt',
                "Yêu cầu gia hạn cuốn '{$req['tieu_de']}' đã được duyệt. Hạn trả mới: " . date('d/m/Y', strtotime($finalDueDate)),
                'GiaHan',
                '/profile'
            );

            if (!empty($req['email'])) {
                $title = htmlspecialchars($req['tieu_de'], ENT_QUOTES, 'UTF-8');
                $this->emailService->queueLibraryEmail(
                    $req['email'],
                    $req['ho_ten'] ?? 'Sinh viên',
                    "Duyệt gia hạn sách: {$req['tieu_de']}",
                    "<p>Yêu cầu gia hạn cuốn sách <strong>{$title}</strong> đã được chấp thuận. Hạn trả mới của bạn là: <strong>" . date('d/m/Y', strtotime($finalDueDate)) . "</strong>.</p>",
                    'DuyetGiaHan',
                    $renewalRequestId
                );
            }

            if ($ownsTx) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'renewal_id' => $renewalRequestId,
                'new_due_date' => $finalDueDate,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Cán bộ từ chối yêu cầu gia hạn
     */
    public function rejectRenewal(int $renewalRequestId, int $librarianId, string $reason): array
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            if (empty(trim($reason))) {
                throw new DomainException('Bắt buộc phải cung cấp lý do khi từ chối gia hạn.');
            }

            $req = $this->lockPendingRenewal($renewalRequestId);

            $updateReq = $this->db->prepare(
                "UPDATE `yeu_cau_gia_han` 
                 SET `trang_thai` = 'TuChoi', 
                     `ly_do_tu_choi` = :reason, 
                     `id_can_bo_duyet` = :staff_id, 
                     `thoi_gian_duyet` = NOW() 
                 WHERE `id` = :id"
            );
            $updateReq->execute([
                ':reason' => $reason,
                ':staff_id' => $librarianId,
                ':id' => $renewalRequestId,
            ]);

            $this->emailService->createNotification(
                (int)$req['id_nguoi_dung'],
                'Yêu cầu gia hạn bị từ chối',
                "Yêu cầu gia hạn cuốn '{$req['tieu_de']}' không được chấp thuận. Lý do: {$reason}. Vui lòng trả sách đúng hạn.",
                'GiaHan',
                '/profile'
            );

            if (!empty($req['email'])) {
                $title = htmlspecialchars($req['tieu_de'], ENT_QUOTES, 'UTF-8');
                $safeReason = htmlspecialchars($reason, ENT_QUOTES, 'UTF-8');
                $due = date('d/m/Y', strtotime($req['han_tra_cu']));
                $this->emailService->queueLibraryEmail(
                    $req['email'],
                    $req['ho_ten'] ?? 'Sinh viên',
                    "Từ chối gia hạn sách: {$req['tieu_de']}",
                    "<p>Yêu cầu gia hạn cuốn sách <strong>{$title}</strong> đã bị từ chối.</p><p><strong>Lý do:</strong> {$safeReason}</p><p>Vui lòng hoàn trả sách đúng hạn hiện tại ({$due}).</p>",
                    'TuChoiGiaHan',
                    $renewalRequestId
                );
            }

            if ($ownsTx) {
                $this->db->commit();
            }

            return ['success' => true, 'renewal_id' => $renewalRequestId, 'reason' => $reason];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Phương thức gia hạn cũ (để giữ tương thích 100% với tests/Unit/LibraryBusinessLogicTest.php)
     */
    public function renewBook(int $detailId, int $renewDays = 7): array
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            $stmt = $this->db->prepare(
                "SELECT * FROM `chi_tiet_muon` WHERE `id` = :id FOR UPDATE"
            );
            $stmt->execute([':id' => $detailId]);
            $ctm = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$ctm) {
                throw new DomainException('Không tìm thấy bản ghi mượn sách.');
            }
            if ($ctm['trang_thai'] !== 'DangMuon') {
                throw new DomainException('Chỉ có thể gia hạn cuốn sách đang trong trạng thái mượn.');
            }

            $today = date('Y-m-d');
            if ($ctm['han_tra'] < $today) {
                throw new DomainException('Sách đã quá hạn trả, không thể gia hạn. Vui lòng mang sách đến quầy trả.');
            }

            $note = (string)($ctm['ghi_chu'] ?? '');
            if ((int)$ctm['so_lan_gia_han'] > 0 || str_contains($note, 'DaGiaHan')) {
                throw new DomainException('Cuốn sách này đã được gia hạn 1 lần. Mỗi lượt mượn chỉ được gia hạn tối đa 1 lần.');
            }

            $newDueDate = date('Y-m-d', strtotime($ctm['han_tra'] . " +{$renewDays} days"));
            $update = $this->db->prepare(
                "UPDATE `chi_tiet_muon` 
                 SET `han_tra` = :new_due, 
                     `so_lan_gia_han` = `so_lan_gia_han` + 1, 
                     `thoi_gian_gia_han` = NOW(),
                     `ghi_chu` = CONCAT(COALESCE(`ghi_chu`, ''), ' [DaGiaHan]') 
                 WHERE `id` = :id AND `trang_thai` = 'DangMuon'"
            );
            $update->execute([
                ':new_due' => $newDueDate,
                ':id' => $detailId,
            ]);

            if ($ownsTx) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'detail_id' => $detailId,
                'old_due_date' => $ctm['han_tra'],
                'new_due_date' => $newDueDate,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tạo hồ sơ nhanh cho Giảng viên (chỉ cần họ tên, MSSV để trống)
     */
    public function createLecturerProfile(string $fullName, ?string $email = null, ?string $phone = null): int
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            $cleanName = trim($fullName);
            if (empty($cleanName)) {
                throw new DomainException('Họ và tên giảng viên là bắt buộc.');
            }

            $lecturerEmail = $email ?: ('gv_' . strtolower(bin2hex(random_bytes(4))) . '@fol.ussh.edu.vn');

            // 1. Tạo tài khoản vai trò LECTURER (id_vai_tro = 4)
            $stmtAcc = $this->db->prepare(
                "INSERT INTO `tai_khoan` (`id_vai_tro`, `email`, `trang_thai`, `created_at`)
                 VALUES (4, :email, 'HoatDong', NOW())"
            );
            $stmtAcc->execute([':email' => $lecturerEmail]);
            $userId = (int)$this->db->lastInsertId();

            // 2. Tạo hồ sơ người dùng
            $stmtProfile = $this->db->prepare(
                "INSERT INTO `ho_so_nguoi_dung` (`id_tai_khoan`, `ho_ten`, `so_dien_thoai`, `mssv`, `id_lop`, `gioi_tinh`, `ngay_sinh`)
                 VALUES (:user_id, :name, :phone, NULL, NULL, NULL, NULL)"
            );
            $stmtProfile->execute([
                ':user_id' => $userId,
                ':name' => $cleanName,
                ':phone' => $phone,
            ]);

            if ($ownsTx) {
                $this->db->commit();
            }

            return $userId;
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Thu hồi (Recall) sách đang mượn của sinh viên để ưu tiên cho Giảng viên
     * Bắt buộc phải có lý do, ghi nhận cán bộ hủy, thời điểm hủy và gửi email giải thích cho sinh viên
     */
    public function recallStudentLoanForLecturer(int $loanDetailId, int $librarianId, string $reason): array
    {
        $ownsTx = !$this->db->inTransaction();
        if ($ownsTx) {
            $this->db->beginTransaction();
        }

        try {
            if (empty(trim($reason))) {
                throw new DomainException('Bắt buộc phải nhập lý do khi thu hồi phiếu mượn của sinh viên cho giảng viên.');
            }

            // 1. Khóa và lấy thông tin phiếu mượn
            $stmt = $this->db->prepare(
                "SELECT ctm.*, pm.`id` AS `pm_id`, pm.`ma_phieu`, pm.`id_nguoi_dung`, tk.`email`, hs.`ho_ten`, ds.`tieu_de`
                 FROM `chi_tiet_muon` ctm
                 INNER JOIN `phieu_muon` pm ON ctm.`id_phieu_muon` = pm.`id`
                 INNER JOIN `tai_khoan` tk ON pm.`id_nguoi_dung` = tk.`id_tai_khoan`
                 LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
                 INNER JOIN `cuon_sach` cs ON ctm.`id_cuon_sach` = cs.`id_cuon_sach`
                 INNER JOIN `dau_sach` ds ON cs.`id_dau_sach` = ds.`id_dau_sach`
                 WHERE ctm.`id` = :id FOR UPDATE"
            );
            $stmt->execute([':id' => $loanDetailId]);
            $loan = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$loan) {
                throw new DomainException('Không tìm thấy thông tin lượt mượn.');
            }
            if ($loan['trang_thai'] !== 'DangMuon') {
                throw new DomainException("Chỉ có thể thu hồi sách đang trong trạng thái mượn (Hiện tại: {$loan['trang_thai']}).");
            }

            $userId = (int)$loan['id_nguoi_dung'];
            $copyId = (string)$loan['id_cuon_sach'];
            $bookTitle = (string)$loan['tieu_de'];

            // 2. Cập nhật phiếu mượn và chi tiết mượn
            $updatePm = $this->db->prepare(
                "UPDATE `phieu_muon` 
                 SET `trang_thai` = 'DaHuy', 
                     `ly_do_huy` = :reason, 
                     `id_nguoi_huy` = :staff_id, 
                     `thoi_gian_huy` = NOW() 
                 WHERE `id` = :pm_id"
            );
            $updatePm->execute([
                ':reason' => "[Ưu tiên Giảng viên] " . $reason,
                ':staff_id' => $librarianId,
                ':pm_id' => $loan['pm_id'],
            ]);

            $updateCtm = $this->db->prepare(
                "UPDATE `chi_tiet_muon` 
                 SET `trang_thai` = 'DaTra', 
                     `ngay_tra_thuc_te` = CURDATE(), 
                     `ghi_chu` = CONCAT(COALESCE(`ghi_chu`, ''), ' [Thu hồi ưu tiên Giảng viên: ', :reason, ']')
                 WHERE `id` = :ctm_id"
            );
            $updateCtm->execute([
                ':reason' => $reason,
                ':ctm_id' => $loanDetailId,
            ]);

            // 3. Đưa cuốn sách về SanSang để lập phiếu cho Giảng viên ngay
            $updateCopy = $this->db->prepare(
                "UPDATE `cuon_sach` 
                 SET `trang_thai` = 'SanSang', `ngay_tra_gan_nhat` = NULL, `nguoi_tra_gan_nhat_id` = NULL 
                 WHERE `id_cuon_sach` = :copy_id"
            );
            $updateCopy->execute([':copy_id' => $copyId]);

            // 4. Gửi thông báo khẩn cấp và xếp hàng email cho sinh viên
            $this->emailService->createNotification(
                $userId,
                'Thông báo thu hồi tài liệu ưu tiên công tác đào tạo',
                "Phiếu mượn cuốn '{$bookTitle}' ({$copyId}) được thư viện thu hồi phục vụ công tác giảng dạy ưu tiên. Lý do: {$reason}. Vui lòng mang sách trả lại thư viện sớm nhất.",
                'UuTienGiangVien'
            );

            if (!empty($loan['email'])) {
                $emailBody = "<h3>Thông báo thu hồi tài liệu thư viện</h3>
                              <p>Chào <strong>" . htmlspecialchars($loan['ho_ten'] ?? 'Sinh viên') . "</strong>,</p>
                              <p>Thư viện Khoa Văn học xin thông báo cuốn sách sau đang được thu hồi phục vụ ưu tiên công tác nghiên cứu / giảng dạy của Giảng viên:</p>
                              <ul>
                                <li><strong>Tác phẩm:</strong> " . htmlspecialchars($bookTitle) . "</li>
                                <li><strong>Mã cuốn:</strong> {$copyId}</li>
                                <li><strong>Mã phiếu mượn:</strong> {$loan['ma_phieu']}</li>
                                <li><strong>Lý do từ cán bộ thư viện:</strong> " . htmlspecialchars($reason) . "</li>
                              </ul>
                              <p>Rất mong bạn thông cảm và sắp xếp mang sách đến quầy thư viện hoàn trả trong thời gian sớm nhất.</p>";
                $this->emailService->enqueueEmail(
                    $loan['email'],
                    $loan['ho_ten'] ?? 'Sinh viên',
                    "Thông báo thu hồi tài liệu ưu tiên: {$bookTitle}",
                    $emailBody,
                    'ThuHoiUuTienGiangVien',
                    $loanDetailId
                );
            }

            if ($ownsTx) {
                $this->db->commit();
            }

            return [
                'success' => true,
                'loan_detail_id' => $loanDetailId,
                'copy_id' => $copyId,
                'student_id' => $userId,
                'reason' => $reason,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Gửi thông báo cho toàn bộ sinh viên đã lưu đầu sách vào danh sách yêu thích
     * Khi cuốn sách vừa qua thời gian chờ 30 phút mà chưa ai mượn lại
     */
    public function notifyFavoriteUsers(string $bookTitleId): int
    {
        $stmt = $this->db->prepare(
            "SELECT syt.`id_nguoi_dung`, tk.`email`, hs.`ho_ten`, ds.`tieu_de`
             FROM `sach_yeu_thich` syt
             INNER JOIN `dau_sach` ds ON syt.`id_dau_sach` = ds.`id_dau_sach`
             INNER JOIN `tai_khoan` tk ON syt.`id_nguoi_dung` = tk.`id_tai_khoan`
             LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
             WHERE syt.`id_dau_sach` = :book_id"
        );
        $stmt->execute([':book_id' => $bookTitleId]);
        $users = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $notified = 0;

        foreach ($users as $u) {
            $userId = (int)$u['id_nguoi_dung'];
            $title = $u['tieu_de'];

            $this->emailService->createNotification(
                $userId,
                "Sách yêu thích đã có sẵn: {$title}",
                "Cuốn sách '{$title}' trong danh sách yêu thích của bạn hiện đã sẵn sàng tại thư viện. Bạn có thể gửi yêu cầu giữ sách ngay bây giờ!",
                'YeuThich',
                "/books/{$bookTitleId}"
            );

            if (!empty($u['email'])) {
                $this->emailService->enqueueEmail(
                    $u['email'],
                    $u['ho_ten'] ?? 'Bạn đọc',
                    "Sách yêu thích đã sẵn sàng: {$title}",
                    "<p>Cuốn sách <strong>{$title}</strong> bạn quan tâm hiện đã có sẵn tại Thư viện FoL. Hãy đăng nhập và yêu cầu giữ sách ngay!</p>",
                    'ThongBaoYeuThich',
                    $userId
                );
            }
            $notified++;
        }

        return $notified;
    }
}
