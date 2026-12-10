<?php

declare (strict_types=1);

use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

$sessioneUtente = new SessioneService();
if ($sessioneUtente->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

if (!(new AutorizzazioneService())->haAccessoA(['GESTORE'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}


$corsi = [];
$erroreCorsi = '';
try {
    $corsi = (new CorsoRepository())->trovaTutti();
} catch (Throwable $errore) {
    $erroreCorsi = 'Non è stato possibile caricare l\'elenco dei corsi. Riprova più tardi.';
}

$giorniSettimana = [
    'lunedi' => ['iniziale' => 'L', 'nome' => 'Lunedì'],
    'martedi' => ['iniziale' => 'M', 'nome' => 'Martedì'],
    'mercoledi' => ['iniziale' => 'M', 'nome' => 'Mercoledì'],
    'giovedi' => ['iniziale' => 'G', 'nome' => 'Giovedì'],
    'venerdi' => ['iniziale' => 'V', 'nome' => 'Venerdì'],
    'sabato' => ['iniziale' => 'S', 'nome' => 'Sabato'],
    'domenica' => ['iniziale' => 'D', 'nome' => 'Domenica'],
];

?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Corsi - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
    <link rel="stylesheet" href="css/corso.css">
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="vista-gestore.php">Area Gestore</a>
            <form class ="logout-form" action="logout.php" method="post">
                <button type="submit">Esci</button>
            </form>
        </nav>
    </header>

    <main class="page-shell">
        <header class="dashboard-heading">
            <h1>Corsi</h1>
            <a class="button primary member-action" href="aggiunge-corso.php">Aggiungi corso</a>
        </header>

        <div class="panel-stack">
            <section class="panel wide-panel content-panel" id="corsi" aria-labelledby="elenco-corsi">
                <h2 id="elenco-corsi">Elenco corsi</h2>
                <?php if ($erroreCorsi): ?>
                    <p class="error-message"><?= htmlspecialchars($erroreCorsi) ?></p>
                <?php elseif (empty($corsi)): ?>
                    <p>Non ci sono corsi disponibili.</p>
                <?php else: ?>
                    <ul class="course-list">
                        <?php foreach ($corsi as $corso): ?>
                            <?php
                            $tipoCorso = $corso->getTipoCorso();
                            $classeTipo = match ($tipoCorso) {
                                'NUOTO' => 'course-type-swimming',
                                'NORMALE' => 'course-type-normal',
                                'SALA_PESI' => 'course-type-weights',
                                default => 'course-type-normal',
                            };
                            $giorniCorso = $corso->getGiorni();
                            $orainizio = $corso->getOraInizio();
                            $orafine = $corso->getOraFine();
                            ?>
                            <li class="course-card">
                                <span class="course-type <?= $classeTipo ?>"><?= htmlspecialchars(str_replace('_', ' ', $tipoCorso)) ?></span>
                                <h3><?= htmlspecialchars($corso->getNome()) ?></h3>
                                <p class="course-description"><?= htmlspecialchars($corso->getDescrizione()) ?></p>
                                <dl class="course-details">
                                    <div>
                                        <dt>Orario</dt>
                                        <dd><?= htmlspecialchars(substr($orainizio, 0, 5)) ?> - <?= htmlspecialchars(substr($orafine, 0, 5)) ?></dd>
                                    </div>
                                    <div>
                                        <dt>Giorni</dt>
                                        <dd>
                                            <ul class="course-days" aria-label="Giorni della settimana">
                                                <?php foreach ($giorniSettimana as $giorno => $dettagli): ?>
                                                    <?php $attivo = in_array($giorno, $giorniCorso, true); ?>
                                                    <li class="course-day<?= $attivo ? ' is-active' : '' ?>" title="<?= htmlspecialchars($dettagli['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                                                        <span aria-hidden="true"><?= $dettagli['iniziale'] ?></span>
                                                        <span class="visually-hidden"><?= htmlspecialchars($dettagli['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>: <?= $attivo ? 'programmato' : 'non programmato' ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>Minimo | Massimo partecipanti</dt>
                                        <dd><?=  $corso->getMinimoPartecipanti() ?> | <?=  $corso->getMaxPartecipanti()?></dd>
                                    </div>
                                    <div>
                                        <dt>Sala: </dt>
                                        <dd><?php $id_sala = $corso->getSalaId(); 
                                            echo htmlspecialchars((new CorsoRepository())->getSalaByID($id_sala) ?? 'Sala non trovata');?>
                                        </dd>
                                    </div>
                                </dl>
                                <div class="course-card-actions">
                                    <a class="button course-edit-button" href="aggiunge-corso.php?id=<?= (int) $corso->getId() ?>"
                                       aria-label="Modifica <?= htmlspecialchars($corso->getNome(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                                        Modifica
                                    </a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
    </main>

</body>
</html>