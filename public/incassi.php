<?php

declare(strict_types=1);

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

function escapeIncassi(mixed $valore): string
{
    return htmlspecialchars(is_scalar($valore) ? (string) $valore : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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

    <main class="page-shell">
        <header class="dashboard-heading">
            <h1>Report <span>incassi</span></h1>
        </header>

        <div class="panel-stack">
            <section class="panel content-panel" aria-labelledby="titolo-filtri">
                <h2 id="titolo-filtri">Seleziona il periodo</h2>
                <form class="access-form two-column-form" method="get" action="incassi.php">
                    <div class="access-field">
                        <label for="data_inizio">Dal</label>
                        <input id="data_inizio" name="data_inizio" type="date"
                               value="<?= escapeIncassi($dataInizio) ?>" required>
                        <?php if (isset($errori['data_inizio'])): ?>
                            <small><?= escapeIncassi($errori['data_inizio']) ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="access-field">
                        <label for="data_fine">Al</label>
                        <input id="data_fine" name="data_fine" type="date"
                               value="<?= escapeIncassi($dataFine) ?>" required>
                        <?php if (isset($errori['data_fine'])): ?>
                            <small><?= escapeIncassi($errori['data_fine']) ?></small>
                        <?php endif; ?>
                    </div>
                    <div class="access-field form-wide">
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
                    <div class="form-wide">
                        <button class="button primary" type="submit" name="calcola" value="1">Calcola incassi</button>
                    </div>
                </form>
            </section>

            <?php if ($risultato !== null): ?>
                <?php if ($risultato['esito'] === 'errore'): ?>
                    <div class="access-message access-error form-errors" role="alert">
                        <p><?= escapeIncassi($risultato['messaggio']) ?></p>
                        <?php if (isset($errori['generale'])): ?>
                            <ul><li><?= escapeIncassi($errori['generale']) ?></li></ul>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <section class="panel content-panel" aria-labelledby="titolo-risultato">
                        <h2 id="titolo-risultato">Risultato</h2>
                        <p>
                            Incassi dal <?= escapeIncassi($risultato['data_inizio']) ?>
                            al <?= escapeIncassi($risultato['data_fine']) ?>:
                            <strong><?= escapeIncassi($risultato['totale']) ?> €</strong>
                        </p>
                        <?php if ($risultato['dettaglio'] === []): ?>
                            <p role="status">Nessun incasso con ricevuta nel periodo selezionato.</p>
                        <?php else: ?>
                            <div class="table-scroll" role="region" aria-label="Incassi per tipo di abbonamento" tabindex="0">
                                <table class="data-table">
                                    <caption class="visually-hidden">Incassi raggruppati per tipo di abbonamento</caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">Tipo di abbonamento</th>
                                            <th scope="col">Totale incassato</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($risultato['dettaglio'] as $riga): ?>
                                            <tr>
                                                <th scope="row"><?= escapeIncassi($riga['nome']) ?></th>
                                                <td><?= escapeIncassi($riga['totale']) ?> €</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
