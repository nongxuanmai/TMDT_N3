<?php
/**
 * Dữ liệu demo cho bài tập lớn. Thương hiệu & sản phẩm là HƯ CẤU (không gán thành phần sai cho thương hiệu thật).
 * Ảnh sản phẩm dạng SVG minh họa và mô hình GLB mẫu được tạo sẵn trong public/media, public/models
 * (xem docs/BLENDER_3D.md để thay bằng mô hình thật).
 */
use App\Core\Database;
use App\Services\CatalogService;

const DEMO_PASSWORD = 'Demo@123456';
const DEMO_ACCOUNTS = [
    ['admin@lumiere.local', 'Nguyễn Xuân An', 'admin'],
    ['catalog@lumiere.local', 'Trần Minh Khánh', 'catalog_staff'],
    ['order@lumiere.local', 'Lê Thanh Khải', 'order_staff'],
    ['mai@example.com', 'Phạm Ngọc Mai', 'customer'],
    ['huyen@example.com', 'Đỗ Thu Huyền', 'customer'],
];

function seed_brands(): array
{
    $brands = [
        ['Lumière Lab', 'Việt Nam', 'Thương hiệu nhà LUMIÈRE: hoạt chất rõ nồng độ, bao bì tối giản.', 1],
        ['Hạ Mộc', 'Việt Nam', 'Mỹ phẩm thuần chay từ nguyên liệu Việt: bí đao, nghệ, hoa hồng.', 1],
        ['Seoul Dew', 'Hàn Quốc', 'Chăm sóc da dịu nhẹ phong cách Hàn với rau má, diếp cá, mật ong.', 1],
        ['Kiyomi', 'Nhật Bản', 'Kết cấu mỏng nhẹ, tinh tế theo triết lý chăm sóc da Nhật.', 1],
        ['Aqua Botanica', 'Úc', 'Cấp ẩm từ thực vật, phù hợp khí hậu nóng ẩm.', 1],
        ['Dermacalm', 'Pháp', 'Dược mỹ phẩm cho da nhạy cảm, công thức tối giản.', 1],
        ['Rosé Atelier', 'Pháp', 'Trang điểm sang trọng với bảng màu hiện đại.', 1],
        ['Mộc Lan Hair', 'Việt Nam', 'Chăm sóc tóc & cơ thể với tinh dầu bưởi, argan.', 0],
    ];
    $ids = [];
    foreach ($brands as $i => [$name, $origin, $desc, $featured]) {
        $slug = slugify($name);
        $ids[$slug] = Database::insert('brands', [
            'name' => $name, 'slug' => $slug, 'origin' => $origin, 'description' => $desc,
            'logo' => 'media/brands/' . $slug . '.svg', 'sort_order' => $i, 'is_featured' => $featured,
        ]);
    }
    return $ids;
}

function seed_categories(): array
{
    $tree = [
        ['Chăm sóc da mặt', 'cham-soc-da', 1, [
            ['Làm sạch', 'lam-sach', 0, [
                ['Tẩy trang', 'tay-trang', 0, []],
                ['Sữa rửa mặt', 'sua-rua-mat', 1, []],
            ]],
            ['Toner / Nước cân bằng', 'toner', 1, []],
            ['Serum / Tinh chất', 'serum', 1, []],
            ['Kem dưỡng', 'kem-duong', 1, []],
            ['Kem chống nắng', 'chong-nang', 1, []],
            ['Mặt nạ', 'mat-na', 0, []],
        ]],
        ['Trang điểm', 'trang-diem', 1, [
            ['Son môi', 'son-moi', 1, []],
            ['Kem nền & Cushion', 'kem-nen', 0, []],
        ]],
        ['Chăm sóc cơ thể', 'cham-soc-co-the', 0, [
            ['Sữa tắm', 'sua-tam', 0, []],
            ['Dưỡng thể', 'duong-the', 1, []],
        ]],
        ['Chăm sóc tóc', 'cham-soc-toc', 0, [
            ['Dầu gội & Dầu xả', 'dau-goi-xa', 0, []],
        ]],
    ];
    $ids = [];
    $walk = function (array $nodes, ?int $parent) use (&$walk, &$ids) {
        foreach ($nodes as $i => [$name, $slug, $featured, $children]) {
            $ids[$slug] = Database::insert('categories', [
                'parent_id' => $parent, 'name' => $name, 'slug' => $slug, 'sort_order' => $i,
                'is_featured' => $featured, 'image' => 'media/categories/' . $slug . '.svg',
                'description' => 'Các sản phẩm ' . mb_strtolower($name) . ' chính hãng, chọn lọc theo loại da.',
            ]);
            $walk($children, $ids[$slug]);
        }
    };
    $walk($tree, null);
    return $ids;
}

/** 30 sản phẩm demo. skus: [tên biến thể, giá, giá trước giảm|null, tồn kho] */
function seed_product_data(): array
{
    $std = 'Thử trước trên vùng da nhỏ (sau tai hoặc cổ tay) trong 24 giờ. Tránh vùng mắt. Ngưng sử dụng nếu có dấu hiệu kích ứng. Để xa tầm tay trẻ em.';
    return [
        ['Nước tẩy trang Micellar Dịu Nhẹ', 'tay-trang', 'dermacalm', 'nuoc', 'active', 0, 420,
            'Làm sạch lớp trang điểm nhẹ và bụi bẩn mà không cần rửa lại, phù hợp da nhạy cảm.',
            "Aqua, Glycerin, Poloxamer 184, Disodium EDTA, Cucumis Sativus Fruit Extract, Allantoin.",
            "Thấm lên bông tẩy trang, giữ trên da 5-10 giây rồi lau nhẹ theo chiều từ trong ra ngoài. Dùng sáng và tối.",
            $std, ['skin_type' => ['da-nhay-cam', 'moi-loai-da'], 'concern' => ['kich-ung'], 'free_from' => ['huong-lieu', 'con', 'paraben'], 'key_ingredient' => ['Glycerin', 'Allantoin']],
            [['100ml', 129000, null, 60], ['400ml', 289000, 339000, 40]], 'bottle', '#dfe9f2', null],
        ['Dầu tẩy trang Hoa Trà', 'tay-trang', 'kiyomi', 'dau', 'active', 0, 260,
            'Dầu tẩy trang nhũ hóa nhanh, cuốn trôi kem chống nắng và lớp trang điểm lâu trôi.',
            "Caprylic/Capric Triglyceride, Camellia Japonica Seed Oil, PEG-20 Glyceryl Triisostearate, Tocopherol.",
            "Lấy 2 lần nhấn vào tay khô, massage lên mặt khô 1 phút, thêm chút nước để nhũ hóa rồi rửa sạch.",
            $std, ['skin_type' => ['da-kho', 'da-thuong'], 'concern' => ['thieu-am'], 'free_from' => ['dau-khoang'], 'key_ingredient' => ['Dầu hoa trà']],
            [['150ml', 245000, null, 35], ['300ml', 399000, 459000, 20]], 'pump', '#f4e3c8', null],
        ['Gel rửa mặt Bí Đao', 'sua-rua-mat', 'ha-moc', 'gel', 'active', 1, 980,
            'Gel rửa mặt thuần chay giúp làm sạch dầu thừa, hỗ trợ giảm mụn cho da dầu.',
            "Aqua, Cocamidopropyl Betaine, Benincasa Cerifera Fruit Extract, Centella Asiatica Extract, Panthenol.",
            "Làm ướt mặt, lấy lượng nhỏ tạo bọt rồi massage 30-60 giây, rửa sạch với nước. Dùng 2 lần/ngày.",
            $std, ['skin_type' => ['da-dau', 'da-hon-hop'], 'concern' => ['mun', 'lo-chan-long'], 'free_from' => ['sulfate', 'huong-lieu'], 'key_ingredient' => ['Chiết xuất bí đao', 'Rau má']],
            [['140ml', 145000, 175000, 120], ['310ml', 259000, 299000, 50]], 'tube', '#cfe6c9', null],
        ['Sữa rửa mặt Amino Ceramide', 'sua-rua-mat', 'kiyomi', 'kem', 'active', 0, 310,
            'Sữa rửa mặt amino acid tạo bọt mịn, làm sạch mà không gây khô căng.',
            "Aqua, Sodium Cocoyl Glycinate, Glycerin, Ceramide NP, Ceramide AP, Sodium Hyaluronate.",
            "Tạo bọt với nước, massage nhẹ rồi rửa sạch.",
            $std, ['skin_type' => ['da-kho', 'da-nhay-cam'], 'concern' => ['thieu-am', 'kich-ung'], 'free_from' => ['sulfate', 'con'], 'key_ingredient' => ['Ceramide', 'Amino acid']],
            [['120g', 219000, null, 45]], 'tube', '#f6efe6', null],
        ['Sữa rửa mặt Tràm Trà BHA', 'sua-rua-mat', 'seoul-dew', 'gel', 'active', 0, 540,
            'Làm sạch sâu lỗ chân lông với BHA 0.5% và tinh dầu tràm trà.',
            "Aqua, Sodium Laureth Sulfate, Salicylic Acid (0.5%), Melaleuca Alternifolia Leaf Oil, Glycerin.",
            "Dùng buổi tối, massage nhẹ vùng chữ T rồi rửa sạch.",
            "Chứa BHA: có thể gây khô, bong nhẹ. Dùng kem chống nắng ban ngày. " . $std,
            ['skin_type' => ['da-dau'], 'concern' => ['mun', 'lo-chan-long'], 'free_from' => [], 'key_ingredient' => ['BHA (Salicylic Acid)', 'Tràm trà']],
            [['150ml', 189000, null, 0]], 'tube', '#d5ecd8', null],
        ['Toner Diếp Cá Làm Dịu', 'toner', 'seoul-dew', 'nuoc', 'active', 1, 760,
            'Toner diếp cá 77% làm dịu da mụn, giảm cảm giác đỏ rát.',
            "Houttuynia Cordata Extract (77%), Butylene Glycol, Betaine, Panthenol, Allantoin.",
            "Sau bước làm sạch, thấm toner ra tay hoặc bông và vỗ nhẹ lên da.",
            $std, ['skin_type' => ['da-dau', 'da-nhay-cam', 'da-hon-hop'], 'concern' => ['mun', 'kich-ung'], 'free_from' => ['con', 'huong-lieu'], 'key_ingredient' => ['Diếp cá', 'Panthenol']],
            [['150ml', 259000, null, 80], ['300ml', 429000, 489000, 30]], 'bottle', '#d9ead0', null],
        ['Nước cân bằng Hoa Hồng Không Cồn', 'toner', 'ha-moc', 'nuoc', 'active', 0, 610,
            'Nước hoa hồng chưng cất giúp cân bằng và cấp ẩm nhẹ cho mọi loại da.',
            "Rosa Damascena Flower Water, Glycerin, Sodium PCA, Hyaluronic Acid.",
            "Dùng sau khi rửa mặt, sáng và tối.",
            $std, ['skin_type' => ['moi-loai-da', 'da-kho', 'da-thuong'], 'concern' => ['thieu-am'], 'free_from' => ['con', 'paraben'], 'key_ingredient' => ['Nước hoa hồng', 'Hyaluronic Acid']],
            [['310ml', 195000, null, 90]], 'bottle', '#f3d6dc', null],
        ['Toner AHA/BHA 5% Thông Thoáng', 'toner', 'dermacalm', 'nuoc', 'active', 0, 330,
            'Toner tẩy tế bào chết hóa học nhẹ giúp da mịn và lỗ chân lông thông thoáng.',
            "Aqua, Glycolic Acid (4%), Salicylic Acid (1%), Niacinamide, Sodium Hydroxide.",
            "Dùng buổi tối 2-3 lần/tuần, tránh dùng cùng retinol trong cùng một buổi.",
            "Chứa AHA/BHA: tăng nhạy cảm với ánh nắng, bắt buộc dùng kem chống nắng ban ngày. Không dùng trên vết thương hở. " . $std,
            ['skin_type' => ['da-dau', 'da-hon-hop'], 'concern' => ['lo-chan-long', 'mun', 'xin-mau'], 'free_from' => ['huong-lieu'], 'key_ingredient' => ['AHA', 'BHA', 'Niacinamide']],
            [['200ml', 349000, null, 25]], 'bottle', '#e8e4f3', null],
        ['Serum Niacinamide 10% + Zinc', 'serum', 'lumiere-lab', 'nuoc', 'active', 1, 1350,
            'Serum chủ lực của LUMIÈRE: kiểm soát dầu, hỗ trợ mờ thâm và se khít lỗ chân lông.',
            "Aqua, Niacinamide (10%), Zinc PCA (1%), Pentylene Glycol, Tamarindus Indica Seed Gum.",
            "Sáng và tối, lấy 3-4 giọt thoa đều sau toner, trước kem dưỡng.",
            "Có thể châm chích nhẹ những ngày đầu. " . $std,
            ['skin_type' => ['da-dau', 'da-hon-hop', 'moi-loai-da'], 'concern' => ['mun', 'tham-nam', 'lo-chan-long'], 'free_from' => ['huong-lieu', 'con', 'paraben'], 'key_ingredient' => ['Niacinamide', 'Zinc PCA']],
            [['30ml', 289000, 340000, 150], ['60ml', 489000, 560000, 60]], 'dropper', '#f2c9b8', 'serum-blush'],
        ['Serum Vitamin C 15% Sáng Da', 'serum', 'lumiere-lab', 'nuoc', 'active', 1, 870,
            'Vitamin C dạng ổn định giúp da sáng đều màu, hỗ trợ chống oxy hóa.',
            "Aqua, Ethyl Ascorbic Acid (15%), Ferulic Acid, Tocopherol, Propanediol.",
            "Buổi sáng, 3 giọt sau toner. Luôn dùng kem chống nắng sau đó.",
            "Bảo quản nơi mát, đậy kín sau khi dùng. " . $std,
            ['skin_type' => ['da-thuong', 'da-hon-hop', 'da-dau'], 'concern' => ['tham-nam', 'xin-mau'], 'free_from' => ['huong-lieu', 'paraben'], 'key_ingredient' => ['Vitamin C', 'Ferulic Acid']],
            [['30ml', 459000, null, 70]], 'dropper', '#f0b962', 'serum-amber'],
        ['Tinh chất Hyaluronic Acid B5', 'serum', 'aqua-botanica', 'nuoc', 'active', 0, 640,
            'Cấp nước tức thì với 4 loại HA và vitamin B5, da căng mọng suốt ngày.',
            "Aqua, Sodium Hyaluronate, Hydrolyzed Hyaluronic Acid, Panthenol (5%), Glycerin.",
            "Thoa lên da còn hơi ẩm sau toner, sáng và tối.",
            $std, ['skin_type' => ['moi-loai-da', 'da-kho', 'da-thuong'], 'concern' => ['thieu-am'], 'free_from' => ['huong-lieu', 'con'], 'key_ingredient' => ['Hyaluronic Acid', 'Panthenol (B5)']],
            [['30ml', 315000, null, 55], ['50ml', 459000, 519000, 25]], 'dropper', '#cfe3f3', null],
        ['Serum Retinol 0.3% Ban Đêm', 'serum', 'dermacalm', 'dau', 'active', 0, 290,
            'Retinol nồng độ khởi đầu, hỗ trợ giảm nếp nhăn và cải thiện kết cấu da.',
            "Squalane, Caprylic/Capric Triglyceride, Retinol (0.3%), Bisabolol, Tocopherol.",
            "Chỉ dùng buổi tối, bắt đầu 2 lần/tuần rồi tăng dần. Thoa lượng bằng hạt đậu.",
            "KHÔNG dùng khi mang thai hoặc cho con bú. Có thể gây bong tróc, đỏ nhẹ thời gian đầu. Bắt buộc dùng kem chống nắng ban ngày. " . $std,
            ['skin_type' => ['da-thuong', 'da-hon-hop', 'da-kho'], 'concern' => ['lao-hoa'], 'free_from' => ['huong-lieu', 'paraben'], 'key_ingredient' => ['Retinol', 'Squalane']],
            [['30ml', 520000, 590000, 18]], 'dropper', '#f6e3b4', null],
        ['Ampoule Rau Má Phục Hồi', 'serum', 'seoul-dew', 'nuoc', 'active', 0, 450,
            'Ampoule rau má cô đặc làm dịu và hỗ trợ phục hồi hàng rào da.',
            "Centella Asiatica Extract, Madecassoside, Asiaticoside, Panthenol, Allantoin.",
            "Sau toner, lấy 2-3 giọt vỗ nhẹ lên da.",
            $std, ['skin_type' => ['da-nhay-cam', 'moi-loai-da'], 'concern' => ['kich-ung', 'mun'], 'free_from' => ['huong-lieu', 'con'], 'key_ingredient' => ['Rau má', 'Madecassoside']],
            [['50ml', 375000, null, 40]], 'dropper', '#dbe9cf', null],
        ['Kem dưỡng Ceramide Phục Hồi', 'kem-duong', 'dermacalm', 'kem', 'active', 1, 990,
            'Kem dưỡng 3 ceramide + cholesterol củng cố hàng rào bảo vệ da, giảm khô ráp.',
            "Aqua, Glycerin, Ceramide NP, Ceramide AP, Ceramide EOP, Cholesterol, Phytosphingosine, Squalane.",
            "Lấy lượng vừa đủ thoa đều ở bước cuối buổi tối (và buổi sáng trước kem chống nắng).",
            $std, ['skin_type' => ['da-kho', 'da-nhay-cam', 'da-thuong'], 'concern' => ['thieu-am', 'kich-ung'], 'free_from' => ['huong-lieu', 'paraben', 'con'], 'key_ingredient' => ['Ceramide', 'Cholesterol']],
            [['50ml', 399000, null, 75]], 'jar', '#f5f0ea', 'jar-ivory'],
        ['Gel dưỡng ẩm Lô Hội', 'kem-duong', 'aqua-botanica', 'gel', 'active', 0, 720,
            'Gel dưỡng mỏng nhẹ, thấm nhanh, cấp ẩm mà không gây bết dính cho da dầu.',
            "Aloe Barbadensis Leaf Juice (60%), Glycerin, Carbomer, Niacinamide, Allantoin.",
            "Thoa lớp mỏng sau serum, sáng và tối.",
            $std, ['skin_type' => ['da-dau', 'da-hon-hop'], 'concern' => ['thieu-am', 'mun'], 'free_from' => ['dau-khoang', 'con'], 'key_ingredient' => ['Lô hội', 'Niacinamide']],
            [['100ml', 229000, 269000, 95]], 'jar', '#d7eedf', null],
        ['Kem dưỡng Collagen Chống Lão Hóa', 'kem-duong', 'kiyomi', 'kem', 'discontinued', 0, 140,
            'Phiên bản cũ đã ngừng kinh doanh, được thay thế bởi Kem dưỡng Đêm Peptide.',
            "Aqua, Hydrolyzed Collagen, Glycerin, Shea Butter, Fragrance.",
            "Thoa buổi tối sau serum.",
            $std, ['skin_type' => ['da-kho'], 'concern' => ['lao-hoa'], 'free_from' => [], 'key_ingredient' => ['Collagen']],
            [['50g', 685000, null, 3]], 'jar', '#efe0d8', null],
        ['Kem dưỡng Đêm Peptide', 'kem-duong', 'lumiere-lab', 'kem', 'active', 1, 410,
            'Kem dưỡng đêm với phức hợp peptide và squalane giúp da săn chắc, mịn màng.',
            "Aqua, Squalane, Palmitoyl Tripeptide-1, Palmitoyl Tetrapeptide-7, Ceramide NP, Shea Butter.",
            "Bước cuối buổi tối, lấy lượng bằng hạt đậu, massage hướng lên.",
            $std, ['skin_type' => ['da-kho', 'da-thuong', 'da-hon-hop'], 'concern' => ['lao-hoa', 'thieu-am'], 'free_from' => ['paraben', 'con'], 'key_ingredient' => ['Peptide', 'Squalane']],
            [['50ml', 590000, null, 32]], 'jar', '#e9c9c6', 'jar-rose'],
        ['Kem chống nắng Khoáng Chất SPF50+ PA++++', 'chong-nang', 'dermacalm', 'kem', 'active', 1, 1120,
            'Chống nắng vật lý zinc oxide dịu nhẹ, hạn chế vệt trắng, cho da nhạy cảm.',
            "Aqua, Zinc Oxide (18%), Titanium Dioxide, Caprylyl Methicone, Glycerin.",
            "Thoa lượng đủ (khoảng 2 đốt ngón tay cho mặt) 15 phút trước khi ra nắng, thoa lại sau mỗi 2-3 giờ.",
            "Chỉ dùng ngoài da. " . $std,
            ['skin_type' => ['da-nhay-cam', 'da-kho', 'moi-loai-da'], 'concern' => ['chong-nang', 'kich-ung'], 'free_from' => ['huong-lieu', 'con'], 'key_ingredient' => ['Zinc Oxide']],
            [['50ml', 425000, null, 85]], 'tube', '#fbe9d4', 'tube-sun'],
        ['Sữa chống nắng Kiềm Dầu SPF50+', 'chong-nang', 'kiyomi', 'sua', 'active', 0, 860,
            'Sữa chống nắng mỏng nhẹ, kiềm dầu, chống trôi nước cho da dầu.',
            "Aqua, Ethylhexyl Methoxycinnamate, Silica, Zinc Oxide, Alcohol Denat.",
            "Lắc đều trước khi dùng. Thoa sau bước dưỡng buổi sáng.",
            "Chứa cồn, có thể gây khô với da nhạy cảm. " . $std,
            ['skin_type' => ['da-dau', 'da-hon-hop'], 'concern' => ['chong-nang', 'lo-chan-long'], 'free_from' => ['dau-khoang'], 'key_ingredient' => ['Silica']],
            [['60ml', 489000, 560000, 66]], 'bottle', '#e1ecf6', null],
        ['Gel chống nắng Nâng Tông SPF50', 'chong-nang', 'seoul-dew', 'gel', 'active', 0, 500,
            'Gel chống nắng nâng tông nhẹ, kết cấu mỏng, ráo nhanh.',
            "Aqua, Titanium Dioxide, Niacinamide, Centella Asiatica Extract, Glycerin.",
            "Thoa đều lên mặt và cổ là bước cuối buổi sáng.",
            $std, ['skin_type' => ['da-thuong', 'da-hon-hop'], 'concern' => ['chong-nang', 'xin-mau'], 'free_from' => ['con'], 'key_ingredient' => ['Niacinamide']],
            [['50ml', 335000, null, 0]], 'tube', '#f6dfe4', null],
        ['Mặt nạ đất sét Nghệ Hưng Yên', 'mat-na', 'ha-moc', 'kem', 'active', 0, 380,
            'Mặt nạ đất sét kaolin kết hợp nghệ giúp làm sạch sâu và hỗ trợ mờ thâm.',
            "Kaolin, Bentonite, Curcuma Longa Root Extract, Glycerin, Aqua.",
            "Đắp lớp mỏng 10 phút (không để khô hoàn toàn), rửa sạch. 1-2 lần/tuần.",
            "Có thể để lại màu vàng nhẹ trên khăn. " . $std,
            ['skin_type' => ['da-dau', 'da-hon-hop'], 'concern' => ['mun', 'tham-nam'], 'free_from' => ['paraben'], 'key_ingredient' => ['Nghệ', 'Kaolin']],
            [['100ml', 155000, 185000, 70]], 'jar', '#f1d18a', null],
        ['Mặt nạ ngủ Mật Ong Dưỡng Ẩm', 'mat-na', 'seoul-dew', 'kem', 'active', 0, 300,
            'Mặt nạ ngủ khóa ẩm qua đêm, sáng dậy da mềm và căng bóng.',
            "Aqua, Honey Extract, Propolis Extract, Glycerin, Butylene Glycol.",
            "Bước cuối buổi tối 2-3 lần/tuần, để qua đêm.",
            "Không dùng nếu dị ứng với sản phẩm từ ong. " . $std,
            ['skin_type' => ['da-kho', 'da-thuong'], 'concern' => ['thieu-am', 'xin-mau'], 'free_from' => ['con'], 'key_ingredient' => ['Mật ong', 'Keo ong']],
            [['80ml', 279000, null, 44]], 'jar', '#f3c66e', null],
        ['Son thỏi lì Velvet Matte', 'son-moi', 'rose-atelier', 'thoi', 'active', 1, 1470,
            'Son lì mịn như nhung, lên màu chuẩn chỉ sau 1 lần lướt, không gây khô môi.',
            "Dimethicone, Isododecane, Trimethylsiloxysilicate, Shea Butter, Tocopherol, CI 77491, CI 15850.",
            "Thoa trực tiếp từ giữa môi ra viền. Có thể tán nhẹ bằng ngón tay để tạo hiệu ứng mờ.",
            "Ngưng dùng nếu môi bị kích ứng. Để xa tầm tay trẻ em.",
            ['skin_type' => ['moi-loai-da'], 'concern' => ['trang-diem'], 'free_from' => ['paraben'], 'key_ingredient' => ['Bơ hạt mỡ']],
            [['01 Đỏ Gạch', 329000, 389000, 50], ['02 Hồng Đất', 329000, 389000, 2], ['03 Cam Cháy', 329000, 389000, 0]], 'lipstick', '#a8323e', 'son-velvet'],
        ['Son dưỡng có màu Glow Tint', 'son-moi', 'rose-atelier', 'thoi', 'active', 0, 520,
            'Son dưỡng có màu nhẹ, căng bóng tự nhiên, dưỡng ẩm cả ngày.',
            "Ricinus Communis Seed Oil, Hydrogenated Polyisobutene, Beeswax, Tocopherol, CI 15985.",
            "Thoa trực tiếp lên môi, có thể dùng nhiều lần trong ngày.",
            "Để xa tầm tay trẻ em.",
            ['skin_type' => ['moi-loai-da'], 'concern' => ['trang-diem', 'thieu-am'], 'free_from' => ['paraben'], 'key_ingredient' => ['Dầu thầu dầu', 'Vitamin E']],
            [['Đào', 199000, null, 40], ['Hồng', 199000, null, 35]], 'lipstick', '#e58f7a', 'lipstick'],
        ['Cushion Mỏng Nhẹ SPF35', 'kem-nen', 'rose-atelier', 'kem', 'active', 0, 610,
            'Cushion che phủ vừa, lớp nền mỏng tự nhiên, kiềm dầu tốt.',
            "Aqua, Cyclopentasiloxane, Titanium Dioxide, Zinc Oxide, Niacinamide, Iron Oxides.",
            "Ấn bông mút vào lõi, dặm đều từ trong ra ngoài.",
            $std, ['skin_type' => ['da-dau', 'da-hon-hop', 'da-thuong'], 'concern' => ['trang-diem'], 'free_from' => [], 'key_ingredient' => ['Niacinamide']],
            [['21 Sáng', 459000, null, 30], ['23 Tự nhiên', 459000, null, 26]], 'compact', '#e9cbb3', null],
        ['Kem nền Lì Lâu Trôi', 'kem-nen', 'kiyomi', 'kem', 'active', 0, 260,
            'Kem nền lì, che phủ cao, giữ nền 12 giờ trong thời tiết nóng ẩm.',
            "Aqua, Dimethicone, Titanium Dioxide, Iron Oxides, Silica.",
            "Lắc đều, chấm lên 5 điểm trên mặt và tán bằng mút hoặc cọ.",
            $std, ['skin_type' => ['da-dau', 'da-hon-hop'], 'concern' => ['trang-diem'], 'free_from' => ['huong-lieu'], 'key_ingredient' => ['Silica']],
            [['N20 Sáng', 520000, 580000, 20], ['N23 Trung tính', 520000, 580000, 15]], 'bottle', '#d9b08e', null],
        ['Sữa tắm Bưởi Hồng', 'sua-tam', 'moc-lan-hair', 'gel', 'active', 1, 690,
            'Sữa tắm hương bưởi hồng tươi mát, làm sạch dịu nhẹ, không khô da.',
            "Aqua, Sodium Lauroyl Sarcosinate, Citrus Grandis Peel Oil, Glycerin, Panthenol, Parfum.",
            "Tạo bọt với bông tắm, massage toàn thân rồi tắm sạch.",
            "Chứa hương liệu tự nhiên từ tinh dầu bưởi. Tránh tiếp xúc với mắt.",
            ['skin_type' => ['moi-loai-da'], 'concern' => ['duong-the'], 'free_from' => ['sulfate', 'paraben'], 'key_ingredient' => ['Tinh dầu bưởi', 'Panthenol']],
            [['500ml', 189000, 219000, 110]], 'pump', '#f4b6ae', 'pump-grapefruit'],
        ['Sữa dưỡng thể Niacinamide Sáng Da', 'duong-the', 'aqua-botanica', 'sua', 'active', 0, 470,
            'Dưỡng thể thấm nhanh, giúp da tay chân mềm mịn và sáng đều màu hơn.',
            "Aqua, Niacinamide (4%), Glycerin, Shea Butter, Allantoin.",
            "Thoa lên toàn thân sau khi tắm, khi da còn hơi ẩm.",
            $std, ['skin_type' => ['moi-loai-da'], 'concern' => ['duong-the', 'xin-mau'], 'free_from' => ['paraben', 'dau-khoang'], 'key_ingredient' => ['Niacinamide', 'Bơ hạt mỡ']],
            [['250ml', 265000, 299000, 64]], 'pump', '#e7ecf4', null],
        ['Dầu gội Bưởi Giảm Gãy Rụng', 'dau-goi-xa', 'moc-lan-hair', 'gel', 'active', 0, 820,
            'Dầu gội tinh dầu bưởi giúp tóc chắc khỏe, giảm gãy rụng.',
            "Aqua, Sodium Cocoyl Isethionate, Citrus Grandis Peel Oil, Biotin, Panthenol.",
            "Làm ướt tóc, massage da đầu 2-3 phút rồi xả sạch.",
            "Tránh tiếp xúc với mắt.",
            ['skin_type' => ['moi-loai-da'], 'concern' => ['gau-toc'], 'free_from' => ['sulfate', 'paraben'], 'key_ingredient' => ['Tinh dầu bưởi', 'Biotin']],
            [['300ml', 179000, null, 70], ['500ml', 259000, 289000, 45]], 'pump', '#cfe2c0', null],
        ['Dầu xả Dưỡng Mềm Argan', 'dau-goi-xa', 'moc-lan-hair', 'kem', 'active', 0, 410,
            'Dầu xả dầu argan giúp tóc vào nếp, mềm mượt, giảm xơ rối.',
            "Aqua, Cetearyl Alcohol, Argania Spinosa Kernel Oil, Behentrimonium Chloride, Panthenol.",
            "Sau khi gội, thoa từ thân đến ngọn tóc, để 2 phút rồi xả sạch.",
            "Tránh thoa trực tiếp lên da đầu.",
            ['skin_type' => ['moi-loai-da'], 'concern' => ['gau-toc'], 'free_from' => ['paraben'], 'key_ingredient' => ['Dầu argan']],
            [['300ml', 199000, null, 55]], 'tube', '#f0dfbf', null],
    ];
}

function seed_catalog(): array
{
    $brands = seed_brands();
    $cats = seed_categories();
    $models = [];
    $n = 0;
    foreach (seed_product_data() as $i => $row) {
        [$name, $cat, $brand, $texture, $status, $featured, $sold, $short, $ingredients, $usage, $warnings, $attrs, $skus, $shape, $color, $model] = $row;
        $slug = slugify($name);
        $pid = Database::insert('products', [
            'category_id' => $cats[$cat], 'brand_id' => $brands[$brand], 'name' => $name, 'slug' => $slug,
            'short_description' => $short,
            'description' => $short . "\n\n## Điểm nổi bật\n- Công thức được nghiên cứu cho khí hậu nóng ẩm\n- Bao bì tiện lợi, dễ mang theo\n- Sản phẩm demo cho bài tập lớn, thông tin mang tính minh họa",
            'ingredients' => $ingredients, 'usage_instructions' => $usage, 'warnings' => $warnings,
            'texture' => $texture, 'status' => $status, 'is_featured' => $featured, 'sold_count' => $sold,
            'created_at' => date('Y-m-d H:i:s', strtotime('-' . (60 - $i * 2) . ' days')),
        ]);
        foreach ($attrs as $key => $vals) {
            foreach ($vals as $v) {
                Database::insert('product_attributes', ['product_id' => $pid, 'attr_key' => $key, 'attr_value' => $v]);
            }
        }
        $imgId = Database::insert('product_images', ['product_id' => $pid, 'path' => 'media/products/' . $slug . '.svg', 'alt' => $name, 'is_primary' => 1]);
        Database::insert('product_images', ['product_id' => $pid, 'path' => 'media/products/' . $slug . '-2.svg', 'alt' => $name . ' - bao bì', 'sort_order' => 1]);
        foreach ($skus as $k => [$variant, $price, $compare, $stock]) {
            $variantImg = null;
            if (count($skus) > 1 && in_array($cat, ['son-moi', 'kem-nen'], true)) {
                $variantImg = Database::insert('product_images', ['product_id' => $pid, 'path' => 'media/products/' . $slug . '-v' . ($k + 1) . '.svg', 'alt' => $name . ' ' . $variant, 'sort_order' => 2 + $k]);
            }
            Database::insert('product_skus', [
                'product_id' => $pid, 'sku_code' => sprintf('LB%03d-%d', $i + 1, $k + 1), 'variant_name' => $variant,
                'price' => $price, 'compare_at_price' => $compare, 'stock_on_hand' => $stock,
                'is_default' => $k === 0 ? 1 : 0, 'sort_order' => $k, 'image_id' => $variantImg,
            ]);
        }
        if ($model) {
            // son-velvet: mô hình Blender/Tripo của nhóm (son.glb đã tối ưu) -> banner 3D trang chủ
            $order = ['son-velvet' => 1, 'serum-blush' => 2, 'jar-ivory' => 3, 'pump-grapefruit' => 4][$model] ?? 0;
            $yaw = ['son-velvet' => -60][$model] ?? -20;
            $models[] = Database::insert('product_models', [
                'product_id' => $pid, 'glb_path' => 'models/' . $model . '.glb', 'poster_path' => 'models/posters/' . $model . '.png',
                'file_size' => @filesize(App\Core\App::config('root') . '/public/models/' . $model . '.glb') ?: 0,
                'is_enabled' => 1, 'show_in_showcase' => $order > 0 ? 1 : 0, 'showcase_order' => $order,
                'yaw_deg' => $yaw, 'pitch_deg' => 6, 'zoom' => '1.00',
            ]);
        }
        CatalogService::refreshSearchText($pid);
        $n++;
    }
    return ['brands' => count($brands), 'categories' => count($cats), 'products' => $n, 'models' => count($models)];
}

/**
 * Banner trang chủ. Chiến dịch có ends_at thật -> đồng hồ đếm ngược tính tới thời điểm này
 * và khối tự ẩn khi hết hạn (không có đếm ngược "giả" tự quay vòng).
 * $only: chỉ nạp các vị trí này (dùng khi nâng cấp CSDL cũ).
 */
function seed_home_banners(array $only = []): int
{
    $banners = [
        ['Rạng rỡ mỗi ngày cùng LUMIÈRE', 'Serum Niacinamide 10% - giảm đến 15%. Miễn phí giao hàng từ 500K.', 'media/banners/hero-1.svg', '/san-pham/serum-niacinamide-10-zinc', 'Mua ngay', 'hero', null],
        ['Mùa hè không lo nắng', 'Bộ sưu tập chống nắng cho mọi loại da.', 'media/banners/hero-2.svg', '/danh-muc/chong-nang', 'Khám phá', 'hero', null],
        ['Son Velvet Matte - 3 sắc đỏ mới', 'Ưu đãi riêng trên website.', 'media/banners/hero-3.svg', '/san-pham/son-thoi-li-velvet-matte', 'Xem bảng màu', 'hero', null],
        ['Deal hot tuần này', 'Giảm đến 20% sản phẩm chọn lọc', 'media/banners/side-1.svg', '/khuyen-mai', 'Săn deal', 'side', null],
        ['Trợ lý tư vấn da', 'Gợi ý routine theo loại da của bạn', 'media/banners/side-2.svg', '/san-pham?has3d=1', 'Xem sản phẩm 3D', 'side', null],
        ['LUMIÈRE Holiday Week', 'Sản phẩm chọn lọc giảm đến 20% · Nhập LUMI50K giảm 50K cho đơn từ 549K', 'media/banners/campaign.svg', '/khuyen-mai', 'Săn deal ngay', 'campaign', '+7 days'],
        ['Tuần lễ son môi', 'Son lì, son dưỡng có màu - thử màu ngay trên mô hình 3D', 'media/banners/event-1.svg', '/danh-muc/son-moi', 'Xem bộ sưu tập', 'event', null],
        ['Lá chắn chống nắng', 'Chọn kem chống nắng theo loại da, SPF50 PA++++', 'media/banners/event-2.svg', '/danh-muc/chong-nang', 'Chọn ngay', 'event', null],
        ['Thương hiệu nổi bật', 'Chính hãng - nguồn gốc rõ ràng', 'media/banners/brand-feature.svg', '/thuong-hieu', 'Tất cả thương hiệu', 'brand', null],
    ];
    $n = 0;
    foreach ($banners as $i => [$t, $s, $img, $link, $cta, $pos, $ends]) {
        if ($only && !in_array($pos, $only, true)) {
            continue;
        }
        Database::insert('banners', [
            'title' => $t, 'subtitle' => $s, 'image' => $img, 'link_url' => $link, 'cta_label' => $cta,
            'position' => $pos, 'sort_order' => $i, 'ends_at' => $ends ? date('Y-m-d H:i:s', strtotime($ends)) : null,
        ]);
        $n++;
    }
    return $n;
}

function seed_content(?int $authorId): void
{
    seed_home_banners();
    $articles = [
        ['Routine 4 bước cơ bản cho da dầu mụn', 'Quy trình', "Da dầu mụn cần làm sạch đủ nhưng không quá mức, cấp ẩm nhẹ và chống nắng đều đặn.\n\n## 1. Làm sạch dịu nhẹ\nChọn sữa rửa mặt pH thấp, hạn chế chà xát mạnh. Rửa mặt 2 lần/ngày là đủ.\n\n## 2. Cân bằng & đặc trị\n- Toner làm dịu như diếp cá, rau má\n- Serum niacinamide giúp kiểm soát dầu\n- BHA dùng 2-3 lần/tuần buổi tối\n\n## 3. Dưỡng ẩm dạng gel\nDa dầu vẫn cần dưỡng ẩm. Kết cấu gel mỏng nhẹ giúp da không bị mất nước.\n\n## 4. Chống nắng mỗi sáng\nKem chống nắng kiềm dầu, thoa lại sau 2-3 giờ khi ra ngoài.\n\nLưu ý: bài viết mang tính tham khảo. Với mụn viêm nặng, hãy gặp bác sĩ da liễu."],
        ['Niacinamide và Vitamin C có dùng chung được không?', 'Thành phần', "Đây là câu hỏi rất phổ biến. Các nghiên cứu hiện đại cho thấy hai hoạt chất này có thể dùng chung trong cùng routine với đa số người.\n\n## Cách kết hợp an toàn\n- Vitamin C buổi sáng, niacinamide buổi tối nếu da nhạy cảm\n- Bắt đầu với tần suất thấp và theo dõi phản ứng của da\n- Luôn dùng kem chống nắng\n\nNếu da châm chích kéo dài, hãy tách hai bước ra hai buổi khác nhau."],
        ['Chọn kem chống nắng vật lý hay hóa học?', 'Chống nắng', "Kem chống nắng vật lý (khoáng chất) dùng zinc oxide, titanium dioxide, thường dịu nhẹ với da nhạy cảm. Kem chống nắng hóa học thường mỏng nhẹ, ít vệt trắng.\n\n## Gợi ý theo loại da\n- Da nhạy cảm: ưu tiên khoáng chất, không hương liệu\n- Da dầu: kết cấu sữa/gel, có khả năng kiềm dầu\n- Da khô: kết cấu kem có thêm chất dưỡng\n\nQuan trọng nhất là thoa đủ lượng và thoa lại đúng giờ."],
        ['Cách xuất mô hình 3D sản phẩm cho website', 'Hậu trường', "LUMIÈRE trưng bày sản phẩm bằng mô hình 3D tương tác. Mô hình được dựng trong Blender và xuất sang định dạng GLB.\n\n- Apply transform trước khi xuất\n- Đặt gốc tọa độ ở đáy sản phẩm\n- Nén texture tối đa 2048px\n\nBạn có thể xoay sản phẩm ngay trong trang chi tiết."],
    ];
    foreach ($articles as $i => [$title, $topic, $content]) {
        Database::insert('articles', [
            'title' => $title, 'slug' => slugify($title), 'topic' => $topic,
            'excerpt' => mb_substr(strtok($content, "\n"), 0, 200), 'content' => $content,
            'cover_image' => 'media/articles/article-' . ($i + 1) . '.svg', 'author_id' => $authorId,
            'status' => 'published', 'published_at' => date('Y-m-d H:i:s', strtotime('-' . ($i * 5 + 1) . ' days')),
        ]);
    }
    $coupons = [
        ['WELCOME10', 'Giảm 10% cho đơn từ 199K, tối đa 50K', 'percent', 10, 199000, 50000, null],
        ['LUMI50K', 'Giảm 50K cho đơn từ 549K', 'fixed', 50000, 549000, null, 500],
        ['FREESHIP30', 'Giảm 30K (tương đương phí giao) cho đơn từ 299K', 'fixed', 30000, 299000, null, null],
    ];
    foreach ($coupons as [$code, $desc, $type, $value, $min, $maxd, $limit]) {
        Database::insert('coupons', ['code' => $code, 'description' => $desc, 'type' => $type, 'value' => $value, 'min_subtotal' => $min, 'max_discount' => $maxd, 'usage_limit' => $limit, 'ends_at' => date('Y-m-d H:i:s', strtotime('+180 days'))]);
    }
}

function seed_users(): array
{
    $ids = [];
    $hash = password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT);
    foreach (DEMO_ACCOUNTS as [$email, $name, $role]) {
        $ids[$role === 'customer' ? $email : $role] = Database::insert('users', [
            'email' => $email, 'password_hash' => $hash, 'full_name' => $name, 'role' => $role,
            'phone' => '09' . random_int(10000000, 99999999), 'address' => $role === 'customer' ? '12 Nguyễn Huệ, Quận 1, TP. Hồ Chí Minh' : null,
        ]);
    }
    $ids['locked'] = Database::insert('users', ['email' => 'locked@example.com', 'password_hash' => $hash, 'full_name' => 'Tài khoản bị khóa', 'role' => 'customer', 'status' => 'locked']);
    return $ids;
}

/** Đơn demo: tạo qua đúng service để tồn kho/lịch sử nhất quán; tất cả gắn is_test = 1. */
function seed_orders(array $users): int
{
    $mai = Database::one('SELECT * FROM users WHERE id = ?', [$users['mai@example.com']]);
    $huyen = Database::one('SELECT * FROM users WHERE id = ?', [$users['huyen@example.com']]);
    $sku = fn (string $code) => (int) Database::value('SELECT id FROM product_skus WHERE sku_code = ?', [$code]);
    $ship = ['recipient_name' => 'Phạm Ngọc Mai', 'recipient_phone' => '0901234567', 'address_line' => '12 Nguyễn Huệ', 'ward' => 'Bến Nghé', 'district' => 'Quận 1', 'province' => 'TP. Hồ Chí Minh'];
    $admin = ['id' => $users['admin']];
    $count = 0;
    $_SESSION = [];
    $plans = [
        [$mai, [$sku('LB009-1') => 2, $sku('LB018-1') => 1], 'cod', ['confirmed', 'shipping', 'completed'], -12],
        [$huyen, [$sku('LB023-1') => 1, $sku('LB014-1') => 1], 'cod', ['confirmed', 'shipping', 'completed'], -6],
        [$mai, [$sku('LB003-1') => 1, $sku('LB006-1') => 1], 'cod', ['confirmed'], -2],
        [$huyen, [$sku('LB027-1') => 2], 'cod', ['cancelled'], -1],
        [$mai, [$sku('LB011-1') => 1], 'cod', [], 0],
    ];
    foreach ($plans as [$user, $cart, $method, $steps, $daysAgo]) {
        $res = App\Services\OrderService::place($user, array_merge($ship, ['payment_method' => $method, 'recipient_name' => $user['full_name']]), bin2hex(random_bytes(16)), $cart);
        $oid = (int) $res['order']['id'];
        foreach ($steps as $to) {
            App\Services\OrderService::staffTransition($oid, $to, $admin, 'Dữ liệu demo');
        }
        $when = date('Y-m-d H:i:s', strtotime("$daysAgo days"));
        Database::query('UPDATE orders SET is_test = 1, created_at = ?, completed_at = IF(completed_at IS NULL, NULL, ?) WHERE id = ?', [$when, $when, $oid]);
        $count++;
    }
    // 1 đơn online đã thanh toán qua cổng giả lập (mock) để minh họa lịch sử thanh toán
    $res = App\Services\OrderService::place($huyen, array_merge($ship, ['payment_method' => 'online', 'recipient_name' => $huyen['full_name']]), bin2hex(random_bytes(16)), [$sku('LB010-1') => 1]);
    $o = $res['order'];
    if ($o['status'] === 'awaiting_payment') {
        $txn = $o['order_code'] . 'T1';
        $aid = Database::insert('payment_attempts', [
            'order_id' => (int) $o['id'], 'gateway' => 'mock', 'environment' => 'mock', 'txn_ref' => $txn,
            'amount' => (int) $o['grand_total'], 'status' => 'pending', 'expires_at' => date('Y-m-d H:i:s', time() + 900),
            'gateway_create_date' => date('YmdHis'), 'client_ip' => '127.0.0.1',
        ]);
        $r = new App\Payment\GatewayResult(true, $txn, (int) $o['grand_total'], 'success', 'success', null, 'MOCKSEED', 'MOCKBANK', date('YmdHis'), 'Dữ liệu demo (mock)');
        App\Payment\PaymentService::apply($r, 'mock', 'mock');
        Database::query('UPDATE orders SET is_test = 1 WHERE id = ?', [(int) $o['id']]);
        $count++;
    }
    Database::query('UPDATE orders SET is_test = 1');
    return $count;
}

function seed_contacts(): void
{
    Database::insert('contacts', ['name' => 'Nguyễn Lan', 'email' => 'lan@example.com', 'phone' => '0912345678', 'subject' => 'Hỏi về serum Vitamin C', 'message' => 'Da mình hơi nhạy cảm thì dùng serum vitamin C 15% được không ạ?']);
    Database::insert('contacts', ['name' => 'Trần Bình', 'email' => 'binh@example.com', 'subject' => 'Đổi màu son', 'message' => 'Mình muốn đổi son màu 01 sang màu 02 cho đơn hàng tuần trước.', 'status' => 'processing']);
}

/**
 * Sản phẩm trưng bày chính của trang chủ: son VELORIA (mô hình 3D veloria.glb do nhóm dựng, ảnh gốc của nhóm).
 * Chạy lại nhiều lần không tạo trùng (kiểm tra theo slug).
 */
const SPOTLIGHT_SLUG = 'son-thoi-veloria-luxury-lipstick';

function seed_veloria(): bool
{
    if (Database::value('SELECT id FROM products WHERE slug = ?', [SPOTLIGHT_SLUG])) {
        return false;
    }
    $brandId = Database::value("SELECT id FROM brands WHERE slug = 'veloria-beauty'");
    if (!$brandId) {
        $brandId = Database::insert('brands', [
            'name' => 'Veloria Beauty', 'slug' => 'veloria-beauty', 'origin' => 'Việt Nam',
            'description' => 'Dòng son cao cấp của nhóm: vỏ đỏ rượu vang, viền vàng hồng khắc hoa văn, biểu tượng hoa sen.',
            'logo' => 'media/brands/veloria-beauty.svg', 'sort_order' => 0, 'is_featured' => 1,
        ]);
    }
    $catId = (int) Database::value("SELECT id FROM categories WHERE slug = 'son-moi'");
    if (!$catId) {
        return false;
    }
    $name = 'Son thỏi Veloria Luxury Lipstick';
    $short = 'Son thỏi lì mịn sắc đỏ ruby, vỏ đỏ rượu vang viền vàng hồng khắc hoa văn - xoay 360° mô hình 3D ngay trên trang.';
    $pid = Database::insert('products', [
        'category_id' => $catId, 'brand_id' => (int) $brandId, 'name' => $name, 'slug' => SPOTLIGHT_SLUG,
        'short_description' => $short,
        'description' => $short . "\n\n## Điểm nổi bật\n- Chất son lì mịn, lên màu chuẩn ngay lần đầu\n- Vỏ kim loại sơn bóng đỏ rượu vang, khoen vàng hồng chạm hoa văn\n- Đầu son và nắp in biểu tượng hoa sen của Veloria\n- Sản phẩm demo cho bài tập lớn, thông tin mang tính minh họa",
        'ingredients' => 'Dầu jojoba, sáp candelilla, vitamin E, bột màu khoáng (thông tin minh họa).',
        'usage_instructions' => 'Thoa trực tiếp từ giữa môi ra hai bên. Dùng chì kẻ viền để đường môi sắc nét hơn.',
        'warnings' => 'Ngưng sử dụng nếu có dấu hiệu kích ứng. Tránh xa tầm tay trẻ em.',
        'texture' => 'Lì mịn', 'status' => 'active', 'is_featured' => 1, 'sold_count' => 268,
    ]);
    foreach (['skin_type' => ['moi-loai-da'], 'concern' => ['trang-diem']] as $k => $vals) {
        foreach ($vals as $v) {
            Database::insert('product_attributes', ['product_id' => $pid, 'attr_key' => $k, 'attr_value' => $v]);
        }
    }
    Database::insert('product_images', ['product_id' => $pid, 'path' => 'media/products/veloria-luxury-lipstick.webp', 'alt' => $name, 'is_primary' => 1]);
    Database::insert('product_images', ['product_id' => $pid, 'path' => 'media/products/veloria-luxury-lipstick-2.webp', 'alt' => $name . ' - góc nghiêng', 'sort_order' => 1]);
    Database::insert('product_images', ['product_id' => $pid, 'path' => 'media/products/veloria-luxury-lipstick-3.webp', 'alt' => $name . ' - ảnh chụp sản phẩm', 'sort_order' => 2]);
    Database::insert('product_skus', [
        'product_id' => $pid, 'sku_code' => 'VLR-RUBY-01', 'variant_name' => '01 Đỏ Ruby - 3,8g',
        'price' => 459000, 'compare_at_price' => 540000, 'stock_on_hand' => 60, 'is_default' => 1,
    ]);
    Database::insert('product_models', [
        'product_id' => $pid, 'glb_path' => 'models/veloria.glb', 'poster_path' => 'models/posters/veloria.png',
        'file_size' => @filesize(App\Core\App::config('root') . '/public/models/veloria.glb') ?: 0,
        'is_enabled' => 1, 'show_in_showcase' => 0, 'showcase_order' => 0, 'yaw_deg' => -55, 'pitch_deg' => 6, 'zoom' => '1.00',
    ]);
    CatalogService::refreshSearchText($pid);
    return true;
}

function seed_catalog_only(): array
{
    $s = seed_catalog();
    seed_veloria();
    seed_content(null);
    return $s;
}

function seed_all(): array
{
    $s = seed_catalog();
    seed_veloria();
    $users = seed_users();
    seed_content($users['admin']);
    seed_contacts();
    $s['orders'] = seed_orders($users);
    $s['users'] = count($users);
    return $s;
}
