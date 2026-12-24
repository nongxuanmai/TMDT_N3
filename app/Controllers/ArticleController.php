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
        $filter = \App\Services\HomeService::articleFilter();
        $topic = trim((string) ($r->query['topic'] ?? ''));
        $topics = Database::all("SELECT DISTINCT topic FROM articles WHERE status='published' AND published_at <= NOW()$filter AND topic IS NOT NULL AND topic <> '' ORDER BY topic");
        $topicList = array_column($topics, 'topic');
        $where = "status='published' AND published_at <= NOW()$filter";
        $params = [];
        if ($topic !== '' && in_array($topic, $topicList, true)) {
            $where .= ' AND topic = ?';
            $params[] = $topic;
        } else {
            $topic = '';
        }
        $total = (int) Database::value("SELECT COUNT(*) FROM articles WHERE $where", $params);
        $pager = new Paginator($total, 9, (int) ($r->query['page'] ?? 1));
        $items = Database::all("SELECT * FROM articles WHERE $where ORDER BY published_at DESC LIMIT {$pager->perPage} OFFSET {$pager->offset}", $params);
        return $this->view('articles/index', ['title' => 'Tạp chí làm đẹp', 'items' => $items, 'pager' => $pager, 'topics' => $topicList, 'topic' => $topic]);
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
