<?php
namespace App\Payment;

use App\Core\App;

/**
 * Cổng GIẢ LẬP nội bộ - không phát sinh giao dịch thật, không thu thông tin thẻ.
 * Chỉ hoạt động khi PAYMENT_MODE=mock và APP_ENV khác production.
 * Callback giả lập được ký HMAC-SHA256 bằng khóa server để vẫn đi qua đúng đường xác thực như cổng thật.
 */
final class MockPaymentGateway implements PaymentGatewayInterface
{
    public const RESULTS = [
        'success' => GatewayResult::SUCCESS,
        'failed' => GatewayResult::FAILED,
        'cancelled' => GatewayResult::CANCELLED,
        'expired' => GatewayResult::EXPIRED,
        'pending' => GatewayResult::PENDING,
    ];

    public function name(): string
    {
        return 'mock';
    }

    public function environment(): string
    {
        return 'mock';
    }

    public function isConfigured(): bool
    {
        return !App::isProduction() && App::config('key') !== '';
    }

    private static function key(): string
    {
        return hash('sha256', 'mock-gateway|' . App::config('key'), true);
    }

    public static function pageToken(string $txnRef): string
    {
        return hash_hmac('sha256', 'page|' . $txnRef, self::key());
    }

    /** Dựng payload callback giả lập đã ký (dùng bởi trang mock và bộ test). */
    public static function signedPayload(string $txnRef, int $amount, string $result, ?int $ts = null): array
    {
        $ts ??= time();
        $p = ['mock_txn_ref' => $txnRef, 'mock_amount' => (string) $amount, 'mock_result' => $result, 'mock_ts' => (string) $ts];
        $p['mock_sig'] = hash_hmac('sha256', implode('|', $p), self::key());
        return $p;
    }

    public function createPaymentUrl(array $order, array $attempt, string $clientIp): string
    {
        return url('/payment/mock/' . rawurlencode($attempt['txn_ref']), ['t' => self::pageToken($attempt['txn_ref'])]);
    }

    public function parseCallback(array $params): GatewayResult
    {
        $fields = ['mock_txn_ref', 'mock_amount', 'mock_result', 'mock_ts'];
        $data = [];
        foreach ($fields as $f) {
            if (!isset($params[$f]) || !is_string($params[$f])) {
                return GatewayResult::invalid($params, 'Thiếu dữ liệu callback');
            }
            $data[$f] = $params[$f];
        }
        $sig = (string) ($params['mock_sig'] ?? '');
        $expected = hash_hmac('sha256', implode('|', $data), self::key());
        if (!hash_equals($expected, $sig)) {
            return GatewayResult::invalid($data, 'Chữ ký giả lập không hợp lệ', $data['mock_txn_ref']);
        }
        $outcome = self::RESULTS[$data['mock_result']] ?? null;
        if ($outcome === null || !ctype_digit($data['mock_amount'])) {
            return GatewayResult::invalid($data, 'Dữ liệu giả lập không hợp lệ', $data['mock_txn_ref']);
        }
        return new GatewayResult(
            true,
            $data['mock_txn_ref'],
            (int) $data['mock_amount'],
            $outcome,
            $data['mock_result'],
            null,
            'MOCK' . substr($expected, 0, 10),
            'MOCKBANK',
            date('YmdHis'),
            'Kết quả giả lập: ' . $data['mock_result'],
            $data
        );
    }

    public function supportsQuery(): bool
    {
        return false;
    }

    public function query(array $attempt): ?GatewayResult
    {
        return null;
    }
}
