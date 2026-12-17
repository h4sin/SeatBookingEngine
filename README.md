# Seat Booking Engine

Hệ thống đặt vé sự kiện thời gian thực (High-Concurrency Seat Booking Engine) được xây dựng với **Laravel 13**, **PostgreSQL**, **Redis**, **Laravel Reverb (WebSocket)** và **Vue 3**, tập trung giải quyết các bài toán kỹ thuật cốt lõi trong hệ thống bán vé chịu tải cao: **chống bán lố (0% double-booking)**, **đồng bộ sơ đồ ghế real-time**, **phòng chờ ảo**, **thanh toán VNPay Idempotent** và **soát vé Check-in QR**.

---

## Tính năng chính

### Phía Khách hàng (`/booking`)

- **Phòng chờ ảo (Virtual Waiting Room):** Điều tiết lưu lượng truy cập toàn hệ thống bằng Redis `ZSET` + Lua Script atomic, tự động xếp hàng và cấp suất vào khi có chỗ trống.
- **Sơ đồ ghế ma trận Real-time:** Chọn nhiều ghế cùng lúc, đồng bộ trạng thái ghế (`AVAILABLE`, `HELD`, `SOLD`, `BLOCKED`) tức thời qua Laravel Reverb.
- **Giữ chỗ nguyên tử (All-or-Nothing):** Khóa đa tầng bằng Redis Distributed Lock kết hợp PostgreSQL `SELECT ... FOR UPDATE`, đếm ngược thời gian giữ chỗ (TTL) và tự động giải phóng ghế khi hết hạn.
- **Thanh toán VNPay Sandbox:** Hỗ trợ khởi tạo URL thanh toán có chữ ký `HMAC-SHA512`, xác thực Return URL & IPN URL, chống xử lý trùng lặp qua `UNIQUE(idempotency_key)` và xử lý ngoại lệ thanh toán trễ (`PAID_LATE_CONFLICT` + cờ `refund_required`).
- **Vé điện tử kèm mã QR:** Xem danh sách vé đã mua ngay trong giao diện đặt vé, phóng to mã QR để check-in tại cổng.

### Phía Quản trị & Nhân viên (`/admin`)

- **Dashboard Giám sát:** Theo dõi KPI sức chứa, doanh thu `PAID` thực tế, số lượng vé phát hành, trạng thái phòng chờ, danh sách đơn `PAID_LATE_CONFLICT` (kèm nút xác nhận hoàn tiền) và `Webhook / IPN Audit Log`.
- **Quản lý Sự kiện & Hạng vé:** Tạo/sửa sự kiện với PrimeVue `DatePicker` (múi giờ `Asia/Ho_Chi_Minh`), bật/tắt trạng thái mở bán (`DRAFT` / `ON_SALE` / `CLOSED`).
- **Cấu hình Sơ đồ ghế Ma trận:** Sinh nhanh sơ đồ ghế theo khu vực/hàng/cột và khóa/mở khóa từng ghế (`BLOCKED`).
- **Soát vé Check-in QR (`/admin/check-in`):** Quét bằng Camera, tải ảnh QR hoặc nhập tay/máy quét barcode USB; dùng `DB::transaction` + `lockForUpdate()` chống quét lặp đồng thời tại nhiều cổng.

---

## Kiến trúc hệ thống

```mermaid
flowchart TB
    Client["Client (Vue 3 + Pinia + PrimeVue 5)"]
    EdgeLayer["Edge Layer (Production: Cloudflare Waiting Room / WAF)"]
    Nginx["Nginx Reverse Proxy"]
    API["Laravel 13 API (PHP-FPM)"]
    Reverb["Laravel Reverb (WebSocket :8080)"]
    Queue["Queue Worker / Scheduler"]
    Redis[("Redis<br/>- Distributed Locks<br/>- Waiting Room ZSET / Lua<br/>- Rate Limiter")]
    PG[("PostgreSQL 16<br/>- FOR UPDATE Transactions<br/>- UNIQUE idempotency_key<br/>- Events, Seats, Orders, Tickets")]
    VNPay["VNPay Sandbox Gateway"]

    Client -->|"HTTPS / REST API"| EdgeLayer
    EdgeLayer --> Nginx
    Client <-->|"WebSocket wss/ws"| Reverb
    Nginx --> API
    Nginx -->|"/app"| Reverb

    API <-->|"Atomic Lock + Lua Script"| Redis
    API <-->|"ACID Transaction"| PG
    API -->|"Broadcast SeatsStatusUpdated"| Reverb
    API <-->|"Create Payment / Return"| VNPay
    VNPay -->|"IPN Webhook"| API

    Queue <--> Redis
    Queue <-->|"Auto-release expired holds"| PG
    Queue -->|"Broadcast RELEASED"| Reverb
```

### Lưu ý về mở rộng chịu tải Production (>100.000 người dùng đồng thời)

- Trong dự án này, **Waiting Room** được cài đặt trực tiếp bằng Redis `ZSET` + Lua Script để mô phỏng và kiểm thử cơ chế xếp hàng ngay trên môi trường local.
- Khi triển khai thực tế ở quy mô hàng trăm nghìn request/giây, nên đặt **Cloudflare Waiting Room** ở tầng Edge để chặn và điều tiết lưu lượng trước khi chạm vào Nginx/PHP-FPM của server origin.

---

## Công nghệ sử dụng

| Tầng                     | Công nghệ                                                                         |
| :----------------------- | :-------------------------------------------------------------------------------- |
| **Backend**              | Laravel 13, PHP 8.4, Sanctum, Spatie Permission (RBAC)                            |
| **Database**             | PostgreSQL 16                                                                     |
| **Cache / Lock / Queue** | Redis 7 (Predis), Lua Script                                                      |
| **Real-time**            | Laravel Reverb, Laravel Echo, Pusher JS                                           |
| **Frontend**             | Vue 3 (Composition API - JS thuần), Pinia, Vue Router, PrimeVue 5, Tailwind CSS 4 |
| **Thanh toán & QR**      | VNPay Sandbox (`HMAC-SHA512`), `qrcode`, `html5-qrcode`                           |
| **Load Testing**         | Grafana k6                                                                        |

---

## Kết quả Load Test (Grafana k6)

Các kịch bản kiểm thử nằm trong thư mục `load-tests/`, chạy với lệnh chuẩn bị dữ liệu `php artisan loadtest:prepare --users=50`.

| Kịch bản                     | File script                            | Mô tả tải                                                          | Kết quả đạt được                                                           | Đánh giá                    |
| :--------------------------- | :------------------------------------- | :----------------------------------------------------------------- | :------------------------------------------------------------------------- | :-------------------------- |
| **1. Tranh 1 ghế đồng thời** | `load-tests/01-seat-race.js`           | 50 VUs cùng giữ đúng 1 ghế trong 1 thời điểm                       | `seat_hold_success: 1` · `seat_hold_conflict: 49` · `unexpected: 0`        | **Đạt (0% double-booking)** |
| **2. Bão Webhook trùng lặp** | `load-tests/02-webhook-idempotency.js` | 30 VUs bắn đồng thời cùng `idempotency_key` + chữ ký `HMAC-SHA256` | `webhook_processed: 1` · `duplicate_ignored: 29` · `failed: 0`             | **Đạt (100% idempotent)**   |
| **3. Bùng nổ Phòng chờ ảo**  | `load-tests/03-waiting-room.js`        | 100 VUs đổ vào cùng lúc (`MAX_ACTIVE=10`)                          | `queue_admitted: 10` · `queue_waiting: 90` · `errors: 0` · `p(95)=1.31s`\* | **Đạt logic 100%**          |

_\*Ghi chú: Độ trễ `p(95)=1.31s` đo trên môi trường Laragon Windows (giới hạn số worker PHP-CGI và `APP_DEBUG=true`). Chạy trên Docker Linux PHP-FPM kèm `php artisan optimize` sẽ giảm mạnh độ trễ này._

---

## Hướng dẫn cài đặt & Chạy dự án

### Cách 1: Chạy nhanh bằng Docker Compose (Khuyên dùng)

1. **Clone dự án và tạo file `.env`:**

   ```bash
   git clone https://github.com/h4sin/SeatBookingEngine.git
   cd SeatBookingEngine
   cp .env.example .env
   ```

   Cập nhật các biến kết nối trong `.env` cho Docker:

   ```env
   APP_URL=http://localhost:8088
   DB_HOST=postgres
   DB_PORT=5432
   REDIS_HOST=redis
   REDIS_PORT=6379
   REVERB_HOST=reverb
   REVERB_PORT=8080
   VITE_REVERB_HOST=localhost
   VITE_REVERB_PORT=8080
   ```

2. **Khởi chạy toàn bộ stack (Nginx, PHP-FPM, PostgreSQL, Redis, Reverb, Queue, Scheduler, Vite):**

   ```bash
   docker compose up -d --build
   ```

3. **Cài dependencies, sinh key và seed dữ liệu mẫu:**

   ```bash
   docker compose exec app composer install
   docker compose exec app php artisan key:generate
   docker compose exec app php artisan migrate --seed
   ```

4. **Truy cập ứng dụng:**

   - Web App: `http://localhost:8088`
   - Vite Dev Server: `http://localhost:5173`

### Cách 2: Chạy trực tiếp trên Laragon (Windows)

1. Bật Laragon (Nginx/Apache, PostgreSQL, Redis).
2. Cài đặt gói và khởi tạo DB:

   ```bash
   composer install
   yarn install
   cp .env.example .env
   php artisan key:generate
   php artisan migrate --seed
   ```

3. Mở các tiến trình nền song song:

   ```bash
   php artisan reverb:start
   php artisan queue:work
   php artisan schedule:work
   yarn dev
   ```

### Chạy bộ kịch bản Load Test k6

```bash
# 1. Chuẩn bị 50 tài khoản & fixture
php artisan loadtest:prepare --users=50

# 2. Chạy Kịch bản 1 & 2 (đảm bảo BOOKING_QUEUE_ENABLED=false trong .env)
k6 run load-tests/01-seat-race.js
k6 run load-tests/02-webhook-idempotency.js

# 3. Chạy Kịch bản 3 (bật BOOKING_QUEUE_ENABLED=true, BOOKING_QUEUE_MAX_ACTIVE_USERS=10)
k6 run -e MAX_ACTIVE=10 load-tests/03-waiting-room.js
```

---

## Tài khoản mẫu (Seeder)

| Vai trò             | Email                       | Mật khẩu       |
| :------------------ | :-------------------------- | :------------- |
| **Admin**           | `admin@seatbooking.test`    | `Password@123` |
| **Staff (Soát vé)** | `staff@seatbooking.test`    | `Password@123` |
| **Customer**        | `customer@seatbooking.test` | `Password@123` |
