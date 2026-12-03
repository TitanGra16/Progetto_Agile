<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\AggiuntaCorsoController;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\TokenCsrf;

header('Cache-Control: no-store');

require_once dirname(__DIR__) . '/bootstrap.php';
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

$sessione = new SessioneService();
if ($sessione->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

if (!(new AutorizzazioneService())->haAccessoA(['GESTORE'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

$metodo = $_SERVER['REQUEST_METHOD'];
if ($metodo !== 'GET' && $metodo !== 'POST') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$tokenCsrf = TokenCsrf::genera($_SESSION, 'csrf_aggiunta_corso');
if ($metodo === 'POST'
    && !TokenCsrf::valida($_SESSION, 'csrf_aggiunta_corso', $_POST['token_csrf'] ?? null)) {
    http_response_code(403);
    exit('Richiesta non valida. Ricarica la pagina e riprova.');
}

$controller = new AggiuntaCorsoController();
if ($metodo === 'POST') {
    $_SESSION['risultato_aggiunta_corso'] = $controller->gestisciRichiesta('POST', $_POST);
    $esito = $_SESSION['risultato_aggiunta_corso']['esito'];
    $destinazione = $esito === 'successo' ? '#corsi' : '#nuovo-corso';
    header('Location: aggiunge-corso.php' . $destinazione, true, 303);
    exit;
}

$pagina = $controller->gestisciRichiesta('GET', []);
if (isset($_SESSION['risultato_aggiunta_corso'])) {
    $pagina = $_SESSION['risultato_aggiunta_corso'];
    unset($_SESSION['risultato_aggiunta_corso']);
}

$sale = [];
$erroreSale = '';
try {
    $sale = (new CorsoRepository())->trovaSale();
} catch (\Throwable $errore) {
    $erroreSale = 'Non è stato possibile caricare l’elenco delle sale. Riprova più tardi.';
}

$dati = $pagina['dati'];
$giorniSelezionati = array_filter($dati['giorni'], 'is_string');
$corsoAggiunto = $pagina['esito'] === 'successo' && $pagina['codice_corso'] !== null;
$giorni = [
    'lunedi' => 'Lunedì',
    'martedi' => 'Martedì',
    'mercoledi' => 'Mercoledì',
    'giovedi' => 'Giovedì',
    'venerdi' => 'Venerdì',
    'sabato' => 'Sabato',
    'domenica' => 'Domenica',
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
            <h1>Corsi</h1>
            <a class="button primary member-action" href="#nuovo-corso">Aggiungi corso</a>
        </header>

        <section class="panel wide-panel content-panel" id="corsi" aria-labelledby="titolo-corsi">
            <h2 id="titolo-corsi">Programmazione dei corsi</h2>
            <?php if ($corsoAggiunto): ?>
                <p class="access-message form-success" role="status">
                    Corso aggiunto con successo. Codice corso <strong><?= (int) $pagina['codice_corso'] ?></strong>
                </p>
            <?php else: ?>
                <p>Inserisci i dati e i giorni ricorrenti del nuovo corso.</p>
            <?php endif; ?>
        </section>

        <div class="spacer"></div>

        <section class="panel content-panel" id="nuovo-corso" aria-labelledby="titolo-nuovo-corso">
            <h2 id="titolo-nuovo-corso">Aggiungi un corso</h2>

            <?php if ($pagina['esito'] !== 'iniziale' && !$corsoAggiunto): ?>
                <p class="access-message access-error" role="alert">
                    <?= htmlspecialchars($pagina['messaggio'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                </p>
            <?php endif; ?>

            <?php if ($erroreSale !== ''): ?>
                <p class="access-message access-error" role="alert"><?= htmlspecialchars($erroreSale, ENT_QUOTES, 'UTF-8') ?></p>
            <?php elseif ($sale === []): ?>
                <p role="status">Aggiungi prima una sala per poter creare un corso.</p>
            <?php else: ?>
                <form class="access-form two-column-form" method="post" action="aggiunge-corso.php">
                    <input type="hidden" name="token_csrf" value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">

                    <div class="access-field">
                        <label for="nome">Nome corso</label>
                        <input id="nome" name="nome" type="text" maxlength="100"
                               value="<?= htmlspecialchars((string) $dati['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                    </div>

                    <div class="access-field">
                        <label for="tipo_corso">Tipologia</label>
                        <select id="tipo_corso" name="tipo_corso" required>
                            <option value="NORMALE" <?= $dati['tipo_corso'] === 'NORMALE' ? 'selected' : '' ?>>Corso in sala</option>
                            <option value="SALA_PESI" <?= $dati['tipo_corso'] === 'SALA_PESI' ? 'selected' : '' ?>>Sala pesi</option>
                            <option value="NUOTO" <?= $dati['tipo_corso'] === 'NUOTO' ? 'selected' : '' ?>>Nuoto</option>
                        </select>
                    </div>
                    <p class="access-hint form-wide">
                        La sala pesi è riservata ai corsi di tipo “Sala pesi” e la piscina ai corsi di tipo “Nuoto”.
                    </p>

                    <div class="access-field">
                        <label for="sala_id">Sala</label>
                        <select id="sala_id" name="sala_id" required>
                            <option value="">Seleziona una sala</option>
                            <?php foreach ($sale as $sala): ?>
                                <option value="<?= (int) $sala['id'] ?>"
                                        <?= (string) $dati['sala_id'] === (string) $sala['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sala['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                                    (max <?= (int) $sala['capienza'] ?> persone,
                                    <?= htmlspecialchars(substr($sala['inizio_occupazione'], 0, 5) . '–' . substr($sala['fine_occupazione'], 0, 5), ENT_QUOTES, 'UTF-8') ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="access-field form-wide">
                        <label for="descrizione">Descrizione</label>
                        <input id="descrizione" name="descrizione" rows="3" maxlength="65535" required><?= htmlspecialchars((string) $dati['descrizione'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></input>
                    </div>

                    <div class="access-field">
                        <label for="ora_inizio">Ora di inizio</label>
                        <input id="ora_inizio" name="ora_inizio" type="time" step="60"
                               value="<?= htmlspecialchars((string) $dati['ora_inizio'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="access-field">
                        <label for="ora_fine">Ora di fine</label>
                        <input id="ora_fine" name="ora_fine" type="time" step="60"
                               value="<?= htmlspecialchars((string) $dati['ora_fine'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <p class="access-hint form-wide" id="aiuto-orario-corso">L’orario di fine deve essere successivo a quello di inizio di almeno un’ora.</p>

                    <div class="access-field">
                        <label for="minimo_partecipanti">Minimo partecipanti</label>
                        <input id="minimo_partecipanti" name="minimo_partecipanti" type="number" min="1" step="1"
                               value="<?= htmlspecialchars((string) $dati['minimo_partecipanti'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <div class="access-field">
                        <label for="max_partecipanti">Massimo partecipanti</label>
                        <input id="max_partecipanti" name="max_partecipanti" type="number" min="1" step="1"
                               value="<?= htmlspecialchars((string) $dati['max_partecipanti'], ENT_QUOTES, 'UTF-8') ?>" required>
                    </div>

                    <fieldset class="form-wide">
                        <legend>Giorni ricorrenti</legend>
                        <?php foreach ($giorni as $valore => $etichetta): ?>
                            <label>
                                <input type="checkbox" name="giorni[]" value="<?= $valore ?>"
                                       <?= in_array($valore, $giorniSelezionati, true) ? 'checked' : '' ?>>
                                <?= $etichetta ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <div class="form-actions form-wide">
                        <button class="button primary access-action" type="submit">Aggiungi corso</button>
                    </div>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
