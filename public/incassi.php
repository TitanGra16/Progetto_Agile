<?php

declare(strict_types=1);

/**
 * Pagina riservata al gestore per consultare il report degli incassi con ricevuta per periodo e piano.
 */

use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\IncassiService;

require_once dirname(__DIR__) . '/bootstrap.php';

header('Cache-Control: no-store');

if (!(new AutorizzazioneService())->haRuolo('GESTORE')) {
    http_response_code(403);
    exit('Accesso riservato al gestore.');
}

/**
 * Esegue l'escape HTML di un valore per la stampa sicura nel report incassi.
 *
 * @param mixed $valore Valore da formattare.
 * @return string
 */
function escapeIncassi(mixed $valore): string
{
    return htmlspecialchars(is_scalar($valore) ? (string) $valore : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Formatta un importo numerico in euro con separatori italiani.
 *
 * @param string $importo Importo in formato decimale.
 * @return string
 */
function formattaEuroIncassi(string $importo): string
{
    return number_format((float) $importo, 2, ',', '.');
}

$dataInizio = isset($_GET['data_inizio']) && is_string($_GET['data_inizio'])
    ? $_GET['data_inizio']
    : '';
$dataFine = isset($_GET['data_fine']) && is_string($_GET['data_fine'])
    ? $_GET['data_fine']
    : '';
$tipoRaw = isset($_GET['tipo_abbonamento_id']) && is_string($_GET['tipo_abbonamento_id'])
    ? $_GET['tipo_abbonamento_id']
    : '';
$inviato = array_key_exists('calcola', $_GET);
$tipoAbbonamentoId = null;
$errori = [];
$risultato = null;

try {
    $catalogo = (new TipoAbbonamentoRepository())->elenca();

    if ($inviato) {
        if ($tipoRaw !== '') {
            $tipoAbbonamentoId = filter_var(
                $tipoRaw,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $tipoDisponibile = false;
            foreach ($catalogo as $tipo) {
                if ($tipo['id'] === $tipoAbbonamentoId) {
                    $tipoDisponibile = true;
                    break;
                }
            }
            if ($tipoAbbonamentoId === false || !$tipoDisponibile) {
                $errori['tipo_abbonamento_id'] = 'Seleziona un tipo di abbonamento valido.';
                $tipoAbbonamentoId = null;
            }
        }

        if ($errori === []) {
            $risultato = (new IncassiService(new PagamentoRepository()))
                ->calcolaIncassi($dataInizio, $dataFine, $tipoAbbonamentoId);
            $errori = $risultato['errori'];
        }
    }
} catch (Throwable $errore) {
    error_log('UE-65 report incassi: ' . $errore->getMessage());
    http_response_code(503);
    exit('Il report degli incassi non è disponibile. Riprova più tardi.');
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report incassi - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
    <link rel="stylesheet" href="css/incassi.css">
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="vista-gestore.php">Area gestore</a>
            <form class="logout-form" action="logout.php" method="post">
                <button type="submit">Esci</button>
            </form>
        </nav>
    </header>

    <main class="page-shell income-shell">
        <header class="income-heading">
            <p class="income-eyebrow">Area gestore <span aria-hidden="true">/</span> analisi</p>
            <h1>Report <span>incassi</span></h1>
            <p>Monitora le entrate e confronta i risultati per periodo e tipo di abbonamento.</p>
        </header>

        <section class="income-filter" aria-labelledby="titolo-filtri">
            <div class="income-section-heading">
                <div>
                    <p class="income-eyebrow">Filtri report</p>
                    <h2 id="titolo-filtri">Seleziona il periodo</h2>
                </div>
                <p class="income-filter-note">Sono conteggiati i pagamenti con ricevuta.</p>
            </div>
            <form class="income-filter-form" method="get" action="incassi.php">
                <div class="income-field">
                    <label for="data_inizio">Dal</label>
                    <input id="data_inizio" name="data_inizio" type="date"
                               value="<?= escapeIncassi($dataInizio) ?>" required>
                    <?php if (isset($errori['data_inizio'])): ?>
                        <small><?= escapeIncassi($errori['data_inizio']) ?></small>
                    <?php endif; ?>
                </div>
                <div class="income-field">
                    <label for="data_fine">Al</label>
                    <input id="data_fine" name="data_fine" type="date"
                               value="<?= escapeIncassi($dataFine) ?>" required>
                    <?php if (isset($errori['data_fine'])): ?>
                        <small><?= escapeIncassi($errori['data_fine']) ?></small>
                    <?php endif; ?>
                </div>
                <div class="income-field">
                    <label for="tipo_abbonamento_id">Tipo di abbonamento</label>
                    <select id="tipo_abbonamento_id" name="tipo_abbonamento_id">
                        <option value="">Tutti i tipi</option>
                        <?php foreach ($catalogo as $tipo): ?>
                            <option value="<?= (int) $tipo['id'] ?>"
                                <?= $tipoRaw === (string) $tipo['id'] ? 'selected' : '' ?>>
                                <?= escapeIncassi($tipo['nome']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errori['tipo_abbonamento_id'])): ?>
                        <small><?= escapeIncassi($errori['tipo_abbonamento_id']) ?></small>
                    <?php endif; ?>
                </div>
                <button class="income-submit" type="submit" name="calcola" value="1">
                    Calcola report <span aria-hidden="true">&rarr;</span>
                </button>
            </form>
        </section>

        <?php if ($risultato !== null): ?>
            <?php if ($risultato['esito'] === 'errore'): ?>
                <div class="access-message access-error form-errors income-error" role="alert">
                    <p><?= escapeIncassi($risultato['messaggio']) ?></p>
                </div>
            <?php else: ?>
                <?php
                $dataInizioReport = new DateTimeImmutable($risultato['data_inizio']);
                $dataFineReport = new DateTimeImmutable($risultato['data_fine']);
                $etichettaTipo = 'Tutti i tipi';
                foreach ($catalogo as $tipo) {
                    if ($tipo['id'] === $risultato['tipo_abbonamento_id']) {
                        $etichettaTipo = $tipo['nome'];
                        break;
                    }
                }
                ?>
                <section class="income-result" aria-labelledby="titolo-risultato">
                    <div class="income-total-card">
                        <div class="income-total-heading">
                            <div>
                                <p class="income-eyebrow">Totale incassato</p>
                                <h2 id="titolo-risultato">
                                    <span class="income-currency">€</span>
                                    <?= escapeIncassi(formattaEuroIncassi($risultato['totale'])) ?>
                                </h2>
                            </div>
                            <span class="income-total-icon" aria-hidden="true">€</span>
                        </div>
                        <p class="income-total-period">
                            Dal <time datetime="<?= escapeIncassi($risultato['data_inizio']) ?>"><?= $dataInizioReport->format('d/m/Y') ?></time>
                            al <time datetime="<?= escapeIncassi($risultato['data_fine']) ?>"><?= $dataFineReport->format('d/m/Y') ?></time>
                        </p>
                    </div>

                    <div class="income-breakdown">
                        <div class="income-section-heading">
                            <div>
                                <p class="income-eyebrow">Dettaglio</p>
                                <h2>Incassi per abbonamento</h2>
                            </div>
                            <span class="income-type-filter"><?= escapeIncassi($etichettaTipo) ?></span>
                        </div>

                        <?php if ($risultato['dettaglio'] === []): ?>
                            <p class="income-empty" role="status">Nessun incasso con ricevuta nel periodo selezionato.</p>
                        <?php else: ?>
                            <div class="income-table-scroll" role="region" aria-label="Incassi per tipo di abbonamento" tabindex="0">
                                <table class="income-table">
                                    <caption class="visually-hidden">Totali degli incassi per tipo di abbonamento</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Tipo di abbonamento</th>
                                            <th scope="col">Totale periodo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($risultato['dettaglio'] as $riga): ?>
                                            <tr>
                                                <th scope="row">
                                                    <span class="income-plan-mark" aria-hidden="true"></span>
                                                    <?= escapeIncassi($riga['nome']) ?>
                                                </th>
                                                <td>€ <?= escapeIncassi(formattaEuroIncassi($riga['totale'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>
        <?php else: ?>
            <aside class="income-hint">
                <span class="income-hint-icon" aria-hidden="true">↗</span>
                <p>Imposta le date per visualizzare il totale e il dettaglio degli incassi.</p>
            </aside>
        <?php endif; ?>
    </main>
</body>
</html>
