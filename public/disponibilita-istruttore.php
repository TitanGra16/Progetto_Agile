<?php

declare(strict_types=1);

/**
 * Pagina riservata agli istruttori per gestire la propria griglia di disponibilità settimanale.
 */

use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\TokenCsrf;

require_once dirname(__DIR__) . '/bootstrap.php';
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);
header('Cache-Control: no-store');

$sessione = new SessioneService();
$autorizzazione = new AutorizzazioneService();
$accountId = $sessione->getIdUtente();

if ($accountId === null) {
    header('Location: login.php');
    exit;
}

if (!$autorizzazione->haAccessoA(['ISTRUTTORE'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

$servizio = new DisponibilitaIstruttoreService(new DisponibilitaIstruttoreRepository());
$tokenCsrf = TokenCsrf::genera($_SESSION, 'csrf_disponibilita_istruttore');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!TokenCsrf::valida($_SESSION, 'csrf_disponibilita_istruttore', $_POST['token_csrf'] ?? null)) {
        http_response_code(403);
        exit('Richiesta non valida. Ricarica la pagina e riprova.');
    }

    $azione = $_POST['azione'] ?? '';
    if ($azione === 'salva_settimana') {
        $json = $_POST['fasce'] ?? null;
        $fasce = is_string($json) && str_starts_with(ltrim($json), '[') ? json_decode($json, true) : null;
        $risultato = $servizio->salvaSettimana($accountId, $fasce, $_POST['versione'] ?? null);
    } else {
        $risultato = ['esito' => 'errore', 'messaggio' => 'Operazione non valida.', 'errori' => [], 'id' => null];
    }

    $_SESSION['risultato_disponibilita'] = $risultato;
    header('Location: disponibilita-istruttore.php', true, 303);
    exit;
}

$risultato = $_SESSION['risultato_disponibilita'] ?? null;
unset($_SESSION['risultato_disponibilita']);
$disponibilita = $servizio->elencaPerAccount($accountId);
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Disponibilità istruttore - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
    <link rel="stylesheet" href="css/disponibilita.css?v=<?= filemtime(__DIR__ . '/css/disponibilita.css') ?>">
    <link rel="stylesheet" href="css/disponibilita-settimana.css?v=<?= filemtime(__DIR__ . '/css/disponibilita-settimana.css') ?>">
    <script src="js/disponibilita.js?v=<?= filemtime(__DIR__ . '/js/disponibilita.js') ?>" defer></script>
</head>
<body class="member-page availability-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="vista-istruttore.php">Area istruttore</a>
            <form class="logout-form" action="logout.php" method="post">
                <button type="submit">Esci</button>
            </form>
        </nav>
    </header>

    <main class="page-shell">
        <header class="dashboard-heading availability-heading">
            <h1>La mia <span>disponibilità</span></h1>
            <p>Indica quando sei disponibile per tenere i corsi.</p>
        </header>

        <?php if ($risultato !== null): ?>
            <div class="access-message availability-feedback <?= $risultato['esito'] === 'ok' ? 'form-success' : 'access-error' ?>"
                 role="<?= $risultato['esito'] === 'ok' ? 'status' : 'alert' ?>">
                <p><?= htmlspecialchars($risultato['messaggio'], ENT_QUOTES, 'UTF-8') ?></p>
                <?php if ($risultato['errori'] !== []): ?>
                    <ul>
                        <?php foreach ($risultato['errori'] as $errore): ?>
                            <li><?= htmlspecialchars($errore, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="panel wide-panel content-panel weekly-panel" aria-labelledby="titolo-settimana" data-weekly-editor hidden>
            <div class="weekly-heading">
                <div>
                    <h2 id="titolo-settimana">La tua settimana</h2>
                    <p class="panel-description">Clicca o trascina sulle fasce per aggiungere disponibilità. Ripeti sulle fasce verdi per rimuoverle.</p>
                </div>
                <span class="weekly-legend"><span aria-hidden="true">✓</span> Disponibile</span>
            </div>
            <form method="post" action="disponibilita-istruttore.php" data-weekly-form>
                <input type="hidden" name="azione" value="salva_settimana">
                <input type="hidden" name="token_csrf" value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="versione" value="<?= DisponibilitaIstruttoreRepository::versione($disponibilita) ?>">
                <input type="hidden" name="fasce" value="" data-weekly-payload>
                <?php
                $fasceGriglia = $disponibilita;
                $grigliaModificabile = true;
                require __DIR__ . '/partials/griglia-disponibilita.php';
                ?>
                <div class="weekly-actions">
                    <p class="weekly-status" data-weekly-status role="status">Nessuna modifica da salvare.</p>
                    <button class="button secondary" type="button" data-weekly-reset disabled>Annulla modifiche</button>
                    <button class="button primary" type="submit" data-weekly-save disabled>Salva settimana</button>
                </div>
            </form>
        </section>

        <noscript><p>Attiva JavaScript per modificare le disponibilità nella griglia settimanale.</p></noscript>
    </main>
</body>
</html>
