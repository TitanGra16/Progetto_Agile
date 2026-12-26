<?php

declare(strict_types=1);

/**
 * Pagina riservata a reception e gestore per correggere i dati anagrafici di un iscritto.
 */

use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\CorrezioneDatiIscrittoService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\TokenCsrf;

require_once dirname(__DIR__) . '/bootstrap.php';

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax'
]);

header('Cache-Control: no-store');

// Verifica che l'utente abbia effettuato l'accesso.
$sessioneUtente = new SessioneService();

if ($sessioneUtente->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

// Solo Reception e Gestore possono correggere i dati.
$autorizzazione = new AutorizzazioneService();

if (!$autorizzazione->haAccessoA(['RECEPTION', 'GESTORE'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

// Recupera l'identificativo dell'iscritto.
$idIscritto = filter_var(
    $_GET['utente_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($idIscritto === false) {
    http_response_code(400);
    exit('Identificativo iscritto non valido.');
}

$repository = new UtenteRepository();

$iscritto = $repository->trovaAnagraficaIscrittoPerId(
    $idIscritto
);

if ($iscritto === null) {
    http_response_code(404);
    exit('Iscritto non trovato.');
}

$tokenCsrf = TokenCsrf::genera(
    $_SESSION,
    'csrf_correzione_iscritto'
);

$dati = $iscritto;
$errore = '';

$successo = (
    ($_SESSION['ue55_corretto_id'] ?? null) === $idIscritto
);

if ($successo) {
    unset($_SESSION['ue55_corretto_id']);
}

// Gestione del salvataggio.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!TokenCsrf::valida(
        $_SESSION,
        'csrf_correzione_iscritto',
        $_POST['token_csrf'] ?? null
    )) {
        http_response_code(403);
        exit('Richiesta non valida.');
    }

    $campi = [
        'nome',
        'cognome',
        'data_nascita',
        'recapito',
        'email'
    ];

    foreach ($campi as $campo) {
        $dati[$campo] = $_POST[$campo] ?? '';
    }

    $service = new CorrezioneDatiIscrittoService(
        $repository
    );

    $risultato = $service->correggi(
        $idIscritto,
        $dati
    );

    if ($risultato['esito'] === 'ok') {
        $_SESSION['ue55_corretto_id'] = $idIscritto;

        header(
            'Location: modifica-iscritto.php?utente_id='
            . $idIscritto,
            true,
            303
        );

        exit;
    }

    $errore = $risultato['messaggio'];
}

// Prepara i valori da mostrare nel modulo.
foreach ([
    'nome',
    'cognome',
    'data_nascita',
    'recapito',
    'email'
] as $campo) {
    if (!is_string($dati[$campo] ?? null)) {
        $dati[$campo] = '';
    }
}

?>
<!DOCTYPE html>
<html lang="it">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Modifica iscritto - FitSlot</title>

    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
</head>

<body class="member-page">

<header class="topbar">
    <a class="wordmark" href="index.php">
        FIT<span>SLOT</span>
    </a>

    <nav>
        <a href="vista-reception.php">Area reception</a>

        <form class="logout-form"
              action="logout.php"
              method="post">
            <button type="submit">Esci</button>
        </form>
    </nav>
</header>

<main class="page-shell">

    <header class="dashboard-heading">
        <h1>Modifica <span>iscritto</span></h1>

        <a class="button secondary member-action"
           href="ricerca-iscritto.php">
            Torna alla ricerca
        </a>
    </header>

    <section class="panel"
             aria-label="Modifica dati iscritto">

        <h2>
            Codice iscritto <?= $idIscritto ?>
        </h2>

        <p class="access-hint">
            Modifica i dati anagrafici e salva le correzioni.
            Tutti i campi sono obbligatori.
        </p>

        <?php if ($successo): ?>
            <p class="access-message form-success"
               role="status">
                Dati dell'iscritto aggiornati correttamente.
            </p>
        <?php endif; ?>

        <?php if ($errore !== ''): ?>
            <p class="access-message access-error"
               role="alert">
                <?= htmlspecialchars(
                    $errore,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </p>
        <?php endif; ?>

        <form class="access-form two-column-form"
              method="post"
              action="modifica-iscritto.php?utente_id=<?= $idIscritto ?>">

            <input type="hidden"
                   name="token_csrf"
                   value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">

            <div class="access-field">
                <label for="nome">Nome</label>

                <input type="text"
                       id="nome"
                       name="nome"
                       maxlength="100"
                       value="<?= htmlspecialchars($dati['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                       required>
            </div>

            <div class="access-field">
                <label for="cognome">Cognome</label>

                <input type="text"
                       id="cognome"
                       name="cognome"
                       maxlength="100"
                       value="<?= htmlspecialchars($dati['cognome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                       required>
            </div>

            <div class="access-field">
                <label for="data_nascita">Data di nascita</label>

                <input type="date"
                       id="data_nascita"
                       name="data_nascita"
                       max="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($dati['data_nascita'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                       required>
            </div>

            <div class="access-field">
                <label for="recapito">Telefono</label>

                <input type="tel"
                       id="recapito"
                       name="recapito"
                       maxlength="190"
                       value="<?= htmlspecialchars($dati['recapito'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                       required>
            </div>

            <div class="access-field form-wide">
                <label for="email">Indirizzo email</label>

                <input type="email"
                       id="email"
                       name="email"
                       maxlength="255"
                       value="<?= htmlspecialchars($dati['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                       required>
            </div>

            <div class="form-actions form-wide">
                <button class="button primary access-action"
                        type="submit">
                    Salva modifiche
                </button>
            </div>

        </form>

    </section>

</main>

</body>
</html>