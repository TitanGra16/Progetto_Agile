<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;
use DomainException;
use Throwable;

/**
 * Gestisce la persistenza delle fasce settimanali di disponibilità degli istruttori.
 */
class DisponibilitaIstruttoreRepository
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
     * Recupera tutte le fasce di disponibilità settimanali di un istruttore.
     *
     * @param int $accountId Identificativo dell'account istruttore.
     * @return array Elenco delle fasce ordinate per giorno e ora di inizio.
     */
    public function trovaPerAccount(int $accountId): array
    {
        $query = $this->connessione->prepare(
            'SELECT id, account_id, giorno_settimana, ora_inizio, ora_fine
             FROM disponibilita_istruttori
             WHERE account_id = ?
             ORDER BY giorno_settimana, ora_inizio'
        );
        $query->bind_param('i', $accountId);
        $query->execute();
        $risultato = $query->get_result();

        $disponibilita = [];
        while ($riga = $risultato->fetch_assoc()) {
            $disponibilita[] = [
                'id' => (int) $riga['id'],
                'account_id' => (int) $riga['account_id'],
                'giorno_settimana' => (int) $riga['giorno_settimana'],
                'ora_inizio' => $riga['ora_inizio'],
                'ora_fine' => $riga['ora_fine'],
            ];
        }

        $query->close();

        return $disponibilita;
    }

    /**
     * Calcola l'impronta SHA-256 delle fasce per il controllo delle modifiche concorrenti.
     *
     * @param array $fasce Elenco delle fasce di disponibilità.
     * @return string Hash SHA-256 che rappresenta la versione corrente.
     * @throws \JsonException Se la codifica JSON fallisce.
     */
    public static function versione(array $fasce): string
    {
        return hash('sha256', json_encode($fasce, JSON_THROW_ON_ERROR));
    }

    /**
     * Sostituisce l'intera settimana di disponibilità dell'account indicato in una transazione.
     *
     * @param int $accountId Identificativo dell'account istruttore.
     * @param array $fasce Nuove fasce di disponibilità da salvare.
     * @param string $versione Versione attesa per verificare che non ci siano modifiche concorrenti.
     * @throws DomainException Se l'account non esiste o la disponibilità è stata modificata altrove.
     * @throws Throwable Se si verifica un errore durante la transazione.
     */
    public function sostituisciSettimana(int $accountId, array $fasce, string $versione): void
    {
        $this->connessione->begin_transaction();
        try {
            $account = $this->connessione->execute_query(
                'SELECT id FROM account WHERE id = ? FOR UPDATE', [$accountId]
            )->fetch_assoc();
            if ($account === null) {
                throw new DomainException('Account non trovato.');
            }
            if (!hash_equals(self::versione($this->trovaPerAccount($accountId)), $versione)) {
                throw new DomainException('La disponibilità è cambiata in un’altra scheda. Ricarica la settimana prima di modificarla.');
            }
            $this->connessione->execute_query(
                'DELETE FROM disponibilita_istruttori WHERE account_id = ?', [$accountId]
            );
            foreach ($fasce as $fascia) {
                $this->salva($accountId, $fascia['giorno_settimana'], $fascia['ora_inizio'], $fascia['ora_fine']);
            }
            $this->connessione->commit();
        } catch (Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }

    /**
     * Restituisce una disponibilità solo se appartiene all'account indicato.
     *
     * @param int $id Identificativo della fascia di disponibilità.
     * @param int $accountId Identificativo dell'account proprietario.
     * @return ?array Dati della fascia o null se non trovata.
     */
    public function trovaPerId(int $id, int $accountId): ?array
    {
        $query = $this->connessione->prepare(
            'SELECT id, account_id, giorno_settimana, ora_inizio, ora_fine
             FROM disponibilita_istruttori
             WHERE id = ? AND account_id = ?'
        );
        $query->bind_param('ii', $id, $accountId);
        $query->execute();
        $riga = $query->get_result()->fetch_assoc();
        $query->close();

        if ($riga === null) {
            return null;
        }

        return [
            'id' => (int) $riga['id'],
            'account_id' => (int) $riga['account_id'],
            'giorno_settimana' => (int) $riga['giorno_settimana'],
            'ora_inizio' => $riga['ora_inizio'],
            'ora_fine' => $riga['ora_fine'],
        ];
    }

    /**
     * Recupera tutte le disponibilità di tutti gli istruttori con nome e cognome.
     *
     * @return array Elenco completo delle disponibilità ordinate per istruttore, giorno e orario.
     */
    public function trovaTutte(): array
    {
        $risultato = $this->connessione->query(
            'SELECT disponibilita_istruttori.id,
                    disponibilita_istruttori.account_id,
                    utenti.nome,
                    utenti.cognome,
                    disponibilita_istruttori.giorno_settimana,
                    disponibilita_istruttori.ora_inizio,
                    disponibilita_istruttori.ora_fine
             FROM disponibilita_istruttori
             JOIN utenti ON utenti.id = disponibilita_istruttori.account_id
             ORDER BY utenti.cognome, utenti.nome,
                      disponibilita_istruttori.giorno_settimana,
                      disponibilita_istruttori.ora_inizio'
        );

        $disponibilita = [];
        while ($riga = $risultato->fetch_assoc()) {
            $disponibilita[] = [
                'id' => (int) $riga['id'],
                'account_id' => (int) $riga['account_id'],
                'nome' => $riga['nome'],
                'cognome' => $riga['cognome'],
                'giorno_settimana' => (int) $riga['giorno_settimana'],
                'ora_inizio' => $riga['ora_inizio'],
                'ora_fine' => $riga['ora_fine'],
            ];
        }

        $risultato->free();

        return $disponibilita;
    }

    /**
     * Inserisce una nuova fascia di disponibilità per un istruttore.
     *
     * @param int $accountId Identificativo dell'account istruttore.
     * @param int $giornoSettimana Numero del giorno della settimana.
     * @param string $oraInizio Ora di inizio della fascia.
     * @param string $oraFine Ora di fine della fascia.
     * @return int Identificativo della fascia inserita.
     */
    public function salva(
        int $accountId,
        int $giornoSettimana,
        string $oraInizio,
        string $oraFine
    ): int {
        $query = $this->connessione->prepare(
            'INSERT INTO disponibilita_istruttori
                (account_id, giorno_settimana, ora_inizio, ora_fine)
             VALUES (?, ?, ?, ?)'
        );
        $query->bind_param('iiss', $accountId, $giornoSettimana, $oraInizio, $oraFine);
        $query->execute();
        $query->close();

        return (int) $this->connessione->insert_id;
    }

    /**
     * Aggiorna una fascia di disponibilità appartenente all'account indicato.
     *
     * @param int $id Identificativo della fascia da modificare.
     * @param int $accountId Identificativo dell'account proprietario.
     * @param int $giornoSettimana Numero del giorno della settimana.
     * @param string $oraInizio Nuova ora di inizio.
     * @param string $oraFine Nuova ora di fine.
     */
    public function aggiorna(
        int $id,
        int $accountId,
        int $giornoSettimana,
        string $oraInizio,
        string $oraFine
    ): void {
        $query = $this->connessione->prepare(
            'UPDATE disponibilita_istruttori
             SET giorno_settimana = ?, ora_inizio = ?, ora_fine = ?
             WHERE id = ? AND account_id = ?'
        );
        $query->bind_param(
            'issii',
            $giornoSettimana,
            $oraInizio,
            $oraFine,
            $id,
            $accountId
        );
        $query->execute();
        $query->close();
    }

    /**
     * Elimina una fascia di disponibilità appartenente all'account indicato.
     *
     * @param int $id Identificativo della fascia da eliminare.
     * @param int $accountId Identificativo dell'account proprietario.
     */
    public function elimina(int $id, int $accountId): void
    {
        $query = $this->connessione->prepare(
            'DELETE FROM disponibilita_istruttori
             WHERE id = ? AND account_id = ?'
        );
        $query->bind_param('ii', $id, $accountId);
        $query->execute();
        $query->close();
    }
}
