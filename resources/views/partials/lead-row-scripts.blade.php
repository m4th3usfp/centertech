{{-- Script compartilhado das linhas de lead (Painel e Relatório):
     "Ver tudo / Ver menos" da sugestão. Delegado no document, então sobrevive à busca ao vivo. --}}
<script>
    document.addEventListener('click', function (event) {
        if (! (event.target instanceof Element)) {
            return;
        }

        const toggle = event.target.closest('[data-suggestion-toggle]');
        if (! toggle) {
            return;
        }

        const box = toggle.closest('td')?.querySelector('[data-suggestion]');
        if (! box) {
            return;
        }

        const open = box.classList.toggle('is-open');
        toggle.textContent = open ? 'Ver menos' : 'Ver tudo';
    });
</script>
