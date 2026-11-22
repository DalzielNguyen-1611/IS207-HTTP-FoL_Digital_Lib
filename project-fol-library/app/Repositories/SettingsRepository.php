<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

/**
 * Quản lý Cấu hình nghiệp vụ và Danh mục ngày nghỉ lễ Việt Nam
 */
class SettingsRepository
{
    private PDO $db;
    private static array $cache = [];

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Lấy giá trị cấu hình theo khóa
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, self::$cache)) {
            return self::$cache[$key];
        }

        try {
            $stmt = $this->db->prepare("SELECT `gia_tri`, `kieu_du_lieu` FROM `cai_dat_he_thong` WHERE `khoa` = :key");
            $stmt->execute([':key' => $key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                return $default;
            }

            $val = $this->castValue($row['gia_tri'], $row['kieu_du_lieu'] ?? 'string');
            self::$cache[$key] = $val;
            return $val;
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * Cập nhật giá trị cấu hình
     */
    public function set(string $key, mixed $value): bool
    {
        try {
            $valStr = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string)$value;
            $isMysql = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            if ($isMysql) {
                $stmt = $this->db->prepare(
                    "INSERT INTO `cai_dat_he_thong` (`khoa`, `gia_tri`, `updated_at`) 
                     VALUES (:key, :val, NOW())
                     ON DUPLICATE KEY UPDATE `gia_tri` = VALUES(`gia_tri`), `updated_at` = NOW()"
                );
            } else {
                $stmt = $this->db->prepare(
                    "INSERT INTO `cai_dat_he_thong` (`khoa`, `gia_tri`, `updated_at`) 
                     VALUES (:key, :val, datetime('now'))
                     ON CONFLICT(`khoa`) DO UPDATE SET `gia_tri` = excluded.`gia_tri`, `updated_at` = datetime('now')"
                );
            }
            $success = $stmt->execute([':key' => $key, ':val' => $valStr]);

            if ($success) {
                self::$cache[$key] = $value;
            }

            return $success;
        } catch (\Throwable $e) {
            error_log('[SettingsRepository::set] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Xóa cache bộ nhớ của cấu hình
     */
    public static function clearCache(?string $key = null): void
    {
        if ($key === null) {
            self::$cache = [];
        } else {
            unset(self::$cache[$key]);
        }
    }

    /**
     * Lấy toàn bộ danh sách cấu hình
     */
    public function getAll(): array
    {
        $stmt = $this->db->query("SELECT * FROM `cai_dat_he_thong` ORDER BY `nhom`, `khoa`");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = [];

        foreach ($rows as $r) {
            $parsed = $this->castValue($r['gia_tri'], $r['kieu_du_lieu']);
            $r['parsed_value'] = $parsed;
            $result[$r['khoa']] = $r;
            self::$cache[$r['khoa']] = $parsed;
        }

        return $result;
    }

    /**
     * Lấy danh sách ngày nghỉ lễ theo năm (hoặc tất cả)
     */
    public function getHolidays(?int $year = null): array
    {
        if ($year !== null) {
            $stmt = $this->db->prepare("SELECT * FROM `ngay_nghi_le` WHERE `nam` = :year ORDER BY `ngay` ASC");
            $stmt->execute([':year' => $year]);
        } else {
            $stmt = $this->db->query("SELECT * FROM `ngay_nghi_le` ORDER BY `ngay` ASC");
        }
        return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    }

    /**
     * Kiểm tra một ngày có phải là ngày lễ không
     */
    public function isHoliday(string $ymd): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM `ngay_nghi_le` WHERE `ngay` = :ymd");
        $stmt->execute([':ymd' => $ymd]);
        return ((int)$stmt->fetchColumn()) > 0;
    }

    /**
     * Thêm ngày nghỉ lễ mới
     */
    public function addHoliday(string $date, string $name, int $year, string $type = 'CoDinh'): bool
    {
        $stmt = $this->db->prepare(
            "INSERT INTO `ngay_nghi_le` (`ngay`, `ten_le`, `nam`, `loai`)
             VALUES (:date, :name, :year, :type)
             ON DUPLICATE KEY UPDATE `ten_le` = VALUES(`ten_le`), `loai` = VALUES(`loai`)"
        );
        return $stmt->execute([
            ':date' => $date,
            ':name' => $name,
            ':year' => $year,
            ':type' => $type,
        ]);
    }

    /**
     * Xóa ngày nghỉ lễ
     */
    public function deleteHoliday(string $date): bool
    {
        $stmt = $this->db->prepare("DELETE FROM `ngay_nghi_le` WHERE `ngay` = :date");
        return $stmt->execute([':date' => $date]);
    }

    private function castValue(string $val, string $type): mixed
    {
        return match ($type) {
            'int' => (int)$val,
            'float' => (float)$val,
            'bool' => filter_var($val, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($val, true) ?? [],
            default => $val,
        };
    }
}

