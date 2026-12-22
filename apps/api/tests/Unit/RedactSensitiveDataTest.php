<?php

namespace Tests\Unit;

use App\Logging\RedactSensitiveData;
use Illuminate\Log\Logger;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;
use Tests\TestCase;

class RedactSensitiveDataTest extends TestCase
{
    /**
     * @param  array<mixed>  $context
     * @param  array<mixed>  $extra
     * @return array{context: array<mixed>, extra: array<mixed>, message: string}
     */
    private function process(array $context, array $extra = [], string $message = 'Log message'): array
    {
        $monolog = new MonologLogger('test');
        $handler = new TestHandler();
        $monolog->pushHandler($handler);

        $laravelLogger = new Logger($monolog);
        (new RedactSensitiveData)($laravelLogger);

        // Processor tambahan dipasang setelah tap agar berjalan sebelum redaksi
        // (Monolog menjalankan processor dengan urutan push terakhir lebih dulu).
        $monolog->pushProcessor(
            static fn (LogRecord $record): LogRecord => $record->with(extra: $extra)
        );

        $laravelLogger->error($message, $context);

        $records = $handler->getRecords();
        $this->assertCount(1, $records);

        return [
            'context' => $records[0]->context,
            'extra' => $records[0]->extra,
            'message' => $records[0]->message,
        ];
    }

    public function test_redacts_sensitive_keys_with_case_and_format_variations(): void
    {
        $result = $this->process([
            'password' => 'secret-password',
            'PASSWORD' => 'secret-upper',
            'Password' => 'secret-title',
            'Authorization' => 'Bearer secret-token-value',
            'Cookie' => 'laravel_session=secret-cookie',
            'session_id' => 'secret-session',
            'client_secret' => 'secret-client',
            'api_key' => 'secret-api-key',
            'Access-Key' => 'secret-access-key',
            'APP_KEY' => 'base64:secret-app-key',
            'X-XSRF-TOKEN' => 'secret-xsrf',
            'user_id' => 42,
            'email' => 'user@example.com',
            'action' => 'upload',
        ]);

        foreach ([
            'password', 'PASSWORD', 'Password', 'Authorization', 'Cookie',
            'session_id', 'client_secret', 'api_key', 'Access-Key', 'APP_KEY',
            'X-XSRF-TOKEN',
        ] as $key) {
            $this->assertSame('[REDACTED]', $result['context'][$key], "Key {$key} harus diredaksi");
        }

        $this->assertSame(42, $result['context']['user_id']);
        $this->assertSame('user@example.com', $result['context']['email']);
        $this->assertSame('upload', $result['context']['action']);

        $serialized = json_encode($result['context'], JSON_THROW_ON_ERROR);
        foreach (['secret-password', 'secret-upper', 'secret-title', 'secret-token-value', 'secret-cookie', 'secret-session', 'secret-client', 'secret-api-key', 'secret-access-key', 'secret-app-key', 'secret-xsrf'] as $needle) {
            $this->assertStringNotContainsString($needle, $serialized);
        }
    }

    public function test_redacts_nested_context_and_sensitive_array_values(): void
    {
        $result = $this->process([
            'user' => [
                'name' => 'Budi',
                'profile' => [
                    'Password' => 'nested-password',
                    'safe' => 'keep-me',
                ],
                'tokens' => ['first' => 'nested-token-1', 'second' => 'nested-token-2'],
            ],
            'items' => [
                ['note' => 'token=token-in-string', 'label' => 'dokumen'],
                ['note' => 'aman', 'label' => 'arsip'],
            ],
        ]);

        $this->assertSame('Budi', $result['context']['user']['name']);
        $this->assertSame('keep-me', $result['context']['user']['profile']['safe']);
        $this->assertSame('[REDACTED]', $result['context']['user']['profile']['Password']);
        $this->assertSame('[REDACTED]', $result['context']['user']['tokens']);
        $this->assertSame('dokumen', $result['context']['items'][0]['label']);
        $this->assertSame('token=[REDACTED]', $result['context']['items'][0]['note']);
        $this->assertSame('aman', $result['context']['items'][1]['note']);

        $serialized = json_encode($result['context'], JSON_THROW_ON_ERROR);
        foreach (['nested-password', 'nested-token-1', 'nested-token-2', 'token-in-string'] as $needle) {
            $this->assertStringNotContainsString($needle, $serialized);
        }
    }

    public function test_redacts_sensitive_values_in_extra(): void
    {
        $result = $this->process(
            ['safe' => 'context-value'],
            [
                'Authorization' => 'Bearer extra-bearer-token',
                'nested' => ['APP_KEY' => 'extra-app-key', 'keep' => 'extra-safe'],
            ]
        );

        $this->assertSame('[REDACTED]', $result['extra']['Authorization']);
        $this->assertSame('[REDACTED]', $result['extra']['nested']['APP_KEY']);
        $this->assertSame('extra-safe', $result['extra']['nested']['keep']);
        $this->assertSame('context-value', $result['context']['safe']);
    }

    public function test_redacts_bearer_token_and_password_patterns_in_strings(): void
    {
        $result = $this->process([
            'header' => 'Authorization: Bearer abc.def-123_xyz==',
            'query' => 'user=admin&password=hunter2&active=1',
            'json' => '{"password":"json-secret","api_key":"json-key","name":"ok"}',
            'basic' => 'Authorization: Basic dXNlcjpwYXNz',
            'safe' => 'Deskripsi dokumen tanpa data rahasia',
        ]);

        $this->assertStringContainsString('Bearer [REDACTED]', $result['context']['header']);
        $this->assertStringContainsString('password=[REDACTED]', $result['context']['query']);
        $this->assertStringContainsString('"password":"[REDACTED]"', $result['context']['json']);
        $this->assertStringContainsString('"api_key":"[REDACTED]"', $result['context']['json']);
        $this->assertStringContainsString('Basic [REDACTED]', $result['context']['basic']);
        $this->assertSame('Deskripsi dokumen tanpa data rahasia', $result['context']['safe']);

        $serialized = json_encode($result['context'], JSON_THROW_ON_ERROR);
        foreach (['abc.def-123_xyz==', 'hunter2', 'json-secret', 'json-key', 'dXNlcjpwYXNz'] as $needle) {
            $this->assertStringNotContainsString($needle, $serialized);
        }
    }

    public function test_logging_channels_use_redaction_tap(): void
    {
        foreach (['single', 'daily', 'stderr'] as $channel) {
            $this->assertContains(
                RedactSensitiveData::class,
                config("logging.channels.{$channel}.tap", []),
                "Channel {$channel} harus memakai tap redaksi"
            );
        }
    }
}
