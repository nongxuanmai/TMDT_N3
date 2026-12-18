# Mô hình 3D: xuất từ Blender và thay mô hình mẫu

Website dùng **GLB (glTF 2.0 binary)**, hiển thị bằng Three.js. File `.blend` là tài liệu nguồn của nhóm, **không** upload lên web.

## Mô hình thật của nhóm đã tích hợp

`son.glb` (thư mục `D:\PTUD TMDT`, xuất bằng gltfpack) là bộ 3 thỏi son họa tiết nổi. Nhóm đã tích hợp file này:
- Bản gốc: **36,3 MB**, khoảng **4,9 triệu tam giác**, texture 2K, nén `EXT_meshopt_compression`. File này vượt giới hạn upload 15 MB và quá nặng cho điện thoại.
- Bản dùng trên web: `public/models/son-velvet.glb`, **1,22 MB**, giảm còn khoảng 3% số tam giác, texture 1024px WebP, vẫn nén meshopt. Bản này gắn cho sản phẩm **"Son thỏi lì Velvet Matte"**, góc xoay ban đầu −60°, và là mục số 1 trong khu trưng bày, tức hiện ở **banner 3D trang chủ**. Poster: `public/models/posters/son-velvet.png`.
- Viewer đã được bổ sung **MeshoptDecoder**, nên mở được trực tiếp các file từ gltfpack, gltf-transform hoặc Tripo.
- File gốc `son.glb` của nhóm được giữ nguyên, không bị sửa.

### Tối ưu mô hình lớn (AI-generated / scan / Blender nặng)
Dùng gltf-transform (Node, chỉ để xử lý file, không liên quan backend):
```bash
npx @gltf-transform/cli@4.5.1 optimize son.glb son-web.glb \
  --compress meshopt --simplify true --simplify-ratio 0.03 --simplify-error 0.001 \
  --texture-compress webp --texture-size 1024
```
Tăng `--simplify-ratio` (vd 0.08) nếu thấy chi tiết bị mất. Sau khi tối ưu, upload file mới trong admin như hướng dẫn bên dưới.

## Các mô hình mẫu hiện có (cần thay)

`public/models/*.glb` gồm serum-blush, serum-amber, jar-ivory, jar-rose, lipstick (đang gắn cho "Son dưỡng Glow Tint"), tube-sun, pump-grapefruit. Đây là **mô hình mẫu do nhóm tự tạo bằng script** `tools/make_models.py`: dựng hình tròn xoay nhiều vật liệu PBR (kính, dung dịch, kim loại, nhãn có texture), không dùng tài nguyên có bản quyền. Poster PNG (`public/models/posters/`) được render từ chính các mô hình đó. Hãy thay bằng mô hình Blender thật của nhóm.

## Quy ước để thay mô hình mà **không cần sửa code**

| Quy ước | Giá trị |
|---|---|
| Trục | Blender Z-up được exporter tự chuyển sang glTF **+Y up** (giữ mặc định "+Y Up") |
| Mặt trước sản phẩm (nhãn) | Trong Blender quay về **−Y** (nhìn thấy ở Front View, phím Numpad 1). Sau khi xuất, mặt này nhìn về **+Z** và hướng về phía camera |
| Gốc tọa độ | Tâm **đáy** sản phẩm (đặt sản phẩm đứng trên mặt phẳng Z=0) |
| Kích thước | Đơn vị mét, kích thước thật (vd chai 30ml cao khoảng 0.1 m). Viewer **tự chuẩn hóa** kích thước và căn giữa theo khối bao, nên tỉ lệ khác vẫn hiển thị đúng |
| Góc nhìn ban đầu, zoom | Chỉnh trong admin (yaw/pitch/zoom), không cần xoay lại trong Blender |

## Chuẩn bị trong Blender (≥ 3.6/4.x)

1. **Apply transform:** chọn mọi object → `Ctrl+A` → *All Transforms*. Scale phải là 1, rotation là 0.
2. **Căn gốc:** đặt 3D cursor tại tâm đáy (`Shift+S` → *Cursor to Selected* trên mặt đáy), sau đó `Object → Set Origin → Origin to 3D Cursor`, rồi đưa object về (0,0,0).
3. **Gộp và đặt tên:** đặt tên rõ cho từng phần (Thân chai, Nắp, Nhãn…). Có thể giữ nhiều object, mỗi object một vật liệu.
4. **Vật liệu:** dùng *Principled BSDF*. Base Color, Metallic, Roughness, Normal Map và Alpha (kính dùng Alpha Blend) đều được glTF hỗ trợ. Không dùng node phức tạp (procedural noise…) vì exporter không xuất được; hãy **bake** thành texture.
5. **Texture:** PNG/JPG tối đa **2048×2048** (khuyến nghị 1024 cho web). Nhãn sản phẩm nên là một texture riêng.
6. **Tối ưu polygon:** mỗi sản phẩm nên dưới **50.000 tam giác**. Dùng *Decimate* nếu mô hình quá dày, xóa mặt khuất bên trong, dùng Shade Smooth với Auto Smooth thay vì tăng lưới.
7. **Dung lượng:** GLB phải ≤ **15 MB** (giới hạn upload). Khuyến nghị dưới 3 MB để tải nhanh trên điện thoại.

## Xuất GLB

`File → Export → glTF 2.0 (.glb/.gltf)`:
- **Format: glTF Binary (.glb)**. Website **từ chối .gltf rời** và GLB có tham chiếu file ngoài, để tránh đường dẫn phụ thuộc.
- Include: *Selected Objects* (nếu chỉ chọn sản phẩm), bỏ Cameras và Lights.
- Transform: **+Y Up** (bật).
- Data → Mesh: Apply Modifiers, UVs, Normals; Material: Export; Images: Automatic.
- (Tùy chọn) Compression: *không bật Draco*, vì viewer chưa nạp bộ giải nén Draco (upload sẽ bị từ chối kèm thông báo). Nén **meshopt** (gltfpack hoặc gltf-transform) thì được hỗ trợ.

## Thay mô hình trên website

1. Đăng nhập tài khoản có quyền catalog → **Sản phẩm** → chọn sản phẩm → mục **Mô hình 3D (GLB)**.
2. Chọn file `.glb`: mô hình được **xem trước ngay** bên phải (trên trình duyệt, chưa upload).
3. Tải lên ảnh **poster** (PNG/JPG/WEBP) chụp đúng góc mặc định. Ảnh này hiển thị trước khi tải mô hình, khi lỗi, hoặc khi thiết bị không hỗ trợ WebGL.
4. Chỉnh góc xoay (yaw), góc nghiêng (pitch), zoom, bật/tắt viewer và "Hiện trong khu trưng bày", rồi **Lưu**.
5. Thứ tự sản phẩm trong khu trưng bày trang chủ chỉnh tại **Trưng bày 3D**: mục số 1 hiện ở banner chính, mục số 2 ở khu xoay theo cuộn.

Server kiểm tra file: header `glTF`, version 2, độ dài khai báo khớp kích thước file, chunk JSON/BIN hợp lệ, `asset.version = 2.0`, có mesh, không có buffer hay ảnh trỏ ra ngoài, số mesh/material/texture trong giới hạn. File được đặt tên ngẫu nhiên và lưu ở `public/uploads/models/` (thư mục này không cho thực thi PHP).

## Mẹo chụp poster
Có thể dùng script `tools/poster_render.html.txt`: chép thành `public/_poster_render.html`, mở `?m=<tên file không đuôi>` (với GLB trong `public/models`), chụp vùng 800×800 nền trong suốt, rồi **xóa file** đó khỏi `public` sau khi dùng.

## Sân khấu 3D giữa trang chủ (Veloria)

- Bản gốc: `C:\xampp\htdocs\mô hình 3d\veloria.glb` (Tripo, **30,7 MB**, ~4,8 triệu tam giác, texture 4K). Bản gốc giữ nguyên, không sửa.
- Bản web: `public/models/veloria.glb`, **1,57 MB** (simplify 4%, texture 2048px WebP, nén meshopt):
  ```
  npx @gltf-transform/cli@4.5.1 optimize veloria.glb veloria-web.glb --compress meshopt \
    --simplify true --simplify-ratio 0.04 --simplify-error 0.0005 --texture-compress webp --texture-size 2048
  ```
- Gắn với sản phẩm **"Son thỏi Veloria Luxury Lipstick"** (thương hiệu Veloria Beauty), góc ban đầu −55° để mặt chữ VELORIA hướng ra trước.
- Khu "sân khấu" lấy sản phẩm theo `HOME_SPOTLIGHT` trong `.env` (slug sản phẩm có mô hình 3D đang bật). Đổi slug là đổi sản phẩm trưng bày, không cần sửa code.
- Viewer chạy chế độ `stage`: màn xoay giới thiệu khi xuất hiện, tự xoay chậm, lơ lửng nhẹ, ánh sáng viền vàng; kéo/vuốt ngang để xoay, vuốt dọc vẫn cuộn trang. Người dùng bật "giảm chuyển động" thì tắt các hiệu ứng này.
- Ảnh nền sân khấu `public/media/stage/veloria-backdrop.jpg`: từ ảnh gốc của nhóm, tách nền thỏi son và nắp (rembg) rồi lấp vùng trống (OpenCV inpaint) và làm mờ. Ảnh sản phẩm `media/products/veloria-luxury-lipstick*.webp` là ảnh render từ chính mô hình 3D; ảnh thứ 3 là ảnh gốc.
