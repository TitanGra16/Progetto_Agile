<?php

declare(strict_types=1);

/**
 * Pagina autenticata che mostra i dati personali dell'utente e, per gli iscritti, lo stato del certificato medico.
 */

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';
header('Cache-Control: no-store');

$sessione = new SessioneService();
$idUtente = $sessione->getIdUtente();

if ($idUtente === null) {
    header('Location: login.php');
    exit;
}

$utente = (new UtenteRepository())->trovaPerId($idUtente);

if ($utente === null) {
    http_response_code(404);
    exit('Profilo utente non trovato.');
}

$ruoli = (new AutorizzazioneService())->getRuoliUtente();
$mostraCertificato = in_array('ISCRITTO', $ruoli, true);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit('Per modificare il telefono, apri la pagina Modifica credenziali.');
}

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
        error_log('Profilo: errore recupero certificato: ' . $errore->getMessage());
    }
}

[$etichettaCertificato, $indicazioneCertificato] = match ($statoCertificato) {
    'VALIDO' => ['Valido', null],
    'SCADUTO' => ['Scaduto', null],
    'ASSENTE' => [
        'Assente',
        'Non risulta alcun certificato medico. Caricane uno oppure consegnalo in reception.'
    ],
    default => [
        'Stato non disponibile',
        'Riprova più tardi o chiedi informazioni in reception.'
    ],
};
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Il mio profilo - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/profilo.css?v=<?= filemtime(__DIR__ . '/css/profilo.css') ?>">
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
        <header class="profile-heading">
            <?php if ($mostraCertificato): ?>
                <a class="profile-back" href="vista-iscritto.php">
                    <span aria-hidden="true">&larr;</span> Area iscritto
                </a>
            <?php endif; ?>
            <h1>Il mio <span>profilo</span></h1>
        </header>

        <div class="profile-grid">
            <section class="panel profile-panel" aria-labelledby="dati-personali">
                <h2 id="dati-personali">Dati personali</h2>

                <dl class="profile-details">
                    <div>
                        <dt>Nome</dt>
                        <dd><?= htmlspecialchars($utente['nome'], ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div>
                        <dt>Cognome</dt>
                        <dd><?= htmlspecialchars($utente['cognome'], ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div class="profile-detail-wide">
                        <dt>Indirizzo email</dt>
                        <dd><?= htmlspecialchars($utente['email'], ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div class="profile-detail-wide">
                        <dt>Telefono</dt>
                        <dd><?= htmlspecialchars($utente['recapito'], ENT_QUOTES, 'UTF-8') ?></dd>
                    </div>
                    <div class="profile-detail-wide">
                        <dt>Ruoli</dt>
                        <dd class="profile-roles">
                            <?php if ($ruoli === []): ?>
                                Nessun ruolo assegnato
                            <?php else: ?>
                                <?php foreach ($ruoli as $ruolo): ?>
                                    <span><?= htmlspecialchars(ucfirst(strtolower($ruolo)), ENT_QUOTES, 'UTF-8') ?></span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </dd>
                    </div>
                </dl>

                <a class="button primary member-action" href="modifica-credenziali.php">
                    Modifica credenziali <span aria-hidden="true">&rarr;</span>
                </a>
            </section>

            <?php if ($mostraCertificato): ?>
                <section class="panel profile-panel profile-certificate" aria-labelledby="titolo-certificato">
                    <div class="member-certificate-heading">
                        <h2 id="titolo-certificato">Certificato medico</h2>
                        <span class="member-status <?= strtolower($statoCertificato ?? 'indisponibile') ?>">
                            <?= $etichettaCertificato ?>
                        </span>
                    </div>

                    <?php if ($scadenza !== null): ?>
                        <dl class="profile-expiry">
                            <dt>Data di scadenza</dt>
                            <dd>
                                <time datetime="<?= $scadenza->format('Y-m-d') ?>">
                                    <?= $scadenza->format('d/m/Y') ?>
                                </time>
                            </dd>
                        </dl>
                    <?php endif; ?>

                    <?php if ($certificatoInAttesa === null && $indicazioneCertificato !== null): ?>
                        <p><?= $indicazioneCertificato ?></p>
                    <?php endif; ?>

                    <?php if ($certificatoInAttesa === null && $statoCertificato === 'SCADUTO'): ?>
                        <p>
                            Il certificato è scaduto. Puoi caricarne uno nuovo
                            direttamente dal portale oppure consegnarlo in reception.
                        </p>
                    <?php endif; ?>

                    <?php if ($certificatoInAttesa !== null): ?>
                        <div class="certificate-pending-notice" role="status">
                            <strong>Nuovo documento caricato</strong>
                            <span class="member-status pending">
                                In attesa di verifica
                            </span>

                            <p>
                                La Reception deve ancora controllare il nuovo PDF.
                                Il documento sarà considerato valido soltanto
                                dopo l'approvazione.
                            </p>

                            <?php if ($statoCertificato === 'VALIDO'): ?>
                                <p>
                                    Il certificato precedente rimane valido
                                    fino alla sua scadenza.
                                </p>
                            <?php endif; ?>

                            <p>
                                Caricato il
                                <time datetime="<?= htmlspecialchars(
                                    $certificatoInAttesa['caricato_at'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>">
                                    <?= (new DateTimeImmutable(
                                        $certificatoInAttesa['caricato_at']
                                    ))->format('d/m/Y H:i') ?>
                                </time>.
                            </p>
                        </div>
                    <?php endif; ?>

                    <a class="button secondary member-action certificate-upload-action"
                       href="carica-certificato.php">
                        <?= $certificatoInAttesa !== null
                            ? 'Visualizza caricamento'
                            : 'Carica un nuovo certificato' ?>
                    </a>
                </section>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
