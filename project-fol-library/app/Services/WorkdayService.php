<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\SettingsRepository;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * Dịch vụ tính toán Ngày làm việc (Workdays) và Hạn mượn/giữ tài liệu
 * - Bỏ qua Thứ 7, Chủ nhật và các ngày nghỉ lễ Việt Nam trong bảng `ngay_nghi_le`
 * - Giữ nguyên giờ:phút:giây khi tính thời hạn giữ sách
 * - Chuyển hạn trả sách rơi vào Thứ 7 / CN về Thứ 6 liền trước
 */
class WorkdayService
{
    private SettingsRepository $settingsRepo;

    public function __construct(?SettingsRepository $settingsRepo = null)
    {
        $this->settingsRepo = $settingsRepo ?? new SettingsRepository();
    }

    /**
     * Cộng thêm N ngày làm việc vào thời điểm bắt đầu
     * Không tính Thứ 7, Chủ nhật và ngày nghỉ lễ
     * Giữ nguyên giờ:phút:giây tương ứng
     */
    public function addWorkdays(DateTimeInterface $start, int $workdays): DateTimeImmutable
    {
        $current = DateTimeImmutable::createFromInterface($start);
        $added = 0;

        while ($added < $workdays) {
            $current = $current->modify('+1 day');
            if ($this->isWorkday($current)) {
                $added++;
            }
        }

        return $current;
    }

    /**
     * Kiểm tra một ngày có phải là ngày làm việc hợp lệ (không phải T7, CN và không phải Lễ)
     */
    public function isWorkday(DateTimeInterface $date): bool
    {
        $dayOfWeek = (int)$date->format('N'); // 1 (Thứ 2) -> 7 (Chủ nhật)
        if ($dayOfWeek >= 6) {
            return false; // Thứ 7 hoặc Chủ nhật
        }

        $ymd = $date->format('Y-m-d');
        if ($this->settingsRepo->isHoliday($ymd)) {
            return false;
        }

        return true;
    }

    /**
     * Điều chỉnh ngày hạn trả nếu rơi vào cuối tuần:
     * - Thứ 7: Lùi về Thứ 6 trước đó (-1 ngày)
     * - Chủ nhật: Lùi về Thứ 6 trước đó (-2 ngày)
     */
    public function adjustDueDateWeekend(DateTimeInterface $date): DateTimeImmutable
    {
        $current = DateTimeImmutable::createFromInterface($date);
        $dayOfWeek = (int)$current->format('N');

        if ($dayOfWeek === 6) {
            // Thứ 7 -> lùi về Thứ 6
            $current = $current->modify('-1 day');
        } elseif ($dayOfWeek === 7) {
            // Chủ nhật -> lùi về Thứ 6
            $current = $current->modify('-2 days');
        }

        return $current;
    }

    /**
     * Kiểm tra ngày đã chọn có rơi vào Thứ 7 hoặc Chủ nhật không
     */
    public function isWeekend(DateTimeInterface $date): bool
    {
        $dayOfWeek = (int)$date->format('N');
        return $dayOfWeek >= 6;
    }
}

