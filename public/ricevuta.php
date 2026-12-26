<?php

declare(strict_types=1);

/**
 * Pagina autenticata per visualizzare e stampare il dettaglio di una ricevuta di pagamento.
 */

use Ladythelemons\Fitslot\Controller\RicevutaController;
use Ladythelemons\Fitslot\Service\PagamentoService;

require_once dirname(__DIR__) . '/bootstrap.php';

$pagina = (new RicevutaController())->gestisciRichiesta($_SERVER['REQUEST_METHOD'], $_GET);
header('Cache-Control: no-store');
http_response_code($pagina['codice_http']);
if ($pagina['redirect'] !== null) {
    header('Location: ' . $pagina['redirect'], true, $pagina['codice_http']);
    exit;
}
if ($pagina['codice_http'] === 405) {
    header('Allow: GET');
}

$ricevuta = $pagina['ricevuta'];
if ($ricevuta !== null) {
    $dataPagamento = new DateTimeImmutable($ricevuta['data_pagamento']);
    $iscritto = $ricevuta['nome_iscritto'] . ' ' . $ricevuta['cognome_iscritto'];
    $metodo = PagamentoService::METODI[$ricevuta['metodo_pagamento']] ?? $ricevuta['metodo_pagamento'];
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ricevuta di pagamento - FitSlot</title>
    <link rel="stylesheet" href="css/portale.css">
    <link rel="stylesheet" href="css/area-iscritto.css">
    <link rel="stylesheet" href="css/ricevuta.css" media="print">
</head>
<body class="member-page">
    <header class="topbar">
        <a class="wordmark" href="index.php" aria-label="FitSlot, pagina iniziale">FIT<span>SLOT</span></a>
        <nav aria-label="Navigazione principale">
            <a href="homepage.php">Le mie aree</a>
            <form class="logout-form" method="post" action="logout.php">
                <button type="submit">Esci</button>
            </form>
        </nav>
    </header>

    <main class="page-shell">
        <header class="dashboard-heading">
            <h1>Ricevuta <span>di pagamento</span></h1>
            <?php if ($ricevuta !== null): ?>
                <button class="button primary member-action stampa-ricevuta" type="button" onclick="window.print()">Stampa ricevuta</button>
            <?php endif; ?>
        </header>

        <?php if ($ricevuta === null): ?>
            <div class="panel">
                <p role="alert"><?= htmlspecialchars($pagina['messaggio'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
            </div>
        <?php else: ?>
            <section class="panel content-panel" aria-labelledby="numero-ricevuta">
                <h2 id="numero-ricevuta">Ricevuta n. <?= (int) $ricevuta['id'] ?></h2>
                <dl class="record-details">
                    <div><dt>Iscritto</dt><dd><?= htmlspecialchars($iscritto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
                    <div><dt>Abbonamento acquistato</dt><dd><?= htmlspecialchars($ricevuta['abbonamento'] ?? '—', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
                    <div><dt>Importo pagato</dt><dd><?= number_format((float) $ricevuta['importo'], 2, ',', '.') ?> €</dd></div>
                    <div><dt>Data del pagamento</dt><dd><time datetime="<?= $dataPagamento->format('Y-m-d') ?>"><?= $dataPagamento->format('d/m/Y') ?></time></dd></div>
                    <div><dt>Metodo di pagamento</dt><dd><?= htmlspecialchars($metodo, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd></div>
                </dl>
            </section>
        <?php endif; ?>
    </main>
</body>
</html>
