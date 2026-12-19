// Interacciones generales del sistema. Sin dependencias y sin código en línea (CSP).
(() => {
    const body = document.body;
    const isTyping = (el) => el && (el.isContentEditable || /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName));

    /* ---------- Menú lateral en celulares ---------- */
    const toggle = document.querySelector('[data-nav-toggle]');
    const scrim = document.querySelector('[data-nav-close]');
    const sidebar = document.getElementById('shell-sidebar');
    if (toggle && scrim && sidebar) {
        const setOpen = (open) => {
            body.classList.toggle('nav-open', open);
            toggle.setAttribute('aria-expanded', String(open));
            toggle.querySelector('.sr-only').textContent = open ? 'Cerrar menú' : 'Abrir menú';
            scrim.hidden = !open;
            if (open) {
                // Lleva el foco al ítem actual para que el teclado y los lectores de pantalla sigan el menú.
                (sidebar.querySelector('[aria-current="page"]') || sidebar.querySelector('a')).focus({ preventScroll: true });
            } else if (sidebar.contains(document.activeElement)) {
                toggle.focus({ preventScroll: true });
            }
        };
        toggle.addEventListener('click', () => setOpen(!body.classList.contains('nav-open')));
        scrim.addEventListener('click', () => setOpen(false));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && body.classList.contains('nav-open')) setOpen(false);
            // Mantiene el tabulador dentro del menú mientras está abierto.
            if (event.key === 'Tab' && body.classList.contains('nav-open')) {
                const items = [...sidebar.querySelectorAll('a, button')];
                const first = items[0], last = items[items.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
        // Si se agranda la ventana con el menú abierto, se cierra solo.
        window.matchMedia('(min-width: 901px)').addEventListener('change', (m) => { if (m.matches) setOpen(false); });
    }

    /* ---------- Formularios: un solo envío y señal de "procesando" ---------- */
    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (form.dataset.sending === '1') { event.preventDefault(); return; }
        form.dataset.sending = '1';
        const button = event.submitter || form.querySelector('button[type="submit"], button:not([type])');
        // Se marca después del envío para no perder el valor del botón (algunos formularios lo usan).
        setTimeout(() => { if (button) { button.classList.add('is-busy'); button.setAttribute('aria-busy', 'true'); } }, 0);
        // Por si la respuesta es una descarga y la página no cambia.
        setTimeout(() => { delete form.dataset.sending; if (button) { button.classList.remove('is-busy'); button.removeAttribute('aria-busy'); } }, 8000);
    });
    // Al volver con "Atrás" el navegador puede restaurar la página tal como quedó: se limpia el estado.
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('form[data-sending]').forEach((f) => delete f.dataset.sending);
        document.querySelectorAll('.is-busy').forEach((b) => { b.classList.remove('is-busy'); b.removeAttribute('aria-busy'); });
    });

    /* ---------- Avisos de "guardado": se pueden cerrar y se van solos ---------- */
    document.querySelectorAll('[data-notice-close]').forEach((button) => {
        const notice = button.closest('.notice');
        const close = () => { notice.classList.add('is-leaving'); setTimeout(() => notice.remove(), 300); };
        button.addEventListener('click', close);
        let timer = setTimeout(close, 6000);
        notice.addEventListener('mouseenter', () => clearTimeout(timer));
        notice.addEventListener('focusin', () => clearTimeout(timer));
    });

    /* ---------- Atajos de teclado ---------- */
    document.addEventListener('keydown', (event) => {
        if (event.ctrlKey || event.metaKey || event.altKey || isTyping(document.activeElement) || body.classList.contains('nav-open')) return;
        const search = document.querySelector('.shell-search input[type="search"]');
        if (event.key === '/' && search && search.offsetParent) { event.preventDefault(); search.focus(); return; }
        if (event.key.toLowerCase() === 'n') {
            const create = document.querySelector('.agenda-new-appointment, .shell-quick-action');
            if (create) { event.preventDefault(); create.click(); }
            return;
        }
        const target = document.querySelector(`[data-shortcut="${event.key.length === 1 ? event.key.toLowerCase() : event.key}"]`);
        if (target) { event.preventDefault(); target.click(); }
    });

    /* ---------- Agenda ---------- */
    const filters = document.querySelector('.agenda-controls');
    if (filters) {
        // Los filtros se aplican apenas se elige una opción; el botón "Aplicar" queda para quien no usa JavaScript.
        filters.querySelectorAll('select').forEach((select) => select.addEventListener('change', () => filters.requestSubmit()));
        // La fecha se aplica al salir del campo (o con Enter): así no recarga mientras se escribe el año.
        const date = filters.querySelector('input[type="date"]');
        if (date) {
            const initial = date.value;
            date.addEventListener('blur', () => { if (date.value && date.value !== initial) filters.requestSubmit(); });
        }
    }
    // Un turno se abre con Enter o espacio cuando tiene el foco, y se cierra con Escape.
    document.querySelectorAll('.agenda-calendar .agenda-appointment').forEach((card) => {
        card.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') { card.blur(); document.activeElement.blur(); }
        });
    });
    // Grilla de día y semana: un clic en un hueco libre abre "Nuevo turno" con día, hora y profesional.
    const grid = document.querySelector('.tg-body[data-new-base]');
    if (grid) {
        const dayStart = Number(grid.dataset.dayStart), dayEnd = Number(grid.dataset.dayEnd);
        const ghost = document.createElement('div');
        ghost.className = 'tg-ghost';
        const timeAt = (col, clientY) => {
            const minutes = dayStart + Math.floor((clientY - col.getBoundingClientRect().top) / 6 / 3) * 15;
            return Math.max(dayStart, Math.min(dayEnd - 15, minutes));
        };
        const hhmm = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
        grid.addEventListener('mousemove', (event) => {
            const col = event.target.closest('.tg-col');
            if (!col || event.target.closest('.agenda-appointment')) { ghost.remove(); return; }
            const m = timeAt(col, event.clientY);
            ghost.style.top = `${(m - dayStart) / 5 * 6}px`;
            ghost.textContent = `+ ${hhmm(m)}`;
            if (ghost.parentNode !== col) col.append(ghost);
        });
        grid.addEventListener('mouseleave', () => ghost.remove());
        grid.addEventListener('click', (event) => {
            const col = event.target.closest('.tg-col');
            if (!col || event.target.closest('.agenda-appointment, a, button')) return;
            const url = new URL(grid.dataset.newBase, location.origin);
            url.searchParams.set('date', col.dataset.date);
            url.searchParams.set('time', hhmm(timeAt(col, event.clientY)));
            if (col.dataset.employee) url.searchParams.set('employee', col.dataset.employee);
            location.href = url.pathname + url.search;
        });
    }
    // Mes en celular: tocar un día abre la vista de ese día.
    const month = document.querySelector('.agenda-month');
    if (month) {
        month.addEventListener('click', (event) => {
            if (!window.matchMedia('(max-width: 640px)').matches || event.target.closest('a')) return;
            const day = event.target.closest('.agenda-day-card');
            const link = day && day.querySelector('h2 a');
            if (link) link.click();
        });
    }
})();
