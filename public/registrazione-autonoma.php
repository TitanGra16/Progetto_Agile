<?php

declare(strict_types=1);

/**
 * Pagina pubblica per la registrazione autonoma di un nuovo iscritto con invio del link di attivazione.
 */

use Ladythelemons\Fitslot\Controller\RegistrazioneAutonomaController;

require_once dirname(__DIR__) . '/bootstrap.php';
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

$controllore = new RegistrazioneAutonomaController();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION['risultato_registrazione_autonoma'] = $controllore->gestisciRichiesta('POST', $_POST, $_SESSION);
    header('Location: registrazione-autonoma.php', true, 303);
    exit;
}

$pagina = $controllore->gestisciRichiesta('GET', [], $_SESSION);
if (isset($_SESSION['risultato_registrazione_autonoma'])) {
    $pagina = $_SESSION['risultato_registrazione_autonoma'];
    unset($_SESSION['risultato_registrazione_autonoma']);
}
$dati = $pagina['dati'];
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registrazione autonoma - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/accesso.css">
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
    </header>

    <main class="page-shell">
        <header class="dashboard-heading">
            <h1>Registrazione <span>autonoma</span></h1>
        </header>

        <section class="panel" aria-label="Modulo di registrazione">
            <p class="access-hint">Tutti i campi sono obbligatori.</p>

            <?php if ($pagina['esito'] === 'registrato'): ?>
                <p class="access-message form-success" role="status">
                    <?= htmlspecialchars($pagina['messaggio'], ENT_QUOTES, 'UTF-8') ?>
                    Codice iscritto <strong><?= (int) $pagina['codice_iscritto'] ?></strong>
                </p>
                <?php if ($pagina['attivazione'] !== null): ?>
                    <p class="access-message <?= $pagina['attivazione']['esito'] === 'inviata' ? 'form-success' : 'access-error' ?>"
                       role="<?= $pagina['attivazione']['esito'] === 'inviata' ? 'status' : 'alert' ?>">
                        <?= htmlspecialchars($pagina['attivazione']['messaggio'], ENT_QUOTES, 'UTF-8') ?>
                        <?php if ($pagina['attivazione']['esito'] !== 'inviata'): ?>
                            <a href="richiesta-attivazione.php">Richiedi un nuovo link</a>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            <?php elseif ($pagina['messaggio'] !== ''): ?>
                <p class="access-message access-error" role="alert"><?= htmlspecialchars($pagina['messaggio'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form class="access-form two-column-form" method="post" action="registrazione-autonoma.php">
                <input type="hidden" name="token" value="<?= htmlspecialchars($pagina['token'], ENT_QUOTES, 'UTF-8') ?>">

                <div class="access-field">
                    <label for="nome">Nome</label>
                    <input id="nome" name="nome" type="text" maxlength="100"
                           value="<?= htmlspecialchars($dati['nome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                </div>

                <div class="access-field">
                    <label for="cognome">Cognome</label>
                    <input id="cognome" name="cognome" type="text" maxlength="100"
                           value="<?= htmlspecialchars($dati['cognome'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                </div>

                <div class="access-field">
                    <label for="data_nascita">Data di nascita</label>
                    <input id="data_nascita" name="data_nascita" type="date" max="<?= date('Y-m-d') ?>"
                           value="<?= htmlspecialchars($dati['data_nascita'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                </div>

                <div class="access-field">
                    <label for="recapito">Telefono</label>
                    <input id="recapito" name="recapito" type="tel" maxlength="190"
                           value="<?= htmlspecialchars($dati['recapito'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                </div>

                <div class="access-field form-wide">
                    <label for="email">Indirizzo email</label>
                    <input id="email" name="email" type="email" maxlength="255"
                           value="<?= htmlspecialchars($dati['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" required>
                </div>

                <div class="form-actions form-wide">
                    <button class="button primary access-action" type="submit">
                        Conferma registrazione
                    </button>
                </div>
            </form>

            <div class="access-footer">
                <p>Hai già un account? <a href="login.php">Accedi</a></p>
                <p><a href="index.php">Torna alla pagina iniziale</a></p>
            </div>
        </section>
    </main>
</body>
</html>
