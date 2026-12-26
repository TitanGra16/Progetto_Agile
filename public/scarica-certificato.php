<?php

declare(strict_types=1);

/**
 * Endpoint GET riservato a reception e gestore per scaricare il PDF di un certificato medico approvato.
 */

use Ladythelemons\Fitslot\Controller\CertificatoMedicoController;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;

header('Cache-Control: no-store');

require_once dirname(__DIR__) . '/bootstrap.php';

// UE-05: reception e gestore possono scaricare i certificati medici.
if (!(new AutorizzazioneService())->haAccessoA(['RECEPTION', 'GESTORE'])) {
    http_response_code(403);
    exit('Accesso riservato alla reception e al gestore.');
}


if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

try {
    $controller = new CertificatoMedicoController();
    $percorso = $controller->percorsoDownload($_GET['id'] ?? null);
} catch (mysqli_sql_exception) {
    http_response_code(503);
    exit('Il servizio dei certificati medici non è disponibile.');
}

$file = $percorso === null ? false : @fopen($percorso, 'rb');
if ($file === false) {
    http_response_code(404);
    exit('PDF del certificato non disponibile.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="certificato-medico.pdf"');
header('X-Content-Type-Options: nosniff');
fpassthru($file);
fclose($file);
