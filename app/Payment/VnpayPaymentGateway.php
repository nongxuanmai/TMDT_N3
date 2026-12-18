<?php
namespace App\Payment;

use App\Core\App;
use App\Core\Logger;

/**
 * Adapter VNPAY (Huyền phụ trách) - theo tài liệu chính thức:
 *   https://sandbox.vnpayment.vn/apis/docs/thanh-toan-pay/pay.html
 *   https://sandbox.vnpayment.vn/apis/docs/truy-van-hoan-tien/querydr&refund.html
 *
 * - Tạo URL thanh toán: vnp_Version 2.1.0, vnp_Command=pay, vnp_Amount = số tiền * 100,
 *   ngày giờ yyyyMMddHHmmss theo GMT+7, checksum HMAC-SHA512 trên chuỗi tham số đã sắp xếp
 *   tăng dần theo tên và urlencode từng key/value (giống mã mẫu PHP của VNPAY).
 * - IPN/Return: xác thực lại checksum trên toàn bộ tham số vnp_* (trừ vnp_SecureHash/vnp_SecureHashType).
 * - querydr: POST JSON, checksum = HMAC-SHA512 của các trường nối bằng "|" theo đúng thứ tự tài liệu.
 *
 * Không có khóa / mã merchant nào được hardcode. Mọi giá trị đọc từ .env.
 */
final class VnpayPaymentGateway implements PaymentGatewayInterface
{
    private array $cfg;
    private string $env;

    /** @var callable|null cho phép test thay HTTP client */
    private $http;

    public function __construct(?array $cfg = null, ?string $env = null, ?callable $http = null)
    {
        $this->cfg = $cfg ?? App::config('payment.vnpay');
        $this->env = $env ?? App::config('payment.mode');
        $this->http = $http;
    }

    public function name(): string
    {
        return 'vnpay';
    }

    public function environment(): string
    {
        return $this->env === 'production' ? 'production' : 'sandbox';
    }

    public function isConfigured(): bool
    {
        return preg_match('/^[A-Za-z0-9]{8}$/', $this->cfg['tmn_code'] ?? '') === 1
            && strlen($this->cfg['hash_secret'] ?? '') >= 8
            && filter_var($this->cfg['payment_url'] ?? '', FILTER_VALIDATE_URL);
    }

    public function returnUrl(): string
    {
        return $this->cfg['return_url'] ?: App::absoluteUrl('/payment/return/vnpay');
    }

    public function ipnUrl(): string
    {
        return $this->cfg['ipn_url'] ?: App::absoluteUrl('/payment/ipn/vnpay');
    }

    /** Chuỗi dữ liệu ký: sắp xếp theo tên, urlencode key & value, nối bằng & (mã mẫu PHP của VNPAY). */
    public static function hashData(array $params): string
    {
        ksort($params);
        $parts = [];
        foreach ($params as $k => $v) {
            // Giống mã mẫu VNPAY: giữ cả tham số rỗng khi xác thực callback
            $parts[] = urlencode((string) $k) . '=' . urlencode((string) $v);
        }
        return implode('&', $parts);
    }

    public static function sign(array $params, string $secret): string
    {
        return hash_hmac('sha512', self::hashData($params), $secret);
    }

    public static function formatDate(int $timestamp): string
    {
        return (new \DateTime('@' . $timestamp))->setTimezone(new \DateTimeZone('Asia/Ho_Chi_Minh'))->format('YmdHis');
    }

    public function createPaymentUrl(array $order, array $attempt, string $clientIp): string
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('VNPAY chưa được cấu hình (VNPAY_TMN_CODE / VNPAY_HASH_SECRET / VNPAY_PAYMENT_URL).');
        }
        $params = [
            'vnp_Version' => $this->cfg['version'] ?: '2.1.0',
            'vnp_Command' => 'pay',
            'vnp_TmnCode' => $this->cfg['tmn_code'],
            'vnp_Amount' => (string) ((int) $attempt['amount'] * 100), // VND nguyên * 100 theo tài liệu
            'vnp_CreateDate' => $attempt['gateway_create_date'],
            'vnp_CurrCode' => 'VND',
            'vnp_IpAddr' => $clientIp,
            'vnp_Locale' => in_array($this->cfg['locale'], ['vn', 'en'], true) ? $this->cfg['locale'] : 'vn',
            // Tiếng Việt không dấu, không ký tự đặc biệt
            'vnp_OrderInfo' => 'Thanh toan don hang ' . preg_replace('/[^A-Za-z0-9]/', '', $order['order_code']),
            'vnp_OrderType' => $this->cfg['order_type'] ?: 'other',
            'vnp_ReturnUrl' => $this->returnUrl(),
            'vnp_ExpireDate' => self::formatDate(strtotime($attempt['expires_at'])),
            'vnp_TxnRef' => $attempt['txn_ref'],
        ];
        $hashData = self::hashData($params);
        $secure = hash_hmac('sha512', $hashData, $this->cfg['hash_secret']);
        return $this->cfg['payment_url'] . '?' . $hashData . '&vnp_SecureHash=' . $secure;
    }

    public function parseCallback(array $params): GatewayResult
    {
        $vnp = [];
        foreach ($params as $k => $v) {
            if (is_string($k) && str_starts_with($k, 'vnp_') && is_string($v)) {
                $vnp[$k] = $v;
            }
        }
        $received = strtolower($vnp['vnp_SecureHash'] ?? '');
        unset($vnp['vnp_SecureHash'], $vnp['vnp_SecureHashType']);
        $payload = $vnp;
        if ($received === '' || !$this->isConfigured()) {
            return GatewayResult::invalid($payload, 'Thiếu chữ ký hoặc chưa cấu hình VNPAY', $vnp['vnp_TxnRef'] ?? null);
        }
        $expected = self::sign($vnp, $this->cfg['hash_secret']);
        if (!hash_equals($expected, $received)) {
            return GatewayResult::invalid($payload, 'Chữ ký VNPAY không hợp lệ', $vnp['vnp_TxnRef'] ?? null);
        }
        if (($vnp['vnp_TmnCode'] ?? '') !== $this->cfg['tmn_code']) {
            return GatewayResult::invalid($payload, 'Sai mã merchant', $vnp['vnp_TxnRef'] ?? null);
        }
        $rawAmount = $vnp['vnp_Amount'] ?? '';
        $amount = ctype_digit($rawAmount) && ((int) $rawAmount % 100 === 0) ? intdiv((int) $rawAmount, 100) : -1;
        $rc = $vnp['vnp_ResponseCode'] ?? '';
        $ts = $vnp['vnp_TransactionStatus'] ?? '';
        return new GatewayResult(
            true,
            $vnp['vnp_TxnRef'] ?? null,
            $amount,
            self::mapOutcome($rc, $ts),
            $rc,
            $ts,
            $vnp['vnp_TransactionNo'] ?? null,
            $vnp['vnp_BankCode'] ?? null,
            $vnp['vnp_PayDate'] ?? null,
            'VNPAY ResponseCode=' . $rc . ' TransactionStatus=' . $ts,
            $payload
        );
    }

    /**
     * Thành công khi vnp_ResponseCode = 00 VÀ vnp_TransactionStatus = 00.
     * 24 = khách hủy, 11 = hết hạn chờ thanh toán, TransactionStatus 01 = chưa hoàn tất, 07 = nghi ngờ gian lận.
     */
    public static function mapOutcome(string $responseCode, string $transactionStatus): string
    {
        if ($responseCode === '00' && $transactionStatus === '00') {
            return GatewayResult::SUCCESS;
        }
        if (in_array($transactionStatus, ['01', '07'], true) || $responseCode === '07') {
            return GatewayResult::PENDING;
        }
        return match ($responseCode) {
            '24' => GatewayResult::CANCELLED,
            '11' => GatewayResult::EXPIRED,
            default => GatewayResult::FAILED,
        };
    }

    public function supportsQuery(): bool
    {
        return $this->isConfigured() && filter_var($this->cfg['api_url'] ?? '', FILTER_VALIDATE_URL);
    }

    /** API querydr chính thức. */
    public function query(array $attempt): ?GatewayResult
    {
        if (!$this->supportsQuery() || empty($attempt['gateway_create_date'])) {
            return null;
        }
        $req = [
            'vnp_RequestId' => substr(bin2hex(random_bytes(16)), 0, 32),
            'vnp_Version' => $this->cfg['version'] ?: '2.1.0',
            'vnp_Command' => 'querydr',
            'vnp_TmnCode' => $this->cfg['tmn_code'],
            'vnp_TxnRef' => $attempt['txn_ref'],
            'vnp_OrderInfo' => 'Truy van giao dich ' . preg_replace('/[^A-Za-z0-9]/', '', $attempt['txn_ref']),
            'vnp_TransactionDate' => $attempt['gateway_create_date'],
            'vnp_CreateDate' => self::formatDate(time()),
            'vnp_IpAddr' => $_SERVER['SERVER_ADDR'] ?? '127.0.0.1',
        ];
        $data = implode('|', [
            $req['vnp_RequestId'], $req['vnp_Version'], $req['vnp_Command'], $req['vnp_TmnCode'],
            $req['vnp_TxnRef'], $req['vnp_TransactionDate'], $req['vnp_CreateDate'], $req['vnp_IpAddr'], $req['vnp_OrderInfo'],
        ]);
        $req['vnp_SecureHash'] = hash_hmac('sha512', $data, $this->cfg['hash_secret']);

        $res = $this->http
            ? ($this->http)($this->cfg['api_url'], $req)
            : $this->postJson($this->cfg['api_url'], $req);
        if (!is_array($res)) {
            return null;
        }
        $res = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $res);
        if (empty($res['vnp_SecureHash'])) {
            Logger::warning('VNPAY querydr trả về không có checksum', ['code' => $res['vnp_ResponseCode'] ?? null, 'txn' => $attempt['txn_ref']]);
            return null;
        }
        $respData = implode('|', [
            $res['vnp_ResponseId'] ?? '', $res['vnp_Command'] ?? '', $res['vnp_ResponseCode'] ?? '', $res['vnp_Message'] ?? '',
            $res['vnp_TmnCode'] ?? '', $res['vnp_TxnRef'] ?? '', $res['vnp_Amount'] ?? '', $res['vnp_BankCode'] ?? '',
            $res['vnp_PayDate'] ?? '', $res['vnp_TransactionNo'] ?? '', $res['vnp_TransactionType'] ?? '',
            $res['vnp_TransactionStatus'] ?? '', $res['vnp_OrderInfo'] ?? '', $res['vnp_PromotionCode'] ?? '',
            $res['vnp_PromotionAmount'] ?? '',
        ]);
        $payload = $res;
        unset($payload['vnp_SecureHash']);
        if (!hash_equals(hash_hmac('sha512', $respData, $this->cfg['hash_secret']), strtolower($res['vnp_SecureHash']))) {
            return GatewayResult::invalid($payload, 'Checksum phản hồi querydr không khớp', $attempt['txn_ref']);
        }
        if (($res['vnp_ResponseCode'] ?? '') !== '00') {
            // 91 = không tìm thấy giao dịch (khách chưa thanh toán), 94 = trùng request...
            Logger::info('VNPAY querydr không thành công', ['code' => $res['vnp_ResponseCode'] ?? '', 'txn' => $attempt['txn_ref']]);
            return null;
        }
        if (($res['vnp_TxnRef'] ?? '') !== $attempt['txn_ref'] || ($res['vnp_TmnCode'] ?? '') !== $this->cfg['tmn_code']) {
            return GatewayResult::invalid($payload, 'querydr trả về giao dịch khác', $attempt['txn_ref']);
        }
        $raw = $res['vnp_Amount'] ?? '';
        $amount = ctype_digit($raw) && ((int) $raw % 100 === 0) ? intdiv((int) $raw, 100) : -1;
        $ts = $res['vnp_TransactionStatus'] ?? '';
        $outcome = match ($ts) {
            '00' => GatewayResult::SUCCESS,
            '01', '05', '06', '07' => GatewayResult::PENDING,
            default => GatewayResult::FAILED,
        };
        return new GatewayResult(true, $attempt['txn_ref'], $amount, $outcome, '00', $ts,
            $res['vnp_TransactionNo'] ?? null, $res['vnp_BankCode'] ?? null, $res['vnp_PayDate'] ?? null,
            'querydr TransactionStatus=' . $ts, $payload);
    }

    private function postJson(string $url, array $body): ?array
    {
        if (!function_exists('curl_init')) {
            Logger::error('Thiếu extension curl để gọi VNPAY querydr');
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => (int) $this->cfg['http_timeout'],
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $out = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($out === false || $code >= 400) {
            Logger::warning('Gọi VNPAY querydr lỗi', ['http' => $code, 'error' => $err]);
            return null;
        }
        $d = json_decode((string) $out, true);
        return is_array($d) ? $d : null;
    }
}
