<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use DomainException;
use mysqli;
use Throwable;

/**
 * Gestisce l'assegnazione degli istruttori titolari e supplenti ai corsi.
 */
class AssegnazioneIstruttoriRepository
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
     * Recupera gli account attivi con ruolo ISTRUTTORE.
     *
     * @return array Elenco degli istruttori attivi.
     */
    public function elencaIstruttori(): array
    {
        $risultato = $this->connessione->query(
            "SELECT a.id AS account_id, u.nome, u.cognome
             FROM account a
             JOIN utenti u ON u.id = a.id
             JOIN account_ruoli ar ON ar.account_id = a.id
             JOIN ruoli r ON r.id = ar.ruolo_id
             WHERE r.nome = 'ISTRUTTORE'
               AND a.stato = 'ACTIVE'
             ORDER BY u.cognome, u.nome"
        );

        $istruttori = [];

        while ($riga = $risultato->fetch_assoc()) {
            $istruttori[] = [
                'account_id' => (int) $riga['account_id'],
                'nome' => $riga['nome'],
                'cognome' => $riga['cognome'],
            ];
        }

        $risultato->free();

        return $istruttori;
    }

    /**
     * Recupera il titolare e i supplenti assegnati a un corso.
     *
     * @param int $corsoId Identificativo del corso.
     * @return array Elenco delle assegnazioni del corso.
     */
    public function elencaPerCorso(int $corsoId): array
    {
        $risultato = $this->connessione->execute_query(
            "SELECT ci.account_id, ci.ruolo, u.nome, u.cognome
             FROM corsi_istruttori ci
             JOIN utenti u ON u.id = ci.account_id
             WHERE ci.corso_id = ?
             ORDER BY
                CASE WHEN ci.ruolo = 'TITOLARE' THEN 0 ELSE 1 END,
                u.cognome, u.nome",
            [$corsoId]
        );

        $assegnazioni = [];

        while ($riga = $risultato->fetch_assoc()) {
            $assegnazioni[] = [
                'account_id' => (int) $riga['account_id'],
                'ruolo' => $riga['ruolo'],
                'nome' => $riga['nome'],
                'cognome' => $riga['cognome'],
            ];
        }

        $risultato->free();

        return $assegnazioni;
    }

    /**
     * Sostituisce le assegnazioni di un corso.
     * L'operazione è atomica: se qualcosa fallisce,
     * le assegnazioni precedenti vengono conservate.
     *
     * @param int $corsoId Identificativo del corso.
     * @param int $titolareId Identificativo dell'istruttore titolare.
     * @param int[] $supplentiIds Elenco degli identificativi degli istruttori supplenti.
     * @throws DomainException Se il corso non esiste o c'è un conflitto di orario.
     * @throws Throwable Se si verifica un errore durante la transazione.
     */
    public function salva(
        int $corsoId,
        int $titolareId,
        array $supplentiIds
    ): void {
        $this->connessione->begin_transaction();

        try {
            $risultato = $this->connessione->execute_query(
                'SELECT id FROM corsi WHERE id = ? FOR UPDATE',
                [$corsoId]
            );

            $corsoEsistente = $risultato->num_rows > 0;
            $risultato->free();

            if (!$corsoEsistente) {
                throw new DomainException('Corso non trovato.');
            }

            // Controlla che gli istruttori non siano già impegnati
            // in altri corsi con orari sovrapposti.
            $this->verificaConflitti(
                $corsoId,
                array_merge([$titolareId], $supplentiIds)
            );

            $this->connessione->execute_query(
                'DELETE FROM corsi_istruttori WHERE corso_id = ?',
                [$corsoId]
            );

            $this->connessione->execute_query(
                'INSERT INTO corsi_istruttori
                    (corso_id, account_id, ruolo)
                 VALUES (?, ?, ?)',
                [$corsoId, $titolareId, 'TITOLARE']
            );

            foreach ($supplentiIds as $supplenteId) {
                $this->connessione->execute_query(
                    'INSERT INTO corsi_istruttori
                        (corso_id, account_id, ruolo)
                     VALUES (?, ?, ?)',
                    [$corsoId, $supplenteId, 'SUPPLENTE']
                );
            }

            $this->connessione->commit();

        } catch (Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }

    /**
     * Verifica che gli istruttori selezionati non siano già assegnati
     * ad altri corsi negli stessi giorni e negli stessi orari.
     *
     * @param int $corsoId Identificativo del corso da assegnare.
     * @param int[] $accountIds Identificativi degli istruttori da controllare.
     * @throws DomainException Se almeno un istruttore è già occupato nello stesso giorno e orario.
     */
    private function verificaConflitti(
        int $corsoId,
        array $accountIds
    ): void {
        $accountIds = array_values(array_unique($accountIds));
        sort($accountIds, SORT_NUMERIC);

        // Blocca gli account selezionati per evitare
        // assegnazioni contemporanee in transazioni diverse.
        foreach ($accountIds as $accountId) {
            $blocco = $this->connessione->execute_query(
                'SELECT id FROM account WHERE id = ? FOR UPDATE',
                [$accountId]
            );

            $blocco->free();
        }

        $segnaposto = implode(
            ', ',
            array_fill(0, count($accountIds), '?')
        );

        $sql = "
            SELECT 1
            FROM corsi_istruttori ci

            JOIN corsi altro
                ON altro.id = ci.corso_id

            JOIN corsi_giorni altri_giorni
                ON altri_giorni.corso_id = altro.id

            JOIN corsi attuale
                ON attuale.id = ?

            JOIN corsi_giorni giorni_attuali
                ON giorni_attuali.corso_id = attuale.id

            WHERE ci.account_id IN ($segnaposto)

              AND ci.corso_id <> ?

              AND altro.ora_inizio < attuale.ora_fine
              AND altro.ora_fine > attuale.ora_inizio

              AND (
                  (altri_giorni.lunedi = 1
                   AND giorni_attuali.lunedi = 1)

                  OR (altri_giorni.martedi = 1
                      AND giorni_attuali.martedi = 1)

                  OR (altri_giorni.mercoledi = 1
                      AND giorni_attuali.mercoledi = 1)

                  OR (altri_giorni.giovedi = 1
                      AND giorni_attuali.giovedi = 1)

                  OR (altri_giorni.venerdi = 1
                      AND giorni_attuali.venerdi = 1)

                  OR (altri_giorni.sabato = 1
                      AND giorni_attuali.sabato = 1)

                  OR (altri_giorni.domenica = 1
                      AND giorni_attuali.domenica = 1)
              )

            LIMIT 1
        ";

        $parametri = [
            $corsoId,
            ...$accountIds,
            $corsoId,
        ];

        $risultato = $this->connessione->execute_query(
            $sql,
            $parametri
        );

        $conflitto = $risultato->num_rows > 0;
        $risultato->free();

        if ($conflitto) {
            throw new DomainException(
                'Uno degli istruttori è già assegnato a un altro corso nello stesso giorno e orario.'
            );
        }
    }
}
