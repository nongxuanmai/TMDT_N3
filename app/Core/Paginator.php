<?php
namespace App\Core;

final class Paginator
{
    public int $page;
    public int $pages;
    public int $offset;

    public function __construct(public int $total, public int $perPage, int $page)
    {
        $this->pages = max(1, (int) ceil($total / max(1, $perPage)));
        $this->page = min(max(1, $page), $this->pages);
        $this->offset = ($this->page - 1) * $perPage;
    }

    /** Danh sách số trang để hiển thị, null = dấu "…". */
    public function window(int $around = 2): array
    {
        $out = [];
        for ($i = 1; $i <= $this->pages; $i++) {
            if ($i === 1 || $i === $this->pages || abs($i - $this->page) <= $around) {
                $out[] = $i;
            } elseif (end($out) !== null) {
                $out[] = null;
            }
        }
        return $out;
    }
}
