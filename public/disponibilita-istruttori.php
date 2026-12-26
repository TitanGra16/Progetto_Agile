<?php

declare(strict_types=1);

/**
 * Pagina riservata al gestore per consultare la panoramica settimanale delle disponibilità degli istruttori.
 */

use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';

$sessione = new SessioneService();
$autorizzazione = new AutorizzazioneService();

if ($sessione->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

if (!$autorizzazione->haAccessoA(['GESTORE'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

header('Cache-Control: no-store');
$servizio = new DisponibilitaIstruttoreService(new DisponibilitaIstruttoreRepository());
$istruttori = (new AssegnazioneIstruttoriRepository())->elencaIstruttori();
$disponibilitaPerIstruttore = [];
foreach ($servizio->elencaTutte() as $fascia) {
    $disponibilitaPerIstruttore[$fascia['account_id']][] = $fascia;
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Disponibilità istruttori - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
    <link rel="stylesheet" href="css/disponibilita.css">
    <link rel="stylesheet" href="css/disponibilita-settimana.css?v=<?= filemtime(__DIR__ . '/css/disponibilita-settimana.css') ?>">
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
        <header class="dashboard-heading availability-heading">
            <h1>Disponibilità <span>istruttori</span></h1>
            <p>Tutte le disponibilità della settimana, a colpo d’occhio.</p>
        </header>

        <?php if ($istruttori === []): ?>
            <p>Non ci sono istruttori attivi da consultare.</p>
        <?php else: ?>
            <div class="availability-overview-heading">
                <p><?= count($istruttori) ?> istruttori · Tutti i giorni, 05:00–24:00 · Fasce da 30 minuti</p>
            </div>
            <div class="availability-overview-list">
                <?php foreach ($istruttori as $istruttore): ?>
                    <?php
                    $fasceIstruttore = $disponibilitaPerIstruttore[$istruttore['account_id']] ?? [];
                    $nomeIstruttore = $istruttore['nome'] . ' ' . $istruttore['cognome'];
                    require __DIR__ . '/partials/settimana-istruttore-compatta.php';
                    ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
