<?php

declare(strict_types=1);

/**
 * Pagina riservata al gestore per visualizzare il report sull'andamento degli abbonamenti nel periodo.
 */

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AndamentoAbbonamentiService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';
header('Cache-Control: no-store');

if ((new SessioneService())->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}
if (!(new AutorizzazioneService())->haRuolo('GESTORE')) {
    http_response_code(403);
    exit('Accesso riservato al gestore.');
}

/**
 * Esegue l'escape HTML di una stringa per la stampa sicura nel report.
 *
 * @param string $valore Testo da codificare.
 * @return string
 */
function escapeAndamento(string $valore): string
{
    return htmlspecialchars($valore, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$oggi = new DateTimeImmutable('today', new DateTimeZone('Europe/Rome'));
$inviato = isset($_GET['calcola']);
$inizio = $_GET['data_inizio'] ?? ($inviato ? '' : $oggi->format('Y-m-01'));
$fine = $_GET['data_fine'] ?? ($inviato ? '' : $oggi->format('Y-m-t'));
$inizio = is_string($inizio) ? $inizio : '';
$fine = is_string($fine) ? $fine : '';
$risultato = null;
$errori = [];

if ($inviato) {
    try {
        $servizio = new AndamentoAbbonamentiService(new AbbonamentoRepository());
        $risultato = $servizio->calcola($inizio, $fine);
        $errori = $risultato['errori'];
    } catch (Throwable $errore) {
        error_log('UE-66: ' . $errore->getMessage());
        http_response_code(503);
        $errori['generale'] = 'Il report non è disponibile. Riprova più tardi.';
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Andamento abbonamenti - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
    <link rel="stylesheet" href="css/andamento-abbonamenti.css">
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="vista-gestore.php">Area gestore</a>
            <form class="logout-form" method="post" action="logout.php"><button type="submit">Esci</button></form>
        </nav>
    </header>
    <main class="page-shell">
        <header class="dashboard-heading">
            <h1>Andamento <span>abbonamenti</span></h1>
        </header>
        <div class="panel-stack">
            <section class="panel wide-panel content-panel" aria-labelledby="titolo-periodo">
                <h2 id="titolo-periodo">Seleziona il periodo</h2>
                <p class="panel-description">Consulta nuovi acquisti, rinnovi e scadenze degli abbonamenti.</p>
                <?php if ($errori !== []): ?>
                    <div class="access-message access-error form-errors" role="alert">
                        <ul><?php foreach ($errori as $errore): ?><li><?= escapeAndamento($errore) ?></li><?php endforeach; ?></ul>
                    </div>
                <?php endif; ?>
                <form class="access-form subscription-period" method="get" action="andamento-abbonamenti.php">
                    <div class="access-field">
                        <label for="data-inizio">Dal</label>
                        <input id="data-inizio" name="data_inizio" type="date" value="<?= escapeAndamento($inizio) ?>"
                               aria-invalid="<?= isset($errori['data_inizio']) ? 'true' : 'false' ?>" required>
                    </div>
                    <div class="access-field">
                        <label for="data-fine">Al</label>
                        <input id="data-fine" name="data_fine" type="date" value="<?= escapeAndamento($fine) ?>"
                               aria-invalid="<?= isset($errori['data_fine']) ? 'true' : 'false' ?>" required>
                    </div>
                    <button class="button primary access-action" type="submit" name="calcola" value="1">Mostra report</button>
                </form>
            </section>

            <?php if (($risultato['esito'] ?? null) === 'ok'): ?>
                <section aria-labelledby="titolo-risultati" aria-live="polite">
                    <h2 id="titolo-risultati">Risultati del periodo</h2>
                    <p class="panel-description">
                        Dal <?= (new DateTimeImmutable($risultato['data_inizio']))->format('d/m/Y') ?>
                        al <?= (new DateTimeImmutable($risultato['data_fine']))->format('d/m/Y') ?>, estremi inclusi.
                    </p>
                    <dl class="subscription-stats">
                        <div class="panel">
                            <dt>Nuovi abbonamenti</dt>
                            <dd>
                                <span class="subscription-count"><?= (int) $risultato['conteggi']['nuovi'] ?></span>
                                <p>Primo acquisto dell’iscritto.</p>
                            </dd>
                        </div>
                        <div class="panel">
                            <dt>Rinnovi</dt>
                            <dd>
                                <span class="subscription-count"><?= (int) $risultato['conteggi']['rinnovi'] ?></span>
                                <p>Acquisti successivi, anche cambiando piano.</p>
                            </dd>
                        </div>
                        <div class="panel">
                            <dt>Scadenze</dt>
                            <dd>
                                <span class="subscription-count"><?= (int) $risultato['conteggi']['scadenze'] ?></span>
                                <p>Abbonamenti a tempo con fine validità nel periodo.</p>
                            </dd>
                        </div>
                    </dl>
                    <p class="subscription-note">Nuovi abbonamenti e rinnovi sono conteggiati alla data del pagamento. Le scadenze seguono la fine validità; i pacchetti a ingressi non hanno scadenza temporale.</p>
                    <?php if (array_sum($risultato['conteggi']) === 0): ?>
                        <p role="status">Nessun acquisto o scadenza nel periodo selezionato.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
