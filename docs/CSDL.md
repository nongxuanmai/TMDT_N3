# Sơ đồ CSDL (beautyshop_lumiere)

Lược đồ đầy đủ ở `database/schema.sql`. Tất cả bảng dùng InnoDB và utf8mb4_unicode_ci; tiền là INT UNSIGNED (VND).

```mermaid
erDiagram
    users ||--o{ orders : "đặt"
    users ||--o{ password_resets : ""
    users ||--o{ admin_logs : "thực hiện"
    users ||--o{ articles : "viết"
    users ||--o{ contacts : "gửi/xử lý"
    categories ||--o{ categories : "cha-con"
    categories ||--o{ products : ""
    brands ||--o{ products : ""
    products ||--o{ product_skus : "biến thể"
    products ||--o{ product_images : ""
    products ||--o{ product_attributes : ""
    products ||--o| product_models : "GLB 3D"
    product_images |o--o{ product_skus : "ảnh theo SKU"
    coupons |o--o{ orders : ""
    orders ||--|{ order_items : ""
    product_skus ||--o{ order_items : ""
    orders ||--o{ order_status_history : ""
    orders ||--o{ payment_attempts : "nhiều lần thử"
    payment_attempts ||--o{ payment_events : "IPN/return/query/mock"

    users { int id PK; varchar email UK; varchar password_hash; enum role; enum status; int auth_version }
    products { int id PK; int category_id FK; int brand_id FK; varchar slug UK; enum status; text ingredients; text warnings; int sold_count }
    product_skus { int id PK; int product_id FK; varchar sku_code UK; int price; int compare_at_price; int stock_on_hand; int stock_reserved; int image_id FK }
    product_models { int id PK; int product_id FK_UK; varchar glb_path; varchar poster_path; bool is_enabled; bool show_in_showcase; int showcase_order; smallint yaw_deg; smallint pitch_deg; decimal zoom }
    orders { int id PK; varchar order_code UK; int user_id FK; enum status; enum payment_status; enum stock_state; int grand_total; char checkout_token; bool is_test; datetime reserved_until }
    order_items { int id PK; int order_id FK; int sku_id FK; varchar product_name; varchar sku_code; int unit_price; int quantity }
    payment_attempts { int id PK; int order_id FK; varchar gateway; enum environment; varchar txn_ref UK; int amount; enum status; bool needs_review }
    payment_events { int id PK; int attempt_id FK; enum source; bool signature_valid; varchar outcome; text payload }
```

## Chỉ mục chính

| Bảng | Chỉ mục | Phục vụ |
|---|---|---|
| products | `uq_products_slug`, `(category_id,status)`, `(brand_id,status)`, `(status,sold_count)` | Trang chi tiết, lọc, sắp xếp bán chạy |
| product_attributes | PK `(product_id,attr_key,attr_value)`, `(attr_key,attr_value)` | Bộ lọc loại da, vấn đề da, không chứa |
| product_skus | `uq_sku_code`, `(product_id,status,sort_order)`, `(price)` | Giá, tồn kho theo SKU |
| orders | `uq_orders_code`, `uq_orders_checkout(user_id,checkout_token)`, `(status,reserved_until)`, `(user_id,created_at)` | Chống trùng đơn, quét hết hạn, lịch sử của khách |
| payment_attempts | `uq_attempt_txn(txn_ref)`, `(status,expires_at)`, `(needs_review)` | Tra cứu IPN, đối soát |
| payment_events | `(attempt_id,id)`, `(txn_ref)` | Nhật ký thanh toán |
| admin_logs | `(created_at)`, `(entity_type,entity_id)` | Nhật ký thao tác |

## Ràng buộc đáng chú ý

- `order_items.sku_id` dùng `ON DELETE RESTRICT`: SKU hoặc sản phẩm đã có trong đơn không xóa được, admin chỉ có thể ẩn hoặc chuyển sang "Ngừng bán".
- `chk_sku_stock`: tồn kho và số giữ hàng không được âm (MariaDB 10.4+/MySQL 8.0.16+ có kiểm tra ràng buộc này).
- `orders.is_test` cùng `payment_attempts.environment` (mock/sandbox/production) giúp tách dữ liệu thử nghiệm khỏi doanh thu thực.
