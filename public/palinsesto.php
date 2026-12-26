<?php

declare(strict_types=1);

/**
 * Pagina riservata agli iscritti per consultare il palinsesto settimanale delle lezioni.
 */

use Ladythelemons\Fitslot\Repository\LezioniRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\LezioniService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';

$sessione = new SessioneService();
if ($sessione->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

try {
    $autorizzazione = new AutorizzazioneService(sessione: $sessione);
    $accessoConsentito = $autorizzazione->haAccessoA(['ISCRITTO']);
} catch (Throwable) {
    http_response_code(503);
    exit('Il palinsesto non è disponibile. Riprova più tardi.');
}

if (!$accessoConsentito) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

header('Cache-Control: no-store');

$fusoOrario = new DateTimeZone('Europe/Rome');
$riferimentoSettimana = null;
if (array_key_exists('settimana', $_GET)) {
    $valoreSettimana = $_GET['settimana'];
    if (!is_string($valoreSettimana)) {
        http_response_code(400);
        exit('La settimana richiesta non è valida.');
    }

    $riferimentoSettimana = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $valoreSettimana,
        $fusoOrario
    );
    if (
        $riferimentoSettimana === false
        || $riferimentoSettimana->format('Y-m-d') !== $valoreSettimana
    ) {
        http_response_code(400);
        exit('La settimana richiesta non è valida.');
    }
}

$palinsesto = null;
$errorePalinsesto = false;
try {
    $servizioLezioni = new LezioniService(new LezioniRepository());
    $palinsesto = $servizioLezioni->consultaSettimana($riferimentoSettimana);
} catch (InvalidArgumentException) {
    http_response_code(400);
    exit('Puoi consultare le settimane dalla corrente all’ottava.');
} catch (Throwable $errore) {
    error_log('Palinsesto settimanale: ' . $errore->getMessage());
    $errorePalinsesto = true;
}

$giorniSettimana = [
    1 => 'Lunedì',
    2 => 'Martedì',
    3 => 'Mercoledì',
    4 => 'Giovedì',
    5 => 'Venerdì',
    6 => 'Sabato',
    7 => 'Domenica',
];

$lezioniPerCorso = [];
if ($palinsesto !== null) {
    foreach ($palinsesto['lezioni'] as $lezione) {
        $idCorso = (int) $lezione['corso_id'];
        $dataLezione = new DateTimeImmutable(
            $lezione['data_lezione'],
            $fusoOrario
        );
        $giorno = (int) $dataLezione->format('N');
        $oraInizio = substr($lezione['ora_inizio'], 0, 5);
        $oraFine = substr($lezione['ora_fine'], 0, 5);
        $minutiInizio = (int) substr($oraInizio, 0, 2) * 60
            + (int) substr($oraInizio, 3, 2);
        $minutiFine = (int) substr($oraFine, 0, 2) * 60
            + (int) substr($oraFine, 3, 2);
        $durataMinuti = $minutiFine - $minutiInizio;
        $ore = intdiv($durataMinuti, 60);
        $minutiResidui = $durataMinuti % 60;
        $durata = $ore > 0 ? $ore . ' h' : '';
        if ($minutiResidui > 0) {
            $durata .= ($durata === '' ? '' : ' ') . $minutiResidui . ' min';
        }

        $lezioniPerCorso[$idCorso]['nome'] = $lezione['corso_nome'];
        $coloreCasuale = hexdec(substr(hash('sha256', (string) $idCorso), 0, 8)) % 6 + 1;
        $lezioniPerCorso[$idCorso]['colore'] = $coloreCasuale;
        $lezioniPerCorso[$idCorso]['giorni'][$giorno][] = [
            'ora_inizio' => $oraInizio,
            'ora_fine' => $oraFine,
            'durata' => $durata,
            'sala' => $lezione['sala_nome'],
        ];
    }

    uasort(
        $lezioniPerCorso,
        static fn (array $a, array $b): int => strcasecmp($a['nome'], $b['nome'])
    );
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Palinsesto settimanale - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="vista-iscritto.php">Area iscritto</a>
            <form class="logout-form" method="post" action="logout.php">
                <button type="submit">Esci</button>
            </form>
        </nav>
    </header>

    <main class="page-shell palinsesto-page-shell">
        <header class="dashboard-heading">
            <h1>Palinsesto settimanale</h1>
        </header>

        <section class="panel wide-panel content-panel" aria-labelledby="titolo-palinsesto">
            <div class="palinsesto-navigation">
                <?php if ($palinsesto !== null): ?>
                    <?php
                    $inizioSettimana = $palinsesto['inizio'];
                    $fineSettimana = $palinsesto['fine'];
                    $settimanaPrecedente = $inizioSettimana->modify('-7 days');
                    $settimanaSuccessiva = $inizioSettimana->modify('+7 days');
                    ?>
                    <?php if ($settimanaPrecedente >= $palinsesto['orizzonte_inizio']): ?>
                        <a class="button secondary"
                           href="?settimana=<?= $settimanaPrecedente->format('Y-m-d') ?>">
                            &larr; Precedente
                        </a>
                    <?php else: ?>
                        <span class="button secondary is-disabled" aria-disabled="true">
                            &larr; Precedente
                        </span>
                    <?php endif; ?>
                    <h2 id="titolo-palinsesto">
                        <?= $inizioSettimana->format('d/m/Y') ?>
                        -
                        <?= $fineSettimana->format('d/m/Y') ?>
                    </h2>
                    <?php if ($settimanaSuccessiva <= $palinsesto['ultima_settimana']): ?>
                        <a class="button secondary"
                           href="?settimana=<?= $settimanaSuccessiva->format('Y-m-d') ?>">
                            Successiva &rarr;
                        </a>
                    <?php else: ?>
                        <span class="button secondary is-disabled" aria-disabled="true">
                            Successiva &rarr;
                        </span>
                    <?php endif; ?>
                <?php else: ?>
                    <h2 id="titolo-palinsesto">Palinsesto</h2>
                <?php endif; ?>
            </div>

            <?php if ($errorePalinsesto): ?>
                <p role="alert">Il palinsesto non è disponibile. Riprova più tardi.</p>
            <?php elseif ($palinsesto !== null && $palinsesto['lezioni'] === []): ?>
                <p role="status">Non ci sono lezioni in questa settimana.</p>
            <?php elseif ($palinsesto !== null): ?>
                <div class="table-scroll" role="region" aria-labelledby="titolo-palinsesto" tabindex="0">
                    <table class="data-table palinsesto-calendar">
                        <thead>
                            <tr>
                                <th scope="col">Corso</th>
                                <?php for ($numeroGiorno = 1; $numeroGiorno <= 7; $numeroGiorno++): ?>
                                    <?php
                                    $giorniDopoInizio = $numeroGiorno - 1;
                                    $dataGiorno = $inizioSettimana->modify(
                                        '+' . $giorniDopoInizio . ' days'
                                    );
                                    ?>
                                    <th scope="col">
                                        <?= $giorniSettimana[$numeroGiorno] ?>
                                        <small>
                                            <time datetime="<?= $dataGiorno->format('Y-m-d') ?>">
                                                <?= $dataGiorno->format('d/m') ?>
                                            </time>
                                        </small>
                                    </th>
                                <?php endfor; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lezioniPerCorso as $corso): ?>
                                <tr>
                                    <th scope="row"><?= htmlspecialchars($corso['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></th>
                                    <?php for ($numeroGiorno = 1; $numeroGiorno <= 7; $numeroGiorno++): ?>
                                        <td>
                                            <?php foreach ($corso['giorni'][$numeroGiorno] ?? [] as $lezione): ?>
                                                <div class="palinsesto-session palinsesto-session-color-<?= (int) $corso['colore'] ?>">
                                                    <time datetime="<?= htmlspecialchars($lezione['ora_inizio'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($lezione['ora_inizio'], ENT_QUOTES, 'UTF-8') ?>
                                                    </time>
                                                    -
                                                    <time datetime="<?= htmlspecialchars($lezione['ora_fine'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($lezione['ora_fine'], ENT_QUOTES, 'UTF-8') ?>
                                                    </time>
                                                    <small>
                                                        <?= htmlspecialchars($lezione['durata'], ENT_QUOTES, 'UTF-8') ?>
                                                        ·
                                                        <?= htmlspecialchars($lezione['sala'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                                    </small>
                                                </div>
                                            <?php endforeach; ?>
                                        </td>
                                    <?php endfor; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
