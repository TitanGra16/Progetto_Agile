<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\ArchivioPdfCertificati;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;

/** Gestisce caricamento, visualizzazione e download dei certificati medici degli iscritti. */
class CertificatoMedicoController
{
    private CertificatoMedicoService $servizio;

    /**
     * Inizializza il controller con il servizio per la gestione dei certificati medici.
     */
    public function __construct()
    {
        $this->servizio = new CertificatoMedicoService(
            new CertificatoMedicoRepository(),
            new ArchivioPdfCertificati()
        );
    }

    /**
     * Gestisce la visualizzazione e il salvataggio del certificato medico di un iscritto.
     *
     * @param string $metodo Metodo HTTP della richiesta.
     * @param array $parametri Parametri della richiesta (es. utente_id, scadenza, verificato).
     * @param array $file Dati del file caricato, se presente.
     * @return array Dati dell'iscritto, eventuali errori e stato del salvataggio.
     */
    public function gestisciRichiesta(string $metodo, array $parametri, array $file = []): array
    {
        $idRichiesto = $parametri['utente_id'] ?? null;
        $utenteId = self::leggiId($idRichiesto);
        $pagina = ['utente_id' => $utenteId, 'dati' => null, 'errore' => null, 'salvato' => false];

        if ($utenteId === null) {
            $pagina['errore'] = $metodo === 'GET' && $idRichiesto === null
                ? null
                : 'Inserisci un identificativo iscritto valido.';
            return $pagina;
        }

        if ($metodo === 'POST') {
            $scadenza = $parametri['scadenza'] ?? '';
            $pagina['errore'] = $this->servizio->registra(
                $utenteId,
                is_string($scadenza) ? $scadenza : '',
                $file,
                ($parametri['verificato'] ?? null) === '1'
            );

            if ($pagina['errore'] === null) {
                $pagina['salvato'] = true;
                return $pagina;
            }
        }

        $pagina['dati'] = $this->servizio->caricaIscritto($utenteId);
        if ($pagina['dati'] === null) {
            $pagina['errore'] ??= 'Iscritto non trovato.';
        }

        return $pagina;
    }

    /**
     * Restituisce il percorso del file PDF del certificato medico da scaricare.
     *
     * @param mixed $id Identificativo del certificato medico.
     * @return ?string Percorso del file PDF, oppure null se non valido o non trovato.
     */
    public function percorsoDownload(mixed $id): ?string
    {
        $certificatoId = self::leggiId($id);

        return $certificatoId === null ? null : $this->servizio->percorsoDownload($certificatoId);
    }

    /**
     * Converte e valida un valore come identificativo numerico positivo.
     *
     * @param mixed $valore Valore da convertire in identificativo.
     * @return ?int Identificativo intero positivo, oppure null se non valido.
     */
    private static function leggiId(mixed $valore): ?int
    {
        $id = filter_var($valore, FILTER_VALIDATE_INT);

        return $id > 0 ? $id : null;
    }
}
