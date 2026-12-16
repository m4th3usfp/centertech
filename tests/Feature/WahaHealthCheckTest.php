<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WahaHealthCheckTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'whatsapp.waha.alert_phones' => ['5534900000000', '5519900000001'],
            // Lista inteira: contas locais de teste da máquina não entram neste teste.
            'whatsapp.waha.accounts' => [
                'center' => ['base_url' => 'http://center.local', 'api_key' => 'key-center', 'session' => 'CENTER'],
                'genius' => ['base_url' => 'http://genius.local', 'api_key' => 'key-genius', 'session' => 'GENIUS'],
            ],
        ]);
    }

    public function test_both_working_does_nothing_and_clears_the_painel_banner(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'WORKING']),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
        ]);

        $this->artisan('whatsapp:waha:health-check')->assertSuccessful();

        $this->assertSame([], Cache::get('waha_down_stores'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/restart') || str_contains($r->url(), '/sendText'));
    }

    public function test_first_time_down_tries_to_restart_but_does_not_alert_yet(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'FAILED']),
            'http://center.local/api/sessions/CENTER/restart' => Http::response([]),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
        ]);

        $this->artisan('whatsapp:waha:health-check')->assertFailed();

        Http::assertSent(fn ($r) => $r->url() === 'http://center.local/api/sessions/CENTER/restart');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/sendText'));
        $this->assertSame(['center'], Cache::get('waha_down_stores'));
    }

    public function test_still_down_on_the_next_check_sends_a_real_whatsapp_alert_via_the_working_store(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'SCAN_QR_CODE']),
            'http://center.local/api/sessions/CENTER/restart' => Http::response([]),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
            'http://genius.local/api/sendText' => Http::response([], 201),
        ]);

        $this->artisan('whatsapp:waha:health-check'); // 1ª checagem: só tenta reconectar
        $this->artisan('whatsapp:waha:health-check'); // 2ª checagem: continua caído, alerta

        foreach (['5534900000000', '5519900000001'] as $phone) {
            Http::assertSent(function ($request) use ($phone) {
                return $request->url() === 'http://genius.local/api/sendText'
                    && $request['session'] === 'GENIUS'
                    && $request['chatId'] === "{$phone}@c.us"
                    && str_contains($request['text'], 'CENTER');
            });
        }
    }

    public function test_once_alerted_it_does_not_send_a_second_whatsapp_while_still_down(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'SCAN_QR_CODE']),
            'http://center.local/api/sessions/CENTER/restart' => Http::response([]),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
            'http://genius.local/api/sendText' => Http::response([], 201),
        ]);

        $this->artisan('whatsapp:waha:health-check'); // tenta reconectar
        $this->artisan('whatsapp:waha:health-check'); // alerta
        $this->artisan('whatsapp:waha:health-check'); // continua caído, já alertou

        // 2 números configurados, 1 episódio de alerta só = 2 envios no total (1 por número).
        $sent = Http::recorded(fn ($request) => $request->url() === 'http://genius.local/api/sendText');
        $this->assertCount(2, $sent);
    }

    public function test_both_stores_down_cannot_whatsapp_but_still_feeds_the_painel_banner(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'SCAN_QR_CODE']),
            'http://center.local/api/sessions/CENTER/restart' => Http::response([]),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'FAILED']),
            'http://genius.local/api/sessions/GENIUS/restart' => Http::response([]),
        ]);

        $this->artisan('whatsapp:waha:health-check');
        $this->artisan('whatsapp:waha:health-check');

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/sendText'));
        $this->assertEqualsCanonicalizing(['center', 'genius'], Cache::get('waha_down_stores'));
    }

    public function test_waiting_for_qr_code_is_not_restarted(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::response(['status' => 'SCAN_QR_CODE']),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
            'http://genius.local/api/sendText' => Http::response([], 201),
        ]);

        // Meia hora no ritmo real do agendador (5 em 5 min), passando do prazo de 15 min da tentativa.
        foreach (range(1, 6) as $check) {
            $this->artisan('whatsapp:waha:health-check');
            $this->travel(5)->minutes();
        }

        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/restart'));
        $this->assertCount(2, Http::recorded(fn ($r) => str_contains($r->url(), '/sendText')));
    }

    public function test_only_one_alert_per_outage_and_a_new_one_after_it_comes_back_and_falls_again(): void
    {
        $center = 'SCAN_QR_CODE';
        Http::fake([
            'http://center.local/api/sessions/CENTER' => function () use (&$center) {
                return Http::response(['status' => $center]);
            },
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
            'http://genius.local/api/sendText' => Http::response([], 201),
        ]);
        $alerts = fn () => Http::recorded(fn ($r) => str_contains($r->url(), '/sendText'))->count();
        $check = function (int $times) {
            foreach (range(1, $times) as $i) {
                $this->artisan('whatsapp:waha:health-check');
                $this->travel(5)->minutes();
            }
        };

        $check(8);
        $this->travel(3)->days();
        $check(8);

        $this->assertSame(2, $alerts(), '2 números, 1 aviso cada, mesmo depois de dias caída');

        $center = 'WORKING';
        $check(1);
        $center = 'SCAN_QR_CODE';
        $check(8);

        $this->assertSame(4, $alerts(), 'queda nova avisa de novo, uma vez');
    }

    public function test_recovering_clears_the_cached_state_and_the_banner(): void
    {
        Http::fake([
            'http://center.local/api/sessions/CENTER' => Http::sequence()
                ->push(['status' => 'SCAN_QR_CODE'])
                ->push(['status' => 'WORKING']),
            'http://center.local/api/sessions/CENTER/restart' => Http::response([]),
            'http://genius.local/api/sessions/GENIUS' => Http::response(['status' => 'WORKING']),
        ]);

        $this->artisan('whatsapp:waha:health-check'); // cai, tenta reconectar
        $this->assertSame(['center'], Cache::get('waha_down_stores'));

        $this->artisan('whatsapp:waha:health-check')->assertSuccessful(); // voltou

        $this->assertSame([], Cache::get('waha_down_stores'));
        $this->assertFalse(Cache::has('waha_restart_attempted:center'));
    }
}
