<?php

namespace Tests\Feature;

use App\Jobs\Ai\RunAssistant;
use App\Models\AgentConversation;
use App\Models\AgentRun;
use App\Models\Store;
use App\Models\User;
use App\Services\Ai\AssistantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentDrawerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $this->owner = User::create(['name' => 'Dono', 'email' => 'd@t.com', 'password' => 'senha-boa-123', 'role' => 'owner', 'owner_slot' => 1, 'can_decide' => true]);

        config(['ai.driver' => 'claude', 'ai.claude.api_key' => 'k', 'ai.claude.base_url' => 'https://api.anthropic.test', 'ai.agent.provider' => 'claude']);
        Http::preventStrayRequests();
    }

    private function text(string $text): array
    {
        return ['stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 10, 'output_tokens' => 5], 'content' => [['type' => 'text', 'text' => $text]]];
    }

    public function test_agent_button_and_drawer_appear_on_authenticated_pages_only(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('agentDrawer', false);

        foreach (['painel.index', 'painel.assistente', 'painel.instagram', 'painel.boletos'] as $route) {
            $this->actingAs($this->owner)->get(route($route))
                ->assertOk()
                ->assertSee('data-agent-open', false)
                ->assertSee('agentDrawer', false)
                ->assertSee('Nova conversa', false)
                ->assertSee('data-sidebar-pin', false)
                ->assertSee('Relatório do dia', false)
                ->assertSee('Atendimento', false);
        }
    }

    public function test_drawer_question_creates_conversation_and_run(): void
    {
        Bus::fake();

        $first = $this->actingAs($this->owner)->postJson(route('painel.agente.ask'), ['question' => 'Quem perguntou de iPhone?'])
            ->assertCreated()
            ->assertJsonPath('run.status', 'pending');

        $conversationId = $first->json('conversation_id');
        $this->assertNotNull($conversationId);

        $conversation = AgentConversation::findOrFail($conversationId);
        $this->assertSame($this->owner->id, $conversation->user_id);
        $this->assertSame('Quem perguntou de iPhone?', $conversation->title);

        $run = AgentRun::findOrFail($first->json('run.id'));
        $this->assertSame($conversationId, $run->conversation_id);
        Bus::assertDispatched(RunAssistant::class, 1);

        // Segunda pergunta na mesma conversa não cria outra conversa.
        $second = $this->actingAs($this->owner)->postJson(route('painel.agente.ask'), [
            'question' => 'E qual oferta temos para ele?',
            'conversation_id' => $conversationId,
        ])->assertCreated();

        $this->assertSame($conversationId, $second->json('conversation_id'));
        $this->assertSame(2, AgentRun::where('conversation_id', $conversationId)->count());
        Bus::assertDispatched(RunAssistant::class, 2);
    }

    public function test_conversation_endpoint_returns_only_the_users_own_thread(): void
    {
        $conversation = AgentConversation::create(['user_id' => $this->owner->id, 'title' => 'minha']);
        AgentRun::create(['user_id' => $this->owner->id, 'conversation_id' => $conversation->id, 'question' => 'pergunta da conversa', 'status' => 'done', 'answer' => 'resposta da conversa']);

        $this->actingAs($this->owner)->getJson(route('painel.agente.conversation'))
            ->assertOk()
            ->assertJsonPath('conversation_id', $conversation->id)
            ->assertJsonPath('messages.0.question', 'pergunta da conversa')
            ->assertJsonPath('messages.0.answer', 'resposta da conversa');

        $other = User::create(['name' => 'V', 'email' => 'v@t.com', 'password' => 'senha-boa-123', 'role' => 'seller', 'store_id' => Store::first()->id, 'can_decide' => false]);

        $this->actingAs($other)->getJson(route('painel.agente.conversation'))
            ->assertOk()
            ->assertJsonPath('conversation_id', null)
            ->assertJsonPath('messages', []);
    }

    public function test_new_conversation_starts_clean_and_discards_empty_ones(): void
    {
        $conversation = AgentConversation::create(['user_id' => $this->owner->id, 'title' => 'antiga']);
        AgentRun::create(['user_id' => $this->owner->id, 'conversation_id' => $conversation->id, 'question' => 'antiga?', 'status' => 'done', 'answer' => 'sim']);

        $first = $this->actingAs($this->owner)->postJson(route('painel.agente.new'))->assertOk();
        $this->assertNotSame($conversation->id, $first->json('conversation_id'));

        $second = $this->actingAs($this->owner)->postJson(route('painel.agente.new'))->assertOk();
        $this->assertNotSame($first->json('conversation_id'), $second->json('conversation_id'));

        // A conversa antiga com mensagens continua; a vazia intermediária foi descartada.
        $this->assertTrue(AgentConversation::whereKey($conversation->id)->exists());
        $this->assertFalse(AgentConversation::whereKey($first->json('conversation_id'))->exists());
        $this->assertSame(2, AgentConversation::count());

        $this->actingAs($this->owner)->getJson(route('painel.agente.conversation'))
            ->assertOk()
            ->assertJsonPath('conversation_id', $second->json('conversation_id'))
            ->assertJsonPath('messages', []);
    }

    public function test_follow_up_sends_previous_turns_to_the_provider(): void
    {
        $conversation = AgentConversation::create(['user_id' => $this->owner->id, 'title' => 'thread']);
        AgentRun::create(['user_id' => $this->owner->id, 'conversation_id' => $conversation->id, 'question' => 'Quem perguntou de iPhone?', 'status' => 'done', 'answer' => 'A Maria perguntou.']);
        AgentRun::create(['user_id' => $this->owner->id, 'conversation_id' => $conversation->id, 'question' => 'falhou antes', 'status' => 'failed', 'error' => 'erro']);

        Http::fake(['*' => Http::response($this->text('Resposta nova.'))]);

        $run = AgentRun::create([
            'user_id' => $this->owner->id,
            'conversation_id' => $conversation->id,
            'question' => 'E ela ainda está aberta?',
        ]);

        (new RunAssistant($run->id))->handle(app(AssistantService::class));

        $this->assertSame('done', $run->fresh()->status);

        Http::assertSent(function (Request $r) {
            $messages = $r->data()['messages'];

            return count($messages) === 3
                && $messages[0] === ['role' => 'user', 'content' => 'Quem perguntou de iPhone?']
                && $messages[1] === ['role' => 'assistant', 'content' => 'A Maria perguntou.']
                && $messages[2] === ['role' => 'user', 'content' => 'E ela ainda está aberta?'];
        });
    }

    public function test_page_asks_without_conversation_stay_isolated(): void
    {
        $conversation = AgentConversation::create(['user_id' => $this->owner->id, 'title' => 'thread']);
        AgentRun::create(['user_id' => $this->owner->id, 'conversation_id' => $conversation->id, 'question' => 'contexto antigo', 'status' => 'done', 'answer' => 'resposta antiga']);

        Http::fake(['*' => Http::response($this->text('ok'))]);

        $run = AgentRun::create(['user_id' => $this->owner->id, 'question' => 'pergunta da página']);
        (new RunAssistant($run->id))->handle(app(AssistantService::class));

        Http::assertSent(function (Request $r) {
            $messages = $r->data()['messages'];

            return count($messages) === 1 && $messages[0]['content'] === 'pergunta da página';
        });
    }

    public function test_drawer_handles_disabled_assistant_rate_limit_and_validation(): void
    {
        Bus::fake();

        config(['ai.driver' => 'off']);
        $this->actingAs($this->owner)->postJson(route('painel.agente.ask'), ['question' => 'oi tudo bem'])
            ->assertStatus(409)
            ->assertJsonStructure(['message']);

        config(['ai.driver' => 'claude', 'ai.agent.runs_per_hour' => 1]);
        $this->actingAs($this->owner)->postJson(route('painel.agente.ask'), ['question' => 'oi'])
            ->assertStatus(422);

        $this->actingAs($this->owner)->postJson(route('painel.agente.ask'), ['question' => 'primeira pergunta'])
            ->assertCreated();

        $this->actingAs($this->owner)->postJson(route('painel.agente.ask'), ['question' => 'segunda pergunta'])
            ->assertStatus(429);

        $this->assertSame(1, AgentRun::count());
    }
}
