const app = document.getElementById('inboxApp');

if (app) {
    const list = document.getElementById('chatList');
    const threadBody = document.getElementById('threadBody');
    const chatHeader = document.getElementById('chatHeader');
    const detailsPane = document.getElementById('detailsPane');
    const composer = document.getElementById('inboxComposer');
    const sendForm = document.getElementById('inboxSendForm');
    const messageText = document.getElementById('inboxMessageText');
    const mediaInput = document.getElementById('inboxMediaInput');
    const sendButton = document.getElementById('inboxSendButton');
    const attachmentRow = document.getElementById('inboxAttachmentRow');
    const attachmentName = document.getElementById('inboxAttachmentName');
    const attachmentClear = document.getElementById('inboxAttachmentClear');
    const sendError = document.getElementById('inboxSendError');
    const search = document.getElementById('inboxSearch');
    const chatCount = document.getElementById('chatCount');
    const newMessagesButton = document.getElementById('newMessagesButton');

    const pollMs = Number.parseInt(app.dataset.pollMs || '5000', 10);
    const listUrl = app.dataset.listUrl;
    const messagesUrlTemplate = app.dataset.messagesUrlTemplate;
    const main = app.closest('main');

    function fitInbox() {
        const mainStyle = main ? window.getComputedStyle(main) : null;
        const bottomPadding = mainStyle ? Number.parseFloat(mainStyle.paddingBottom) || 0 : 0;
        let top = 0;
        let node = app;

        while (node) {
            top += node.offsetTop;
            node = node.offsetParent;
        }

        const available = window.innerHeight - top - bottomPadding;

        if (available > 0) {
            app.style.height = `${Math.max(340, available)}px`;
        }
    }

    fitInbox();
    window.requestAnimationFrame(fitInbox);
    document.fonts?.ready.then(fitInbox).catch(() => {});
    window.addEventListener('resize', fitInbox);

    let chatId = Number.parseInt(app.dataset.selectedChat || '0', 10) || null;
    let latestMessageId = Number.parseInt(app.dataset.latestMessageId || '0', 10) || 0;
    let polling = false;
    let searchTimer = null;

    function listRequestUrl() {
        const params = new URLSearchParams(window.location.search);

        if (chatId) {
            params.set('selected', String(chatId));
        } else {
            params.delete('selected');
        }

        const query = params.toString();

        return query ? `${listUrl}?${query}` : listUrl;
    }

    function messagesRequestUrl() {
        return `${messagesUrlTemplate.replace('__CHAT__', String(chatId))}?after=${latestMessageId}`;
    }

    async function fetchJson(url) {
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Falha ao carregar ${url}`);
        }

        return response.json();
    }

    function setActiveChat(id) {
        document.querySelectorAll('#chatList [data-chat-id]').forEach((item) => {
            const active = Number.parseInt(item.dataset.chatId, 10) === id;
            item.classList.toggle('is-active', active);
            item.setAttribute('aria-current', active ? 'true' : 'false');
        });
    }

    function threadScroll() {
        return document.getElementById('threadScroll');
    }

    function scrollToBottom() {
        const scroll = threadScroll();

        if (scroll) {
            scroll.scrollTop = scroll.scrollHeight;
        }

        newMessagesButton?.classList.add('hidden');
    }

    function isNearBottom() {
        const scroll = threadScroll();

        if (!scroll) {
            return true;
        }

        return scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight < 120;
    }

    async function refreshList() {
        if (!list) {
            return;
        }

        const scrollTop = list.scrollTop;
        const data = await fetchJson(listRequestUrl());

        list.innerHTML = data.html;
        list.scrollTop = scrollTop;

        if (chatCount) {
            chatCount.textContent = String(data.count);
        }

        if (chatId) {
            setActiveChat(chatId);
        }
    }

    function appendMessages(payload) {
        const scroll = threadScroll();

        if (!scroll || !Array.isArray(payload.messages) || payload.messages.length === 0) {
            return;
        }

        const shouldScroll = isNearBottom();
        let lastDay = scroll.dataset.lastDay || '';

        scroll.querySelector('.inbox-thread-empty')?.remove();

        payload.messages.forEach((message) => {
            if (message.day !== lastDay) {
                const divider = document.createElement('div');
                divider.className = 'inbox-day-divider';
                divider.dataset.day = message.day;

                const label = document.createElement('span');
                label.textContent = message.day_label;
                divider.appendChild(label);

                scroll.appendChild(divider);
                lastDay = message.day;
            }

            const template = document.createElement('template');
            template.innerHTML = message.html.trim();

            if (template.content.firstElementChild) {
                scroll.appendChild(template.content.firstElementChild);
            }
        });

        scroll.dataset.lastDay = lastDay;
        latestMessageId = Number.parseInt(payload.latestMessageId || latestMessageId, 10) || latestMessageId;
        app.dataset.latestMessageId = String(latestMessageId);

        if (shouldScroll) {
            scrollToBottom();
        } else {
            newMessagesButton?.classList.remove('hidden');
        }
    }

    let sending = false;

    function updateSendButton() {
        if (!sendButton) {
            return;
        }

        const hasText = (messageText?.value || '').trim() !== '';
        const hasFile = (mediaInput?.files?.length || 0) > 0;
        sendButton.disabled = sending || (!hasText && !hasFile);
    }

    function resetComposer() {
        sendForm?.reset();
        attachmentRow?.classList.add('hidden');
        attachmentRow?.classList.remove('flex');
        if (attachmentName) {
            attachmentName.textContent = '';
        }
        if (sendError) {
            sendError.textContent = '';
            sendError.classList.add('hidden');
        }
        updateSendButton();
    }

    function showSendError(message) {
        if (!sendError) {
            return;
        }

        sendError.textContent = message;
        sendError.classList.toggle('hidden', message === '');
    }

    messageText?.addEventListener('input', updateSendButton);

    messageText?.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            sendForm?.requestSubmit();
        }
    });

    mediaInput?.addEventListener('change', () => {
        const file = mediaInput.files?.[0];

        if (file && attachmentRow && attachmentName) {
            attachmentName.textContent = file.name;
            attachmentRow.classList.remove('hidden');
            attachmentRow.classList.add('flex');
        } else {
            attachmentRow?.classList.add('hidden');
            attachmentRow?.classList.remove('flex');
        }

        updateSendButton();
    });

    attachmentClear?.addEventListener('click', () => {
        if (mediaInput) {
            mediaInput.value = '';
        }

        attachmentRow?.classList.add('hidden');
        attachmentRow?.classList.remove('flex');
        updateSendButton();
    });

    sendForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!chatId || sending) {
            return;
        }

        sending = true;
        updateSendButton();
        showSendError('');

        const expectedChatId = chatId;
        const url = messagesUrlTemplate.replace('__CHAT__', String(chatId));

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(sendForm),
                credentials: 'same-origin',
            });
            const data = await response.json().catch(() => ({}));

            if (!response.ok) {
                const validation = data.errors ? Object.values(data.errors).flat().join(' ') : '';
                throw new Error(validation || data.message || 'Não foi possível enviar a mensagem.');
            }

            if (expectedChatId === chatId) {
                appendMessages(data);
                resetComposer();
                refreshList().catch(() => {});
                scrollToBottom();
            }
        } catch (error) {
            if (expectedChatId === chatId) {
                showSendError(error.message || 'Não foi possível enviar a mensagem.');
            }
        } finally {
            sending = false;
            updateSendButton();
        }
    });

    updateSendButton();

    async function pollMessages() {
        if (!chatId) {
            return;
        }

        const expectedChatId = chatId;
        const data = await fetchJson(messagesRequestUrl());

        if (expectedChatId !== chatId) {
            return;
        }

        appendMessages(data);
    }

    async function selectChat(id, url) {
        if (!id) {
            return;
        }

        const data = await fetchJson(url);

        chatId = Number.parseInt(data.chatId, 10) || null;
        latestMessageId = Number.parseInt(data.latestMessageId || '0', 10) || 0;

        app.dataset.selectedChat = chatId ? String(chatId) : '';
        app.dataset.latestMessageId = String(latestMessageId);

        if (chatHeader) {
            chatHeader.innerHTML = data.header;
        }

        if (threadBody) {
            threadBody.innerHTML = data.thread;
        }

        if (detailsPane) {
            detailsPane.innerHTML = data.details;
        }

        composer?.classList.remove('hidden');
        resetComposer();
        app.classList.add('is-chat-open');
        newMessagesButton?.classList.add('hidden');

        setActiveChat(chatId);
        scrollToBottom();
    }

    function updateChatUrl(id, replace = false) {
        const url = new URL(window.location.href);

        if (id) {
            url.searchParams.set('chat', String(id));
        } else {
            url.searchParams.delete('chat');
        }

        if (replace) {
            window.history.replaceState({ chat: id }, '', url);
        } else {
            window.history.pushState({ chat: id }, '', url);
        }
    }

    function closeChatOnMobile() {
        app.classList.remove('is-chat-open');
        updateChatUrl(null, true);
    }

    async function poll() {
        if (polling || document.hidden) {
            return;
        }

        polling = true;

        try {
            await refreshList();
            await pollMessages();
        } catch (error) {
            console.warn('[atendimento] falha ao atualizar', error);
        } finally {
            polling = false;
        }
    }

    document.addEventListener('click', (event) => {
        const chatLink = event.target.closest('#chatList [data-chat-id]');

        if (chatLink) {
            event.preventDefault();

            selectChat(
                Number.parseInt(chatLink.dataset.chatId, 10),
                chatLink.dataset.chatUrl,
            )
                .then(() => updateChatUrl(chatLink.dataset.chatId))
                .catch(() => {
                    window.location.href = chatLink.href;
                });

            return;
        }

        if (event.target.closest('[data-inbox-back]')) {
            closeChatOnMobile();

            return;
        }

        if (event.target.closest('#inboxRefresh')) {
            poll();

            return;
        }

        if (event.target.closest('#newMessagesButton')) {
            scrollToBottom();
        }
    });

    document.addEventListener(
        'scroll',
        (event) => {
            if (event.target.id === 'threadScroll' && isNearBottom()) {
                newMessagesButton?.classList.add('hidden');
            }
        },
        true,
    );

    search?.addEventListener('input', () => {
        window.clearTimeout(searchTimer);

        searchTimer = window.setTimeout(() => {
            const url = new URL(window.location.href);
            const term = search.value.trim();

            if (term !== '') {
                url.searchParams.set('q', term);
            } else {
                url.searchParams.delete('q');
            }

            window.history.replaceState({}, '', url);
            refreshList().catch((error) => console.warn('[atendimento] falha na busca', error));
        }, 300);
    });

    window.addEventListener('popstate', () => {
        window.location.reload();
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            poll();
        }
    });

    if (chatId) {
        scrollToBottom();
    }

    window.setInterval(poll, pollMs);
}
