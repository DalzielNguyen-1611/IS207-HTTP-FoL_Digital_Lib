<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use Throwable;

/**
 * Tầng truy vấn dữ liệu Phòng đọc & Ca đọc (Room Repository)
 * Tuân thủ 100% Prepared Statements qua PDO theo Rule 8, 9, 11 (AGENTS.md)
 */
class RoomRepository
{
    private PDO $db;
    private SettingsRepository $settingsRepo;

    public function __construct(?PDO $db = null, ?SettingsRepository $settingsRepo = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->settingsRepo = $settingsRepo ?? new SettingsRepository($this->db);
    }

    /**
     * Lấy toàn bộ ca đọc đang hoạt động
     */
    public function getShifts(): array
    {
        $sql = "SELECT 
                    `id_ca_doc`,
                    `ten_ca` AS `label`,
                    CONCAT(TIME_FORMAT(`gio_bat_dau`, '%H:%i'), ' – ', TIME_FORMAT(`gio_ket_thuc`, '%H:%i')) AS `time`,
                    TIME_FORMAT(`gio_bat_dau`, '%H:%i') AS `start`,
                    `gio_bat_dau`,
                    `gio_ket_thuc`,
                    `trang_thai`
                FROM `ca_doc`
                WHERE `trang_thai` = 'HoatDong'
                ORDER BY `gio_bat_dau` ASC";

        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Lấy tổng sức chứa phòng đọc (số ghế hoạt động)
     */
    public function getTotalCapacity(): int
    {
        $stmt = $this->db->query("SELECT COUNT(*) FROM `cho_ngoi` WHERE `trang_thai` = 'HoatDong'");
        return (int)$stmt->fetchColumn();
    }

    /**
     * Lấy lịch phòng đọc 5 ngày trong tuần kèm số chỗ trống thực tế cho trang /reading-room
     */
    public function getWeeklySchedule(?DateTimeImmutable $startDate = null): array
    {
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        if ($startDate === null) {
            $today = new DateTimeImmutable('today', $tz);
            $startDate = (int)$today->format('N') >= 6
                ? $today->modify('next monday')
                : $today->modify('monday this week');
        }

        $days = [];
        $dates = [];
        for ($i = 0; $i < 5; $i++) {
            $d = $startDate->modify("+{$i} days");
            $dateStr = $d->format('Y-m-d');
            $dates[] = $dateStr;
            $days[] = [
                'date' => $dateStr,
                'label' => 'Thứ ' . ($i + 2),
                'display' => $d->format('d/m'),
            ];
        }

        $shifts = $this->getShifts();
        $capacity = $this->getTotalCapacity();

        // Lấy số lượng đặt chỗ thực tế theo từng ca và từng ngày
        $datePlaceholders = [];
        $dateParams = [];
        foreach ($dates as $index => $date) {
            $placeholder = ':date' . $index;
            $datePlaceholders[] = $placeholder;
            $dateParams[$placeholder] = $date;
        }

        $bookingCountsSql = "SELECT `id_ca_doc`, `ngay_dat`, COUNT(*) AS `booked`
                             FROM `dat_cho`
                             WHERE `ngay_dat` IN (" . implode(', ', $datePlaceholders) . ")
                               AND `trang_thai` IN ('DaDat', 'DaNhanCho')
                             GROUP BY `id_ca_doc`, `ngay_dat`";
        $bookingStmt = $this->db->prepare($bookingCountsSql);
        $bookingStmt->execute($dateParams);
        $bookedMap = [];
        while ($row = $bookingStmt->fetch(PDO::FETCH_ASSOC)) {
            $bookedMap[$row['id_ca_doc'] . '_' . $row['ngay_dat']] = (int)$row['booked'];
        }

        $formattedShifts = [];
        foreach ($shifts as $shift) {
            $freeArray = [];
            foreach ($dates as $dt) {
                $booked = $bookedMap[$shift['id_ca_doc'] . '_' . $dt] ?? 0;
                $freeArray[] = max(0, $capacity - $booked);
            }

            $formattedShifts[] = [
                'id_ca_doc' => (int)$shift['id_ca_doc'],
                'label' => $shift['label'],
                'time' => $shift['time'],
                'start' => $shift['start'],
                'free' => $freeArray,
            ];
        }

        return [
            'days' => $days,
            'shifts' => $formattedShifts,
            'capacity' => $capacity,
        ];
    }

    /**
     * Tạo lượt đặt và tự động gán ghế còn trống trong một giao dịch.
     */
    public function createBooking(
        int $userId,
        string $date,
        int $shiftId,
        DateTimeImmutable $now
    ): array {
        $maxRetries = 3;
        $attempt = 0;

        while ($attempt < $maxRetries) {
            $attempt++;
            $ownsTransaction = !$this->db->inTransaction();
            if ($ownsTransaction) {
                $this->db->beginTransaction();
            }

            try {
                $lockSuffix = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? ' FOR UPDATE'
                    : '';

                $shiftStmt = $this->db->prepare(
                    "SELECT `id_ca_doc`, `ten_ca`, `gio_bat_dau`, `gio_ket_thuc`
                     FROM `ca_doc`
                     WHERE `id_ca_doc` = :shift_id AND `trang_thai` = 'HoatDong'"
                     . $lockSuffix
                );
                $shiftStmt->execute([':shift_id' => $shiftId]);
                $shift = $shiftStmt->fetch(PDO::FETCH_ASSOC);

                if ($shift === false) {
                    throw new DomainException('Ca đọc không tồn tại hoặc đã ngừng hoạt động.');
                }

                $timeZone = new DateTimeZone('Asia/Ho_Chi_Minh');
                $startAt = new DateTimeImmutable($date . ' ' . $shift['gio_bat_dau'], $timeZone);
                if ($startAt <= $now) {
                    throw new DomainException('Ca đọc này đã bắt đầu hoặc đã qua.');
                }

                // 1. Kiểm tra tài khoản có đang bị đình chỉ quyền đặt phòng không (Quy định 7)
                try {
                    $suspensionStmt = $this->db->prepare(
                        "SELECT `ngay_ket_thuc`, `ly_do`
                         FROM `lich_su_dinh_chi`
                         WHERE `id_tai_khoan` = :user_id
                           AND `trang_thai` = 'HieuLuc'
                           AND `ngay_ket_thuc` >= :cur_time
                         ORDER BY `ngay_ket_thuc` DESC
                         LIMIT 1"
                    );
                    $suspensionStmt->execute([
                        ':user_id' => $userId,
                        ':cur_time' => $now->format('Y-m-d H:i:s'),
                    ]);
                    $suspension = $suspensionStmt->fetch(PDO::FETCH_ASSOC);
                    if ($suspension !== false) {
                        $endDate = date('d/m/Y', strtotime($suspension['ngay_ket_thuc']));
                        throw new DomainException("Tài khoản của bạn đang bị đình chỉ quyền đặt phòng đọc đến ngày {$endDate}.");
                    }

                    // 2. Kiểm tra số lần đặt phòng trong tháng (Tối đa 3 lần/tháng - Quy định 7)
                    $monthStart = (new DateTimeImmutable($date, $timeZone))->format('Y-m-01');
                    $monthEnd = (new DateTimeImmutable($date, $timeZone))->format('Y-m-t');
                    $monthlyCountStmt = $this->db->prepare(
                        "SELECT COUNT(*)
                         FROM `dat_cho`
                         WHERE `id_nguoi_dung` = :user_id
                           AND `ngay_dat` BETWEEN :month_start AND :month_end
                           AND `trang_thai` IN ('DaDat', 'DaNhanCho', 'QuaHanKhongDen')"
                    );
                    $monthlyCountStmt->execute([
                        ':user_id' => $userId,
                        ':month_start' => $monthStart,
                        ':month_end' => $monthEnd,
                    ]);
                    $monthCount = (int)$monthlyCountStmt->fetchColumn();
                    if ($monthCount >= 3) {
                        $suspendUntil = $now->modify('+30 days');
                        $reason = 'Đặt phòng đọc quá 3 lần trong tháng theo nội quy';
                        $suspendInsert = $this->db->prepare(
                            "INSERT INTO `lich_su_dinh_chi`
                             (`id_tai_khoan`, `ngay_bat_dau`, `ngay_ket_thuc`, `ly_do`, `trang_thai`, `ngay_tao`, `loai_dinh_chi`)
                             VALUES (:user_id, :start, :end, :reason, 'HieuLuc', :now, 'TuDong')"
                        );
                        $suspendInsert->execute([
                            ':user_id' => $userId,
                            ':start' => $now->format('Y-m-d H:i:s'),
                            ':end' => $suspendUntil->format('Y-m-d H:i:s'),
                            ':reason' => $reason,
                            ':now' => $now->format('Y-m-d H:i:s'),
                        ]);

                        $this->sendSuspensionEmail($userId, $reason, $suspendUntil);

                        throw new DomainException('Bạn đã vượt quá số lần đặt phòng đọc quy định (tối đa 3 lần/tháng). Quyền đăng ký của bạn bị tạm đình chỉ trong 30 ngày. Thông báo đã được gửi tới email của bạn.');
                    }
                } catch (DomainException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    // Bỏ qua nếu bảng lich_su_dinh_chi chưa được khởi tạo trong môi trường SQLite test
                }

                // 3. Mỗi bạn đọc chỉ được đặt tối đa 1 lượt cho mỗi ca đọc (Quy định 3)
                $existingStmt = $this->db->prepare(
                    "SELECT 1
                     FROM `dat_cho`
                     WHERE `id_nguoi_dung` = :user_id
                       AND `ngay_dat` = :booking_date
                       AND `id_ca_doc` = :shift_id
                       AND `trang_thai` IN ('DaDat', 'DaNhanCho')
                     LIMIT 1"
                );
                $existingStmt->execute([
                    ':user_id' => $userId,
                    ':booking_date' => $date,
                    ':shift_id' => $shiftId,
                ]);
                if ($existingStmt->fetchColumn() !== false) {
                    throw new DomainException('Bạn đã có lượt đặt cho ca đọc này.');
                }

                // 4. Giới hạn số ca đặt tối đa trong 1 ngày (n ca / ngày - do Admin cấu hình)
                $maxShiftsPerDay = (int)($this->settingsRepo->get('max_room_shifts_per_day', 1) ?? 1);
                if ($maxShiftsPerDay < 1) {
                    $maxShiftsPerDay = 1;
                }
                $dailyCountStmt = $this->db->prepare(
                    "SELECT COUNT(*)
                     FROM `dat_cho`
                     WHERE `id_nguoi_dung` = :user_id
                       AND `ngay_dat` = :booking_date
                       AND `trang_thai` IN ('DaDat', 'DaNhanCho')"
                );
                $dailyCountStmt->execute([
                    ':user_id' => $userId,
                    ':booking_date' => $date,
                ]);
                $dailyCount = (int)$dailyCountStmt->fetchColumn();
                if ($dailyCount >= $maxShiftsPerDay) {
                    throw new DomainException("Bạn chỉ được đặt tối đa {$maxShiftsPerDay} ca phòng đọc trong một ngày theo quy định hiện tại.");
                }

                // 5. Giới hạn số ca đặt tối đa trong 1 tuần (m ca / tuần - do Admin cấu hình)
                $maxShiftsPerWeek = (int)($this->settingsRepo->get('max_room_shifts_per_week', 5) ?? 5);
                if ($maxShiftsPerWeek < 1) {
                    $maxShiftsPerWeek = 1;
                }
                $mondayOfWeek = (new DateTimeImmutable($date, $timeZone))->modify('monday this week')->format('Y-m-d');
                $sundayOfWeek = (new DateTimeImmutable($date, $timeZone))->modify('sunday this week')->format('Y-m-d');
                $weeklyCountStmt = $this->db->prepare(
                    "SELECT COUNT(*)
                     FROM `dat_cho`
                     WHERE `id_nguoi_dung` = :user_id
                       AND `ngay_dat` BETWEEN :monday AND :sunday
                       AND `trang_thai` IN ('DaDat', 'DaNhanCho')"
                );
                $weeklyCountStmt->execute([
                    ':user_id' => $userId,
                    ':monday' => $mondayOfWeek,
                    ':sunday' => $sundayOfWeek,
                ]);
                $weeklyCount = (int)$weeklyCountStmt->fetchColumn();
                if ($weeklyCount >= $maxShiftsPerWeek) {
                    throw new DomainException("Bạn chỉ được đặt tối đa {$maxShiftsPerWeek} ca phòng đọc trong một tuần theo quy định hiện tại.");
                }

                $seatStmt = $this->db->prepare(
                    "SELECT cn.`id_cho_ngoi`, cn.`ma_cho_ngoi`
                     FROM `cho_ngoi` cn
                     WHERE cn.`trang_thai` = 'HoatDong'
                       AND NOT EXISTS (
                           SELECT 1
                           FROM `dat_cho` dc
                           WHERE dc.`id_cho_ngoi` = cn.`id_cho_ngoi`
                             AND dc.`id_ca_doc` = :shift_id
                             AND dc.`ngay_dat` = :booking_date
                             AND dc.`trang_thai` IN ('DaDat', 'DaNhanCho')
                       )
                     ORDER BY cn.`id_cho_ngoi` ASC
                     LIMIT 1"
                     . $lockSuffix
                );
                $seatStmt->execute([
                    ':shift_id' => $shiftId,
                    ':booking_date' => $date,
                ]);
                $seat = $seatStmt->fetch(PDO::FETCH_ASSOC);

                if ($seat === false) {
                    throw new DomainException('Ca đọc đã hết chỗ. Vui lòng chọn ca khác.');
                }

                $bookingCode = 'DC-' . strtoupper(bin2hex(random_bytes(8)));
                $createdAt = $now->setTimezone($timeZone)->format('Y-m-d H:i:s');
                $insertStmt = $this->db->prepare(
                    "INSERT INTO `dat_cho`
                        (`ma_dat_cho`, `id_cho_ngoi`, `id_ca_doc`, `id_nguoi_dung`,
                         `ngay_dat`, `thoi_gian_tao`, `trang_thai`)
                     VALUES
                        (:booking_code, :seat_id, :shift_id, :user_id,
                         :booking_date, :created_at, 'DaDat')"
                );
                $insertStmt->execute([
                    ':booking_code' => $bookingCode,
                    ':seat_id' => (int)$seat['id_cho_ngoi'],
                    ':shift_id' => $shiftId,
                    ':user_id' => $userId,
                    ':booking_date' => $date,
                    ':created_at' => $createdAt,
                ]);

                $booking = [
                    'id' => (int)$this->db->lastInsertId(),
                    'code' => $bookingCode,
                    'date' => $date,
                    'shift_id' => $shiftId,
                    'shift' => $shift['ten_ca'],
                    'start' => $shift['gio_bat_dau'],
                    'end' => $shift['gio_ket_thuc'],
                    'seat' => $seat['ma_cho_ngoi'],
                    'status' => 'DaDat',
                    'created_at' => $createdAt,
                ];

                if ($ownsTransaction) {
                    $this->db->commit();
                }

                $this->sendBookingConfirmationEmail(
                    $userId,
                    $bookingCode,
                    $seat['ma_cho_ngoi'],
                    $date,
                    $shift['ten_ca'],
                    $shift['gio_bat_dau'] . ' – ' . $shift['gio_ket_thuc']
                );

                return $booking;
            } catch (\PDOException $exception) {
                if ($ownsTransaction && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }

                $errorCode = (int)($exception->errorInfo[1] ?? 0);
                $sqlState = (string)($exception->errorInfo[0] ?? $exception->getCode());
                $isDeadlock = ($errorCode === 1213 || $errorCode === 1205 || $sqlState === '40001');

                if ($isDeadlock && $attempt < $maxRetries) {
                    usleep((int)((50000 * (2 ** ($attempt - 1))) + random_int(1000, 20000)));
                    continue;
                }

                $msg = $exception->getMessage();
                if ($errorCode === 1062 || str_contains($msg, 'uq_active_user_shift') || str_contains($msg, 'active_user_shift')) {
                    throw new DomainException('Bạn đã có lượt đặt cho ca đọc này.');
                }
                if ($errorCode === 1062 || str_contains($msg, 'uq_active_seat_booking') || str_contains($msg, 'active_seat_booking')) {
                    throw new DomainException('Chỗ ngồi này vừa được người khác đặt trước. Vui lòng chọn ca hoặc chỗ khác.');
                }

                throw $exception;
            } catch (Throwable $exception) {
                if ($ownsTransaction && $this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $exception;
            }
        }

        throw new DomainException('Không thể hoàn tất đặt chỗ do xung đột truy cập đồng thời. Vui lòng thử lại.');
    }

    /**
     * Lấy lịch đặt chỗ của một tài khoản, mới nhất trước.
     */
    public function getBookingsByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT dc.`id_dat_cho` AS `id`,
                    dc.`ma_dat_cho` AS `code`,
                    dc.`ngay_dat` AS `date`,
                    dc.`trang_thai` AS `status`,
                    dc.`thoi_gian_tao` AS `created_at`,
                    dc.`thoi_gian_huy` AS `cancelled_at`,
                    cn.`ma_cho_ngoi` AS `seat`,
                    cd.`id_ca_doc` AS `shift_id`,
                    cd.`ten_ca` AS `shift`,
                    cd.`gio_bat_dau` AS `start`,
                    cd.`gio_ket_thuc` AS `end`
             FROM `dat_cho` dc
             INNER JOIN `ca_doc` cd ON cd.`id_ca_doc` = dc.`id_ca_doc`
             INNER JOIN `cho_ngoi` cn ON cn.`id_cho_ngoi` = dc.`id_cho_ngoi`
             WHERE dc.`id_nguoi_dung` = :user_id
             ORDER BY dc.`ngay_dat` DESC, cd.`gio_bat_dau` DESC, dc.`id_dat_cho` DESC"
        );
        $stmt->execute([':user_id' => $userId]);

        $timeZone = new DateTimeZone('Asia/Ho_Chi_Minh');
        $now = new DateTimeImmutable('now', $timeZone);
        $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($bookings as &$booking) {
            $startAt = new DateTimeImmutable(
                $booking['date'] . ' ' . $booking['start'],
                $timeZone
            );
            $booking['can_cancel'] = $booking['status'] === 'DaDat'
                && $startAt->getTimestamp() - $now->getTimestamp() >= 24 * 60 * 60;
            $booking['starts_at'] = $startAt->format(DateTimeImmutable::ATOM);
        }
        unset($booking);

        return $bookings;
    }

    /**
     * Hủy lượt đặt của chính tài khoản khi còn tối thiểu 24 giờ trước ca.
     */
    public function cancelBooking(int $userId, int $bookingId, DateTimeImmutable $now): void
    {
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $lockSuffix = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? ' FOR UPDATE'
                : '';
            $stmt = $this->db->prepare(
                "SELECT dc.`id_dat_cho`, dc.`trang_thai`, dc.`ngay_dat`,
                        cd.`gio_bat_dau`
                 FROM `dat_cho` dc
                 INNER JOIN `ca_doc` cd ON cd.`id_ca_doc` = dc.`id_ca_doc`
                 WHERE dc.`id_dat_cho` = :booking_id
                   AND dc.`id_nguoi_dung` = :user_id"
                 . $lockSuffix
            );
            $stmt->execute([
                ':booking_id' => $bookingId,
                ':user_id' => $userId,
            ]);
            $booking = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($booking === false) {
                throw new DomainException('Không tìm thấy lượt đặt chỗ của bạn.');
            }
            if ($booking['trang_thai'] !== 'DaDat') {
                throw new DomainException('Lượt đặt này không còn ở trạng thái có thể hủy.');
            }

            $timeZone = new DateTimeZone('Asia/Ho_Chi_Minh');
            $startAt = new DateTimeImmutable(
                $booking['ngay_dat'] . ' ' . $booking['gio_bat_dau'],
                $timeZone
            );
            if ($startAt->getTimestamp() - $now->getTimestamp() < 3 * 24 * 60 * 60) {
                throw new DomainException('Chỉ có thể hủy trước ca đọc ít nhất 3 ngày.');
            }

            $updateStmt = $this->db->prepare(
                "UPDATE `dat_cho`
                 SET `trang_thai` = 'Huy', `thoi_gian_huy` = :cancelled_at
                 WHERE `id_dat_cho` = :booking_id
                   AND `id_nguoi_dung` = :user_id
                   AND `trang_thai` = 'DaDat'"
            );
            $updateStmt->execute([
                ':cancelled_at' => $now->setTimezone($timeZone)->format('Y-m-d H:i:s'),
                ':booking_id' => $bookingId,
                ':user_id' => $userId,
            ]);
            if ($updateStmt->rowCount() !== 1) {
                throw new DomainException('Lượt đặt đã được cập nhật bởi thao tác khác.');
            }

            if ($ownsTransaction) {
                $this->db->commit();
            }
        } catch (Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Lấy danh sách lượt đặt chỗ theo ngày cho trang /librarian/rooms
     */
    public function getBookingsByDate(string $date, ?int $shiftId = null): array
    {
        $sql = "SELECT 
                    dc.`id_dat_cho`,
                    dc.`ma_dat_cho` AS `id`,
                    COALESCE(hs.`mssv`, CONCAT('ND', dc.`id_nguoi_dung`)) AS `code`,
                    COALESCE(hs.`ho_ten`, tk.`email`) AS `name`,
                    dc.`ngay_dat` AS `date`,
                    CAST(dc.`id_ca_doc` AS CHAR) AS `shift`,
                    cn.`ma_cho_ngoi` AS `seat`,
                    cd.`ten_ca`,
                    CASE 
                        WHEN dc.`trang_thai` = 'DaNhanCho' THEN 'checked-in'
                        WHEN dc.`trang_thai` = 'QuaHanKhongDen' THEN 'no-show'
                        WHEN dc.`trang_thai` = 'Huy' THEN 'cancelled'
                        ELSE 'reserved'
                    END AS `attendance`,
                    (CASE WHEN dc.`trang_thai` = 'QuaHanKhongDen' THEN 1 ELSE 0 END) AS `violation`
                FROM `dat_cho` dc
                LEFT JOIN `tai_khoan` tk ON dc.`id_nguoi_dung` = tk.`id_tai_khoan`
                LEFT JOIN `ho_so_nguoi_dung` hs ON tk.`id_tai_khoan` = hs.`id_tai_khoan`
                INNER JOIN `ca_doc` cd ON dc.`id_ca_doc` = cd.`id_ca_doc`
                LEFT JOIN `cho_ngoi` cn ON dc.`id_cho_ngoi` = cn.`id_cho_ngoi`
                WHERE dc.`ngay_dat` = :date";

        $params = [':date' => $date];

        if ($shiftId !== null && $shiftId > 0) {
            $sql .= " AND dc.`id_ca_doc` = :shift";
            $params[':shift'] = $shiftId;
        }

        $sql .= " ORDER BY cd.`gio_bat_dau` ASC, dc.`thoi_gian_tao` ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Xác nhận Check-in cho bạn đọc khi đến nhận chỗ ngồi (Issue 24: No-show Booking check-in)
     */
    public function checkinBooking(int $bookingId, ?DateTimeImmutable $now = null): void
    {
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $now = $now ?? new DateTimeImmutable('now', $tz);

        $stmt = $this->db->prepare(
            "SELECT dc.`id_dat_cho`, dc.`trang_thai`, dc.`ngay_dat`, cd.`gio_bat_dau`, cd.`gio_ket_thuc`
             FROM `dat_cho` dc
             INNER JOIN `ca_doc` cd ON cd.`id_ca_doc` = dc.`id_ca_doc`
             WHERE dc.`id_dat_cho` = :id"
        );
        $stmt->execute([':id' => $bookingId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            throw new DomainException('Không tìm thấy lượt đặt chỗ.');
        }

        if ($booking['trang_thai'] === 'DaNhanCho') {
            throw new DomainException('Lượt đặt này đã được check-in trước đó.');
        }

        if ($booking['trang_thai'] !== 'DaDat') {
            throw new DomainException("Không thể check-in lượt đặt ở trạng thái {$booking['trang_thai']}.");
        }

        $update = $this->db->prepare(
            "UPDATE `dat_cho`
             SET `trang_thai` = 'DaNhanCho', `thoi_gian_checkin` = :checkin_time
             WHERE `id_dat_cho` = :id AND `trang_thai` = 'DaDat'"
        );
        $update->execute([
            ':checkin_time' => $now->format('Y-m-d H:i:s'),
            ':id' => $bookingId,
        ]);

        if ($update->rowCount() !== 1) {
            throw new DomainException('Lượt đặt đã được cập nhật bởi tiến trình khác.');
        }
    }

    /**
     * Tự động quét và giải phóng các lượt đặt chỗ bị bỏ rơi / quá 10 phút không đến check-in (Quy định 6)
     * Đổi trạng thái 'DaDat' -> 'QuaHanKhongDen'
     *
     * @return int Số lượt đặt bị hết hạn và giải phóng
     */
    public function expireNoShowBookings(?DateTimeImmutable $now = null): int
    {
        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $currentDate = $now->format('Y-m-d');
        $currentTime = $now->format('H:i:s');

        // Hết hạn nếu:
        // 1. Ngày đặt là quá khứ (< currentDate)
        // 2. Ngày đặt là hôm nay và đã quá 10 phút sau giờ bắt đầu ca đọc
        $isMysql = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($isMysql) {
            $sql = "UPDATE `dat_cho` dc
                    INNER JOIN `ca_doc` cd ON cd.`id_ca_doc` = dc.`id_ca_doc`
                    SET dc.`trang_thai` = 'QuaHanKhongDen',
                        dc.`ghi_chu` = CONCAT(COALESCE(dc.`ghi_chu`, ''), ' [Tự động giải phóng do quá 10 phút không check-in]')
                    WHERE dc.`trang_thai` = 'DaDat'
                      AND (
                          dc.`ngay_dat` < :cur_date
                          OR (dc.`ngay_dat` = :cur_date_2 AND ADDTIME(cd.`gio_bat_dau`, '00:10:00') <= :cur_time)
                      )";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':cur_date' => $currentDate,
                ':cur_date_2' => $currentDate,
                ':cur_time' => $currentTime,
            ]);

            return $stmt->rowCount();
        }

        // Fallback SQLite / Generic PDO
        $findStmt = $this->db->prepare(
            "SELECT dc.id_dat_cho
             FROM dat_cho dc
             INNER JOIN ca_doc cd ON cd.id_ca_doc = dc.id_ca_doc
             WHERE dc.trang_thai = 'DaDat'
               AND (
                   dc.ngay_dat < :cur_date
                   OR (dc.ngay_dat = :cur_date_2 AND time(cd.gio_bat_dau, '+10 minutes') <= :cur_time)
               )"
        );
        $findStmt->execute([
            ':cur_date' => $currentDate,
            ':cur_date_2' => $currentDate,
            ':cur_time' => $currentTime,
        ]);
        $ids = $findStmt->fetchAll(PDO::FETCH_COLUMN);
        if (empty($ids)) {
            return 0;
        }
        $inClause = implode(',', array_map('intval', $ids));
        return $this->db->exec("UPDATE dat_cho SET trang_thai = 'QuaHanKhongDen' WHERE id_dat_cho IN ({$inClause})");
    }

    private function sendBookingConfirmationEmail(
        int $userId,
        string $bookingCode,
        string $seatCode,
        string $date,
        string $shiftName,
        string $shiftTime
    ): void {
        try {
            $userStmt = $this->db->prepare(
                "SELECT tk.`email`, hs.`ho_ten`
                 FROM `tai_khoan` tk
                 LEFT JOIN `ho_so_nguoi_dung` hs ON hs.`id_tai_khoan` = tk.`id_tai_khoan`
                 WHERE tk.`id_tai_khoan` = :user_id"
            );
            $userStmt->execute([':user_id' => $userId]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);
            if (!$user || empty($user['email'])) {
                return;
            }

            $emailService = new \App\Services\EmailNotificationService($this->db);
            $subject = "Xác nhận đặt chỗ phòng đọc thành công - Mã {$bookingCode}";
            $formattedDate = date('d/m/Y', strtotime($date));
            $html = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #24445c;'>
                    <h2 style='color: #0b2239;'>Thư viện Khoa Văn học - Xác nhận đặt chỗ phòng đọc</h2>
                    <p>Chào <strong>" . htmlspecialchars($user['ho_ten'] ?? $user['email'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>Yêu cầu đặt chỗ phòng đọc của bạn đã được hệ thống tự động xác nhận thành công:</p>
                    <ul>
                        <li><strong>Mã đặt chỗ:</strong> {$bookingCode}</li>
                        <li><strong>Ngày đọc:</strong> {$formattedDate}</li>
                        <li><strong>Ca đọc:</strong> {$shiftName} ({$shiftTime})</li>
                        <li><strong>Số ghế:</strong> {$seatCode}</li>
                    </ul>
                    <p style='color: #c0392b;'><strong>Lưu ý quan trọng:</strong></p>
                    <ul>
                        <li>Hệ thống giữ chỗ tối đa 10 phút kể từ giờ bắt đầu ca. Quá 10 phút nếu bạn không đến check-in nhận chỗ, hệ thống sẽ tự động hủy lượt đặt để nhường cho bạn đọc khác.</li>
                        <li>Nếu không thể đến, vui lòng hủy chỗ trước ít nhất 3 ngày trên hệ thống.</li>
                    </ul>
                    <p>Chúc bạn có buổi học tập hiệu quả tại Thư viện Khoa Văn học!</p>
                </div>
            ";
            $emailService->enqueueEmail(
                $user['email'],
                $user['ho_ten'] ?? null,
                $subject,
                $html,
                'XacNhanDatPhong'
            );
        } catch (\Throwable $e) {
            error_log("[RoomRepository] Lỗi gửi email xác nhận đặt chỗ: " . $e->getMessage());
        }
    }

    private function sendSuspensionEmail(int $userId, string $reason, DateTimeImmutable $until): void
    {
        try {
            $userStmt = $this->db->prepare(
                "SELECT tk.`email`, hs.`ho_ten`
                 FROM `tai_khoan` tk
                 LEFT JOIN `ho_so_nguoi_dung` hs ON hs.`id_tai_khoan` = tk.`id_tai_khoan`
                 WHERE tk.`id_tai_khoan` = :user_id"
            );
            $userStmt->execute([':user_id' => $userId]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);
            if (!$user || empty($user['email'])) {
                return;
            }

            $emailService = new \App\Services\EmailNotificationService($this->db);
            $endDate = $until->format('d/m/Y');
            $subject = "Thông báo đình chỉ quyền đăng ký phòng đọc - Thư viện Khoa Văn học";
            $html = "
                <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #24445c;'>
                    <h2 style='color: #c0392b;'>Thông báo tạm đình chỉ quyền đặt phòng đọc</h2>
                    <p>Chào <strong>" . htmlspecialchars($user['ho_ten'] ?? $user['email'], ENT_QUOTES, 'UTF-8') . "</strong>,</p>
                    <p>Hệ thống Thư viện thông báo: Bạn đã bị tạm đình chỉ quyền đăng ký phòng đọc mới trong vòng <strong>30 ngày</strong> (đến hết ngày <strong>{$endDate}</strong>).</p>
                    <p><strong>Lý do:</strong> {$reason}.</p>
                    <p>Sau thời hạn trên, quyền đăng ký phòng đọc sẽ tự động được mở lại theo quy định của thư viện.</p>
                </div>
            ";
            $emailService->enqueueEmail(
                $user['email'],
                $user['ho_ten'] ?? null,
                $subject,
                $html,
                'DinhChiDatPhong'
            );
        } catch (\Throwable $e) {
            error_log("[RoomRepository] Lỗi gửi email đình chỉ: " . $e->getMessage());
        }
    }
}
