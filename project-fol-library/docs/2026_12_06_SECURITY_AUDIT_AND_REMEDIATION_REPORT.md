# BÁO CÁO KIỂM TOÁN & KHẮC PHỤC BẢO MẬT — FoL DIGITAL LIBRARY

**Ngày thực hiện:** 06/12/2026  
**Phạm vi:** `project-fol-library/` (FoL Digital Library — Khoa Văn học)  
**Nhánh Git:** `fix/security-remediation`  

---

## 1. Tóm tắt tổng quan (Executive Summary)

Đợt kiểm toán bảo mật chuyên sâu (Security Audit & Remediation) trên toàn bộ mã nguồn `project-fol-library/` đã rà soát và xử lý **10 phát hiện bảo mật** (`FOL-01` đến `FOL-10`), gồm **0 Critical**, **2 High**, **5 Medium** và **3 Low**:

- **Đã sửa và kiểm thử đạt (`FIXED`):** **9/10** mục (`FOL-01` → `FOL-07`, `FOL-09`, `FOL-10`).
- **Đã sửa mã nguồn & pass Unit Test, chưa thể kiểm thử callback Google thực tế (`NOT VERIFIED`):** **1/10** mục (`FOL-08`).
- **Thư viện phụ thuộc mới:** Không thêm Composer package bên ngoài (`0` dependencies mới).

---

## 2. Bảng tổng hợp các lỗ hổng & Kết quả khắc phục

| Mã lỗi | Mức độ | Tệp tin đã sửa | Nội dung khắc phục | Kiểm thử đã chạy | Trạng thái |
|---|---|---|---|---|---|
| **FOL-01** | **HIGH** | `public/index.php`, `resources/views/librarian-students/index.php`, `resources/views/onboarding/index.php` *(xóa `public/uploads/`)* | Loại bỏ phục vụ tĩnh không xác thực tại `public/uploads/` và route `/{mssv}.jpg`; chuyển phục vụ ảnh thẻ sinh viên qua endpoint bảo vệ `/student-card?file=` và `/uploads/` yêu cầu `Session::isAuthenticated()`, kiểm tra quyền sở hữu hoặc quyền `loan.confirm`, chống path traversal, giới hạn MIME ảnh, đặt `Cache-Control: private, no-store`. | HTTP live (`T2–T4`, `T9–T11`): Guest bị chặn (`401`/`404`), Path traversal bị chặn (`400`), Sinh viên bị chặn xem thẻ SV khác (`403`), Admin & Thủ thư truy cập hợp lệ (`200` + `private, no-store`), `StudentCardApprovalTest` (`7/7 PASS`). | **FIXED** |
| **FOL-02** | **HIGH** | `app/Controllers/LoanController.php`, `public/assets/js/{book-detail,counter,profile}.js`, `resources/views/{book-detail,librarian-counter,admin-settings,profile}/index.php` | Bổ sung `LoanController::requireCsrf()` xác thực `X-CSRF-TOKEN` / `csrf_token` bằng `Session::validateCsrfToken()` cho toàn bộ 14 endpoint `POST` (giữ nguyên `GET counterData()`); gắn `<meta name="csrf-token">` và header `X-CSRF-TOKEN` ở tất cả lời gọi `fetch()`. | HTTP live (`T12`, `T13`): Tất cả 14 endpoint từ chối thiếu/sai CSRF (`403`); request JSON và form-urlencoded kèm CSRF hợp lệ thành công (`200`). | **FIXED** |
| **FOL-03** | **MEDIUM** | `public/index.php` | Sửa điều kiện kiểm tra CSRF tại `POST /login` để luôn bắt buộc `Session::validateCsrfToken()`, không bỏ qua khi client lược bỏ `csrf_token`. | HTTP live (`T5`, `T6`, `T7`): Đăng nhập thiếu CSRF hoặc sai CSRF đều bị từ chối; đăng nhập kèm CSRF hợp lệ thành công. | **FIXED** |
| **FOL-04** | **MEDIUM** | `app/Core/RateLimiter.php`, `public/index.php`, `.env.example` | Mặc định `RateLimiter::getClientIp()` chỉ dùng `REMOTE_ADDR`, chỉ đọc `X-Forwarded-For` nếu `REMOTE_ADDR` nằm trong `TRUSTED_PROXIES`; bổ sung rate limiting theo `email` trên `POST /login`. | Unit check (`T16`) & `SecurityHardeningTest` (`11/11 PASS`): Header `X-Forwarded-For` giả mạo bị bỏ qua khi chưa cấu hình `TRUSTED_PROXIES`. | **FIXED** |
| **FOL-05** | **MEDIUM** | `app/Controllers/LoanController.php` | Thay thế ép kiểu `(int)` trực tiếp trong `updateAdminSettings()` bằng bảng whitelist kèm giới hạn `[min, max]` phía server cho toàn bộ 13 cấu hình và kiểm tra chéo (`default_loan_days <= max_loan_days`, `min_renewal_days <= max_renewal_days`), trả về HTTP `422` khi sai phạm vi. | HTTP live (`T14`, `T15`): Giá trị âm/vượt ngưỡng trả `422`; Admin cập nhật hợp lệ trả `200`; Sinh viên bị chặn `403`. | **FIXED** |
| **FOL-06** | **MEDIUM** | `config/app.php`, `public/index.php`, `.env.example` | Đặt mặc định `APP_DEBUG=false`, loại bỏ fallback `fol_secret_key_2026`, kiểm tra bắt buộc `APP_KEY` tối thiểu 16 ký tự và tắt `display_errors` khi `APP_ENV=production`. | Config check (`T17`): Khi bỏ biến môi trường, `debug === false` và `app_key === ''`. | **FIXED** |
| **FOL-07** | **MEDIUM** | `public/index.php` | Bổ sung các HTTP Security Headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Content-Security-Policy` tương thích; chỉ bật `Strict-Transport-Security` khi chạy qua HTTPS. | HTTP live (`T1`): Xác minh đầy đủ 4 header trên `GET /` và không gửi HSTS trên HTTP thường. | **FIXED** |
| **FOL-08** | **LOW** | `app/Services/GoogleAuthService.php`, `app/Controllers/AuthController.php` | Sinh và lưu OIDC `nonce` gắn với session trong `googleRedirect()`, tiêu thụ và đối chiếu trong `googleCallback()`; xác minh chữ ký và các claims `iss`, `aud`, `exp`, `nonce`, `sub` của `id_token` qua endpoint chính thức `https://oauth2.googleapis.com/tokeninfo`. | `GoogleAuthServiceTest` (`18/18 PASS`) & `T18` (`createAuthUrl()` kèm `state` và `nonce`). Chưa test luồng callback thực tế với Google trên trình duyệt cục bộ. | **NOT VERIFIED** |
| **FOL-09** | **LOW** | `app/Repositories/ReservationRepository.php`, `resources/views/{profile,reading-room}/index.php`, `app/Controllers/RoomBookingController.php` | Chuyển truy vấn tại `ReservationRepository.php:297` sang PDO Prepared Statement; đồng bộ toàn bộ view và controller sang sử dụng `Session::getCsrfToken()` / `Session::validateCsrfToken()`. | `php -l`, `RoomBookingServiceTest` (`PASS`), HTTP live `T19` (`GET /api/reading-room/bookings` trả `200`). | **FIXED** |
| **FOL-10** | **LOW** | `app/Controllers/AuthController.php` | Sửa lỗi biến `$input['redirect']` -> `$data['redirect']` trong `AuthController::login()`, bổ sung `isSafeInternalRedirect()` chặn Open Redirect (`//evil.com`, `/\...`, scheme/host ngoài, vòng lặp `/login`). | HTTP live (`T7`, `T8`): Đăng nhập từ `/login?redirect=%2Ffeedback` điều hướng về `/feedback`; `redirect=//evil.com` bị chặn. | **FIXED** |

---

## 3. Danh sách tệp tin đã thay đổi

- `.env.example`
- `config/app.php`
- `public/index.php` *(và xóa thư mục tĩnh `public/uploads/`)*
- `app/Core/RateLimiter.php`
- `app/Controllers/AuthController.php`
- `app/Controllers/LoanController.php`
- `app/Controllers/RoomBookingController.php`
- `app/Repositories/ReservationRepository.php`
- `app/Services/GoogleAuthService.php`
- `public/assets/js/book-detail.js`
- `public/assets/js/counter.js`
- `public/assets/js/profile.js`
- `resources/views/admin-settings/index.php`
- `resources/views/book-detail/index.php`
- `resources/views/librarian-counter/index.php`
- `resources/views/librarian-students/index.php`
- `resources/views/onboarding/index.php`
- `resources/views/profile/index.php`
- `resources/views/reading-room/index.php`

---

## 4. Kết quả kiểm thử (Verification Summary)

1. **PHP Syntax Lint (`php -l`):** Đạt **100%** trên tất cả các tệp PHP đã chỉnh sửa.
2. **Kiểm thử HTTP bảo mật trực tiếp (`127.0.0.1:8089`, kịch bản `T1`–`T19`):** Đạt **19/19 PASS**.
3. **Master Test Runner (`php tests/run_all_tests.php`):** **11/14 Test Suites PASS** (`AuthorizationServiceTest`, `BookServiceTest`, `GoogleAuthServiceTest`, `ImageOptimizerServiceTest`, `StudentCardApprovalTest`, `RoomBookingServiceTest`, `ConcurrencyBookingTest`, `SecurityHardeningTest`, `LibraryBusinessLogicTest`, `BookManagementRegressionTest`, `AuthenticationAuthorizationRegressionTest`).
   - *3 suite fail do nguyên nhân môi trường / thay đổi yêu cầu trước đó:*
     - `BookCirculationReservationTest`: 7/23 case lỗi `SQLSTATE[HY000]: 1467 Failed to read auto-increment value from storage engine` trên bảng `yeu_cau_giu_sach` ở MySQL/MariaDB cục bộ (16/23 case khác đều PASS).
     - `ViewsDbIntegrationTest`: 14/15 case PASS; case `view_feedback_renders_successfully` tìm chuỗi `'Gửi ý kiến'` khi chưa đăng nhập nhưng trang `/feedback` đã yêu cầu đăng nhập bắt buộc.
     - `HttpEndToEndTest`: Yêu cầu server chạy tại `localhost:8000`, và case `E2E-21` trước đây kỳ vọng HTTP 200 công khai cho `/uploads/student_cards/...` (hiện đã khóa theo `FOL-01`).

---

## 5. Cấu hình môi trường & Khuyến nghị triển khai Production

- Khi đưa lên môi trường Production, cấu hình bắt buộc trong `.env`:
  ```env
  APP_ENV=production
  APP_DEBUG=false
  APP_KEY=<chuỗi ngẫu nhiên tối thiểu 32 ký tự>
  TRUSTED_PROXIES=<IP reverse proxy nếu có, để trống nếu kết nối trực tiếp>
  ```
- Đảm bảo `DocumentRoot` của Apache/Nginx trỏ đúng vào thư mục `project-fol-library/public/`, bật HTTPS để tự động kích hoạt cờ cookie `Secure` và header `Strict-Transport-Security`, và thực hiện kiểm thử đăng nhập Google OAuth thực tế trên trình duyệt (`FOL-08`).

