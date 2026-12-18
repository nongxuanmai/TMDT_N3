<?php
namespace App\AI;

/**
 * Provider Anthropic Messages API (POST {AI_BASE_URL}/messages).
 * AI_BASE_URL mặc định https://api.anthropic.com/v1 nếu để trống. Model đọc từ AI_MODEL.
 */
final class AnthropicProvider implements AiProviderInterface
{
    public function __construct(private array $cfg)
    {
    }

    public function name(): string
    {
        return 'anthropic';
    }

    private function baseUrl(): string
    {
        return $this->cfg['base_url'] ?: 'https://api.anthropic.com/v1';
    }

    public function isConfigured(): bool
    {
        return $this->cfg['api_key'] !== '' && $this->cfg['model'] !== '';
    }

    public function complete(string $system, array $messages): string
    {
        $data = HttpJsonClient::post(
            rtrim($this->baseUrl(), '/') . '/messages',
            ['x-api-key: ' . $this->cfg['api_key'], 'anthropic-version: 2023-06-01'],
            [
                'model' => $this->cfg['model'],
                'system' => $system,
                'messages' => $messages,
                'max_tokens' => (int) $this->cfg['max_tokens'],
                'temperature' => 0.3,
            ],
            (int) $this->cfg['timeout']
        );
        $text = '';
        foreach ($data['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'];
            }
        }
        if ($text === '') {
            throw new AiProviderException('Phản hồi AI rỗng');
        }
        return $text;
    }
}
