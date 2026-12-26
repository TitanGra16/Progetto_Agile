<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\DataModel\Utente;
use mysqli;

/**
 * Gestisce la persistenza e la ricerca dei dati anagrafici degli utenti e degli iscritti.
 */
class UtenteRepository
{
    private mysqli $connessione;
    private bool $gestisceTransazione;

    /**
     * Crea il repository con una connessione esistente o ne apre una nuova.
     *
     * @param ?mysqli $connessione Connessione da riutilizzare, se disponibile.
     * @param bool $gestisceTransazione Se true, il repository apre e chiude le proprie transazioni.
     */
    public function __construct(
        ?mysqli $connessione = null,
        bool $gestisceTransazione = true
    ) {
        if ($connessione === null) {
            $connessione = Database::connetti();
        }
        $this->connessione = $connessione;
        $this->gestisceTransazione = $gestisceTransazione;
    }

    /**
     * Salva un utente nella tabella utenti.
     *
     * @param Utente $utente Utente da inserire.
     * @return int Identificativo assegnato da MySQL.
     *
     * @throws \mysqli_sql_exception Se l'inserimento fallisce.
     */
    public function salva(Utente $utente): int
    {
        $nome = $utente->getNome();
        $cognome = $utente->getCognome();
        $dataNascita = $utente->getDataNascita();
        $recapito = $utente->getRecapito();
        $email = $utente->getEmail();

        $nome = $this->connessione->real_escape_string($nome);
        $cognome = $this->connessione->real_escape_string($cognome);
        $dataNascita = $this->connessione->real_escape_string($dataNascita);
        $recapito = $this->connessione->real_escape_string($recapito);
        $email = $email === null
            ? 'NULL'
            : '"' . $this->connessione->real_escape_string($email) . '"';

        $this->connessione->query(
            'INSERT INTO utenti (nome, cognome, data_nascita, recapito, email)
             VALUES ("' . $nome . '", "' . $cognome . '", "' . $dataNascita . '",
                     "' . $recapito . '", ' . $email . ')'
        );

        return (int) $this->connessione->insert_id;
    }

    /**
     * Verifica se esiste un utente con gli stessi dati identificativi.
     *
     * @param string $nome Nome dell'utente.
     * @param string $cognome Cognome dell'utente.
     * @param string $dataNascita Data di nascita dell'utente.
     * @return bool True se viene trovato un possibile duplicato.
     *
     * @throws \mysqli_sql_exception Se la query fallisce.
     */
    public function esistePotenzialeDuplicato(string $nome, string $cognome, string $dataNascita): bool
    {
        $nome = $this->connessione->real_escape_string($nome);
        $cognome = $this->connessione->real_escape_string($cognome);
        $dataNascita = $this->connessione->real_escape_string($dataNascita);

        $risultato = $this->connessione->query(
            'SELECT id FROM utenti
             WHERE nome = "' . $nome . '"
             AND cognome = "' . $cognome . '"
             AND data_nascita = "' . $dataNascita . '"
             LIMIT 1'
        );

        return $risultato->num_rows > 0;
    }

    /**
     * Verifica se l'indirizzo email è già registrato.
     *
     * @param string $email Indirizzo email da verificare.
     * @return bool True se l'email è già presente, false altrimenti.
     */
    public function esisteEmail(string $email): bool
    {
        $email = $this->connessione->real_escape_string($email);
        $risultato = $this->connessione->query(
            'SELECT id FROM utenti WHERE email = "' . $email . '" LIMIT 1'
        );

        return $risultato->num_rows > 0;
    }
    
    /**
     * Recupera id ed email di un utente a partire dal suo indirizzo email.
     *
     * @param string $email Indirizzo email da cercare.
     * @return ?array Dati trovati o null se inesistente.
     */
    public function trovaPerEmail(string $email): ?array
    {
        $email = $this->connessione->real_escape_string($email);
        $risultato = $this->connessione->query(
            'SELECT id, email FROM utenti WHERE email = "' . $email . '" LIMIT 1'
        );

        $utente = $risultato->fetch_assoc();

        return $utente ?: null;
    }
    /**
     * Cerca gli utenti che corrispondono al termine di ricerca.
     *
     * @param string $termine Termine di ricerca (nome, cognome o codice).
     * @param bool $soloIscritti Se true, limita i risultati agli utenti con ruolo ISCRITTO.
     * @return Utente[] Array di oggetti Utente corrispondenti al termine di ricerca.
     *
     * @throws \mysqli_sql_exception Se la query fallisce.
     */
    public function cerca(string $termine, bool $soloIscritti = false): array {
        // Rimuove eventuali spazi bianchi all'inizio e alla fine del termine di ricerca
        $termine = trim($termine);
        $termineRicerca ='%' . $termine . '%';
        $codice = 0;
        if (ctype_digit($termine)) {
            $codice = (int) $termine;
        }

        // La ricerca distingue gli accenti ma non distingue maiuscole e minuscole.
        $sql =
            'SELECT id, nome, cognome, data_nascita, recapito, email
             FROM utenti
             WHERE (nome COLLATE utf8mb4_0900_as_ci LIKE ?
                OR cognome COLLATE utf8mb4_0900_as_ci LIKE ?
                OR CONCAT(nome, " ", cognome) COLLATE utf8mb4_0900_as_ci LIKE ?
                OR id = ?)';

        if ($soloIscritti) {
            $sql .=
                ' AND EXISTS (
                    SELECT 1
                    FROM account_ruoli
                    JOIN ruoli ON ruoli.id = account_ruoli.ruolo_id
                    WHERE account_ruoli.account_id = utenti.id
                      AND ruoli.nome = ?
                )';
        }

        $sql .= ' ORDER BY cognome, nome, id';
        $query = $this->connessione->prepare($sql);
        if ($soloIscritti) {
            $ruolo = 'ISCRITTO';
            $query->bind_param('sssis', $termineRicerca, $termineRicerca, $termineRicerca, $codice, $ruolo);
        } else {
            $query->bind_param('sssi', $termineRicerca, $termineRicerca, $termineRicerca, $codice);
        }
        $query->execute();
        $query->bind_result($id, $nome, $cognome, $dataNascita, $recapito, $email);

        $utenti = [];
        while ($query->fetch()) {
            $utenti[] = new Utente(
                (int) $id,
                $nome,
                $cognome,
                $dataNascita,
                $recapito,
                $email
            );
        }
        $query->close();

        return $utenti;
    }
    /**
     * Restituisce lo stato dell'iscritto associato all'ID fornito.
     *
     * @param int $id ID dell'iscritto.
     * @return string Stato dell'account (PENDING se non ancora presente).
     */
    public function getStatoIscritto(int $id): string
    {
        $query = $this->connessione->prepare(
            'SELECT COALESCE(account.stato, \'PENDING\')
             FROM utenti
             LEFT JOIN account ON account.id = utenti.id
             WHERE utenti.id = ?
             LIMIT 1'
        );
        $query->bind_param('i', $id);
        $query->execute();
        $query->bind_result($stato);
        $query->fetch();
        $query->close();

        return $stato;
    }

    /**
     * Recupera nome, cognome, email e recapito di un utente tramite ID.
     * Con $blocca = true serve una transazione già aperta sulla stessa connessione.
     *
     * @param int $id Identificativo dell'utente.
     * @param bool $blocca Se true, acquisisce un blocco in scrittura sulla riga.
     * @return ?array Dati dell'utente o null se non trovato.
     */
    public function trovaPerId(int $id, bool $blocca = false): ?array
    {
        $sql = 'SELECT nome, cognome, email, recapito FROM utenti WHERE id = ? LIMIT 1';
        if ($blocca) {
            $sql .= ' FOR UPDATE';
        }
        $query = $this->connessione->prepare($sql);

        $query->bind_param('i', $id);
        $query->execute();

        $risultato = $query->get_result();
        $utente = $risultato->fetch_assoc();

        $query->close();

        return $utente ?: null;
    }
    

    /**
     * Recupera i dati anagrafici di un utente con ruolo ISCRITTO.
     * Con $blocca = true è necessaria una transazione già aperta.
     *
     * @param int $id Identificativo dell'iscritto.
     * @param bool $blocca Se true, acquisisce un blocco in scrittura sulla riga.
     * @return ?array Dati anagrafici dell'iscritto o null se non trovato.
     */
    public function trovaAnagraficaIscrittoPerId(
        int $id,
        bool $blocca = false
    ): ?array {
        $sql = "
            SELECT
                u.id,
                u.nome,
                u.cognome,
                u.data_nascita,
                u.recapito,
                u.email
            FROM utenti u
            WHERE u.id = ?
              AND (
                  NOT EXISTS (
                      SELECT 1
                      FROM account a
                      WHERE a.id = u.id
                  )
                  OR EXISTS (
                      SELECT 1
                      FROM account_ruoli ar
                      INNER JOIN ruoli r ON r.id = ar.ruolo_id
                      WHERE ar.account_id = u.id
                        AND r.nome = 'ISCRITTO'
                  )
              )
        ";

        if ($blocca) {
            $sql .= ' FOR UPDATE';
        }

        $query = $this->connessione->prepare($sql);
        $query->bind_param('i', $id);
        $query->execute();

        $risultato = $query->get_result();
        $iscritto = $risultato->fetch_assoc();

        $query->close();

        return $iscritto ?: null;
    }

    /**
     * Aggiorna i dati anagrafici di un utente con ruolo ISCRITTO.
     * I dati devono essere già stati validati dal Service.
     *
     * @param int $id Identificativo dell'iscritto.
     * @param array $dati Nuovi dati anagrafici (nome, cognome, data_nascita, recapito, email).
     * @throws \Throwable Se si verifica un errore durante la transazione.
     */
    public function aggiornaAnagraficaIscritto(int $id, array $dati): void
    {
        if ($this->gestisceTransazione) {
            $this->connessione->begin_transaction();
        }

        try {
            // Blocchiamo l'iscritto mentre controlliamo e aggiorniamo i dati.
            $precedente = $this->trovaAnagraficaIscrittoPerId(
                $id,
                true
            );

            if ($precedente === null) {
                if ($this->gestisceTransazione) {
                    $this->connessione->commit();
                }

                return;
            }

            // Verifichiamo se l'indirizzo email è cambiato realmente.
            $emailModificata = (
                $precedente['email'] !== $dati['email']
            );

            // Aggiorniamo i dati anagrafici.
            $this->connessione->execute_query(
                "UPDATE utenti
                 SET nome = ?,
                     cognome = ?,
                     data_nascita = ?,
                     recapito = ?,
                     email = ?
                 WHERE id = ?
                   AND (
                       NOT EXISTS (
                           SELECT 1
                           FROM account a
                           WHERE a.id = utenti.id
                       )
                       OR EXISTS (
                           SELECT 1
                           FROM account_ruoli ar
                           INNER JOIN ruoli r ON r.id = ar.ruolo_id
                           WHERE ar.account_id = utenti.id
                             AND r.nome = 'ISCRITTO'
                       )
                   )",
                [
                    $dati['nome'],
                    $dati['cognome'],
                    $dati['data_nascita'],
                    $dati['recapito'],
                    $dati['email'],
                    $id,
                ]
            );

            // Se cambia l'email di un account in attesa,
            // il precedente link di attivazione non deve più funzionare.
            if ($emailModificata) {
                $this->connessione->execute_query(
                    "UPDATE account
                     SET activation_token_hash = NULL,
                         activation_expires_at = NULL
                     WHERE id = ?
                       AND stato = 'PENDING'",
                    [$id]
                );
            }

            // Entrambe le modifiche vengono salvate insieme.
            if ($this->gestisceTransazione) {
                $this->connessione->commit();
            }

        } catch (\Throwable $errore) {
            // Se qualcosa fallisce, annulliamo tutta l'operazione.
            if ($this->gestisceTransazione) {
                $this->connessione->rollback();
            }

            throw $errore;
        }
    }

    /**
     * Aggiorna l'indirizzo email dell'utente identificato dall'ID.
     *
     * @param int $idUtente Identificativo dell'utente.
     * @param string $nuovaEmail Nuovo indirizzo email.
     */
    public function aggiornaEmail(int $idUtente, string $nuovaEmail): void
    {
        $query = $this->connessione->prepare(
            'UPDATE utenti
             SET email = ?
             WHERE id = ?'
        );

        $query->bind_param('si', $nuovaEmail, $idUtente);
        $query->execute();
        $query->close();
    }

    /**
     * Aggiorna il recapito dell'utente identificato dall'ID.
     *
     * @param int $idUtente Identificativo dell'utente.
     * @param string $recapito Nuovo recapito.
     */
    public function aggiornaRecapito(int $idUtente, string $recapito): void
    {
        $query = $this->connessione->prepare(
            'UPDATE utenti SET recapito = ? WHERE id = ?'
        );

        $query->bind_param('si', $recapito, $idUtente);
        $query->execute();
        $query->close();
    }

}
