<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\TokenCsrf;

require_once dirname(__DIR__) . '/bootstrap.php';
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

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
    if ($azione === 'crea') {
        $risultato = $servizio->crea($accountId, $_POST);
    } elseif ($azione === 'aggiorna') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $risultato = is_int($id)
            ? $servizio->aggiorna($id, $accountId, $_POST)
            : ['esito' => 'errore', 'messaggio' => 'Disponibilità non valida.', 'errori' => [], 'id' => null];
    } elseif ($azione === 'elimina') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        $risultato = is_int($id)
            ? $servizio->elimina($id, $accountId)
            : ['esito' => 'errore', 'messaggio' => 'Disponibilità non valida.', 'errori' => [], 'id' => null];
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
$giorni = DisponibilitaIstruttoreService::GIORNI;
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Disponibilità istruttore - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
</head>
<body class="member-page">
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
        <header class="dashboard-heading">
            <h1>La mia disponibilità</h1>
            <p>Indica quando sei disponibile per tenere i corsi.</p>
        </header>

        <?php if ($risultato !== null): ?>
            <p class="access-message <?= $risultato['esito'] === 'ok' ? 'form-success' : 'access-error' ?>" role="status">
                <?= htmlspecialchars($risultato['messaggio'], ENT_QUOTES, 'UTF-8') ?>
            </p>
            <?php if ($risultato['errori'] !== []): ?>
                <ul class="access-error" role="alert">
                    <?php foreach ($risultato['errori'] as $errore): ?>
                        <li><?= htmlspecialchars($errore, ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>

        <section class="panel content-panel" aria-labelledby="elenco-disponibilita">
            <h2 id="elenco-disponibilita">Disponibilità inserite</h2>
            <?php if ($disponibilita === []): ?>
                <p>Non hai ancora inserito disponibilità.</p>
            <?php else: ?>
                <div class="table-scroll" role="region" aria-labelledby="elenco-disponibilita" tabindex="0">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Giorno</th>
                                <th scope="col">Orario</th>
                                <th scope="col">Azioni</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($disponibilita as $fascia): ?>
                                <tr>
                                    <th scope="row"><?= htmlspecialchars($giorni[$fascia['giorno_settimana']], ENT_QUOTES, 'UTF-8') ?></th>
                                    <td><?= htmlspecialchars(substr($fascia['ora_inizio'], 0, 5) . '–' . substr($fascia['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <details>
                                            <summary>Modifica</summary>
                                            <form method="post" action="disponibilita-istruttore.php">
                                                <input type="hidden" name="token_csrf" value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="azione" value="aggiorna">
                                                <input type="hidden" name="id" value="<?= (int) $fascia['id'] ?>">
                                                <label>Giorno
                                                    <select name="giorno_settimana" required>
                                                        <?php foreach ($giorni as $numero => $nome): ?>
                                                            <option value="<?= $numero ?>" <?= $fascia['giorno_settimana'] === $numero ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <label>Inizio
                                                    <input type="time" name="ora_inizio" value="<?= htmlspecialchars(substr($fascia['ora_inizio'], 0, 5), ENT_QUOTES, 'UTF-8') ?>" required>
                                                </label>
                                                <label>Fine
                                                    <input type="time" name="ora_fine" value="<?= htmlspecialchars(substr($fascia['ora_fine'], 0, 5), ENT_QUOTES, 'UTF-8') ?>" required>
                                                </label>
                                                <button type="submit">Salva modifica</button>
                                            </form>
                                            <form method="post" action="disponibilita-istruttore.php">
                                                <input type="hidden" name="token_csrf" value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="azione" value="elimina">
                                                <input type="hidden" name="id" value="<?= (int) $fascia['id'] ?>">
                                                <button type="submit">Elimina</button>
                                            </form>
                                        </details>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel content-panel" aria-labelledby="nuova-disponibilita">
            <h2 id="nuova-disponibilita">Aggiungi disponibilità</h2>
            <form class="access-form two-column-form" method="post" action="disponibilita-istruttore.php">
                <input type="hidden" name="token_csrf" value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="azione" value="crea">
                <div class="access-field">
                    <label for="giorno_settimana">Giorno</label>
                    <select id="giorno_settimana" name="giorno_settimana" required>
                        <option value="">Seleziona un giorno</option>
                        <?php foreach ($giorni as $numero => $nome): ?>
                            <option value="<?= $numero ?>"><?= htmlspecialchars($nome, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="access-field">
                    <label for="ora_inizio">Ora di inizio</label>
                    <input id="ora_inizio" name="ora_inizio" type="time" required>
                </div>
                <div class="access-field">
                    <label for="ora_fine">Ora di fine</label>
                    <input id="ora_fine" name="ora_fine" type="time" required>
                </div>
                <div class="form-actions form-wide">
                    <button class="button primary access-action" type="submit">Aggiungi disponibilità</button>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
