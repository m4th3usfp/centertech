@php
    $f = config('whatsapp.followup');
@endphp

<details class="surface mb-6">
    <summary class="flex cursor-pointer select-none items-center justify-between gap-3 rounded-2xl px-5 py-4 text-sm font-semibold text-fg transition-colors hover:bg-accent-soft [&::-webkit-details-marker]:hidden">
        <span class="flex items-center gap-2.5">
            <svg class="h-4 w-4 text-accent-strong" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.25v11.5m5.75-5.75H6.25" />
            </svg>
            Como funciona / Regras do sistema
        </span>
        <span class="text-xs font-medium text-muted">clique para abrir</span>
    </summary>

    <div class="space-y-5 border-t border-line px-5 py-5 text-sm leading-relaxed text-muted">
        <div>
            <h3 class="mb-1.5 font-semibold text-fg">Quando uma conversa vira lead sozinha</h3>
            <ul class="list-inside list-disc space-y-1">
                <li>Só conta conversa <strong class="text-fg">individual</strong> — grupo nunca vira lead.</li>
                <li>A última mensagem (de qualquer lado) precisa estar entre <strong class="text-fg">{{ $f['min_idle_hours'] }}h</strong> e <strong class="text-fg">{{ $f['max_age_days'] }} dias</strong> parada.</li>
                <li>Se o cliente só se despediu ("obrigado", "valeu", "ok", 👍 etc.), não gera sugestão — a conversa terminou bem.</li>
                <li>Isso roda sozinho <strong class="text-fg">1x por dia, às 18h</strong>.</li>
            </ul>
        </div>

        <div>
            <h3 class="mb-1.5 font-semibold text-fg">As abas</h3>
            <ul class="list-inside list-disc space-y-1">
                <li><strong class="text-fg">Reconectar</strong> — lead aberto que ainda não foi decidido: com sugestão pendente ou sem sugestão nenhuma.</li>
                <li><strong class="text-fg">Em andamento</strong> — lead que você aprovou (só o botão "Aprovar" manda pra cá).</li>
                <li><strong class="text-fg">Separado</strong> — lead que você separou (só o botão "Separar" manda pra cá).</li>
                <li><strong class="text-fg">Pós-venda</strong> — marcado como "Comprou".</li>
                <li><strong class="text-fg">Desistiu</strong> — marcado como "Perdeu". Depois de <strong class="text-fg">{{ $f['lost_reconnect_after_days'] }} dias</strong>, o sistema sugere tentar reconectar — a sugestão aparece aqui dentro mesmo, e só quando for aprovada o lead reabre e pula pra aba "Reconectar".</li>
            </ul>
            <p class="mt-1.5">Pra ver tudo junto, lead ou não, use o <a href="{{ route('painel.report') }}" class="font-medium text-accent-strong underline decoration-accent/50 underline-offset-2 hover:decoration-accent">Relatório do dia</a>.</p>
        </div>

        <div>
            <h3 class="mb-1.5 font-semibold text-fg">O que cada botão faz</h3>
            <ul class="list-inside list-disc space-y-1">
                <li><strong class="text-fg">Aprovar</strong> — libera o botão "Copiar link" (copia o link do WhatsApp com a mensagem pronta; cole na janela do Chrome da loja certa e mande na mão — nada é enviado sozinho).</li>
                <li><strong class="text-fg">Copiar link</strong> — copia o link pra área de transferência (não abre direto, pra evitar mandar pela conta errada). Cole na janela do Chrome da loja certa.</li>
                <li><strong class="text-fg">Desfazer aprovação</strong> — volta a sugestão pro estado de antes de aprovar, caso tenha clicado "Aprovar" sem querer.</li>
                <li><strong class="text-fg">Separar</strong> — pra quando a resposta do cliente é ambígua (nem desistiu, nem comprou ainda, tipo "vou ver e te falo"). Cancela só essa sugestão, o lead vai pra "Separado"; pode ganhar uma sugestão nova depois de <strong class="text-fg">{{ $f['cooldown_days'] }} dias</strong>, até <strong class="text-fg">{{ $f['max_attempts'] }} tentativas</strong> no total.</li>
                <li><strong class="text-fg">Comprou</strong> — vai direto pra "Pós-venda".</li>
                <li><strong class="text-fg">Perdeu</strong> — vai direto pra "Desistiu" (e pode ser reconectado automaticamente depois, como explicado acima).</li>
                <li><strong class="text-fg">Deletar</strong> — pra contato que não é cliente de verdade (fornecedor, número de teste, grupo fora do assunto). Marca o chat como ignorado pra sempre (nunca mais vira lead nem reconexão automática) e some do painel na hora. Sem desfazer pela tela.</li>
            </ul>
        </div>

        <div>
            <h3 class="mb-1.5 font-semibold text-fg">Selo de prioridade (🔥 🟡 ⚪)</h3>
            <p class="mb-1.5">Em qualquer lista de leads (Painel ou Relatório do dia), quem parece mais perto de comprar vem primeiro, não só quem escreveu mais recente. O selo passa o mouse em cima (ou toca, no celular) pra ver o motivo:</p>
            <ul class="list-inside list-disc space-y-1">
                <li><span class="badge badge-hot">🔥 Alta</span> — já recebeu orçamento, ou perguntou algo de fechamento (preço, parcelamento, entrega, garantia...).</li>
                <li><span class="badge badge-warm">🟡 Média</span> — citou um produto específico ou fez alguma pergunta direta, sem chegar a falar de fechamento.</li>
                <li><span class="badge badge-cool">⚪ Baixa</span> — conversa parada sem sinal forte de interesse ainda (ex: só um "oi").</li>
            </ul>
            <p class="mt-1.5">É calculado por regras (sem IA), olhando as últimas mensagens do cliente — não muda o que vira lead, só a ordem de quem atender primeiro.</p>
            <p class="mt-1.5">No Relatório do dia, o selo também mostra um número, tipo "#3 🔥 Alta · 67": o "#3" é só a posição no ranking daquele dia, e o "67" é a pontuação de 0 a 100 por trás do rótulo (≥50 vira Alta, ≥25 vira Média, abaixo disso é Baixa).</p>
        </div>

        <div>
            <h3 class="mb-1.5 font-semibold text-fg">Quem pode decidir</h3>
            <p>Só pessoas autorizadas (hoje: Matheus e Caio) podem aprovar, descartar, marcar comprou ou perdeu. Quem não tem permissão só visualiza.</p>
        </div>
    </div>
</details>
