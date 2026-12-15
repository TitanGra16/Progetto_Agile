<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;
use DomainException;
use Throwable;

class DisponibilitaIstruttoreRepository
{
    private mysqli $connessione;

    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * @return list<array{id: int, account_id: int, giorno_settimana: int, ora_inizio: string, ora_fine: string}>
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

    public static function versione(array $fasce): string
    {
        return hash('sha256', json_encode($fasce, JSON_THROW_ON_ERROR));
    }

    /** Sostituisce solo la settimana dell'account indicato, in una transazione. */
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
     * @return array{id: int, account_id: int, giorno_settimana: int, ora_inizio: string, ora_fine: string}|null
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
     * @return list<array{id: int, account_id: int, nome: string, cognome: string, giorno_settimana: int, ora_inizio: string, ora_fine: string}>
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
