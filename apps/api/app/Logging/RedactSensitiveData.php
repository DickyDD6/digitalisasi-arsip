<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * Redaksi data sensitif pada context/extra log Monolog.
 *
 * Password, token, cookie, session, dan credential lain tidak boleh masuk ke
 * berkas log atau log stream. Processor ini mengganti nilai pada key sensitif
 * dengan "[REDACTED]" (termasuk nilai array di bawah key sensitif) dan
 * menutupi nilai rahasia yang tertanam di pesan teks.
 */
class RedactSensitiveData
{
    private const SENSITIVE_KEYS = [
        'password',
        'passwd',
        'token',
        'authorization',
        'cookie',
        'secret',
        'apikey',
        'accesskey',
        'privatekey',
        'appkey',
        'credential',
        'session',
        'csrf',
        'xsrf',
        'setcookie',
    ];

    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(function (LogRecord $record): LogRecord {
            return $record->with(
                context: $this->redact($record->context),
                extra: $this->redact($record->extra),
            );
        });
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            // Cek key sensitif lebih dulu agar nilai array/objek di bawah key
            // sensitif juga tidak lolos ke log.
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $data[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->redact($value);

                continue;
            }

            if (is_string($value)) {
                $data[$key] = $this->redactString($value);
            }
        }

        return $data;
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(str_replace(['_', '-', ' ', '.'], '', $key));

        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function redactString(string $value): string
    {
        $value = preg_replace(
            '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i',
            '$1[REDACTED]',
            $value
        ) ?? $value;

        $value = preg_replace(
            '/(Basic\s+)[A-Za-z0-9+\/=]+/i',
            '$1[REDACTED]',
            $value
        ) ?? $value;

        return preg_replace(
            '/((?:["\']?(?:password|passwd|secret|token|api[_-]?key|access[_-]?key)["\']?)\s*[=:]\s*["\']?)([^\s"\'&,;}\]]+)/i',
            '$1[REDACTED]',
            $value
        ) ?? $value;
    }
}
