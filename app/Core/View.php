<?php
namespace App\Core;

/** Template PHP thuần. Mọi dữ liệu động phải đi qua e() khi in ra HTML. */
final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/main'): string
    {
        $content = self::partial($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::partial($layout, array_merge($data, ['content' => $content]));
    }

    public static function partial(string $template, array $data = []): string
    {
        $file = App::config('root') . '/app/Views/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('Không tìm thấy view: ' . $template);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
