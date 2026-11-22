-- ==============================================================================
-- MIGRATION: 2026_11_15_000010_book_circulation_and_reservation.sql
-- Dự án: Thư viện số Khoa Văn học (FoL Digital Library)
-- Mục đích: Hoàn thiện cấu trúc CSDL cho quy trình Mượn, Giữ, Trả và Gia hạn sách
-- ==============================================================================

-- 1. Bổ sung vai trò LECTURER (Giảng viên)
INSERT IGNORE INTO `vai_tro` (`id_vai_tro`, `ma_vai_tro`, `ten_vai_tro`, `mo_ta`, `created_at`, `updated_at`)
VALUES (4, 'LECTURER', 'Giảng viên', 'Mượn tài liệu ưu tiên cho công tác giảng dạy và nghiên cứu', NOW(), NOW());

-- 2. Cập nhật bảng `ho_so_nguoi_dung` để hỗ trợ Giảng viên và thời hạn học sinh viên
-- Điều chỉnh các cột sang NULL để tạo hồ sơ nhanh cho Giảng viên (chỉ cần họ tên)
ALTER TABLE `ho_so_nguoi_dung`
  MODIFY `mssv` varchar(255) NULL,
  MODIFY `id_lop` int(11) NULL,
  MODIFY `gioi_tinh` varchar(255) NULL,
  MODIFY `ngay_sinh` date NULL,
  MODIFY `so_dien_thoai` varchar(20) NULL;

-- Thêm các cột quản lý niên khóa và trạng thái học tập của sinh viên
ALTER TABLE `ho_so_nguoi_dung`
  ADD COLUMN IF NOT EXISTS `ngay_nhap_hoc` date DEFAULT NULL AFTER `ghi_chu_duyet`,
  ADD COLUMN IF NOT EXISTS `ngay_het_han_hoc` date DEFAULT NULL AFTER `ngay_nhap_hoc`,
  ADD COLUMN IF NOT EXISTS `trang_thai_hoc` enum('DangHoc', 'HetHan', 'BaoLuu', 'DaTotNghiep') NOT NULL DEFAULT 'DangHoc' AFTER `ngay_het_han_hoc`,
  ADD INDEX IF NOT EXISTS `idx_trang_thai_hoc` (`trang_thai_hoc`, `ngay_het_han_hoc`);

-- 3. Cập nhật bảng `cuon_sach`: Bổ sung theo dõi số lần mượn, trả gần nhất và khóa 30 phút
ALTER TABLE `cuon_sach`
  ADD COLUMN IF NOT EXISTS `so_lan_muon` int(10) unsigned NOT NULL DEFAULT 0 AFTER `trang_thai`,
  ADD COLUMN IF NOT EXISTS `ngay_tra_gan_nhat` datetime DEFAULT NULL AFTER `so_lan_muon`,
  ADD COLUMN IF NOT EXISTS `nguoi_tra_gan_nhat_id` int(11) DEFAULT NULL AFTER `ngay_tra_gan_nhat`,
  ADD INDEX IF NOT EXISTS `idx_cuon_sach_allocation` (`id_dau_sach`, `trang_thai`, `so_lan_muon`, `id_cuon_sach`);

-- 4. Cập nhật bảng `phieu_muon`: Bổ sung lý do hủy và truy vết cán bộ hủy (dùng cho ưu tiên Giảng viên Recall)
ALTER TABLE `phieu_muon`
  ADD COLUMN IF NOT EXISTS `ly_do_huy` text DEFAULT NULL AFTER `ghi_chu`,
  ADD COLUMN IF NOT EXISTS `id_nguoi_huy` int(11) DEFAULT NULL AFTER `ly_do_huy`,
  ADD COLUMN IF NOT EXISTS `thoi_gian_huy` datetime DEFAULT NULL AFTER `id_nguoi_huy`;

-- 5. Cập nhật bảng `chi_tiet_muon`: Bổ sung theo dõi gia hạn
ALTER TABLE `chi_tiet_muon`
  ADD COLUMN IF NOT EXISTS `so_lan_gia_han` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `trang_thai`,
  ADD COLUMN IF NOT EXISTS `han_tra_goc` date DEFAULT NULL AFTER `so_lan_gia_han`,
  ADD COLUMN IF NOT EXISTS `gia_han_boi` int(11) DEFAULT NULL AFTER `han_tra_goc`,
  ADD COLUMN IF NOT EXISTS `thoi_gian_gia_han` datetime DEFAULT NULL AFTER `gia_han_boi`;

-- 6. Tạo bảng Cấu hình hệ thống `cai_dat_he_thong`
CREATE TABLE IF NOT EXISTS `cai_dat_he_thong` (
  `khoa` varchar(64) NOT NULL,
  `gia_tri` text NOT NULL,
  `kieu_du_lieu` enum('int','float','string','bool','json') NOT NULL DEFAULT 'string',
  `mo_ta` varchar(255) DEFAULT NULL,
  `nhom` varchar(64) NOT NULL DEFAULT 'circulation',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`khoa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nạp cấu hình mặc định nghiệp vụ thư viện
INSERT INTO `cai_dat_he_thong` (`khoa`, `gia_tri`, `kieu_du_lieu`, `mo_ta`, `nhom`) VALUES
('hold_duration_workdays', '3', 'int', 'Thời hạn giữ sách tối đa (ngày làm việc)', 'circulation'),
('max_active_holds_per_user', '2', 'int', 'Số yêu cầu giữ sách tối đa cùng lúc của sinh viên', 'circulation'),
('max_concurrent_loans', '3', 'int', 'Số cuốn sách tối đa được mượn cùng lúc', 'circulation'),
('max_loans_per_month', '3', 'int', 'Số lượt mượn sách tối đa trong 1 tháng (30 ngày)', 'circulation'),
('default_loan_days', '30', 'int', 'Thời hạn mượn sách mặc định (ngày lịch)', 'circulation'),
('max_loan_days', '45', 'int', 'Thời hạn mượn sách tối đa cán bộ có thể thiết lập (ngày lịch)', 'circulation'),
('min_renewal_days', '3', 'int', 'Số ngày gia hạn tối thiểu', 'circulation'),
('max_renewal_days', '5', 'int', 'Số ngày gia hạn tối đa', 'circulation'),
('max_renewal_times', '1', 'int', 'Số lần được phép gia hạn tối đa cho mỗi lượt mượn', 'circulation'),
('returned_book_notice_delay_minutes', '30', 'int', 'Thời gian chờ độc quyền cho người vừa trả sách trước khi báo yêu thích (phút)', 'circulation'),
('overdue_fine_per_day', '1000', 'int', 'Tiền phạt quá hạn mỗi ngày (VNĐ)', 'circulation')
ON DUPLICATE KEY UPDATE `mo_ta` = VALUES(`mo_ta`);

-- 7. Tạo bảng Danh mục Ngày nghỉ lễ Việt Nam `ngay_nghi_le`
CREATE TABLE IF NOT EXISTS `ngay_nghi_le` (
  `ngay` date NOT NULL,
  `ten_le` varchar(100) NOT NULL,
  `nam` int(11) NOT NULL,
  `loai` enum('CoDinh','AmLich','DacBiet') NOT NULL DEFAULT 'CoDinh',
  PRIMARY KEY (`ngay`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nạp các ngày lễ cố định và tiêu biểu năm 2026/2027
INSERT IGNORE INTO `ngay_nghi_le` (`ngay`, `ten_le`, `nam`, `loai`) VALUES
('2026-01-01', 'Tết Dương lịch 2026', 2026, 'CoDinh'),
('2026-02-16', 'Tết Nguyên đán Bính Ngọ (29 Tết)', 2026, 'AmLich'),
('2026-02-17', 'Tết Nguyên đán Bính Ngọ (Mùng 1)', 2026, 'AmLich'),
('2026-02-18', 'Tết Nguyên đán Bính Ngọ (Mùng 2)', 2026, 'AmLich'),
('2026-02-19', 'Tết Nguyên đán Bính Ngọ (Mùng 3)', 2026, 'AmLich'),
('2026-02-20', 'Tết Nguyên đán Bính Ngọ (Mùng 4)', 2026, 'AmLich'),
('2026-04-26', 'Giỗ Tổ Hùng Vương (10/3 ÂL)', 2026, 'AmLich'),
('2026-04-30', 'Ngày Giải phóng miền Nam', 2026, 'CoDinh'),
('2026-05-01', 'Ngày Quốc tế Lao động', 2026, 'CoDinh'),
('2026-09-02', 'Ngày Quốc khánh', 2026, 'CoDinh'),
('2026-09-03', 'Nghỉ liền kề Quốc khánh', 2026, 'CoDinh'),
('2027-01-01', 'Tết Dương lịch 2027', 2027, 'CoDinh');

-- 8. Tạo bảng `yeu_cau_giu_sach`
CREATE TABLE IF NOT EXISTS `yeu_cau_giu_sach` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_nguoi_dung` int(11) NOT NULL,
  `id_dau_sach` varchar(50) NOT NULL,
  `id_cuon_sach` varchar(50) NOT NULL,
  `trang_thai` enum('ChoNhan','DaNhan','DaHuy','HetHan') NOT NULL DEFAULT 'ChoNhan',
  `thoi_gian_tao` datetime NOT NULL DEFAULT current_timestamp(),
  `thoi_gian_het_han` datetime NOT NULL,
  `thoi_gian_nhan` datetime DEFAULT NULL,
  `thoi_gian_huy` datetime DEFAULT NULL,
  `ly_do_huy` text DEFAULT NULL,
  `id_nguoi_huy` int(11) DEFAULT NULL,
  `id_can_bo_xu_ly` int(11) DEFAULT NULL,
  `active_copy_id` varchar(50) GENERATED ALWAYS AS (case when `trang_thai` = 'ChoNhan' then `id_cuon_sach` else NULL end) VIRTUAL,
  `active_user_book_id` varchar(100) GENERATED ALWAYS AS (case when `trang_thai` = 'ChoNhan' then concat(`id_nguoi_dung`,'_',`id_dau_sach`) else NULL end) VIRTUAL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_active_copy_hold` (`active_copy_id`),
  UNIQUE KEY `uq_active_user_book_hold` (`active_user_book_id`),
  KEY `fk_ycu_user` (`id_nguoi_dung`),
  KEY `fk_ycu_book` (`id_dau_sach`),
  KEY `fk_ycu_copy` (`id_cuon_sach`),
  KEY `idx_hold_status_expire` (`trang_thai`, `thoi_gian_het_han`),
  CONSTRAINT `fk_ycu_user` FOREIGN KEY (`id_nguoi_dung`) REFERENCES `tai_khoan` (`id_tai_khoan`) ON DELETE CASCADE,
  CONSTRAINT `fk_ycu_book` FOREIGN KEY (`id_dau_sach`) REFERENCES `dau_sach` (`id_dau_sach`) ON DELETE CASCADE,
  CONSTRAINT `fk_ycu_copy` FOREIGN KEY (`id_cuon_sach`) REFERENCES `cuon_sach` (`id_cuon_sach`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tạo bảng `yeu_cau_gia_han`
CREATE TABLE IF NOT EXISTS `yeu_cau_gia_han` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_chi_tiet_muon` int(11) NOT NULL,
  `id_nguoi_dung` int(11) NOT NULL,
  `so_ngay_yeu_cau` tinyint(3) unsigned NOT NULL,
  `han_tra_cu` date NOT NULL,
  `han_tra_de_xuat` date NOT NULL,
  `han_tra_duoc_duyet` date DEFAULT NULL,
  `trang_thai` enum('ChoDuyet','DaDuyet','TuChoi','DaHuy') NOT NULL DEFAULT 'ChoDuyet',
  `id_can_bo_duyet` int(11) DEFAULT NULL,
  `thoi_gian_duyet` datetime DEFAULT NULL,
  `ly_do_tu_choi` text DEFAULT NULL,
  `ghi_chu_sinh_vien` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `fk_gh_ctm` (`id_chi_tiet_muon`),
  KEY `fk_gh_user` (`id_nguoi_dung`),
  KEY `fk_gh_can_bo` (`id_can_bo_duyet`),
  KEY `idx_gh_status` (`trang_thai`),
  CONSTRAINT `fk_gh_ctm` FOREIGN KEY (`id_chi_tiet_muon`) REFERENCES `chi_tiet_muon` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gh_user` FOREIGN KEY (`id_nguoi_dung`) REFERENCES `tai_khoan` (`id_tai_khoan`) ON DELETE CASCADE,
  CONSTRAINT `fk_gh_can_bo` FOREIGN KEY (`id_can_bo_duyet`) REFERENCES `tai_khoan` (`id_tai_khoan`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tạo bảng `thong_bao`
CREATE TABLE IF NOT EXISTS `thong_bao` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_nguoi_dung` int(11) NOT NULL,
  `tieu_de` varchar(255) NOT NULL,
  `noi_dung` text NOT NULL,
  `loai` enum('GiuSach','MuonSach','TraSach','GiaHan','YeuThich','UuTienGiangVien','QuaHan','HeThong') NOT NULL DEFAULT 'HeThong',
  `lien_ket` varchar(255) DEFAULT NULL,
  `da_doc` tinyint(1) NOT NULL DEFAULT 0,
  `thoi_gian_doc` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tb_user_read` (`id_nguoi_dung`, `da_doc`),
  CONSTRAINT `fk_tb_user` FOREIGN KEY (`id_nguoi_dung`) REFERENCES `tai_khoan` (`id_tai_khoan`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tạo bảng `lich_su_email` (Outbox Queue)
CREATE TABLE IF NOT EXISTS `lich_su_email` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `email_nguoi_nhan` varchar(255) NOT NULL,
  `ten_nguoi_nhan` varchar(255) DEFAULT NULL,
  `tieu_de` varchar(255) NOT NULL,
  `noi_dung_html` longtext NOT NULL,
  `noi_dung_text` text DEFAULT NULL,
  `loai_email` varchar(64) NOT NULL,
  `id_tham_chieu` int(11) DEFAULT NULL,
  `trang_thai` enum('ChoGui','DangGui','ThanhCong','ThatBai') NOT NULL DEFAULT 'ChoGui',
  `so_lan_thu` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `so_lan_thu_toi_da` tinyint(3) unsigned NOT NULL DEFAULT 3,
  `loi_cuoi` text DEFAULT NULL,
  `thoi_gian_tao` datetime NOT NULL DEFAULT current_timestamp(),
  `thoi_gian_gui` datetime DEFAULT NULL,
  `thoi_gian_thu_tiep_theo` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_email_queue` (`trang_thai`, `thoi_gian_thu_tiep_theo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Stored Procedure tự động cập nhật sinh viên quá thời hạn học (4 năm)
DROP PROCEDURE IF EXISTS `sp_cap_nhat_sinh_vien_het_han`;
DELIMITER $$
CREATE PROCEDURE `sp_cap_nhat_sinh_vien_het_han`()
BEGIN
    UPDATE `ho_so_nguoi_dung` hs
    INNER JOIN `tai_khoan` tk ON hs.id_tai_khoan = tk.id_tai_khoan
    SET hs.trang_thai_hoc = 'HetHan'
    WHERE tk.id_vai_tro = 3
      AND hs.trang_thai_hoc = 'DangHoc'
      AND (
          (hs.ngay_het_han_hoc IS NOT NULL AND hs.ngay_het_han_hoc < CURDATE())
          OR
          (hs.ngay_het_han_hoc IS NULL AND hs.ngay_nhap_hoc IS NOT NULL AND DATE_ADD(hs.ngay_nhap_hoc, INTERVAL 4 YEAR) < CURDATE())
      );
END$$
DELIMITER ;

