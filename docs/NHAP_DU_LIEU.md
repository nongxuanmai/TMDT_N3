# Nhập gói dữ liệu (lumiere-import-v1)

Đặc tả đầy đủ các trường + yêu cầu ảnh nằm trong `docs/PROMPT_CHATGPT_DU_LIEU.md` (đó cũng là prompt gửi ChatGPT).
Gói mẫu nhỏ, nhập được ngay: `docs/mau_goi_du_lieu/`.

## Lệnh

Dữ liệu hãng thật (JSON có link ảnh `url` / `*_url`): tải ảnh trước rồi mới nhập.

```
C:\xampp\php\php.exe bin\fetch_images.php <thư-mục-gói>                 # tải ảnh còn thiếu; link lỗi ghi vào fetch_report.txt
C:\xampp\php\php.exe bin\import_data.php <thư-mục-gói> --hide-demo      # lần đầu: nhập + ẩn 30 sản phẩm demo hư cấu

cd C:\xampp\htdocs\beautyshop
C:\xampp\php\php.exe bin\import_data.php <thư-mục-gói> --dry-run      # chỉ kiểm tra, không ghi gì
C:\xampp\php\php.exe bin\import_data.php <thư-mục-gói>                # kiểm tra + nhập
C:\xampp\php\php.exe bin\import_data.php dot-0 dot-1 dot-2           # nhiều gói, nhập theo thứ tự
C:\xampp\php\php.exe bin\import_data.php dot-1 --replace-catalog     # SP không có trong gói -> inactive
C:\xampp\php\php.exe bin\import_data.php dot-1 --allow-missing-images
```

File `.zip` cần PHP bật `extension=zip` (trong `C:\xampp\php\php.ini`); nếu chưa bật, giải nén rồi truyền thư mục.

## Cách trình nhập xử lý

| Tình huống | Xử lý |
|---|---|
| Gói có lỗi (sai kiểu, thiếu trường, ảnh giả, đường dẫn `..`) | Từ chối **toàn bộ** gói, in danh sách lỗi theo `file[vị trí] (slug): trường` |
| Slug / sku_code / mã giảm giá đã có | Cập nhật bản ghi đó (upsert) → chạy lại cùng gói không sinh bản trùng |
| sku_code đã thuộc sản phẩm khác | Báo lỗi (không "cướp" SKU của sản phẩm khác) |
| SKU cũ không còn trong gói | Chuyển `inactive` (không xóa vì đơn hàng cũ tham chiếu) |
| Ảnh sản phẩm | Bộ ảnh trong gói thay bộ ảnh cũ của sản phẩm đó |
| Banner | Banner trong gói thay banner cùng vị trí (banner cũ chỉ bị tắt) |
| `--hide-demo` | Ẩn 30 sản phẩm demo của seed (SKU mã LB...), tắt banner trỏ tới chúng, ẩn thương hiệu không còn sản phẩm. Giữ sản phẩm tâm điểm 3D (HOME_SPOTLIGHT) |
| `--replace-catalog` | Sản phẩm không có trong gói → `inactive`, trừ sản phẩm có mô hình 3D |
| `source_url` của sản phẩm | Lưu vào CSDL, trang sản phẩm hiện dòng "Nguồn thông tin & hình ảnh: <tên miền>" |
| Ảnh | Chỉ nhận JPEG/PNG/WebP thật (kiểm tra nội dung file), ≤ 5 MB; chép vào `public/media/import/` với tên có hash nội dung |
| Banner `text_in_image: false` (mặc định) | Website tự in tiêu đề/mô tả lên ảnh (tránh chữ tiếng Việt sai dấu do AI vẽ) |

Toàn bộ phần ghi CSDL chạy trong một transaction: lỗi giữa chừng thì không ghi gì.
