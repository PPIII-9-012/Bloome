// Asistente del formulario de turnos: búsqueda de cliente y servicios, elección de profesional,
// horarios libres y resumen. Todo es una ayuda visual: el servidor vuelve a validar al guardar.
(() => {
    const form = document.querySelector('[data-appointment-form]');
    const dataNode = document.getElementById('appointment-planner');
    if (!form || !dataNode) return;
    let planner;
    try { planner = JSON.parse(dataNode.textContent); } catch { return; }

    const $ = (selector, root = form) => root.querySelector(selector);
    const $$ = (selector, root = form) => [...root.querySelectorAll(selector)];
    const el = (tag, className, text) => { const n = document.createElement(tag); if (className) n.className = className; if (text != null) n.textContent = text; return n; };
    const toMin = (hhmm) => { const [h, m] = hhmm.split(':').map(Number); return h * 60 + m; };
    const toHHMM = (min) => `${String(Math.floor(min / 60)).padStart(2, '0')}:${String(min % 60).padStart(2, '0')}`;
    const weekdays = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
    const months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const pad = (n) => String(n).padStart(2, '0');
    const isoDate = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parseDate = (iso) => { const [y, m, d] = iso.split('-').map(Number); return new Date(y, m - 1, d); };
    const money = (n) => '$ ' + n.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const duration = (min) => (min >= 60 ? `${Math.floor(min / 60)} h${min % 60 ? ' ' + (min % 60) + ' min' : ''}` : `${min} min`);
    const noEnter = (input) => input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });

    const clientSelect = $('#client_id');
    const employeeSelect = $('#employee_id');
    const startsAt = $('#starts_at');
    const serviceBoxes = $$('.appointment-service input[type="checkbox"]');
    form.classList.add('is-enhanced');
    form.noValidate = true; // los faltantes se avisan en el resumen, en español y con el paso a completar

    /* ---------- 1. Cliente: buscador sobre la lista ---------- */
    const clientSearch = el('input', 'ap-search');
    Object.assign(clientSearch, { type: 'search', placeholder: 'Buscar por nombre, apellido o teléfono', autocomplete: 'off' });
    clientSearch.setAttribute('aria-label', 'Buscar cliente');
    clientSelect.before(clientSearch);
    noEnter(clientSearch);
    clientSearch.addEventListener('input', () => {
        const q = clientSearch.value.trim().toLowerCase();
        let visible = 0, last = null;
        [...clientSelect.options].forEach((option, i) => {
            if (i === 0) return;
            const match = !q || (option.dataset.search || '').includes(q);
            option.hidden = !match;
            if (match) { visible++; last = option; }
        });
        // Mientras se busca, la lista queda abierta debajo para elegir con un clic.
        clientSelect.size = q ? Math.min(Math.max(visible, 2), 6) : 0;
        clientSelect.classList.toggle('is-listing', !!q);
        if (q && visible === 1) { clientSelect.value = last.value; update(); }
    });
    clientSearch.addEventListener('keydown', (e) => { if (e.key === 'ArrowDown' && clientSelect.size) { e.preventDefault(); clientSelect.focus(); } });
    clientSelect.addEventListener('change', () => {
        if (clientSelect.size) { clientSelect.size = 0; clientSelect.classList.remove('is-listing'); clientSearch.value = ''; [...clientSelect.options].forEach((o) => { o.hidden = false; }); }
        update();
    });

    /* ---------- 2. Servicios: agrupados por categoría y con buscador ---------- */
    const fieldset = $('.appointment-services');
    const serviceSearch = el('input', 'ap-search');
    Object.assign(serviceSearch, { type: 'search', placeholder: 'Buscar servicio', autocomplete: 'off' });
    serviceSearch.setAttribute('aria-label', 'Buscar servicio');
    noEnter(serviceSearch);
    const serviceList = el('div', 'ap-service-groups');
    const groups = new Map();
    $$('.appointment-service', fieldset).forEach((label) => {
        const name = label.dataset.category || 'Otros';
        if (!groups.has(name)) {
            const group = el('div', 'ap-service-group');
            group.append(el('h3', 'ap-service-group-title', name), el('div', 'ap-service-grid'));
            groups.set(name, group);
        }
        groups.get(name).lastChild.append(label);
    });
    [...groups.keys()].sort((a, b) => a.localeCompare(b, 'es')).forEach((k) => serviceList.append(groups.get(k)));
    fieldset.append(serviceSearch, serviceList);
    serviceSearch.addEventListener('input', () => {
        const q = serviceSearch.value.trim().toLowerCase();
        groups.forEach((group) => {
            let any = false;
            $$('.appointment-service', group).forEach((label) => { const m = !q || label.dataset.search.includes(q) || label.querySelector('input').checked; label.hidden = !m; any = any || m; });
            group.hidden = !any;
        });
    });
    serviceBoxes.forEach((box) => box.addEventListener('change', update));

    /* ---------- 3. Profesional: tarjetas con su color ---------- */
    const people = el('div', 'ap-people');
    people.setAttribute('role', 'radiogroup');
    people.setAttribute('aria-label', 'Profesional');
    [...employeeSelect.options].forEach((option) => {
        if (!option.value) return;
        const info = planner.employees[option.value] || {};
        const card = el('button', 'ap-person');
        card.type = 'button';
        card.dataset.value = option.value;
        card.setAttribute('role', 'radio');
        const dot = el('span', 'ap-person-dot');
        dot.style.setProperty('--person-color', info.color || '#0B3B3C');
        const initials = option.textContent.trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
        dot.textContent = initials;
        card.append(dot, el('span', 'ap-person-name', option.textContent.trim()));
        card.addEventListener('click', () => { employeeSelect.value = option.value; update(); });
        people.append(card);
    });
    employeeSelect.closest('.field').after(people);
    employeeSelect.closest('.field').classList.add('ap-native');
    employeeSelect.addEventListener('change', update);

    /* ---------- 4. Día y horario: días rápidos + horarios libres ---------- */
    const when = $('[data-when]');
    when.hidden = false;
    const nativeWhen = $('.ap-datetime');
    nativeWhen.classList.add('ap-native');
    const [initialDate, initialTime] = (startsAt.value || '').split('T');
    let selectedDate = initialDate || isoDate(new Date());
    // En un turno nuevo, la hora de 09:00 que trae el servidor es solo un valor por defecto: se pide elegirla.
    let selectedTime = initialTime && !form.hasAttribute('data-fresh') ? initialTime.slice(0, 5) : '';
    let touchedTime = false;

    const dayBar = el('div', 'ap-days');
    const dateInput = el('input', 'ap-date');
    dateInput.type = 'date';
    dateInput.setAttribute('aria-label', 'Elegir otra fecha');
    const slotsBox = el('div', 'ap-slots');
    slotsBox.setAttribute('aria-live', 'polite');
    const manual = el('button', 'ap-link-button', 'Elegir la hora a mano');
    manual.type = 'button';
    manual.addEventListener('click', () => { nativeWhen.classList.toggle('ap-native'); manual.textContent = nativeWhen.classList.contains('ap-native') ? 'Elegir la hora a mano' : 'Ocultar hora manual'; });
    const whenTop = el('div', 'ap-when-top');
    whenTop.append(dayBar, dateInput);
    when.append(whenTop, slotsBox, manual);
    noEnter(dateInput);
    dateInput.addEventListener('change', () => { if (dateInput.value) { selectedDate = dateInput.value; renderDays(); update(); } });
    startsAt.addEventListener('change', () => { const [d, t] = startsAt.value.split('T'); if (d) selectedDate = d; if (t) selectedTime = t.slice(0, 5); touchedTime = true; renderDays(); update(); });

    function renderDays() {
        dayBar.textContent = '';
        const today = new Date(); today.setHours(0, 0, 0, 0);
        const start = parseDate(selectedDate) < today ? parseDate(selectedDate) : today;
        for (let i = 0; i < 7; i++) {
            const d = new Date(start); d.setDate(start.getDate() + i);
            const iso = isoDate(d);
            const b = el('button', 'ap-day' + (iso === selectedDate ? ' is-current' : ''));
            b.type = 'button';
            b.setAttribute('aria-pressed', String(iso === selectedDate));
            const label = iso === isoDate(today) ? 'Hoy' : (i === 1 && start.getTime() === today.getTime() ? 'Mañana' : weekdays[d.getDay()].slice(0, 3));
            b.append(el('span', 'ap-day-name', label), el('span', 'ap-day-num', String(d.getDate())));
            b.addEventListener('click', () => { selectedDate = iso; renderDays(); update(); });
            dayBar.append(b);
        }
        dateInput.value = selectedDate;
    }

    // Calcula los horarios libres del día para la profesional y la duración elegidas.
    function freeSlots(date, employeeId, minutes) {
        const d = parseDate(date);
        const weekday = d.getDay() === 0 ? 7 : d.getDay();
        if (planner.holidays.includes(date)) return { reason: 'Ese día es feriado: el centro no da turnos.' };
        const biz = planner.business[weekday];
        if (!biz || !biz.on) return { reason: `El centro no abre los ${weekdays[d.getDay()]}.` };
        const emp = planner.employees[employeeId];
        if (!emp) return { reason: 'No encontramos el horario de esta profesional.' };
        if ((emp.away || []).some((a) => a.from <= date && a.until >= date)) return { reason: 'La profesional está de vacaciones o ausente ese día.' };
        const sch = emp.schedule[weekday];
        if (!sch || !sch.on) return { reason: `La profesional no atiende los ${weekdays[d.getDay()]}.` };
        const open = Math.max(toMin(biz.start), toMin(sch.start));
        const close = Math.min(toMin(biz.end), toMin(sch.end));
        const blocked = planner.busy.filter((b) => String(b.e) === String(employeeId) && b.d === date).map((b) => [toMin(b.s), toMin(b.f)]);
        if (sch.breakStart && sch.breakEnd) blocked.push([toMin(sch.breakStart), toMin(sch.breakEnd)]);
        const now = new Date();
        const nowMin = date === isoDate(now) ? now.getHours() * 60 + now.getMinutes() : -1;
        const slots = [];
        for (let t = open; t + minutes <= close; t += 15) {
            const free = !blocked.some(([s, f]) => t < f && t + minutes > s) && t > nowMin;
            slots.push({ time: toHHMM(t), free });
        }
        return { slots, open: toHHMM(open), close: toHHMM(close) };
    }

    function renderSlots(minutes) {
        slotsBox.textContent = '';
        const employeeId = employeeSelect.value;
        if (!employeeId) { slotsBox.append(el('p', 'ap-slots-empty', 'Elegí una profesional para ver sus horarios libres.')); return null; }
        if (!minutes) { slotsBox.append(el('p', 'ap-slots-empty', 'Elegí al menos un servicio: con la duración calculamos los horarios libres.')); return null; }
        const result = freeSlots(selectedDate, employeeId, minutes);
        if (result.reason) { slotsBox.append(el('p', 'ap-slots-empty', result.reason + ' Probá con otro día.')); return result; }
        const free = result.slots.filter((s) => s.free);
        if (!free.length) { slotsBox.append(el('p', 'ap-slots-empty', `No quedan horarios libres de ${duration(minutes)} ese día. Probá con otro día u otra profesional.`)); return result; }
        const parts = [['Por la mañana', (t) => t < '13:00'], ['Por la tarde', (t) => t >= '13:00']];
        parts.forEach(([title, test]) => {
            const items = free.filter((s) => test(s.time));
            if (!items.length) return;
            const group = el('div', 'ap-slot-group');
            group.append(el('span', 'ap-slot-group-title', title));
            const grid = el('div', 'ap-slot-grid');
            items.forEach((s) => {
                const b = el('button', 'ap-slot' + (s.time === selectedTime ? ' is-current' : ''), s.time);
                b.type = 'button';
                b.setAttribute('aria-pressed', String(s.time === selectedTime));
                b.addEventListener('click', () => { selectedTime = s.time; touchedTime = true; update(); });
                grid.append(b);
            });
            group.append(grid);
            slotsBox.append(group);
        });
        return result;
    }

    /* ---------- Resumen ---------- */
    const sum = (key) => form.querySelector(`[data-sum="${key}"]`);
    const totalBox = $('[data-sum-total]');
    const warning = $('[data-sum-warning]');

    function update() {
        const chosen = serviceBoxes.filter((b) => b.checked);
        const minutes = chosen.reduce((n, b) => n + Number(b.dataset.minutes || 0), 0);
        const price = chosen.reduce((n, b) => n + Number(b.dataset.price || 0), 0);

        $$('.ap-person', people).forEach((card) => {
            const on = card.dataset.value === employeeSelect.value;
            card.classList.toggle('is-current', on);
            card.setAttribute('aria-checked', String(on));
        });

        const result = renderSlots(minutes);
        const isFree = !!(result && result.slots && result.slots.some((s) => s.free && s.time === selectedTime));
        if (selectedTime) startsAt.value = `${selectedDate}T${selectedTime}`;

        const client = clientSelect.selectedOptions[0];
        sum('client').textContent = client && client.value ? client.textContent : '—';
        sum('services').textContent = chosen.length ? chosen.map((b) => b.dataset.name).join(' + ') : '—';
        const emp = employeeSelect.selectedOptions[0];
        sum('employee').textContent = emp && emp.value ? emp.textContent : '—';
        const d = parseDate(selectedDate);
        const dayText = `${weekdays[d.getDay()][0].toUpperCase() + weekdays[d.getDay()].slice(1)} ${d.getDate()} de ${months[d.getMonth()]}`;
        sum('when').textContent = selectedTime ? `${dayText}, ${selectedTime}${minutes ? ' a ' + toHHMM(toMin(selectedTime) + minutes) : ''}` : dayText;
        totalBox.hidden = !chosen.length;
        sum('duration').textContent = duration(minutes);
        sum('price').textContent = money(price);

        // Aviso si el horario elegido no está entre los libres (por ejemplo, el que venía precargado).
        let message = '';
        // Al editar, el horario ya guardado no se marca como problema mientras no se cambie día u hora.
        const keepsSaved = form.hasAttribute('data-editing') && selectedDate === initialDate && selectedTime === (initialTime || '').slice(0, 5);
        if (result && employeeSelect.value && minutes && selectedTime && !isFree && !keepsSaved) {
            message = result.reason ? result.reason : `${selectedTime} no está libre para ${duration(minutes)}. Elegí uno de los horarios disponibles.`;
        } else if (!selectedTime && employeeSelect.value && minutes) {
            message = 'Elegí un horario.';
        }
        warning.hidden = !message || (!touchedTime && !result);
        warning.textContent = message;
    }

    // Antes de guardar, avisa en pantalla qué falta en vez de mandar un formulario incompleto.
    form.addEventListener('submit', (event) => {
        if (event.submitter && event.submitter.value === 'new-client') return;
        const missing = [];
        if (!clientSelect.value) missing.push(['cliente', clientSearch]);
        if (!serviceBoxes.some((b) => b.checked)) missing.push(['al menos un servicio', serviceSearch]);
        if (!employeeSelect.value) missing.push(['la profesional', people]);
        if (!selectedTime) missing.push(['el horario', when]);
        if (!missing.length) return;
        event.preventDefault();
        warning.hidden = false;
        warning.textContent = 'Falta elegir ' + missing.map((m) => m[0]).join(', ').replace(/, ([^,]*)$/, ' y $1') + '.';
        missing[0][1].scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (missing[0][1].focus) missing[0][1].focus({ preventScroll: true });
    }, true);

    renderDays();
    update();
})();
