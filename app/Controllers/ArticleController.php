<?php
namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;

final class ArticleController extends Controller
{
    public function index(Request $r): Response
    {
        $total = (int) Database::value("SELECT COUNT(*) FROM articles WHERE status='published' AND published_at <= NOW()" . \App\Services\HomeService::articleFilter());
        $pager = new Paginator($total, 9, (int) ($r->query['page'] ?? 1));
        $items = Database::all("SELECT * FROM articles WHERE status='published' AND published_at <= NOW()" . \App\Services\HomeService::articleFilter() . " ORDER BY published_at DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}");
        return $this->view('articles/index', ['title' => 'Tạp chí làm đẹp', 'items' => $items, 'pager' => $pager]);
    }

    public function show(Request $r, string $slug): Response
    {
        $a = Database::one("SELECT a.*, u.full_name AS author FROM articles a LEFT JOIN users u ON u.id = a.author_id WHERE a.slug = ? AND a.status='published' AND a.published_at <= NOW()", [$slug]);
        if (!$a) {
            throw new HttpException(404);
        }
        $more = Database::all("SELECT * FROM articles WHERE status='published' AND id <> ? AND published_at <= NOW()" . \App\Services\HomeService::articleFilter() . ' ORDER BY published_at DESC LIMIT 3', [(int) $a['id']]);
        return $this->view('articles/show', ['title' => $a['title'], 'metaDescription' => $a['excerpt'], 'a' => $a, 'more' => $more]);
    }
}
