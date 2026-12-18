<?php
namespace App\Core;

/**
 * Gửi email.
 *  - MAIL_DRIVER=log : ghi file .eml vào storage/mail (môi trường development, chưa có SMTP).
 *  - MAIL_DRIVER=smtp: client SMTP tối giản (STARTTLS/SSL + AUTH LOGIN). Xem docs/VAN_HANH.md.
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $textBody): bool
    {
        $cfg = App::config('mail');
        $fromName = '=?UTF-8?B?' . base64_encode($cfg['from_name']) . '?=';
        $headers = [
            'From' => $fromName . ' <' . $cfg['from_address'] . '>',
            'To' => $to,
            'Subject' => '=?UTF-8?B?' . base64_encode($subject) . '?=',
            'Date' => date('r'),
            'Message-ID' => '<' . bin2hex(random_bytes(8)) . '@' . (parse_url((string) App::config('url'), PHP_URL_HOST) ?: 'localhost') . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'base64',
        ];
        $raw = '';
        foreach ($headers as $k => $v) {
            $raw .= "$k: $v\r\n";
        }
        $raw .= "\r\n" . chunk_split(base64_encode($textBody));

        if ($cfg['driver'] === 'smtp') {
            try {
                self::smtp($cfg, $to, $raw);
                return true;
            } catch (\Throwable $e) {
                Logger::error('Gửi mail SMTP thất bại', ['to' => $to, 'error' => $e->getMessage()]);
                return false;
            }
        }
        $dir = App::config('storage') . '/mail';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml';
        // Kèm bản text dễ đọc để demo
        $readable = "To: $to\nSubject: $subject\n\n$textBody\n";
        file_put_contents($file, $raw);
        file_put_contents(substr($file, 0, -4) . '.txt', $readable);
        Logger::info('Mail (driver=log) đã ghi file', ['to' => $to, 'file' => basename($file)]);
        return true;
    }

    private static function smtp(array $cfg, string $to, string $raw): void
    {
        $host = $cfg['smtp_host'];
        $port = $cfg['smtp_port'];
        $enc = strtolower($cfg['smtp_encryption']);
        if (!$host) {
            throw new \RuntimeException('Chưa cấu hình SMTP_HOST');
        }
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $fp = stream_socket_client($remote, $errno, $errstr, 15);
        if (!$fp) {
            throw new \RuntimeException("Không kết nối được SMTP: $errstr");
        }
        stream_set_timeout($fp, 15);
        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function (string $c, array $ok) use ($fp, $read): string {
            fwrite($fp, $c . "\r\n");
            $r = $read();
            if (!in_array((int) substr($r, 0, 3), $ok, true)) {
                throw new \RuntimeException('SMTP lỗi ở lệnh ' . strtok($c, ' ') . ': ' . trim($r));
            }
            return $r;
        };
        $read();
        $cmd('EHLO lumiere.local', [250]);
        if ($enc === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new \RuntimeException('STARTTLS thất bại');
            }
            $cmd('EHLO lumiere.local', [250]);
        }
        if ($cfg['smtp_username'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($cfg['smtp_username']), [334]);
            $cmd(base64_encode($cfg['smtp_password']), [235]);
        }
        $cmd('MAIL FROM:<' . $cfg['from_address'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $body = preg_replace('/^\./m', '..', $raw);
        $cmd($body . "\r\n.", [250]);
        $cmd('QUIT', [221]);
        fclose($fp);
    }
}
