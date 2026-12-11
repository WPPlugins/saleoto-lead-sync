=== SaleOto Lead Sync ===
Contributors: vinhxomdoi
Tags: leads, crm, contact-form-7, wpforms, fluent-forms
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Đồng bộ khách hàng từ các form WordPress về app SaleOto CRM kèm thông báo đẩy tức thì và bảo mật HMAC-SHA256.

== Description ==

**SaleOto Lead Sync** kết nối mọi website bán xe ô tô WordPress với tài khoản ứng dụng [SaleOto](https://saleoto.com/) của bạn để các yêu cầu báo giá, lái thử, tư vấn trả góp từ khách hàng đổ thẳng về Sổ khách CRM cá nhân kèm thông báo đẩy ngay lập tức trên điện thoại.

Plugin hoạt động độc lập trên mọi giao diện (theme) và trình dựng trang, tự động phát hiện các plugin form đang cài trên website của bạn.

= Hỗ trợ 10+ plugin form phổ biến =

* **Contact Form 7** (đồng bộ ổn định ngay cả khi máy chủ gửi email SMTP bị lỗi)
* **WPForms** (Lite & Pro)
* **Fluent Forms**
* **Elementor Pro Forms** (tự động nhận diện form có SĐT, hỗ trợ lọc bỏ form tuyển dụng/nội bộ)
* **Gravity Forms**
* **Forminator**
* **Ninja Forms**
* **JetFormBuilder**
* **Formidable Forms**
* **MetForm**
* **Form HTML tự viết** thông qua hàm PHP `saleoto_lead_send()`

= Tính năng nổi bật =

* **Siêu nhẹ, không làm chậm web:** Không tải bất kỳ file CSS/JS nào ngoài trang chủ; gửi khách chạy ngầm sau `shutdown` nên khách bấm gửi form phản hồi ngay tức thì.
* **Tự động gửi lại khi rớt mạng:** Nếu kết nối tạm gián đoạn, khách hàng được lưu vào hàng đợi cục bộ và tự động gửi lại qua WP-Cron tối đa 3 ngày — không lo sót khách.
* **Nhận diện trường thông minh:** Tự động bóc tách SĐT di động Việt Nam, họ tên khách, dòng xe quan tâm và nhu cầu (báo giá, lái thử, trả góp, đặt cọc), hỗ trợ chọn cột thủ công từng form.
* **Bảo mật ký số HMAC-SHA256:** Mọi yêu cầu gửi từ máy chủ đều ký bằng khóa riêng theo tên miền `xdhl_...`, không bao giờ lộ khóa ra trình duyệt.
* **Nhật ký gửi rõ ràng:** Theo dõi 20 lượt gửi gần nhất (đã che một phần SĐT để bảo mật) ngay trong mục **Cài đặt → SaleOto**.

== External services ==

Plugin kết nối tới ứng dụng web **SaleOto** (`https://saleoto.com`) để xác thực kết nối tên miền và chuyển thông tin khách để lại từ form vào Sổ khách CRM SaleOto của chủ website.
(English summary: This plugin connects to the SaleOto web application at `https://saleoto.com` to verify website connection and deliver submitted form leads into your SaleOto CRM account.)

* **Endpoint kiểm tra kết nối (Connection check):** `https://saleoto.com/wp-json/xdhub/v1/web-lead/kiem-tra` — chỉ gọi khi quản trị viên bấm "Kiểm tra kết nối" hoặc lưu khóa mới. Gửi tên miền website và phiên bản plugin có chữ ký HMAC-SHA256.
* **Endpoint gửi khách hàng (Lead delivery):** `https://saleoto.com/wp-json/xdhub/v1/web-lead` — gọi khi khách truy cập gửi form đã bật đồng bộ có chứa SĐT hợp lệ. Gửi SĐT, tên khách (nếu có), dòng xe quan tâm, nhu cầu, tên form, đường dẫn trang nguồn và ghi chú các trường còn lại.
* **Nhà cung cấp dịch vụ (Service provider):** SaleOto (`https://saleoto.com/`)
* **Điều khoản sử dụng (Terms of Service):** [https://saleoto.com/terms-of-service/](https://saleoto.com/terms-of-service/)
* **Chính sách bảo mật (Privacy Policy):** [https://saleoto.com/privacy-policy/](https://saleoto.com/privacy-policy/)

Không có bất kỳ dữ liệu nào được gửi tới `saleoto.com` cho đến khi bạn chủ động dán khóa nhận khách (`xdhl_...`) và tích bật ít nhất một form trong **Cài đặt → SaleOto**.

== Installation ==

1. Trong quản trị WordPress, vào **Plugin → Cài mới**, tìm **SaleOto Lead Sync**, bấm **Cài đặt** rồi **Kích hoạt** (hoặc tải thư mục `saleoto-lead-sync` lên `/wp-content/plugins/`).
2. Mở [ứng dụng SaleOto](https://saleoto.com/app), vào **Thiết lập → Nhận khách từ website**, thêm tên miền website của bạn và sao chép khóa `xdhl_...` sau khi được duyệt.
3. Quay lại quản trị WordPress, vào **Cài đặt → SaleOto**, dán khóa nhận khách, tích chọn các form cần đồng bộ rồi bấm **Lưu cài đặt**.
4. Khi thấy trạng thái màu xanh **Đã kết nối**, mọi khách mới gửi form sẽ đổ thẳng về Sổ khách SaleOto của bạn.

== Frequently Asked Questions ==

= Plugin có thay thế email thông báo form hiện tại của web không? =

Không. Email thông báo và dữ liệu lưu trên website của bạn vẫn hoạt động bình thường. SaleOto Lead Sync chỉ chạy song song để đẩy thêm khách về app SaleOto.

= Nếu saleoto.com tạm mất kết nối thì khách có bị mất không? =

Không. Khách hàng sẽ được lưu vào hàng đợi cục bộ và tự động gửi lại qua WP-Cron tối đa 3 ngày. Bạn cũng có thể bấm **Gửi lại ngay** trong **Cài đặt → SaleOto**.

= Cài plugin có làm chậm tốc độ tải trang web không? =

Không. Plugin tải **0 byte CSS/JS** ở giao diện người dùng (frontend) và đẩy dữ liệu ngầm sau khi form đã phản hồi xong cho khách.

== Screenshots ==

1. Màn hình Cài đặt → SaleOto: dán khóa kết nối, chọn các biểu mẫu WordPress cần đồng bộ và theo dõi lịch sử gửi khách gần đây.
2. Cài đặt nhanh SaleOto Lead Sync trực tiếp từ kho Plugin chính thức trong trang quản trị WordPress.

== Changelog ==

= 1.0.1 =
* Việt hóa toàn bộ giao diện quản trị (Cài đặt → SaleOto), thông báo trạng thái, mô tả và hướng dẫn sử dụng tiếng Việt.
* Cập nhật bộ ảnh chụp màn hình và ảnh bìa tiếng Việt chuẩn tên miền saleoto.com.

= 1.0.0 =
* Phiên bản phát hành đầu tiên hỗ trợ 10 plugin form phổ biến trên WordPress và hàm `saleoto_lead_send()` cho form tùy chỉnh.
