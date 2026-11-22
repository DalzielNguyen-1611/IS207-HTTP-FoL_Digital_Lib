# BÁO CÁO KIỂM TOÁN TOÀN DIỆN: HỆ THỐNG MƯỢN, GIỮ, TRẢ VÀ GIA HẠN SÁCH
## DỰ ÁN: THƯ VIỆN SỐ KHOA VĂN HỌC (FoL DIGITAL LIBRARY) — USSH · VNU-HANOI
**Ngày kiểm toán:** 15/11/2026  
**Vai trò:** Senior Software Architect, Database Architect & Business Analyst  
**Môi trường:** PHP 8.2.12 MVC + MariaDB 10.4.32 / MySQL 8.0 + Vanilla JS  
**Nguyên tắc thực hiện:** CHỈ ĐỌC VÀ PHÂN TÍCH MÃ NGUỒN THỰC TẾ — TUYỆT ĐỐI KHÔNG CHỈNH SỬA CODE, KHÔNG MIGRATION, KHÔNG THAY ĐỔI CƠ SỞ DỮ LIỆU.

---

# PHẦN A – TỔNG QUAN HIỆN TRẠNG (EXECUTIVE SUMMARY)

### 1. Kiến trúc tổng thể dự án
Dự án **FoL Digital Library** được xây dựng theo mô hình **PHP 8.2 MVC thuần (Custom Framework)** kết hợp cơ sở dữ liệu quan hệ MariaDB/MySQL:
* **Tầng Controller (`app/Controllers`):** Hiện có 5 Controllers gồm `AuthController`, `BookController`, `LibrarianController`, `OnboardingController`, `RoomBookingController`. Chưa có `LoanController`, `ReservationController` hay `AdminSettingsController`.
* **Tầng Service (`app/Services`):** Có `BookService`, `AuthorizationService`, `GoogleAuthService`, `ImageOptimizerService`, `RoomBookingService`, `BookingExpirationService`, `LibrarianDashboardService`. Đã có policy `LoanPolicy` và `BookingPolicy` nhưng chưa có `LoanService` hay `ReservationService`.
* **Tầng Repository (`app/Repositories`):** `LoanRepository`, `BookRepository`, `UserRepository`, `RoomRepository`, `AuditLogRepository`, `DashboardRepository`, `RoleRepository`, `PermissionRepository`.
* **Tầng Hạ tầng cốt lõi (`app/Core`):** `Database` (PDO Singleton có cơ chế tự động thử lại khi Deadlock `transactionWithRetry`), `Session` (Strict mode + CSRF Protection), `RateLimiter` (Chống brute-force / spam request).
* **Tầng Giao diện (`resources/views`):** Gồm 22 views. Trong đó, màn hình Quầy mượn trả (`librarian-counter`), Chi tiết sách (`book-detail`), Cá nhân (`profile`), Cấu hình Admin (`admin-settings`) hiện chủ yếu chạy dữ liệu mẫu (mock / prototype) trên trình duyệt qua JavaScript (`counter.js`), chưa được đấu nối API backend thực tế.

### 2. Tổ chức Cơ sở dữ liệu hiện tại
Hệ thống CSDL `fol_library_db` (định nghĩa trong `database/schema.sql` và 9 file migrations) gồm **32 bảng**, phân chia thành các nhóm:
* **Phân quyền & Tài khoản (8 bảng):** `vai_tro`, `quyen`, `vai_tro_quyen`, `tai_khoan`, `khoa`, `nganh`, `id_lop`, `ho_so_nguoi_dung`.
* **Phòng đọc & Chỗ ngồi (10 bảng):** `phong`, `ke_sach`, `o_sach`, `ca_doc`, `cho_ngoi`, `dat_cho`, `quy_tac_dinh_chi`, `loai_vi_pham`, `vi_pham_phong_doc`, `lich_su_dinh_chi`.
* **Kho sách & Ấn phẩm (7 bảng):** `nha_xuat_ban`, `tac_gia`, `the_loai`, `dau_sach`, `tac_gia_sach`, `dau_sach_the_loai`, `cuon_sach`.
* **Mượn trả, Phạt & Tương tác (7 bảng):** `sach_yeu_thich`, `lich_su_sach_yeu_thich`, `phieu_muon`, `chi_tiet_muon`, `phieu_phat`, `thanh_toan_phat`, `nhat_ky_hoat_dong`.

### 3. Mức độ sẵn sàng đối với Quy trình Mượn - Giữ - Trả - Gia hạn mới
* **Mức độ sẵn sàng CSDL:** **40% / 100%**. Đã phân tách chuẩn giữa Đầu sách (`dau_sach`) và Cuốn sách vật lý (`cuon_sach`), có cấu trúc Phiếu mượn (`phieu_muon`) và Chi tiết mượn (`chi_tiet_muon`). Tuy nhiên, **HOÀN TOÀN CHƯA CÓ** bảng Lưu trữ Yêu cầu Giữ sách, bảng Yêu cầu Gia hạn, bảng Cấu hình hệ thống, bảng Thông báo và bảng Lịch sử Email.
* **Mức độ sẵn sàng Backend:** **35% / 100%**. `LoanRepository` đã triển khai logic ACID cơ bản cho mượn trực tiếp (`createLoan`), trả sách (`returnBook`) và gia hạn cứng (`renewBook`) có khóa hàng `SELECT ... FOR UPDATE`, nhưng chưa có API Controller đón nhận request, chưa có quy trình phân bổ giữ sách tự động, chưa có logic ngày làm việc hay xử lý giảng viên.
* **Mức độ sẵn sàng Frontend:** **30% / 100%**. Các nút "Đăng ký mượn tài liệu" và "Thêm vào yêu thích" tại trang chi tiết sách (`book-detail/index.php`) chỉ là nút bấm mẫu (`id="borrow-demo"`), chưa kết nối AJAX. Giao diện cán bộ tại quầy (`librarian-counter/index.php`) chỉ ghi nhận vào biến JavaScript client-side.

### 4. Những rủi ro kiến trúc lớn nhất cần lưu ý
1. **Rủi ro Race Condition khi Giữ sách & Mượn tại quầy song song:** Nếu không có cơ chế khóa hàng ở cấp độ MariaDB Engine hoặc Unique Key trên trạng thái cuốn sách, hai sinh viên hoặc một sinh viên online và một thủ thư tại quầy có thể chiếm dụng cùng một cuốn sách vật lý.
2. **Thiếu cơ sở hạ tầng nền (Background Worker / Event):** Các quy tắc "Tự động hết hạn yêu cầu giữ sách sau N ngày làm việc", "Khóa sinh viên khi hết thời gian đào tạo 4 năm", "Đợi 30 phút sau khi trả sách mới phát thông báo" nếu không có cron worker hoặc MySQL Event sẽ không thể tự kích hoạt nếu không có ai truy cập web.
3. **Mâu thuẫn logic "Giới hạn 3 cuốn trong khoảng một tháng":** Khái niệm "3 cuốn trong 1 tháng tính từ cuốn sớm nhất đến 1 tháng sau, khi trả tính lại theo cuốn muộn nhất" rất phức tạp, dễ gây nhầm lẫn giữa *hạn mức đồng thời* và *hạn mức lưu lượng theo chu kỳ lăn (sliding window)*.
4. **Vi phạm ràng buộc dữ liệu hồ sơ khi tạo Giảng viên:** Bảng `ho_so_nguoi_dung` hiện đặt ràng buộc cứng `mssv VARCHAR(255) NOT NULL UNIQUE` và `id_lop INT NOT NULL`. Nếu tạo hồ sơ giảng viên "chỉ bắt buộc họ tên, các thông tin khác để trống", câu lệnh INSERT sẽ lập tức vỡ lỗi `Integrity constraint violation (1048 Column cannot be null)`.

---

# PHẦN B – DATABASE AUDIT (KIỂM TOÁN CƠ SỞ DỮ LIỆU)

### 1. Phân tích chi tiết các bảng liên quan đến Ấn phẩm và Mượn trả

#### Bảng 1: `dau_sach` (Đầu sách / Title catalog)
* **Chức năng:** Lưu thông tin thư mục học thuật (tiêu đề, ISBN, năm xuất bản, mô tả, tổng số bản).
* **Cột:** `id_dau_sach` (VARCHAR(50) NOT NULL PK), `tieu_de` (VARCHAR(300) NOT NULL), `isbn` (VARCHAR(20) NULL UNIQUE), `mo_ta` (TEXT NULL), `nam_xuat_ban` (INT NULL), `lan_xuat_ban` (INT NULL), `ngon_ngu` (VARCHAR(50) NULL), `id_nha_xuat_ban` (INT NULL, FK), `ngay_tao` (DATETIME NULL), `ngay_cap_nhat` (DATETIME NULL), `so_luong` (INT NULL), `luot_tim_kiem` (INT UNSIGNED NOT NULL DEFAULT 0).
* **Primary Key:** `id_dau_sach`.
* **Foreign Key:** `fk_2` -> `nha_xuat_ban(id)`.
* **Index:** `PRIMARY`, `isbn` (UNIQUE).
* **Trạng thái:** **ĐÃ CÓ (Cần bổ sung cột).**
* **Nhận xét kiến trúc:** Cột `so_luong` hiện tại chỉ lưu tổng số cuốn vật lý nhập vào kho (được cập nhật bằng 3 Triggers). Bảng **thiếu cột `so_luong_kha_dung`** (available copies) để hiển thị nhanh trên trang tìm kiếm/catalog mà không cần thực hiện sub-query đếm từng bản sao.

#### Bảng 2: `cuon_sach` (Cuốn sách vật lý / Physical Copy)
* **Chức năng:** Quản lý từng ấn bản vật lý cụ thể, độc lập, có mã vạch riêng và vị trí kệ sách.
* **Cột:** `id_cuon_sach` (VARCHAR(50) NOT NULL PK), `ma_vach` (VARCHAR(50) NOT NULL UNIQUE), `id_dau_sach` (VARCHAR(50) NOT NULL FK), `id_o_sach` (INT NULL FK), `trang_thai` (VARCHAR(30) NOT NULL DEFAULT 'SanSang' COMMENT 'SanSang, DangMuon, Mat, Hong, ThanhLy'), `ngay_nhap_kho` (DATE NULL), `ghi_chu` (VARCHAR(500) NULL).
* **Primary Key:** `id_cuon_sach`.
* **Foreign Key:** `fk_7` -> `dau_sach(id_dau_sach)`, `fk_33` -> `o_sach(id_o_sach)`.
* **Index:** `idx_cuon_sach_dau_trang_thai` (`id_dau_sach`, `trang_thai`), `ma_vach` (UNIQUE).
* **Trạng thái:** **CÓ NHƯNG CẦN SỬA.**
* **Nhận xét kiến trúc:** 
  1. Đáp ứng yêu cầu quản lý từng cuốn sách vật lý riêng biệt.
  2. **Thiếu trạng thái `DangGiu` (Reserved/On-Hold):** ENUM/VARCHAR hiện chỉ có `SanSang`, `DangMuon`, `Mat`, `Hong`, `ThanhLy`. Khi sinh viên giữ sách, cuốn sách cần chuyển sang `DangGiu` để không ai khác có thể mượn hoặc giữ.
  3. **Thiếu cột `so_lan_muon` (INT UNSIGNED DEFAULT 0):** Cực kỳ quan trọng để thực hiện quy tắc: *"Ưu tiên cuốn có số lần mượn ít nhất, nếu bằng nhau chọn mã nhỏ hơn"*. Hiện tại CSDL phải `COUNT(*)` từ `chi_tiet_muon`, làm chậm hiệu năng khi kho sách có hàng ngàn bản ghi.
  4. **Thiếu cột `ngay_tra_gan_nhat` (DATETIME NULL):** Cần thiết để phục vụ quy tắc *"Đệm 30 phút sau khi trả mới thông báo cho người yêu thích"*.

#### Bảng 3: `phieu_muon` (Phiếu mượn / Loan Header)
* **Chức năng:** Đại diện cho một phiên giao dịch mượn sách của độc giả.
* **Cột:** `id` (INT AUTO_INCREMENT PK), `ma_phieu` (VARCHAR(50) NOT NULL UNIQUE), `id_nguoi_dung` (INT NOT NULL FK), `id_can_bo` (INT NULL FK), `ngay_dang_ky` (DATETIME NOT NULL), `ngay_duyet` (DATETIME NULL), `ghi_chu` (VARCHAR(500) NULL), `trang_thai` (VARCHAR(30) NOT NULL DEFAULT 'ChoDuyet' COMMENT 'ChoDuyet, DaDuyet, TuChoi, HoanTat, DaHuy').
* **Primary Key:** `id`.
* **Foreign Key:** `fk_11` -> `tai_khoan(id_tai_khoan)`, `fk_12` -> `tai_khoan(id_tai_khoan)`.
* **Index:** `ma_phieu` (UNIQUE).
* **Trạng thái:** **CÓ NHƯNG CẦN SỬA.**
* **Nhận xét kiến trúc:**
  1. Thiết kế theo quan hệ Master-Detail (`phieu_muon` 1-N `chi_tiet_muon`). Tuy nhiên quy tắc mới quy định: *"Một phiếu mượn chỉ được tạo cho một cuốn sách thông qua thao tác trên trang thông tin cuốn đó"*.
  2. **Thiếu cột phục vụ hủy phiếu:** `ly_do_huy` (TEXT NULL), `id_nguoi_huy` (INT NULL FK), `thoi_gian_huy` (DATETIME NULL). Cần thiết khi cán bộ hủy phiếu của sinh viên để ưu tiên giảng viên hoặc khi phát hiện sách hỏng/mất.

#### Bảng 4: `chi_tiet_muon` (Chi tiết mượn / Loan Detail)
* **Chức năng:** Gắn cuốn sách vật lý vào phiếu mượn, theo dõi ngày mượn, hạn trả và ngày trả thực tế.
* **Cột:** `id` (INT AUTO_INCREMENT PK), `id_phieu_muon` (INT NOT NULL FK), `id_cuon_sach` (VARCHAR(50) NOT NULL FK), `ngay_muon` (DATE NULL), `han_tra` (DATE NULL), `ngay_tra_thuc_te` (DATE NULL), `trang_thai` (VARCHAR(30) NOT NULL DEFAULT 'DangMuon' COMMENT 'DangMuon, DaTra, Mat, Hong'), `ghi_chu` (VARCHAR(500) NULL).
* **Primary Key:** `id`.
* **Foreign Key:** `fk_13` -> `phieu_muon(id)`, `fk_14` -> `cuon_sach(id_cuon_sach)`.
* **Index:** `idx_ctm_cuon_trang_thai` (`id_cuon_sach`, `trang_thai`), `idx_ctm_trang_thai_han` (`trang_thai`, `han_tra`).
* **Trạng thái:** **CÓ NHƯNG CẦN SỬA.**
* **Nhận xét kiến trúc:**
  1. **Thiếu cột `so_lan_gia_han` (TINYINT NOT NULL DEFAULT 0):** Hiện tại code đang kiểm tra chuỗi `[DaGiaHan]` trong cột `ghi_chu` rất mong manh.
  2. **Thiếu ràng buộc Unique chống mượn trùng:** Cần bổ sung Generated Column hoặc ràng buộc để một `id_cuon_sach` chỉ có duy nhất 1 bản ghi ở trạng thái `DangMuon`.

#### Bảng 5: `tai_khoan` & `ho_so_nguoi_dung` (Tài khoản & Hồ sơ độc giả)
* **Chức năng:** Quản lý thông tin đăng nhập, vai trò và thông tin cá nhân/học vụ của sinh viên và cán bộ.
* **Primary Key:** `id_tai_khoan` (bảng `tai_khoan`), `id_ho_so` (bảng `ho_so_nguoi_dung`).
* **Foreign Key:** `fk_1` -> `vai_tro(id_vai_tro)`, `fk_52` -> `tai_khoan(id_tai_khoan)`.
* **Trạng thái:** **CÓ NHƯNG CẦN SỬA.**
* **Nhận xét kiến trúc:**
  1. Bảng `vai_tro` hiện chỉ có: `ADMIN`, `LIBRARIAN`, `STUDENT`. **CHƯA CÓ VAI TRÒ `LECTURER`** (Giảng viên).
  2. Bảng `ho_so_nguoi_dung` bắt buộc `mssv VARCHAR(255) NOT NULL UNIQUE` và `id_lop INT NOT NULL`. Khi tạo hồ sơ Giảng viên (không có MSSV, không có lớp), câu lệnh sẽ bị chặn. Cần đổi `mssv` thành nullable hoặc dùng `ma_dinh_danh` chung (MSSV hoặc Mã giảng viên), `id_lop` thành NULL.
  3. **Thiếu hoàn toàn các trường thời hạn đào tạo:** `ngay_nhap_hoc` (DATE NULL), `ngay_het_han_hoc` (DATE NULL), `trang_thai_hoc` (ENUM('DangHoc', 'HetHan', 'BaoLuu', 'DaTotNghiep') DEFAULT 'DangHoc'). Hiện tại chỉ có `tai_khoan.trang_thai` ('ChoDuyet', 'HoatDong', 'Khoa').

#### Bảng 6: `sach_yeu_thich` & `lich_su_sach_yeu_thich`
* **Chức năng:** Lưu trữ danh sách đầu sách mà độc giả quan tâm.
* **Trạng thái:** **ĐÃ CÓ ĐẦY ĐỦ Ở MỨC CSDL.** (Chỉ thiếu API backend và giao diện thực tế).

---

### 2. Các bảng CHƯA CÓ TRONG DATABASE (Cần bổ sung mới)

#### Bảng Mới 1: `yeu_cau_giu_sach` (Book Hold / Reservation)
Chức năng cốt lõi chưa từng tồn tại trong hệ thống.
* `id` INT AUTO_INCREMENT PRIMARY KEY.
* `ma_yeu_cau` VARCHAR(50) NOT NULL UNIQUE (Ví dụ: `YCG-20261115-XXXX`).
* `id_nguoi_dung` INT NOT NULL (FK -> `tai_khoan.id_tai_khoan`).
* `id_dau_sach` VARCHAR(50) NOT NULL (FK -> `dau_sach.id_dau_sach`).
* `id_cuon_sach` VARCHAR(50) NOT NULL (FK -> `cuon_sach.id_cuon_sach`).
* `thoi_diem_tao` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.
* `thoi_diem_het_han` DATETIME NOT NULL COMMENT 'Tính theo N ngày làm việc'.
* `trang_thai` ENUM('DangGiu', 'DaNhanSach', 'NguoiDungHuy', 'TuDongHetHan', 'CanBoHuy') NOT NULL DEFAULT 'DangGiu'.
* `id_can_bo_xu_ly` INT NULL (FK -> `tai_khoan.id_tai_khoan`).
* `ly_do_huy` TEXT NULL COMMENT 'Bắt buộc khi CanBoHuy hoặc sinh viên hủy'.
* `thoi_gian_cap_nhat` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP.
* **Ràng buộc chống giữ trùng (Race condition prevention):**
  * Virtual Generated Column: `active_hold_copy = IF(trang_thai = 'DangGiu', id_cuon_sach, NULL) UNIQUE`. Đảm bảo ở cấp độ CSDL một cuốn sách vật lý không bao giờ bị 2 sinh viên cùng giữ.
  * Virtual Generated Column: `active_user_title_hold = IF(trang_thai = 'DangGiu', CONCAT(id_nguoi_dung, '_', id_dau_sach), NULL) UNIQUE`. Đảm bảo một sinh viên không thể giữ 2 lần trên cùng 1 đầu sách khi yêu cầu cũ còn hiệu lực.

#### Bảng Mới 2: `yeu_cau_gia_han` (Loan Renewal Request)
* `id` INT AUTO_INCREMENT PRIMARY KEY.
* `id_chi_tiet_muon` INT NOT NULL (FK -> `chi_tiet_muon.id`).
* `id_nguoi_dung` INT NOT NULL (FK -> `tai_khoan.id_tai_khoan`).
* `so_ngay_yeu_cau` TINYINT NOT NULL COMMENT 'Từ 3 đến 5 ngày'.
* `han_tra_cu` DATE NOT NULL.
* `han_tra_de_xuat` DATE NOT NULL.
* `han_tra_duoc_duyet` DATE NULL.
* `trang_thai` ENUM('ChoDuyet', 'DaDuyet', 'TuChoi') NOT NULL DEFAULT 'ChoDuyet'.
* `id_can_bo_duyet` INT NULL (FK -> `tai_khoan.id_tai_khoan`).
* `thoi_gian_duyet` DATETIME NULL.
* `ly_do_tu_choi` VARCHAR(500) NULL.
* `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.

#### Bảng Mới 3: `cai_dat_he_thong` (System Settings & Business Rules)
Thay thế toàn bộ việc hardcode trong PHP, cho phép Admin chỉnh sửa trực tiếp:
* `khoa_cau_hinh` VARCHAR(100) NOT NULL PRIMARY KEY.
* `gia_tri` VARCHAR(255) NOT NULL.
* `kieu_du_lieu` ENUM('INT', 'STRING', 'BOOLEAN', 'JSON') NOT NULL DEFAULT 'INT'.
* `mo_ta` VARCHAR(500) NULL.
* `nhom` VARCHAR(50) NOT NULL DEFAULT 'MUON_TRA' COMMENT 'MUON_TRA, PHONG_DOC, HE_THONG'.
* `updated_at` DATETIME NOT NULL ON UPDATE CURRENT_TIMESTAMP.
* **Dữ liệu mẫu khởi tạo:**
  * `hold_duration_workdays`: `3` (Số ngày làm việc giữ sách).
  * `max_active_holds_per_user`: `2` (Số yêu cầu giữ sách tối đa đồng thời).
  * `max_concurrent_loans`: `3` (Số cuốn mượn cùng lúc tối đa).
  * `max_loans_per_month`: `3` (Số cuốn trong 1 tháng).
  * `default_loan_days`: `30` (Thời hạn mượn mặc định).
  * `max_loan_days`: `45` (Thời hạn mượn tối đa).
  * `min_renewal_days`: `3` (Gia hạn tối thiểu).
  * `max_renewal_days`: `5` (Gia hạn tối đa).
  * `max_renewal_times`: `1` (Số lần gia hạn cho phép).
  * `returned_book_notice_delay_minutes`: `30` (Khoảng chờ thông báo sau khi trả).

#### Bảng Mới 4: `thong_bao` (In-App Notifications)
* `id` INT AUTO_INCREMENT PRIMARY KEY.
* `id_nguoi_dung` INT NOT NULL (FK -> `tai_khoan.id_tai_khoan`).
* `tieu_de` VARCHAR(255) NOT NULL.
* `noi_dung` TEXT NOT NULL.
* `loai_thong_bao` VARCHAR(50) NOT NULL COMMENT 'GiuSach, GiaHan, NhacTra, SachYeuThich, HuyPhieu'.
* `lien_ket` VARCHAR(255) NULL.
* `da_doc` BOOLEAN NOT NULL DEFAULT FALSE.
* `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.

#### Bảng Mới 5: `lich_su_email` (Email Outbox / Audit Log)
* `id` BIGINT AUTO_INCREMENT PRIMARY KEY.
* `id_nguoi_dung` INT NULL (FK -> `tai_khoan.id_tai_khoan`).
* `email_nhan` VARCHAR(255) NOT NULL.
* `tieu_de` VARCHAR(255) NOT NULL.
* `noi_dung_html` MEDIUMTEXT NOT NULL.
* `loai_email` VARCHAR(50) NOT NULL.
* `trang_thai` ENUM('ChoGui', 'ThanhCong', 'ThatBai') NOT NULL DEFAULT 'ChoGui'.
* `so_lan_thu` TINYINT NOT NULL DEFAULT 0.
* `loi_chi_tiet` TEXT NULL.
* `thoi_gian_gui` DATETIME NULL.
* `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP.

---

### 3. Sơ đồ Thực thể Quan hệ (ERD)

#### 3.1. ERD Hiện trạng (Current Schema)
```mermaid
erDiagram
    tai_khoan ||--o{ ho_so_nguoi_dung : "1 - 1"
    tai_khoan ||--o{ phieu_muon : "tao boi (doc gia)"
    tai_khoan ||--o{ phieu_muon : "xu ly boi (can bo)"
    tai_khoan ||--o{ sach_yeu_thich : "yeu thich"
    dau_sach ||--o{ cuon_sach : "chua cac ban"
    dau_sach ||--o{ sach_yeu_thich : "duoc thich"
    phieu_muon ||--|{ chi_tiet_muon : "chi tiet"
    cuon_sach ||--o{ chi_tiet_muon : "duoc muon"
    chi_tiet_muon ||--o{ phieu_phat : "phat vi pham"

    dau_sach {
        string id_dau_sach PK
        string tieu_de
        int so_luong
    }
    cuon_sach {
        string id_cuon_sach PK
        string ma_vach UK
        string trang_thai "SanSang, DangMuon, Mat, Hong"
    }
    phieu_muon {
        int id PK
        string ma_phieu UK
        string trang_thai "ChoDuyet, DaDuyet, HoanTat, DaHuy"
    }
    chi_tiet_muon {
        int id PK
        date ngay_muon
        date han_tra
        date ngay_tra_thuc_te
        string trang_thai "DangMuon, DaTra, Mat, Hong"
    }
```

#### 3.2. ERD Đề xuất Hoàn chỉnh (Proposed Schema with Holding & Renewals)
```mermaid
erDiagram
    tai_khoan ||--|| ho_so_nguoi_dung : "co thong tin"
    tai_khoan ||--o{ yeu_cau_giu_sach : "gui yeu cau"
    tai_khoan ||--o{ phieu_muon : "muon sach"
    tai_khoan ||--o{ yeu_cau_gia_han : "de xuat gia han"
    tai_khoan ||--o{ thong_bao : "nhan thong bao"
    tai_khoan ||--o{ lich_su_email : "nhan email"
    
    dau_sach ||--|{ cuon_sach : "chua"
    dau_sach ||--o{ yeu_cau_giu_sach : "thuoc dau sach"
    dau_sach ||--o{ sach_yeu_thich : "duoc yeu thich"
    
    cuon_sach ||--o{ yeu_cau_giu_sach : "phan bo giu"
    cuon_sach ||--o{ chi_tiet_muon : "duoc muon"
    
    phieu_muon ||--|{ chi_tiet_muon : "gom chi tiet"
    chi_tiet_muon ||--o{ yeu_cau_gia_han : "yeu cau gia han"
    chi_tiet_muon ||--o{ phieu_phat : "phat qua han/mat"

    cai_dat_he_thong {
        string khoa_cau_hinh PK
        string gia_tri
        string nhom
    }

    yeu_cau_giu_sach {
        int id PK
        string ma_yeu_cau UK
        datetime thoi_diem_tao
        datetime thoi_diem_het_han
        string trang_thai "DangGiu, DaNhanSach, NguoiDungHuy, TuDongHetHan, CanBoHuy"
        string active_hold_copy UK_Virtual
    }

    yeu_cau_gia_han {
        int id PK
        int so_ngay_yeu_cau "3 den 5 ngay"
        date han_tra_cu
        date han_tra_de_xuat
        string trang_thai "ChoDuyet, DaDuyet, TuChoi"
        text ly_do_tu_choi
    }

    cuon_sach {
        string id_cuon_sach PK
        int so_lan_muon "Count"
        datetime ngay_tra_gan_nhat "30 min buffer"
        string trang_thai "SanSang, DangGiu, DangMuon, Mat, Hong"
    }

    chi_tiet_muon {
        int id PK
        int so_lan_gia_han "Max 1"
        string trang_thai
    }
```

---

### 4. Kiểm tra Stored Functions, Procedures, Triggers và Scheduled Events

| Thành phần CSDL | Tên định danh | Hiện trạng | Nhận xét kiến trúc & Đề xuất |
|---|---|:---:|---|
| **Function** | `fn_dem_so_luong_cuon_sach` | **ĐÃ CÓ** | Đếm số lượng cuốn sách theo mã đầu sách. Hoạt động tốt. |
| **Procedure** | `sp_cap_nhat_so_luong_dau_sach` | **ĐÃ CÓ** | Cập nhật tổng số sách vào `dau_sach.so_luong`. Hoạt động tốt. |
| **Triggers** | `tg_cuon_sach_after_insert`<br>`tg_cuon_sach_after_update`<br>`tg_cuon_sach_after_delete` | **ĐÃ CÓ** | Tự động đồng bộ `so_luong` khi thêm/sửa/xóa bản ghi `cuon_sach`. |
| **Function / Procedure cập nhật trạng thái sinh viên khi hết thời hạn học** | `sp_quet_het_han_sinh_vien` | **CHƯA CÓ** | Chưa tồn tại bất kỳ function hay procedure nào để kiểm tra sinh viên quá 4 năm đào tạo. |
| **Event tự động xử lý yêu cầu giữ sách hết hạn** | `evt_expire_book_holds` | **CHƯA CÓ** | Không có MySQL Event nào. |
| **Event xử lý thông báo sau 30 phút sách được trả** | `evt_notify_returned_favorites` | **CHƯA CÓ** | Không có MySQL Event nào. |

#### ⚠️ Phân tích ranh giới: Trigger/Procedure CSDL vs Backend Transaction
* **Nên đưa vào CSDL (Triggers & Virtual Columns & Constraints):**
  1. *Virtual Generated Column + Unique Key:* Ràng buộc chống đặt trùng một cuốn sách (`active_hold_copy`), chống sinh viên giữ trùng một đầu sách (`active_user_title_hold`). Đây là lớp phòng thủ vững chắc nhất, ngăn chặn 100% Race Condition ở mức engine InnoDB.
  2. *Trigger tăng `so_lan_muon`:* Khi `chi_tiet_muon` chuyển sang trạng thái `DangMuon`, Trigger tự động `UPDATE cuon_sach SET so_lan_muon = so_lan_muon + 1`.
* **Nên giữ ở Backend PHP (Transaction with Pessimistic Locking):**
  1. *Thuật toán phân bổ cuốn sách (Allocation logic):* Việc tính toán cuốn nào có số lần mượn ít nhất, mã nhỏ nhất, tính ngày nghỉ lễ Việt Nam, kiểm tra hạn mức phức tạp... xử lý bằng code PHP trong Transaction `SELECT ... FOR UPDATE` linh hoạt và dễ bảo trì, dễ viết Unit Test hơn rất nhiều so với viết Stored Procedure phức tạp trong MySQL.
  2. *Gửi email và thông báo:* Tuyệt đối không gọi gửi mail hoặc webservice từ trong Trigger/Procedure CSDL vì sẽ gây khóa chết kết nối (blocking I/O) và làm sập connection pool khi mạng chậm.

---

# PHẦN C – BUSINESS LOGIC AUDIT (KIỂM TOÁN QUY TRÌNH NGHIỆP VỤ)

| Nghiệp vụ | Hiện trạng trong Code | Thiếu gì | Rủi ro | Đề xuất kiến trúc |
|---|---|---|---|---|
| **1. Tra cứu & Giữ sách trực tuyến** | `book-detail/index.php` chỉ có nút bấm mẫu `id="borrow-demo"`, hiển thị ghi chú "Chưa tạo phiếu mượn". | Thiếu API xử lý giữ sách; thiếu thuật toán tự động phân bổ cuốn sách có số lần mượn ít nhất; thiếu bảng `yeu_cau_giu_sach`. | Hai sinh viên bấm giữ cùng lúc sẽ gây xung đột dữ liệu; sinh viên không biết được giữ cuốn nào. | Xây dựng API `POST /api/books/reserve` bọc trong `Database::transactionWithRetry`, khóa bản ghi `cuon_sach` bằng `FOR UPDATE`. |
| **2. Thuật toán phân bổ cuốn sách** | Không có. Trang chi tiết sách chỉ đếm tổng số bản `SanSang`. | Thuật toán truy vấn: `SELECT id_cuon_sach FROM cuon_sach WHERE id_dau_sach = :id AND trang_thai = 'SanSang' ORDER BY so_lan_muon ASC, id_cuon_sach ASC LIMIT 1 FOR UPDATE`. | Sách mới nhập không bao giờ được luân chuyển đồng đều nếu phân bổ ngẫu nhiên. | Bổ sung cột `so_lan_muon` vào `cuon_sach` và áp dụng câu lệnh ORDER BY trên. |
| **3. Thời hạn giữ N ngày làm việc** | Không có. | Thiếu logic loại trừ Thứ 7, Chủ nhật và danh mục ngày nghỉ lễ Việt Nam; thiếu bảng tham số cấu hình N ngày. | Sinh viên bị mất quyền giữ sách vào các kỳ nghỉ lễ dài ngày (Tết, 30/4 - 1/5). | Xây dựng Helper `WorkdayCalculator` tính chuẩn cộng ngày làm việc, lưu bảng danh mục ngày nghỉ lễ hoặc cấu hình. |
| **4. Giải phóng yêu cầu giữ sách hết hạn** | Không có. Chỉ có worker giải phóng đặt chỗ phòng đọc (`BookingExpirationService`). | Thiếu Service và CLI worker quét yêu cầu giữ sách quá hạn. | Sách bị giữ ảo (ghost reservation) vĩnh viễn, làm giảm số lượng sách phục vụ bạn đọc khác. | Tạo `ReservationExpirationService` và cron worker `bin/expire_reservations.php`, đồng thời chạy cơ chế kiểm tra lazy-expiration khi có người tra cứu đầu sách đó. |
| **5. Sinh viên tự hủy yêu cầu giữ** | Không có. | Thiếu API `POST /api/books/cancel-reservation` và giao diện quản lý yêu cầu trong `profile/index.php`. | Sinh viên đổi ý không muốn mượn nữa nhưng không thể hủy, sách bị giam đến khi tự hết hạn. | Thêm tab "Sách đang giữ" trong Profile, cho phép sinh viên hủy và cập nhật `cuon_sach` về lại `SanSang`. |
| **6. Lập phiếu mượn từ yêu cầu giữ sách** | Cán bộ tại quầy (`counter.js`) chỉ chạy dữ liệu giả lập `PM-MOCK-xx`. | Thiếu API cán bộ tra cứu yêu cầu giữ sách theo MSSV; thiếu thao tác chuyển `yeu_cau_giu_sach` thành `phieu_muon`. | Cán bộ thao tác nhầm cuốn sách khác với cuốn hệ thống đã chỉ định giữ cho sinh viên. | Khi cán bộ nhập MSSV, hiển thị danh sách cuốn đang giữ; cán bộ bấm "Xác nhận cấp sách" sẽ đóng yêu cầu giữ và tạo `phieu_muon`. |
| **7. Lập phiếu mượn trực tiếp không giữ trước** | `LoanRepository::createLoan` có code thật nhưng chưa nối API; giao diện quầy chỉ chạy Mock. | Thiếu API `POST /api/librarian/counter/loan`; thiếu kiểm tra ngày trả tránh Thứ 7/Chủ nhật. | Giao diện tại quầy không lưu dữ liệu vào CSDL MariaDB. | Đấu nối form quầy mượn với `LoanRepository::createLoan` qua Controller và CSRF Token. |
| **8. Quy tắc ngày trả (Tránh Thứ 7/CN)** | `LoanRepository::createLoan` hardcode cộng 14 ngày lịch (`+{$durationDays} days`). | Thiếu quy tắc lùi về Thứ 6 liền trước nếu ngày trả rơi vào Thứ 7 hoặc Chủ nhật; thiếu cấu hình hạn mượn 30 - 45 ngày. | Sinh viên phải đi trả sách vào ngày thư viện đóng cửa, dẫn đến bị phạt trễ hạn oan. | Bổ sung hàm nắn ngày: `if (date('N', $due) == 6) $due -= 1 day; if (date('N', $due) == 7) $due -= 2 days;`. |
| **9. Giới hạn 3 cuốn cùng lúc & Sách quá hạn** | Đã có trong `LoanRepository::getActiveLoansCount` và `hasOverdueLoans`. | Chưa cộng gộp số lượng sách đang giữ (`active_holds`) vào hạn mức 3 cuốn; chưa có cấu hình động từ Admin. | Sinh viên giữ 3 cuốn online rồi đến mượn thêm 3 cuốn tại quầy (vượt quá hạn mức 3 cuốn). | Sửa điều kiện: `(active_loans + active_holds) >= MAX_ALLOWED`. |
| **10. Giới hạn 3 cuốn trong khoảng một tháng** | Hoàn toàn chưa có. | Thiếu định nghĩa nghiệp vụ chính xác và thuật toán kiểm tra lịch sử mượn trong cửa sổ 30 ngày. | Mâu thuẫn logic khi sinh viên mượn và trả nhiều lần trong tháng. | Phân tích chi tiết tại Phần G để thống nhất thuật toán cửa sổ trượt (Sliding Window). |
| **11. Xác nhận trả sách tại quầy** | `LoanRepository::returnBook` có code thật nhưng giao diện `counter.js` chạy Mock. | Thiếu API `POST /api/librarian/counter/return`; thiếu ghi nhận lý do sách mất/hỏng không đưa về `SanSang`. | Thao tác trả sách tại quầy không cập nhật CSDL. | Đấu nối giao diện trả sách thực tế vào `LoanRepository::returnBook`. |
| **12. Khoảng chờ 30 phút sau khi trả & Thông báo yêu thích** | Hoàn toàn chưa có. Bảng `sach_yeu_thich` có sẵn nhưng không có logic thông báo. | Thiếu trường `ngay_tra_gan_nhat` trên `cuon_sach`; thiếu cơ chế ưu tiên 30 phút cho sinh viên vừa trả mượn lại; thiếu worker gửi thông báo. | Sinh viên khác nhảy vào mượn ngay tại quầy; người yêu thích không nhận được thông tin. | Khi trả sách: ghi nhận `ngay_tra_gan_nhat = NOW()`, sinh viên vừa trả có 30 phút mượn lại. Sau 30 phút worker phát thông báo cho list yêu thích. |
| **13. Quy trình gia hạn sách** | `LoanRepository::renewBook` gia hạn trực tiếp +7 ngày bằng cách ghép chuỗi `[DaGiaHan]`. | Thiếu bảng `yeu_cau_gia_han`; thiếu quy trình cán bộ duyệt/từ chối; thiếu kiểm tra xem sách có người đang chờ giữ hay không; thời gian gia hạn chưa theo chuẩn 3-5 ngày. | Sinh viên tự động được gia hạn mà cán bộ không kiểm soát được; gia hạn cả khi người khác đang chờ đọc cuốn sách đó. | Xây dựng quy trình 2 bước: Sinh viên gửi đề xuất gia hạn (3-5 ngày) -> Cán bộ duyệt trên màn hình quản lý. Chặn nếu có yêu cầu giữ sách đang chờ. |
| **14. Trạng thái sinh viên hết hạn 4 năm** | Hoàn toàn chưa có trong CSDL và backend. | Thiếu cột `ngay_nhap_hoc`, `ngay_het_han_hoc` trong `ho_so_nguoi_dung`; thiếu Procedure/Event quét tự động. | Sinh viên đã tốt nghiệp hoặc quá hạn đào tạo vẫn tiếp tục mượn sách thư viện. | Bổ sung cột thời hạn học, xây dựng Stored Procedure `sp_cap_nhat_trang_thai_sinh_vien` chạy qua MySQL Event hoặc cronjob. |
| **15. Nghiệp vụ Giảng viên mượn sách** | Hoàn toàn chưa có. Hệ thống chỉ hỗ trợ Sinh viên và Cán bộ. | Thiếu vai trò `LECTURER`; ràng buộc `ho_so_nguoi_dung.mssv` bắt buộc NOT NULL; thiếu chức năng tạo nhanh hồ sơ giảng viên; thiếu nghiệp vụ thu hồi sách ưu tiên giảng viên. | Không thể lập phiếu mượn cho giảng viên; không thể thu hồi sách hợp lệ. | Bổ sung vai trò `LECTURER`, cho phép `mssv` NULL, thêm chức năng hủy phiếu mượn của sinh viên kèm lý do bắt buộc và kích hoạt gửi email giải thích. |
| **16. Hủy yêu cầu/phiếu do sách mất, hỏng** | Chưa phân tách rõ ràng. | Thiếu trạng thái `CanBoHuy`, thiếu trường lưu lý do hủy và vết kiểm toán (audit trail). | Không giải trình được lý do vì sao một yêu cầu giữ sách của sinh viên bị hủy bỏ. | Bổ sung trường `ly_do_huy`, ghi log vào `nhat_ky_hoat_dong` và gửi email thông báo tự động. |

---

# PHẦN D – BACKEND AUDIT (KIỂM TOÁN TẦNG XỬ LÝ MÃ NGUỒN)

| Tệp tin (File Path) | Chức năng hiện tại | Vấn đề phát hiện | Đề xuất thay đổi kiến trúc |
|---|---|---|---|
| `app/Repositories/LoanRepository.php` | Xử lý mượn/trả/gia hạn cơ bản cho test suite. | 1. Hardcode hạn mượn 14 ngày, gia hạn 7 ngày.<br>2. Kiểm tra gia hạn bằng `str_contains($note, 'DaGiaHan')`.<br>3. Chưa kiểm tra ngày nghỉ cuối tuần.<br>4. Chưa hỗ trợ giữ sách và giảng viên. | Tái cấu trúc: Đọc tham số từ `cai_dat_he_thong`, sử dụng cột `so_lan_gia_han`, tích hợp kiểm tra ngày làm việc và quản lý yêu cầu giữ sách. |
| `app/Repositories/BookRepository.php` | Quản lý đầu sách, phân trang, CRUD sách thủ thư. | 1. `findById()` trả về danh sách bản sao nhưng không sắp xếp theo số lần mượn.<br>2. Không có hàm phân bổ cuốn sách vật lý tối ưu (`allocateBestCopyForHold`). | Bổ sung phương thức `allocateAvailableCopy($bookId)`: Khóa bằng `FOR UPDATE`, chọn cuốn `SanSang` có `so_lan_muon` nhỏ nhất. |
| `app/Repositories/UserRepository.php` | Tìm kiếm người dùng, xử lý duyệt thẻ sinh viên. | 1. Hàm tạo người dùng bắt buộc MSSV và Lớp học.<br>2. Chưa hỗ trợ tạo nhanh độc giả Giảng viên (chỉ có họ tên).<br>3. Chưa có hàm kiểm tra thời hạn đào tạo 4 năm. | Thêm phương thức `createLecturerProfile($fullName, $email = null)`, nới lỏng kiểm tra lớp học đối với Giảng viên. |
| `app/Services/Policies/LoanPolicy.php` | Định nghĩa các hằng số chính sách mượn sách. | Hardcode cố định: `MAX_ACTIVE_LOANS = 3`, `DEFAULT_LOAN_DAYS = 14`, `FINE_PER_DAY = 1000`. | Chuyển đổi sang đọc động từ CSDL qua `SettingsService`, chỉ giữ lại các giá trị này làm fallback mặc định. |
| `app/Controllers/LibrarianController.php` | Điều phối màn hình thủ thư (sách, duyệt thẻ). | Hoàn toàn chưa có các action xử lý quầy mượn trả: không có `createLoanAction()`, `returnBookAction()`, `cancelLoanAction()`. | Bổ sung các controller action tiếp nhận AJAX POST từ giao diện quầy mượn trả. |
| `app/Controllers/BookController.php` | Xử lý trang danh mục sách công khai (`/books`). | Chỉ xử lý tìm kiếm và phân trang; chưa có action xử lý đăng ký giữ sách (`reserveBook`) cho sinh viên. | Bổ sung action `reserve()` và `cancelReservation()`, kiểm tra CSRF và phiên đăng nhập Sinh viên. |
| `public/index.php` | Định tuyến (Router) và kiểm soát phân quyền (RBAC). | 1. Chưa khai báo route cho API giữ sách, trả sách, gia hạn sách.<br>2. Route `/librarian/counter` nạp thẳng view mà không qua Controller. | Bổ sung các route guard: `/api/loans/reserve`, `/api/loans/renew`, `/api/librarian/counter/loan`, `/api/librarian/counter/return`. |

---

# PHẦN E – FRONTEND AUDIT (KIỂM TOÁN GIAO DIỆN & LUỒNG THAO TÁC)

### 1. Hiện trạng các trang liên quan
1. **Trang Tra cứu & Chi tiết sách (`/books`, `/book-detail`):**
   * *Hiện trạng:* Đã có nút "Đăng ký mượn tài liệu" (`id="borrow-demo"`) và "Thêm vào yêu thích" (`id="favorite-demo"`).
   * *Đánh giá:* Giao diện rất đẹp, chuẩn học thuật 70 năm. Tuy nhiên nút mượn chỉ hiển thị alert demo bằng JS, chưa gửi request thật.
   * *Luồng cần sửa:* Khi sinh viên đã đăng nhập click "Đăng ký giữ sách" ➔ Gọi modal xác nhận (hiển thị thời hạn giữ N ngày làm việc, địa điểm nhận sách) ➔ Gửi API ➔ Cập nhật trạng thái thành "Đã giữ sách - Mã: YCG-xxx".
2. **Trang Cá nhân sinh viên (`/profile`):**
   * *Hiện trạng:* Đã có tab "Sách mượn" (chia nhóm Đang mượn & Lịch sử) và tab "Yêu thích".
   * *Thiếu sót:* Chưa có nút "Yêu cầu gia hạn" trong bảng sách đang mượn; chưa có tab "Sách đang giữ (Reservations)" để xem thời hạn đến nhận sách và nút tự hủy yêu cầu.
3. **Trang Quầy mượn/trả cán bộ (`/librarian/counter`):**
   * *Hiện trạng:* Form tạo phiếu mượn và modal trả sách hiện chỉ lưu trong mảng JavaScript tạm thời `counterLoans`, tải lại trang là mất.
   * *Luồng cần sửa:*
     * *Chế độ 1 - Xử lý theo yêu cầu giữ trước:* Cán bộ nhập MSSV ➔ Tự động hiển thị các cuốn sách sinh viên đã đặt giữ thành công kèm mã vạch ➔ Cán bộ chỉ cần quét mã vạch xác nhận ➔ Lập phiếu mượn chính thức.
     * *Chế độ 2 - Mượn trực tiếp tại quầy:* Cán bộ nhập MSSV/Mã GV và Mã vạch cuốn sách ➔ Hệ thống tự động kiểm tra điều kiện (không quá hạn, chưa vượt 3 cuốn) ➔ Tạo phiếu mượn thành công.
     * *Chế độ 3 - Trả sách:* Cán bộ quét mã vạch cuốn sách ➔ Hệ thống tự động load phiếu mượn tương ứng ➔ Hiển thị số ngày quá hạn, tiền phạt (nếu có) ➔ Bấm xác nhận trả ➔ Cuốn sách bước vào chu kỳ đệm 30 phút.
4. **Trang Quản lý Cấu hình Admin (`/admin/settings`):**
   * *Hiện trạng:* Hiện form cài đặt sơ đồ kệ và mức phạt chỉ lưu trên `localStorage`.
   * *Luồng cần sửa:* Bổ sung các trường nhập tham số mượn trả (Số ngày giữ sách N, Số cuốn tối đa, Thời hạn mượn, Số ngày gia hạn) và lưu trực tiếp vào CSDL qua API.

---

# PHẦN F – EMAIL VÀ NOTIFICATION AUDIT (KIỂM TOÁN THÔNG BÁO)

### 1. Hiện trạng hạ tầng Email
* **Thư viện Mailer:** **HOÀN TOÀN CHƯA CÓ**. `composer.json` không có `phpmailer/phpmailer` hay `symfony/mailer`. Hệ thống hiện không thể gửi email SMTP thực tế.
* **Cấu hình SMTP:** Chưa có cấu hình biến môi trường (`SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`) trong `.env` hay file config.
* **Hàng đợi Email (Email Queue):** Chưa có bảng CSDL để lưu trữ email chờ gửi; chưa có cron job chạy nền để gửi mail.

### 2. Phương án thiết kế Hạ tầng Email chuẩn hóa
Để không làm chậm trải nghiệm người dùng khi thao tác mượn/trả/giữ sách (tránh việc trình duyệt phải chờ máy chủ SMTP phản hồi 3-5 giây), hệ thống cần áp dụng kiến trúc **Asynchronous Outbox Pattern**:
1. Khi có sự kiện (Giữ sách, Hủy phiếu, Gia hạn...), backend chỉ ghi một bản ghi vào bảng `lich_su_email` với trạng thái `ChoGui` trong cùng CSDL Transaction. Thao tác này chỉ tốn ~1 mili-giây.
2. Một CLI Worker chạy nền (`bin/send_queued_emails.php`) được kích hoạt qua Windows Task Scheduler / Cron job định kỳ mỗi 1-2 phút:
   * Lấy các email có `trang_thai = 'ChoGui'` hoặc (`ThatBai` và `so_lan_thu < 3`).
   * Kết nối SMTP để gửi.
   * Gửi thành công ➔ Cập nhật `trang_thai = 'ThanhCong'`, ghi nhận `thoi_gian_gui`.
   * Gửi thất bại ➔ Tăng `so_lan_thu + 1`, ghi log lỗi vào `loi_chi_tiet` để retry sau.

### 3. Hướng dẫn thiết lập SMTP & Thử nghiệm an toàn (Dành riêng cho bạn trước khi triển khai)
1. **Lựa chọn máy chủ SMTP phù hợp:**
   * *Giai đoạn phát triển & Thử nghiệm (Khuyên dùng):* Sử dụng dịch vụ Mock SMTP miễn phí như **Mailtrap.io** hoặc **Ethereal Email**. Dịch vụ này cung cấp thông số SMTP ảo, toàn bộ email gửi đi sẽ được hứng vào hòm thư web của Mailtrap mà không gửi thật đến người dùng, tuyệt đối an toàn và không lo bị khóa tài khoản.
   * *Giai đoạn vận hành thực tế:* Sử dụng Gmail SMTP (yêu cầu bật xác thực 2 bước và tạo *Mật khẩu ứng dụng - App Password*) hoặc hệ thống Mail Server nội bộ của trường (`smtp.ussh.edu.vn`).
2. **Cấu hình chuẩn bị (Thêm vào file `.env` khi bạn sẵn sàng):**
   ```ini
   MAIL_DRIVER=smtp
   MAIL_HOST=sandbox.smtp.mailtrap.io
   MAIL_PORT=2525
   MAIL_USERNAME=your_mailtrap_username
   MAIL_PASSWORD=your_mailtrap_password
   MAIL_ENCRYPTION=tls
   MAIL_FROM_ADDRESS=thuvien.khoavan@ussh.edu.vn
   MAIL_FROM_NAME="Thư viện Khoa Văn học - USSH"
   ```

---

# PHẦN G – CÁC ĐIỂM NGHIỆP VỤ CẦN XÁC NHẬN (DECISION MATRIX)

Dưới đây là 6 bài toán nghiệp vụ phức tạp, cần làm rõ cách hiểu và thống nhất phương án trước khi viết code:

---

### Điểm 1: Cách tính "Giới hạn 3 cuốn trong khoảng một tháng"

#### 1. Vấn đề
Đặc tả nêu: *"Giới hạn 3 cuốn trong khoảng một tháng. Mốc tính dựa trên ngày mượn của cuốn sớm nhất và thời điểm một tháng sau. Khi sách được trả, hệ thống tính lại theo quyển muộn nhất"*. Quy tắc này khác biệt hoàn toàn với quy tắc "Mỗi sinh viên chỉ được mượn tối đa 3 cuốn cùng một lúc".

#### 2. Các cách hiểu có thể có
* **Cách hiểu A (Cửa sổ trượt cố định - Rolling Window 30 ngày):** Trong bất kỳ khoảng thời gian 30 ngày liên tục nào, tổng số lượt mượn sách mới của sinh viên không được vượt quá 3 lượt, bất kể sách đó đã trả hay chưa.
* **Cách hiểu B (Chu kỳ linh hoạt theo cuốn mở đầu):** Cuốn sách số 1 mượn vào ngày $D_1$ sẽ mở ra chu kỳ giới hạn kéo dài đến $D_1 + 30$ ngày. Trong 30 ngày này, sinh viên chỉ được mượn thêm tối đa 2 cuốn (tổng là 3). Nếu trả một cuốn, mốc chu kỳ dịch chuyển theo cuốn muộn nhất còn đang mượn.
* **Cách hiểu C (Giới hạn số lượng ấn phẩm mượn tích lũy trong tháng dương lịch):** Mỗi tháng dương lịch (ví dụ tháng 11), sinh viên chỉ có hạn ngạch tối đa 3 lượt mượn.

#### 3. Ưu và nhược điểm
* *Cách hiểu A:* Rất chặt chẽ, ngăn sinh viên "lướt sách" (mượn đọc xong trả ngay rồi mượn cuốn khác liên tục), nhưng có thể gây ức chế cho sinh viên ngành Văn học cần tham khảo nhiều tài liệu ngắn hạn để làm tiểu luận.
* *Cách hiểu B:* Rất khó biểu diễn bằng câu lệnh SQL chuẩn xác, dễ phát sinh lỗ hổng logic khi sinh viên mượn 3 cuốn cùng 1 ngày rồi trả rải rác.
* *Cách hiểu C:* Dễ hiểu với người dùng nhất nhưng bị hiện tượng biên (ngày 30 mượn 3 cuốn, ngày 1 tháng sau lại mượn tiếp 3 cuốn).

#### 4. Phương án đề xuất của Architect
Áp dụng **Thuật toán Cửa sổ trượt 30 ngày có điều kiện kết hợp (Rolling Quota Window):**
Hệ thống kiểm tra 2 điều kiện độc lập:
1. `Điều kiện 1 (Đang cầm giữ):` Số sách đang mượn (`DangMuon`) + Số sách đang giữ (`DangGiu`) $\le 3$.
2. `Điều kiện 2 (Lưu lượng tháng):` Số lượt phát sinh mượn mới trong vòng 30 ngày gần nhất $\le 3$. (Nếu trả sách sớm trong vòng 3 ngày mà không vi phạm, có thể được hoàn lại 1 lượt hạn ngạch).

#### 5. Câu hỏi cần xác nhận:
> *Bạn muốn áp dụng cách tính (A) - Giới hạn tối đa 3 lượt mượn trong vòng 30 ngày gần nhất bất kể đã trả hay chưa, hay chỉ cần giới hạn không được cầm quá 3 cuốn cùng một lúc?*

---

### Điểm 2: Cách tính ngày làm việc và Ngày nghỉ lễ Việt Nam

#### 1. Vấn đề
Thời hạn giữ sách tính theo $N$ ngày làm việc (không tính Thứ 7, Chủ nhật và ngày nghỉ lễ Việt Nam).

#### 2. Các cách hiểu
* **Cách hiểu A:** Chỉ loại trừ Thứ 7 và Chủ nhật (bỏ qua ngày lễ).
* **Cách hiểu B:** Loại trừ Thứ 7, Chủ nhật và một danh sách ngày nghỉ lễ cố định hàng năm (Tết Dương lịch 1/1, Giỗ Tổ 10/3 Âm lịch, 30/4, 1/5, Quốc khánh 2/9).

#### 3. Ưu và nhược điểm
Lịch âm của Việt Nam (Tết Nguyên Đán, Giỗ Tổ Hùng Vương) thay đổi theo từng năm dương lịch. Nếu hardcode thuật toán tính âm lịch trong PHP sẽ rất phức tạp và dễ sai sót.

#### 4. Phương án đề xuất của Architect
Xây dựng một bảng CSDL `ngay_nghi_le` (`ngay DATE PRIMARY KEY, ten_le VARCHAR(100), nam INT`). Đầu mỗi năm, Admin có thể cập nhật danh sách các ngày nghỉ lễ chính thức theo thông báo của Bộ LĐ-TB&XH. Helper PHP khi cộng ngày làm việc sẽ query bảng này và kiểm tra `date('N') NOT IN (6, 7)`.

#### 5. Câu hỏi cần xác nhận:
> *Dự án có chấp nhận giải pháp tạo bảng cấu hình `ngay_nghi_le` để lưu danh sách ngày lễ hàng năm không, hay chỉ cần loại trừ Thứ 7 và Chủ nhật?*

---

### Điểm 3: Thời điểm hết hạn giữ sách theo giờ

#### 1. Vấn đề
Đặc tả nêu: *"Thời hạn giữ sách tính từ thời điểm yêu cầu được xác nhận/phân bổ, không phải chỉ tính theo ngày"*.

#### 2. Các cách hiểu
* **Cách hiểu A (Chính xác từng giây):** Sinh viên đặt giữ lúc 09:15 sáng Thứ 2, với $N = 3$ ngày làm việc, hạn chót sẽ là đúng 09:15 sáng Thứ 5.
* **Cách hiểu B (Tính đến hết giờ làm việc của ngày làm việc thứ N):** Sinh viên đặt giữ bất kỳ giờ nào trong ngày Thứ 2, hạn chót sẽ là 17:00 (giờ đóng cửa thư viện) của ngày Thứ 5.

#### 3. Ưu và nhược điểm
* *Cách hiểu A:* Nghiêm ngặt nhưng bất tiện cho sinh viên (nếu đặt lúc 16:30 thì hạn chót nhận sách lúc 16:30, sinh viên kẹt tiết học sẽ không kịp đến quầy).
* *Cách hiểu B:* Hợp lý với nghiệp vụ thực tế của thư viện đại học, giúp sinh viên có trọn vẹn ca mở cửa cuối cùng để đến quầy.

#### 4. Phương án đề xuất của Architect
Thời điểm hết hạn được tính theo công thức: **Cộng đủ N ngày làm việc và làm tròn đến mốc kết thúc ca làm việc gần nhất của thư viện** (Ví dụ: 17:00 đối với ngày thường, hoặc đúng 24h/72h kể từ lúc bấm).

#### 5. Câu hỏi cần xác nhận:
> *Bạn muốn thời hạn giữ sách hết hạn chính xác đến từng phút (Timestamp + $N \times 24h$ làm việc) hay tính đến hết giờ đóng cửa thư viện của ngày làm việc thứ N?*

---

### Điểm 4: Cơ chế ưu tiên 30 phút sau khi sách được trả

#### 1. Vấn đề
Khi sách được trả: *"Trong 30 phút này, ưu tiên cho sinh viên vừa trả sách có thể tiếp tục mượn lại cuốn đó. Nếu sinh viên đó không mượn lại, sau 30 phút hệ thống thông báo cho những sinh viên đã yêu thích đầu sách"*.

#### 2. Rủi ro đồng thời phát sinh
Nếu trong 30 phút này:
1. Một sinh viên B khác đang đứng tại quầy và nhìn thấy cuốn sách trên bàn, yêu cầu cán bộ lập phiếu mượn ngay lập tức thì hệ thống có cho phép không?
2. Một sinh viên C trên web có được quyền bấm "Giữ sách" cho cuốn này không?

#### 3. Phương án đề xuất của Architect
* Trong vòng 30 phút kể từ lúc trả (`ngay_tra_gan_nhat`), trạng thái cuốn sách chuyển thành **`ChoMuonLai` (Return Grace Period)**.
* Trên Web: Nút giữ sách bị khóa tạm thời đối với tất cả mọi người, hiển thị nhãn *"Đang trong thời gian ưu tiên mượn lại"*.
* Tại Quầy: Cán bộ chỉ có thể lập phiếu mượn cuốn này nếu MSSV nhập vào đúng bằng MSSV của người vừa trả. Nếu nhập MSSV khác, hệ thống báo lỗi *"Cuốn sách đang trong thời gian đệm ưu tiên cho độc giả trước"*.
* Sau đúng 30 phút: Worker chuyển sách sang `SanSang` và kích hoạt bắn thông báo cho danh sách sinh viên yêu thích đầu sách.

#### 4. Câu hỏi cần xác nhận:
> *Phương án khóa hoàn toàn cuốn sách trong 30 phút (chỉ người vừa trả mới được mượn lại tại quầy, cấm toàn bộ sinh viên khác mượn hoặc giữ trên web) có đúng với kỳ vọng của bạn không?*

---

### Điểm 5: Thu hồi sách từ Sinh viên để ưu tiên Giảng viên

#### 1. Vấn đề
*"Có thể phát sinh trường hợp một cuốn sách đang được sinh viên mượn nhưng cần thu hồi để ưu tiên giảng viên. Cán bộ được phép hủy phiếu mượn của sinh viên theo nghiệp vụ ưu tiên giảng viên. Bắt buộc nhập lý do hủy"*.

#### 2. Phân tích tính toàn vẹn dữ liệu
Khi một cuốn sách đang ở trạng thái `DangMuon` (sinh viên đang cầm cuốn sách về nhà đọc):
* Nếu cán bộ bấm "Hủy phiếu mượn": Cuốn sách thực tế **vẫn đang nằm trong cặp của sinh viên**, chưa hề được mang trả lại bàn thư viện!
* Nếu hệ thống lập tức cho phép tạo phiếu mượn cuốn đó cho Giảng viên thì Giảng viên sẽ lấy cuốn sách vật lý nào để đọc?

#### 3. Phương án đề xuất của Architect
Cần phân biệt rõ giữa 2 khái niệm:
* **Yêu cầu Thu hồi khẩn cấp (Recall Request):** Cán bộ tạo lệnh thu hồi phiếu mượn ➔ Trạng thái phiếu mượn chuyển thành `YeuCauThuHoi` ➔ Hệ thống gửi email khẩn cấp cho sinh viên với nội dung yêu cầu hoàn trả sách trong vòng 24 - 48 giờ vì lý do phục vụ công tác giảng dạy của Giảng viên.
* **Xác nhận hoàn tất thu hồi:** Khi sinh viên mang sách đến quầy nộp lại ➔ Cán bộ nhấn xác nhận trả sách thu hồi ➔ Lúc này sách mới thực sự về kho `SanSang` ➔ Cán bộ mới lập phiếu mượn cho Giảng viên.
* *Tuyệt đối không đổi trạng thái cuốn sách thành "Sẵn sàng" khi sinh viên chưa thực tế mang sách đến trả tại quầy.*

#### 4. Câu hỏi cần xác nhận:
> *Bạn có đồng ý quy trình là gửi email yêu cầu sinh viên hoàn trả sách trước (Recall), đợi sinh viên mang sách trả tại quầy rồi mới cấp cho Giảng viên, thay vì hủy ngang phiếu mượn khi sách vẫn chưa ở thư viện không?*

---

### Điểm 6: Cập nhật trạng thái sinh viên tự động khi hết hạn 4 năm

#### 1. Vấn đề
*"Tôi muốn trạng thái này được tự động cập nhật bằng MySQL Function hoặc Procedure, không xử lý bằng PHP backend"*.

#### 2. Phân tích giới hạn kỹ thuật của Database
* **Stored Procedure trong MySQL không thể tự chạy nếu không có tác nhân gọi nó.**
* Để một Stored Procedure tự chạy định kỳ trong MySQL/MariaDB mà không cần PHP backend, bắt buộc phải bật tính năng **`MySQL Event Scheduler`** (`SET GLOBAL event_scheduler = ON;`) và tạo một `CREATE EVENT ... ON SCHEDULE EVERY 1 DAY`.
* Tuy nhiên, trên môi trường shared hosting hoặc một số bản cài đặt XAMPP mặc định, `event_scheduler` thường bị tắt (`OFF`) hoặc yêu cầu quyền `SUPER/SYSTEM_VARIABLES_ADMIN` để kích hoạt.

#### 3. Phương án đề xuất của Architect
Xây dựng giải pháp kết hợp **3 lớp bảo vệ (3-Layer Enforcement):**
1. *Lớp 1 (Procedure + Event trong CSDL):* Tạo Procedure `sp_cap_nhat_sinh_vien_het_han` và MySQL Event chạy lúc 00:01 mỗi đêm để quét các tài khoản có `ngay_het_han_hoc < CURDATE()`.
2. *Lớp 2 (Cron job CLI fallback):* Một lệnh cron chạy file PHP gọi procedure này phòng trường hợp Event Scheduler của MySQL bị tắt.
3. *Lớp 3 (On-the-fly check khi đăng nhập / giữ sách):* Mỗi khi sinh viên đăng nhập hoặc gửi yêu cầu giữ sách, câu truy vấn SQL luôn có điều kiện `AND (hs.ngay_het_han_hoc IS NULL OR hs.ngay_het_han_hoc >= CURDATE())`. Nếu đã quá hạn, hệ thống tự động từ chối ngay lập tức mà không phụ thuộc vào việc cron đã chạy hay chưa.

#### 4. Câu hỏi cần xác nhận:
> *Bạn có đồng ý áp dụng phương án 3 lớp này để đảm bảo an toàn 100%, không lo rủi ro khi Event Scheduler của MariaDB bị tắt không?*

---

# PHẦN H – KẾ HOẠCH TRIỂN KHAI THEO GIAI ĐOẠN (10 PHASES)

Kế hoạch được chia thành 10 giai đoạn tuần tự, có tính phụ thuộc chặt chẽ:

```text
[GIAI ĐOẠN 1: CSDL & Ràng buộc] 
       │
       ▼
[GIAI ĐOẠN 2: Bảng Cấu hình Admin] ➔ [GIAI ĐOẠN 9: UI Admin Settings]
       │
       ▼
[GIAI ĐOẠN 3: Quy trình Giữ sách] ➔ [GIAI ĐOẠN 4: Lập phiếu mượn tại Quầy]
       │                                          │
       ▼                                          ▼
[GIAI ĐOẠN 5: Trả sách & Đệm 30 phút] ◄───────────┘
       │
       ▼
[GIAI ĐOẠN 6: Gia hạn & Xử lý Quá hạn]
       │
       ▼
[GIAI ĐOẠN 7: Giảng viên & Hủy phiếu có lý do]
       │
       ▼
[GIAI ĐOẠN 8: Yêu thích & Email Outbox]
       │
       ▼
[GIAI ĐOẠN 10: Kiểm thử Toàn diện & Race Condition]
```

* **Giai đoạn 1 (Bắt buộc đầu tiên):** Tạo migration bổ sung các cột cho `cuon_sach`, `dau_sach`, `ho_so_nguoi_dung`, tạo các bảng `yeu_cau_giu_sach`, `yeu_cau_gia_han`, `cai_dat_he_thong`, `thong_bao`, `lich_su_email`. Bổ sung các ràng buộc Virtual Column Unique Key.
* **Giai đoạn 2:** Xây dựng `SettingsRepository` và `SettingsService` để đọc ghi các quy tắc nghiệp vụ động.
* **Giai đoạn 3:** Xây dựng logic Giữ sách: Thuật toán chọn cuốn sách có số lần mượn ít nhất, tạo yêu cầu giữ sách N ngày làm việc, worker tự động hủy khi hết hạn.
* **Giai đoạn 4:** Xây dựng quy trình Lập phiếu mượn tại quầy: Tiếp nhận sinh viên từ yêu cầu giữ sách hoặc mượn trực tiếp, kiểm tra hạn mức $\le 3$ cuốn, ngày trả tránh Thứ 7/CN.
* **Giai đoạn 5:** Xây dựng quy trình Trả sách: Xác nhận trả, tính phí quá hạn, đưa sách vào thời gian đệm ưu tiên 30 phút.
* **Giai đoạn 6:** Xây dựng quy trình Đề xuất & Duyệt gia hạn sách (3-5 ngày, tối đa 1 lần, chặn nếu có người giữ).
* **Giai đoạn 7:** Bổ sung vai trò `LECTURER`, tạo hồ sơ giảng viên nhanh, luồng thu hồi sách ưu tiên giảng viên kèm lý do.
* **Giai đoạn 8:** Tích hợp Outbox pattern cho email, thông báo sách yêu thích sau 30 phút trả.
* **Giai đoạn 9:** Đấu nối giao diện Admin quản lý cấu hình hệ thống trên web.
* **Giai đoạn 10:** Viết bộ Test Suites tự động bao phủ 19 kịch bản kiểm thử nghiệp vụ, bảo mật và đồng thời (Concurrency).

---

# PHẦN I – DANH SÁCH KIỂM THỬ ĐỀ XUẤT (19 TEST SCENARIOS)

| STT | Mã Test Case | Kịch bản kiểm thử | Kỳ vọng đầu ra |
|:---:|---|---|---|
| 1 | `TC-HOLD-01` | Sinh viên đủ điều kiện bấm giữ sách có sẵn. | Phân bổ chính xác cuốn có `so_lan_muon` ít nhất, mã nhỏ nhất. Sách đổi sang `DangGiu`. Tạo bản ghi `yeu_cau_giu_sach` với hạn N ngày làm việc. |
| 2 | `TC-HOLD-02` | Sinh viên bấm giữ sách khi tất cả các cuốn đều đang mượn/hỏng/giữ. | Báo lỗi thân thiện: "Hiện không còn cuốn sách nào khả dụng để giữ". |
| 3 | `TC-HOLD-03` | **Race condition:** Hai sinh viên gửi request giữ cùng một cuốn sách ở cùng một mili-giây. | Một sinh viên thành công, một sinh viên nhận lỗi hoặc được tự động chuyển sang cuốn tiếp theo. Cấm 100% hai yêu cầu giữ cùng 1 cuốn. |
| 4 | `TC-HOLD-04` | Quá hạn N ngày làm việc mà sinh viên không đến nhận sách. | Worker quét tự động chuyển yêu cầu sang `TuDongHetHan`, giải phóng `cuon_sach` về `SanSang`. |
| 5 | `TC-HOLD-05` | Sinh viên tự bấm hủy yêu cầu giữ sách còn hiệu lực. | Yêu cầu chuyển sang `NguoiDungHuy`, cuốn sách lập tức trở về `SanSang`. |
| 6 | `TC-HOLD-06` | Sinh viên gửi giữ 2 lần trên cùng 1 đầu sách. | Chặn ngay tại CSDL (bắt lỗi Unique Constraint `active_user_title_hold`). |
| 7 | `TC-LOAN-01` | Cán bộ xác nhận lập phiếu mượn từ một yêu cầu giữ sách hợp lệ. | Yêu cầu giữ chuyển thành `DaNhanSach`, tạo `phieu_muon` + `chi_tiet_muon`, cuốn sách chuyển từ `DangGiu` sang `DangMuon`. |
| 8 | `TC-LOAN-02` | Cán bộ lập phiếu mượn trực tiếp cho sinh viên không giữ trước. | Kiểm tra MSSV tồn tại, kiểm tra cuốn sách đang `SanSang`, tạo phiếu mượn thành công. |
| 9 | `TC-LOAN-03` | Sinh viên đã có 3 cuốn (đang mượn + đang giữ) cố gắng mượn thêm cuốn thứ 4. | Hệ thống từ chối: "Độc giả đã đạt hạn mức tối đa 3 cuốn". |
| 10 | `TC-LOAN-04` | Sinh viên đang có 1 cuốn quá hạn cố gắng giữ sách hoặc mượn sách mới. | Hệ thống chặn: "Độc giả có sách quá hạn chưa thanh toán/hoàn trả". |
| 11 | `TC-LOAN-05` | Tính hạn trả: Nếu ngày thứ 30 rơi vào Thứ 7 hoặc Chủ nhật. | Hạn trả tự động lùi về ngày Thứ 6 liền trước. |
| 12 | `TC-RETURN-01`| Cán bộ quét mã vạch xác nhận trả sách đúng hạn. | Cập nhật `ngay_tra_thuc_te`, chi tiết mượn sang `DaTra`, tiền phạt = 0. Cuốn sách bước vào trạng thái đệm 30 phút. |
| 13 | `TC-RETURN-02`| Cán bộ xác nhận sách bị mất hoặc hỏng nặng khi trả. | Cập nhật `cuon_sach` sang `Mat`/`Hong`, tạo phiếu phạt bồi thường, không đưa sách về `SanSang`. |
| 14 | `TC-RENEW-01` | Sinh viên gửi yêu cầu gia hạn 3 ngày trước hạn trả, sách không ai chờ. | Tạo bản ghi `yeu_cau_gia_han` chờ cán bộ duyệt. Cán bộ duyệt -> Cập nhật `han_tra` mới, `so_lan_gia_han = 1`. |
| 15 | `TC-RENEW-02` | Sinh viên yêu cầu gia hạn lần thứ 2 trên cùng một cuốn sách. | Chặn ngay lập tức: "Mỗi cuốn sách chỉ được gia hạn tối đa 1 lần". |
| 16 | `TC-RENEW-03` | Sinh viên yêu cầu gia hạn nhưng đầu sách đó đang có sinh viên khác chờ giữ. | Từ chối gia hạn: "Tài liệu đang có bạn đọc khác đăng ký giữ chỗ, không thể gia hạn". |
| 17 | `TC-BUFFER-01`| Sau khi sách được trả 15 phút, người khác cố mượn tại quầy/giữ online. | Hệ thống từ chối; chỉ người vừa trả mới được mượn lại trong 30 phút này. |
| 18 | `TC-BUFFER-02`| Sau đúng 31 phút kể từ khi trả sách. | Cuốn sách chuyển sang `SanSang`. Hệ thống tạo thông báo cho những sinh viên trong danh sách `sach_yeu_thich`. |
| 19 | `TC-LECTURER` | Cán bộ tạo phiếu mượn cho Giảng viên (chỉ có họ tên, không MSSV). | Tạo hồ sơ giảng viên thành công, gắn quyền ưu tiên, lập phiếu mượn hợp lệ. |

---

# PHẦN J – TÓM TẮT NGẮN GỌN (DÀNH CHO CHATGPT PHÂN TÍCH & QUYẾT ĐỊNH THIẾT KẾ)

> **Gửi ChatGPT / Lead Architect:**
> 
> Hệ thống **FoL Digital Library** hiện tại là PHP 8.2 MVC thuần, MariaDB 32 bảng, đã có cấu trúc `dau_sach`, `cuon_sach`, `phieu_muon`, `chi_tiet_muon` và repo `LoanRepository` với row-locking cơ bản.
> 
> **3 Điểm thiếu hụt cốt lõi cần làm rõ trước khi code:**
> 1. **Database:** Hoàn toàn **chưa có** 5 bảng: `yeu_cau_giu_sach`, `yeu_cau_gia_han`, `cai_dat_he_thong`, `thong_bao`, `lich_su_email`. Bảng `cuon_sach` thiếu cột `so_lan_muon` (để phân bổ công bằng) và trạng thái `DangGiu`. Bảng `ho_so_nguoi_dung` đang khóa cứng `mssv NOT NULL UNIQUE` (khiến không thể tạo Giảng viên).
> 2. **Hạ tầng Asynchronous:** Chưa có thư viện Mailer (PHPMailer), chưa có SMTP config. Không có MySQL Event nào đang hoạt động. Cần áp dụng Outbox pattern + CLI worker để quét giữ sách quá hạn và gửi mail.
> 3. **Mâu thuẫn nghiệp vụ cần bạn chốt:**
>    - Thuật toán "3 cuốn trong 1 tháng": Chọn (A) Rolling 30 ngày bất kể đã trả, hay (B) Không cầm quá 3 cuốn cùng lúc?
>    - Ngày làm việc: Có tạo bảng `ngay_nghi_le` để trừ ngày nghỉ lễ Việt Nam không hay chỉ trừ Thứ 7/CN?
>    - Thu hồi sách cho Giảng viên: Có đồng ý quy trình Recall (yêu cầu sinh viên mang trả trong 24h rồi mới cấp cho Giảng viên) để bảo đảm sách thực tế có ở thư viện không?
>    - Khóa 30 phút sau khi trả: Khóa hoàn toàn cuốn sách trong 30 phút (chỉ người vừa trả mới được mượn lại, cấm toàn bộ người khác) trước khi bắn thông báo cho danh sách yêu thích?
