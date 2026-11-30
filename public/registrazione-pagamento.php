<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\PagamentoController;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;

require_once dirname(__DIR__) . '/bootstrap.php';

header('Cache-Control: no-store');

$sessione = new SessioneService();
if ($sessione->getIdUtente() === null) {
    header('Location: login.php');
    exit;
}

try {
    if (!(new AutorizzazioneService())->haAccessoA(['RECEPTION', 'GESTORE'])) {
        http_response_code(403);
        exit('Accesso non autorizzato.');
    }
} catch (Throwable) {
    http_response_code(503);
    exit('Il servizio dei pagamenti non è disponibile.');
}

$metodo = $_SERVER['REQUEST_METHOD'];
if ($metodo !== 'GET' && $metodo !== 'POST') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}

$pagina = (new PagamentoController())->gestisciRichiesta($metodo, $_POST);
if ($pagina['esito'] === 'ok') {
    $_SESSION['pagamento_salvato'] = true;
    header('Location: registrazione-pagamento.php', true, 303);
    exit;
}

$salvataggioRiuscito = $metodo === 'GET' && isset($_SESSION['pagamento_salvato']);
if ($salvataggioRiuscito) {
    unset($_SESSION['pagamento_salvato']);
}

// Risposta testuale provvisoria: il modulo grafico viene aggiunto nella Fase 5.
header('Content-Type: text/plain; charset=utf-8');
echo $salvataggioRiuscito ? 'Pagamento registrato.' : $pagina['messaggio'];
foreach ($pagina['errori'] as $errore) {
    echo "\n" . $errore;
}
