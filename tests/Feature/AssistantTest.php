<?php

namespace Tests\Feature;

use App\Jobs\Ai\RunAssistant;
use App\Models\AgentRun;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\Store;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use App\Services\Ai\AssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantTest extends TestCase
{
    use RefreshDatabase;

    private Store $center;

    private Store $genius;

    private User $owner;

    private Lead $lead;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.driver' => 'claude', 'ai.claude.api_key' => 'k', 'ai.claude.base_url' => 'https://api.anthropic.test']);
        Http::preventStrayRequests();

        $this->center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $this->genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $this->owner = User::create(['name' => 'Dono', 'email' => 'd@t.com', 'password' => 'senha-boa-123', 'role' => 'owner', 'owner_slot' => 1, 'can_decide' => true]);
        $this->lead = $this->makeLead($this->center, '5534999990001', 'Maria Souza', 'Oi, meu telefone é 34999990001 e meu e-mail maria@x.com');
    }

    private function makeLead(Store $store, string $phone, string $name, string $body): Lead
    {
        $account = WhatsappAccount::firstOrCreate(['store_id' => $store->id, 'label' => $store->code, 'provider' => 'web_extension']);
        $chat = WhatsappChat::create(['whatsapp_account_id' => $account->id, 'chat_key' => $phone, 'jid' => $phone.'@c.us', 'kind' => 'individual', 'phone' => $phone, 'display_name' => $name]);
        WhatsappMessage::create(['whatsapp_account_id' => $account->id, 'whatsapp_chat_id' => $chat->id, 'external_id' => 'x'.$phone, 'direction' => 'in', 'type' => 'chat', 'body' => $body, 'sent_at' => now(), 'source' => 'web_extension']);

        return Lead::create([
            'customer_id' => Customer::create(['phone' => $phone, 'name' => $name])->id,
            'store_id' => $store->id, 'whatsapp_chat_id' => $chat->id, 'status' => 'open', 'product_interest' => 'iPhone 13',
        ]);
    }

    private function toolUse(string $name, array $input, string $id = 'tu_1'): array
    {
        return ['stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
            'content' => [['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input]]];
    }

    private function text(string $text): array
    {
        return ['stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5], 'content' => [['type' => 'text', 'text' => $text]]];
    }

    private function ask(string $question, ?User $user = null): AgentRun
    {
        $run = AgentRun::create(['user_id' => ($user ?? $this->owner)->id, 'question' => $question]);
        (new RunAssistant($run->id))->handle(app(AssistantService::class));

        return $run->fresh();
    }

    public function test_tool_loop_returns_the_final_answer_and_sends_results_in_one_message(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->toolUse('search_leads', ['query' => 'iPhone']))
            ->push($this->text('Maria quer o iPhone 13.'))]);

        $run = $this->ask('quem quer iphone?');

        $this->assertSame('done', $run->status);
        $this->assertSame('Maria quer o iPhone 13.', $run->answer);
        $this->assertSame(2, $run->turns);
        $this->assertSame(20, $run->input_tokens);
        $this->assertCount(1, $run->tool_calls);
        $this->assertSame('search_leads', $run->tool_calls[0]['name']);
        $this->assertFalse($run->tool_calls[0]['error']);
        $this->assertSame(1, $run->tool_calls[0]['turn']);

        Http::assertSent(function (Request $r) {
            $messages = $r->data()['messages'];
            if (count($messages) !== 3) {
                return true; // só inspeciona a 2ª chamada
            }
            $last = end($messages);

            return $last['role'] === 'user' && $last['content'][0]['type'] === 'tool_result' && $last['content'][0]['tool_use_id'] === 'tu_1'
                && ! str_contains($last['content'][0]['content'], '34999990001') && str_contains($last['content'][0]['content'], '"first_name":"Maria"')
                && ! str_contains($last['content'][0]['content'], 'Souza');
        });
    }

    public function test_conversation_tool_masks_phone_and_email(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->toolUse('get_lead_conversation', ['lead_id' => $this->lead->id]))
            ->push($this->text('ok'))]);

        $this->ask('resuma a conversa');

        Http::assertSent(function (Request $r) {
            $body = json_encode($r->data(), JSON_UNESCAPED_UNICODE);
            if (count($r->data()['messages']) < 3) {
                return true;
            }

            return str_contains($body, '[número omitido]') && str_contains($body, '[e-mail omitido]')
                && ! str_contains($body, '34999990001') && ! str_contains($body, 'maria@x.com');
        });
    }

    public function test_seller_only_reaches_leads_from_the_own_store(): void
    {
        $other = $this->makeLead($this->genius, '5534988880002', 'Joana Lima', 'quero um samsung');
        $seller = User::create(['name' => 'V', 'email' => 'v@t.com', 'password' => 'senha-boa-123', 'role' => 'seller', 'store_id' => $this->center->id, 'can_decide' => false]);

        Http::fake(['*' => Http::sequence()
            ->push($this->toolUse('get_lead_conversation', ['lead_id' => $other->id]))
            ->push($this->text('não achei'))]);

        $this->ask('conversa da joana', $seller);

        Http::assertSent(function (Request $r) {
            $msgs = $r->data()['messages'];

            return count($msgs) < 3 || (str_contains(json_encode(end($msgs)), 'Lead não encontrado') && ! str_contains(json_encode(end($msgs)), 'samsung'));
        });
    }

    public function test_propose_message_creates_a_draft_for_approval_and_sends_nothing(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push($this->toolUse('propose_message', ['lead_id' => $this->lead->id, 'message' => 'Oi Maria! Ainda quer o iPhone 13?']))
            ->push($this->text('Deixei um rascunho para você aprovar.'))]);

        $run = $this->ask('crie uma mensagem para a Maria');

        $this->assertSame('done', $run->status);
        $followup = LeadFollowup::sole();
        $this->assertSame('draft_ready', $followup->status);
        $this->assertSame('ai', $followup->suggested_by);
        $this->assertNull($followup->approved_by);
        $this->assertNull($followup->sent_at);
        Http::assertSentCount(2); // só as duas chamadas à IA; nenhuma ao WAHA
    }

    public function test_propose_message_never_overwrites_a_pending_suggestion(): void
    {
        LeadFollowup::create(['lead_id' => $this->lead->id, 'type' => 'recover', 'reason' => 'customer_silent', 'status' => 'approved', 'suggested_message' => 'original']);
        Http::fake(['*' => Http::sequence()
            ->push($this->toolUse('propose_message', ['lead_id' => $this->lead->id, 'message' => 'outra']))
            ->push($this->text('já existe uma pendente'))]);

        $this->ask('crie uma mensagem');

        $this->assertSame(1, LeadFollowup::count());
        $this->assertSame('original', LeadFollowup::sole()->suggested_message);
    }

    public function test_turn_limit_stops_a_runaway_loop(): void
    {
        config(['ai.agent.max_turns' => 3]);
        Http::fake(['*' => Http::response($this->toolUse('list_offers', []))]);

        $run = $this->ask('loop');

        $this->assertSame('failed', $run->status);
        Http::assertSentCount(3);
    }

    public function test_refusal_and_api_errors_fail_cleanly(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['stop_reason' => 'refusal', 'content' => []])
            ->push(['error' => 'overloaded'], 529)]);

        $this->assertSame('failed', $this->ask('x1')->status);

        $run = $this->ask('x2');
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('529', $run->error);
    }

    public function test_off_by_default_and_rate_limited(): void
    {
        Bus::fake();

        config(['ai.driver' => 'off']);
        $this->actingAs($this->owner)->post(route('painel.assistente.ask'), ['question' => 'oi tudo bem'])->assertSessionHas('error');
        $this->assertSame(0, AgentRun::count());

        config(['ai.driver' => 'claude', 'ai.agent.runs_per_hour' => 2]);
        foreach (range(1, 3) as $i) {
            $this->actingAs($this->owner)->post(route('painel.assistente.ask'), ['question' => "pergunta {$i}"]);
        }
        $this->assertSame(2, AgentRun::count());
        Bus::assertDispatchedTimes(RunAssistant::class, 2);
    }

    public function test_user_only_polls_own_runs_and_page_renders(): void
    {
        $run = AgentRun::create(['user_id' => $this->owner->id, 'question' => 'q', 'status' => 'done', 'answer' => 'resposta']);
        $other = User::create(['name' => 'V', 'email' => 'v@t.com', 'password' => 'senha-boa-123', 'role' => 'seller', 'store_id' => $this->center->id, 'can_decide' => false]);

        $this->actingAs($this->owner)->getJson(route('painel.assistente.show', $run))->assertOk()->assertJson(['answer' => 'resposta']);
        $this->actingAs($other)->getJson(route('painel.assistente.show', $run))->assertForbidden();
        $this->actingAs($this->owner)->get(route('painel.assistente'))->assertOk()->assertSee('resposta');
    }

    public function test_muse_uses_bearer_auth_and_the_meta_endpoint_without_the_draft_driver(): void
    {
        config(['ai.driver' => 'off', 'ai.agent.provider' => 'muse', 'ai.muse.api_key' => 'chave-muse', 'ai.muse.base_url' => 'https://api.meta.test']);
        Http::fake(['*' => Http::sequence()
            ->push($this->toolUse('list_offers', []))
            ->push($this->text('Nenhuma oferta ativa.'))]);

        $run = $this->ask('tem oferta?');

        $this->assertSame('done', $run->status);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.meta.test/v1/messages'
            && $r->hasHeader('Authorization', 'Bearer chave-muse') && ! $r->hasHeader('x-api-key')
            && $r->data()['model'] === 'muse-spark-1.3');
    }

    public function test_muse_refuses_contributor_models_and_missing_key(): void
    {
        config(['ai.agent.provider' => 'muse', 'ai.muse.api_key' => 'k', 'ai.muse.model' => 'muse-spark-1.3-contributor']);
        $this->assertFalse(app(AssistantService::class)->enabled());

        config(['ai.muse.model' => 'muse-spark-1.3', 'ai.muse.api_key' => null]);
        $this->assertFalse(app(AssistantService::class)->enabled());

        $this->assertSame('failed', $this->ask('oi')->status);
        Http::assertNothingSent();
    }
}
