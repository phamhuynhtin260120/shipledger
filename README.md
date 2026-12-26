# ShipLedger: đối soát COD, tích hợp API Giao Hàng Nhanh (GHN)

**Môi trường GHN: Dev (thử nghiệm) hoặc Production (thật), mỗi shop tự chọn trong Cài đặt. Hiện đang phát triển ở môi trường Dev.**

**Tìm ra những đơn hàng mà shop đang mất tiền, trước khi hết hạn khiếu nại.**

| Môi trường GHN | Địa chỉ API | Trạng thái |
|---|---|---|
| **Dev** (mặc định) | `https://dev-online-gateway.ghn.vn/shiip/public-api` | Đã nhập và tạo được đơn thật trên Dev. Webhook mới test bằng dữ liệu giả |
| **Production** | `https://online-gateway.ghn.vn/shiip/public-api` | Code đã hỗ trợ, chưa sử dụng |

> ShipLedger helps small Vietnamese online shops reconcile cash-on-delivery money, shipping fees and returned goods with their carrier. It compares what should have happened with what did happen, and opens a case with an amount at risk whenever the two differ. It integrates with the GHN (Giao Hàng Nhanh) API in either the **dev** or the **production** environment, chosen per shop in Settings; development currently targets dev.

Laravel 13 · PHP 8.5 · PostgreSQL 18 · React 19 · TypeScript · Tailwind CSS 4 · Docker

![Trang Hôm nay: ba vụ việc, tổng nguy cơ 522.000đ](docs/images/hom-nay.jpg)

## Vấn đề

Shop bán hàng thu tiền hộ (COD) giao tiền và hàng của mình cho hãng vận chuyển giữ. Tiền thường mất trong im lặng: COD chưa về, phí ship tăng sau khi gửi, hàng báo đã hoàn nhưng kho không nhận được. Mỗi đơn chỉ lệch một ít, nên ít ai ngồi dò từng đơn.

ShipLedger lưu **số dự kiến** lúc tạo đơn, rồi so với **số thực tế**. Hai số lệch nhau thì hệ thống mở một **vụ việc**, ghi rõ số tiền có thể mất.

| Đơn | Chuyện xảy ra | Nguy cơ mất |
|---|---|---:|
| A | Phí ship từ 30.000đ thành 42.000đ | 12.000đ |
| B | Đã giao 5 ngày, COD 330.000đ chưa về | 330.000đ |
| C | Hãng báo đã hoàn 3 ngày, kho chưa nhận, giá vốn 180.000đ | 180.000đ |
| | **Tổng** | **522.000đ** |

Ví dụ này vừa là dữ liệu mẫu, vừa là một test tự động trong [CaseDetectionTest.php](tests/Feature/CaseDetectionTest.php).

## Tính năng

- **Tạo đơn GHN ngay trong ShipLedger:** chọn địa chỉ, xem phí trước, rồi gửi. Mất mạng giữa chừng rồi gửi lại cũng không tạo ra hai đơn.
- **Nhận trạng thái đơn** từ Giao Hàng Nhanh (GHN) qua webhook, và hỏi lại GHN mỗi ngày phòng khi có tin bị lạc.
- **Tự mở vụ việc** theo các luật bên dưới, xếp theo số tiền từ lớn tới nhỏ.
- **Theo dõi xử lý:** mới mở → đang xử lý → chờ hãng trả lời → chờ xác nhận → đã đóng, có lịch sử đầy đủ.
- **Đối soát:** tải file CSV hoặc XLSX, rồi so với số tiền thật vào ngân hàng.
- **Nhận hàng hoàn** trên điện thoại: nguyên vẹn, bị hỏng, hoặc không thấy hàng.
- **Báo cáo** theo tháng: đã cứu, đã mất, còn nguy cơ.
- **Ba vai trò:** chủ shop, nhân viên, kho. Kho không nhìn thấy số tiền.

| Luật | Mở vụ việc khi | Nguy cơ mất |
|---|---|---|
| L1 | Đã giao hơn 3 ngày mà tiền chưa được xác nhận vào ngân hàng * | Toàn bộ COD |
| L2 | COD trong file đối soát khác số phải thu | Phần lệch |
| L3 | Phí thực tế cao hơn dự kiến hơn 2.000đ * | Phần tăng thêm |
| L4 | Hãng báo đã hoàn hơn 2 ngày mà kho chưa nhận *, hoặc kho báo hàng hỏng, thiếu | Giá vốn |
| L7 | Tiền vào ngân hàng khác số tiền trong file đối soát | Phần lệch |

\* Mức mặc định, mỗi shop chỉnh được trong Cài đặt. Số ngày tính theo lịch Việt Nam.

![Chi tiết một vụ việc: số tiền, hạn khiếu nại, bước tiếp theo và lịch sử](docs/images/vu-viec.jpg)

## Kiến trúc

```mermaid
flowchart LR
    Form[Form tạo đơn] -->|lưu yêu cầu trước| Requests[(shipment_requests)]
    Requests -->|gọi API| GHN
    Requests --> Shipments
    GHN[GHN] -->|webhook| Inbox[(webhook_inbox)]
    Inbox -->|hàng đợi| Worker[Worker]
    Worker --> Shipments[(shipments)]
    File[File đối soát] --> Recon[Đối soát]
    Bank[Số tiền ngân hàng] --> Recon
    Warehouse[Kho nhận hàng hoàn] --> Shipments
    Recon --> Shipments
    Shipments --> Rules{Các luật}
    Recon --> Rules
    Cron[Lịch chạy mỗi sáng] --> Rules
    Rules --> Cases[(cases)]
```

Webhook chỉ cất tin rồi trả lời ngay. Worker xử lý sau, nên GHN không phải chờ. Hàng đợi, phiên đăng nhập và cache đều dùng PostgreSQL, không cần thêm Redis.

```
app/
├── Tenancy/         Tách dữ liệu từng shop
├── Carriers/        Nói chuyện với hãng vận chuyển (hiện có GHN)
├── Shipments/       Ghi tin của hãng vào vận đơn
├── Cases/           Các luật và việc mở vụ việc
├── Reconciliation/  Đọc file đối soát, khớp tiền ngân hàng
├── Jobs/            Việc chạy nền
└── Http/            API cho giao diện, và webhook
resources/js/        Giao diện React
tests/               Test, chạy trên PostgreSQL thật
```

## Quyết định kỹ thuật đáng chú ý

- **Tách dữ liệu shop ngay trong database.** Các bảng nghiệp vụ dùng Row-Level Security, và ứng dụng đăng nhập bằng một tài khoản không sở hữu bảng, vì PostgreSQL bỏ qua các policy này với chủ bảng. Code có quên một điều kiện lọc thì shop khác vẫn không lộ dữ liệu. [ShopContext.php](app/Tenancy/ShopContext.php), [ShopTable.php](app/Tenancy/ShopTable.php)
- **Webhook nhận trùng vẫn an toàn.** GHN có thể gửi một tin nhiều lần. Ràng buộc `UNIQUE` trên hộp thư loại tin trùng. Tin đến muộn được lưu vào lịch sử nhưng không đè lên trạng thái mới hơn. [GhnWebhookController.php](app/Http/Controllers/GhnWebhookController.php), [ShipmentRecorder.php](app/Shipments/ShipmentRecorder.php)
- **Tạo đơn không bao giờ bị nhân đôi.** Yêu cầu được lưu với một mã cố định trước khi gọi GHN, và lúc gọi thì không giữ transaction. Nếu GHN không trả lời, đơn ở trạng thái "chưa rõ", và lần thử lại sẽ hỏi GHN theo mã đó trước khi gửi. [ShipmentCreator.php](app/Shipments/ShipmentCreator.php)
- **Số dự kiến chỉ ghi một lần.** Một trigger của PostgreSQL chặn việc sửa lại. Nếu sửa được thì không còn gì để đối chiếu khi khiếu nại. [create_shipments_tables.php](database/migrations/2026_12_23_110100_create_shipments_tables.php)
- **Hai người cùng sửa một vụ việc.** Mỗi vụ việc có số `version`. Người lưu sau với bản cũ nhận mã 409 kèm nội dung mới nhất, thay vì đè mất việc của người trước. [CaseController.php](app/Http/Controllers/CaseController.php)
- **Tiền là số nguyên, đơn vị đồng.** Không dùng số thực để tránh sai số. `NULL` nghĩa là chưa biết, khác với 0 đồng. [GhnGateway.php](app/Carriers/GhnGateway.php)
- **Nhập cả file hoặc không nhập gì.** File đối soát nằm trong một transaction. Sai một dòng thì từ chối cả file và nói rõ dòng nào. Ô chứa công thức cũng bị từ chối. [PayoutFileReader.php](app/Reconciliation/PayoutFileReader.php), [PayoutService.php](app/Reconciliation/PayoutService.php)

## Chạy trên máy

Cần có: PHP 8.5 (kèm `pdo_pgsql` và `zip`), Composer, Node.js 22, Docker. Cổng 5432 và 8000 phải đang trống.

```bash
git clone https://github.com/phamhuynhtin260120/shipledger.git
cd shipledger
docker compose up -d --wait
composer run setup
php artisan db:seed
composer run dev
```

Mở http://localhost:8000 và đăng nhập bằng một tài khoản mẫu, mật khẩu đều là `password`:

| Email | Vai trò |
|---|---|
| `owner@example.com` | Chủ shop |
| `staff@example.com` | Nhân viên |
| `warehouse@example.com` | Kho |

Các tài khoản này chỉ có trên máy bạn. Lệnh tạo dữ liệu mẫu từ chối chạy ở môi trường production.

Khi có migration mới, dùng `composer run migrate` thay cho `php artisan migrate`, vì ứng dụng không có quyền sửa cấu trúc bảng.

## Kiểm thử

Test cần một database riêng, tạo một lần:

```bash
docker compose exec db createdb -U shipledger shipledger_test
```

```bash
php artisan test
```

Hiện có **111 test** với 352 phép kiểm tra. Hai lệnh kiểm tra khác:

```bash
vendor/bin/pint --test
npx tsc --noEmit
```

GitHub Actions chạy tất cả các bước trên và build giao diện mỗi lần push: [ci.yml](.github/workflows/ci.yml).

## Trạng thái và giới hạn

Đây là phiên bản đầu tiên, chạy đầy đủ trên máy cá nhân.

- **Mới thử với GHN ở mức nhỏ.** Đã nhập và tạo được đơn trên GHN Dev. Webhook và môi trường Production mới được test bằng dữ liệu giả.
- **Chỉ tạo được đơn dưới 20 kg, một kiện.**
- **File đối soát dùng mẫu riêng** gồm ba cột, vì chưa có file thật của GHN để làm theo.
- **Số tiền ngân hàng nhập bằng tay.**
- **Chưa triển khai lên máy chủ.** Đã có [Dockerfile](Dockerfile) dùng chung cho web, worker và lịch chạy.

## Kế hoạch tiếp theo

- Thử trọn vòng đời đơn trên GHN Dev, đọc file đối soát thật
- Thêm luật L5, L6
- Hủy đơn và in nhãn ngay trong ShipLedger
- Tự lấy giao dịch từ ngân hàng
- Thêm hãng vận chuyển thứ hai
