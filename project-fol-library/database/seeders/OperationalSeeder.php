<?php

declare(strict_types=1);

namespace Database\Seeders;

require_once dirname(__DIR__, 2) . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Core\Database;
use PDO;

/**
 * Seeder khởi tạo cơ sở vật chất phòng đọc, ca đọc, chỗ ngồi thư viện
 */
class OperationalSeeder
{
    public static function run(?PDO $db = null, bool $withSampleTransactions = false): void
    {
        $db = $db ?? Database::getConnection();

        $db->exec('SET FOREIGN_KEY_CHECKS = 0;');

        // 1. Phòng đọc
        $db->exec("INSERT INTO `phong` (`id_phong`, `ma_phong`, `ten_phong`, `mo_ta`, `trang_thai`) VALUES
            (1, 'P101', 'Phòng đọc Tổng hợp Khoa Văn học', 'Tầng 1 - Sức chứa 40 chỗ ngồi học tập và tra cứu', 'Đang hoạt động')
            ON DUPLICATE KEY UPDATE `ten_phong` = VALUES(`ten_phong`), `trang_thai` = VALUES(`trang_thai`);");

        // 2. Chỗ ngồi (40 ghế: G01 -> G40)
        // 2. 8 chỗ học (bàn và ghế) và 2 ghế trống dự phòng
        $seatValues = [];
        for ($i = 1; $i <= 8; $i++) {
            $seatCode = sprintf('G%02d', $i);
            $seatValues[] = sprintf("(%d, 1, '%s', 'Bàn và ghế học tiêu chuẩn %s', 'HoatDong')", $i, $seatCode, $seatCode);
        }
        $seatValues[] = "(9, 1, 'G09', 'Ghế trống dự phòng 01', 'TuDo')";
        $seatValues[] = "(10, 1, 'G10', 'Ghế trống dự phòng 02', 'TuDo')";
        for ($i = 11; $i <= 40; $i++) {
            $seatCode = sprintf('G%02d', $i);
            $seatValues[] = sprintf("(%d, 1, '%s', 'Ghế không sử dụng %s', 'NgungHoatDong')", $i, $seatCode, $seatCode);
        }
        $db->exec("INSERT INTO `cho_ngoi` (`id_cho_ngoi`, `id_phong`, `ma_cho_ngoi`, `mo_ta`, `trang_thai`) VALUES \n" .
            implode(",\n", $seatValues) .
            "\nON DUPLICATE KEY UPDATE `mo_ta` = VALUES(`mo_ta`), `trang_thai` = VALUES(`trang_thai`);");

        // 3. 4 ca đọc theo quy định phòng đọc (8h-9h40, 9h50-11h40, 12h45-14h35, 14h40-16h30)
        $db->exec("INSERT INTO `ca_doc` (`id_ca_doc`, `ten_ca`, `gio_bat_dau`, `gio_ket_thuc`, `trang_thai`) VALUES
            (1, 'Ca 1', '08:00:00', '09:40:00', 'HoatDong'),
            (2, 'Ca 2', '09:50:00', '11:40:00', 'HoatDong'),
            (3, 'Ca 3', '12:45:00', '14:35:00', 'HoatDong'),
            (4, 'Ca 4', '14:40:00', '16:30:00', 'HoatDong')
            ON DUPLICATE KEY UPDATE `ten_ca` = VALUES(`ten_ca`), `gio_bat_dau` = VALUES(`gio_bat_dau`), `gio_ket_thuc` = VALUES(`gio_ket_thuc`), `trang_thai` = VALUES(`trang_thai`);");
        $db->exec("UPDATE `ca_doc` SET `trang_thai` = 'NgungHoatDong' WHERE `id_ca_doc` > 4 AND `trang_thai` = 'HoatDong';");

        if ($withSampleTransactions) {
            // Đảm bảo có bạn đọc sinh viên mẫu hoạt động (user 3 & user 4)
            $db->exec("UPDATE `tai_khoan` SET `trang_thai` = 'HoatDong' WHERE `id_tai_khoan` = 3;");
            $hasU4 = $db->query("SELECT `id_tai_khoan` FROM `tai_khoan` WHERE `id_tai_khoan` = 4")->fetchColumn();
            if (!$hasU4) {
                $hash = password_hash('Password@123', PASSWORD_BCRYPT);
                $db->exec("INSERT INTO `tai_khoan` (`id_tai_khoan`, `id_vai_tro`, `email`, `mat_khau`, `trang_thai`, `created_at`, `updated_at`) 
                           VALUES (4, 3, '24521234@gm.uit.edu.vn', '{$hash}', 'HoatDong', NOW(), NOW())");
                $db->exec("INSERT INTO `ho_so_nguoi_dung` (`id_ho_so`, `id_tai_khoan`, `mssv`, `ho_ten`, `id_lop`, `gioi_tinh`, `ngay_sinh`, `so_dien_thoai`, `anh_dai_dien`) 
                           VALUES (4, 4, '24521234', 'Trần Phương Anh', 1, 'Nữ', '2006-03-24', '0981122334', '/assets/images/logo.png')
                           ON DUPLICATE KEY UPDATE `ho_ten` = VALUES(`ho_ten`);");
            }

            $db->exec("DELETE FROM `dat_cho` WHERE `ma_dat_cho` LIKE 'DC-TODAY-%' OR `ngay_dat` = CURDATE();");
            // Cài đặt các lượt đặt mẫu hợp lệ tuân thủ ràng buộc 1 sinh viên / 1 ca đọc / 1 ngày
            $sampleBookings = [
                // Ca sáng (id_ca_doc = 1)
                "('DC-TODAY-1-01', 1, 1, 3, CURDATE(), NOW(), NOW(), NULL, NULL, 'DaDat', 'Đặt chỗ tự động Ca 1')",
                "('DC-TODAY-1-02', 2, 1, 4, CURDATE(), NOW(), NOW(), NULL, NULL, 'DaDat', 'Đặt chỗ tự động Ca 1')",
                // Ca chiều (id_ca_doc = 2)
                "('DC-TODAY-2-03', 3, 2, 3, CURDATE(), NOW(), NOW(), NULL, NULL, 'DaDat', 'Đặt chỗ tự động Ca 2')",
                "('DC-TODAY-2-04', 4, 2, 4, CURDATE(), NOW(), NOW(), NULL, NULL, 'DaDat', 'Đặt chỗ tự động Ca 2')",
                // Ca tối (id_ca_doc = 3)
                "('DC-TODAY-3-05', 5, 3, 3, CURDATE(), NOW(), NOW(), NULL, NULL, 'DaDat', 'Đặt chỗ tự động Ca 3')",
                "('DC-TODAY-3-06', 6, 3, 4, CURDATE(), NOW(), NOW(), NULL, NULL, 'DaDat', 'Đặt chỗ tự động Ca 3')",
                // Lịch sử hủy/quá hạn mẫu không chiếm giữ chỗ
                "('DC-TODAY-1-07', 7, 1, 3, CURDATE(), NOW(), NULL, NULL, NOW(), 'Huy', 'Người dùng hủy')",
                "('DC-TODAY-1-08', 8, 1, 4, CURDATE(), NOW(), NULL, NULL, NULL, 'QuaHanKhongDen', 'Quá hạn checkin')"
            ];
            $db->exec("INSERT INTO `dat_cho` (`ma_dat_cho`, `id_cho_ngoi`, `id_ca_doc`, `id_nguoi_dung`, `ngay_dat`, `thoi_gian_tao`, `thoi_gian_xac_nhan`, `thoi_gian_checkin`, `thoi_gian_huy`, `trang_thai`, `ghi_chu`) VALUES \n" .
                implode(",\n", $sampleBookings) . ";");

            $db->exec("DELETE FROM `chi_tiet_muon`;");
            $db->exec("DELETE FROM `phieu_muon`;");

            $db->exec("INSERT INTO `phieu_muon` (`id`, `ma_phieu`, `id_nguoi_dung`, `id_can_bo`, `ngay_dang_ky`, `ngay_duyet`, `trang_thai`, `ghi_chu`) VALUES
                (1, 'PM001', 3, 2, DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_SUB(NOW(), INTERVAL 20 DAY), 'DaDuyet', 'Mượn chuyên đề'),
                (2, 'PM002', 4, 2, DATE_SUB(NOW(), INTERVAL 1 HOUR), NOW(), 'DaDuyet', 'Chờ nhận sách');");

            $db->exec("INSERT INTO `chi_tiet_muon` (`id`, `id_phieu_muon`, `id_cuon_sach`, `ngay_muon`, `han_tra`, `trang_thai`, `ghi_chu`) VALUES
                (1, 1, 'KV-ANT-0001.1', DATE_SUB(CURDATE(), INTERVAL 20 DAY), DATE_SUB(CURDATE(), INTERVAL 6 DAY), 'DangMuon', 'Quá hạn'),
                (2, 2, 'KV-ESS-0001.1', NULL, DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'ChoNhan', 'Chờ nhận');");

            $db->exec("UPDATE `cuon_sach` SET `trang_thai` = 'DangMuon' WHERE `id_cuon_sach` = 'KV-ANT-0001.1';");
        } else {
            // Đảm bảo dữ liệu giao dịch sạch và toàn bộ sách ở trạng thái sẵn sàng
            $db->exec("TRUNCATE TABLE `thanh_toan_phat`;");
            $db->exec("TRUNCATE TABLE `phieu_phat`;");
            $db->exec("TRUNCATE TABLE `chi_tiet_muon`;");
            $db->exec("TRUNCATE TABLE `phieu_muon`;");
            $db->exec("TRUNCATE TABLE `dat_cho`;");
            $db->exec("UPDATE `cuon_sach` SET `trang_thai` = 'SanSang';");
        }

        $db->exec('SET FOREIGN_KEY_CHECKS = 1;');
    }
}

if (php_sapi_name() === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    OperationalSeeder::run();
    echo "Khởi tạo cơ sở vật chất phòng đọc, ca đọc, chỗ ngồi sạch thành công (không có giao dịch mẫu)!\n";
}
