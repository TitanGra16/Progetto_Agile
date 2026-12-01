const sceltaPiano = document.getElementById('tipo_abbonamento_id');
const sceltaIscritto = document.getElementById('iscritto');
const elencoIscritti = document.getElementById('elenco-iscritti');
const suggerimenti = Array.from(elencoIscritti.querySelectorAll('[role="option"]'));
let suggerimentoAttivo = -1;

function aggiornaIscritto() {
    const selezionato = suggerimenti.find(opzione => opzione.dataset.valore === sceltaIscritto.value);
    document.getElementById('utente_id').value = selezionato ? selezionato.dataset.id : '';
    sceltaIscritto.setCustomValidity(selezionato ? '' : 'Seleziona un iscritto dall’elenco suggerito.');
}

function chiudiSuggerimenti() {
    elencoIscritti.hidden = true;
    sceltaIscritto.setAttribute('aria-expanded', 'false');
    sceltaIscritto.removeAttribute('aria-activedescendant');
    suggerimentoAttivo = -1;
}

function mostraSuggerimenti() {
    const termine = sceltaIscritto.value.trim().toLocaleLowerCase('it');
    suggerimenti.forEach(opzione => {
        opzione.hidden = !opzione.dataset.valore.toLocaleLowerCase('it').includes(termine);
        opzione.setAttribute('aria-selected', 'false');
    });
    document.getElementById('nessun-iscritto').hidden = suggerimenti.some(opzione => !opzione.hidden);
    elencoIscritti.hidden = false;
    sceltaIscritto.setAttribute('aria-expanded', 'true');
    sceltaIscritto.removeAttribute('aria-activedescendant');
    suggerimentoAttivo = -1;
}

function selezionaIscritto(opzione) {
    sceltaIscritto.value = opzione.dataset.valore;
    aggiornaIscritto();
    chiudiSuggerimenti();
}

suggerimenti.forEach(opzione => {
    opzione.addEventListener('mousedown', evento => evento.preventDefault());
    opzione.addEventListener('click', () => selezionaIscritto(opzione));
});

sceltaIscritto.addEventListener('focus', mostraSuggerimenti);
sceltaIscritto.addEventListener('blur', chiudiSuggerimenti);
sceltaIscritto.addEventListener('keydown', evento => {
    if (evento.key === 'Escape') chiudiSuggerimenti();
    if (evento.key === 'Enter' && !elencoIscritti.hidden && suggerimentoAttivo >= 0) {
        evento.preventDefault();
        selezionaIscritto(suggerimenti.filter(opzione => !opzione.hidden)[suggerimentoAttivo]);
    }
    if (evento.key !== 'ArrowDown' && evento.key !== 'ArrowUp') return;
    evento.preventDefault();
    if (elencoIscritti.hidden) mostraSuggerimenti();
    const visibili = suggerimenti.filter(opzione => !opzione.hidden);
    if (!visibili.length) return;
    if (suggerimentoAttivo < 0) {
        suggerimentoAttivo = evento.key === 'ArrowDown' ? 0 : visibili.length - 1;
    } else {
        suggerimentoAttivo = (suggerimentoAttivo + (evento.key === 'ArrowDown' ? 1 : visibili.length - 1)) % visibili.length;
    }
    visibili.forEach((opzione, indice) => opzione.setAttribute('aria-selected', String(indice === suggerimentoAttivo)));
    sceltaIscritto.setAttribute('aria-activedescendant', visibili[suggerimentoAttivo].id);
    visibili[suggerimentoAttivo].scrollIntoView({ block: 'nearest' });
});

function aggiornaRiepilogo() {
    const piano = sceltaPiano.selectedOptions[0];
    if (!piano) return;

    document.getElementById('prezzo-piano').textContent = piano.dataset.prezzo;
    document.getElementById('condizioni-piano').textContent = piano.dataset.condizioni;
    document.getElementById('servizi-piano').textContent = piano.dataset.servizi;
}

sceltaPiano.addEventListener('change', aggiornaRiepilogo);
sceltaIscritto.addEventListener('input', () => {
    aggiornaIscritto();
    mostraSuggerimenti();
});
window.addEventListener('pageshow', aggiornaIscritto);
window.addEventListener('pageshow', aggiornaRiepilogo);
