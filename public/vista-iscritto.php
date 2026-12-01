<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';

$sessione = new SessioneService();
$autorizzazione = new AutorizzazioneService();
$idUtente = $sessione->getIdUtente();

if ($idUtente === null) {
    header('Location: login.php');
    exit;
}

if (!$autorizzazione->haAccessoA(['ISCRITTO'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

$mostraCertificato = $autorizzazione->haRuolo('ISCRITTO');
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
                        <span class="member-status <?= $certificatoInAttesa !== null
                            ? 'pending'
                            : strtolower($statoCertificato ?? 'indisponibile') ?>">
                            <?= $certificatoInAttesa !== null
                                ? 'In attesa di verifica*'
                                : $etichettaCertificato ?>
                        </span>
                    </div>

                    <?php if ($certificatoInAttesa !== null): ?>
                        <p role="status">
                            *Certificato caricato correttamente.
                            La Reception deve ancora controllare il documento.
                        </p>

                        <?php if ($statoCertificato === 'SCADUTO' && $scadenza !== null): ?>
                            <p>
                                Il certificato precedente è scaduto il
                                <time datetime="<?= $scadenza->format('Y-m-d') ?>"><?= $scadenza->format('d/m/Y') ?></time>.
                            </p>
                        <?php elseif ($statoCertificato === 'VALIDO' && $scadenza !== null): ?>
                            <p>
                                Il certificato attualmente valido scade il
                                <time datetime="<?= $scadenza->format('Y-m-d') ?>"><?= $scadenza->format('d/m/Y') ?></time>.
                            </p>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($scadenza !== null): ?>
                            <p>
                                Scadenza
                                <time datetime="<?= $scadenza->format('Y-m-d') ?>"><?= $scadenza->format('d/m/Y') ?></time>
                            </p>
                        <?php endif; ?>

                        <?php if ($indicazioneCertificato !== null): ?>
                            <p><?= $indicazioneCertificato ?></p>
                        <?php endif; ?>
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
    </main>
</body>
</html>
