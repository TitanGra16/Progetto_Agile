<?php

declare(strict_types=1);

/**
 * Pagina riservata a reception e gestore per approvare o rifiutare i certificati medici in attesa.
 */

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\ArchivioPdfCertificati;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\TokenCsrf;

require_once dirname(__DIR__) . '/bootstrap.php';

header('Cache-Control: no-store');

$sessione = new SessioneService();

if ($sessione->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

// Accesso riservato alla Reception e al Gestore.
$autorizzazione = new AutorizzazioneService(
    sessione: $sessione
);

if (!$autorizzazione->haAccessoA(['RECEPTION', 'GESTORE'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

$metodo = $_SERVER['REQUEST_METHOD'];

if (!in_array($metodo, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$tokenCsrf = TokenCsrf::genera(
    $_SESSION,
    'csrf_approvazione_certificati'
);

$erroreOperazione = null;

if ($metodo === 'POST') {
    if (!TokenCsrf::valida(
        $_SESSION,
        'csrf_approvazione_certificati',
        $_POST['token_csrf'] ?? null
    )) {
        http_response_code(403);
        exit('Richiesta non valida.');
    }

    $valore = $_POST['certificato_id'] ?? null;

    $id = (is_string($valore) || is_int($valore))
        ? filter_var(
            $valore,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        )
        : false;

    $azione = $_POST['azione'] ?? null;

    if (!is_int($id) ||
        !in_array($azione, ['approva', 'rifiuta'], true)) {
        http_response_code(400);
        exit('Richiesta non valida.');
    }

    $servizio = new CertificatoMedicoService(
        new CertificatoMedicoRepository(),
        new ArchivioPdfCertificati()
    );

    if ($azione === 'approva') {
        $scadenza = is_string($_POST['scadenza'] ?? null)
            ? $_POST['scadenza']
            : '';

        $erroreOperazione = $servizio->approvaCaricato(
            $id,
            $scadenza
        );
    } else {
        $erroreOperazione = $servizio->rifiutaCaricato($id);
    }

    if ($erroreOperazione === null) {
        $_SESSION['ue52_esito'] = $azione === 'approva'
            ? 'approvato'
            : 'rifiutato';

        header('Location: certificati-in-attesa.php', true, 303);
        exit;
    }
}

$esitoOperazione = $_SESSION['ue52_esito'] ?? null;
unset($_SESSION['ue52_esito']);

// Recuperiamo tutti i certificati in attesa.
try {
    $repository = new CertificatoMedicoRepository();
    $certificatiInAttesa = $repository->elencaInAttesa();

} catch (mysqli_sql_exception $errore) {
    error_log('UE-52: ' . $errore->getMessage());

    http_response_code(503);
    exit('Impossibile recuperare i certificati in attesa.');
}

?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Certificati in attesa - FitSlot</title>

    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
</head>

<body class="member-page">

<header class="topbar">
    <a class="wordmark" href="index.php">
        FIT<span>SLOT</span>
    </a>

    <nav aria-label="Navigazione principale">
        <a href="certificati-medici.php">Certificati medici</a>

        <form class="logout-form"
              method="post" action="logout.php">
            <button type="submit">Esci</button>
        </form>
    </nav>
</header>

<main class="page-shell">

    <header class="dashboard-heading">
        <h1>Certificati <span>in attesa</span></h1>
    </header>

    <?php if ($esitoOperazione !== null): ?>
        <p class="access-message form-success" role="status">
            <?= $esitoOperazione === 'approvato'
                ? 'Certificato approvato correttamente!'
                : 'Certificato rifiutato. L’iscritto può caricarne uno nuovo.' ?>
        </p>
    <?php endif; ?>

    <?php if ($erroreOperazione !== null): ?>
        <p class="access-message access-error" role="alert">
            <?= htmlspecialchars(
                $erroreOperazione,
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </p>
    <?php endif; ?>

    <section class="panel wide-panel"
             aria-labelledby="titolo-in-attesa">

        <div class="member-certificate-heading">
            <h2 id="titolo-in-attesa">
                Certificati da verificare
            </h2>

            <span class="member-status pending">
                <?= count($certificatiInAttesa) ?> in attesa
            </span>
        </div>

        <?php if ($certificatiInAttesa === []): ?>

            <p>Non ci sono certificati da verificare.</p>

        <?php else: ?>

            <div class="result-list">

                <?php foreach ($certificatiInAttesa as $certificato): ?>

                    <article class="result-card">

                        <div class="result-card-heading">
                            <div>
                                <h3>
                                    <?= htmlspecialchars(
                                        $certificato['nome'] . ' ' .
                                        $certificato['cognome'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </h3>

                                <p>
                                    Codice iscritto:
                                    <?= (int) $certificato['utente_id'] ?>
                                </p>

                                <p>
                                    Caricato il:
                                    <?= (new DateTimeImmutable(
                                        $certificato['caricato_at']
                                    ))->format('d/m/Y H:i') ?>
                                </p>
                            </div>

                            <a class="button secondary member-action"
                               href="visualizza-certificato-in-attesa.php?id=<?= (int) $certificato['id'] ?>"
                               target="_blank"
                               rel="noopener noreferrer">
                                Visualizza PDF
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        </div>

                        <form class="access-form"
                              id="form-approva-<?= (int) $certificato['id'] ?>"
                              method="post"
                              action="certificati-in-attesa.php">

                            <input type="hidden"
                                   name="token_csrf"
                                   value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">

                            <input type="hidden"
                                   name="certificato_id"
                                   value="<?= (int) $certificato['id'] ?>">

                            <input type="hidden"
                                   name="azione"
                                   value="approva">

                            <div class="access-field">
                                <label for="scadenza-<?= (int) $certificato['id'] ?>">
                                    Data di scadenza
                                </label>

                                <input type="date"
                                       id="scadenza-<?= (int) $certificato['id'] ?>"
                                       name="scadenza"
                                       min="<?= date('Y-m-d') ?>"
                                       required>
                            </div>

                        </form>

                        <div class="certificate-review-actions">

                            <button class="button primary access-action"
                                    type="submit"
                                    form="form-approva-<?= (int) $certificato['id'] ?>">
                                Approva certificato
                            </button>

                            <form method="post"
                                  action="certificati-in-attesa.php"
                                  onsubmit="return confirm('Confermi il rifiuto del certificato?');">

                                <input type="hidden"
                                       name="token_csrf"
                                       value="<?= htmlspecialchars($tokenCsrf, ENT_QUOTES, 'UTF-8') ?>">

                                <input type="hidden"
                                       name="certificato_id"
                                       value="<?= (int) $certificato['id'] ?>">

                                <input type="hidden"
                                       name="azione"
                                       value="rifiuta">

                                <button class="button secondary member-action certificate-reject-action"
                                        type="submit">
                                    Rifiuta certificato
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
