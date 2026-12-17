# Instagram das lojas: curtidas, comentários e abordagem

Este documento explica como ligar a leitura dos perfis **CENTER** e **GENIUS** e como funciona a
abordagem. Regra que não muda: **o CRM nunca envia mensagem**. Ele lê, organiza e sugere o texto;
uma pessoa revisa, aprova, copia e envia pelo Instagram.

## 1. O que a API entrega e o que não entrega

| Informação | Pela Graph API? | Como aparece no CRM |
|---|---|---|
| Posts recentes, legenda, link, data | Sim | Card do interessado com link "Ver post" |
| Quem comentou e o texto | Sim | Interessado do tipo `comentou` |
| Quem curtiu | Sim | Interessado do tipo `curtiu` |
| Curtidas/comentários totais do post | Sim | Contadores no card |
| Alcance, visualizações, salvos, compartilhamentos | Sim (agregado) | Números no card |
| **Lista de quem visualizou** post/story | **Não** | Só o total agregado; a Meta não expõe nomes |
| Bio, e-mail, telefone, cidade do perfil | **Não** | O vendedor pode anotar uma observação pública no card |

Não fazemos raspagem/scraping: além de violar os termos da Meta, pode bloquear as contas das lojas.
A "pesquisa da pessoa" no CRM é: `@username` + comentário + post/oferta + histórico do CRM +
observação curta que o vendedor escrever (ex.: "Vi que você curte fotografia").

## 2. Pré-requisitos na Meta

1. As contas **CENTER** e **GENIUS** precisam ser **Business** ou **Creator** no Instagram.
2. Cada conta precisa estar vinculada a uma **Página do Facebook** (o vínculo é feito nas
   configurações do Instagram: "Conta profissional" → "Página do Facebook").
3. Um app em [developers.facebook.com](https://developers.facebook.com/) com o produto
   **Instagram** adicionado. Guarde `App ID` e `App Secret` (o segredo só no servidor).
4. Permissões necessárias:
   - `instagram_basic`
   - `instagram_manage_comments`
   - `pages_show_list`
   - `pages_read_engagement`
   - `instagram_manage_insights`
5. Para produção, a Meta pode exigir **App Review** das permissões. Para testar nas próprias contas,
   comece com o app em modo de desenvolvimento e com o seu usuário como administrador do app.

## 3. Descobrir o IG User ID de cada loja

Com um token de usuário que tenha `pages_show_list` e `pages_read_engagement`:

```bash
# 1) lista as Páginas e os IDs
curl -s "https://graph.facebook.com/v23.0/me/accounts?access_token=SEU_TOKEN"

# 2) para cada Página, pega a conta profissional do Instagram
curl -s "https://graph.facebook.com/v23.0/ID_DA_PAGINA?fields=instagram_business_account&access_token=SEU_TOKEN"
```

O campo `instagram_business_account.id` é o **IG User ID** que vai no `.env.production`.
Faça isso uma vez para a Página da CENTER e outra para a da GENIUS.

## 4. Token de longa duração

Para teste, o token do Graph Explorer dura pouco. Para o servidor, use uma das opções:

- **System User** no Meta Business Suite (recomendado): token de longa duração, sem depender de
  login de uma pessoa.
- **Token de usuário de longa duração**: troque o token curto pelo de 60 dias e renove antes de
  expirar:
  ```bash
  curl -s "https://graph.facebook.com/v23.0/oauth/access_token?grant_type=fb_exchange_token&client_id=APP_ID&client_secret=APP_SECRET&fb_exchange_token=TOKEN_CURTO"
  ```

Coloque no `.env.production` **do servidor** (nunca no Git nem no chat):

```dotenv
INSTAGRAM_CENTER_IG_USER_ID=1784...
INSTAGRAM_CENTER_ACCESS_TOKEN=EAAG...
INSTAGRAM_GENIUS_IG_USER_ID=1784...
INSTAGRAM_GENIUS_ACCESS_TOKEN=EAAG...
# opcionais
INSTAGRAM_SYNC_POSTS_LIMIT=6
INSTAGRAM_SYNC_MAX_PAGES=3
```

Depois de editar, reinicie o app/fila e rode a pré-checagem:

```bash
bash scripts/vps/preflight.sh
DC exec -T app php artisan instagram:sync
```

O comando mostra quantos posts, comentários e curtidas leu. Se uma loja não estiver configurada,
ele avisa e não quebra o restante.

## 5. Como a sincronização funciona

- `php artisan instagram:sync` lê as lojas configuradas; `--store=CENTER` limita a uma loja.
- O `scheduler` roda o comando a cada 10 minutos em produção.
- O botão **Sincronizar Instagram** no painel enfileira a mesma leitura para as lojas com credenciais.
- Cada post vira uma linha em `instagram_posts` com contadores e métricas agregadas.
- Cada comentário/curtida vira um interessado em `instagram_interests`, sem duplicar a mesma pessoa
  no mesmo post (se ela comentou, a curtida não cria outro card).
- A oferta é associada automaticamente quando o nome do produto aparece na legenda. Se não casar,
  o vendedor escolhe a oferta no card.

## 6. Abordagem sugerida (sempre com aprovação)

Fluxo no painel **Instagram**:

1. O interessado aparece como `novo`.
2. Escolha a oferta e, se quiser, escreva uma observação curta da pessoa.
3. Clique em **Gerar sugestão**. O sistema monta o texto com o produto do post e só usa preço,
   parcelamento e estoque de uma oferta **ativa e confirmada**.
4. Clique em **Trocar sugestão** para alternar entre as três variações (direta, consultiva e
   focada em troca/parcelamento).
5. Quem pode decidir clica em **Aprovar**.
6. **Copiar texto** → enviar pelo Instagram da loja → **Já enviei**.
7. Quando a pessoa chamar no WhatsApp com o código do link, ela vira lead ligado à oferta.

O texto é curto, cita o produto, responde ao comentário (ou ao like) e termina com uma pergunta.
Nada de "Oi, tudo bem?" genérico, e nada de inventar condição comercial.

## 7. Erros comuns

| Sintoma | Causa provável | O que fazer |
|---|---|---|
| `Instagram Graph API não configurado` | Falta IG User ID ou token | Preencher as duas variáveis da loja e reiniciar |
| HTTP 190 / `Invalid OAuth access token` | Token expirado/revogado | Gerar token novo (System User ou longa duração) |
| HTTP 200 / permissão insuficiente | Falta permissão no app/token | Revisar as permissões da seção 2 e gerar outro token |
| Nenhum post lido | Conta não é Business/Creator ou não está ligada à Página | Corrigir o vínculo e testar de novo |
| `reach`/`views` vazios | Tipo de mídia não suporta a métrica | O card mostra só o que a API devolveu; não é erro |
| Pessoa visualizou, mas não aparece | A API não lista visualizadores | Usar apenas o alcance agregado; não há como listar nomes |
