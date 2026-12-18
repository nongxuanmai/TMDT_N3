<?php
namespace App\AI;

/**
 * Provider cho mọi API tương thích "Chat Completions" (POST {AI_BASE_URL}/chat/completions).
 * Model, endpoint, key đọc từ cấu hình - không hardcode tên model.
 */
final class OpenAiCompatibleProvider implements AiProviderInterface
{
    public function __construct(private array $cfg)
    {
    }

    public function name(): string
    {
        return 'openai_compatible';
    }

    public function isConfigured(): bool
    {
        return $this->cfg['api_key'] !== '' && $this->cfg['model'] !== '' && filter_var($this->cfg['base_url'], FILTER_VALIDATE_URL);
    }

    public function complete(string $system, array $messages): string
    {
        // Model chính + model dự phòng (AI_MODEL_FALLBACK, cách nhau dấu phẩy).
        // Quá tải / giới hạn (429, 500, 503) hoặc model không tồn tại (404) -> thử model kế tiếp.
        $models = array_values(array_unique(array_filter(array_map('trim', array_merge(
            [$this->cfg['model']], explode(',', (string) ($this->cfg['model_fallback'] ?? ''))
        )))));
        $last = null;
        foreach ($models as $i => $model) {
            try {
                $data = $this->request($system, $messages, $model);
                break;
            } catch (AiProviderException $e) {
                $last = $e;
                \App\Core\Logger::warning('AI model lỗi, thử model kế tiếp nếu có', ['model' => $model, 'error' => $e->getMessage()]);
                if (!in_array($e->getCode(), [404, 408, 429, 500, 502, 503, 504], true) || $i === count($models) - 1) {
                    throw $e;
                }
                usleep(400000);
            }
        }
        if (!isset($data)) {
            throw $last ?? new AiProviderException('Chưa cấu hình model AI');
        }
        $text = $data['choices'][0]['message']['content'] ?? null;
        if (!is_string($text) || $text === '') {
            throw new AiProviderException('Phản hồi AI rỗng');
        }
        return $text;
    }

    private function request(string $system, array $messages, string $model): array
    {
        $body = [
            'model' => $model,
            'messages' => array_merge([['role' => 'system', 'content' => $system]], $messages),
            'max_tokens' => (int) $this->cfg['max_tokens'],
            'temperature' => 0.3,
        ];
        // Model có "suy nghĩ" (vd Gemini, o-series): giảm mức suy nghĩ để trả lời nhanh, không ăn hết max_tokens
        if (!empty($this->cfg['reasoning_effort'])) {
            $body['reasoning_effort'] = $this->cfg['reasoning_effort'];
        }
        if (!empty($this->cfg['json_mode'])) {
            $body['response_format'] = ['type' => 'json_object'];
        }
        return HttpJsonClient::post(
            rtrim($this->cfg['base_url'], '/') . '/chat/completions',
            ['Authorization: Bearer ' . $this->cfg['api_key']],
            $body,
            (int) $this->cfg['timeout']
        );
    }
}
