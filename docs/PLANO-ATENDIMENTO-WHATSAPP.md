# Plano — Inbox de Atendimento WhatsApp

**Status:** planejamento concluído, nada implementado ainda.
**Data:** 12/12/2026.
**Objetivo:** criar uma tela de atendimento dentro do CRM, no estilo TexeHub, para ler, responder e gerenciar conversas do WhatsApp sem copiar link e sem abrir o WhatsApp Web em outra aba.

---

## 1. Pesquisa: o que é a tela do TexeHub

O print tem o padrão de um **inbox próprio**, não do WhatsApp Web embutido. A arquitetura típica é:

- UI web de atendimento com lista de conversas, thread, dados do contato/lead e composer.
- Backend integrado a uma API de WhatsApp:
  - **WAHA** (já usado neste CRM).
  - Evolution API / wppconnect / Baileys (alternativas não oficiais).
  - Cloud API oficial da Meta (mais compliant, porém com templates, janela de 24h, verificação e custos).
- Webhooks para receber mensagens e status.
- API HTTP para enviar mensagens, mídia, presença e leitura.
- Polling ou WebSocket para atualizar a interface em tempo real.

**Não é viável embutir o WhatsApp Web em iframe** por causa de `X-Frame-Options`/CSP. Fazer proxy disso é frágil e fora dos termos. O caminho profissional é UI própria + API de WhatsApp.

### Decisão recomendada

Manter o **WAHA** que já está integrado ao CRM. Não trocar por Evolution/Baileys agora, pois aumentaria a operação sem ganho imediato. A Cloud API oficial fica como evolução futura caso compliance/templates passem a ser necessários.

---

## 2. O que o CRM já tem

- Recebimento via webhook WAHA: `app/Http/Controllers/Whatsapp/WahaWebhookController.php:24`.
- Processamento em fila: `app/Jobs/Whatsapp/ProcessWahaWebhook.php:36`.
- Normalização de payload: `app/Services/Whatsapp/WahaAdapter.php:20`.
- Gravação e deduplicação: `app/Services/Whatsapp/MessageRecorder.php:52`.
- Download de mídia recebida: `app/Jobs/Whatsapp/DownloadWahaMedia.php`.
- Contas por loja (`center`/`genius`) e configuração em `config/whatsapp.php:62`.
- Resolução de LID, leads, prioridade, follow-ups, relatórios e painel.
- Envio já existe apenas no comando `whatsapp:broadcast`, usando `/api/sendText`: `app/Console/Commands/WhatsappBroadcast.php:353`.
- A UI atual apenas copia o link para abrir no WhatsApp Web.

### O que falta

- Tela de chat e envio pela interface.
- Status de entrega/leitura (ACK).
- Sessão/QR na UI.
- Atribuição de conversas e não lidas por usuário.
- Atualização em tempo real.
- Permissões específicas de atendimento.
- Testes e observabilidade do fluxo completo.

---

## 3. Arquitetura proposta

```text
Navegador (Blade + JS)
        |
        v
Laravel
  AtendimentoController / Policies / SendService / Polling
        |                                   ^
        v                                   |
WAHA API (sendText, sendImage, sendFile,    |
sendSeen, typing, QR, sessão)               |
        |                                   |
        v webhook                           |
Laravel -> fila -> MessageRecorder -> DB ---+
```

### Camadas

- **Apresentação:** Blade + JS vanilla, reaproveitando os tokens e componentes atuais. Layout de 3 painéis e versão responsiva.
- **Aplicação:** controllers finos, requests validando entrada, policies por loja, serviços de envio e sessão.
- **Integração:** `WahaClient` centraliza HTTP, API key, timeout e erros. Nenhum controller chama WAHA diretamente.
- **Persistência:** `MessageRecorder` continua sendo o ponto único de gravação. Estender para outbound e ACK.
- **Assíncrono:** webhook e download de mídia na fila. Envio pode ser síncrono no MVP, com timeout curto.
- **Tempo real:** polling no MVP; Reverb/Echo na fase 2.

---

## 4. Funcionalidades

### Fase 1 — MVP operacional

- Rota `/atendimento` e item “Atendimento” no menu.
- Lista de conversas com busca, abas `Minhas / Sem dono / Todas`, filtro por loja, não lidas e badges.
- Thread com bolhas, data, status, anexos recebidos e composer.
- Envio de texto.
- Recebimento de mensagens e mídia.
- Marcar como lida e abrir conversa.
- Status da sessão e modal de QR.
- Painel lateral com dados do lead e ações existentes.
- Polling de 2–3s na conversa aberta e 5–10s na lista, pausando com a aba oculta.
- Permissões por loja, rate limit, logs e testes.

### Fase 2 — Paridade de atendimento

- Envio de imagem e arquivo.
- Resposta citada, reações, digitação, ACK visual (enviado/entregue/lido).
- Assumir/transferir conversa.
- Notas internas, tags e respostas rápidas.
- Notificações no navegador, som e contador no menu.
- Reverb/WebSocket para tempo real.
- Gravação de voz, se aprovada.

### Fase 3 — Evolução

- Encaminhar, editar e apagar mensagens.
- Filas, SLA, automações e relatórios de atendimento.
- Cloud API oficial e templates, se compliance for necessário.
- Analytics e apoio de IA.

---

## 5. Modelo de dados proposto

### Alterações em `whatsapp_chats`

- `assigned_to_user_id`
- `status` (`open`, `pending`, `closed`)
- `last_message_preview`
- `last_message_direction`
- `tags` JSON

### Novas tabelas

- `whatsapp_chat_user`: `chat_id`, `user_id`, `last_read_message_id`, `muted`, `pinned`.
  - Permite não lidas por usuário e abas “Minhas”.
- `whatsapp_message_reactions`: mensagem, autor, emoji, timestamps.
- `whatsapp_internal_notes`: notas internas separadas das mensagens.

### Alterações em `whatsapp_messages`

- `delivery_status`: `queued`, `sent`, `delivered`, `read`, `played`, `failed`.
- `failed_reason`.
- `edited_at`.
- `revoked_at`.
- `client_id` para idempotência.

### Sessão

- Status em `whatsapp_accounts` ou tabela de eventos: `status`, `updated_at`, `me_jid`, `me_name`.

### Índices

- `(whatsapp_chat_id, sent_at)`.
- `(status, last_message_at)`.
- `(assigned_to_user_id, last_message_at)`.
- Manter unicidade existente de `(account_id, external_id)`.

---

## 6. Fluxos principais

### Enviar texto

1. Validar usuário, loja e conversa.
2. Conferir sessão `WORKING`.
3. Chamar `/api/sendText` com `chatId`, `text`, `session` e `reply_to` opcional.
4. Fazer `updateOrCreate` da mensagem com o ID retornado.
5. Atualizar preview e última mensagem do chat.
6. Confirmar status via webhook `message.any`/`message.ack`.

### Receber

1. WAHA chama o webhook.
2. Job processa `message`/`message.any`.
3. `MessageRecorder` grava e baixa mídia.
4. UI recebe por polling ou evento.

### ACK

- `message.ack` atualiza `delivery_status` pelo `external_id`.
- Mapeamento: `-1` failed, `0` pending, `1` sent, `2` delivered, `3` read, `4` played.

### Sessão/QR

- `session.status` atualiza o status da conta.
- Se `SCAN_QR_CODE`, a UI busca `GET /api/{session}/auth/qr?format=image`.
- Polling do QR a cada ~20s, pois ele expira.

### Mídia

- Recebida: continua no job atual; servir por rota autenticada, nunca por link público.
- Enviada no MVP: imagem e arquivo, gravados em `storage/app/whatsapp-outbound`, enviados por `/api/sendImage` ou `/api/sendFile`.
- Voz/gravação fica para a fase 2, salvo necessidade no MVP.

---

## 7. Endpoints WAHA relevantes

| Uso | Endpoint |
|---|---|
| Enviar texto | `POST /api/sendText` |
| Enviar imagem | `POST /api/sendImage` |
| Enviar arquivo | `POST /api/sendFile` |
| Enviar voz | `POST /api/sendVoice` |
| Marcar como lido | `POST /api/sendSeen` |
| Digitando | `POST /api/startTyping` / `POST /api/stopTyping` |
| Status das sessões | `GET /api/sessions` |
| Iniciar sessão | `POST /api/sessions/start` |
| QR | `GET /api/{session}/auth/qr?format=image` |
| Verificar número | `POST /api/contacts/check-exists` |
| Contatos/LID | `GET /api/contacts/all` |
| Reagir | `PUT /api/reaction` |
| Apagar | `DELETE /api/{session}/chats/{chatId}/messages/{messageId}` |

### Webhooks necessários

- `message` / `message.any` (já usados).
- `message.ack`.
- `session.status`.
- `message.reaction`.
- `message.revoked`.
- `message.edited`.

Atualizar também o comando de diagnóstico `WhatsappCheck` para assinar/esperar esses eventos.

---

## 8. UI proposta

### Layout

- **Esquerda:** busca, abas `Minhas / Sem dono / Todas`, filtro por loja, lista com prévia, horário, badge e status.
- **Centro:** cabeçalho da conversa, thread com separadores de data, bolhas, ticks, anexos, resposta citada e composer.
- **Direita:** contato, telefone, loja, lead, tags, produto/orçamento, prioridade, follow-up e ações do CRM.
- **Mobile:** lista → conversa → detalhes, com botão voltar.

### Visual

- Reaproveitar navy/dourado/creme, Playfair Display e tokens atuais.
- Bolhas de saída com tom de destaque; entrada com superfície neutra.
- Animações suaves apenas em `transform`/`opacity`, respeitando `prefers-reduced-motion`.
- Empty state “Escolha uma conversa”, status “Conectado” e modal de QR.
- Atalhos: Enter envia, Shift+Enter quebra linha, Esc fecha, `/` busca.

---

## 9. Permissões e segurança

- Vendedor vê apenas conversas da própria loja.
- Master/owner vê tudo.
- Definir se envio é liberado para todos os vendedores da loja ou apenas `can_decide`/master.
- Política `WhatsappChatPolicy` para visualizar, enviar, assumir, transferir e fechar.
- Rate limit por usuário/conversa.
- Validar upload por MIME e tamanho.
- Servir mídia por rota autenticada.
- Escapar texto no frontend; não renderizar HTML de mensagem.
- Registrar auditoria de envio, transferência e exclusão.

---

## 10. Operação e infraestrutura

- Confirmar versão do WAHA no servidor do Chico.
  - A partir da 2026.6.1, recursos antes Plus ficaram free; versões Core antigas podem limitar mídia/sessões.
- O WAHA externo está no servidor do Chico; o `.env` local aponta para `127.0.0.1`.
- Para envio real, o CRM precisa da URL/API key corretas e o webhook precisa apontar para o CRM público.
- Manter HMAC do webhook.
- Garantir dois números/sessões (`CENTER` e `GENIUS`).
- Queue worker ativo para webhook e mídia.
- Backup de banco e mídia; política de retenção.
- Monitoramento: status no `/atendimento`, comando de health check e logs.
- Manter a extensão Chrome como fallback até o WAHA estar estável; depois pode ser aposentada.

---

## 11. Riscos

- WAHA é API não oficial: usar números dedicados, evitar spam e manter aquecimento.
- Retry automático de envio pode duplicar mensagens; usar idempotência e retry manual.
- Webhook fora do ar gera atraso; monitorar e permitir sincronização manual.
- Mídia em disco local exige backup e controle de acesso.
- Grupos ficam fora do MVP; o CRM já trata grupos separadamente.
- Mudanças no servidor do Chico são dependência externa.

---

## 12. Critérios de aceite do MVP

- Enviar texto pela UI e receber no WhatsApp de teste.
- Receber resposta e ver na UI em até 3s.
- Ver ACK de enviado/entregue/lido.
- Exibir imagem/arquivo recebido com autorização.
- Mostrar QR e status da sessão.
- Vendedor não acessa conversa de outra loja.
- Não duplicar mensagem entre webhook e envio HTTP.
- Testes com `Http::fake` para envio, webhook, ACK e permissões.
- Suíte atual continuar verde.

---

## 13. Decisões pendentes

1. Temos acesso ao servidor do Chico para confirmar versão, API key, sessões e atualizar eventos do webhook?
2. MVP com texto + mídia recebida + envio de imagem/arquivo basta, ou gravação de voz entra já na primeira entrega?
3. Atribuição: fila compartilhada com `Minhas / Sem dono / Todas` + assumir/transferir, ou conversa fixa por vendedor?
4. Envio liberado para todos os vendedores da loja ou apenas `can_decide`/master?
5. Polling de 2–3s no MVP é aceitável, ou Reverb/WebSocket desde o início?

---

## 14. Próximo passo

Depois das respostas acima, implementar a Fase 1 nesta ordem:

1. `WahaClient` + `OutboundMessageService`.
2. Migrações e extensão do `MessageRecorder` para outbound/ACK/sessão.
3. Rotas, controllers e policies de `/atendimento`.
4. Views, partials e JS de polling.
5. Testes de envio, recebimento, ACK, permissões e duplicidade.
