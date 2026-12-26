<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use mysqli_sql_exception;

/**
 * Servizio per validare, registrare, approvare e rifiutare i certificati medici.
 */
class CertificatoMedicoService
{
    /**
     * Inizializza il servizio con il repository e l'archivio PDF dei certificati.
     *
     * @param CertificatoMedicoRepository $repository Repository dei certificati medici.
     * @param ArchivioPdfCertificati $archivio Gestore dei file PDF dei certificati.
     */
    public function __construct(
        private CertificatoMedicoRepository $repository,
        private ArchivioPdfCertificati $archivio
    ) {}

    /** Restituisce il messaggio di errore o null se la scadenza è valida. */
    public static function validaScadenza(string $scadenza, ?DateTimeImmutable $oggi = null): ?string
    {
        if (
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $scadenza, $parti)
            || !checkdate((int) $parti[2], (int) $parti[3], (int) $parti[1])
        ) {
            return 'Inserisci una data di scadenza valida.';
        }

        if (self::stato($scadenza, $oggi) === 'SCADUTO') {
            return 'Il certificato è già scaduto.';
        }

        return null;
    }

    /**
     * Determina lo stato di un certificato (ASSENTE, SCADUTO o VALIDO) rispetto alla data odierna.
     *
     * @param ?string $scadenza Data di scadenza in formato YYYY-MM-DD oppure null se assente.
     * @param ?DateTimeImmutable $oggi Data di riferimento, oppure oggi se omessa.
     * @return string Stato del certificato: ASSENTE, SCADUTO oppure VALIDO.
     */
    public static function stato(?string $scadenza, ?DateTimeImmutable $oggi = null): string
    {
        if ($scadenza === null) {
            return 'ASSENTE';
        }

        $dataOdierna = $oggi?->format('Y-m-d') ?? date('Y-m-d');

        return $scadenza < $dataOdierna ? 'SCADUTO' : 'VALIDO';
    }

    /**
     * Recupera i dati di un iscritto insieme al suo certificato medico e allo stato attuale.
     *
     * @param int $utenteId Identificativo dell'utente iscritto.
     * @return ?array Dati dell'iscritto, certificato e stato, oppure null se l'utente non esiste.
     */
    public function caricaIscritto(int $utenteId): ?array
    {
        $utente = $this->repository->trovaUtente($utenteId);
        if ($utente === null) {
            return null;
        }

        $certificato = $this->repository->trovaPerUtente($utenteId);
        if ($certificato !== null) {
            $certificato['pdf_disponibile'] = $this->archivio->percorso($certificato['nome_file']) !== null;
        }

        return [
            'utente' => $utente,
            'certificato' => $certificato,
            'stato' => self::stato($certificato['data_scadenza'] ?? null),
        ];
    }

    /**
     * Restituisce il percorso del file PDF associato a un certificato per il download.
     *
     * @param int $certificatoId Identificativo del certificato medico.
     * @return ?string Percorso completo del PDF oppure null se non disponibile.
     */
    public function percorsoDownload(int $certificatoId): ?string
    {
        return $this->archivio->percorso($this->repository->trovaNomeFile($certificatoId));
    }

    /** Restituisce il messaggio di errore o null dopo il salvataggio. */
    public function registra(int $utenteId, string $scadenza, array $pdf, bool $verificato = false): ?string
    {
        $errore = self::validaScadenza($scadenza);
        if ($errore !== null) {
            return $errore;
        }

        if (!$verificato) {
            return 'Conferma di aver verificato il certificato cartaceo.';
        }

        if ($this->repository->trovaUtente($utenteId) === null) {
            return 'Iscritto non trovato.';
        }

        if ($this->repository->trovaInAttesaPerUtente($utenteId) !== null) {
            return 'Questo iscritto ha già un certificato in attesa di verifica. '
                . 'Approvalo o rifiutalo prima di registrarne un altro.';
        }

        $nomeFile = $this->archivio->salva($pdf);
        if ($nomeFile === null) {
            return 'PDF non salvato. Verifica che il file sia un PDF di massimo 5 MB.';
        }

        try {
            $precedente = $this->repository->salvaOaggiorna(
                $utenteId,
                $scadenza,
                $nomeFile
            );
        } catch (\DomainException $errore) {
            $this->archivio->elimina($nomeFile);

            return $errore->getMessage();
        } catch (mysqli_sql_exception) {
            $this->archivio->elimina($nomeFile);

            return 'Non è stato possibile salvare il certificato.';
        }

        if ($precedente !== null && $precedente !== $nomeFile) {
            $this->archivio->elimina($precedente);
        }

        return null;
    }

    /**
     * UE-52: approva un PDF caricato dall'iscritto.
     * Restituisce null in caso di successo.
     */
    public function approvaCaricato(int $certificatoId, string $scadenza): ?string
    {
        if ($certificatoId <= 0) {
            return 'Identificativo certificato non valido.';
        }

        // validazione di UE-05.
        $errore = self::validaScadenza($scadenza);

        if ($errore !== null) {
            return $errore;
        }

        try {
            $nomeFile = $this->repository->trovaNomeFileInAttesa($certificatoId);

            if ($nomeFile === null) {
                return 'Il certificato non è più in attesa.';
            }

            // Non approviamo documenti il cui PDF è mancante.
            if ($this->archivio->percorso($nomeFile) === null) {
                return 'Il PDF del certificato non è disponibile.';
            }

            $esito = $this->repository->approvaInAttesa(
                $certificatoId,
                $scadenza
            );
        } catch (\Throwable $errore) {
            error_log('UE-52: ' . $errore->getMessage());

            return 'Impossibile approvare il certificato. '
                . 'Riprova più tardi.';
        }

        if ($esito === null) {
            return 'Il certificato non è più in attesa.';
        }

        // Elimina il vecchio PDF soltanto dopo il commit.
        if (
            $esito['precedente'] !== null &&
            $esito['precedente'] !== $esito['nuovo']
        ) {
            $this->archivio->elimina($esito['precedente']);
        }
        return null;
    }

    /**
     * UE-52: rifiuta un certificato caricato.
     * Restituisce null in caso di successo.
     */
    public function rifiutaCaricato(int $certificatoId): ?string
    {
        if ($certificatoId <= 0) {
            return 'Identificativo certificato non valido.';
        }

        try {
            $nomeFile = $this->repository
                ->rifiutaInAttesa($certificatoId);
        } catch (\Throwable $errore) {
            error_log('UE-52: ' . $errore->getMessage());

            return 'Impossibile rifiutare il certificato.';
        }

        if ($nomeFile === null) {
            return 'Il certificato non è più in attesa.';
        }

        // Elimina il PDF dopo aver aggiornato il database.
        $this->archivio->elimina($nomeFile);

        return null;
    }
}
