<?php
namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class PageController extends Controller
{
    public const POLICIES = [
        'giao-hang' => 'Chính sách giao hàng',
        'doi-tra' => 'Chính sách đổi trả & hoàn tiền',
        'thanh-toan' => 'Phương thức thanh toán',
        'bao-mat' => 'Chính sách bảo mật',
    ];

    public function policy(Request $r, string $slug): Response
    {
        if (!isset(self::POLICIES[$slug])) {
            throw new HttpException(404);
        }
        return $this->view('pages/policy', ['title' => self::POLICIES[$slug], 'slug' => $slug]);
    }
}
