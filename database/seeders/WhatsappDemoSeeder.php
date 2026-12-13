<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\Store;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Dados fictícios só para ver o painel funcionando antes de haver conversas reais.
 * Nunca rodar em produção; não entra no DatabaseSeeder::run() padrão.
 * Uso: php artisan db:seed --class=WhatsappDemoSeeder
 *
 * Cobre todas as abas (Reconectar, Em andamento, Separado, Pós-venda, Desistiu),
 * o Relatório do dia, o aviso de boletos e o gráfico de ações. É idempotente:
 * pode rodar de novo que atualiza em vez de duplicar.
 */
class WhatsappDemoSeeder extends Seeder
{
    public function run(): void
    {
        $now = CarbonImmutable::now();

        $stores = Store::query()->whereIn('code', ['CENTER', 'GENIUS'])->get()->keyBy('code');

        if ($stores->count() < 2) {
            $this->command?->error('Rode primeiro o StoreSeeder (lojas CENTER e GENIUS).');

            return;
        }

        $accounts = [
            'CENTER' => WhatsappAccount::query()->updateOrCreate(
                ['store_id' => $stores['CENTER']->id, 'label' => 'CENTER - WhatsApp (demonstração)'],
                ['provider' => 'web_extension', 'active' => true],
            ),
            'GENIUS' => WhatsappAccount::query()->updateOrCreate(
                ['store_id' => $stores['GENIUS']->id, 'label' => 'GENIUS - WhatsApp (demonstração)'],
                ['provider' => 'web_extension', 'active' => true],
            ),
        ];

        $approverId = User::query()->where('name', 'Matheus')->value('id');
        $retentionDays = (int) config('whatsapp.followup.retention_days');

        foreach ($this->dataset($now) as $row) {
            $store = $stores[$row['store']];
            $account = $accounts[$row['store']];

            $chat = $this->chat($account, $row['phone'], $row['name'], $row['messages']);

            if (empty($row['lead'])) {
                continue;
            }

            $spec = $row['lead'];

            $customer = Customer::withTrashed()->updateOrCreate(
                ['phone' => $row['phone']],
                ['name' => $row['name'], 'deleted_at' => null],
            );

            $lead = Lead::withTrashed()->updateOrCreate(
                ['customer_id' => $customer->id, 'store_id' => $store->id, 'status' => $spec['status']],
                [
                    'whatsapp_chat_id' => $chat->id,
                    'source' => 'whatsapp',
                    'product_interest' => $spec['product_interest'] ?? null,
                    'product_category' => $spec['product_category'] ?? null,
                    'quoted_amount' => $spec['quoted_amount'] ?? null,
                    'last_contact_at' => $chat->last_message_at,
                    'next_contact_at' => $spec['status'] === 'open' ? $now : null,
                    'won_at' => isset($spec['won_days']) ? $now->subDays($spec['won_days']) : null,
                    'lost_at' => isset($spec['lost_days']) ? $now->subDays($spec['lost_days']) : null,
                    'lost_reason' => $spec['lost_reason'] ?? null,
                    'archive_after' => isset($spec['won_days']) ? $now->addDays($retentionDays) : null,
                    'deleted_at' => ! empty($spec['deleted']) ? $now : null,
                ],
            );

            if (empty($spec['followup'])) {
                continue;
            }

            $followup = $spec['followup'];
            $approved = $followup['status'] === 'approved';
            $dismissed = $followup['status'] === 'dismissed';

            LeadFollowup::query()->updateOrCreate(
                ['lead_id' => $lead->id, 'type' => $followup['type'], 'reason' => $followup['reason']],
                [
                    'status' => $followup['status'],
                    'suggested_message' => $followup['message'] ?? null,
                    'suggested_by' => 'rules',
                    'confidence' => 'to_confirm',
                    'approved_by' => $approved ? $approverId : null,
                    'approved_at' => $approved ? $now->subHours(3) : null,
                    'dismissed_at' => $dismissed ? $now->subHours(3) : null,
                ],
            );
        }

        $this->command?->info('Dados fictícios criados/atualizados: leads em todas as abas, relatório do dia, boletos e gráfico.');
    }

    /**
     * @return array<int, array{
     *     store: string, name: string, phone: string,
     *     messages: array<int, array{0: string, 1: string, 2: CarbonImmutable}>,
     *     lead?: array<string, mixed>
     * }>
     */
    private function dataset(CarbonImmutable $now): array
    {
        return [
            // ---------- Reconectar: sugestões pendentes ----------
            [
                'store' => 'CENTER', 'name' => 'Maria Fernanda Alves', 'phone' => '5534999900001',
                'messages' => [
                    ['in', 'Oi! Vocês têm a tela do iPhone 11?', $now->subMinutes(50)],
                    ['in', 'Quanto fica com instalação? Tem garantia?', $now->subMinutes(25)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Tela iPhone 11', 'product_category' => 'peca',
                    'quoted_amount' => 450.00,
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_unanswered', 'status' => 'candidate',
                        'message' => 'Oi, Maria! A tela do iPhone 11 fica R$ 450,00 com instalação e 90 dias de garantia. Quer que eu reserve pra você?',
                    ],
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'João Pedro Santos', 'phone' => '5534999900002',
                'messages' => [
                    ['in', 'Quanto fica a bateria do Moto G? Consigo pagar no boleto?', $now->subMinutes(140)],
                    ['out', 'Fica R$ 89,90 com instalação na hora!', $now->subMinutes(120)],
                    ['out', 'Consigo deixar pronto até às 17h, pode trazer.', $now->subMinutes(95)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Bateria Moto G', 'product_category' => 'peca',
                    'quoted_amount' => 89.90,
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_silent', 'status' => 'candidate',
                        'message' => 'Oi, João! Sua bateria do Moto G está separada. Passa aqui até 17h que a gente instala na hora. Pode ser?',
                    ],
                ],
            ],
            [
                'store' => 'CENTER', 'name' => 'Ana Clara Ribeiro', 'phone' => '5534999900003',
                'messages' => [
                    ['in', 'Boa tarde! Tem o iPhone 13 de 128GB?', $now->subDay()->subHours(2)],
                    ['out', 'Temos sim! Sai por R$ 3.299,90 à vista ou em até 12x.', $now->subDay()->subHours(2)->addMinutes(8)],
                    ['in', 'E o 14, quanto tá?', $now->subDay()->subHours(1)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'iPhone 13 128GB', 'product_category' => 'celular',
                    'quoted_amount' => 3299.90,
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_unanswered', 'status' => 'candidate',
                        'message' => 'Oi, Ana! O iPhone 13 128GB está saindo por R$ 3.299,90. Também tenho o 14 em estoque — quer que eu passe os valores dos dois?',
                    ],
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'Lucas Martins', 'phone' => '5534999900004',
                'messages' => [
                    ['in', 'Oi, tem capinha e película pro iPhone 12?', $now->subDays(2)->subHours(3)],
                    ['in', 'Queria umas 3 capinhas diferentes, tem?', $now->subDays(2)->subHours(2)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Capinha e película iPhone 12', 'product_category' => 'peca',
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_unanswered', 'status' => 'candidate',
                        'message' => 'Oi, Lucas! Chegaram capinhas novas pro iPhone 12. Tem modelo transparente, preta e colorida — quer que eu separe uma de cada pra você ver?',
                    ],
                ],
            ],
            [
                'store' => 'CENTER', 'name' => 'Fernanda Souza', 'phone' => '5534999900005',
                'messages' => [
                    ['in', 'Vocês têm placa de carga do A32?', $now->subDays(3)->subHours(4)],
                    ['out', 'Temos, fica R$ 180,00 com a troca.', $now->subDays(3)->subHours(4)->addMinutes(6)],
                    ['in', 'E pra pagar no débito, tudo bem?', $now->subDays(3)->subHours(3)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Placa de carga Samsung A32', 'product_category' => 'peca',
                    'quoted_amount' => 180.00,
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_unanswered', 'status' => 'candidate',
                        'message' => 'Oi, Fernanda! A placa de carga do A32 fica R$ 180,00 com a troca e aceitamos débito. Quer que eu deixe separada?',
                    ],
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'Roberto Lima', 'phone' => '5534999900006',
                'messages' => [
                    ['in', 'Tem carregador original do Samsung?', $now->subDays(3)->subHours(1)],
                    ['in', 'Se tiver, consigo buscar hoje.', $now->subDays(3)->subMinutes(50)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Carregador Samsung 25W', 'product_category' => 'peca',
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_unanswered', 'status' => 'candidate',
                        'message' => 'Oi, Roberto! Tenho o carregador Samsung 25W original aqui, R$ 129,00. Posso separar pra você buscar hoje.',
                    ],
                ],
            ],

            // ---------- Em andamento: sugestão já aprovada ----------
            [
                'store' => 'CENTER', 'name' => 'Beatriz Almeida', 'phone' => '5534999900007',
                'messages' => [
                    ['in', 'Quero fechar o iPhone 14, consegue entregar hoje?', $now->subDays(4)->subHours(2)],
                    ['out', 'Consigo sim! Já separo o aparelho pra você.', $now->subDays(4)->subHours(2)->addMinutes(10)],
                    ['in', 'Fechado, obrigada!', $now->subDays(4)->subHours(1)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'iPhone 14 128GB', 'product_category' => 'celular',
                    'quoted_amount' => 4899.00,
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_unanswered', 'status' => 'approved',
                        'message' => 'Oi, Beatriz! Seu iPhone 14 já está separado aqui na loja. Pode passar pra retirar até às 18h. Te espero!',
                    ],
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'Carlos Eduardo', 'phone' => '5534999900008',
                'messages' => [
                    ['in', 'Quanto fica a tela do Galaxy S21?', $now->subDays(5)->subHours(3)],
                    ['out', 'Fica R$ 780,00 com instalação.', $now->subDays(5)->subHours(3)->addMinutes(7)],
                    ['in', 'Vou pensar e te aviso.', $now->subDays(5)->subHours(2)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Tela Samsung Galaxy S21', 'product_category' => 'peca',
                    'quoted_amount' => 780.00,
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_silent', 'status' => 'approved',
                        'message' => 'Oi, Carlos! Separei a tela do Galaxy S21 pra você. Se quiser, consigo manter o valor de R$ 780,00 até sexta.',
                    ],
                ],
            ],

            // ---------- Separado: sugestão cancelada ----------
            [
                'store' => 'CENTER', 'name' => 'Patrícia Gomes', 'phone' => '5534999900009',
                'messages' => [
                    ['in', 'Vocês trocam a bateria do iPhone 12?', $now->subDays(6)->subHours(4)],
                    ['out', 'Trocamos sim, fica R$ 210,00.', $now->subDays(6)->subHours(4)->addMinutes(5)],
                    ['in', 'Achei caro, vou ver em outro lugar.', $now->subDays(6)->subHours(3)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Bateria iPhone 12', 'product_category' => 'peca',
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_silent', 'status' => 'dismissed',
                        'message' => 'Oi, Patrícia! Consegui uma condição melhor na bateria do iPhone 12. Quer que eu te passe?',
                    ],
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'Thiago Nunes', 'phone' => '5534999900010',
                'messages' => [
                    ['in', 'Tem película 3D pro iPhone 13?', $now->subDays(7)->subHours(2)],
                    ['out', 'Tem sim, R$ 40,00.', $now->subDays(7)->subHours(2)->addMinutes(4)],
                    ['in', 'Depois passo aí.', $now->subDays(7)->subHours(1)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Película 3D iPhone 13', 'product_category' => 'peca',
                    'followup' => [
                        'type' => 'recover', 'reason' => 'customer_silent', 'status' => 'dismissed',
                        'message' => 'Oi, Thiago! Separei uma película 3D do iPhone 13 pra você. Passa aqui quando puder.',
                    ],
                ],
            ],

            // ---------- Pós-venda: comprou ----------
            [
                'store' => 'CENTER', 'name' => 'Ana Cliente', 'phone' => '5534999900011',
                'messages' => [
                    ['in', 'Oi, chegou o iPhone 13? Quero buscar.', $now->subDays(2)->subHours(3)],
                    ['out', 'Chegou sim! Pode vir que está reservado.', $now->subDays(2)->subHours(3)->addMinutes(6)],
                    ['in', 'Fechou, obrigada!', $now->subDays(2)->subHours(2)],
                ],
                'lead' => [
                    'status' => 'won', 'won_days' => 2,
                    'product_interest' => 'iPhone 13 128GB', 'product_category' => 'celular', 'quoted_amount' => 3299.90,
                    'followup' => [
                        'type' => 'upsell', 'reason' => 'purchase', 'status' => 'candidate',
                        'message' => 'Oi, Ana! Vi que você levou o iPhone 13 com a gente. Temos capinha e película pra ele — quer que eu separe?',
                    ],
                ],
            ],
            [
                'store' => 'CENTER', 'name' => 'Marcelo Pereira', 'phone' => '5534999900012',
                'messages' => [
                    ['in', 'Pode mandar o boleto pra eu pagar o Galaxy S22?', $now->subDay()->subHours(5)],
                    ['out', 'Claro! Vou gerar o boleto e te envio.', $now->subDay()->subHours(5)->addMinutes(5)],
                    ['in', 'Recebi, obrigado!', $now->subDay()->subHours(4)],
                ],
                'lead' => [
                    'status' => 'won', 'won_days' => 1,
                    'product_interest' => 'Samsung Galaxy S22 256GB', 'product_category' => 'celular', 'quoted_amount' => 3599.00,
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'Juliana Castro', 'phone' => '5534999900013',
                'messages' => [
                    ['in', 'Trocou a bateria do meu iPhone 12, ficou ótimo!', $now->subDays(5)->subHours(1)],
                    ['out', 'Que bom, Juliana! Qualquer coisa é só chamar.', $now->subDays(5)->subMinutes(50)],
                ],
                'lead' => [
                    'status' => 'won', 'won_days' => 5,
                    'product_interest' => 'Bateria iPhone 12', 'product_category' => 'peca', 'quoted_amount' => 210.00,
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'Rafael Oliveira', 'phone' => '5534999900014',
                'messages' => [
                    ['in', 'Conseguiu a tela do Moto E?', $now->subMinutes(60)],
                    ['out', 'Consegui sim! Fica R$ 320,00 instalada.', $now->subMinutes(45)],
                    ['in', 'Perfeito, vou buscar agora.', $now->subMinutes(30)],
                ],
                'lead' => [
                    'status' => 'won', 'won_days' => 0,
                    'product_interest' => 'Tela Moto E', 'product_category' => 'peca', 'quoted_amount' => 320.00,
                ],
            ],

            // ---------- Desistiu: perdido ----------
            [
                'store' => 'CENTER', 'name' => 'Camila Rodrigues', 'phone' => '5534999900015',
                'messages' => [
                    ['in', 'E a placa de carga, ficou quanto?', $now->subDays(3)->subHours(2)],
                    ['out', 'R$ 160,00 com a troca.', $now->subDays(3)->subHours(2)->addMinutes(4)],
                    ['in', 'Achei caro, vou deixar pra depois.', $now->subDays(3)->subHours(1)],
                ],
                'lead' => [
                    'status' => 'lost', 'lost_days' => 3, 'lost_reason' => 'Achou caro',
                    'product_interest' => 'Placa de carga Samsung', 'product_category' => 'peca', 'quoted_amount' => 160.00,
                ],
            ],
            [
                'store' => 'GENIUS', 'name' => 'Diego Fernandes', 'phone' => '5534999900016',
                'messages' => [
                    ['in', 'Vocês parcelam no cartão o carregador?', $now->subMinutes(35)],
                    ['out', 'Parcelamos em até 3x sem juros.', $now->subMinutes(28)],
                    ['in', 'Deixa, achei em outra loja.', $now->subMinutes(20)],
                ],
                'lead' => [
                    'status' => 'lost', 'lost_days' => 0, 'lost_reason' => 'Comprou em outra loja',
                    'product_interest' => 'Carregador portátil 20.000mAh', 'product_category' => 'peca', 'quoted_amount' => 120.00,
                ],
            ],
            [
                'store' => 'CENTER', 'name' => 'Larissa Costa', 'phone' => '5534999900017',
                'messages' => [
                    ['in', 'O boleto vence amanhã, né? Ainda tem o iPhone 15?', $now->subDays(6)->subHours(3)],
                    ['out', 'Infelizmente o 15 esgotou, mas chega na sexta.', $now->subDays(6)->subHours(3)->addMinutes(8)],
                    ['in', 'Entendi, me avisa quando chegar.', $now->subDays(6)->subHours(2)],
                ],
                'lead' => [
                    'status' => 'lost', 'lost_days' => 6, 'lost_reason' => 'Sem estoque na loja',
                    'product_interest' => 'iPhone 15 256GB', 'product_category' => 'celular', 'quoted_amount' => 5999.00,
                ],
            ],

            // ---------- Deletado: entra só no gráfico de ações ----------
            [
                'store' => 'CENTER', 'name' => 'Bruno Carvalho', 'phone' => '5534999900018',
                'messages' => [
                    ['in', 'Tem peça pra impressora?', $now->subDay()->subHours(2)],
                    ['out', 'Não trabalhamos com impressora, só celular.', $now->subDay()->subHours(2)->addMinutes(3)],
                ],
                'lead' => [
                    'status' => 'open', 'deleted' => true,
                    'product_interest' => 'Peça para impressora', 'product_category' => 'peca',
                ],
            ],

            // ---------- Boleto sem lead: aparece no aviso de boletos e no relatório ----------
            [
                'store' => 'GENIUS', 'name' => 'Sandra Moreira', 'phone' => '5534999900019',
                'messages' => [
                    ['in', 'Oi, tudo bem? Recebi o boleto mas o valor veio diferente, pode conferir?', $now->subMinutes(42)],
                    ['out', 'Oi, Sandra! Vou verificar com o financeiro e te retorno.', $now->subMinutes(30)],
                    ['in', 'Obrigada, aguardo.', $now->subMinutes(18)],
                ],
            ],

            // ---------- Lead detectado por palavra-chave, ainda sem sugestão ----------
            [
                'store' => 'CENTER', 'name' => 'Paulo Mendes', 'phone' => '5534999900020',
                'messages' => [
                    ['in', 'Quero um fone bluetooth pra presente, tem?', $now->subMinutes(15)],
                ],
                'lead' => [
                    'status' => 'open', 'product_interest' => 'Fone Bluetooth', 'product_category' => 'peca',
                ],
            ],
        ];
    }

    /**
     * Cria/atualiza a conversa e recria as mensagens fictícias dela.
     *
     * @param  array<int, array{0: string, 1: string, 2: CarbonImmutable}>  $messages
     */
    private function chat(WhatsappAccount $account, string $phone, string $name, array $messages): WhatsappChat
    {
        $chat = WhatsappChat::query()->updateOrCreate(
            ['whatsapp_account_id' => $account->id, 'chat_key' => $phone],
            ['jid' => "{$phone}@c.us", 'kind' => 'individual', 'phone' => $phone, 'display_name' => $name, 'ignored' => false],
        );

        // Recomeça as mensagens fictícias desse chat pra não acumular lixo se rodar de novo.
        WhatsappMessage::query()
            ->where('whatsapp_account_id', $account->id)
            ->where('external_id', 'like', "demo-{$phone}-%")
            ->delete();

        $lastAt = null;

        foreach (array_values($messages) as $i => [$direction, $body, $sentAt]) {
            $lastAt = $sentAt;

            WhatsappMessage::query()->create([
                'whatsapp_account_id' => $account->id,
                'whatsapp_chat_id' => $chat->id,
                'external_id' => "demo-{$phone}-{$i}",
                'direction' => $direction,
                'sender_name' => $direction === 'in' ? $name : null,
                'type' => 'chat',
                'body' => $body,
                'sent_at' => $sentAt,
                'source' => 'web_extension',
            ]);
        }

        $chat->update(['last_message_at' => $lastAt]);

        return $chat;
    }
}
