<?php
namespace App\AI;

/**
 * Interface nhà cung cấp AI (Khải/An tích hợp). Đổi nhà cung cấp/model = đổi .env hoặc thêm 1 class.
 */
interface AiProviderInterface
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * Gửi system prompt + tin nhắn, trả về văn bản thô (kỳ vọng là JSON).
     * Ném AiProviderException khi lỗi mạng / HTTP / timeout.
     * @param array<int, array{role: string, content: string}> $messages
     */
    public function complete(string $system, array $messages): string;
}
