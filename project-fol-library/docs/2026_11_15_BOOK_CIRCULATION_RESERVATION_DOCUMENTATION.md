# TÀI LIỆU KỸ THUẬT & QUY TRÌNH NGHIỆP VỤ MƯỢN TRẢ SÁCH
## HỆ THỐNG THƯ VIỆN KHOA VĂN HỌC (FoL DIGITAL LIBRARY)

- **Dự án:** Hệ thống Thư viện Khoa Văn học - Trường ĐHKHXH&NV, ĐHQG-HCM
- **Ngày lập:** 15/11/2026
- **Phiên bản:** 1.0 - Production Ready
- **Đối tượng sử dụng:** Lập trình viên, Quản trị viên hệ thống, Sinh viên thực hiện báo cáo đồ án / luận văn tốt nghiệp.

---

## MỤC LỤC
1. [TỔNG QUAN HỆ THỐNG & CÁC VAI TRÒ NGƯỜI DÙNG](#1-tổng-quan-hệ-thống--các-vai-trò-người-dùng)
2. [THIẾT KẾ KIẾN TRÚC DỮ LIỆU (DATABASE SCHEMA)](#2-thiết-kế-kiến-trúc-dữ-liệu-database-schema)
3. [QUY TRÌNH NGHIỆP VỤ CHI TIẾT (BUSINESS WORKFLOWS)](#3-quy-trình-nghiệp-vụ-chi-tiết-business-workflows)
   - 3.1. Quy trình 1: Tra cứu & Đặt giữ sách trực tuyến (Hold / Reservation)
   - 3.2. Quy trình 2: Lập phiếu mượn tại quầy (Counter Loan Creation)
   - 3.3. Quy trình 3: Trả sách & Đánh giá tình trạng bản sách (Return & Condition)
   - 3.4. Quy trình 4: Cửa sổ khóa ưu tiên 30 phút & Kích hoạt sách yêu thích (30-Minute Grace Window)
   - 3.5. Quy trình 5: Gia hạn sách (Loan Renewal)
   - 3.6. Quy trình 6: Quyền ưu tiên của Giảng viên & Thu hồi tài liệu (Lecturer Priority)
4. [KIẾN TRÚC XỬ LÝ NỀN & EMAIL OUTBOX (BACKGROUND WORKER)](#4-kiến-trúc-xử-lý-nền--email-outbox-background-worker)
5. [CẤU HÌNH NGHIỆP VỤ ĐỘNG & LỊCH NGHỈ LỄ](#5-cấu-hình-nghiệp-vụ-động--lịch-nghỉ-lễ)
6. [ĐẶC TẢ GIAO DIỆN LẬP TRÌNH ỨNG DỤNG (API SPECIFICATION)](#6-đặc-tả-giao-diện-lập-trình-ứng-dụng-api-specification)
7. [MA TRẬN KIỂM THỬ TỰ ĐỘNG & NGHIỆM THU (TEST MATRIX)](#7-ma-trận-kiểm-thử-tự-động--nghiệm-thu-test-matrix)

---

## 1. TỔNG QUAN HỆ THỐNG & CÁC VAI TRÒ NGƯỜI DÙNG

Phân hệ Lưu thông & Mượn trả tài liệu (Circulation & Reservation Module) của FoL Digital Library quản lý toàn bộ vòng đời của từng cuốn sách vật lý, từ lúc độc giả tra cứu, giữ sách trước, nhận sách tại quầy, gia hạn, trả sách cho đến xử lý sách hỏng/mất và thu hồi khẩn cấp cho giảng viên.

### Các vai trò tương tác chính:
1. **Sinh viên (STUDENT):**
   - Đã được duyệt thẻ thư viện, trong thời hạn học (<= 4 năm kể từ ngày nhập học).
   - Tra cứu đầu sách, đặt giữ sách trực tuyến (tối đa 2 cuốn đang giữ cùng lúc).
   - Mượn tối đa 3 cuốn sách cùng lúc; được yêu cầu gia hạn 1 lần nếu đáp ứng điều kiện.
   - Quản lý danh sách sách yêu thích và nhận thông báo khi có sách được trả lại.
2. **Giảng viên (LECTURER):**
   - Đối tượng bạn đọc đặc biệt của khoa, được tạo hồ sơ nhanh tại quầy (chỉ cần họ tên và email, không bắt buộc MSSV).
   - Hưởng chính sách thời gian mượn linh hoạt (mặc định 30 ngày) và hạn mức mượn cao hơn (tối đa 10 cuốn).
   - Được hưởng quyền **Ưu tiên mượn giảng dạy**: Khi toàn bộ bản sách của đầu sách đã được sinh viên mượn hết, giảng viên có thể yêu cầu thủ thư thu hồi 1 bản sách từ sinh viên (kèm lý do giảng dạy bắt buộc).
3. **Thủ thư (LIBRARIAN):**
   - Vận hành phân hệ quầy lưu thông: Tiếp nhận MSSV, chuyển đổi yêu cầu giữ sách thành phiếu mượn thực tế.
   - Lập phiếu mượn trực tiếp không cần sinh viên đặt trước.
   - Tiếp nhận trả sách, kiểm tra tình trạng vật lý (`SanSang`, `Hong`, `Mat`), ghi nhận lý do và thu tiền phạt quá hạn.
   - Phê duyệt hoặc từ chối các yêu cầu gia hạn sách từ sinh viên.
4. **Quản trị viên (ADMIN):**
   - Cấu hình các quy tắc nghiệp vụ động (thời hạn giữ, hạn mượn, mức phạt/ngày, hạn mức số sách) mà không cần can thiệp mã nguồn.
   - Quản lý danh mục ngày nghỉ lễ Việt Nam để hệ thống tự động loại trừ khi tính hạn trả sách.
   - Giám sát hàng đợi gửi mail (Outbox queue).

---

## 2. THIẾT KẾ KIẾN TRÚC DỮ LIỆU (DATABASE SCHEMA)

Kiến trúc cơ sở dữ liệu được thiết kế theo chuẩn CSDL quan hệ bậc 3 (3NF), tách bạch giữa **Đầu sách trừu tượng (`dau_sach`)** và **Bản sách vật lý cụ thể (`cuon_sach`)**, đảm bảo mỗi cuốn sách có một mã vạch/định danh duy nhất.

```mermaid
erDiagram
    dau_sach ||--o{ cuon_sach : "chứa các bản sách"
    cuon_sach ||--o{ chi_tiet_muon : "được mượn trong"
    phieu_muon ||--|{ chi_tiet_muon : "bao gồm"
    tai_khoan ||--o{ phieu_muon : "độc giả mượn"
    tai_khoan ||--o{ yeu_cau_giu_sach : "đặt giữ"
    cuon_sach ||--o{ yeu_cau_giu_sach : "được giữ"
    chi_tiet_muon ||--o{ yeu_cau_gia_han : "yêu cầu gia hạn"
    tai_khoan ||--o{ sach_yeu_thich : "đánh dấu thích"
    dau_sach ||--o{ sach_yeu_thich : "được đánh dấu"
    tai_khoan ||--o{ thong_bao : "nhận"
```

### 2.1. Bảng `cuon_sach` (Bản sách vật lý)
Quản lý từng cuốn sách thực tế trên giá sách:
- `id_cuon_sach` (PK, VARCHAR(50)): Mã định danh duy nhất của cuốn sách (ví dụ: `BK-0001-01`).
- `id_dau_sach` (FK, VARCHAR(50)): Liên kết đến thông tin tác phẩm/đầu sách.
- `trang_thai` (ENUM): `SanSang` (có sẵn trên giá), `DangGiuCho` (đang được sinh viên đặt giữ trực tuyến), `DangMuon` (đang có người mượn về), `BaoTri`, `Hong`, `Mat`.
- `so_lan_muon` (INT UNSIGNED, DEFAULT 0): Số lần cuốn sách đã được mượn trong quá khứ. Trường này là chìa khóa của thuật toán **Phân bổ công bằng** (Fair Allocation) để tránh việc một cuốn mới bị mượn liên tục gây hao mòn cục bộ.
- `ngay_tra_gan_nhat` (DATETIME NULL): Thời điểm cuốn sách được trả gần nhất. Dùng để thiết lập **cửa sổ khóa 30 phút**.
- `nguoi_tra_gan_nhat_id` (INT NULL): ID tài khoản vừa trả sách, người duy nhất được mượn lại cuốn sách này trong vòng 30 phút đầu tiên.

### 2.2. Bảng `yeu_cau_giu_sach` (Yêu cầu giữ sách trước)
Quản lý việc sinh viên đặt trước sách trực tuyến:
- `id_yeu_cau` (PK, INT AUTO_INCREMENT).
- `id_nguoi_dung` (FK, INT): Sinh viên đặt giữ.
- `id_dau_sach` (FK, VARCHAR(50)): Tác phẩm cần giữ.
- `id_cuon_sach` (FK, VARCHAR(50)): Cuốn sách vật lý cụ thể được hệ thống phân bổ tự động.
- `thoi_gian_yeu_cau` (DATETIME): Thời điểm bấm giữ sách.
- `thoi_gian_het_han` (DATETIME): Hạn chót sinh viên phải đến thư viện nhận sách (mặc định 24 giờ làm việc).
- `trang_thai` (ENUM): `DangGiu`, `DaNhanSach`, `DaHuy`, `HetHan`.
- **Ràng buộc toàn vẹn mức CSDL (Chống Race Condition & Spam):**
  - Cột sinh ảo `active_copy_hold` = `IF(trang_thai = 'DangGiu', id_cuon_sach, NULL)`
    => `UNIQUE KEY uq_active_copy_hold (active_copy_hold)`: **Tuyệt đối ngăn chặn 2 độc giả cùng giữ 1 cuốn sách**.
  - Cột sinh ảo `active_user_book_hold` = `IF(trang_thai = 'DangGiu', CONCAT(id_nguoi_dung, '_', id_dau_sach), NULL)`
    => `UNIQUE KEY uq_active_user_book_hold (active_user_book_hold)`: **Ngăn 1 sinh viên đặt giữ trùng 1 đầu sách nhiều lần**.

### 2.3. Bảng `phieu_muon` & `chi_tiet_muon` (Mượn & Trả sách)
- `phieu_muon`: Ghi nhận phiên giao dịch mượn tại quầy (`id_nguoi_muon`, `id_can_bo`, `ngay_muon`, `trang_thai`: `DangMuon`, `DaTra`, `QuaHan`, `DaHuy`).
- `chi_tiet_muon`: Chi tiết từng cuốn trong phiếu:
  - `id_cuon_sach`: Cuốn sách được mượn.
  - `han_tra`: Hạn trả thực tế (đã điều chỉnh không rơi vào T7, CN và ngày lễ).
  - `han_tra_goc`: Lưu lại hạn trả ban đầu trước khi gia hạn.
  - `ngay_tra_thuc_te`: Ngày độc giả mang trả sách.
  - `tinh_trang_tra`: `SanSang`, `Hong`, `Mat`.
  - `ly_do_tinh_trang`: Bắt buộc nhập văn bản giải trình nếu sách bị Hỏng hoặc Mất.
  - `tien_phat`: Số tiền phạt tính tự động nếu trả quá hạn (1.000đ/ngày).
  - `so_lan_gia_han`: Đếm số lần gia hạn (giới hạn tối đa = 1).

### 2.4. Bảng `yeu_cau_gia_han` (Yêu cầu gia hạn mượn)
- Ghi nhận yêu cầu gia hạn từ sinh viên: `id_chi_tiet_muon`, `so_ngay_xin_gia_han` (3–5 ngày), `ly_do`, `trang_thai` (`ChoDuyet`, `DaDuyet`, `TuChoi`), `id_can_bo_duyet`, `phan_hoi_can_bo`.

### 2.5. Bảng `cai_dat_he_thong` & `ngay_nghi_le`
- `cai_dat_he_thong`: Lưu trữ dạng Key-Value có phân loại kiểu (`INT`, `STRING`, `FLOAT`, `JSON`), quản lý 11 tham số:
  - `circulation_hold_expiry_hours`: Số giờ giữ sách (mặc định 24).
  - `circulation_student_max_borrow`: Số sách mượn tối đa của SV (mặc định 3).
  - `circulation_lecturer_max_borrow`: Số sách mượn tối đa của GV (mặc định 10).
  - `circulation_student_loan_days`: Số ngày mượn của SV (mặc định 14).
  - `circulation_lecturer_loan_days`: Số ngày mượn của GV (mặc định 30).
  - `circulation_fine_rate_per_day`: Mức phạt trễ hạn/ngày (mặc định 1000 VNĐ).
  - `circulation_return_grace_minutes`: Thời gian khóa ưu tiên người vừa trả (mặc định 30 phút).
  - `circulation_student_max_holds`: Số cuốn giữ tối đa (mặc định 2).
  - `circulation_max_renewal_times`: Số lần gia hạn tối đa (mặc định 1).
  - `circulation_min_renewal_days` / `circulation_max_renewal_days`: Biên độ gia hạn (3 - 5 ngày).
- `ngay_nghi_le`: Danh sách các ngày lễ chính thức của Việt Nam (Tết Dương lịch, Tết Nguyên Đán, Giỗ tổ Hùng Vương, 30/4 - 1/5, Quốc khánh) để dịch chuyển hạn trả sách.

### 2.6. Bảng `thong_bao` & `lich_su_email` (Outbox Pattern)
- `thong_bao`: Hiển thị thông báo trên giao diện web (in-app notification) cho sinh viên/giảng viên.
- `lich_su_email`: Hàng đợi gửi email bất đồng bộ (Outbox Queue) chống nghẽn I/O khi người dùng thao tác:
  - Ghi nhận: `email_nhan`, `tieu_de`, `noi_dung`, `loai_email`, `trang_thai` (`ChoGui`, `DaGui`, `ThatBai`), `so_lan_thu`, `thoi_gian_thu_tiep_theo`, `loi_cuoi_cung`.

---

## 3. QUY TRÌNH NGHIỆP VỤ CHI TIẾT (BUSINESS WORKFLOWS)

### 3.1. Quy trình 1: Tra cứu & Đặt giữ sách trực tuyến (Reservation)

Sinh viên sau khi đăng nhập và có thẻ thư viện hợp lệ có thể đặt giữ trước sách đang có sẵn trên giá để đến thư viện lấy sau.

```mermaid
sequenceDiagram
    autonumber
    actor SV as Sinh viên
    participant FE as Web Interface
    participant Ctrl as LoanController
    participant Repo as ReservationRepository
    participant DB as MariaDB (InnoDB)

    SV->>FE: Bấm "Giữ sách" tại trang Chi tiết sách
    FE->>Ctrl: POST /api/books/reserve {book_id}
    Ctrl->>Repo: reserveBook(userId, bookId)
    Repo->>DB: Kiểm tra điều kiện: Đã duyệt thẻ? Hết hạn 4 năm? Đang nợ quá hạn? Đã giữ tối đa 2 cuốn?
    alt Vi phạm điều kiện
        DB-->>Repo: Báo lỗi điều kiện
        Repo-->>Ctrl: Throw DomainException
        Ctrl-->>FE: HTTP 422: Thông báo lý do từ chối
    else Đủ điều kiện
        Repo->>DB: Bắt đầu Transaction (ACID)
        Repo->>DB: SELECT id_cuon_sach FROM cuon_sach WHERE id_dau_sach = :id AND trang_thai = 'SanSang' (không nằm trong 30p khóa trả) ORDER BY so_lan_muon ASC, id_cuon_sach ASC LIMIT 1 FOR UPDATE
        DB-->>Repo: Trả về cuốn sách tối ưu (Fair Allocation)
        Repo->>DB: UPDATE cuon_sach SET trang_thai = 'DangGiuCho'
        Repo->>DB: INSERT INTO yeu_cau_giu_sach (id_nguoi_dung, id_dau_sach, id_cuon_sach, thoi_gian_het_han, trang_thai = 'DangGiu')
        Repo->>DB: INSERT INTO thong_bao & INSERT INTO lich_su_email (Xếp hàng gửi mail xác nhận)
        Repo->>DB: COMMIT Transaction
        Repo-->>Ctrl: Trả về kết quả thành công + thời gian hết hạn
        Ctrl-->>FE: HTTP 200: {success: true, message, hold_id, copy_id, expire_at}
        FE-->>SV: Cập nhật giao diện: Đã giữ thành công cuốn BK-xxx
    end
```

#### Thuật toán phân bổ công bằng (Fair Allocation Algorithm):
Hệ thống không chọn bản sách ngẫu nhiên hay lấy cuốn đầu tiên cố định. Câu truy vấn:
```sql
SELECT `id_cuon_sach`
FROM `cuon_sach`
WHERE `id_dau_sach` = :book_id
  AND `trang_thai` = 'SanSang'
  AND (
    `ngay_tra_gan_nhat` IS NULL 
    OR `ngay_tra_gan_nhat` <= :lock_threshold 
    OR `nguoi_tra_gan_nhat_id` = :user_id
  )
ORDER BY `so_lan_muon` ASC, `id_cuon_sach` ASC
LIMIT 1
FOR UPDATE;
```
- **Ý nghĩa:**
  1. Chỉ chọn sách có trạng thái `SanSang`.
  2. Tôn trọng cửa sổ 30 phút (nếu vừa có người trả, người khác không được lấy cuốn này).
  3. Sắp xếp `so_lan_muon ASC`: Cuốn nào ít được mượn nhất trong lịch sử sẽ được ưu tiên đưa ra trước, giúp các bản sách vật lý có độ hao mòn đồng đều.
  4. Khóa `FOR UPDATE`: Đảm bảo hai sinh viên bấm giữ cùng mili-giây không bao giờ chọn trùng 1 cuốn sách.

---

### 3.2. Quy trình 2: Lập phiếu mượn tại quầy (Counter Loan Creation)

Sinh viên đến quầy thư viện để nhận sách (đã đặt trước hoặc mượn trực tiếp tại chỗ).

#### Luồng 2A: Mượn từ yêu cầu giữ sách (Create from Hold)
1. Sinh viên xuất trình thẻ sinh viên hoặc đọc MSSV.
2. Thủ thư nhập MSSV vào ô tìm kiếm tại giao diện `/librarian/counter`.
3. Hệ thống hiển thị danh sách các cuốn sách sinh viên đang giữ (`yeu_cau_giu_sach` ở trạng thái `DangGiu`).
4. Thủ thư bấm **"Lập phiếu mượn"**:
   - Hệ thống kiểm tra lại hạn mức: Sinh viên không được mượn quá 3 cuốn cùng lúc, không nợ sách quá hạn.
   - Tính toán ngày hết hạn (`han_tra`): Sử dụng `WorkdayService::calculateDueDate(14 ngày)`. Nếu ngày thứ 14 rơi vào Thứ 7 hoặc Chủ nhật, hệ thống tự động đẩy lùi về **Thứ Sáu trước đó**; nếu trùng ngày nghỉ lễ, đẩy lùi về ngày làm việc liền trước.
   - Cập nhật trạng thái `yeu_cau_giu_sach` -> `DaNhanSach`.
   - Cập nhật trạng thái `cuon_sach` -> `DangMuon`, đồng thời tăng `so_lan_muon = so_lan_muon + 1`.
   - Tạo bản ghi trong `phieu_muon` và `chi_tiet_muon`.

#### Luồng 2B: Mượn trực tiếp không cần giữ trước (Direct Loan)
1. Độc giả mang sách từ giá sách lại quầy.
2. Thủ thư quét/nhập MSSV độc giả và mã vạch cuốn sách (`id_cuon_sach`).
3. Hệ thống kiểm tra: Cuốn sách phải ở trạng thái `SanSang`. Nếu cuốn sách vừa được trả chưa đầy 30 phút, chỉ độc giả vừa trả mới được phép mượn lại trực tiếp cuốn này.
4. Hệ thống lập phiếu mượn tương tự như Luồng 2A.

---

### 3.3. Quy trình 3: Trả sách & Đánh giá tình trạng bản sách (Return & Condition Assessment)

Khi độc giả đem sách đến quầy trả:
1. Thủ thư tra cứu mã phiếu mượn hoặc mã cuốn sách.
2. Hệ thống hiển thị modal **"Xác nhận trả sách"**:
   - Thủ thư chọn tình trạng thực tế của cuốn sách:
     - `SanSang`: Sách nguyên vẹn, tốt, có thể đưa lại giá sách.
     - `Hong`: Sách bị rách, gãy gáy, vẽ bậy, ướt,...
     - `Mat`: Độc giả làm mất sách.
   - **Ràng buộc bắt buộc:** Nếu chọn `Hong` hoặc `Mat`, thủ thư **bắt buộc phải nhập nội dung giải trình lý do** tại ô `ly_do_tinh_trang`. Hệ thống sẽ từ chối nếu để trống.
3. **Tính toán tiền phạt trễ hạn tự động:**
   ```php
   $overdueDays = max(0, (strtotime($today) - strtotime($dueDate)) / 86400);
   $fineAmount = $overdueDays * 1000; // 1.000 VNĐ / ngày trễ
   ```
   Tiền phạt được ghi nhận vào cột `tien_phat` của `chi_tiet_muon`.
4. **Cập nhật trạng thái:**
   - Phiếu mượn: Cập nhật `ngay_tra_thuc_te`, `tinh_trang_tra`, `ly_do_tinh_trang`, `tien_phat`. Nếu toàn bộ sách trong phiếu đã trả, phiếu chuyển thành `DaTra`.
   - Cuốn sách:
     - Nếu tình trạng là `SanSang`: Cập nhật `trang_thai = 'SanSang'`, thiết lập `ngay_tra_gan_nhat = NOW()`, `nguoi_tra_gan_nhat_id = id_doc_gia`.
     - Nếu tình trạng là `Hong`: Cập nhật `trang_thai = 'Hong'`.
     - Nếu tình trạng là `Mat`: Cập nhật `trang_thai = 'Mat'`.

---

### 3.4. Quy trình 4: Cửa sổ khóa ưu tiên 30 phút & Sách yêu thích (30-Minute Grace Window)

Để giải quyết bài toán độc giả vừa mang sách đến trả tại quầy nhưng muốn làm thủ tục mượn lại ngay (tránh bị sinh viên khác vừa bấm online trên mạng cướp mất cuốn sách đang cầm trên tay):

1. **Giai đoạn 30 phút đầu tiên ($T \le 30$ phút):**
   - Cuốn sách được chuyển về trạng thái `SanSang`, nhưng gắn nhãn `ngay_tra_gan_nhat` và `nguoi_tra_gan_nhat_id`.
   - Bất kỳ độc giả nào khác khi bấm giữ sách trên web hoặc mượn tại quầy đều bị thuật toán loại trừ cuốn này ra khỏi danh sách khả dụng.
   - Chỉ duy nhất người vừa trả mới có quyền mượn lại ngay lập tức.
2. **Giai đoạn sau 30 phút ($T > 30$ phút):**
   - Khóa ưu tiên tự động hết hiệu lực mà không cần can thiệp CSDL (nhờ điều kiện `ngay_tra_gan_nhat <= NOW() - 30 MIN`).
   - Lúc này, cuốn sách mở hoàn toàn cho toàn thể cộng đồng.
   - Khi cuốn sách chính thức khả dụng cho người khác, hệ thống kích hoạt hàm `notifyFavoriteUsers(bookId)`:
     - Quét bảng `sach_yeu_thich` để tìm tất cả sinh viên đang theo dõi đầu sách này.
     - Tự động tạo bản ghi `thong_bao` (in-app) và xếp hàng gửi email thông báo: *"Tác phẩm [Tên sách] bạn yêu thích hiện đã có bản sách sẵn sàng tại thư viện!"*.

---

### 3.5. Quy trình 5: Gia hạn sách (Loan Renewal)

Sinh viên đang mượn sách có thể xin gia hạn thêm thời gian đọc sách trực tiếp trên trang Hồ sơ cá nhân (`/profile`):

```mermaid
flowchart TD
    Start([Sinh viên bấm 'Gia hạn' trên web]) --> C1{Sách đã quá hạn?}
    C1 -- Có --> Block1[Từ chối: Sách quá hạn không được gia hạn]
    C1 -- Không --> C2{Đã gia hạn lần nào chưa?}
    C2 -- Đã gia hạn (>=1) --> Block2[Từ chối: Mỗi cuốn chỉ được gia hạn tối đa 1 lần]
    C2 -- Chưa --> C3{Có người khác đang đặt giữ đầu sách này?}
    C3 -- Có người chờ --> Block3[Từ chối: Đầu sách đang có độc giả khác xếp hàng chờ mượn]
    C3 -- Không có ai chờ --> Submit[Tạo yêu cầu gia hạn vào 'yeu_cau_gia_han' trạng thái ChoDuyet]
    
    Submit --> LibReview[Thủ thư xem danh sách yêu cầu tại quầy]
    LibReview --> Decision{Quyết định}
    Decision -- Từ chối --> Reject[Cập nhật trạng thái TuChoi + Ghi rõ lý do phản hồi]
    Reject --> NotifyReject[Bắn thông báo & email cho sinh viên]
    Decision -- Duyệt --> Approve[Cộng thêm 3-5 ngày làm việc vào han_tra]
    Approve --> UpdateDetail[Cập nhật so_lan_gia_han = 1, han_tra mới, gia_han_boi = id_can_bo]
    UpdateDetail --> NotifyApprove[Bắn thông báo & email xác nhận hạn trả mới cho SV]
```

---

### 3.6. Quy trình 6: Quyền ưu tiên của Giảng viên & Thu hồi tài liệu (Lecturer Priority & Recall)

Để đáp ứng nhu cầu nghiên cứu và giảng dạy cấp bách của Khoa:
1. **Tạo nhanh hồ sơ Giảng viên tại quầy:**
   - Thủ thư chỉ cần nhập Họ tên và Email `@fol.ussh.edu.vn` (hoặc `@ussh.edu.vn`).
   - Hệ thống tự động cấp tài khoản với vai trò `LECTURER` (ID 4), `mssv = NULL`, được miễn bước nộp ảnh thẻ sinh viên.
2. **Quy trình Thu hồi ưu tiên (Priority Recall):**
   - Khi giảng viên cần gấp 1 cuốn sách phục vụ bài giảng mà tất cả các bản sách của đầu sách đó đều đang bị sinh viên mượn hết.
   - Thủ thư thực hiện thao tác **"Thu hồi ưu tiên cho Giảng viên"**:
     - Chọn 1 lượt mượn của sinh viên (ưu tiên lượt mượn còn thời hạn dài nhất hoặc gần hạn nhất).
     - **Bắt buộc nhập lý do thu hồi**: Ví dụ *"Phục vụ môn Văn học hiện đại Việt Nam K2026"*.
     - Hệ thống rút ngắn hạn trả của sinh viên về ngày hiện tại (`han_tra = CURRENT_DATE`).
     - Tự động tạo thông báo khẩn cấp và gửi email ưu tiên cao đến sinh viên: Yêu cầu sinh viên đem sách hoàn trả thư viện trong vòng 24–48 giờ, nêu rõ lý do chính đáng của Khoa.

---

## 4. KIẾN TRÚC XỬ LÝ NỀN & EMAIL OUTBOX (BACKGROUND WORKER)

Để đảm bảo hiệu năng website luôn đạt tốc độ phản hồi dưới **200ms**, hệ thống áp dụng mẫu kiến trúc **Transactional Outbox Pattern**:
- Các tác vụ gửi email không được thực hiện đồng bộ trong chu kỳ HTTP Request.
- Khi có sự kiện (Giữ sách thành công, Duyệt gia hạn, Thu hồi sách, Báo sách yêu thích), service chỉ ghi một bản ghi vào bảng `lich_su_email` trong cùng CSDL Transaction.

### Kịch bản CLI Worker (`bin/circulation_worker.php`):
Worker được thiết kế chạy ngầm thông qua lệnh dòng lệnh:
```bash
php bin/circulation_worker.php
```

#### Các nhiệm vụ tự động của Worker:
1. **Xử lý hàng đợi gửi Email (Outbox Processing):**
   - Quét tối đa 50 email ở trạng thái `ChoGui` hoặc `ThatBai` (nhưng đã đến `thoi_gian_thu_tiep_theo`).
   - Gửi qua dịch vụ SMTP.
   - Nếu gửi thất bại: Tăng `so_lan_thu = so_lan_thu + 1`. Áp dụng thuật toán **Thử lại lũy thừa lùi (Exponential Backoff)**:
     $$\Delta t = 60 \times 2^{\text{so\_lan\_thu}} \text{ (giây)}$$
     Lần 1: Thử lại sau 2 phút; Lần 2: 4 phút; Lần 3: 8 phút... Tối đa thử lại 5 lần trước khi đánh dấu thất bại vĩnh viễn.
2. **Tự động giải phóng sách đặt giữ quá 24 giờ:**
   - Quét bảng `yeu_cau_giu_sach` tìm các yêu cầu `DangGiu` có `thoi_gian_het_han <= NOW()`.
   - Chuyển trạng thái yêu cầu sang `HetHan`.
   - Đưa cuốn sách vật lý tương ứng từ `DangGiuCho` trở về `SanSang`.
3. **Quét sinh viên quá hạn đào tạo 4 năm:**
   - Thực thi Stored Procedure `CALL sp_cap_nhat_sinh_vien_het_han()`.
   - Tự động chuyển `trang_thai_hoc = 'HetHan'` đối với các sinh viên có `ngay_het_han_hoc <= CURRENT_DATE` (hoặc sau 4 năm kể từ `ngay_nhap_hoc`), lập tức vô hiệu hóa quyền bấm giữ và mượn sách mới.

---

## 5. CẤU HÌNH NGHIỆP VỤ ĐỘNG & LỊCH NGHỈ LỄ

### 5.1. Dịch vụ tính toán ngày làm việc (`WorkdayService`)
Hạn trả sách và hạn giữ sách được tính toán chặt chẽ thông qua `WorkdayService`:
- **Loại trừ ngày cuối tuần:** Tự động bỏ qua Thứ Bảy và Chủ Nhật.
- **Loại trừ ngày nghỉ lễ quốc gia:** Tra cứu thời gian thực trong bảng `ngay_nghi_le`.
- **Nguyên tắc dịch chuyển hạn trả (Weekend Snapping):** Nếu ngày thứ $N$ của kỳ hạn mượn vô tình rơi vào Thứ Bảy, Chủ Nhật hoặc ngày Lễ, hệ thống sẽ **tự động co ngắn thời hạn về ngày làm việc liền trước (thường là Thứ Sáu)** để độc giả kịp đến trả sách trong giờ hành chính của thư viện, tránh bị phát sinh tiền phạt oan ngoài ý muốn.

---

## 6. ĐẶC TẢ GIAO DIỆN LẬP TRÌNH ỨNG DỤNG (API SPECIFICATION)

Toàn bộ 15 API endpoints phục vụ phân hệ Lưu thông & Mượn trả:

| STT | Phương thức | Đường dẫn API | Vai trò / Quyền hạn | Mục đích nghiệp vụ |
|:---:|:---:|:---|:---|:---|
| 1 | `POST` | `/api/books/reserve` | `role:STUDENT` | Sinh viên bấm đặt giữ sách trực tuyến |
| 2 | `POST` | `/api/books/cancel-reservation` | `role:STUDENT` | Sinh viên tự hủy yêu cầu giữ sách |
| 3 | `POST` | `/api/loans/renew-request` | `role:STUDENT` | Sinh viên gửi yêu cầu gia hạn mượn sách |
| 4 | `POST` | `/api/favorites/toggle` | `role:STUDENT` | Bật/tắt theo dõi sách yêu thích |
| 5 | `GET` | `/api/librarian/counter/data` | `permission:loan.confirm` | Lấy dữ liệu tổng hợp tại quầy (danh sách giữ, mượn) |
| 6 | `POST` | `/api/librarian/counter/create-from-hold` | `permission:loan.confirm` | Chuyển yêu cầu giữ sách thành phiếu mượn thực |
| 7 | `POST` | `/api/librarian/counter/create-loan` | `permission:loan.confirm` | Lập phiếu mượn trực tiếp không cần giữ trước |
| 8 | `POST` | `/api/librarian/counter/return-book` | `permission:loan.confirm` | Xác nhận trả sách, ghi nhận tình trạng + phạt trễ |
| 9 | `POST` | `/api/librarian/counter/renew/approve` | `permission:loan.confirm` | Thủ thư duyệt yêu cầu gia hạn |
| 10 | `POST` | `/api/librarian/counter/renew/reject` | `permission:loan.confirm` | Thủ thư từ chối yêu cầu gia hạn |
| 11 | `POST` | `/api/librarian/counter/recall-loan` | `permission:loan.confirm` | Thu hồi sách ưu tiên cho Giảng viên |
| 12 | `POST` | `/api/librarian/counter/create-lecturer` | `permission:loan.confirm` | Tạo nhanh tài khoản Giảng viên tại quầy |
| 13 | `POST` | `/api/admin/settings/update` | `permission:setting.manage` | Cập nhật cấu hình tham số nghiệp vụ động |
| 14 | `POST` | `/api/admin/holidays/add` | `permission:setting.manage` | Thêm ngày nghỉ lễ mới vào CSDL |
| 15 | `POST` | `/api/admin/holidays/delete` | `permission:setting.manage` | Xóa ngày nghỉ lễ khỏi danh mục |

---

## 7. MA TRẬN KIỂM THỬ TỰ ĐỘNG & NGHIỆM THU (TEST MATRIX)

Toàn bộ nghiệp vụ trên được bảo chứng bởi bộ kiểm thử tự động độc lập [`tests/Unit/BookCirculationReservationTest.php`](file:///e:/Repo%20Project/IS207_HTTP_Project/project-fol-library/tests/Unit/BookCirculationReservationTest.php) gồm **23 kịch bản kiểm thử toàn diện** (Tỷ lệ đạt chuẩn: **23/23 PASS - 100%**):

```
================================================================================
   KIỂM THỬ TOÀN DIỆN LƯU THÔNG & ĐẶT GIỮ SÁCH (CIRCULATION & RESERVATION)
================================================================================
 [PASS] TC01: Giữ sách thành công khi cuốn sách sẵn sàng (24h làm việc)
 [PASS] TC02: Phân bổ công bằng (Fair Allocation) chọn cuốn ít mượn nhất
 [PASS] TC03: Chặn giữ sách khi không còn bản sách nào sẵn sàng
 [PASS] TC04: Chặn một sinh viên giữ trùng lặp cùng một đầu sách
 [PASS] TC05: Chặn sinh viên chưa duyệt thẻ thư viện đặt giữ sách
 [PASS] TC06: Chặn sinh viên hết hạn học (quá 4 năm) đặt giữ sách
 [PASS] TC07: Chặn giữ sách khi đang có sách mượn quá hạn
 [PASS] TC08: Chặn vượt quá giới hạn số lượng sách được giữ cùng lúc (tối đa 2)
 [PASS] TC09: Thủ thư tạo phiếu mượn thành công từ yêu cầu giữ sách hợp lệ
 [PASS] TC10: Tạo phiếu mượn trực tiếp tại quầy không qua đặt trước
 [PASS] TC11: Trả sách đúng hạn thành công (Tình trạng SanSang, 0đ phạt)
 [PASS] TC12: Trả sách quá hạn tự động tính tiền phạt chính xác (1.000đ/ngày)
 [PASS] TC13: Ghi nhận tình trạng sách Hỏng/Mất kèm lý do bắt buộc
 [PASS] TC14: Cửa sổ 30 phút ưu tiên người vừa trả sách mượn lại
 [PASS] TC15: Cho phép sinh viên gửi yêu cầu gia hạn sách (3-5 ngày)
 [PASS] TC16: Chặn gia hạn khi sách đã bị mượn quá hạn
 [PASS] TC17: Chặn gia hạn lần 2 (Mỗi cuốn chỉ được gia hạn tối đa 1 lần)
 [PASS] TC18: Chặn gia hạn khi đang có sinh viên khác xếp hàng giữ sách
 [PASS] TC19: Thủ thư phê duyệt yêu cầu gia hạn và cập nhật hạn trả mới
 [PASS] TC20: Thủ thư từ chối yêu cầu gia hạn kèm lý do phản hồi
 [PASS] TC21: Tạo nhanh hồ sơ Giảng viên tại quầy (MSSV để trống)
 [PASS] TC22: Thu hồi sách ưu tiên cho Giảng viên kèm lý do bắt buộc
 [PASS] TC23: Tự động gửi thông báo và email cho sinh viên có sách yêu thích
--------------------------------------------------------------------------------
KẾT QUẢ: 23/23 kịch bản ĐẠT (100%)
================================================================================
```

---

## 8. HƯỚNG DẪN TRÍCH XUẤT CHO BÁO CÁO ĐỒ ÁN / LUẬN VĂN

Khi đưa nội dung này vào báo cáo đồ án môn học hoặc khóa luận tốt nghiệp, bạn có thể trích xuất theo các chương mục sau:
1. **Chương Phân tích Yêu cầu:** Trích xuất [Mục 1 (Tổng quan & Vai trò)](#1-tổng-quan-hệ-thống--các-vai-trò-người-dùng) và các quy tắc nghiệp vụ tại [Mục 3](#3-quy-trình-nghiệp-vụ-chi-tiết-business-workflows).
2. **Chương Thiết kế Hệ thống:** Trích xuất sơ đồ ERD, thiết kế chi tiết các bảng CSDL tại [Mục 2](#2-thiết-kế-kiến-trúc-dữ-liệu-database-schema) và các Sequence Diagram tại [Mục 3.1 & 3.5](#31-quy-trình-1-tra-cứu--đặt-giữ-sách-trực-tuyến-reservation).
3. **Chương Triển khai & Cài đặt:** Trích xuất kiến trúc Outbox Worker tại [Mục 4](#4-kiến-trúc-xử-lý-nền--email-outbox-background-worker) và Bảng danh mục API tại [Mục 6](#6-đặc-tả-giao-diện-lập-trình-ứng-dụng-api-specification).
4. **Chương Đánh giá & Kiểm thử:** Trích xuất Ma trận kiểm thử 23 kịch bản tại [Mục 7](#7-ma-trận-kiểm-thử-tự-động--nghiệm-thu-test-matrix).

