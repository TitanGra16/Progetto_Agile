<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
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

$servizio = new DisponibilitaIstruttoreService(new DisponibilitaIstruttoreRepository());
$disponibilita = $servizio->elencaTutte();
$giorni = DisponibilitaIstruttoreService::GIORNI;
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Disponibilità istruttori - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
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
            <h1>Disponibilità istruttori</h1>
            <p>Consultazione degli orari indicati dagli istruttori.</p>
        </header>

        <section class="panel content-panel" aria-labelledby="elenco-disponibilita">
            <h2 id="elenco-disponibilita">Elenco disponibilità</h2>
            <?php if ($disponibilita === []): ?>
                <p>Non sono ancora state inserite disponibilità.</p>
            <?php else: ?>
                <div class="table-scroll" role="region" aria-labelledby="elenco-disponibilita" tabindex="0">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Istruttore</th>
                                <th scope="col">Giorno</th>
                                <th scope="col">Orario</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($disponibilita as $fascia): ?>
                                <tr>
                                    <th scope="row">
                                        <?= htmlspecialchars($fascia['nome'] . ' ' . $fascia['cognome'], ENT_QUOTES, 'UTF-8') ?>
                                    </th>
                                    <td><?= htmlspecialchars($giorni[$fascia['giorno_settimana']], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars(substr($fascia['ora_inizio'], 0, 5) . '–' . substr($fascia['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?></td>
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
