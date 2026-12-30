(() => {
    const panel = document.querySelector('.dashboard');
    const filtros = panel?.querySelector('.deadline-filters');
    if (!filtros) return;

    filtros.addEventListener('submit', event => {
        if (!event.submitter) return;
        event.preventDefault();
        const prioridad = event.submitter.value;
        const todos = prioridad === 'todos';

        for (const boton of filtros.querySelectorAll('button')) {
            boton.setAttribute('aria-pressed', boton.value === prioridad);
        }
        for (const grupo of panel.querySelectorAll('.deadline-group')) {
            grupo.hidden = !todos && grupo.dataset.grupo !== prioridad;
            for (const fila of grupo.querySelectorAll('[data-extra]')) {
                fila.hidden = todos;
            }
        }

        // Cada pestaña conserva su propio filtro, incluso al usar Atrás o Regresar.
        const conPrioridad = href => {
            const url = new URL(href);
            if (todos) url.searchParams.delete('prioridad');
            else url.searchParams.set('prioridad', prioridad);
            return url;
        };
        history.replaceState(history.state, '', conPrioridad(location.href));
        for (const enlace of panel.querySelectorAll('a[href*="origen=panel"]')) {
            enlace.href = conPrioridad(enlace.href);
        }
    });
})();
