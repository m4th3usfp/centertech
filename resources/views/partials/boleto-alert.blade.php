{{-- Pop-up "Novos clientes de boleto": consulta a cada 60 s e guarda o último id visto neste navegador. --}}
<div id="boletoAlert" role="alert"
    class="surface fixed bottom-4 right-4 z-50 hidden w-[calc(100%-2rem)] max-w-sm border-accent/40 p-4 text-sm text-fg">
    <div class="flex items-start justify-between gap-3">
        <div>
            <p class="flex items-center gap-2 font-semibold text-accent-strong">
                <span aria-hidden="true">🧾</span> Novos clientes de boleto
            </p>
            <p id="boletoAlertText" class="mt-1 text-muted"></p>
            <a id="boletoAlertLink" href="{{ route('painel.boletos') }}"
                class="mt-2 inline-block font-semibold text-accent-strong underline decoration-accent/50 underline-offset-2 transition-colors hover:decoration-accent">Ver clientes de boleto</a>
        </div>
        <button type="button" id="boletoAlertClose" aria-label="Fechar aviso"
            class="btn btn-ghost h-7 w-7 p-0 text-base leading-none">&times;</button>
    </div>
</div>

<script>
    (function () {
        const url = @json(route('painel.boletos.check'));
        const box = document.getElementById('boletoAlert');
        const text = document.getElementById('boletoAlertText');
        let pendingLatest = 0;

        function getSeen() {
            try {
                const v = localStorage.getItem('boleto_seen_id');
                return v === null ? null : (parseInt(v, 10) || 0);
            } catch (e) { return null; }
        }

        function setSeen(id) {
            try { localStorage.setItem('boleto_seen_id', String(id)); } catch (e) {}
        }

        function dismiss() {
            if (pendingLatest > 0) setSeen(pendingLatest);
            box.classList.add('hidden');
        }

        function reveal() {
            box.classList.remove('hidden');
            box.classList.remove('animate-slide-up');
            void box.offsetWidth;
            box.classList.add('animate-slide-up');
        }

        document.getElementById('boletoAlertClose')?.addEventListener('click', dismiss);
        // Clicar no link também conta como visto (a própria página grava o id ao abrir).
        document.getElementById('boletoAlertLink')?.addEventListener('click', function () {
            if (pendingLatest > 0) setSeen(pendingLatest);
        });

        async function check() {
            try {
                const seen = getSeen();
                const res = await fetch(seen === null ? url : url + '?after=' + seen, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) return;
                const data = await res.json();

                // Primeiro acesso deste navegador: só marca a base, sem avisar do passado.
                if (seen === null) { setSeen(data.latest_id); return; }

                if (data.count > 0) {
                    pendingLatest = data.latest_id;
                    text.textContent = data.clients + (data.clients === 1 ? ' cliente falou' : ' clientes falaram')
                        + ' de boleto (' + data.count + (data.count === 1 ? ' mensagem nova).' : ' mensagens novas).');
                    reveal();
                }
            } catch (e) { /* sem rede ou erro: tenta de novo no próximo ciclo */ }
        }

        check();
        setInterval(check, 60000);
    })();
</script>
