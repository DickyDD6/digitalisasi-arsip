<?php

namespace Tests\Unit;

use App\Support\PublicErrorMessage;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PublicErrorMessageTest extends TestCase
{
    /**
     * @return array<string, array{0: \Throwable}>
     */
    public static function internalErrorProvider(): array
    {
        return [
            'SQLSTATE' => [new RuntimeException('SQLSTATE[HY000] [2002] Connection refused')],
            'PDOException' => [new PDOException('pesan apa pun dari driver')],
            'DSN mysql' => [new RuntimeException('mysql:host=db.internal.example;port=3306;dbname=arsip')],
            'DSN pgsql' => [new RuntimeException('pgsql:host=10.0.0.5;dbname=arsip')],
            'database host' => [new RuntimeException("Host 'db.internal.example' is not allowed to connect")],
            'IP host' => [new RuntimeException('Connection refused to 10.0.0.5:3306')],
            'path linux' => [new RuntimeException('Cannot open /var/www/html/apps/api/.env')],
            'path windows' => [new RuntimeException('Cannot open C:\\www\\app\\config\\app.php')],
            'file php' => [new RuntimeException('Undefined variable in /srv/app/Controller.php')],
            'access denied' => [new RuntimeException("Access denied for user 'arsip'@'10.0.0.5'")],
            'password credential' => [new RuntimeException('password=supersecret123')],
            'APP_KEY' => [new RuntimeException('APP_KEY=base64:abcdef')],
            'URL endpoint' => [new RuntimeException('Gagal menghubungi https://storage.example.com/bucket')],
            'stack trace' => [new RuntimeException('Stack trace: #0 /app/foo.php(10)')],
            'empty message' => [new RuntimeException('   ')],
        ];
    }

    #[DataProvider('internalErrorProvider')]
    public function test_internal_details_are_replaced_with_fallback(\Throwable $error): void
    {
        $fallback = 'Pesan umum untuk pengguna.';

        $this->assertSame($fallback, PublicErrorMessage::forClient($error, $fallback));
    }

    /**
     * @return array<string, array{0: \Throwable}>
     */
    public static function safeDomainErrorProvider(): array
    {
        return [
            'checksum' => [new RuntimeException('Checksum tidak cocok: tersimpan abc, hasil unduhan def.')],
            'konfigurasi' => [new RuntimeException('Disk backup belum dikonfigurasi. Isi R2_BACKUP_BUCKET atau kredensial R2 utama terlebih dahulu.')],
            'gzip rusak' => [new RuntimeException('Arsip backup tidak dapat dibuka (gzip rusak).')],
            'jumlah baris' => [new RuntimeException('Jumlah baris tidak cocok: users (3 vs 4).')],
        ];
    }

    #[DataProvider('safeDomainErrorProvider')]
    public function test_safe_domain_messages_are_preserved(\Throwable $error): void
    {
        $fallback = 'Pesan umum untuk pengguna.';

        $this->assertSame(trim($error->getMessage()), PublicErrorMessage::forClient($error, $fallback));
    }
}
