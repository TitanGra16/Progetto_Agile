<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';

$sessione = new SessioneService();
$autorizzazione = new AutorizzazioneService(sessione: $sessione);
$idUtente = $sessione->getIdUtente();
header('Cache-Control: no-store');

if ($idUtente === null) {
    header('Location: login.php');
    exit;
}

try {
    $accessoConsentito = $autorizzazione->haAccessoA(['ISCRITTO']);
} catch (Throwable) {
    http_response_code(503);
    exit('L’area iscritto non è disponibile. Riprova più tardi.');
}

if (!$accessoConsentito) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

$mostraCertificato = $accessoConsentito;
$statoCertificato = null;
$scadenza = null;
$certificatoInAttesa = null;

if ($mostraCertificato) {
    try {
        $repositoryCertificati = new CertificatoMedicoRepository();

        $certificato = $repositoryCertificati->trovaPerUtente($idUtente);
        $certificatoInAttesa = $repositoryCertificati->trovaInAttesaPerUtente($idUtente);
        $dataScadenza = $certificato['data_scadenza'] ?? null;
        $scadenza = $dataScadenza === null ? null : new DateTimeImmutable($dataScadenza);
        $statoCertificato = CertificatoMedicoService::stato($dataScadenza);
    } catch (Throwable $errore) {
        error_log('Area iscritto: ' . $errore->getMessage());
    }
}

[$etichettaCertificato, $indicazioneCertificato] = match ($statoCertificato) {
    'VALIDO' => ['Valido', null],
    'SCADUTO' => ['Scaduto', 'Consegna un certificato aggiornato in reception.'],
    'ASSENTE' => ['Assente', 'Consegna il tuo certificato medico in reception.'],
    default => ['Stato non disponibile', 'Riprova più tardi.'],
};

$ricevute = [];
$erroreRicevute = false;
try {
    $ricevute = (new RicevutaRepository())->elencaPerUtente($idUtente);
} catch (Throwable) {
    $erroreRicevute = true;
}

?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Area iscritto - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="homepage.php">Le mie aree</a>
            <form class="logout-form" method="post" action="logout.php">
                <button type="submit">Esci</button>
            </form>
        </nav>
    </header>

    <main class="page-shell">
        <section class="member-hero" aria-labelledby="member-title">
            <h1 id="member-title">Area <span>iscritto</span></h1>
            <a class="button primary member-action" href="profilo.php">
                Il mio profilo <span aria-hidden="true">&rarr;</span>
            </a>
        </section>

        <?php if ($mostraCertificato): ?>
        <section class="member-certificate" aria-labelledby="member-certificate-title">
            <div>
                <div class="member-certificate-heading">
                    <h2 id="member-certificate-title">Certificato medico</h2>
                    <span class="member-status <?= strtolower($statoCertificato ?? 'indisponibile') ?>">
                        <?= $etichettaCertificato ?>
                    </span>
                </div>

                <?php if ($scadenza !== null): ?>
                    <p>Scadenza del certificato verificato:
                        <time datetime="<?= $scadenza->format('Y-m-d') ?>"><?= $scadenza->format('d/m/Y') ?></time>
                    </p>
                <?php endif; ?>
                <?php if ($indicazioneCertificato !== null): ?>
                    <p><?= $indicazioneCertificato ?></p>
                <?php endif; ?>

                <?php if ($certificatoInAttesa !== null): ?>
                    <div class="certificate-pending-notice" role="status">
                        <div class="member-certificate-heading">
                            <strong>Nuovo documento</strong>
                            <span class="member-status pending">In attesa di verifica</span>
                        </div>
                        <p>Il nuovo PDF è stato caricato ma non ancora approvato dalla Reception.
                            Fino alla verifica resta valido soltanto l'eventuale certificato precedente non scaduto.</p>
                    </div>
                <?php endif; ?>
            </div>

            <a class="button secondary member-action" href="profilo.php#titolo-certificato">
                Dettagli certificato <span aria-hidden="true">&rarr;</span>
            </a>
            <a class="button secondary member-action" href="carica-certificato.php">
                <?= $certificatoInAttesa !== null
                    ? 'Visualizza caricamento'
                    : 'Carica certificato medico' ?>
                <span aria-hidden="true">&rarr;</span>
            </a>
        </section>
        <?php endif; ?>

        <section class="panel wide-panel content-panel member-receipts" aria-labelledby="titolo-ricevute">
            <h2 id="titolo-ricevute">Le mie ricevute</h2>
            <?php if ($erroreRicevute): ?>
                <p role="alert">Le ricevute non sono disponibili. Riprova più tardi.</p>
            <?php elseif ($ricevute === []): ?>
                <p role="status">Non hai ancora ricevute.</p>
            <?php else: ?>
                <div class="table-scroll" role="region" aria-labelledby="titolo-ricevute" tabindex="0">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Data</th>
                                <th scope="col">Abbonamento acquistato</th>
                                <th scope="col">Importo</th>
                                <th scope="col">Ricevuta</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ricevute as $ricevuta): ?>
                                <?php $dataPagamento = new DateTimeImmutable($ricevuta['data_pagamento']); ?>
                                <tr>
                                    <td><time datetime="<?= $dataPagamento->format('Y-m-d') ?>"><?= $dataPagamento->format('d/m/Y') ?></time></td>
                                    <td><?= htmlspecialchars($ricevuta['abbonamento'] ?? '—', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></td>
                                    <td><?= number_format((float) $ricevuta['importo'], 2, ',', '.') ?> €</td>
                                    <td><a class="table-action" href="ricevuta.php?id=<?= (int) $ricevuta['id'] ?>"
                                           aria-label="Visualizza ricevuta n. <?= (int) $ricevuta['id'] ?>">Visualizza ricevuta</a></td>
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
