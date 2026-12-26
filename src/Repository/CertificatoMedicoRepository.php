<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;

/**
 * Gestisce la persistenza dei certificati medici verificati e in attesa di verifica.
 */
class CertificatoMedicoRepository
{
    private mysqli $connessione;

    /**
     * Inizializza il repository con una connessione esistente o ne apre una nuova.
     *
     * @param ?mysqli $connessione Connessione MySQL opzionale da riutilizzare.
     */
    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * Recupera i dati essenziali di un utente tramite il suo ID.
     *
     * @param int $utenteId Identificativo dell'utente.
     * @return ?array Dati anagrafici minimi dell'utente o null se non trovato.
     */
    public function trovaUtente(int $utenteId): ?array
    {
        $risultato = $this->connessione->execute_query(
            'SELECT id, nome, cognome FROM utenti WHERE id = ?',
            [$utenteId]
        );

        return $risultato->fetch_assoc() ?: null;
    }

    /**
     * Recupera il certificato medico verificato associato a un utente.
     *
     * @param int $utenteId Identificativo dell'utente.
     * @return ?array Dati del certificato o null se non presente.
     */
    public function trovaPerUtente(int $utenteId): ?array
    {
        $risultato = $this->connessione->execute_query(
            'SELECT id, utente_id, data_scadenza, verificato_at, nome_file, updated_at
             FROM certificati_medici WHERE utente_id = ?',
            [$utenteId]
        );

        return $risultato->fetch_assoc() ?: null;
    }

    /**
     * Recupera il nome del file PDF di un certificato verificato.
     *
     * @param int $certificatoId Identificativo del certificato.
     * @return ?string Nome del file PDF o null se non trovato.
     */
    public function trovaNomeFile(int $certificatoId): ?string
    {
        $risultato = $this->connessione->execute_query(
            'SELECT nome_file FROM certificati_medici WHERE id = ?',
            [$certificatoId]
        );

        return $risultato->fetch_assoc()['nome_file'] ?? null;
    }

    /**
     * Salva o aggiorna il certificato verificato corrente e restituisce il nome del PDF precedente.
     *
     * @param int $utenteId Identificativo dell'utente.
     * @param string $scadenza Data di scadenza del certificato.
     * @param string $nomeFile Nome del nuovo file PDF salvato.
     * @return ?string Nome del file PDF precedente o null se non esisteva.
     * @throws \DomainException Se l'utente ha già un certificato in attesa di verifica.
     * @throws \Throwable Se si verifica un errore durante la transazione.
     */
    public function salvaOaggiorna(int $utenteId, string $scadenza, string $nomeFile): ?string
    {
        $this->connessione->begin_transaction();

        try {
            // Due rinnovi dello stesso iscritto devono leggere e sostituire i PDF in sequenza.
            $this->connessione->execute_query('SELECT id FROM utenti WHERE id = ? FOR UPDATE', [$utenteId]);

            if ($this->trovaInAttesaPerUtente($utenteId) !== null) {
                throw new \DomainException(
                    'Questo iscritto ha già un certificato in attesa di verifica. '
                    . 'Approvalo o rifiutalo prima di registrarne un altro.'
                );
            }

            $precedente = $this->trovaPerUtente($utenteId);

            $this->connessione->execute_query(
                'INSERT INTO certificati_medici (utente_id, data_scadenza, verificato_at, nome_file)
                 VALUES (?, ?, NOW(), ?) AS nuovo
                 ON DUPLICATE KEY UPDATE
                    data_scadenza = nuovo.data_scadenza,
                    verificato_at = nuovo.verificato_at,
                    nome_file = nuovo.nome_file',
                [$utenteId, $scadenza, $nomeFile]
            );
            $this->connessione->commit();
        } catch (\Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }

        return $precedente['nome_file'] ?? null;
    }

    /**
     * UE-51: recupera il certificato caricato dall'iscritto
     * e non ancora verificato dalla Reception.
     *
     * @param int $utenteId Identificativo dell'utente.
     * @return ?array Dati del certificato in attesa o null se assente.
     */
    public function trovaInAttesaPerUtente(int $utenteId): ?array
    {
        $risultato = $this->connessione->execute_query(
            'SELECT id, utente_id, nome_file, caricato_at
             FROM certificati_medici_in_attesa
             WHERE utente_id = ?',
            [$utenteId]
        );

        return $risultato->fetch_assoc() ?: null;
    }

    /**
     * UE-51: registra un nuovo certificato in attesa.
     * Non modifica i certificati già verificati.
     *
     * @param int $utenteId Identificativo dell'utente.
     * @param string $nomeFile Nome del file PDF caricato.
     */
    public function salvaInAttesa(
        int $utenteId,
        string $nomeFile
    ): void {
        $this->connessione->execute_query(
            'INSERT INTO certificati_medici_in_attesa
                (utente_id, nome_file)
             VALUES (?, ?)',
            [$utenteId, $nomeFile]
        );
    }

    /**
     * UE-52: restituisce tutti i certificati
     * in attesa di verifica dalla Reception.
     *
     * @return array Elenco dei certificati in attesa.
     */
    public function elencaInAttesa(): array
    {
        $risultato = $this->connessione->query(
            'SELECT
                c.id,
                c.utente_id,
                c.caricato_at,
                u.nome,
                u.cognome
            FROM certificati_medici_in_attesa c
            INNER JOIN utenti u ON u.id = c.utente_id
            ORDER BY c.caricato_at ASC, c.id ASC'
        );

        return $risultato->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * UE-52: recupera il nome del PDF
     * di un certificato in attesa di verifica.
     *
     * @param int $certificatoId Identificativo del certificato in attesa.
     * @return ?string Nome del file PDF o null se non trovato.
     */
    public function trovaNomeFileInAttesa(int $certificatoId): ?string
    {
        $risultato = $this->connessione->execute_query(
            'SELECT nome_file
             FROM certificati_medici_in_attesa
             WHERE id = ?
             LIMIT 1',
            [$certificatoId]
        );

        $riga = $risultato->fetch_assoc();

        return $riga['nome_file'] ?? null;
    }

    /**
     * UE-52: approva un certificato in attesa.
     * Salva il nuovo certificato verificato e rimuove
     * il record in attesa nella stessa transazione.
     *
     * @param int $certificatoId Identificativo del certificato in attesa.
     * @param string $scadenza Data di scadenza assegnata al certificato.
     * @return ?array Array con i nomi dei file 'precedente' e 'nuovo', oppure null se non esiste.
     * @throws \Throwable Se si verifica un errore durante la transazione.
     */
    public function approvaInAttesa(int $certificatoId, string $scadenza): ?array
    {
        $risultato = $this->connessione->execute_query(
            'SELECT utente_id
         FROM certificati_medici_in_attesa
         WHERE id = ?',
            [$certificatoId]
        );

        $riga = $risultato->fetch_assoc();

        if ($riga === null) {
            return null;
        }

        $utenteId = (int) $riga['utente_id'];

        $this->connessione->begin_transaction();

        try {
            // Blocca gli aggiornamenti concorrenti dello stesso utente.
            $this->connessione->execute_query(
                'SELECT id FROM utenti WHERE id = ? FOR UPDATE',
                [$utenteId]
            );

            $risultato = $this->connessione->execute_query(
                'SELECT nome_file
             FROM certificati_medici_in_attesa
             WHERE id = ? AND utente_id = ?
             FOR UPDATE',
                [$certificatoId, $utenteId]
            );

            $documento = $risultato->fetch_assoc();

            if ($documento === null) {
                $this->connessione->rollback();
                return null;
            }

            $precedente = $this->trovaPerUtente($utenteId);
            $nomeFile = $documento['nome_file'];

            // Registra il PDF come certificato verificato.
            $this->connessione->execute_query(
                'INSERT INTO certificati_medici
                (utente_id, data_scadenza, verificato_at, nome_file)
             VALUES (?, ?, NOW(), ?) AS nuovo
             ON DUPLICATE KEY UPDATE
                data_scadenza = nuovo.data_scadenza,
                verificato_at = nuovo.verificato_at,
                nome_file = nuovo.nome_file',
                [$utenteId, $scadenza, $nomeFile]
            );

            // Il documento non è più in attesa.
            $this->connessione->execute_query(
                'DELETE FROM certificati_medici_in_attesa
             WHERE id = ?',
                [$certificatoId]
            );

            $this->connessione->commit();

            return [
                'precedente' => $precedente['nome_file'] ?? null,
                'nuovo' => $nomeFile
            ];
        } catch (\Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }


    /**
     * UE-52: rifiuta un certificato in attesa senza modificare quello già verificato.
     *
     * @param int $certificatoId Identificativo del certificato in attesa.
     * @return ?string Nome del PDF rifiutato oppure null se non trovato.
     * @throws \Throwable Se si verifica un errore durante la transazione.
     */
    public function rifiutaInAttesa(int $certificatoId): ?string
    {
        $risultato = $this->connessione->execute_query(
            'SELECT utente_id
         FROM certificati_medici_in_attesa
         WHERE id = ?',
            [$certificatoId]
        );

        $riga = $risultato->fetch_assoc();

        if ($riga === null) {
            return null;
        }

        $utenteId = (int) $riga['utente_id'];

        $this->connessione->begin_transaction();

        try {
            // Utilizziamo lo stesso blocco dell'approvazione.
            $this->connessione->execute_query(
                'SELECT id FROM utenti WHERE id = ? FOR UPDATE',
                [$utenteId]
            );

            $risultato = $this->connessione->execute_query(
                'SELECT nome_file
             FROM certificati_medici_in_attesa
             WHERE id = ? AND utente_id = ?
             FOR UPDATE',
                [$certificatoId, $utenteId]
            );

            $documento = $risultato->fetch_assoc();

            if ($documento === null) {
                $this->connessione->rollback();
                return null;
            }

            $nomeFile = $documento['nome_file'];

            $this->connessione->execute_query(
                'DELETE FROM certificati_medici_in_attesa
             WHERE id = ? AND utente_id = ?',
                [$certificatoId, $utenteId]
            );

            $this->connessione->commit();

            return $nomeFile;
        } catch (\Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }
}
