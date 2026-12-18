-- =====================================================================
-- LUMIERE BEAUTY - Lược đồ CSDL (MySQL 5.7+/8 hoặc MariaDB 10.4+)
-- Tất cả bảng nghiệp vụ dùng InnoDB, utf8mb4.
-- Tiền: số nguyên VND (INT UNSIGNED), không dùng float.
-- File này CHỈ tạo bảng trong CSDL đang chọn; bin/install.php tạo CSDL riêng
-- (mặc định beautyshop_lumiere) và không đụng tới CSDL khác.
-- =====================================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS newsletter_subscribers, search_logs, admin_logs, contacts, banners, articles, payment_events, payment_attempts,
    order_status_history, order_items, orders, coupons, product_models, product_skus,
    product_images, product_attributes, products, brands, categories, rate_limits,
    password_resets, users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------- Tài khoản
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    phone VARCHAR(20) NULL,
    address VARCHAR(255) NULL,
    role ENUM('customer','catalog_staff','order_staff','admin') NOT NULL DEFAULT 'customer',
    status ENUM('active','locked') NOT NULL DEFAULT 'active',
    -- tăng khi đổi mật khẩu/khóa/đổi quyền => vô hiệu các phiên đăng nhập cũ
    auth_version INT UNSIGNED NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,           -- chỉ lưu SHA-256 của token, không lưu token gốc
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reset_token (token_hash),
    KEY idx_reset_user (user_id),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bảng phụ: giới hạn tần suất (đăng nhập, chat AI, tạo thanh toán, quên mật khẩu, liên hệ)
CREATE TABLE rate_limits (
    bucket_key VARCHAR(120) NOT NULL PRIMARY KEY,
    window_start INT UNSIGNED NOT NULL,
    hits INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Catalog
CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parent_id INT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL,
    description VARCHAR(500) NULL,
    image VARCHAR(255) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_categories_slug (slug),
    KEY idx_categories_parent (parent_id, sort_order),
    CONSTRAINT fk_categories_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE brands (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL,
    logo VARCHAR(255) NULL,
    origin VARCHAR(60) NULL,
    description VARCHAR(1000) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_brands_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    category_id INT UNSIGNED NOT NULL,
    brand_id INT UNSIGNED NOT NULL,
    name VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    short_description VARCHAR(500) NULL,
    description TEXT NULL,
    ingredients TEXT NULL,
    usage_instructions TEXT NULL,
    warnings TEXT NULL,
    texture VARCHAR(40) NULL,
    source_url VARCHAR(500) NULL, -- nguồn thông tin/hình ảnh (trang chính hãng/nhà bán lẻ) khi nhập dữ liệu hãng thật
    status ENUM('active','inactive','discontinued') NOT NULL DEFAULT 'active',
    is_featured TINYINT(1) NOT NULL DEFAULT 0,
    sold_count INT UNSIGNED NOT NULL DEFAULT 0,
    search_text VARCHAR(1000) NOT NULL DEFAULT '',   -- tên + thương hiệu + danh mục không dấu
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_products_slug (slug),
    KEY idx_products_category (category_id, status),
    KEY idx_products_brand (brand_id, status),
    KEY idx_products_status_featured (status, is_featured),
    KEY idx_products_sold (status, sold_count),
    CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT,
    CONSTRAINT fk_products_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Thuộc tính để lọc và để AI/bộ gợi ý dùng: skin_type, concern, free_from, key_ingredient
CREATE TABLE product_attributes (
    product_id INT UNSIGNED NOT NULL,
    attr_key VARCHAR(30) NOT NULL,
    attr_value VARCHAR(60) NOT NULL,
    PRIMARY KEY (product_id, attr_key, attr_value),
    KEY idx_attr_lookup (attr_key, attr_value),
    CONSTRAINT fk_attr_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    path VARCHAR(255) NOT NULL,
    alt VARCHAR(200) NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_images_product (product_id, sort_order),
    CONSTRAINT fk_images_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- SKU / biến thể. Có hàng = stock_on_hand - stock_reserved > 0
CREATE TABLE product_skus (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    sku_code VARCHAR(60) NOT NULL,
    variant_name VARCHAR(80) NOT NULL DEFAULT 'Mặc định',
    price INT UNSIGNED NOT NULL,
    compare_at_price INT UNSIGNED NULL,
    stock_on_hand INT NOT NULL DEFAULT 0,
    stock_reserved INT NOT NULL DEFAULT 0,
    image_id INT UNSIGNED NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sku_code (sku_code),
    KEY idx_skus_product (product_id, status, sort_order),
    KEY idx_skus_price (price),
    CONSTRAINT fk_skus_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    CONSTRAINT fk_skus_image FOREIGN KEY (image_id) REFERENCES product_images(id) ON DELETE SET NULL,
    CONSTRAINT chk_sku_stock CHECK (stock_on_hand >= 0 AND stock_reserved >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tài nguyên 3D (GLB) gắn với sản phẩm
CREATE TABLE product_models (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    glb_path VARCHAR(255) NOT NULL,
    poster_path VARCHAR(255) NULL,
    file_size INT UNSIGNED NOT NULL DEFAULT 0,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,          -- bật viewer 3D trong trang chi tiết
    show_in_showcase TINYINT(1) NOT NULL DEFAULT 0,    -- xuất hiện ở khu trưng bày trang chủ
    showcase_order INT NOT NULL DEFAULT 0,
    yaw_deg SMALLINT NOT NULL DEFAULT 0,               -- góc nhìn ban đầu (xoay ngang)
    pitch_deg SMALLINT NOT NULL DEFAULT 8,             -- góc nhìn ban đầu (nghiêng)
    zoom DECIMAL(4,2) NOT NULL DEFAULT 1.00,           -- 0.6 - 1.8
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_models_product (product_id),
    KEY idx_models_showcase (show_in_showcase, showcase_order),
    CONSTRAINT fk_models_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coupons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(40) NOT NULL,
    description VARCHAR(200) NULL,
    type ENUM('percent','fixed') NOT NULL,
    value INT UNSIGNED NOT NULL,
    min_subtotal INT UNSIGNED NOT NULL DEFAULT 0,
    max_discount INT UNSIGNED NULL,
    usage_limit INT UNSIGNED NULL,
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_coupons_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Đơn hàng
CREATE TABLE orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_code VARCHAR(20) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    status ENUM('awaiting_payment','pending','confirmed','shipping','completed','cancelled','expired') NOT NULL,
    payment_method ENUM('cod','online') NOT NULL,
    payment_status ENUM('unpaid','pending','paid','failed','refund_pending','refunded','needs_review') NOT NULL DEFAULT 'unpaid',
    -- trạng thái tồn kho của đơn: chống trừ/hoàn kho 2 lần
    stock_state ENUM('reserved','committed','released') NOT NULL,
    subtotal INT UNSIGNED NOT NULL,
    discount_total INT UNSIGNED NOT NULL DEFAULT 0,
    shipping_fee INT UNSIGNED NOT NULL DEFAULT 0,
    grand_total INT UNSIGNED NOT NULL,
    coupon_id INT UNSIGNED NULL,
    coupon_code VARCHAR(40) NULL,
    recipient_name VARCHAR(120) NOT NULL,
    recipient_phone VARCHAR(20) NOT NULL,
    address_line VARCHAR(255) NOT NULL,
    ward VARCHAR(100) NULL,
    district VARCHAR(100) NULL,
    province VARCHAR(100) NOT NULL,
    note VARCHAR(500) NULL,
    checkout_token CHAR(32) NOT NULL,                  -- chống tạo đơn lặp khi bấm nhiều lần
    is_test TINYINT(1) NOT NULL DEFAULT 0,             -- 1 = dữ liệu thử nghiệm/demo, tách khỏi doanh thu thực
    environment VARCHAR(20) NOT NULL DEFAULT 'development',
    reserved_until DATETIME NULL,
    paid_at DATETIME NULL,
    cancelled_at DATETIME NULL,
    cancel_reason VARCHAR(255) NULL,
    completed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_orders_code (order_code),
    UNIQUE KEY uq_orders_checkout (user_id, checkout_token),
    KEY idx_orders_user (user_id, created_at),
    KEY idx_orders_status (status, created_at),
    KEY idx_orders_expiry (status, reserved_until),
    KEY idx_orders_payment_status (payment_status),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_orders_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ảnh chụp thông tin tại thời điểm đặt: tên, SKU, đơn giá
CREATE TABLE order_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    sku_id INT UNSIGNED NOT NULL,
    product_name VARCHAR(200) NOT NULL,
    variant_name VARCHAR(80) NOT NULL,
    sku_code VARCHAR(60) NOT NULL,
    unit_price INT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    line_total INT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NULL,
    KEY idx_items_order (order_id),
    KEY idx_items_sku (sku_id),
    KEY idx_items_product (product_id),
    CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_items_sku FOREIGN KEY (sku_id) REFERENCES product_skus(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE order_status_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    from_status VARCHAR(30) NULL,
    to_status VARCHAR(30) NOT NULL,
    actor_type ENUM('customer','staff','system','gateway') NOT NULL,
    actor_id INT UNSIGNED NULL,
    note VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_history_order (order_id, id),
    CONSTRAINT fk_history_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Thanh toán
-- Mỗi lần khách bấm thanh toán = 1 attempt với mã giao dịch merchant riêng (txn_ref)
CREATE TABLE payment_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id INT UNSIGNED NOT NULL,
    gateway VARCHAR(20) NOT NULL,                       -- mock | vnpay
    environment ENUM('mock','sandbox','production') NOT NULL,
    txn_ref VARCHAR(64) NOT NULL,
    amount INT UNSIGNED NOT NULL,                       -- VND nguyên
    currency CHAR(3) NOT NULL DEFAULT 'VND',
    status ENUM('created','pending','succeeded','failed','cancelled','expired') NOT NULL DEFAULT 'created',
    needs_review TINYINT(1) NOT NULL DEFAULT 0,
    review_note VARCHAR(500) NULL,
    gateway_txn_no VARCHAR(64) NULL,
    bank_code VARCHAR(30) NULL,
    response_code VARCHAR(10) NULL,
    transaction_status VARCHAR(10) NULL,
    pay_date VARCHAR(14) NULL,
    gateway_create_date VARCHAR(14) NULL,               -- vnp_CreateDate gửi đi, dùng cho querydr
    client_ip VARCHAR(45) NULL,
    expires_at DATETIME NOT NULL,
    completed_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_attempt_txn (txn_ref),
    KEY idx_attempt_order (order_id),
    KEY idx_attempt_status (status, expires_at),
    KEY idx_attempt_review (needs_review),
    CONSTRAINT fk_attempt_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Nhật ký mọi thông báo/kết quả từ cổng (IPN, Return, truy vấn, mock, đối soát tay)
CREATE TABLE payment_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id INT UNSIGNED NULL,
    gateway VARCHAR(20) NOT NULL,
    txn_ref VARCHAR(64) NULL,
    source ENUM('ipn','return','query','mock','admin','system') NOT NULL,
    signature_valid TINYINT(1) NULL,
    outcome VARCHAR(40) NOT NULL,
    message VARCHAR(500) NULL,
    payload TEXT NULL,                                  -- đã loại bỏ chữ ký/bí mật
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_events_attempt (attempt_id, id),
    KEY idx_events_txn (txn_ref),
    CONSTRAINT fk_events_attempt FOREIGN KEY (attempt_id) REFERENCES payment_attempts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Nội dung
CREATE TABLE articles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    slug VARCHAR(220) NOT NULL,
    topic VARCHAR(60) NULL,
    excerpt VARCHAR(500) NULL,
    content MEDIUMTEXT NOT NULL,                        -- văn bản thuần (## tiêu đề, - gạch đầu dòng), không lưu HTML
    cover_image VARCHAR(255) NULL,
    author_id INT UNSIGNED NULL,
    status ENUM('draft','published') NOT NULL DEFAULT 'draft',
    published_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_articles_slug (slug),
    KEY idx_articles_status (status, published_at),
    CONSTRAINT fk_articles_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE banners (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    subtitle VARCHAR(255) NULL,
    image VARCHAR(255) NOT NULL,
    link_url VARCHAR(255) NULL,
    cta_label VARCHAR(40) NULL,
    show_text TINYINT(1) NOT NULL DEFAULT 0, -- 1 = ảnh không có chữ, website tự in tiêu đề/mô tả lên ảnh
    position ENUM('hero','side','promo','campaign','event','brand') NOT NULL DEFAULT 'hero',
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    starts_at DATETIME NULL,
    ends_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_banners_position (position, is_active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contacts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(20) NULL,
    subject VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    status ENUM('new','processing','resolved') NOT NULL DEFAULT 'new',
    handled_by INT UNSIGNED NULL,
    staff_note VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_contacts_status (status, created_at),
    CONSTRAINT fk_contacts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_contacts_staff FOREIGN KEY (handled_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    entity_type VARCHAR(40) NULL,
    entity_id INT UNSIGNED NULL,
    details TEXT NULL,
    ip VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_logs_created (created_at),
    KEY idx_logs_entity (entity_type, entity_id),
    KEY idx_logs_user (user_id),
    CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Từ khóa tìm kiếm (thống kê "Xu hướng tìm kiếm")
-- Chỉ lưu từ khóa đã chuẩn hóa (chữ thường) của lượt tìm có kết quả; không lưu IP hay user_id.
CREATE TABLE IF NOT EXISTS search_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    term VARCHAR(60) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_search_logs_term (created_at, term)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------- Đăng ký nhận tin (footer)
CREATE TABLE IF NOT EXISTS newsletter_subscribers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_newsletter_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
