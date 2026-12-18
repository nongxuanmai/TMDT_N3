<?php
namespace App\Services;

use App\Core\App;
use App\Core\ValidationException;

/**
 * Upload an toàn (Khánh: ảnh/GLB sản phẩm).
 *  - Giới hạn dung lượng, kiểm tra nội dung thật (finfo + getimagesize / cấu trúc GLB), không tin đuôi file.
 *  - Tên file ngẫu nhiên + đuôi cố định theo loại đã kiểm tra.
 *  - Lưu trong public/uploads, nơi .htaccess chặn thực thi PHP và chỉ cho phép đuôi ảnh/GLB.
 *  - Không nhận SVG (có thể chứa script), không nhận .gltf có file phụ thuộc bên ngoài.
 */
final class UploadService
{
    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public static function image(array $file, string $folder): string
    {
        self::checkUploadError($file);
        $max = (int) App::config('uploads.image_max_bytes');
        if ($file['size'] > $max) {
            throw new ValidationException('Ảnh vượt quá ' . round($max / 1048576, 1) . ' MB.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        $info = @getimagesize($file['tmp_name']);
        if (!isset(self::IMAGE_TYPES[$mime]) || !$info || $info[0] < 10 || $info[1] < 10 || $info[0] > 6000 || $info[1] > 6000) {
            throw new ValidationException('Chỉ nhận ảnh JPG, PNG hoặc WEBP hợp lệ (tối đa 6000px).');
        }
        return self::store($file['tmp_name'], $folder, self::IMAGE_TYPES[$mime]);
    }

    public static function glb(array $file): string
    {
        self::checkUploadError($file);
        $max = (int) App::config('uploads.model_max_bytes');
        if ($file['size'] > $max) {
            throw new ValidationException('Mô hình vượt quá ' . round($max / 1048576) . ' MB. Hãy giảm polygon/texture (xem docs/BLENDER_3D.md).');
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if ($ext === 'gltf') {
            throw new ValidationException('Chỉ nhận GLB tự chứa tài nguyên. Trong Blender chọn Format: glTF Binary (.glb).');
        }
        GlbValidator::validateFile($file['tmp_name']);
        return self::store($file['tmp_name'], 'models', 'glb');
    }

    private static function checkUploadError(array $file): void
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new ValidationException(match ($file['error'] ?? 0) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File vượt quá giới hạn upload của máy chủ (upload_max_filesize trong php.ini).',
                UPLOAD_ERR_PARTIAL => 'File chỉ tải lên được một phần.',
                default => 'Tải file thất bại.',
            });
        }
        if (!is_uploaded_file($file['tmp_name']) && PHP_SAPI !== 'cli') {
            throw new ValidationException('File tải lên không hợp lệ.');
        }
    }

    private static function store(string $tmp, string $folder, string $ext): string
    {
        $folder = preg_replace('/[^a-z0-9_-]/', '', $folder);
        $rel = 'uploads/' . $folder . '/' . date('Y/m');
        $dir = App::config('root') . '/public/' . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Không tạo được thư mục upload');
        }
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        $target = $dir . '/' . $name;
        $ok = PHP_SAPI === 'cli' ? copy($tmp, $target) : move_uploaded_file($tmp, $target);
        if (!$ok) {
            throw new \RuntimeException('Không lưu được file upload');
        }
        @chmod($target, 0644);
        return $rel . '/' . $name;
    }

    /** Xóa file upload cũ (chỉ trong public/uploads). */
    public static function delete(?string $relPath): void
    {
        if (!$relPath || !str_starts_with($relPath, 'uploads/') || str_contains($relPath, '..')) {
            return;
        }
        $f = App::config('root') . '/public/' . $relPath;
        if (is_file($f)) {
            @unlink($f);
        }
    }
}
