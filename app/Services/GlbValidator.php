<?php
namespace App\Services;

use App\Core\ValidationException;

/**
 * Kiểm tra cấu trúc file GLB (glTF 2.0 binary) trước khi nhận:
 *  - header magic "glTF", version 2, length khớp kích thước file;
 *  - chunk 0 là JSON hợp lệ, có asset.version = "2.0";
 *  - chunk BIN (nếu có) đúng loại, độ dài hợp lệ;
 *  - KHÔNG cho phép buffer/image trỏ ra file/URL bên ngoài (chỉ nhận GLB tự chứa,
 *    hoặc data: URI) => không có đường dẫn phụ thuộc nào cần xử lý trên server.
 *  - giới hạn số mesh/material/texture để tránh file bất thường.
 */
final class GlbValidator
{
    public static function validateFile(string $path): array
    {
        clearstatcache(true, $path);
        $size = filesize($path);
        if ($size === false || $size < 20) {
            throw new ValidationException('File GLB rỗng hoặc hỏng.');
        }
        $fh = fopen($path, 'rb');
        $header = fread($fh, 12);
        $h = unpack('a4magic/Vversion/Vlength', $header);
        if ($h['magic'] !== 'glTF') {
            fclose($fh);
            throw new ValidationException('Không phải file GLB (sai magic header).');
        }
        if ($h['version'] !== 2) {
            fclose($fh);
            throw new ValidationException('Chỉ hỗ trợ glTF 2.0.');
        }
        if ($h['length'] !== $size) {
            fclose($fh);
            throw new ValidationException('Độ dài khai báo trong GLB không khớp kích thước file.');
        }
        $ch = unpack('VchunkLength/VchunkType', fread($fh, 8));
        if ($ch['chunkType'] !== 0x4E4F534A || $ch['chunkLength'] <= 0 || $ch['chunkLength'] > min($size - 20, 8 * 1024 * 1024)) {
            fclose($fh);
            throw new ValidationException('Chunk JSON của GLB không hợp lệ.');
        }
        $json = fread($fh, $ch['chunkLength']);
        $offset = 20 + $ch['chunkLength'];
        $binLength = 0;
        if ($offset < $size) {
            $bin = unpack('VchunkLength/VchunkType', fread($fh, 8));
            if ($bin['chunkType'] !== 0x004E4942 || $offset + 8 + $bin['chunkLength'] > $size) {
                fclose($fh);
                throw new ValidationException('Chunk BIN của GLB không hợp lệ.');
            }
            $binLength = $bin['chunkLength'];
        }
        fclose($fh);

        $gltf = json_decode(rtrim($json, " \0"), true);
        if (!is_array($gltf) || ($gltf['asset']['version'] ?? null) !== '2.0') {
            throw new ValidationException('Nội dung glTF không hợp lệ (thiếu asset.version 2.0).');
        }
        foreach ($gltf['buffers'] ?? [] as $i => $buf) {
            if (isset($buf['uri']) && !str_starts_with((string) $buf['uri'], 'data:')) {
                throw new ValidationException('GLB tham chiếu buffer bên ngoài ("' . mb_substr((string) $buf['uri'], 0, 40) . '"). Hãy xuất lại dạng glTF Binary (.glb).');
            }
            if ($i === 0 && !isset($buf['uri']) && ($buf['byteLength'] ?? 0) > $binLength) {
                throw new ValidationException('Buffer khai báo lớn hơn dữ liệu BIN thực tế.');
            }
        }
        foreach ($gltf['images'] ?? [] as $img) {
            if (isset($img['uri']) && !str_starts_with((string) $img['uri'], 'data:')) {
                throw new ValidationException('GLB tham chiếu ảnh texture bên ngoài. Hãy bật đóng gói texture khi xuất GLB.');
            }
        }
        // Phần mở rộng BẮT BUỘC mà viewer (Three.js + MeshoptDecoder) đọc được
        $supported = ['KHR_mesh_quantization', 'EXT_meshopt_compression', 'EXT_texture_webp', 'KHR_texture_transform',
            'KHR_materials_emissive_strength', 'KHR_materials_transmission', 'KHR_materials_ior', 'KHR_materials_volume',
            'KHR_materials_clearcoat', 'KHR_materials_specular', 'KHR_materials_sheen', 'KHR_texture_basisu'];
        foreach ($gltf['extensionsRequired'] ?? [] as $ext) {
            if ($ext === 'KHR_texture_basisu' || !in_array($ext, $supported, true)) {
                throw new ValidationException('GLB yêu cầu phần mở rộng "' . mb_substr((string) $ext, 0, 60) . '" mà website chưa hỗ trợ'
                    . ($ext === 'KHR_draco_mesh_compression' ? ' (hãy tắt Draco khi xuất, hoặc dùng nén meshopt).' : '.'));
            }
        }
        if (count($gltf['meshes'] ?? []) === 0) {
            throw new ValidationException('GLB không chứa mesh nào.');
        }
        if (count($gltf['meshes'] ?? []) > 200 || count($gltf['materials'] ?? []) > 100 || count($gltf['images'] ?? []) > 32) {
            throw new ValidationException('Mô hình quá phức tạp cho web (quá nhiều mesh/material/texture).');
        }
        return [
            'meshes' => count($gltf['meshes'] ?? []),
            'materials' => count($gltf['materials'] ?? []),
            'images' => count($gltf['images'] ?? []),
            'generator' => $gltf['asset']['generator'] ?? '',
        ];
    }
}
