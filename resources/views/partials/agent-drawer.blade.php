@inject('assistantService', 'App\Services\Ai\AssistantService')
@php $assistantEnabled = $assistantService->enabled(); @endphp

<button type="button" id="agentFab" class="agent-fab" data-agent-open
    aria-label="Agente: clique para abrir, arraste para mover">
    <span class="agent-glyph" aria-hidden="true">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 13.7 8l4.5 1.7-4.5 1.7L12 16l-1.7-4.6L5.8 9.7 10.3 8 12 3.5Z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M18.5 15.5 19.4 18l2.5.9-2.5.9-.9 2.5-.9-2.5-2.5-.9 2.5-.9.9-2.5Z" />
        </svg>
    </span>
    <span class="agent-fab-label">Agente</span>
</button>

<div id="agentDrawer" class="agent-drawer" hidden
    data-enabled="{{ $assistantEnabled ? '1' : '0' }}"
    data-conversation-url="{{ route('painel.agente.conversation') }}"
    data-ask-url="{{ route('painel.agente.ask') }}"
    data-new-url="{{ route('painel.agente.new') }}"
    role="dialog" aria-modal="false" aria-label="Agente do CRM">

    <div class="flex items-center justify-between gap-2 border-b border-line px-4 py-3">
        <div class="flex items-center gap-2.5">
            <span class="agent-glyph" aria-hidden="true">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 13.7 8l4.5 1.7-4.5 1.7L12 16l-1.7-4.6L5.8 9.7 10.3 8 12 3.5Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.5 15.5 19.4 18l2.5.9-2.5.9-.9 2.5-.9-2.5-2.5-.9 2.5-.9.9-2.5Z" />
                </svg>
            </span>
            <div class="leading-tight">
                <p class="text-sm font-semibold text-fg">Agente</p>
                <p class="text-[0.65rem] text-muted">Leads, ofertas, Instagram e o dia a dia do CRM</p>
            </div>
        </div>
        <div class="flex items-center gap-1">
            <button type="button" data-agent-new class="btn btn-ghost btn-sm" aria-label="Começar uma conversa nova">
                Nova conversa
            </button>
            <button type="button" data-agent-close class="btn btn-ghost h-8 w-8 p-0" aria-label="Fechar agente">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" />
                </svg>
            </button>
        </div>
    </div>

    <div data-agent-messages class="agent-messages" aria-live="polite"></div>

    <form data-agent-form class="border-t border-line p-3" autocomplete="off">
        <div class="agent-composer">
            <textarea data-agent-input rows="1" maxlength="2000"
                placeholder="{{ $assistantEnabled ? 'Pergunte sobre leads, ofertas, Instagram…' : 'Assistente desligado neste servidor' }}"
                class="agent-input" @disabled(! $assistantEnabled)></textarea>
            <button type="submit" data-agent-send class="agent-send" aria-label="Enviar pergunta" @disabled(! $assistantEnabled)>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0-6 6m6-6 6 6" />
                </svg>
            </button>
        </div>
        <p class="mt-2 text-center text-[0.65rem] text-muted">A IA pode cometer erros. Verifique as respostas.</p>
    </form>
</div>

<template id="agentEmptyTemplate">
    <div class="flex flex-1 flex-col items-center justify-center gap-4 px-2 py-6 text-center">
        <span class="agent-glyph h-12 w-12 rounded-2xl" aria-hidden="true">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 13.7 8l4.5 1.7-4.5 1.7L12 16l-1.7-4.6L5.8 9.7 10.3 8 12 3.5Z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M18.5 15.5 19.4 18l2.5.9-2.5.9-.9 2.5-.9-2.5-2.5-.9 2.5-.9.9-2.5Z" />
            </svg>
        </span>
        <div>
            <p class="font-display text-xl font-semibold text-fg">Como posso ajudar?</p>
            <p class="mt-1 text-xs text-muted">Pergunte sobre leads, conversas, ofertas e o Instagram das lojas — ou sobre qualquer outra dúvida.</p>
        </div>
        <div class="flex w-full flex-col gap-2" data-agent-suggestions>
            <button type="button" class="agent-suggestion" data-agent-suggestion="Quem perguntou de iPhone e ainda não foi respondido?">
                <span class="text-accent-strong" aria-hidden="true">↗</span>
                <span>Quem perguntou de iPhone e ainda não foi respondido?</span>
            </button>
            <button type="button" class="agent-suggestion" data-agent-suggestion="Quais ofertas ativas e confirmadas temos hoje?">
                <span class="text-accent-strong" aria-hidden="true">▤</span>
                <span>Quais ofertas ativas e confirmadas temos hoje?</span>
            </button>
            <button type="button" class="agent-suggestion" data-agent-suggestion="Quem comentou no Instagram das lojas e em que fase está?">
                <span class="text-accent-strong" aria-hidden="true">◎</span>
                <span>Quem comentou no Instagram das lojas e em que fase está?</span>
            </button>
        </div>
    </div>
</template>

<script>
    (function () {
        const drawer = document.getElementById('agentDrawer');
        if (!drawer) return;

        const messagesEl = drawer.querySelector('[data-agent-messages]');
        const form = drawer.querySelector('[data-agent-form]');
        const input = drawer.querySelector('[data-agent-input]');
        const sendBtn = drawer.querySelector('[data-agent-send]');
        const emptyTemplate = document.getElementById('agentEmptyTemplate');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const enabled = drawer.dataset.enabled === '1';

        const state = {
            open: false,
            loaded: false,
            conversationId: null,
            busy: false,
        };

        const polling = new Map();

        const jsonHeaders = {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf,
            'X-Requested-With': 'XMLHttpRequest',
        };

        function scrollToBottom() {
            messagesEl.scrollTop = messagesEl.scrollHeight;
        }

        function el(tag, className, text) {
            const node = document.createElement(tag);
            if (className) node.className = className;
            if (text !== undefined) node.textContent = text;
            return node;
        }

        function renderEmpty() {
            messagesEl.innerHTML = '';
            if (!enabled) {
                const notice = el('div', 'surface-soft px-4 py-3 text-xs text-muted',
                    'O assistente está desligado neste servidor (falta configurar o provedor e a chave da API).');
                messagesEl.appendChild(notice);
                return;
            }
            if (emptyTemplate) {
                messagesEl.appendChild(emptyTemplate.content.cloneNode(true));
            }
        }

        function addUserBubble(text) {
            const bubble = el('div', 'agent-bubble agent-bubble-user', text);
            messagesEl.appendChild(bubble);
            scrollToBottom();
            return bubble;
        }

        function addAgentBubble() {
            const bubble = el('div', 'agent-bubble agent-bubble-agent');
            messagesEl.appendChild(bubble);
            scrollToBottom();
            return bubble;
        }

        function typingMarkup() {
            const wrap = el('span', 'agent-typing');
            wrap.innerHTML = '<span></span><span></span><span></span>';
            return wrap;
        }

        function fillAgentBubble(bubble, status, answer, error) {
            bubble.innerHTML = '';
            bubble.classList.toggle('agent-bubble-error', status === 'failed');

            if (status === 'done') {
                bubble.textContent = answer || '';
                return;
            }
            if (status === 'failed') {
                bubble.textContent = error || 'Não consegui responder. Tente de novo.';
                return;
            }
            const label = el('span', 'mr-1.5 align-middle text-muted', 'Pensando');
            const typing = typingMarkup();
            bubble.append(label, typing);
        }

        function pollRun(url, bubble, onFinish) {
            if (polling.has(url)) return;
            const tick = async () => {
                try {
                    const response = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!response.ok) return;
                    const data = await response.json();
                    fillAgentBubble(bubble, data.status, data.answer, data.error);
                    scrollToBottom();
                    if (data.status === 'done' || data.status === 'failed') {
                        clearInterval(polling.get(url));
                        polling.delete(url);
                        if (onFinish) onFinish();
                    }
                } catch (e) {
                    // Falha de rede passageira: tenta de novo no próximo ciclo.
                }
            };
            const timer = setInterval(tick, 1500);
            polling.set(url, timer);
            tick();
        }

        function renderMessages(messages) {
            messagesEl.innerHTML = '';
            if (!messages.length) {
                renderEmpty();
                return;
            }
            messages.forEach(m => {
                addUserBubble(m.question);
                const bubble = addAgentBubble();
                fillAgentBubble(bubble, m.status, m.answer, m.error);
                if (m.status === 'pending' || m.status === 'running') {
                    pollRun(m.url, bubble);
                }
            });
            scrollToBottom();
        }

        async function loadConversation() {
            if (state.loaded) return;
            state.loaded = true;
            try {
                const response = await fetch(drawer.dataset.conversationUrl, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data = await response.json();
                state.conversationId = data.conversation_id || null;
                renderMessages(data.messages || []);
            } catch (e) {
                state.loaded = false;
                renderEmpty();
            }
        }

        async function openDrawer() {
            state.open = true;
            drawer.hidden = false;
            sessionStorage.setItem('agentDrawerOpen', '1');
            loadConversation();
            if (enabled) setTimeout(() => input.focus(), 60);
        }

        function closeDrawer() {
            state.open = false;
            drawer.hidden = true;
            sessionStorage.removeItem('agentDrawerOpen');
        }

        function setBusy(busy) {
            state.busy = busy;
            sendBtn.disabled = busy || !enabled;
            input.readOnly = busy;
        }

        function showErrorBubble(message) {
            const bubble = addAgentBubble();
            bubble.classList.add('agent-bubble-error');
            bubble.textContent = message;
            scrollToBottom();
        }

        async function ask(question) {
            const text = question.trim();
            if (text.length < 3 || state.busy) return;

            // Se ainda está mostrando o estado vazio, limpa antes de mostrar a conversa.
            if (messagesEl.querySelector('[data-agent-suggestions]')) {
                messagesEl.innerHTML = '';
            }

            addUserBubble(text);
            const bubble = addAgentBubble();
            fillAgentBubble(bubble, 'pending');
            setBusy(true);

            try {
                const response = await fetch(drawer.dataset.askUrl, {
                    method: 'POST',
                    headers: jsonHeaders,
                    body: JSON.stringify({ question: text, conversation_id: state.conversationId }),
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    bubble.remove();
                    showErrorBubble(data.message || (data.errors?.question?.[0]) || 'Não consegui enviar a pergunta.');
                    setBusy(false);
                    return;
                }

                state.conversationId = data.conversation_id;
                input.value = '';
                autoGrow();
                pollRun(data.run.url, bubble, () => setBusy(false));
            } catch (e) {
                bubble.remove();
                showErrorBubble('Falha de conexão. Tente de novo.');
                setBusy(false);
            }
        }

        function autoGrow() {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight, 112) + 'px';
        }

        form.addEventListener('submit', e => {
            e.preventDefault();
            if (!enabled) return;
            ask(input.value);
        });

        input.addEventListener('input', autoGrow);
        input.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                form.requestSubmit();
            }
        });

        drawer.querySelector('[data-agent-close]')?.addEventListener('click', closeDrawer);

        drawer.querySelector('[data-agent-new]')?.addEventListener('click', async () => {
            if (state.busy) return;
            try {
                const response = await fetch(drawer.dataset.newUrl, {
                    method: 'POST',
                    headers: jsonHeaders,
                });
                const data = await response.json();
                state.conversationId = data.conversation_id || null;
                renderEmpty();
                if (enabled) input.focus();
            } catch (e) {}
        });

        // Clique nos chips de sugestão do estado vazio.
        messagesEl.addEventListener('click', e => {
            const chip = e.target.closest('[data-agent-suggestion]');
            if (!chip) return;
            ask(chip.dataset.agentSuggestion || chip.textContent);
        });

        // Botão flutuante do agente: arrastar move (posição salva no navegador); clicar abre o chat.
        // Ao soltar, ele nunca fica no meio da tela: encosta na borda mais próxima mantendo a altura.
        const fab = document.getElementById('agentFab');
        if (fab) {
            const EDGE = 16;
            let moved = false;
            let drag = null;

            // O botão nunca sobe por cima do header (tema, nome e Sair).
            const minTop = () => {
                const header = document.querySelector('header');
                if (! header) return EDGE;
                const rect = header.getBoundingClientRect();
                return Math.max(EDGE, Math.min(rect.bottom, window.innerHeight * 0.4) + EDGE);
            };

            const clampPos = (left, top) => {
                const w = fab.offsetWidth;
                const h = fab.offsetHeight;
                const min = minTop();
                const maxLeft = Math.max(EDGE, window.innerWidth - w - EDGE);
                const maxTop = Math.max(min, window.innerHeight - h - EDGE);
                return {
                    left: Math.min(Math.max(EDGE, left), maxLeft),
                    top: Math.min(Math.max(min, top), maxTop),
                };
            };

            const snapToEdge = (left, top) => {
                const w = fab.offsetWidth;
                const h = fab.offsetHeight;
                const min = minTop();
                const maxTop = Math.max(min, window.innerHeight - h - EDGE);
                const clampedTop = Math.min(Math.max(min, top), maxTop);
                const center = left + w / 2;
                const snappedLeft = center > window.innerWidth / 2
                    ? Math.max(EDGE, window.innerWidth - w - EDGE)
                    : EDGE;
                return { left: snappedLeft, top: clampedTop };
            };

            const applyPos = (left, top) => {
                const pos = clampPos(left, top);
                fab.style.left = pos.left + 'px';
                fab.style.top = pos.top + 'px';
                fab.style.right = 'auto';
                fab.style.bottom = 'auto';
                return pos;
            };

            const savePos = pos => {
                try {
                    localStorage.setItem('agentFabPosition', JSON.stringify(pos));
                } catch (e) {}
            };

            try {
                const saved = JSON.parse(localStorage.getItem('agentFabPosition') || 'null');
                if (saved && Number.isFinite(saved.left) && Number.isFinite(saved.top)) {
                    const pos = snapToEdge(saved.left, saved.top);
                    applyPos(pos.left, pos.top);
                }
            } catch (e) {}

            window.addEventListener('resize', () => {
                if (!fab.style.left) return;
                const rect = fab.getBoundingClientRect();
                const pos = snapToEdge(rect.left, rect.top);
                applyPos(pos.left, pos.top);
                savePos(pos);
            });

            fab.addEventListener('pointerdown', e => {
                if (e.pointerType === 'mouse' && e.button !== 0) return;
                const rect = fab.getBoundingClientRect();
                drag = { id: e.pointerId, startX: e.clientX, startY: e.clientY, left: rect.left, top: rect.top };
                moved = false;
                fab.classList.remove('is-snapping');
                fab.classList.add('is-dragging');
                try {
                    fab.setPointerCapture(e.pointerId);
                } catch (err) {}
            });

            fab.addEventListener('pointermove', e => {
                if (!drag || e.pointerId !== drag.id) return;
                const dx = e.clientX - drag.startX;
                const dy = e.clientY - drag.startY;
                if (!moved && Math.hypot(dx, dy) < 4) return;
                moved = true;
                e.preventDefault();
                applyPos(drag.left + dx, drag.top + dy);
            });

            const endDrag = e => {
                if (!drag || (e && e.pointerId !== drag.id)) return;
                const wasMoved = moved;
                fab.classList.remove('is-dragging');
                try {
                    fab.releasePointerCapture(drag.id);
                } catch (err) {}
                drag = null;
                if (wasMoved) {
                    const rect = fab.getBoundingClientRect();
                    const pos = snapToEdge(rect.left, rect.top);
                    // Volta para a borda com animação, na mesma altura em que foi solto.
                    fab.classList.add('is-snapping');
                    applyPos(pos.left, pos.top);
                    savePos(pos);
                    setTimeout(() => fab.classList.remove('is-snapping'), 340);
                    // O click dispara logo depois do pointerup; ignora se acabou de arrastar.
                    setTimeout(() => {
                        moved = false;
                    }, 0);
                }
            };

            fab.addEventListener('pointerup', endDrag);
            fab.addEventListener('pointercancel', endDrag);

            fab.addEventListener('click', e => {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (moved) return;
                state.open ? closeDrawer() : openDrawer();
            });
        }

        document.querySelectorAll('[data-agent-open]').forEach(btn => {
            btn.addEventListener('click', () => (state.open ? closeDrawer() : openDrawer()));
        });

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && state.open) closeDrawer();
        });

        // Continua aberto ao trocar de página (o layout recarrega inteiro).
        if (sessionStorage.getItem('agentDrawerOpen') === '1') {
            openDrawer();
        }
    })();
</script>
