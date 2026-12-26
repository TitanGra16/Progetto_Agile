<?php

declare(strict_types=1);

/**
 * Pagina per l'acquisto di un abbonamento da parte della reception o del gestore.
 */

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Controller\AcquistoAbbonamentoController;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\PagamentoService;
use Ladythelemons\Fitslot\Service\RicercaIscrittoService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\TipoAbbonamentoService;

require_once dirname(__DIR__) . '/bootstrap.php';

(new SessioneService())->avvia();
header('Cache-Control: no-store');
$metodo = $_SERVER['REQUEST_METHOD'];
$input = $metodo === 'POST' ? $_POST : $_GET;
$pagina = (new AcquistoAbbonamentoController())->gestisciRichiesta($metodo, $input, $_SESSION);
http_response_code($pagina['codice_http']);
if ($pagina['redirect'] !== null) {
    header('Location: ' . $pagina['redirect'], true, $pagina['codice_http']);
    exit;
}
if (in_array($pagina['codice_http'], [403, 405], true)) {
    exit($pagina['messaggio']);
}

/**
 * Esegue l'escape HTML di un valore per la stampa sicura nel template.
 *
 * @param mixed $valore Valore da formattare.
 * @return string
 */
function escapeAcquisto(mixed $valore): string
{
    return htmlspecialchars(is_scalar($valore) ? (string) $valore : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$utenteId = filter_var($input['utente_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$tipoId = filter_var($input['tipo_abbonamento_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$iscrittoTesto = is_string($input['iscritto'] ?? null) ? $input['iscritto'] : '';
$metodoPagamento = is_string($input['metodo_pagamento'] ?? null) ? strtoupper(trim($input['metodo_pagamento'])) : 'CONTANTI';
$iscritti = [];
$catalogo = [];
$erroreCaricamento = $pagina['codice_http'] === 503;
$messaggioCaricamento = '';

try {
    if (!$erroreCaricamento) {
        $connessione = Database::connetti();
        $catalogo = array_values(array_filter(
            (new TipoAbbonamentoService(new TipoAbbonamentoRepository($connessione)))->elenca(),
            fn(array $piano): bool => (bool) $piano['attivo']
        ));
        $ricerca = (new RicercaIscrittoService(
            new UtenteRepository($connessione), new AccountRepository($connessione)
        ))->cerca('', true);
        $iscritti = $ricerca['risultati'];
        $connessione->close();
    }
} catch (Throwable) {
    $erroreCaricamento = true;
    $messaggioCaricamento = 'Non è possibile caricare iscritti e abbonamenti. Riprova più tardi.';
    if ($pagina['esito'] !== 'ok') {
        http_response_code(503);
    }
}

foreach ($catalogo as &$piano) {
    $piano['prezzo_visualizzato'] = number_format((float) $piano['prezzo'], 2, ',', '.') . ' €';
    $piano['condizioni'] = $piano['categoria'] === 'TEMPO'
        ? $piano['durata_mesi'] . ($piano['durata_mesi'] === 1 ? ' mese' : ' mesi') . ', ingressi illimitati'
        : $piano['ingressi_totali'] . ($piano['ingressi_totali'] === 1 ? ' ingresso' : ' ingressi') . ', senza scadenza';
    $piano['servizi_visualizzati'] = implode(', ', array_map(
        fn(string $servizio): string => TipoAbbonamentoService::SERVIZI[$servizio] ?? $servizio,
        $piano['servizi_inclusi']
    ));
}
unset($piano);
$selezionato = $catalogo[0] ?? null;
foreach ($catalogo as $piano) {
    if ($piano['id'] === $tipoId) {
        $selezionato = $piano;
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acquisto abbonamento - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
    <link rel="stylesheet" href="css/acquisto-abbonamento.css">
    <script src="js/acquisto-abbonamento.js" defer></script>
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="vista-reception.php">Area reception</a>
            <form class="logout-form" action="logout.php" method="post">
                <button type="submit">Esci</button>
            </form>
        </nav>
    </header>

    <main class="page-shell">
        <header class="dashboard-heading">
            <h1>Acquisto <span>abbonamento</span></h1>
        </header>

            <section class="panel wide-panel content-panel" aria-label="Dati dell’acquisto">
                <?php if ($pagina['esito'] === 'ok'): ?>
                    <p class="access-message form-success" role="status">
                        <?= escapeAcquisto($pagina['messaggio']) ?> Pagamento registrato.
                        <?php if (isset($pagina['ricevuta_id'])): ?>
                            <a class="table-action" href="ricevuta.php?id=<?= (int) $pagina['ricevuta_id'] ?>">Visualizza ricevuta</a>
                        <?php endif; ?>
                    </p>
                <?php elseif ($pagina['messaggio'] !== ''): ?>
                    <div class="access-message access-error" role="alert">
                        <p><?= escapeAcquisto($pagina['messaggio']) ?></p>
                        <?php if ($pagina['errori'] !== []): ?>
                            <ul>
                                <?php foreach ($pagina['errori'] as $errore): ?>
                                    <li><?= escapeAcquisto($errore) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php if ($messaggioCaricamento !== ''): ?>
                    <p class="access-message access-error" role="alert"><?= escapeAcquisto($messaggioCaricamento) ?></p>
                <?php endif; ?>
                <?php if ($catalogo === [] && !$erroreCaricamento): ?>
                    <p class="access-message" role="status">Non ci sono abbonamenti disponibili nel catalogo.</p>
                <?php endif; ?>
                <?php if ($iscritti === [] && !$erroreCaricamento): ?>
                    <p class="access-message" role="status">Non ci sono utenti con ruolo ISCRITTO disponibili.</p>
                <?php endif; ?>
                <form id="modulo-acquisto" class="access-form two-column-form" method="post" action="acquisto-abbonamento.php">
                    <input type="hidden" name="chiave_acquisto" value="<?= escapeAcquisto($pagina['chiave_acquisto']) ?>">
                    <input type="hidden" id="utente_id" name="utente_id" value="<?= escapeAcquisto($utenteId) ?>">
                    <div class="access-field scelta-iscritto">
                        <label for="iscritto">Iscritto</label>
                        <input id="iscritto" name="iscritto" autocomplete="off" role="combobox"
                               aria-autocomplete="list" aria-controls="elenco-iscritti" aria-expanded="false"
                               value="<?= escapeAcquisto($iscrittoTesto) ?>" placeholder="Scrivi il nome e scegli dall’elenco" required>
                        <div id="elenco-iscritti" class="suggerimenti-iscritti" role="listbox" aria-label="Iscritti trovati" hidden>
                            <?php foreach ($iscritti as $utente): ?>
                                <button type="button" class="suggerimento-iscritto" role="option" tabindex="-1"
                                        id="iscritto-<?= (int) $utente->getId() ?>" aria-selected="false"
                                        data-valore="<?= escapeAcquisto($utente->getNome() . ' ' . $utente->getCognome() . ' — codice ' . $utente->getId()) ?>"
                                        data-id="<?= (int) $utente->getId() ?>">
                                    <span class="iniziale-iscritto" aria-hidden="true"><?= escapeAcquisto(mb_substr($utente->getNome(), 0, 1)) ?></span>
                                    <span><strong><?= escapeAcquisto($utente->getNome() . ' ' . $utente->getCognome()) ?></strong><small>Codice iscritto <?= (int) $utente->getId() ?></small></span>
                                </button>
                            <?php endforeach; ?>
                            <p id="nessun-iscritto" class="nessun-iscritto" role="status" hidden>Nessun iscritto trovato.</p>
                        </div>
                    </div>
                    <div class="access-field">
                        <label for="tipo_abbonamento_id">Tipo di abbonamento</label>
                        <select id="tipo_abbonamento_id" name="tipo_abbonamento_id" required>
                            <?php foreach ($catalogo as $piano): ?>
                                <option value="<?= $piano['id'] ?>" <?= $piano['id'] === $selezionato['id'] ? 'selected' : '' ?>
                                        data-prezzo="<?= escapeAcquisto($piano['prezzo_visualizzato']) ?>"
                                        data-condizioni="<?= escapeAcquisto($piano['condizioni']) ?>"
                                        data-servizi="<?= escapeAcquisto($piano['servizi_visualizzati']) ?>">
                                    <?= escapeAcquisto($piano['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-wide" aria-live="polite" aria-atomic="true">
                        <h3>Riepilogo del piano</h3>
                        <dl class="record-details">
                            <div><dt>Prezzo da pagare</dt><dd id="prezzo-piano"><?= escapeAcquisto($selezionato['prezzo_visualizzato'] ?? '—') ?></dd></div>
                            <div><dt>Ingressi e durata</dt><dd id="condizioni-piano"><?= escapeAcquisto($selezionato['condizioni'] ?? '—') ?></dd></div>
                            <div><dt>Servizi inclusi</dt><dd id="servizi-piano"><?= escapeAcquisto($selezionato['servizi_visualizzati'] ?? '—') ?></dd></div>
                        </dl>
                    </div>
                    <div class="access-field">
                        <label for="metodo_pagamento">Metodo di pagamento</label>
                        <select id="metodo_pagamento" name="metodo_pagamento" required>
                            <?php foreach (PagamentoService::METODI as $codice => $nome): ?>
                                <option value="<?= $codice ?>" <?= $metodoPagamento === $codice ? 'selected' : '' ?>><?= $nome ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-wide form-actions">
                        <button class="button primary access-action" type="submit" <?= $erroreCaricamento || $catalogo === [] || $iscritti === [] ? 'disabled' : '' ?>>Completa acquisto</button>
                    </div>
                </form>
            </section>
    </main>
</body>
</html>
