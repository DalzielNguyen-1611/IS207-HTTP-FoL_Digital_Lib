-- Bổ sung cột luot_xem theo dõi thống kê số lượt xem trang chi tiết tài liệu
ALTER TABLE `dau_sach` ADD COLUMN IF NOT EXISTS `luot_xem` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `luot_tim_kiem`;

