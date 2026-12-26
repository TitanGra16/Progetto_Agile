<?php

declare(strict_types=1);

/**
 * Endpoint GET riservato a reception e gestore per aprire inline nel browser il PDF di un certificato in attesa.
 */

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\ArchivioPdfCertificati;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;

require_once dirname(__DIR__) . '/bootstrap.php';

header('Cache-Control: no-store');

// Solo Reception e Gestore possono vedere il PDF.
if (!(new AutorizzazioneService())->haAccessoA(['RECEPTION', 'GESTORE'])) {
    http_response_code(403);
    exit('Accesso non autorizzato.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

// Controlliamo che l'ID del certificato sia valido.
$valore = $_GET['id'] ?? null;

$id = (is_string($valore) || is_int($valore))
    ? filter_var(
        $valore,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    )
    : false;

if (!is_int($id)) {
    http_response_code(400);
    exit('Identificativo certificato non valido.');
}

try {
    $repository = new CertificatoMedicoRepository();

    $nomeFile = $repository->trovaNomeFileInAttesa($id);

    $archivio = new ArchivioPdfCertificati();
    $percorso = $archivio->percorso($nomeFile);
} catch (mysqli_sql_exception $errore) {
    error_log('UE-52: ' . $errore->getMessage());

    http_response_code(503);
    exit('Servizio temporaneamente non disponibile.');
}

$file = $percorso === null ? false : @fopen($percorso, 'rb');

if ($file === false) {
    http_response_code(404);
    exit('PDF del certificato non disponibile.');
}

// Mostriamo il documento direttamente nel browser.
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="certificato-in-attesa.pdf"');
header('X-Content-Type-Options: nosniff');

fpassthru($file);
fclose($file);
