<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\Store;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PainelTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/painel')->assertRedirect('/login');
    }

    public function test_login_with_correct_credentials_reaches_the_panel(): void
    {
        $this->makeUser('owner@center.com', 'senha-boa-123');

        $response = $this->post('/login', ['email' => 'owner@center.com', 'password' => 'senha-boa-123']);

        $response->assertRedirect(route('painel.index'));
        $this->assertAuthenticated();
    }

    public function test_login_with_wrong_password_fails_and_does_not_authenticate(): void
    {
        $this->makeUser('owner@center.com', 'senha-boa-123');

        $response = $this->post('/login', ['email' => 'owner@center.com', 'password' => 'errada']);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_seller_only_sees_leads_from_their_own_store(): void
    {
        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $seller = $this->makeUser('vendedora@center.com', 'senha-boa-123', 'seller', $center->id);

        $this->makeLead($center, 'Cliente Center', '5534999990001');
        $this->makeLead($genius, 'Cliente Genius', '5534999990002');

        $response = $this->actingAs($seller)->get('/painel?tab=reconnect');

        $response->assertSee('Cliente Center');
        $response->assertDontSee('Cliente Genius');
    }

    public function test_manager_sees_leads_from_every_store(): void
    {
        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $manager = $this->makeUser('gestor@center.com', 'senha-boa-123', 'manager');

        $this->makeLead($center, 'Cliente Center', '5534999990003');
        $this->makeLead($genius, 'Cliente Genius', '5534999990004');

        $response = $this->actingAs($manager)->get('/painel?tab=reconnect');

        $response->assertSee('Cliente Center');
        $response->assertSee('Cliente Genius');
    }

    public function test_seller_cannot_act_on_a_lead_from_another_store(): void
    {
        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $seller = $this->makeUser('vendedora@center.com', 'senha-boa-123', 'seller', $center->id);
        $lead = $this->makeLead($genius, 'Cliente Genius', '5534999990005');

        $this->actingAs($seller)->post(route('painel.leads.won', $lead))->assertForbidden();
        $this->assertSame('open', $lead->fresh()->status);
    }

    public function test_user_without_can_decide_does_not_see_action_buttons(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('vendedor@center.com', 'senha-boa-123', 'manager', null, canDecide: false);
        $lead = $this->makeLead($store, 'Cliente', '5534999990030');

        $response = $this->actingAs($user)->get('/painel?tab=reconnect');

        // Checa a URL do form, não a palavra solta — "Aprovar"/"Comprou" também aparecem
        // no texto explicativo "Como funciona", que é visível pra todo mundo.
        $response->assertDontSee(route('painel.leads.won', $lead));
        $response->assertDontSee(route('painel.leads.lost', $lead));
    }

    public function test_user_without_can_decide_is_forbidden_from_every_decision(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('vendedor@center.com', 'senha-boa-123', 'manager', null, canDecide: false);
        $lead = $this->makeLead($store, 'Cliente', '5534999990031');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($user)->post(route('painel.followups.approve', $followup))->assertForbidden();
        $this->actingAs($user)->post(route('painel.followups.dismiss', $followup))->assertForbidden();
        $this->actingAs($user)->post(route('painel.leads.won', $lead))->assertForbidden();
        $this->actingAs($user)->post(route('painel.leads.lost', $lead))->assertForbidden();

        $this->assertSame('candidate', $followup->fresh()->status);
        $this->assertSame('open', $lead->fresh()->status);
    }

    public function test_owner_always_sees_actions_and_can_decide_even_with_permission_off(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $owner = $this->makeUser('master@center.com', 'senha-boa-123', 'owner', null, canDecide: false);
        $lead = $this->makeLead($store, 'Cliente Master', '5534999990033');

        $this->actingAs($owner)->get('/painel?tab=reconnect')
            ->assertSee(route('painel.leads.won', $lead))
            ->assertSee(route('painel.leads.lost', $lead));

        $this->actingAs($owner)->post(route('painel.leads.won', $lead))->assertRedirect();
        $this->assertSame('won', $lead->fresh()->status);
    }

    public function test_seller_with_can_decide_still_cannot_act_outside_their_store(): void
    {
        $center = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $genius = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $seller = $this->makeUser('vendedora@center.com', 'senha-boa-123', 'seller', $center->id, canDecide: true);
        $lead = $this->makeLead($genius, 'Cliente Genius', '5534999990032');

        $this->actingAs($seller)->post(route('painel.leads.won', $lead))->assertForbidden();
    }

    public function test_approving_a_followup_records_who_approved_and_nothing_is_sent(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990006');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules', 'suggested_message' => 'Oi, tudo bem?',
        ]);

        $response = $this->actingAs($user)->post(route('painel.followups.approve', $followup));

        $response->assertRedirect();
        $followup->refresh();
        $this->assertSame('approved', $followup->status);
        $this->assertSame($user->id, $followup->approved_by);
    }

    public function test_approving_a_lost_recovery_followup_reopens_the_lead(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $customer = Customer::create(['phone' => '5534999990020', 'name' => 'Cliente']);
        $lead = Lead::create([
            'customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'lost',
            'lost_at' => now()->subDays(10), 'lost_reason' => 'não quero nada',
        ]);
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'lost_recovery',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($user)->post(route('painel.followups.approve', $followup));

        $lead->refresh();
        $this->assertSame('open', $lead->status);
        $this->assertNull($lead->lost_at);
        $this->assertNull($lead->lost_reason);
    }

    public function test_approving_a_normal_followup_does_not_change_the_lead_status(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990021');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($user)->post(route('painel.followups.approve', $followup));

        $this->assertSame('open', $lead->fresh()->status);
    }

    public function test_approving_an_upsell_followup_does_not_reopen_a_won_lead(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $customer = Customer::create(['phone' => '5534999990022', 'name' => 'Cliente']);
        $lead = Lead::create(['customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'won', 'won_at' => now()]);
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'upsell', 'reason' => 'purchase',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($user)->post(route('painel.followups.approve', $followup));

        $this->assertSame('won', $lead->fresh()->status);
    }

    public function test_dismissing_a_followup_marks_it_dismissed(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990007');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($user)->post(route('painel.followups.dismiss', $followup));

        $this->assertSame('dismissed', $followup->fresh()->status);
    }

    public function test_marking_a_lead_as_won_moves_it_out_of_the_reconnect_tab(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990008');

        $ongoingBefore = $this->actingAs($user)->get('/painel?tab=reconnect');
        $ongoingBefore->assertSee('5534999990008');

        $this->actingAs($user)->post(route('painel.leads.won', $lead));

        $lead->refresh();
        $this->assertSame('won', $lead->status);
        $this->assertNotNull($lead->archive_after);

        $ongoingAfter = $this->actingAs($user)->get('/painel?tab=reconnect');
        $ongoingAfter->assertDontSee('5534999990008');

        $wonResponse = $this->actingAs($user)->get('/painel?tab=won');
        $wonResponse->assertSee('5534999990008');
    }

    public function test_lost_lead_only_appears_in_the_lost_tab(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990009');

        $this->actingAs($user)->post(route('painel.leads.lost', $lead), ['reason' => 'sem retorno']);

        $lead->refresh();
        $this->assertSame('lost', $lead->status);
        $this->assertSame('sem retorno', $lead->lost_reason);

        $this->actingAs($user)->get('/painel?tab=reconnect')->assertDontSee('5534999990009');
        $this->actingAs($user)->get('/painel?tab=lost')->assertSee('5534999990009');
    }

    public function test_open_leads_are_split_across_reconnect_ongoing_and_separated_by_followup(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');

        $this->makeLead($store, 'Sem Sugestao', '5534999990010');
        $this->leadWithFollowup($store, 'Pendente', '5534999990011', 'candidate');
        $this->leadWithFollowup($store, 'Aprovado', '5534999990016', 'approved');
        $this->leadWithFollowup($store, 'Separado', '5534999990017', 'dismissed');

        $reconnect = $this->actingAs($user)->get('/painel?tab=reconnect');
        $reconnect->assertSee('5534999990010')->assertSee('5534999990011');
        $reconnect->assertDontSee('5534999990016')->assertDontSee('5534999990017');

        // Só o Aprovar leva pra "Em andamento".
        $ongoing = $this->actingAs($user)->get('/painel?tab=ongoing');
        $ongoing->assertSee('5534999990016');
        $ongoing->assertDontSee('5534999990010')->assertDontSee('5534999990011')->assertDontSee('5534999990017');

        // Só o Separar leva pra "Separado".
        $separated = $this->actingAs($user)->get('/painel?tab=separated');
        $separated->assertSee('5534999990017');
        $separated->assertDontSee('5534999990010')->assertDontSee('5534999990011')->assertDontSee('5534999990016');
    }

    public function test_a_new_pending_followup_brings_a_separated_lead_back_to_reconnect(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->leadWithFollowup($store, 'Voltou', '5534999990018', 'dismissed');
        LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($user)->get('/painel?tab=separated')->assertDontSee('5534999990018');
        $this->actingAs($user)->get('/painel?tab=reconnect')->assertSee('5534999990018');
    }

    public function test_dismissing_via_ajax_reports_the_separated_tab_and_the_tab_count_shows_up(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990019');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $response = $this->actingAs($user)->postJson(route('painel.followups.dismiss', $followup));

        $response->assertOk()->assertJsonPath('tab', 'separated');
        $this->assertStringContainsString('Separado', $response->json('message'));
        $this->actingAs($user)->get('/painel?tab=separated')->assertSee('Separado')->assertSee('(1)');
    }

    public function test_a_dismissed_followup_moves_the_lead_to_the_separated_tab(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990012');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($user)->post(route('painel.followups.dismiss', $followup));

        $this->actingAs($user)->get('/painel?tab=reconnect')->assertDontSee('5534999990012');
        $this->actingAs($user)->get('/painel?tab=separated')->assertSee('5534999990012');
    }

    public function test_deleting_a_lead_ignores_its_chat_and_removes_it_from_every_tab(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $account = WhatsappAccount::create(['store_id' => $store->id, 'label' => 'Conta', 'provider' => 'web_extension']);
        $chat = WhatsappChat::create([
            'whatsapp_account_id' => $account->id, 'chat_key' => '5534999990013',
            'jid' => '5534999990013@c.us', 'kind' => 'individual', 'phone' => '5534999990013',
        ]);
        $customer = Customer::create(['phone' => '5534999990013', 'name' => 'Fornecedor']);
        $lead = Lead::create([
            'customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'open',
            'whatsapp_chat_id' => $chat->id,
        ]);

        $response = $this->actingAs($user)->postJson(route('painel.leads.delete', $lead));

        $response->assertOk()->assertJson(['deleted' => true]);
        $this->assertTrue($chat->fresh()->ignored);
        $this->assertNotNull($lead->fresh()->deleted_at);
        $this->assertSame(0, Lead::count());
        $this->actingAs($user)->get('/painel?tab=reconnect')->assertDontSee('5534999990013');
    }

    public function test_deleting_a_lead_without_a_linked_chat_does_not_error(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente', '5534999990014');

        $response = $this->actingAs($user)->postJson(route('painel.leads.delete', $lead));

        $response->assertOk()->assertJson(['deleted' => true]);
        $this->assertNotNull($lead->fresh()->deleted_at);
    }

    public function test_restoring_a_deleted_lead_undoes_the_soft_delete_and_the_chat_flag(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $account = WhatsappAccount::create(['store_id' => $store->id, 'label' => 'Conta', 'provider' => 'web_extension']);
        $chat = WhatsappChat::create([
            'whatsapp_account_id' => $account->id, 'chat_key' => '5534999990015',
            'jid' => '5534999990015@c.us', 'kind' => 'individual', 'phone' => '5534999990015',
        ]);
        $customer = Customer::create(['phone' => '5534999990015', 'name' => 'Gisele']);
        $lead = Lead::create([
            'customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'open',
            'whatsapp_chat_id' => $chat->id,
        ]);

        $this->actingAs($user)->postJson(route('painel.leads.delete', $lead))->assertOk();
        $this->assertNotNull($lead->fresh()->deleted_at);
        $this->assertTrue($chat->fresh()->ignored);

        $response = $this->actingAs($user)->postJson(route('painel.leads.restore', $lead));

        $response->assertOk()->assertJsonStructure(['message', 'row']);
        $this->assertNull($lead->fresh()->deleted_at);
        $this->assertFalse($chat->fresh()->ignored);
        $this->actingAs($user)->get('/painel?tab=reconnect')->assertSee('Gisele');
    }

    public function test_a_seller_cannot_restore_a_lead_from_another_store(): void
    {
        $ownStore = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $otherStore = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $owner = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $seller = $this->makeUser('vendedor@center.com', 'senha-boa-123', 'seller', $ownStore->id);
        $lead = $this->makeLead($otherStore, 'Cliente da Genius', '5534999990021');

        $this->actingAs($owner)->postJson(route('painel.leads.delete', $lead))->assertOk();

        $this->actingAs($seller)->post(route('painel.leads.restore', $lead))->assertForbidden();
        $this->assertNotNull($lead->fresh()->deleted_at);
    }

    public function test_a_seller_cannot_act_on_a_lead_from_another_store(): void
    {
        $ownStore = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $otherStore = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $seller = $this->makeUser('vendedor@center.com', 'senha-boa-123', 'seller', $ownStore->id);
        $lead = $this->makeLead($otherStore, 'Cliente da Genius', '5534999990020');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $this->actingAs($seller)->post(route('painel.leads.won', $lead))->assertForbidden();
        $this->actingAs($seller)->post(route('painel.leads.lost', $lead))->assertForbidden();
        $this->actingAs($seller)->post(route('painel.leads.delete', $lead))->assertForbidden();
        $this->actingAs($seller)->post(route('painel.followups.approve', $followup))->assertForbidden();
        $this->actingAs($seller)->post(route('painel.followups.dismiss', $followup))->assertForbidden();

        $this->assertSame('open', $lead->fresh()->status);
        $this->assertSame('candidate', $followup->fresh()->status);
        $this->assertSame(1, Lead::count());
    }

    public function test_a_user_without_can_decide_cannot_act_even_on_their_own_stores_lead(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $viewer = $this->makeUser('viewer@center.com', 'senha-boa-123', 'seller', $store->id, canDecide: false);
        $lead = $this->makeLead($store, 'Cliente', '5534999990021');

        $this->actingAs($viewer)->post(route('painel.leads.won', $lead))->assertForbidden();
        $this->actingAs($viewer)->post(route('painel.leads.delete', $lead))->assertForbidden();

        $this->assertSame('open', $lead->fresh()->status);
    }

    public function test_a_seller_can_act_on_their_own_stores_lead(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $seller = $this->makeUser('vendedor2@center.com', 'senha-boa-123', 'seller', $store->id);
        $lead = $this->makeLead($store, 'Cliente', '5534999990022');

        $this->actingAs($seller)->post(route('painel.leads.won', $lead))->assertRedirect();

        $this->assertSame('won', $lead->fresh()->status);
    }

    public function test_a_non_numeric_store_filter_is_ignored_instead_of_crashing(): void
    {
        Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');

        $this->actingAs($user)->get('/painel?tab=reconnect&store=abc')->assertOk();
    }

    public function test_category_filter_shows_only_leads_of_the_selected_category(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');

        $celular = $this->makeLead($store, 'Cliente Celular', '5534999990040');
        $celular->update(['product_category' => 'celular']);

        $peca = $this->makeLead($store, 'Cliente Peça', '5534999990041');
        $peca->update(['product_category' => 'peca']);

        $this->actingAs($user)->get('/painel?tab=reconnect&category=celular')
            ->assertSee('Cliente Celular')->assertDontSee('Cliente Peça');

        $this->actingAs($user)->get('/painel?tab=reconnect&category=peca')
            ->assertSee('Cliente Peça')->assertDontSee('Cliente Celular');
    }

    public function test_correcting_the_category_by_hand_locks_it_against_the_next_detection_cycle(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');
        $lead = $this->makeLead($store, 'Cliente', '5534999990042');
        $lead->update(['product_category' => 'celular']);

        $response = $this->actingAs($user)->postJson(route('painel.leads.category', $lead), ['category' => 'peca']);

        $response->assertOk()->assertJsonStructure(['message', 'row']);
        $lead->refresh();
        $this->assertSame('peca', $lead->product_category);
        $this->assertTrue($lead->product_category_locked);
    }

    public function test_the_category_select_reflects_the_leads_saved_category(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');
        $lead = $this->makeLead($store, 'Cliente', '5534999990044');
        $lead->update(['product_category' => 'celular']);

        $html = $this->actingAs($user)->get('/painel?tab=reconnect')->getContent();

        $this->assertStringContainsString('<option value="celular" selected', $html);
    }

    public function test_clearing_the_category_sets_it_back_to_null_and_still_locks_it(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');
        $lead = $this->makeLead($store, 'Cliente', '5534999990045');
        $lead->update(['product_category' => 'celular']);

        $response = $this->actingAs($user)->postJson(route('painel.leads.category', $lead), ['category' => '']);

        $response->assertOk();
        $lead->refresh();
        $this->assertNull($lead->product_category);
        $this->assertTrue($lead->product_category_locked);
    }

    public function test_a_seller_cannot_correct_the_category_of_a_lead_from_another_store(): void
    {
        $ownStore = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $otherStore = Store::create(['code' => 'GENIUS', 'name' => 'GENIUS']);
        $seller = $this->makeUser('vendedor3@center.com', 'senha-boa-123', 'seller', $ownStore->id);
        $lead = $this->makeLead($otherStore, 'Cliente da Genius', '5534999990043');

        $this->actingAs($seller)->post(route('painel.leads.category', $lead), ['category' => 'peca'])->assertForbidden();
        $this->assertNull($lead->fresh()->product_category);
    }

    public function test_live_search_with_accept_json_returns_only_the_results_partial(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $this->makeLead($store, 'Gisele', '5534999990099');
        $this->makeLead($store, 'Outro Cliente', '5534999990088');
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');

        $response = $this->actingAs($user)
            ->getJson('/painel?tab=reconnect&search=Gisele');

        $response->assertOk();
        $response->assertJsonStructure(['html']);
        $html = $response->json('html');
        $this->assertStringContainsString('Gisele', $html);
        $this->assertStringNotContainsString('Outro Cliente', $html);
        // Só o pedaço da tabela, não a página inteira (sem o cabeçalho "CRM WhatsApp").
        $this->assertStringNotContainsString('CRM WhatsApp', $html);
    }

    public function test_the_date_column_shows_the_last_contact_instead_of_source(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $lead = $this->makeLead($store, 'Gisele', '5534999990099');
        $lead->update(['last_contact_at' => '2026-10-10 14:30:00']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');

        $response = $this->actingAs($user)->get('/painel?tab=reconnect');

        $response->assertSee('Data');
        $response->assertDontSee('Origem');
        $response->assertSee('10/10 14:30');
    }

    public function test_shows_a_banner_when_a_waha_store_is_down(): void
    {
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');
        Cache::forever('waha_down_stores', ['center']);

        $this->actingAs($user)->get('/painel')
            ->assertSee('WhatsApp desconectado')
            ->assertSee('CENTER');
    }

    public function test_no_banner_when_every_waha_store_is_up(): void
    {
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');
        Cache::forever('waha_down_stores', []);

        $this->actingAs($user)->get('/painel')->assertDontSee('WhatsApp desconectado');
    }

    private function makeUser(string $email, string $password, string $role = 'owner', ?int $storeId = null, bool $canDecide = true): User
    {
        return User::create([
            'name' => 'Teste',
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'owner_slot' => $role === 'owner' ? 1 : null,
            'store_id' => $storeId,
            'can_decide' => $canDecide,
        ]);
    }

    public function test_approving_moves_the_lead_to_ongoing_with_copy_and_undo_buttons_and_undoing_sends_it_back(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente Parado', '5534999990060');
        $followup = LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $approve = $this->actingAs($user)->postJson(route('painel.followups.approve', $followup));

        $approve->assertOk()->assertJsonPath('tab', 'ongoing');
        $this->assertStringContainsString('Em andamento', $approve->json('message'));
        $this->assertStringContainsString(route('painel.followups.unapprove', $followup), $approve->json('row'));
        $this->assertStringContainsString('data-copy-link', $approve->json('row'));

        $this->actingAs($user)->get('/painel?tab=reconnect')->assertDontSee('5534999990060');
        $ongoing = $this->actingAs($user)->get('/painel?tab=ongoing');
        $ongoing->assertSee('5534999990060');
        $ongoing->assertSee(route('painel.followups.unapprove', $followup), false);

        $undo = $this->actingAs($user)->postJson(route('painel.followups.unapprove', $followup));

        $undo->assertOk()->assertJsonPath('tab', 'reconnect');
        $this->assertStringContainsString('Reconectar', $undo->json('message'));
        $this->actingAs($user)->get('/painel?tab=ongoing')->assertDontSee('5534999990060');
        $this->actingAs($user)->get('/painel?tab=reconnect')->assertSee('5534999990060');
    }

    public function test_ajax_actions_report_the_tab_the_lead_landed_in(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $won = $this->makeLead($store, 'Comprou', '5534999990061');
        $lost = $this->makeLead($store, 'Perdeu', '5534999990062');

        $this->actingAs($user)->postJson(route('painel.leads.won', $won))->assertJsonPath('tab', 'won');
        $this->actingAs($user)->postJson(route('painel.leads.lost', $lost))->assertJsonPath('tab', 'lost');
    }

    public function test_action_buttons_use_the_custom_tooltip_instead_of_the_native_title(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $user = $this->makeUser('owner@center.com', 'senha-boa-123', 'owner');
        $lead = $this->makeLead($store, 'Cliente Parado', '5534999990050');
        LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => 'candidate', 'suggested_by' => 'rules',
        ]);

        $response = $this->actingAs($user)->get('/painel?tab=reconnect');

        // O atraso do tooltip (JS em painel/index) só vale pro data-tooltip; o title
        // nativo do navegador tem atraso fixo e fora do nosso controle.
        $response->assertSee('data-tooltip="Aprova essa sugestão', false);
        $response->assertDontSee(' title="', false);
    }

    public function test_search_finds_a_lead_by_a_word_said_in_its_conversation(): void
    {
        $store = Store::create(['code' => 'CENTER', 'name' => 'CENTER']);
        $account = WhatsappAccount::create(['store_id' => $store->id, 'label' => 'A', 'provider' => 'waha', 'provider_account_ref' => 's']);
        $make = function (string $name, string $phone, string $said) use ($store, $account) {
            $chat = WhatsappChat::create(['whatsapp_account_id' => $account->id, 'chat_key' => $phone,
                'jid' => "{$phone}@s.whatsapp.net", 'kind' => 'individual']);
            WhatsappMessage::create(['whatsapp_account_id' => $account->id, 'whatsapp_chat_id' => $chat->id,
                'external_id' => $phone, 'direction' => 'in', 'type' => 'text', 'body' => $said, 'sent_at' => now(), 'source' => 'waha']);
            $lead = $this->makeLead($store, $name, $phone);
            $lead->update(['whatsapp_chat_id' => $chat->id]);
        };
        $make('Ester', '5534999990021', 'Vocês parcela no boleto?');
        $make('Joana', '5534999990022', 'Tem capinha?');
        $user = $this->makeUser('owner@center.com', 'senha-boa-123');

        $html = $this->actingAs($user)->getJson('/painel?tab=reconnect&search=boleto')->json('html');

        $this->assertStringContainsString('Ester', $html);
        $this->assertStringNotContainsString('Joana', $html);
    }

    private function leadWithFollowup(Store $store, string $name, string $phone, string $status): Lead
    {
        $lead = $this->makeLead($store, $name, $phone);
        LeadFollowup::create([
            'lead_id' => $lead->id, 'type' => 'recover', 'reason' => 'customer_unanswered',
            'status' => $status, 'suggested_by' => 'rules',
        ]);

        return $lead;
    }

    private function makeLead(Store $store, string $name, string $phone): Lead
    {
        $customer = Customer::create(['phone' => $phone, 'name' => $name]);

        return Lead::create(['customer_id' => $customer->id, 'store_id' => $store->id, 'status' => 'open']);
    }
}
