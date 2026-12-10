<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Store;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Copia MariaDB → Postgres com dados FABRICADOS (nunca o banco real). Roda na suíte padrão
 * (MariaDB) quando o container pgsql está de pé, usando o banco "testing" dele; sem ele, é pulado.
 */
class DbCopyMariadbToPgTest extends TestCase
{
    use RefreshDatabase;

    private const TARGET = 'pgsql_target';

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            $this->markTestSkipped('A origem precisa ser o MariaDB.');
        }

        config([
            'database.connections.pgsql_target.host' => 'pgsql',
            'database.connections.pgsql_target.database' => 'testing',
            'database.connections.pgsql_target.username' => 'postgres',
            'database.connections.pgsql_target.password' => 'password',
            'database.connections.pgsql_target.sslmode' => 'disable',
        ]);
        DB::purge(self::TARGET);

        try {
            DB::connection(self::TARGET)->getPdo();
        } catch (\Throwable) {
            $this->markTestSkipped('Postgres de destino indisponível.');
        }

        // Esquema novo e vazio no destino (migrate:fresh só no banco de teste do Postgres).
        $this->assertSame('testing', DB::connection(self::TARGET)->getDatabaseName());
        Artisan::call('migrate:fresh', ['--database' => self::TARGET, '--force' => true]);
    }

    public function test_copies_users_leads_and_messages_intact_and_new_rows_still_work(): void
    {
        $sentAt = Carbon::create(2026, 10, 20, 14, 30, 0, 'America/Sao_Paulo');
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = User::factory()->create(['email' => 'dono@exemplo.com', 'password' => Hash::make('segredo-123'), 'role' => 'owner', 'owner_slot' => 1, 'can_decide' => true]);
        $customer = Customer::create(['phone' => '5534999990001', 'name' => 'José 😀']);
        $open = Lead::create(['customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'open',
            'products' => ['iPhone 13 📱'], 'product_category_locked' => true, 'last_contact_at' => $sentAt]);
        $gone = Lead::create(['customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'lost']);
        $gone->delete();
        $account = WhatsappAccount::create(['store_id' => $store->id, 'label' => 'WhatsApp CENTER', 'provider' => 'waha', 'provider_account_ref' => 's']);
        $chat = WhatsappChat::create(['whatsapp_account_id' => $account->id, 'chat_key' => 'AbC', 'jid' => 'x@c.us', 'kind' => 'individual']);
        WhatsappMessage::create(['whatsapp_account_id' => $account->id, 'whatsapp_chat_id' => $chat->id, 'external_id' => 'M1',
            'direction' => 'in', 'type' => 'text', 'body' => "Olá, ção\0!", 'sent_at' => $sentAt, 'source' => 'waha',
            'payload' => ['a' => ['b' => "ç😀\0", 'literal' => '\u0000']]]);

        $this->artisan('db:copy-mariadb-to-pg', ['--from' => 'mariadb'])
            ->expectsOutputToContain('as contagens batem')
            ->expectsOutputToContain('byte(s) nulo(s)')
            ->assertExitCode(0);

        $target = DB::connection(self::TARGET);
        $copiedUser = $target->table('users')->where('id', $user->id)->first();
        $this->assertTrue(Hash::check('segredo-123', $copiedUser->password), 'a senha do usuário se perdeu');

        $lead = $target->table('leads')->where('id', $open->id)->first();
        $this->assertSame(['iPhone 13 📱'], json_decode($lead->products, true));
        $this->assertTrue((bool) $lead->product_category_locked);
        $this->assertTrue($sentAt->equalTo(Carbon::parse($lead->last_contact_at, config('app.timezone'))), 'last_contact_at deslocou');
        $this->assertNotNull($target->table('leads')->where('id', $gone->id)->value('deleted_at'), 'soft delete se perdeu');

        $message = $target->table('whatsapp_messages')->first();
        $this->assertSame('Olá, ção!', $message->body);
        $this->assertSame(['a' => ['b' => 'ç😀', 'literal' => '\u0000']], json_decode($message->payload, true));
        $this->assertTrue($sentAt->equalTo(Carbon::parse($message->sent_at, config('app.timezone'))), 'sent_at deslocou');

        // Sem acertar as sequências, este cadastro daria "id repetido".
        $newId = $target->table('stores')->insertGetId(['code' => 'NOVA', 'name' => 'NOVA', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertGreaterThan($store->id, $newId);

        // A regra de "um lead aberto por cliente e loja" continua valendo no destino.
        $this->expectException(UniqueConstraintViolationException::class);
        $target->table('leads')->insert(['customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_dry_run_writes_nothing(): void
    {
        Store::create(['code' => 'CENTER', 'name' => 'CENTER']);

        $this->artisan('db:copy-mariadb-to-pg', ['--from' => 'mariadb', '--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, DB::connection(self::TARGET)->table('stores')->count());
    }

    public function test_refuses_a_target_that_already_has_data_and_changes_nothing(): void
    {
        Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        DB::connection(self::TARGET)->table('stores')->insert(['code' => 'X', 'name' => 'X', 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('db:copy-mariadb-to-pg', ['--from' => 'mariadb'])
            ->expectsOutputToContain('já tem dados')
            ->assertExitCode(1);

        $this->assertSame(1, DB::connection(self::TARGET)->table('stores')->count());
    }

    public function test_refuses_a_target_that_is_not_postgres(): void
    {
        $this->artisan('db:copy-mariadb-to-pg', ['--from' => 'mariadb', '--to' => 'mariadb'])->assertExitCode(1);
    }
}
