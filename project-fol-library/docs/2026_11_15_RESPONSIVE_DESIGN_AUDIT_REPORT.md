# BÁO CÁO TOÀN DIỆN: KIỂM TOÁN THIẾT KẾ ĐÁP ỨNG (RESPONSIVE DESIGN AUDIT)
## Dự án: Hệ Thống Thư Viện Số Khoa Văn Học (FoL Digital Library) — USSH · VNU-HANOI
**Ngày kiểm toán:** 15/11/2026  
**Thời gian cập nhật:** 17:15 (GMT+7)  
**Vai trò kiểm định:** Senior Frontend Engineer & UI/UX Architect  
**Môi trường kiểm tra:** PHP 8.2.12 MVC + Vanilla CSS3 (Custom 70-Years Design System) + Vanilla JS (ES6+)  
**Dải thiết bị mục tiêu:** Desktop (1920px, 1440px), Laptop (1366px, 1280px), Tablet (768px, 820px), Mobile (390px, 375px, 360px)  
**Tình trạng kiểm toán:** Kiểm tra tĩnh và phân tích mã nguồn 100% tệp tin Views, Layout, CSS và Script thực tế (Đã xác minh và đối chiếu trực tiếp từng dòng mã nguồn).

---

## 1. Executive Summary

### 1.1. Đánh giá tổng quan khả năng Responsive
Hệ thống Thư viện Khoa Văn học (`project-fol-library`) sở hữu nền tảng giao diện được xây dựng bằng **Vanilla CSS3** kết hợp kỹ thuật bố cục hiện đại (**CSS Grid**, **Flexbox**, **`min()`**, **`clamp()`**). Đa số các trang cốt lõi của người dùng (Trang chủ, Tra cứu sách, Chi tiết sách, Đăng nhập, Hồ sơ cá nhân) và giao diện Quản trị viên (`admin-ui.css`) đã được trang bị cơ chế tự co giãn và Media Queries tương đối tốt:
* **Desktop (1920px, 1440px) & Laptop (1366px, 1280px):** Hoạt động ổn định nhờ cơ chế khóa độ rộng nội dung chính (`.page { max-width: 1236px; margin: 0 auto; }`, `.onboarding-container { max-width: 1180px; }`).
* **Tablet (768px, 820px):** Bố cục 2 cột chính chuyển dần sang 1 cột ở ngưỡng `900px` (Public) và `1000px` (Librarian/Admin). Sidebar chuyển thành thanh trượt ngang (`overflow-x: auto`), hạn chế tối đa việc chiếm dụng không gian dọc.
* **Mobile (390px, 375px, 360px):** Menu điều hướng header đã có nút Hamburger (`.mobile-nav-toggle`) kích hoạt popup menu dạng dọc (`.navigation.is-open`) rất trực quan; một số bảng dữ liệu (như bảng sách thủ thư, nhật ký hệ thống) đã được áp dụng kỹ thuật **Card View Transformation** (chuyển hàng thành card dạng danh sách thuộc tính bằng pseudo-elements `::before`).

### 1.2. Những vấn đề nghiêm trọng nhất được phát hiện
Tuy nhiên, qua rà soát toàn bộ source code, tồn tại **4 vấn đề nghiêm trọng** ảnh hưởng trực tiếp đến trải nghiệm thực tế trên thiết bị di động:
1. **Khóa thanh cuộn bảng tại trang Duyệt thẻ sinh viên (`librarian-students/index.php`):** Khối bọc bảng `.staff-table-wrap` bị gán cứng thuộc tính inline `style="... overflow: hidden;"`, ghi đè lên quy tắc responsive `overflow-x: auto`, trong khi bảng có `min-width: 860px`. Hậu quả: Cột nút bấm "Thao tác" (Duyệt/Từ chối) bị cắt đứt hoàn toàn trên mọi màn hình < 860px (Tablet & Mobile).
2. **Hardcoded Inline Grid tại trang Góp ý & Đề xuất (`feedback/index.php`):** Cột form và cột hướng dẫn được bố trí bằng inline style `display: grid; grid-template-columns: 1.3fr 1fr;` và hàng họ tên/email `grid-template-columns: 1fr 1fr;` không có Media Query. Khi mở trên màn hình < 768px (đặc biệt là 375px/390px), hai cột bị bóp méo nghẹt thở (< 160px mỗi cột), form bị vỡ layout nặng nề.
3. **Hardcoded Inline Grid tại trang Giới thiệu (`about/index.php`):** Khối "Sứ Mệnh Học Thuật" và "Tầm Nhìn & Hiện Đại Hóa" sử dụng inline `style="display: grid; grid-template-columns: 1fr 1fr; gap: 32px;"` không có class và không có Media Query, khiến 2 khối văn bản dài bị ép đôi trên điện thoại.
4. **Phân mảnh Breakpoint (Breakpoint Inconsistency):** Toàn bộ hệ thống đang sử dụng tới **11 mốc breakpoint độc lập** khác nhau (`1150px`, `1000px`, `900px`, `860px`, `800px`, `760px`, `700px`, `640px`, `600px`, `480px`, `360px`), thiếu một hệ thống token breakpoint đồng nhất.

### 1.3. Mức độ sẵn sàng triển khai (Readiness Score): **78 / 100**
Dự án đã có cấu trúc CSS phân tầng theo tính năng rõ ràng, không dùng các framework nặng nề (như Bootstrap cồng kềnh), các bảng điều khiển đã có khung Flex/Grid tốt. Việc tinh chỉnh responsive hoàn toàn có thể thực hiện nhanh chóng, không gây rủi ro phá vỡ nghiệp vụ backend hay phong cách thiết kế hiện tại.

---

## 2. Project Architecture

### 2.1. Cấu trúc thư mục liên quan đến Giao diện
```text
project-fol-library/
├── public/
│   └── assets/
│       ├── css/                       # Toàn bộ Style Sheets (18 tệp CSS)
│       │   ├── base.css               # Reset CSS, biến font, màu sắc nền tảng
│       │   ├── home.css               # Header chuẩn, hero, khung tìm kiếm, card sách
│       │   ├── 70years.css            # Bộ nhận diện kỷ niệm 70 năm, menu mobile popup
│       │   ├── footer.css             # Footer toàn hệ thống, đồng bộ màu header, buttons
│       │   ├── books.css              # Danh mục sách, bộ lọc sidebar 19:81, phân trang
│       │   ├── book-detail.css        # Chi tiết sách, bản đồ vị trí kệ sách
│       │   ├── reading-room.css       # Đặt chỗ phòng đọc, bảng ma trận ca đọc
│       │   ├── profile.css            # Hồ sơ người dùng, danh sách mượn, phòng đọc
│       │   ├── auth.css               # Đăng nhập, đăng ký, quên mật khẩu
│       │   ├── librarian.css          # Bảng điều khiển cán bộ thư viện, layout sidebar
│       │   ├── librarian-rooms.css    # Quản lý phòng đọc, điểm danh
│       │   ├── counter.css            # Quầy mượn trả tại chỗ, datepicker
│       │   ├── reports.css            # Báo cáo thống kê, xuất báo cáo
│       │   ├── admin-ui.css           # Bảng điều khiển quản trị viên, card view tables
│       │   ├── admin-users.css        # Quản lý tài khoản người dùng
│       │   ├── admin-audit.css        # Nhật ký kiểm toán hệ thống
│       │   ├── admin-settings.css     # Cấu hình tham số hệ thống
│       │   └── style.css              # CSS cũ của trang collections (legacy)
│       ├── js/                        # 17 tệp JavaScript tương tác DOM, AJAX
│       └── images/                    # Logo, biểu trưng 70 năm, ảnh bìa mặc định
└── resources/
    └── views/                         # 22 trang Views + 1 partial footer
        ├── partials/
        │   └── footer.php             # Chân trang dùng chung (đã require ở 21 trang)
        ├── home/                      # Trang chủ
        ├── books/ & book-detail/      # Tra cứu và chi tiết sách
        ├── reading-room/              # Đặt chỗ phòng tự học
        ├── profile/                   # Trang cá nhân sinh viên
        ├── about/, contact/, rules/   # Các trang thông tin trường/khoa
        ├── feedback/                  # Góp ý & đề xuất sách
        ├── login/, register/          # Xác thực
        ├── onboarding/                # Hoàn thiện hồ sơ sinh viên mới
        ├── collections/               # Bộ sưu tập (trang prototype cũ)
        ├── librarian*/                # 6 trang nghiệp vụ cán bộ thư viện
        └── admin*/                    # 3 trang quản trị hệ thống
```

### 2.2. Kiến trúc & Công nghệ giao diện
* **Kiến trúc Server-Side:** PHP 8.2 MVC thuần. Controller nạp View trực tiếp qua buffer rendering.
* **CSS Framework:** Không sử dụng thư viện bên ngoài (No Bootstrap, No Tailwind CSS, No Bulma). 100% CSS được viết thuần bằng kiến trúc Semantic CSS.
* **Cơ chế tái sử dụng UI:**
  * **Chân trang (Footer):** Sử dụng `<?php require __DIR__ . '/../partials/footer.php'; ?>` đồng bộ trên 21/22 trang.
  * **Đầu trang (Header):** Chưa có tệp `header.php` dùng chung trong thư mục `partials/`. Mỗi tệp `index.php` tự khai báo khối `<header class="header">...</header>`. Tuy nhiên, cấu trúc markup header đã được chuẩn hóa đồng nhất giữa các trang.
  * **Sidebar Quản trị / Thủ thư:** Sử dụng `.staff-sidebar` chung, đồng bộ chuyển đổi bố cục khi qua breakpoint 1000px.

---

## 3. Global Responsive Audit

### 3.1. Thẻ Viewport Meta Tag
* **Hiện trạng:** Đã kiểm tra toàn bộ 22 trang view chính trong dự án. **100% các trang đều có thẻ:**
  ```html
  <meta name="viewport" content="width=device-width, initial-scale=1">
  ```
* **Đánh giá:** Đạt chuẩn. Đảm bảo trình duyệt di động hiển thị đúng tỷ lệ điểm ảnh vật lý (CSS pixels), không bị hiện tượng tự động thu nhỏ (shrink-to-fit desktop scaling).

### 3.2. Cấu trúc và Kiến trúc CSS
* **Ưu điểm:** Thiết kế sử dụng màu sắc đồng nhất (xanh navy `#24445c`, vàng kim `#d8b76a`/`#efd097`, kem `#fffdf6`), font chữ chuẩn học thuật (`Literata` serif và hệ thống không chân).
* **Nhược điểm:** Thiếu tệp `variables.css` hoặc bộ `:root` tập trung cho responsive (container padding, breakpoint values). Một số trang còn lạm dụng inline style trực tiếp vào thẻ HTML thay vì định nghĩa class trong CSS.

### 3.3. Phân tích tính nhất quán của Breakpoints (Media Queries)
Dự án hiện đang tồn tại sự không đồng nhất giữa các mảng giao diện:

| Mốc Breakpoint | Các tệp CSS đang sử dụng | Mục đích áp dụng | Đánh giá |
| :--- | :--- | :--- | :--- |
| **`1150px`** | `style.css` | Co gọn menu trang collections cũ | Rời rạc, chỉ có ở trang cũ |
| **`1000px`** | `librarian.css` | Chuyển layout thủ thư từ 2 cột sang 1 cột dọc | Chuẩn cho khu vực Cán bộ |
| **`900px`** | `70years.css`, `home.css`, `books.css`, `footer.css` | Ẩn menu ngang, bật nút Hamburger menu; chuyển catalog từ 19:81 sang 1 cột | Chuẩn cho giao diện Người dùng |
| **`860px`** | `book-detail.css` | Chuyển layout chi tiết sách (bìa trái + thông tin phải) sang 1 cột | Lệch 40px so với mốc 900px |
| **`800px`** | `auth.css`, `profile.css` | Thu hẹp form đăng nhập; chuyển layout cá nhân sang 1 cột | Lệch so với mốc 768px (Tablet) |
| **`760px`** | `admin-ui.css` | Biến đổi bảng Admin (Audit, Users) thành Card View | Rất tốt, nhưng nên gộp về mốc chuẩn |
| **`700px`** | `librarian.css` | Biến đổi bảng đầu sách thủ thư thành Card View | Lệch so với mốc 760px |
| **`640px`** | `books.css`, `footer.css`, `profile.css`, `onboarding` | Thu nhỏ card sách; chuyển form hồ sơ về 1 cột | Mốc Small Tablet / Phablet |
| **`600px`** | `librarian.css`, `counter.css`, `reports.css`, `admin-ui.css`, `reading-room.css` | Chuyển bộ lọc 2 cột về 1 cột; thu nhỏ tiêu đề | Dùng nhiều trong Admin/Staff |
| **`480px`** | `home.css`, `auth.css`, `book-detail.css`, `profile.css` | Tinh chỉnh padding màn hình điện thoại phổ thông | Chuẩn Mobile Landscape/Portrait |
| **`360px`** | `home.css` | Chuyển lưới sách nổi bật từ 2 cột về 1 cột cho màn hình siêu nhỏ | Chuẩn Small Mobile |

### 3.4. Layout & Components dùng chung
1. **Header & Navigation:**
   * Trên Desktop (> 900px): Hiển thị đầy đủ menu ngang với menu thả xuống "Dịch vụ" tương tác CSS hover/focus-within.
   * Trên Mobile (<= 900px): Menu ngang ẩn, nút Hamburger hiển thị. Khi click, menu bật ra dưới dạng danh sách trượt dọc (`position: absolute; right: 16px; width: min(360px, calc(100vw - 32px)); z-index: 1200;`). Thao tác mượt mà, không làm vỡ header.
2. **Footer:**
   * Sử dụng Flexbox tự co giãn (`flex-wrap: wrap`). Dưới 640px, bố cục chuyển sang xếp dọc, logo thu nhỏ 58px. Rất ổn định.
3. **Staff Sidebar Navigation:**
   * Dưới 1000px, `.staff-sidebar` chuyển thành một dải băng cuộn ngang (`overflow-x: auto; white-space: nowrap;`). Thao tác bằng ngón tay vuốt ngang trên tablet và điện thoại thuận tiện.

---

## 4. Page-by-page Audit

Bảng kiểm toán chi tiết từng trang trên các kích thước:
* **Desktop:** 1920px (Ultra-wide), 1440px (Standard Desktop)
* **Laptop:** 1366px, 1280px
* **Tablet:** 768px (iPad Portrait), 820px (iPad Air)
* **Mobile:** 390px (iPhone 13/14/15), 375px (iPhone SE), 360px (Android Compact)

| Phân hệ / Trang | Đường dẫn tệp (File Path) | Desktop (1920 / 1440px) | Tablet (768 / 820px) | Mobile (360 / 375 / 390px) | Tình trạng & Vấn đề phát hiện |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Trang chủ (Home)** | `resources/views/home/index.php` | Tốt (Khóa 1236px căn giữa) | Tốt (Bỏ ảnh kệ sách, lưới 2 cột) | Khá (360px về 1 cột, 375-390px 2 cột sách hẹp) | Không có overflow ngang. Header và footer co giãn tốt. |
| **Tra cứu sách (Books)** | `resources/views/books/index.php` | Rất tốt (Bố cục 19:81 mở phẳng) | Tốt (Bộ lọc chuyển lên trên, dạng grid) | Tốt (Card sách thu nhỏ ảnh bìa 68x96px) | Thanh tìm kiếm co giãn tốt, phân trang wrap tự nhiên. |
| **Chi tiết sách (Book Detail)** | `resources/views/book-detail/index.php` | Rất tốt (Bìa 220px + Nội dung) | Tốt (Bìa thu về 180px, 1 cột) | Tốt (Nút mượn/đọc xếp dọc, sơ đồ kệ 2 cột) | Hoàn toàn tương thích mọi thiết bị. |
| **Phòng đọc & Chỗ ngồi** | `resources/views/reading-room/index.php` | Rất tốt (Bảng ma trận 7 ca rõ ràng) | Khá (Bảng có `overflow-x: auto`) | Trung bình (Cuộn ngang 8 cột khá dài trên màn hình nhỏ) | Bảng có thanh cuộn ngang an toàn (`min-width: 760px`), modal đặt chỗ `min(460px, 100% - 32px)`. |
| **Đăng nhập (Login)** | `resources/views/login/index.php` | Tốt (Card căn giữa) | Tốt (Form co gọn 560px) | Tốt (Nút Google SSO full width, padding 20px) | Tương thích hoàn toàn. |
| **Đăng ký (Register)** | `resources/views/register/index.php` | Tốt | Tốt | Tốt (Các ô input stack dọc 100%) | Không có lỗi bố cục. |
| **Onboarding (Hoàn tất thẻ SV)** | `resources/views/onboarding/index.php` | Rất tốt (Card 1180px) | Tốt (Form 2 cột) | Khá (Form 1 cột ở <=640px; padding 36px hơi rộng trên mobile) | Đã đồng bộ header chuẩn. Thao tác upload ảnh thẻ co giãn tốt. |
| **Trang cá nhân (Profile)** | `resources/views/profile/index.php` | Rất tốt (Sidebar tab + Bảng) | Tốt (Menu tab cuộn ngang) | Tốt (Bảng mượn sách có `overflow-x: auto`, card phòng đọc 1 cột) | Layout chuyển đổi linh hoạt. |
| **Giới thiệu (About)** | `resources/views/about/index.php` | Rất tốt | **Kém (Vỡ bố cục 2 khối Sứ mệnh)** | **Kém (Cột sứ mệnh bị ép đôi; nút CTA tràn ngang)** | **ISS-04, ISS-05:** Hardcoded inline `grid-template-columns: 1fr 1fr;` không wrap. Nút CTA `inline-flex` tràn ngang. |
| **Nội quy thư viện (Rules)** | `resources/views/rules/index.php` | Rất tốt | Tốt (Khối điều khoản 1 cột) | Khá (Nút CTA ở cuối trang có thể tràn nếu màn hình <360px) | **ISS-05:** Cần thêm `flex-wrap: wrap` cho khối nút hỗ trợ cuối trang. |
| **Góp ý & Đề xuất (Feedback)** | `resources/views/feedback/index.php` | Rất tốt (Cột form + Cột hướng dẫn) | **Kém (Hai cột bị ép sát nhau)** | **Nguy cấp (Form bị bóp méo, 2 cột họ tên/email bị ép)** | **ISS-02, ISS-03:** Hardcoded inline `grid-template-columns: 1.3fr 1fr;` và `1fr 1fr` không có Media Query. |
| **Liên hệ (Contact)** | `resources/views/contact/index.php` | Rất tốt (Lưới thẻ liên hệ auto-fit) | Tốt (2 cột thẻ) | Khá (Nút gửi email/góp ý ở cuối trang bị tràn ngang) | **ISS-05:** Cần flex-wrap cho nhóm nút cuối trang. |
| **Bộ sưu tập (Collections - Legacy)** | `resources/views/collections/index.php` | Khá (Giao diện cũ theo style.css) | Trung bình (Header cũ không khớp hệ thống 70 năm) | Kém (Thiếu menu mobile hiện đại, top-bar vỡ cờ) | **ISS-06:** Trang prototype cũ chưa nâng cấp lên hệ thống nhận diện mới. |
| **Thủ thư - Tổng quan** | `resources/views/librarian/index.php` | Rất tốt (Sidebar dọc + 4 thẻ thống kê) | Khá (Sidebar cuộn ngang, 4 thẻ hơi chật) | Tốt (Thẻ thống kê xếp 1 cột ở <=600px) | Hoạt động trơn tru. |
| **Thủ thư - Duyệt thẻ SV** | `resources/views/librarian-students/index.php` | Rất tốt | **Nguy cấp (Bảng bị cắt cụt mất nút Duyệt/Từ chối)** | **Nguy cấp (Không thể cuộn ngang để bấm nút duyệt thẻ)** | **ISS-01:** Khối bọc bảng có inline `overflow: hidden;` chặn mất thanh cuộn ngang của bảng 860px. |
| **Thủ thư - Quản lý sách** | `resources/views/librarian-books/index.php` | Rất tốt | Tốt (Table rộng có cuộn ngang) | Rất tốt (Bảng tự chuyển Card View ở <=700px) | Modal xem bản sách và sửa sách co giãn an toàn. |
| **Thủ thư - Quầy Mượn/Trả** | `resources/views/librarian-counter/index.php` | Rất tốt (Form 2 cột + Bảng phiếu) | Tốt | Khá (Form chuyển 1 cột ở <=600px; bảng phiếu cuộn ngang) | Datepicker lịch popup co giãn theo `min(270px, 100vw - 48px)`. |
| **Thủ thư - Quản lý Phòng đọc** | `resources/views/librarian-rooms/index.php` | Rất tốt | Tốt | Khá (Bộ lọc 1 cột; bảng điểm danh cuộn ngang an toàn) | Dropdown và lịch popup hoạt động tốt. |
| **Thủ thư - Báo cáo** | `resources/views/librarian-reports/index.php` | Rất tốt | Tốt | Khá (Bảng 3 cột gọn, bộ lọc 1 cột) | Tương thích tốt. |
| **Admin - Người dùng** | `resources/views/admin-users/index.php` | Rất tốt (Bảng 7 cột tỷ lệ %) | Tốt (Bảng cuộn ngang ở 768-820px) | Rất tốt (Bảng tự chuyển Card View ở <=760px) | Dialog sửa tài khoản có `width: min(460px, 100% - 32px)`. |
| **Admin - Nhật ký (Audit)** | `resources/views/admin-audit/index.php` | Rất tốt (Bảng 5 cột tỷ lệ %) | Tốt (Bảng cuộn ngang) | Rất tốt (Bảng tự chuyển Card View ở <=760px) | Tương thích xuất sắc. |
| **Admin - Cấu hình (Settings)** | `resources/views/admin-settings/index.php` | Rất tốt (Form thông số 2 cột) | Tốt | Tốt (Form tự chuyển 1 cột ở <=600px) | Tương thích tốt. |

---

## 5. Issue List (Bảng thống kê toàn bộ vấn đề)

| ID | File liên quan | Thành phần (Component) | Vấn đề cụ thể & Nguyên nhân trong Code | Mức độ nghiêm trọng | Thiết bị ảnh hưởng | Giải pháp đề xuất |
| :---: | :--- | :--- | :--- | :---: | :---: | :--- |
| **ISS-01** | `resources/views/librarian-students/index.php` (Dòng 472) | Bảng duyệt thẻ sinh viên (`.student-table`) | Thẻ bao bọc khai báo inline `style="... overflow: hidden;"` đè lên `.staff-table-wrap { overflow-x: auto; }`. Trong khi bảng con có `min-width: 860px`, làm mất hoàn toàn thanh cuộn ngang; cột Thao tác (Duyệt/Từ chối) bị cắt biến mất. | **High** | Tablet (768px, 820px) & Mobile (360-390px) | Đổi inline style thành `overflow-x: auto; -webkit-overflow-scrolling: touch;` hoặc chuyển bảng sang cơ chế Card View như trang quản lý sách. |
| **ISS-02** | `resources/views/feedback/index.php` (Dòng 179) | Bố cục trang Góp ý (Form + Hướng dẫn) | Sử dụng inline `style="display: grid; grid-template-columns: 1.3fr 1fr; gap: 32px;"` trực tiếp trên thẻ `<div>` mà không dùng class CSS. Do đó không thể áp dụng Media Query, khiến 2 cột bị ép sát nhau trên màn hình nhỏ. | **High** | Tablet Portrait (768px) & Mobile (360-390px) | Chuyển inline style thành class `.feedback-layout`, bổ sung Media Query `@media (max-width: 800px) { grid-template-columns: 1fr; }`. |
| **ISS-03** | `resources/views/feedback/index.php` (Dòng 208) | Trường Họ tên & Email trong Form Góp ý | Sử dụng inline `style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;"`. Trên màn hình 360px - 390px, 2 ô nhập liệu bị nén còn dưới 150px mỗi ô, nhãn chữ bị rớt dòng và khó bấm. | **Medium** | Mobile (360px, 375px, 390px) | Chuyển thành class `.feedback-form-row`, bổ sung `@media (max-width: 540px) { grid-template-columns: 1fr; }`. |
| **ISS-04** | `resources/views/about/index.php` (Dòng 153) | Khối Sứ mệnh & Tầm nhìn | Sử dụng inline `style="display: grid; grid-template-columns: 1fr 1fr; gap: 32px;"` không có Media Query. Khi xem trên điện thoại, hai khối bài viết dài bị chia đôi màn hình, chữ bị kéo dài lê thê và khó đọc. | **High** | Tablet Portrait (768px) & Mobile (360-390px) | Chuyển thành class `.about-mission-grid`, bổ sung `@media (max-width: 768px) { grid-template-columns: 1fr; }`. |
| **ISS-05** | `contact/index.php` (Dòng 159), `about/index.php` (Dòng 193), `rules/index.php` (Dòng 172) | Nhóm nút bấm kêu gọi hành động (CTA Action Buttons) | Thẻ chứa nút sử dụng `display: inline-flex; gap: 14px;` nhưng thiếu `flex-wrap: wrap;`. Trên điện thoại chiều ngang hẹp (360px, 375px), 2 nút dài đặt cạnh nhau bị tràn lề ngang (horizontal overflow). | **Medium** | Mobile (360px, 375px, 390px) | Thêm `flex-wrap: wrap;` và đặt `@media (max-width: 480px) { flex-direction: column; width: 100%; }` cho nút bấm full width. |
| **ISS-06** | `resources/views/collections/index.php` (Toàn bộ trang) | Toàn bộ giao diện Bộ sưu tập | Trang sử dụng mã nguồn prototype cũ (`style.css`), header cũ (`.main-header`), top-bar chứa ảnh cờ không responsive, chưa được đồng bộ với chuẩn nhận diện 70 năm của dự án. | **Medium** | Toàn bộ thiết bị (Desktop đến Mobile) | Cần nâng cấp trang sang cấu trúc header/footer của hệ thống 70 năm và dùng chung CSS với trang Catalog. |
| **ISS-07** | Toàn bộ hệ thống CSS (`public/assets/css/*.css`) | Kiến trúc Media Query chung | Tồn tại 11 giá trị breakpoint phân mảnh rải rác (`1150`, `1000`, `900`, `860`, `800`, `760`, `700`, `640`, `600`, `480`, `360px`). Một số component bị giật bố cục khi người dùng resize giữa các khoảng lệch nhau chỉ 40-60px. | **Medium** | Quá trình chuyển đổi giữa các thiết bị | Chuẩn hóa hệ thống về 4 mốc chuẩn: `1024px` (Desktop/Tablet Landscape), `768px` (Tablet Portrait), `640px` (Phablet), `480px` (Mobile). |
| **ISS-08** | `resources/views/reading-room/index.php` | Bảng ma trận ca đọc phòng tự học (`.room-table`) | Bảng có 8 cột với `min-width: 760px` nằm trong container cuộn ngang. Mặc dù không làm vỡ trang, việc phải vuốt ngang một bảng 8 cột để tìm ca trống trên màn hình 375px gây khó khăn cho sinh viên. | **Low / Medium** | Mobile (360px, 375px, 390px) | Giữ nguyên cuộn ngang trên tablet, nhưng trên mobile có thể bổ sung tùy chọn xem theo từng ngày (Day-tab selector: Thứ 2, Thứ 3,...) để chỉ hiển thị ca của ngày được chọn. |
| **ISS-09** | 13 tệp view của hệ thống người dùng | Mã nguồn khối Header (`<header class="header">`) | Header điều hướng được copy paste thủ công giống hệt nhau trên 13 tệp view khác nhau thay vì dùng `partials/header.php`. Nếu sau này có thay đổi về menu, việc bảo trì rất dễ bị sót trang. | **Medium** (Kiến trúc) | Mọi kích thước màn hình | Trích xuất khối header thành `resources/views/partials/header.php` tương tự như `footer.php`. |
| **ISS-10** | `public/assets/css/70years.css`, `home.css` | Thanh Header trên màn hình siêu rộng (1920px, 1440px) | `.header` dùng `display: flex; justify-content: space-between;` toàn màn hình 100% không có `max-width`. Trên màn hình 1920px, Logo bị đẩy sát góc trái còn nút Đăng nhập dạt ra tận cùng góc phải (khoảng cách trống > 1400px). | **Low** | Ultra-wide Desktop (1920px, 1440px) | Bọc nội dung header trong một container có `max-width: 1236px; margin: 0 auto; width: 100%;` đồng bộ với khối `.page`. |
| **ISS-11** | `public/assets/css/home.css` (Dòng 659, 756) | Lưới sách nổi bật (`.books-grid`) | Ngưỡng 2 cột áp dụng từ `900px` xuống tận `361px`. Ở các máy phổ biến như iPhone 12/13/14 (390px) và iPhone SE (375px), mỗi cột chỉ còn rộng ~160px, làm tên sách học thuật dài bị xuống dòng 3-4 dòng hoặc ép sát mép. | **Low / Medium** | Mobile (375px, 390px) | Nâng mốc chuyển sang 1 cột từ `<=360px` lên thành `<=420px` để các dòng máy iPhone thông dụng có giao diện card sách thoáng đãng hơn. |
| **ISS-12** | `resources/views/onboarding/index.php` (Dòng 115, 157) | Khung nội dung hồ sơ Onboarding | `.onboarding-header` và `.onboarding-body` có padding cố định `36px`. Trên màn hình 360px, padding hai bên chiếm mất 72px (20% chiều rộng màn hình), khiến form bị bóp hẹp không cần thiết. | **Low** | Mobile (360px, 375px, 390px) | Bổ sung `@media (max-width: 600px) { .onboarding-header, .onboarding-body { padding: 20px 16px; } }`. |

---

## 6. Recommended Implementation Strategy

### 6.1. Những thành phần bắt buộc xử lý trước (Prioritization)
* **Ưu tiên 1 (Ngay lập tức):** Sửa lỗi tràn/mất nút bấm ở **ISS-01** (`librarian-students`) để đảm bảo cán bộ thư viện có thể duyệt thẻ sinh viên trên iPad hoặc điện thoại.
* **Ưu tiên 2:** Chuyển đổi các khối inline style dạng grid ở **ISS-02**, **ISS-03**, **ISS-04** (`feedback` và `about`) thành các class CSS chuẩn và gắn Media Queries để không còn tình trạng ép cột trên mobile.
* **Ưu tiên 3:** Bổ sung `flex-wrap: wrap` cho các khối nút hành động ở **ISS-05** (`contact`, `about`, `rules`).

### 6.2. Bộ Breakpoint tiêu chuẩn đề xuất tái sử dụng
Để không làm phát sinh thêm code thừa và tạo sự đồng bộ giữa phân hệ Sinh viên và Cán bộ, đề xuất tái sử dụng **4 mốc Breakpoint chuẩn** sau:

```css
/* 1. Màn hình Tablet lớn & Laptop nhỏ (Chuyển sidebar dọc sang thanh ngang hoặc co gọn layout) */
@media (max-width: 1024px) { ... }

/* 2. Màn hình Tablet đứng (iPad Portrait 768px, Chuyển menu sang Hamburger, lưới 2 cột lớn sang 1 cột) */
@media (max-width: 768px) { ... }

/* 3. Màn hình Phablet & Di động ngang (Chuyển bảng dữ liệu sang Card View, form 2 cột sang 1 cột) */
@media (max-width: 640px) { ... }

/* 4. Màn hình Di động đứng (iPhone SE 375px, iPhone 390px, Android 360px: Full width nút bấm, padding 16px) */
@media (max-width: 480px) { ... }
```

### 6.3. Giải pháp chuyển đổi bố cục trên Mobile (Mobile UI Transformations)
* **Với bảng biểu (Data Tables):** Tiếp tục nhân rộng mô hình **Card View Transformation** (đã áp dụng rất thành công ở trang Quản lý sách `librarian.css` và Nhật ký `admin-ui.css`) sang trang Duyệt sinh viên và Lịch sử mượn trả ở Profile. Khi màn hình < 768px, thẻ `<thead>` được ẩn bằng visually-hidden, các thẻ `<tr>` biến thành các thẻ card nổi có viền kem `#e9dfbf`, mỗi ô `<td>` hiển thị tiêu đề thuộc tính qua `::before { content: attr(data-label); }`.
* **Với thanh tìm kiếm & bộ lọc:** Luôn đảm bảo ô `<input>` có `min-width: 0; flex: 1;` và nút submit co giãn theo nội dung, trên mobile tự ngắt dòng xếp dọc nếu chiều rộng < 480px.

### 6.4. Bảo toàn tính nguyên vẹn cho Desktop (Zero-Regression Rule)
* Mọi Media Query mới đều viết theo hướng **Desktop-First** với cú pháp `@media (max-width: ...)` để chỉ ghi đè thuộc tính khi màn hình co nhỏ lại.
* Tuyệt đối không thay đổi selector hay giá trị mặc định ở phạm vi toàn cục ngoài Media Query, đảm bảo giao diện Desktop hiện tại (1920px, 1440px, 1280px) được giữ nguyên 100% không đổi một pixel nào.

---

## 7. Implementation Roadmap

Kế hoạch triển khai được chia làm 3 giai đoạn tinh gọn:

```text
┌────────────────────────────────────────────────────────────────────────┐
│ GIAI ĐOẠN 1: Vá lỗi chặn hiển thị & vỡ khung nghiêm trọng (P0 - High)   │
│ Thời lượng ước tính: 1 - 2 giờ                                         │
│ • Sửa lỗi overflow: hidden tại librarian-students/index.php            │
│ • Thay thế inline grid tại feedback/index.php và about/index.php       │
│ • Khắc phục tràn nút CTA tại contact/index.php và rules/index.php       │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│ GIAI ĐOẠN 2: Tối ưu hóa hiển thị trên Tablet & Mobile (P1 - Medium)     │
│ Thời lượng ước tính: 2 - 3 giờ                                         │
│ • Đồng bộ độ giãn cách padding của onboarding trên màn hình nhỏ        │
│ • Tối ưu lưới sách nổi bật (books-grid) ở mốc 375px - 390px             │
│ • Khóa max-width cho khung header trên màn hình lớn 1920px             │
│ • Cải tiến hiển thị bảng đặt phòng đọc trên điện thoại                 │
└───────────────────────────────────┬────────────────────────────────────┘
                                    │
                                    ▼
┌────────────────────────────────────────────────────────────────────────┐
│ GIAI ĐOẠN 3: Tái cấu trúc & Đồng bộ kiến trúc tổng thể (P2 - Cleanup)   │
│ Thời lượng ước tính: 2 giờ                                             │
│ • Trích xuất header dùng chung vào resources/views/partials/header.php │
│ • Hiện đại hóa trang legacy collections/index.php                      │
│ • Chuẩn hóa lại các mốc media query rời rạc trong CSS                  │
└────────────────────────────────────────────────────────────────────────┘
```

---

## 8. Files to Modify (Danh sách tệp tin dự kiến can thiệp)

Dưới đây là danh sách chính xác các tệp tin cần can thiệp ở pha Implementation kế tiếp kèm lý do kỹ thuật chi tiết:

1. **`project-fol-library/resources/views/librarian-students/index.php`**
   * *Lý do:* Bỏ thuộc tính inline `overflow: hidden;` tại dòng 472 để khôi phục thanh cuộn ngang `overflow-x: auto;` bảo vệ các nút hành động duyệt thẻ sinh viên.
2. **`project-fol-library/resources/views/feedback/index.php`**
   * *Lý do:* Thay thế 2 khối inline `style="display: grid; ..."` ở dòng 179 và 208 bằng class CSS chuẩn có Media Query xếp 1 cột trên mobile.
3. **`project-fol-library/resources/views/about/index.php`**
   * *Lý do:* Thay thế inline grid 2 cột ở dòng 153 bằng class CSS để tự xếp dọc trên màn hình tablet/mobile; thêm `flex-wrap: wrap` cho khối nút CTA ở dòng 193.
4. **`project-fol-library/resources/views/contact/index.php`**
   * *Lý do:* Thêm `flex-wrap: wrap` cho khối nút CTA gửi email / góp ý ở dòng 159 để chống tràn lề ngang trên điện thoại 360-390px.
5. **`project-fol-library/resources/views/rules/index.php`**
   * *Lý do:* Thêm `flex-wrap: wrap` cho khối nút CTA hỗ trợ ở dòng 172.
6. **`project-fol-library/public/assets/css/home.css`**
   * *Lý do:* Thêm quy tắc `@media (max-width: 420px)` cho `.books-grid` chuyển về 1 cột giúp card sách thoáng trên iPhone 375px/390px; thêm class hỗ trợ các trang thông tin.
7. **`project-fol-library/public/assets/css/70years.css`**
   * *Lý do:* Thêm container giới hạn `max-width: 1236px` cho `.header` trên màn hình siêu rộng 1920px.
8. **`project-fol-library/resources/views/onboarding/index.php`**
   * *Lý do:* Bổ sung Media Query thu nhỏ padding của `.onboarding-header` và `.onboarding-body` xuống `20px 16px` ở màn hình điện thoại.
9. **`project-fol-library/resources/views/partials/header.php` (Tạo mới ở Giai đoạn 3)**
   * *Lý do:* Trích xuất header dùng chung để 13 trang view gọi require tái sử dụng như `partials/footer.php`.
10. **`project-fol-library/resources/views/collections/index.php` (Cập nhật ở Giai đoạn 3)**
    * *Lý do:* Nâng cấp trang Bộ sưu tập cũ sang hệ thống nhận diện mới 70 năm.

---
*Báo cáo được thực hiện dựa trên việc đối chiếu chính xác từng dòng mã nguồn thực tế của dự án. Mọi khuyến nghị đều tuân thủ nguyên tắc giữ nguyên vẹn thiết kế, màu sắc, typography và tính ổn định nghiệp vụ của hệ thống.*
