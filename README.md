# Clinic Care – Hệ thống quản lý phòng khám và khám trực tuyến

## 1. Giới thiệu

Clinic Care là đồ án mô phỏng quản lý phòng khám đa khoa, hỗ trợ ba vai trò: quản trị viên (Admin), bác sĩ (Doctor) và bệnh nhân (Patient). Hệ thống hỗ trợ đăng ký ca làm việc, đặt và duyệt lịch khám, quản lý bệnh án, kê đơn, báo cáo, thông báo email và khám trực tuyến.

**Phạm vi:** đồ án demo, chỉ sử dụng dữ liệu giả lập; không sử dụng cho điều trị thực tế hoặc lưu hồ sơ bệnh nhân thật.

## 2. Công nghệ và yêu cầu môi trường

| Thành phần | Yêu cầu / mục đích |
|---|---|
| XAMPP | Apache, PHP và MySQL/MariaDB, phpMyAdmin |
| PHP | Từ 8.1; cần PDO MySQL, OpenSSL, cURL, mbstring và JSON; OpenSSL dùng cho mã hóa bệnh án |
| Composer | Quản lý thư viện PHP |
| PHPMailer | 6.10, cài qua Composer; gửi SMTP |
| Google API Client | ^2.18, cài qua Composer; Google OAuth2/OIDC |
| Node.js và npm | Node.js LTS; chạy máy chủ realtime |
| Socket.IO | 4.8.1, cài qua npm; chat và signaling WebRTC |
| mysql2 | 3.14.0, cài qua npm; truy cập database từ Node.js |
| Trình duyệt | Chrome, Edge hoặc Safari có hỗ trợ WebRTC |
| Google Cloud | OAuth Client ID loại Web application |
| Gmail demo | Tài khoản thật và App Password để gửi email qua SMTP |

Tải phần mềm nếu chưa có: [XAMPP](https://www.apachefriends.org/), [Composer](https://getcomposer.org/download/), [Node.js](https://nodejs.org/). Trên Mac Apple Silicon, chọn bản Node.js tương thích ARM64. Không cần cài riêng WebRTC, PHPMailer hay Socket.IO bằng tay; các thư viện được cài theo manifest của dự án.

## 3. Chuẩn bị source

Đặt thư mục trong document root của Apache, ví dụ:

- macOS XAMPP: `/Applications/XAMPP/xamppfiles/htdocs/clinic_telehealth` (một số bản dùng đường dẫn `/Applications/XAMPP/htdocs`).
- Windows XAMPP: `C:\xampp\htdocs\clinic_telehealth`.

Giữ đúng tên thư mục để URL OAuth khớp. Các lệnh bên dưới dùng Terminal macOS; Windows chạy lệnh tương đương trong PowerShell/CMD tại thư mục dự án, sử dụng PHP của XAMPP.

Cấu trúc chính:

```text
clinic_telehealth/
├── admin/                 # Quản trị
├── doctor/                # Nghiệp vụ bác sĩ
├── medical-records/       # Bệnh án
├── prescriptions/         # Đơn thuốc
├── telehealth/            # Phòng khám trực tuyến
├── oauth/                 # Google OAuth2/OIDC
├── notifications/        # Thông báo
├── assets/js/webrtc.js    # WebRTC phía trình duyệt
├── chat-server/           # Node.js, Socket.IO
├── config/                # Cấu hình và kết nối database
├── includes/              # Xác thực, tiện ích, mã hóa
├── scripts/               # Mã hóa dữ liệu, worker email
├── migrations/            # Migration từ V5 (tùy chọn)
├── database.sql           # Database và dữ liệu mẫu
├── composer.json
├── test_suite.php
└── README.md
```

## 4. Cài đặt lần đầu

### Bước 1 – Khởi động XAMPP

Mở XAMPP Manager, bật Apache Web Server và MySQL Database. Kiểm tra <http://localhost/> và <http://localhost/phpmyadmin/>. Nếu Apache sử dụng cổng khác 80, cần đồng bộ URL ứng dụng, origin và Redirect URI trong các bước sau.

### Bước 2 – Kiểm tra PHP, Composer, Node.js

```bash
cd /Applications/XAMPP/xamppfiles/htdocs/clinic_telehealth
export PATH=/Applications/XAMPP/xamppfiles/bin:$PATH
php -v
php --ini
php -m
composer --version
node -v
npm -v
```

Lệnh `export PATH` chỉ chọn PHP CLI cho phiên Terminal; không cần khai báo thông tin bí mật bằng biến môi trường. Cấu hình ứng dụng được đọc từ JSON.

**Kiểm tra OpenSSL (macOS và Windows):**

```bash
php --ri openssl
php -r 'var_dump(extension_loaded("openssl"), function_exists("openssl_encrypt"), function_exists("openssl_decrypt"));'
```

Kết quả mong đợi: cả ba giá trị đều là `bool(true)`. Trên Windows nếu chưa có PHP trong PATH, dùng `C:\xampp\php\php.exe` thay cho `php`. Nếu OpenSSL chưa được nạp, mở đúng php.ini theo `php --ini`, kích hoạt extension OpenSSL nếu bản PHP hỗ trợ, khởi động lại Apache và kiểm tra lại. PHP CLI và PHP chạy qua Apache đều phải hỗ trợ OpenSSL. Không cần cài thêm thư viện OpenSSL bằng Composer nếu extension PHP đã hoạt động. Không bỏ qua lỗi yêu cầu môi trường của Composer.

### Bước 3 – Import database

1. Mở phpMyAdmin → Import → chọn `database.sql` → Import.
2. Kiểm tra database `clinic_telehealth` được tạo và có các bảng `users`, `doctors`, `patients`, `appointments`, `medical_records`, `prescriptions`, `chat_messages`, `telehealth_sessions`.
3. Chỉ import một lần khi cài mới. **SQL có lệnh DROP TABLE; import lại sẽ xóa dữ liệu V7 hiện có.** Sao lưu trước khi thao tác.

### Bước 4 – Tạo file cấu hình

```bash
cp -n config/local.example.json config/local.json
```

Windows có thể sao chép file bằng Explorer (không ghi đè nếu local.json đã có). Nội dung mẫu đầy đủ:

```json
{
  "DB_HOST": "localhost",
  "DB_NAME": "clinic_telehealth",
  "DB_USER": "root",
  "DB_PASS": "",
  "MAIL_ENABLED": "0",
  "SMTP_HOST": "smtp.gmail.com",
  "SMTP_PORT": "587",
  "SMTP_USER": "",
  "SMTP_PASS": "",
  "SMTP_SECURITY": "tls",
  "SMTP_TEST_TO": "",
  "CHAT_SECRET": "",
  "CHAT_URL": "http://localhost:3001",
  "CHAT_ORIGIN": "http://localhost",
  "CHAT_PORT": "3001",
  "APP_PUBLIC_URL": "http://localhost/clinic_telehealth",
  "RECORD_KEY": "",
  "OIDC_CLIENT_ID": "",
  "OIDC_CLIENT_SECRET": "",
  "OIDC_ENABLED": "0",
  "CHAT_ICE_JSON": "[{\"urls\":\"stun:stun.l.google.com:19302\"}]"
}
```

`DB_PASS` trống chỉ phù hợp khi MySQL cục bộ thực sự dùng cấu hình này. `SMTP_USER` có thể điền địa chỉ Gmail demo công khai của đồ án. Chưa bật SMTP/OIDC cho đến khi đã cấu hình thông tin thật. Giữ nguyên tên các trường; JSON không có comment hoặc dấu phẩy sau trường cuối.

### Bước 5 – Cài thư viện PHP

Tại thư mục gốc:

```bash
composer install
composer check-platform-reqs
```

Kiểm tra file `vendor/autoload.php` tồn tại. Composer cần kết nối Internet để tải các package. Nếu thiếu extension, xử lý theo thông báo trước khi tiếp tục.

### Bước 6 – Khóa mã hóa và khóa Socket.IO

Tạo khóa bệnh án:

```bash
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Điền kết quả vào `RECORD_KEY` trong local.json. Với database mới chứa dữ liệu mẫu chưa mã hóa, sau khi kiểm tra OpenSSL và xác nhận script đã tương thích với cơ chế OpenSSL, chạy:

```bash
php scripts/encrypt-records.php
```

Kết quả dự kiến: `Encrypted ... records`. Script mã hóa các trường symptoms, diagnosis, treatment_plan, notes. Script phải nhận diện đúng định dạng bản mã của phiên bản OpenSSL và không mã hóa lặp lại dữ liệu đã mã hóa. Kiểm tra định dạng thực tế trong `includes/record_crypto.php` và `scripts/encrypt-records.php` trước khi chạy trên dữ liệu có sẵn. Không đổi khóa khi đã có dữ liệu mã hóa, và không công khai khóa. Nếu nhận database đã mã hóa, cần khóa gốc được cung cấp qua kênh riêng; không tạo khóa mới thay thế.

Tạo khóa Socket.IO:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Điền vào `CHAT_SECRET`. PHP và Node.js sử dụng cùng file cấu hình.

### Bước 7 – Cài và chạy Socket.IO

```bash
cd chat-server
npm install
npm start
```

Giữ Terminal này mở. Mở Terminal khác để kiểm tra trên macOS:

```bash
lsof -nP -iTCP:3001 -sTCP:LISTEN
curl 'http://localhost:3001/socket.io/?EIO=4&transport=polling' -H 'Origin: http://localhost'
```

Kết quả mong đợi: node đang LISTEN, phản hồi polling chứa `sid`. Đây chỉ là kiểm tra kết nối máy chủ, chưa chứng minh chat/video hoạt động. Nếu cổng bị trùng, dừng server cũ hoặc đổi đồng thời CHAT_PORT và CHAT_URL rồi khởi động lại Node.js. 

### Bước 8 – Mở website

Truy cập <http://localhost/clinic_telehealth/>. Kiểm tra các tài khoản mẫu ở mục 7 trước khi cấu hình Google.

## 5. Cấu hình email SMTP (PHPMailer)

Sử dụng một Gmail thật dành cho demo; không yêu cầu email chính thức của phòng khám. Địa chỉ Gmail gửi thông báo được phép công khai trong tài liệu nộp bài. Mật khẩu ứng dụng thì không.

1. Đăng nhập Gmail demo, vào [Google Account Security](https://myaccount.google.com/security), bật xác minh hai bước.
2. Vào [App Passwords](https://myaccount.google.com/apppasswords), tạo mật khẩu ứng dụng Clinic Care. Tùy chính sách tài khoản mà tùy chọn này có thể không xuất hiện.
3. Cập nhật các trường sau trong `config/local.json` (không xóa các trường khác):

```json
{
  "MAIL_ENABLED": "1",
  "SMTP_HOST": "smtp.gmail.com",
  "SMTP_PORT": "587",
  "SMTP_USER": "GMAIL_DEMO_THAT_CUA_PHONG_KHAM",
  "SMTP_PASS": "APP_PASSWORD_CUA_GMAIL_DEMO",
  "SMTP_SECURITY": "tls",
  "SMTP_TEST_TO": ""
}
```

Đây là đoạn minh họa các trường cần sửa, không phải toàn bộ local.json. SMTP_PASS là App Password (không dùng mật khẩu Gmail thông thường). SMTP_TEST_TO trống để thư gửi đến đúng người nhận; nếu cần cô lập kiểm thử, đặt thành hộp thư bạn kiểm soát, khi đó thư sẽ chuyển về hộp thư này. Không gửi đến người thật ngoài phạm vi demo.

Email kích hoạt bác sĩ và khôi phục mật khẩu được gửi trực tiếp. Với các thông báo qua hàng đợi, từ thư mục gốc chạy:

```bash
php scripts/mail-worker.php
```

Worker xử lý tối đa 50 thông báo Pending mỗi lần chạy; kiểm tra trạng thái trong bảng notifications. Khi bật gửi thật, các email giả lập `.local` không thể nhận thư Internet. Link kích hoạt/đặt lại có hiệu lực 30 phút và URL localhost chỉ mở được trên máy đang chạy dự án.

## 6. Cấu hình Google OAuth2/OIDC

1. Truy cập [Google Cloud Console](https://console.cloud.google.com/), tạo project Clinic Care.
2. Vào Google Auth Platform, thiết lập Branding, Audience (External/Testing nếu dùng Gmail cá nhân), địa chỉ hỗ trợ và liên hệ.
3. Nếu project yêu cầu Test users, thêm Gmail dùng kiểm thử bác sĩ/bệnh nhân vào danh sách.
4. Vào Clients → Create client → Web application.
5. Authorized JavaScript origins (nếu điền): `http://localhost`.
6. Authorized redirect URI: `http://localhost/clinic_telehealth/oauth/callback.php` (phải trùng chính xác).
7. Sao chép Client ID và Client Secret vào các trường tương ứng trong local.json, đặt OIDC_ENABLED thành `1`:

```json
{
  "APP_PUBLIC_URL": "http://localhost/clinic_telehealth",
  "OIDC_CLIENT_ID": "GOOGLE_CLIENT_ID",
  "OIDC_CLIENT_SECRET": "GOOGLE_CLIENT_SECRET",
  "OIDC_ENABLED": "1"
}
```

Chỉ thay các trường tương ứng. Scope của source: `openid`, `email`, `profile`. Không cần Google Meet API hoặc Google Calendar API.

**Luồng bác sĩ mới:** Admin tạo hồ sơ với Gmail thật → PHPMailer gửi link kích hoạt → bác sĩ mở link và xác thực đúng Google đã được mời → đăng nhập tại cổng nhân viên y tế.

**Luồng bệnh nhân mới:** vào cổng người bệnh → đăng ký bằng Google → bổ sung thông tin họ tên, số điện thoại → hoàn thành hồ sơ. Tài khoản cũ vẫn dùng mật khẩu; không tự liên kết khi Google trùng email tài khoản Local. Không dùng mật khẩu Gmail làm mật khẩu Clinic Care.

## 7. Tài khoản demo có sẵn

| Vai trò | Email | Mật khẩu |
|---|---|---|
| Admin | admin.demo@clinic.local | Clinic@123 |
| Bác sĩ Tim mạch | doctor.demo@clinic.local | Clinic@123 |
| Bác sĩ Da liễu | doctor.le@clinic.local | Clinic@123 |
| Bác sĩ Nội khoa | doctor.tran@clinic.local | Clinic@123 |
| Bác sĩ Nhi | doctor.pham@clinic.local | Clinic@123 |
| Bệnh nhân 1 | patient.demo@clinic.local | Clinic@123 |
| Bệnh nhân 2 | patient2.demo@clinic.local | Clinic@123 |

Các tài khoản mẫu phục vụ chấm bài trên localhost; một số hồ sơ thống kê khác không có mật khẩu đăng nhập hợp lệ. Tài khoản Pharmacy lịch sử được giữ dữ liệu liên kết nhưng không thuộc phạm vi sử dụng hiện tại.

## 8. Khởi động các lần tiếp theo

- Mở XAMPP, bật Apache và MySQL.
- Mở Terminal tại `clinic_telehealth/chat-server`, chạy `npm start` và giữ tiến trình hoạt động.
- Truy cập <http://localhost/clinic_telehealth/>.
- Khi cần xử lý email hàng đợi, mở Terminal khác ở thư mục gốc và chạy `php scripts/mail-worker.php`.

Không cần import lại database, tạo lại khóa, chạy lại composer install hoặc npm install nếu thư viện và cấu hình không thay đổi. Sau khi đổi cấu hình Node.js, khởi động lại Socket.IO.

## 9. Kịch bản trình diễn và kiểm thử

Dùng ba phiên trình duyệt độc lập (ví dụ hai Chrome Profile và Safari), tránh dùng ba tab cùng một session đăng nhập. Sử dụng dữ liệu hư cấu.

### 9.1. Kiểm thử nghiệp vụ

| Mã | Thao tác | Kết quả mong đợi |
|---|---|---|
| A01 | Admin xem tổng quan, lịch làm việc theo tuần | Số liệu/lịch đúng bộ lọc |
| A02 | Admin duyệt ca và lịch khám, từ chối có lý do | Trạng thái và thông báo cập nhật; không duyệt lịch quá hạn |
| A03 | Admin xem bệnh án hành chính, báo cáo tháng 10/11/2026, xuất XLSX | Đúng phạm vi lọc, file mở được |
| D01 | Bác sĩ đăng ký ca sáng/chiều/tăng ca | Tạo yêu cầu chờ duyệt, không trùng ca |
| D02 | Bác sĩ xem lịch và KPI | Chỉ dữ liệu của mình |
| D03 | Bác sĩ khám, lưu nháp, kê đơn, hoàn thành | Bệnh án lưu đúng; hoàn thành khi thực sự kết thúc khám |
| D04 | Bác sĩ xem/in đơn thuốc | Nền sáng, thông tin đúng, nhãn demo |
| P01 | Bệnh nhân tìm bác sĩ/chuyên khoa, đặt lịch | Hiển thị slot và giá phù hợp |
| P02 | Bệnh nhân xem lịch, hồ sơ, đơn thuốc | Chỉ thông tin của mình |
| UI01 | Đổi Dark Mode, tải lại, đổi bộ lọc | Theme ổn định, chữ dễ đọc |
| O01 | Tạo bác sĩ Google qua Admin và email kích hoạt | Đúng Gmail mới được kích hoạt |
| O02 | Bệnh nhân tự đăng ký và đăng nhập Google | Không tạo tài khoản trùng, đúng vai trò |
| O03 | Đăng nhập các tài khoản Local và thử tài khoản khóa | Tài khoản cũ vẫn hoạt động; tài khoản khóa bị từ chối |

Cẩn thận: từ chối tất cả có thể tác động mọi Pending trong nhóm, kể cả ngoài bộ lọc; nên kiểm tra trên bản sao dữ liệu hoặc sau khi trình diễn lịch online. Lịch dữ liệu mẫu theo thời gian cố định; cần tạo ca mới nếu đã hết hạn.

### 9.2. Kiểm tra database, phân quyền và bảo mật

Trong phpMyAdmin:

```sql
SELECT role, auth_provider, COUNT(*) AS total
FROM users GROUP BY role, auth_provider;

SELECT id, email, role, status, auth_provider,
       (google_sub IS NOT NULL) AS google_linked, email_verified_at
FROM users WHERE auth_provider = 'google';

SELECT COUNT(*) AS missing_service FROM appointments WHERE service_id IS NULL;

SELECT id, appointment_id, sender_id, created_at
FROM chat_messages ORDER BY id DESC LIMIT 10;

SELECT id, action, entity_type, result, created_at
FROM audit_logs ORDER BY id DESC LIMIT 20;
```

Kiểm tra bệnh nhân/bác sĩ không thể xem hồ sơ ngoài quyền, tài khoản khóa không đăng nhập, người chưa đăng nhập không truy cập trang nội bộ. Thử mở `/clinic_telehealth/config/local.json` và `/clinic_telehealth/database.sql` từ trình duyệt: phải bị từ chối (403/404). Nếu tải được, dừng demo qua mạng và sửa cấu hình Apache để thực thi `.htaccess`. Kiểm tra trường bệnh án sau khi chạy script: dữ liệu lưu trong database không còn ở dạng văn bản rõ, có định dạng bản mã đúng theo `record_crypto.php`, và người có quyền vẫn đọc được nội dung gốc trên website. Không đưa nội dung hoặc khóa vào ảnh báo cáo.

### 9.3. Kiểm thử kỹ thuật

Từ thư mục gốc (macOS/Linux):

```bash
find . -name '*.php' -not -path './vendor/*' -not -path './chat-server/node_modules/*' -exec php -l {} \;
node --check assets/js/ui.js
node --check assets/js/webrtc.js
node --check chat-server/server.js
composer audit
(cd chat-server && npm audit)
```

Bộ kiểm thử `test_suite.php` có thao tác ghi database và chỉ chạy khi DB_NAME kết thúc `_test`. Sao chép source và database vào môi trường test riêng, đặt DB_NAME=`clinic_telehealth_test`, tắt MAIL_ENABLED, OIDC_ENABLED và không dùng chung server realtime đang demo. Giữ khóa riêng tương ứng với dữ liệu test. Chạy `php test_suite.php` trong source test. Không chạy trên database đang sử dụng.

Ghi nhận PASS/FAIL/BLOCKED/NOT RUN theo kết quả thực tế. Các bảng trên là tiêu chí kỳ vọng, không phải biên bản đã đạt.

## 10. Lỗi thường gặp

| Lỗi | Cách xử lý |
|---|---|
| Không vào localhost | Kiểm tra Apache, cổng và document root |
| Unknown database / Access denied | Kiểm tra import và DB_HOST/DB_NAME/DB_USER/DB_PASS |
| could not find driver | Bật PDO MySQL trong PHP đang chạy |
| vendor/autoload.php không tồn tại | Chạy composer install bằng PHP phù hợp |
| Undefined function openssl_encrypt / openssl_decrypt | Kiểm tra extension OpenSSL theo bước 2 |
| Không giải mã được bệnh án | Kiểm tra RECORD_KEY gốc và định dạng bản mã; không tạo lại khóa hoặc mã hóa chồng dữ liệu |
| redirect_uri_mismatch | So sánh APP_PUBLIC_URL + /oauth/callback.php với Google Cloud |
| OAuth access_denied | Kiểm tra Audience/Test users, Gmail và lời mời |
| Không nhận email | Kiểm tra MAIL_ENABLED, App Password, SMTP_TEST_TO, Spam; chạy worker nếu là thông báo hàng đợi |
| EADDRINUSE | Dừng tiến trình chiếm cổng hoặc đồng bộ cổng mới |
| Chat Unauthorized / phiên hết hạn | Kiểm tra CHAT_SECRET, quyền, lịch Confirmed Online và giờ kết thúc |
| Không thấy camera đối phương | Kiểm tra cả hai bản vá, hard reload, quyền thiết bị, signaling/ICE và autoplay |
| Mở bệnh án/đơn thuốc bị ngắt | Kiểm tra bản vá, mở tab mới, lưu Draft khi đang gọi |

Log Apache macOS: `tail -n 80 /Applications/XAMPP/xamppfiles/logs/error_log`. Kiểm tra Console/Network của trình duyệt và Terminal chạy Node.js. Không gửi log chứa token, mật khẩu hoặc hồ sơ nhạy cảm.


