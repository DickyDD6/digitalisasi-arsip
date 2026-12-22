<?php

namespace Tests\Unit;

use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use Illuminate\Http\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NotificationResourceActionUrlTest extends TestCase
{
    private function actionUrl(mixed $value): mixed
    {
        $notification = new Notification();
        $notification->setRawAttributes(['action_url' => $value]);

        $data = (new NotificationResource($notification))->toArray(new Request());

        return $data['action_url'];
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function acceptedProvider(): array
    {
        return [
            'path dokumen' => ['/documents/123'],
            'path notifikasi' => ['/notifications'],
            'path dengan query' => ['/system-settings?tab=system'],
        ];
    }

    #[DataProvider('acceptedProvider')]
    public function test_internal_paths_are_accepted(mixed $value): void
    {
        $this->assertSame($value, $this->actionUrl($value));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function rejectedProvider(): array
    {
        return [
            'url eksternal' => ['https://evil.example'],
            'protocol relative' => ['//evil.example'],
            'backslash' => ['/\\evil.example'],
            'encoded slash ganda' => ['/%2f%2fevil.example'],
            'encoded backslash' => ['/%5cevil.example'],
            'CRLF' => ["/notifications\r\nX-Injected: 1"],
            'null' => [null],
            'string kosong' => [''],
            'bukan string array' => [['https://evil.example']],
            'bukan string angka' => [123],
            'path traversal' => ['/documents/../../manage-user'],
            'path traversal encoded' => ['/%2e%2e/%2e%2e/manage-user'],
        ];
    }

    #[DataProvider('rejectedProvider')]
    public function test_external_or_invalid_values_return_null(mixed $value): void
    {
        $this->assertNull($this->actionUrl($value));
    }
}
