<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WahaOpsCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'whatsapp.waha.alert_phones' => ['5534900000000'],
            'whatsapp.waha.accounts' => [
                'center' => ['base_url' => 'http://center.local', 'api_key' => 'a', 'session' => 'CENTER'],
                'genius' => ['base_url' => 'http://genius.local', 'api_key' => 'b', 'session' => 'GENIUS'],
            ],
        ]);
    }

    public function test_status_prints_only_the_session_status(): void
    {
        Http::fake(['http://center.local/api/sessions/CENTER' => Http::response(['status' => 'WORKING'])]);

        $this->assertSame(0, Artisan::call('whatsapp:waha:status CENTER'));
        $this->assertSame('WORKING', trim(Artisan::output()));
        $this->artisan('whatsapp:waha:status outra')->assertFailed();
    }

    public function test_health_check_leaves_a_store_in_maintenance_alone(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'STARTING']),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
        ]);

        $this->artisan('whatsapp:waha:maintenance center')->assertSuccessful();
        $this->artisan('whatsapp:waha:health-check');
        $this->artisan('whatsapp:waha:health-check');

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/restart') || str_contains($r->url(), '/sendText'));
        $this->assertSame(['center'], Cache::get('waha_down_stores'));
    }

    public function test_maintenance_expires_even_when_asked_for_too_long_and_can_be_cleared(): void
    {
        $this->artisan('whatsapp:waha:maintenance center --minutes=9999')->assertSuccessful();
        $this->travel(31)->minutes();
        $this->assertFalse(Cache::has('waha_maintenance:center'));

        $this->artisan('whatsapp:waha:maintenance center')->assertSuccessful();
        $this->artisan('whatsapp:waha:maintenance center --clear')->assertSuccessful();
        $this->assertFalse(Cache::has('waha_maintenance:center'));
    }

    public function test_ops_alert_uses_a_working_store_and_fails_when_there_is_none(): void
    {
        $genius = 'WORKING';
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'FAILED']),
            'http://genius.local/api/sessions/GENIUS' => function () use (&$genius) {
                return Http::response(['status' => $genius]);
            },
            'http://genius.local/api/sendText' => Http::response([], 201),
        ]);

        $this->artisan('whatsapp:ops:alert', ['message' => 'Backup falhou'])->assertSuccessful();
        Http::assertSent(fn ($r) => str_contains($r->url(), '/sendText') && str_contains($r['text'], 'Backup falhou'));

        $genius = 'FAILED';
        $this->artisan('whatsapp:ops:alert', ['message' => 'Backup falhou'])->assertFailed();
    }
}
