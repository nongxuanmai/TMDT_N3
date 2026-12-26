<?php
namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\CatalogService;
use App\Services\HomeService;

/** Trang chủ (Mai phụ trách giao diện). Mọi khu đều lấy dữ liệu thật từ CSDL; khu rỗng sẽ tự ẩn. */
final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->view('home/index', [
            'title' => null,
            'heroBanners' => HomeService::banners('hero'),
            'sideBanners' => HomeService::banners('side', 2),
            'campaign' => HomeService::campaign(),
            'coupons' => HomeService::coupons(20),
            'exploreTabs' => HomeService::exploreTabs(10),
            'spotlight' => HomeService::spotlight(),
            'hotCategories' => HomeService::hotCategories(13),
            'showcase' => CatalogService::showcaseModels(4),
            'events' => HomeService::events(),
            'brandBanner' => HomeService::banners('brand', 1)[0] ?? null,
            'brandBlocks' => HomeService::brandBlocks(6, 8),
            'trends' => HomeService::searchTrends(8),
            'sections' => HomeService::categorySections(10),
            'dealTabs' => HomeService::dealTabs(10),
            'articles' => Database::all("SELECT * FROM articles WHERE status = 'published' AND published_at <= NOW()" . HomeService::articleFilter() . ' ORDER BY published_at DESC LIMIT 3'),
        ]);
    }
}
