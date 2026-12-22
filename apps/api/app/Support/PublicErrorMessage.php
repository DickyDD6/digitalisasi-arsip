<?php

namespace App\Support;

use PDOException;
use Throwable;

/**
 * Batasi pesan error yang dikembalikan ke pengguna atau disimpan di database.
 *
 * Pesan domain yang aman (mis. "Checksum tidak cocok") dipertahankan. Pesan
 * yang memuat detail internal (SQLSTATE, host/database DSN, path server, nama
 * berkas PHP, atau credential) diganti pesan umum. Detail lengkap tetap
 * tercatat di log server.
 */
class PublicErrorMessage
{
    public static function forClient(Throwable $e, string $fallback): string
    {
        $message = trim($e->getMessage());

        if ($message === '' || $e instanceof PDOException || self::containsInternalDetail($message)) {
            return $fallback;
        }

        return $message;
    }

    private static function containsInternalDetail(string $message): bool
    {
        return preg_match(
            '/(SQLSTATE|SQL syntax|Stack trace|Access denied|dbname=|\b(?:mysql|pgsql|sqlite):|\.php\b|\/var\/|\/home\/|\/www\/|\/srv\/|[A-Z]:\\\\|vendor\/|APP_KEY|DB_(?:HOST|USERNAME|PASSWORD|DATABASE)|password|passwd|credential|secret|\bhost\s*[=:]|Host\s+\'|localhost|127\.0\.0\.1|(?:\d{1,3}\.){3}\d{1,3}|[a-z0-9-]+\.(?:internal|local|lan|corp)\b|@[A-Za-z0-9.-]+|https?:\/\/)/i',
            $message
        ) === 1;
    }
}
