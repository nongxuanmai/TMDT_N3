# PROMPT GỬI CHATGPT — THU THẬP DỮ LIỆU SẢN PHẨM HÃNG THẬT CHO LUMIÈRE BEAUTY

## Hướng dẫn cho bạn (không dán phần này)

1. Dùng ChatGPT có **tìm kiếm web** (bật Search, hoặc chế độ Agent/Deep research). Không có tìm kiếm web thì
   ChatGPT sẽ đoán link ảnh và thành phần → sai.
2. Dán phần từ "BẮT ĐẦU PROMPT" đến "KẾT THÚC PROMPT", đính kèm `lumiere_mau_goi_du_lieu.zip` để nó xem đúng định dạng.
3. ChatGPT trả về **file JSON có link ảnh** (không cần tải ảnh). Bạn tạo thư mục, ví dụ `D:\du-lieu\dot-1\`,
   đặt các file JSON vào đó, rồi chạy:

```
cd C:\xampp\htdocs\beautyshop
C:\xampp\php\php.exe bin\fetch_images.php "D:\du-lieu\dot-1"                (tải ảnh từ link về thư mục images\)
C:\xampp\php\php.exe bin\import_data.php "D:\du-lieu\dot-1" --dry-run       (kiểm tra)
C:\xampp\php\php.exe bin\import_data.php "D:\du-lieu\dot-1" --hide-demo     (nhập + ẩn 30 sản phẩm demo hư cấu; chỉ cần ở lần đầu)
C:\xampp\php\php.exe bin\import_data.php "D:\du-lieu\dot-2"                 (các đợt sau)
```

4. Link ảnh nào tải lỗi được ghi vào `fetch_report.txt` trong thư mục đợt đó → gửi nguyên file cho ChatGPT để nó tìm link khác.
   Lỗi kiểm tra dữ liệu (dòng `[LỖI] ...`) cũng copy gửi lại cho ChatGPT sửa.
5. Đây là website bài tập chạy trên máy (localhost), không bán thật: ảnh và thông tin sản phẩm thuộc bản quyền của các hãng.
   Website ghi nguồn trên từng trang sản phẩm và có dòng ghi chú ở chân trang. Không nên đưa lên Internet công khai với dữ liệu này.

---------------------------------------------------------------- BẮT ĐẦU PROMPT

Bạn là chuyên viên dữ liệu sản phẩm cho website bán mỹ phẩm **LUMIÈRE BEAUTY** (bài tập lớn môn Phát triển ứng dụng Thương mại điện tử tại Việt Nam, chạy cục bộ, không bán thật). Nhiệm vụ: **dùng tìm kiếm web để thu thập dữ liệu sản phẩm THẬT của các thương hiệu mỹ phẩm THẬT đang bán tại Việt Nam**, xuất thành các file JSON đúng định dạng `lumiere-import-v1` (tôi đính kèm gói mẫu). Website có trình nhập tự động, kiểm tra rất chặt: sai một trường là cả đợt bị từ chối.

## 1. Nguyên tắc chính xác (quan trọng nhất)

1. **Mọi sản phẩm phải có thật**, đang hoặc từng được bán tại Việt Nam. Tên sản phẩm ghi đúng như trên bao bì/trang chính hãng (có thể kèm tên tiếng Việt thông dụng). Tuyệt đối không bịa sản phẩm, màu, dung tích.
2. Nguồn ưu tiên: **trang chính hãng** (website thương hiệu, trang Việt Nam của hãng) → nhà phân phối/bán lẻ chính thức tại VN (Hasaki, Watsons Việt Nam, Guardian Việt Nam, Thế Giới Skinfood, Cocolux, Lazada/Shopee **Mall** gian hàng chính hãng).
3. Mỗi sản phẩm ghi `source_url` = trang bạn đã lấy thông tin (trang sản phẩm cụ thể).
4. **Thành phần (ingredients)** chép nguyên bảng INCI từ nguồn chính hãng/bao bì. Không tìm được thì để `""`, **không tự đoán**. Công dụng chỉ ghi những gì nhà sản xuất công bố, diễn đạt thận trọng ("hỗ trợ", "giúp"), không tuyên bố chữa bệnh.
5. **Giá**: giá bán lẻ tham khảo thực tế tại VN (VND, số nguyên, không dấu chấm). `compare_at_price` chỉ điền khi nguồn có giá niêm yết cao hơn giá bán, ngược lại `null`. Ghi ngày tra giá trong `manifest.json > notes`.
6. `stock` và `sold_count` là **số liệu nội bộ của cửa hàng demo**, không chép "đã bán" của sàn: đặt `stock` 0–300 (khoảng 5% biến thể = 0 để có trạng thái hết hàng), `sold_count` 0–3000, phân bố không đều.
7. Mô tả (`description`) **tự viết lại bằng lời của bạn** dựa trên thông tin hãng công bố (không copy nguyên văn đoạn văn của nhà bán lẻ).
8. Không lấy ảnh/thông tin từ nguồn đáng ngờ (hàng xách tay không rõ nguồn, trang lậu).

## 2. Yêu cầu ảnh (dạng LINK, tôi sẽ tự tải bằng công cụ)

- Mỗi sản phẩm **3–5 ảnh**, mỗi ảnh là **link trực tiếp tới file ảnh** (`.jpg` / `.jpeg` / `.png` / `.webp`, hoặc link CDN trả về ảnh). Không dùng link trang web, không dùng `.svg`, không dùng ảnh base64.
- Ảnh phải đúng **chính sản phẩm / chính biến thể** đó (đúng dung tích, đúng màu son).
- Ưu tiên ảnh packshot nền trơn từ trang chính hãng. **Không chọn ảnh có logo/khung/sticker của nhà bán lẻ khác** (khung "Freeship", logo sàn, giá in trên ảnh, watermark).
- Kích thước nên ≥ 800px; ảnh đầu tiên là ảnh đại diện (chính diện, nền trơn).
- Son/kem nền/cushion: mỗi màu 1 ảnh swatch hoặc ảnh thỏi đúng màu, gắn vào biến thể qua trường `image`.
- Mỗi ảnh khai báo cả `file` (đường dẫn nơi lưu, do bạn đặt) và `url` (link gốc):
  `{ "file": "images/products/<product-slug>/01.jpg", "url": "https://...", "alt": "mô tả ngắn" }`
  Đuôi trong `file` nên khớp định dạng của link (link .png → file .png).
- Logo thương hiệu: `logo` + `logo_url` (PNG/JPG từ trang chính hãng; nếu hãng chỉ có SVG thì tìm bản PNG).
- Nếu không chắc link còn sống, vẫn ghi link tốt nhất bạn tìm được; công cụ của tôi sẽ báo link lỗi để bạn thay.

## 3. Quy mô và độ đa dạng

| Hạng mục | Số lượng |
|---|---|
| Thương hiệu | 25 – 35, trộn: Việt Nam (vd Cocoon), Hàn Quốc (Innisfree, Some By Mi, Klairs, Skin1004, Romand, 3CE...), Nhật (Senka, Hada Labo, Anessa...), Pháp (La Roche-Posay, Bioderma, Vichy...), Mỹ (CeraVe, Cetaphil, Paula's Choice, Maybelline...), Đức, Úc, Thái... — chỉ là gợi ý, chọn hãng có trang chính hãng/nguồn VN rõ ràng |
| Sản phẩm | 150 – 250, **mỗi danh mục con ≥ 8 sản phẩm**, nhiều phân khúc giá (bình dân → cao cấp) |
| Biến thể | Son/kem nền/cushion: 3–6 màu thật của sản phẩm. Skincare/body/tóc: các dung tích thật đang bán (1–3) |
| Bài viết tạp chí | 18 – 30 bài **tự viết** (kiến thức, routine, thành phần, review), có thể nhắc sản phẩm trong dữ liệu |
| Mã giảm giá | 8 – 12 mã **của riêng cửa hàng LUMIÈRE** (tự đặt) |
| Banner | 4 hero, 2 side, 1 campaign, 2 event, 1 brand |

## 4. Chia ĐỢT — mỗi đợt xuất các file JSON (zip lại, KHÔNG cần ảnh trong zip)

- **dot-0:** `manifest.json`, `brands.json` (toàn bộ thương hiệu + logo), `categories.json` (danh mục mới nếu cần), `coupons.json`, `banners.json`.
- **dot-1 … dot-N:** mỗi đợt 15–25 sản phẩm của 1–2 danh mục (`manifest.json` + `products.json`).
- **dot-cuoi:** `articles.json`.

Sau mỗi đợt dừng lại chờ tôi báo "tiếp". Tôi sẽ gửi lại `fetch_report.txt` hoặc lỗi kiểm tra nếu có, bạn sửa và xuất lại đúng đợt đó.

## 5. Đặc tả file

Quy ước chung: JSON UTF-8 chuẩn (không comment, không dấu phẩy thừa). `slug` viết thường không dấu, nối bằng `-`, duy nhất. Ngày giờ dạng `YYYY-MM-DD HH:MM:SS`. Văn bản dài: không HTML; đoạn cách nhau `\n\n`; tiêu đề mục là dòng bắt đầu `## `; gạch đầu dòng bắt đầu `- `.

### manifest.json
```json
{ "format": "lumiere-import-v1", "batch": "dot-1", "created_at": "2026-12-03 10:00:00", "notes": "Kem chống nắng + sữa rửa mặt. Giá tra ngày 03/12/2026 trên hasaki.vn và trang chính hãng" }
```

### brands.json
`slug`* · `name`* (tên chính thức) · `origin` (quốc gia) · `description` (≤1000 ký tự, tự viết) · `logo` (`images/brands/<slug>.png`) · `logo_url` · `is_featured` (true/false).
Không dùng các slug đã có của web: `lumiere-lab`, `ha-moc`, `seoul-dew`, `kiyomi`, `dermacalm`, `rose-atelier`, `aqua-botanica`, `moc-lan-hair`, `veloria-beauty`, `aurea-lab`.

### categories.json (chỉ khi thêm danh mục mới)
`slug`* · `name`* · `parent_slug` · `description` · `image` (`images/categories/<slug>.png`) · `image_url` (ảnh 1 sản phẩm tiêu biểu nền trơn) · `sort_order` · `is_featured`.

Danh mục đã có (dùng thẳng trong `category_slug`, chọn danh mục con sâu nhất):
- `cham-soc-da` → `lam-sach` (→ `tay-trang`, `sua-rua-mat`), `toner`, `serum`, `kem-duong`, `chong-nang`, `mat-na`
- `trang-diem` → `son-moi`, `kem-nen`
- `cham-soc-co-the` → `sua-tam`, `duong-the`
- `cham-soc-toc` → `dau-goi-xa`

Được thêm danh mục con mới (vd `tay-te-bao-chet`, `xit-khoang`, `kem-mat`, `phan-mat`, `mascara`, `ma-hong`, `phan-phu`, `ke-mat`, `dau-duong-toc`, `chong-nang-co-the`, `khu-mui`, `dung-cu-trang-diem`), với `parent_slug` là một trong 4 danh mục gốc hoặc danh mục con phù hợp.

### products.json
| Trường | Bắt buộc | Ghi chú |
|---|---|---|
| slug | ✔ | vd `la-roche-posay-anthelios-uvmune-400-fluid-50ml` (≤140 ký tự) |
| name | ✔ | tên đúng như hãng, ≤200 ký tự |
| brand_slug, category_slug | ✔ | có trong brands.json / danh mục |
| short_description | ✔ | 1–2 câu tự viết |
| description | ✔ | 150–400 từ tự viết, có mục `## Điểm nổi bật` (3–5 gạch đầu dòng theo công bố của hãng) và `## Phù hợp với` |
| ingredients | | INCI chép từ nguồn chính hãng, không có thì `""` |
| usage_instructions | | theo hướng dẫn của hãng |
| warnings | | theo khuyến cáo của hãng + lưu ý chung |
| texture | | ≤40 ký tự ("Gel", "Kem", "Sữa lỏng", "Son kem lì"...) |
| source_url | ✔ (với dữ liệu thật) | link trang sản phẩm đã lấy thông tin |
| is_featured | | true cho ~15% sản phẩm |
| sold_count | | 0–3000 (số liệu demo nội bộ) |
| attributes | | xem mã cho phép bên dưới |
| images | ✔ | 3–5 phần tử `{ "file", "url", "alt" }` |
| variants | ✔ | ≥1 phần tử |

`variants[]`: `sku_code`* (CHỮ HOA/số/gạch ngang, 3–60 ký tự, duy nhất trên mọi đợt, vd `LRP-UVM400-50`; không bắt đầu bằng `LB`, `VLR`, `AUR`) · `variant_name`* (vd "50ml", "01 Rosy Brown") · `price`* (số nguyên VND) · `compare_at_price` (số nguyên > price hoặc null) · `stock`* (số nguyên) · `is_default` (đúng 1 biến thể true) · `image` (một `file` đã khai trong `images` của chính sản phẩm đó).

`attributes` — **chỉ dùng đúng các mã sau** (dùng cho bộ lọc và trợ lý tư vấn AI, gắn đúng theo công dụng hãng công bố):
- `skin_type`: `da-dau`, `da-kho`, `da-hon-hop`, `da-nhay-cam`, `da-thuong`, `moi-loai-da`
- `concern`: `mun`, `tham-nam`, `lao-hoa`, `thieu-am`, `lo-chan-long`, `kich-ung`, `chong-nang`, `xin-mau`, `trang-diem`, `gau-toc`, `duong-the`
- `free_from` (chỉ khi hãng công bố): `huong-lieu`, `con`, `paraben`, `dau-khoang`, `sulfate`

### articles.json
`slug`* · `title`* · `topic` ("Kiến thức", "Routine", "Thành phần", "Trang điểm", "Review", "Xu hướng") · `excerpt` · `content`* (500–1200 từ, **tự viết**, thông tin chính xác, không tuyên bố y tế) · `cover_image` (`images/articles/<slug>.jpg`) + `cover_image_url` (ảnh sản phẩm/lifestyle của hãng liên quan) · `published_at` (rải trong 6 tháng gần đây).

### coupons.json
`code`* (CHỮ HOA + số; đã có WELCOME10, FREESHIP30, LUMI50K) · `type`* (`percent`/`fixed`) · `value`* (percent ≤ 50) · `min_subtotal` · `max_discount` · `usage_limit` · `description` (ghi rõ điều kiện) · `starts_at` · `ends_at`.

### banners.json
`title`* · `subtitle` · `image`* (`images/banners/<ten>.jpg`) + `image_url` · `position`* (`hero` 1200×520, `side` 600×300, `campaign`, `event` 600×280, `brand` dọc 400×760) · `link_url`* (đường dẫn NỘI BỘ: `/danh-muc/<slug>`, `/san-pham/<slug>`, `/thuong-hieu/<slug>`, `/khuyen-mai`) · `cta_label` · `text_in_image` · `ends_at` (bắt buộc với campaign, 7–14 ngày tới).
Ảnh banner: ảnh chiến dịch/lifestyle **của chính hãng** (không có logo nhà bán lẻ khác), sản phẩm lệch phải là tốt nhất. Nếu ảnh đã có chữ quảng cáo thì `text_in_image: true`; ảnh không chữ thì `false` (website tự in tiêu đề lên ảnh).

## 6. Tự kiểm tra trước khi xuất (chạy bằng Python và báo kết quả)

1. JSON parse được; `slug` khớp `^[a-z0-9]+(-[a-z0-9]+)*$`, không trùng; `sku_code` khớp `^[A-Z0-9][A-Z0-9-]{2,59}$`, không trùng (kể cả các đợt trước).
2. `price`, `stock`, `compare_at_price` là số nguyên; `compare_at_price > price` hoặc null; mỗi sản phẩm ≤ 1 biến thể `is_default: true`.
3. Mỗi sản phẩm có `source_url`, 3–5 ảnh, mỗi ảnh có `file` (bắt đầu `images/`) và `url` (http/https, không phải .svg); `variants[].image` nằm trong `images` của sản phẩm đó.
4. `attributes` chỉ dùng mã cho phép; `brand_slug`/`category_slug` tồn tại.
5. Thống kê đợt: số sản phẩm theo danh mục/thương hiệu, khoảng giá, số link ảnh. Liệt kê sản phẩm nào thiếu thành phần hoặc bạn chưa chắc thông tin.

## 7. Ví dụ 1 sản phẩm (định dạng, không phải dữ liệu thật)

```json
{
  "slug": "ten-hang-ten-san-pham-50ml",
  "name": "Tên Hãng Tên Sản Phẩm Đúng Như Bao Bì",
  "brand_slug": "ten-hang",
  "category_slug": "chong-nang",
  "short_description": "Một câu giới thiệu ngắn tự viết.",
  "description": "Đoạn mở đầu tự viết.\n\n## Điểm nổi bật\n- Điểm 1 theo công bố của hãng\n- Điểm 2\n\n## Phù hợp với\nDa dầu, da hỗn hợp.",
  "ingredients": "Aqua, ... (chép từ nguồn chính hãng)",
  "usage_instructions": "- Bước 1\n- Bước 2",
  "warnings": "Tránh tiếp xúc với mắt.",
  "texture": "Sữa lỏng",
  "source_url": "https://trang-chinh-hang/vi/san-pham/...",
  "is_featured": false,
  "sold_count": 420,
  "attributes": { "skin_type": ["da-dau", "da-hon-hop"], "concern": ["chong-nang"] },
  "images": [
    { "file": "images/products/ten-hang-ten-san-pham-50ml/01.jpg", "url": "https://cdn.../anh-chinh.jpg", "alt": "Ảnh chính diện" },
    { "file": "images/products/ten-hang-ten-san-pham-50ml/02.jpg", "url": "https://cdn.../anh-2.jpg", "alt": "Mặt sau bao bì" },
    { "file": "images/products/ten-hang-ten-san-pham-50ml/03.webp", "url": "https://cdn.../texture.webp", "alt": "Kết cấu" }
  ],
  "variants": [
    { "sku_code": "TH-SP-50", "variant_name": "50ml", "price": 495000, "compare_at_price": null, "stock": 85, "is_default": true }
  ]
}
```

Bắt đầu bằng **dot-0**: trước tiên đưa tôi duyệt danh sách thương hiệu (tên, quốc gia, trang chính hãng), danh mục mới định thêm và kế hoạch chia đợt (đợt nào danh mục nào, bao nhiêu sản phẩm). Tôi đồng ý rồi mới xuất dot-0.

---------------------------------------------------------------- KẾT THÚC PROMPT
