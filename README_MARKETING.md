# TDB CRM — Bản Marketing / Demo

> **Giải pháp quản trị bán hàng & vận hành khách hàng**
> CÔNG TY TNHH TDB SOLUTION · `support@tdbsolution.com` · https://crm.tdbsolution.com

Đây là bản CRM **hoàn chỉnh, sẵn sàng quay màn hình & chụp hình giới thiệu**, đã:
- đổi toàn bộ thương hiệu sang **TDB Solution** (nền xanh dương/teal),
- **mô phỏng 100%** các tích hợp bên ngoài (MISA, Zalo OA, Google Sheet, Edubit…) — **không gọi API thật**,
- nạp sẵn **dữ liệu demo giả lập** cho đầy đủ các module.

---

## 1. Nội dung repo

| Thư mục / file | Vai trò |
|---|---|
| `config_branding.php` | **Nguồn sự thật duy nhất** cho tên thương hiệu, màu, logo, contact |
| `config_features.php` | Feature flags: `demo_mode`, `mock_integrations`, `hide_apps` |
| `config.inc.php.example` | Template cấu hình cho hosting cPanel |
| `include/utils/MkBranding.php` | Helper đọc branding từ PHP/CLI |
| `include/utils/MkFeatures.php` | Helper đọc feature flags |
| `modules/Vtiger/helpers/NkApi/` | Adapter MISA / Zalo OA / Edubit / Google Sheet (có nhánh mock) |
| `scripts/demo/SeedDemoData.php` | Bộ sinh dữ liệu demo (idempotent) |
| `scripts/demo/purge_business_data.sql` | Script xoá dữ liệu kinh doanh thật, giữ cấu hình hệ thống |
| `db/seed/TDB_CRM_demo.sql` | Dump database demo (schema + dữ liệu giả lập) |
| `layouts/v7/resources/Images/tdb-*.png` | Logo & ảnh login của TDB |

---

## 2. Dữ liệu demo có gì

| Module | Số lượng | Ghi chú |
|---|---|---|
| Catalog — khóa học | 8 | `KH_DEMO_01`…`08`, `product_group = 'Khóa học'`, item_type = Service |
| Catalog — nguyên liệu | 12 | `NL_DEMO_01`…`12` |
| Catalog — gói nhượng quyền | 4 | `NQ_DEMO_01`…`04` |
| Công ty (Accounts) | 20 | `account_no = TDB-00001…` |
| Khách hàng (Contacts) | 60 | email `demoN@tdbsolution.com` |
| Lead | 40 | `lead_no = TDB-L00001…` |
| Cơ hội (Potentials) | 45 | `Cơ hội DEMO 0001…` |
| Đơn hàng (SalesOrders) | 45 | `TDB-DEMO-SO-00001…` |
| Hoá đơn (Invoices) | 34 | `TDB-DEMO-INV-…`, trạng thái *Hoàn thành* |
| Phiếu xuất kho (GoodsIssues) | 22 | `PHX-DEMO-…`, trạng thái *shipped* |
| Hoạt động (Activities) | 60 | `Hoạt động demo 0001…`, link sang khách hàng |
| Kết nối tích hợp | 8 | MISA, Zalo OA, Google Sheet, Edubit, Website, Shopee Express, GHTK, SMTP — trạng thái `ok` |
| Log đồng bộ | ~65 | ghi trong `nk_api_sync_log`, mô phỏng 30 ngày gần nhất |

Kịch bản đơn hàng được chia theo 4 nhóm để **các báo cáo BC1–BC4** (AOV, tái mua, cảnh báo) hiển thị đủ các nhóm bucket:
`khóa học` → hoá đơn đã thanh toán · `nguyên liệu` → phiếu xuất kho đã giao · `nhượng quyền` → đơn hàng.

> ⚠️ **Toàn bộ dữ liệu trên là giả lập.** Repo này **không chứa** dữ liệu khách hàng thật của bất kỳ khách hàng nào.

---

## 3. Tích hợp giả lập (Mock integrations)

Bật/tắt bằng `config_features.php`:

```php
$GLOBALS['TD_FEATURES'] = array(
    'demo_mode'         => true,   // bản demo / marketing
    'mock_integrations' => true,   // adapter trả dữ liệu giả, KHÔNG gọi mạng
    'allow_real_oauth'  => false,  // ẩn nút "Kết nối OAuth" của Zalo OA
    'hide_apps'         => array(),
    'seed_demo_data'    => true,
);
```

Khi `mock_integrations = true`, các adapter sau **không phát request HTTP nào** mà vẫn trả về payload hợp lệ và cập nhật trạng thái kết nối thành *"Đã kết nối / Hoạt động"*:

| Adapter | Bị chặn ở |
|---|---|
| `NkApi_Misa_Adapter` | `post()`, `accessToken()`, `doTest()` |
| `NkApi_ZaloOa_Adapter` | `httpPostJson()`, `httpGet()`, `httpPostForm()`, `getValidAccessToken()`, `test()` |
| `NkApi_Edubit_Adapter` | `apiGet()`, `test()` |
| `NkApi_GoogleSheet_Adapter` | `testConnection()` |
| `Leads_SheetImportService` | `testConnection()` |

### Chuyển sang dùng API thật (khi triển khai cho khách hàng)
```php
'demo_mode'         => false,
'mock_integrations' => false,
```
Sau đó điền credentials thật trong **Cài đặt → Tích hợp** (MISA / Zalo OA / Google Sheet / Edubit).

---

## 4. Chạy thử trên local (Docker)

```bash
# 1. Tạo .env
cp .env.example .env
# sửa .env: MYSQL_ROOT_PASSWORD=..., MYSQL_DATABASE=TDB1

# 2. Tạo config local
cp config.inc.php.example config.inc.php
# sửa thông tin DB cho khớp docker-compose.yml (port 3307)

# 3. Nạp database demo
mysql -h127.0.0.1 -P3307 -uroot -p<PASS> TDB1 < db/seed/TDB_CRM_demo.sql

# 4. Chạy web + cron
docker compose up -d

# 5. Mở http://localhost:8080  (đăng nhập admin / admin)
```

### Sinh lại dữ liệu demo từ đầu

```bash
# Xoá dữ liệu kinh doanh thật (giữ cấu hình hệ thống)
mysql -h127.0.0.1 -P3307 -uroot -p<PASS> <db> < scripts/demo/purge_business_data.sql

# Nạp lại dữ liệu demo (idempotent — chạy nhiều lần cũng không nhân bản)
php scripts/demo/SeedDemoData.php --execute

# Xoá dữ liệu demo đã sinh
php scripts/demo/SeedDemoData.php --cleanup
```

---

## 5. Triển khai lên hosting cPanel

### 5.1. Cấu hình
```bash
cp config.inc.php.example config.inc.php
```
Điền: `db_username`, `db_password`, `db_name` (cPanel thường dạng `cpanel123_tdbcrm`).

### 5.2. Nạp database demo
- **Cách 1 — phpMyAdmin:** chọn database → tab *Import* → chọn `db/seed/TDB_CRM_demo.sql` → *Go*.
- **Cách 2 — SSH:**
  ```bash
  mysql -u <user> -p <db_name> < db/seed/TDB_CRM_demo.sql
  ```

### 5.3. Deploy bằng Git
Trong cPanel → **Git™ Version Control** → *Clone a Repository*:

| Trường | Giá trị |
|---|---|
| Repository URL | `https://github.com/huyhuy1112/CRM-TDB-MK.git` |
| Branch | `main` |
| Repository Directory | thư mục web của bạn |

File `.cpanel.yml` đã cấu hình sẵn task deploy (chmod `cache/`, `storage/`; dọn file `.php` cache).
> **Nhớ sửa `DEPLOYPATH`** trong `.cpanel.yml` cho đúng đường dẫn thư mục web của bạn (ví dụ `/home/tdbsolution/public_html`).

### 5.4. Quyền ghi (nếu web báo lỗi ghi file)
```bash
chmod -R 775 cache storage
chmod 775 config.inc.php
```

---

## 6. Đổi thương hiệu / màu sắc

| Muốn đổi… | Sửa ở đâu |
|---|---|
| Tên hiển thị, tagline, email, số điện thoại | `config_branding.php` → `$GLOBALS['TD_BRAND']` |
| Màu chủ đạo | `config_branding.php` → `$GLOBALS['TD_BRAND']['colors']` **và** `layouts/v7/resources/tdb-brand.css` |
| Logo | thay file trong `layouts/v7/resources/Images/tdb-*.png` (giữ đúng tên) |
| Ẩn/bật module trong sidebar | `config_branding.php` → `$GLOBALS['TD_BRAND_FEATURES']['hide_apps']` |

Sau khi sửa màu trong `config_branding.php`, đồng bộ bảng màu tương ứng trong `tdb-brand.css` để giao diện giữ nguyên tinh thần đồng bộ.

---

## 7. Tính năng nổi bật của CRM

- **Quản lý khách hàng vòng đời** — giai đoạn, ngưỡng, cảnh báo CSKH tự động.
- **Báo cáo BC1–BC4** — AOV, tỉ lệ tái mua, cảnh báo thời gian phản hồi; xuất Excel có logo TDB.
- **Kho & vận chuyển** — phiếu xuất kho, tồn kho theo lô, phiếu nhập/trả.
- **Pipeline bán hàng** — Lead → Cơ hội → Báo giá → Đơn hàng → Hoá đơn.
- **Nhắc việc & thông báo** — chuông, lịch theo dõi, nhắc hạn thanh toán (cron).
- **Tích hợp sẵn** — MISA (kế toán), Zalo OA (CSKH), Google Sheets (import lead), Edubit (khoá học).

---

## 8. Lưu ý bảo mật

- `config.inc.php` **không** được commit (đã nằm trong `.gitignore`).
- `db/seed/TDB_CRM_demo.sql` **chỉ chứa dữ liệu giả lập** — đã được kiểm tra không còn thông tin khách hàng thật.
- Trước khi dùng cho khách hàng thật: đặt lại `$application_unique_key`, đổi mật khẩu admin, bật HTTPS, và chuyển `mock_integrations` → `false`.
- Trên production nên tắt `display_errors` và bật log ra file.

---

## 9. Liên hệ

**CÔNG TY TNHH TDB SOLUTION**
- Email: `support@tdbsolution.com`
- Website: https://crm.tdbsolution.com
- Hotline: 1900 2026
