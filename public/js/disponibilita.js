document.querySelectorAll('[data-weekly-calendar]').forEach(calendar => {
    const firstSlot = Number(calendar.dataset.firstSlot);
    const lastSlot = Number(calendar.dataset.lastSlot);
    const editable = calendar.dataset.editable === 'true';
    const days = ['Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato', 'Domenica'];
    const table = calendar.querySelector('table');
    const body = calendar.querySelector('[data-weekly-body]');
    const scroll = calendar.querySelector('.weekly-scroll');
    const form = calendar.closest('[data-weekly-form]');
    const status = form?.querySelector('[data-weekly-status]');
    const save = form?.querySelector('[data-weekly-save]');
    const reset = form?.querySelector('[data-weekly-reset]');
    let minutes = Array.from({ length: 7 }, () => Array(1440).fill(false));
    let intervals;
    try {
        intervals = JSON.parse(calendar.querySelector('[data-weekly-data]').textContent);
    } catch (error) {
        return;
    }
    const toMinutes = time => Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
    const timeLabel = minute => `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
    const copy = value => value.map(day => day.slice());
    intervals.forEach(interval => {
        const day = Number(interval.giorno_settimana) - 1;
        if (day >= 0 && day < 7) {
            minutes[day].fill(true, toMinutes(interval.ora_inizio), toMinutes(interval.ora_fine));
        }
    });
    let dirty = false;
    let userChanges = false;
    let submitting = false;
    let drag = null;
    let pointerType = '';
    const cells = [];

    function serialize() {
        const result = [];
        minutes.forEach((day, index) => {
            let start = null;
            for (let minute = 0; minute <= 1440; minute++) {
                if (day[minute] && start === null) start = minute;
                if (!day[minute] && start !== null) {
                    result.push({ giorno_settimana: index + 1, ora_inizio: timeLabel(start), ora_fine: timeLabel(minute) });
                    start = null;
                }
            }
        });
        return JSON.stringify(result);
    }
    const savedValue = serialize();
    // Una cella è disponibile solo quando copre tutta la mezz'ora.
    minutes = minutes.map(day => day.map((value, minute) => {
        const start = Math.floor(minute / 30) * 30;
        return start >= firstSlot * 30 && start + 30 <= lastSlot * 30 && day.slice(start, start + 30).every(Boolean);
    }));
    const initial = copy(minutes);
    const initialValue = serialize();

    function render() {
        cells.forEach(cell => {
            const day = Number(cell.dataset.day);
            const start = Number(cell.dataset.slot) * 30;
            const end = start + 30;
            const selected = minutes[day].slice(start, end).filter(Boolean).length;
            const full = selected === end - start;
            cell.classList.toggle('is-selected', full);
            cell.setAttribute('aria-label', `${days[day]}, ${timeLabel(start)}–${timeLabel(end)}: ${full ? 'disponibile' : 'non disponibile'}`);
            if (editable) cell.setAttribute('aria-pressed', String(full));
        });
        const total = minutes.reduce((sum, day) => sum + day.filter(Boolean).length, 0);
        calendar.querySelector('[data-weekly-summary]').textContent = `Disponibilità totale: ${Math.floor(total / 60)} h ${total % 60 ? `${total % 60} min` : ''} a settimana.`;
        dirty = serialize() !== savedValue;
        userChanges = serialize() !== initialValue;
        if (status) status.textContent = dirty
            ? (userChanges ? 'Modifiche da salvare.' : 'Gli orari precedenti sono stati allineati a fasce intere di 30 minuti. Salva per confermare.')
            : 'Nessuna modifica da salvare.';
        if (save) save.disabled = !dirty;
        if (reset) reset.disabled = !userChanges;
    }

    for (let slot = firstSlot; slot < lastSlot; slot++) {
        const row = body.insertRow();
        const label = document.createElement('th');
        label.scope = 'row';
        label.textContent = timeLabel(slot * 30);
        row.append(label);
        for (let day = 0; day < 7; day++) {
            const cell = document.createElement(editable ? 'button' : 'span');
            cell.className = 'weekly-cell';
            cell.dataset.day = day;
            cell.dataset.slot = slot;
            if (editable) {
                cell.type = 'button';
                cell.tabIndex = slot === 16 && day === 0 ? 0 : -1;
            } else {
                cell.setAttribute('role', 'img');
            }
            row.insertCell().append(cell);
            cells.push(cell);
        }
    }
    render();
    calendar.hidden = false;
    const editor = calendar.closest('[data-weekly-editor]');
    if (editor) editor.hidden = false;
    requestAnimationFrame(() => {
        const first = intervals.length ? Math.min(...intervals.map(interval => toMinutes(interval.ora_inizio))) : 480;
        scroll.scrollTop = Math.max(0, Math.floor(first / 30) - firstSlot - 1) * body.rows[0].getBoundingClientRect().height;
    });
    if (!editable) return;

    function focusCell(cell) {
        cells.forEach(item => item.tabIndex = item === cell ? 0 : -1);
        cell.focus({ preventScroll: true });
    }

    function paint(cell) {
        minutes = copy(drag.before);
        const firstDay = Math.min(drag.day, Number(cell.dataset.day));
        const lastDay = Math.max(drag.day, Number(cell.dataset.day));
        const start = Math.min(drag.slot, Number(cell.dataset.slot)) * 30;
        const end = (Math.max(drag.slot, Number(cell.dataset.slot)) + 1) * 30;
        for (let day = firstDay; day <= lastDay; day++) minutes[day].fill(drag.value, start, end);
        render();
    }

    table.addEventListener('pointerdown', event => {
        pointerType = event.pointerType;
        const cell = event.target.closest('button.weekly-cell');
        // Il touch mantiene lo scorrimento: un tocco seleziona la singola fascia.
        if (!cell || event.button !== 0 || event.pointerType === 'touch') return;
        event.preventDefault();
        focusCell(cell);
        drag = { day: Number(cell.dataset.day), slot: Number(cell.dataset.slot), value: !cell.classList.contains('is-selected'), before: copy(minutes) };
        table.setPointerCapture(event.pointerId);
        paint(cell);
    });
    table.addEventListener('pointermove', event => {
        if (!drag) return;
        const cell = document.elementFromPoint(event.clientX, event.clientY)?.closest('button.weekly-cell');
        if (cell && table.contains(cell)) paint(cell);
    });
    table.addEventListener('pointerup', () => drag = null);
    table.addEventListener('pointercancel', () => {
        if (drag) minutes = drag.before;
        drag = null;
        render();
    });
    table.addEventListener('click', event => {
        const cell = event.target.closest('button.weekly-cell');
        if (!cell || (event.detail > 0 && pointerType !== 'touch')) return;
        focusCell(cell);
        const day = Number(cell.dataset.day);
        const start = Number(cell.dataset.slot) * 30;
        minutes[day].fill(!cell.classList.contains('is-selected'), start, start + 30);
        render();
    });
    table.addEventListener('keydown', event => {
        const cell = event.target.closest('button.weekly-cell');
        if (!cell) return;
        let day = Number(cell.dataset.day);
        let slot = Number(cell.dataset.slot);
        if (event.key === 'ArrowLeft') day = Math.max(0, day - 1);
        else if (event.key === 'ArrowRight') day = Math.min(6, day + 1);
        else if (event.key === 'ArrowUp') slot = Math.max(firstSlot, slot - 1);
        else if (event.key === 'ArrowDown') slot = Math.min(lastSlot - 1, slot + 1);
        else return;
        event.preventDefault();
        const next = cells[(slot - firstSlot) * 7 + day];
        focusCell(next);
        next.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    });
    reset.addEventListener('click', () => {
        minutes = copy(initial);
        render();
    });
    form.addEventListener('submit', () => {
        form.querySelector('[data-weekly-payload]').value = serialize();
        submitting = true;
    });
    window.addEventListener('beforeunload', event => {
        if (userChanges && !submitting) event.preventDefault();
    });
});
