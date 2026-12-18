<?php
namespace App\AI;

/** POST JSON qua cURL với timeout. Không log header (chứa API key). */
final class HttpJsonClient
{
    public static function post(string $url, array $headers, array $body, int $timeout): array
    {
        if (!function_exists('curl_init')) {
            throw new AiProviderException('Máy chủ thiếu extension curl.');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            // Một số mạng/máy Windows treo khi đi IPv6 -> ưu tiên IPv4
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            // HTTP/1.1: tránh trường hợp một số bản cURL trên Windows treo với HTTP/2
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        ]);
        $raw = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        $tConnect = round((float) curl_getinfo($ch, CURLINFO_CONNECT_TIME), 2);
        $tTotal = round((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME), 2);
        $tTls = round((float) curl_getinfo($ch, CURLINFO_APPCONNECT_TIME), 2);
        $ip = (string) curl_getinfo($ch, CURLINFO_PRIMARY_IP);
        curl_close($ch);
        if ($raw === false) {
            // Ghi rõ nguyên nhân (không chứa API key) để chẩn đoán: treo lúc kết nối hay lúc chờ trả lời
            $detail = " (curl $errno: " . mb_substr($err, 0, 120) . "; IP $ip, TCP {$tConnect}s, TLS {$tTls}s, tổng {$tTotal}s)";
            throw new AiProviderException(($errno === CURLE_OPERATION_TIMEDOUT ? 'Hết thời gian chờ nhà cung cấp AI' : 'Không kết nối được nhà cung cấp AI') . $detail, $errno === CURLE_OPERATION_TIMEDOUT ? 408 : 0);
        }
        $data = json_decode((string) $raw, true);
        if ($status >= 400 || !is_array($data)) {
            $err = is_array($data) ? ($data['error'] ?? ($data[0]['error'] ?? null)) : null; // Gemini có thể trả mảng [{error}]
            $msg = is_array($err) ? (string) ($err['message'] ?? $err['status'] ?? $err['type'] ?? '') : '';
            throw new AiProviderException('Nhà cung cấp AI trả lỗi HTTP ' . $status . ($msg !== '' ? ': ' . mb_substr($msg, 0, 160) : ''), $status);
        }
        return $data;
    }
}
