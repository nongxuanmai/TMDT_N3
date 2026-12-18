<?php
namespace App\AI;

use App\Core\App;

final class AiProviderFactory
{
    private static ?AiProviderInterface $override = null;

    /** Dùng cho test (fixture provider). */
    public static function override(?AiProviderInterface $p): void
    {
        self::$override = $p;
    }

    /** null = chưa cấu hình AI thật -> dùng chế độ gợi ý cơ bản. */
    public static function make(): ?AiProviderInterface
    {
        if (self::$override) {
            return self::$override;
        }
        $cfg = App::config('ai');
        $p = match ($cfg['provider']) {
            'openai_compatible', 'openai' => new OpenAiCompatibleProvider($cfg),
            'anthropic' => new AnthropicProvider($cfg),
            default => null,
        };
        return ($p && $p->isConfigured()) ? $p : null;
    }
}
