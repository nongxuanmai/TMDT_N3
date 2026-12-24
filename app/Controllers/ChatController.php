<?php
namespace App\Controllers;

use App\AI\AdvisorService;
use App\AI\AiProviderFactory;
use App\Core\Logger;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;

/** Endpoint trợ lý mua sắm. API key chỉ nằm ở server. */
final class ChatController extends Controller
{
    public function message(Request $r): Response
    {
        $cfg = config('ai');
        $msg = trim((string) $r->input('message', ''));
        if ($msg === '') {
            return $this->fail('Vui lòng nhập câu hỏi.');
        }
        if (mb_strlen($msg) > $cfg['max_message_chars']) {
            return $this->fail('Câu hỏi quá dài (tối đa ' . $cfg['max_message_chars'] . ' ký tự).');
        }
        if (!RateLimiter::hit('chat', session_id() . '|' . $r->ip(), (int) $cfg['rate_limit'], (int) $cfg['rate_window'])) {
            return $this->fail('Bạn gửi quá nhiều tin nhắn. Vui lòng thử lại sau ít phút.', 429);
        }
        $profile = $r->input('profile', []);
        $history = $_SESSION['chat_history'] ?? [];
        try {
            $res = AdvisorService::reply($msg, is_array($profile) ? $profile : [], $history);
        } catch (\Throwable $e) {
            Logger::error('Chat lỗi', ['error' => $e->getMessage()]);
            return $this->fail('Trợ lý tạm thời không phản hồi được, vui lòng thử lại.', 500);
        }
        $aiConfigured = AiProviderFactory::make() !== null;
        if ($res['mode'] === 'ai' || !$aiConfigured) {
            $history[] = ['role' => 'user', 'content' => mb_substr($msg, 0, 800)];
            $history[] = [
                'role' => 'assistant',
                'content' => mb_substr($res['answer'], 0, 800),
                'product_ids' => array_values(array_map('intval', array_column($res['products'] ?? [], 'id'))),
            ];
            $_SESSION['chat_history'] = array_slice($history, -8);
        }
        unset($res['rejected_ids']);
        return $this->ok($res + ['ai_configured' => $aiConfigured]);
    }

    public function reset(Request $r): Response
    {
        unset($_SESSION['chat_history']);
        return $this->ok();
    }
}
