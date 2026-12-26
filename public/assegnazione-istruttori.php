<?php

declare(strict_types=1);

/**
 * Pagina riservata al gestore per assegnare istruttore titolare e supplenti a un corso.
 */

use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\AssegnazioneIstruttoriService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\StatoDisponibilitaCorsoService;
use Ladythelemons\Fitslot\Service\TokenCsrf;

require_once dirname(__DIR__) . '/bootstrap.php';

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax'
]);

header('Cache-Control: no-store');

// Controllo autenticazione
$sessione = new SessioneService();

if ($sessione->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

// Accesso riservato al Gestore
if (!(new AutorizzazioneService())->haRuolo('GESTORE')) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

$metodo = $_SERVER['REQUEST_METHOD'];

if (!in_array($metodo, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Metodo non consentito.');
}

// Recupero e validazione del corso
$corsoId = filter_var(
    $_GET['corso_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!is_int($corsoId)) {
    http_response_code(400);
    exit('Identificativo del corso non valido.');
}

$repositoryCorsi = new CorsoRepository();

$servizio = new AssegnazioneIstruttoriService(
    new AssegnazioneIstruttoriRepository(),
    $repositoryCorsi,
    new DisponibilitaIstruttoreRepository()
);

$tokenCsrf = TokenCsrf::genera(
    $_SESSION,
    'csrf_assegnazione_istruttori'
);

$risultato = null;
$titolareInviato = null;
$supplentiInviati = null;

// Gestione del salvataggio
if ($metodo === 'POST') {

    if (!TokenCsrf::valida(
        $_SESSION,
        'csrf_assegnazione_istruttori',
        $_POST['token_csrf'] ?? null
    )) {
        http_response_code(403);
        exit('Richiesta non valida. Ricarica la pagina.');
    }

    $titolareInviato = $_POST['titolare_id'] ?? '';
    $supplentiInviati = $_POST['supplenti'] ?? [];

    try {
        $risultato = $servizio->assegna(
            $corsoId,
            $titolareInviato,
            $supplentiInviati
        );
    } catch (Throwable $errore) {
        error_log('UE-15: ' . $errore->getMessage());

        $risultato = [
            'esito' => 'errore',
            'messaggio' => 'Impossibile salvare le assegnazioni. Riprova.'
        ];
    }

    if ($risultato['esito'] === 'successo') {
        $_SESSION['esito_assegnazione_ue15'] = [
            'corso_id' => $corsoId,
            'messaggio' => $risultato['messaggio']
        ];

        header(
            'Location: assegnazione-istruttori.php?corso_id=' . $corsoId,
            true,
            303
        );
        exit;
    }
}

// Messaggio dopo un salvataggio riuscito
$messaggioSessione = $_SESSION['esito_assegnazione_ue15'] ?? null;
unset($_SESSION['esito_assegnazione_ue15']);

if (
    $metodo === 'GET'
    && is_array($messaggioSessione)
    && ($messaggioSessione['corso_id'] ?? null) === $corsoId
) {
    $risultato = [
        'esito' => 'successo',
        'messaggio' => $messaggioSessione['messaggio']
    ];
}

// Recupero delle informazioni da visualizzare
try {
    $corso = $repositoryCorsi->trovaPerId($corsoId);

    if ($corso === null) {
        http_response_code(404);
        exit('Corso non trovato.');
    }

    $istruttori = $servizio->elencaIstruttori();
    $assegnazioni = $servizio->elencaPerCorso($corsoId);

} catch (Throwable $errore) {
    error_log('UE-15: ' . $errore->getMessage());
    http_response_code(503);
    exit('Impossibile caricare le informazioni del corso.');
}

// Preseleziona le assegnazioni già salvate
$titolareSelezionato = '';
$supplentiSelezionati = [];

// Nomi degli istruttori da mostrare nelle informazioni del corso
$nomeTitolare = null;
$nomiSupplenti = [];

foreach ($assegnazioni as $assegnazione) {

    $nomeCompleto = $assegnazione['nome'] . ' ' .
                    $assegnazione['cognome'];

    if ($assegnazione['ruolo'] === 'TITOLARE') {

        $titolareSelezionato = (string) $assegnazione['account_id'];
        $nomeTitolare = $nomeCompleto;

    } else {

        $supplentiSelezionati[] = (string) $assegnazione['account_id'];
        $nomiSupplenti[] = $nomeCompleto;

    }
}

// In caso di errore mantiene le scelte dell'utente
if ($metodo === 'POST') {
    $titolareSelezionato = is_scalar($titolareInviato)
        ? (string) $titolareInviato
        : '';

    $supplentiSelezionati = is_array($supplentiInviati)
        ? array_map(
            'strval',
            array_filter($supplentiInviati, 'is_scalar')
        )
        : [];
}

$nomiGiorni = [
    'lunedi' => 'Lunedì',
    'martedi' => 'Martedì',
    'mercoledi' => 'Mercoledì',
    'giovedi' => 'Giovedì',
    'venerdi' => 'Venerdì',
    'sabato' => 'Sabato',
    'domenica' => 'Domenica'
];

$giorniCorso = array_map(
    static fn (string $giorno): string =>
        $nomiGiorni[$giorno] ?? $giorno,
    $corso->getGiorni()
);

// Verifica quali istruttori sono disponibili per il corso.
$statiIstruttori = [];

if ($corso !== null) {
    $idsIstruttori = [];

    foreach ($istruttori as $istruttore) {
        $idIstruttore = (int) (
            $istruttore['account_id'] ?? $istruttore['id'] ?? 0
        );

        if ($idIstruttore > 0) {
            $idsIstruttori[] = $idIstruttore;
        }
    }

    $statiIstruttori = (new StatoDisponibilitaCorsoService())
        ->verifica(
            (int) $corso->getId(),
            $idsIstruttori
        );
}

?>

<!DOCTYPE html>
<html lang="it">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Assegnazione istruttori - FitSlot</title>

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
        <a href="corsi.php">Torna ai corsi</a>

        <form class="logout-form" action="logout.php" method="post">
            <button type="submit">Esci</button>
        </form>
    </nav>
</header>

<main class="page-shell">

    <header class="dashboard-heading">
        <h1>Assegnazione istruttori</h1>
        <p>Scegli il titolare e gli eventuali supplenti del corso.</p>
    </header>

    <div class="panel-stack">

        <!-- Informazioni del corso -->

        <section class="panel content-panel">

            <h2>
                <?= htmlspecialchars(
                    $corso->getNome(),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </h2>

            <p>
                <strong>Giorni:</strong>
                <?= htmlspecialchars(
                    implode(', ', $giorniCorso),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </p>

            <p>
                <strong>Orario:</strong>
                <?= htmlspecialchars(
                    substr($corso->getOraInizio(), 0, 5),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>

                -

                <?= htmlspecialchars(
                    substr($corso->getOraFine(), 0, 5),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </p>

            <p>
                <strong>Istruttore titolare:</strong>

                <?php if ($nomeTitolare !== null): ?>

                    <?= htmlspecialchars(
                        $nomeTitolare,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                <?php else: ?>

                    <em>Istruttore non ancora assegnato.</em>

                <?php endif; ?>
            </p>

            <p>
                <strong>Supplenti:</strong>

                <?php if ($nomiSupplenti !== []): ?>

                    <?= htmlspecialchars(
                        implode(', ', $nomiSupplenti),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                <?php else: ?>

                    <em>Nessun supplente assegnato.</em>

                <?php endif; ?>
            </p>

        </section>

        <!-- Modulo di assegnazione -->

        <section class="panel content-panel">

            <h2>Assegna gli istruttori</h2>

            <?php if ($risultato !== null): ?>

                <p class="access-message <?= $risultato['esito'] === 'successo'
                    ? 'form-success'
                    : 'access-error' ?>"
                   role="<?= $risultato['esito'] === 'successo'
                    ? 'status'
                    : 'alert' ?>">

                    <?= htmlspecialchars(
                        $risultato['messaggio'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </p>

            <?php endif; ?>

            <?php if ($istruttori === []): ?>

                <p>
                    Non ci sono istruttori attivi disponibili
                    per l'assegnazione.
                </p>

            <?php else: ?>

                <form
                    class="access-form"
                    method="post"
                    action="assegnazione-istruttori.php?corso_id=<?= $corsoId ?>"
                >

                    <input
                        type="hidden"
                        name="token_csrf"
                        value="<?= htmlspecialchars(
                            $tokenCsrf,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>"
                    >

                    <div class="access-field">

                        <label for="titolare_id">
                            Istruttore titolare
                        </label>

                        <select
                            name="titolare_id"
                            id="titolare_id"
                            required
                        >

                            <option value="">
                                Seleziona un titolare
                            </option>

                            <?php foreach ($istruttori as $istruttore): ?>

                                <?php
                                $idIstruttore = (int) (
                                    $istruttore['account_id'] ?? $istruttore['id'] ?? 0
                                );

                                $stato = $statiIstruttori[$idIstruttore] ?? [
                                    'disponibile' => false,
                                    'motivo' => 'Disponibilità non verificata',
                                ];

                                $disponibile = $stato['disponibile'] === true;

                                $nomeCompleto = $istruttore['nome'] . ' ' .
                                                $istruttore['cognome'];
                                ?>

                                <option
                                    value="<?= $idIstruttore ?>"
                                    <?= (string) $idIstruttore === $titolareSelezionato
                                        ? 'selected'
                                        : '' ?>
                                    <?= !$disponibile ? 'disabled' : '' ?>
                                >
                                    <?= htmlspecialchars(
                                        $nomeCompleto,
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                    —
                                    <?= htmlspecialchars(
                                        $stato['motivo'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <fieldset>

                        <legend>Istruttori supplenti</legend>

                        <p>
                            Puoi scegliere più supplenti oppure
                            non selezionarne nessuno.
                        </p>

                        <?php foreach ($istruttori as $istruttore): ?>

                            <?php
                            $idIstruttore = (int) (
                                $istruttore['account_id'] ?? $istruttore['id'] ?? 0
                            );

                            $stato = $statiIstruttori[$idIstruttore] ?? [
                                'disponibile' => false,
                                'motivo' => 'Disponibilità non verificata',
                            ];

                            $disponibile = $stato['disponibile'] === true;
                            ?>

                            <label>

                                <input
                                    type="checkbox"
                                    name="supplenti[]"
                                    value="<?= (int) $istruttore['account_id'] ?>"
                                    <?= in_array(
                                        (string) $istruttore['account_id'],
                                        $supplentiSelezionati,
                                        true
                                    ) ? 'checked' : '' ?>
                                    <?= !$disponibile ? 'disabled' : '' ?>
                                >

                                <?= htmlspecialchars(
                                    $istruttore['nome'] . ' ' . $istruttore['cognome'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                                <span>
                                    —
                                    <?= htmlspecialchars(
                                        $stato['motivo'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </span>

                            </label>

                            <br>

                        <?php endforeach; ?>

                    </fieldset>

                    <p class="access-hint">
                        Il sistema controllerà che tutti gli istruttori
                        siano disponibili negli orari del corso e
                        non siano già impegnati in altri corsi.
                    </p>

                    <button
                        class="button primary access-action"
                        type="submit"
                    >
                        Salva assegnazioni
                    </button>

                </form>

            <?php endif; ?>

        </section>



    </div>

</main>

</body>
</html>
