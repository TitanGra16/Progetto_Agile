<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;

/**
 * Gestisce la persistenza degli account di accesso e dei relativi ruoli.
 */
class AccountRepository
{
    private ?mysqli $connessione;

    /**
     * Inizializza il repository con una connessione opzionale.
     *
     * @param ?mysqli $connessione Connessione MySQL da riutilizzare, se fornita.
     */
    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione;
    }

    /**
     * Recupera un account a partire dall'indirizzo email dell'utente associato.
     *
     * @param string $email Indirizzo email dell'utente.
     * @return ?array Dati dell'account o null se non trovato.
     */
    public function trovaPerEmail(string $email): ?array
    {
        // Usa la connessione ricevuta, oppure ne crea una nuova
        $connessione = $this->connessione ?? Database::connetti();

        $sql = "SELECT account.id, account.password_hash, account.stato
                FROM account
                JOIN utenti ON account.id = utenti.id
                WHERE utenti.email = ?";

        $query = $connessione->prepare($sql);
        $query->bind_param("s", $email);
        $query->execute();
        $risultato = $query->get_result();
        $account = $risultato->fetch_assoc();
        $query->close();

        // Chiude la connessione solo se l'ha creata il Repository
        if ($this->connessione === null) {
            $connessione->close();
        }

        return $account;
    }

    /**
     * Restituisce i ruoli assegnati a un account.
     *
     * @param int $idAccount Identificativo dell'account.
     * @return string[] Nomi dei ruoli assegnati all'account.
     */
    public function trovaRuoli(int $idAccount): array
    {
        $connessione = $this->connessione ?? Database::connetti();

        $query = $connessione->prepare(
            'SELECT ruoli.nome
             FROM account_ruoli
             JOIN ruoli ON ruoli.id = account_ruoli.ruolo_id
             WHERE account_ruoli.account_id = ?
             ORDER BY ruoli.id'
        );
        $query->bind_param('i', $idAccount);
        $query->execute();
        $query->bind_result($nomeRuolo);

        $ruoli = [];
        while ($query->fetch()) {
            $ruoli[] = $nomeRuolo;
        }

        $query->close();

        if ($this->connessione === null) {
            $connessione->close();
        }

        return $ruoli;
    }

    /**
     * Crea o aggiorna un account in stato PENDING con token di attivazione e ruolo ISCRITTO.
     *
     * @param int $idUtente Identificativo dell'utente.
     * @param string $tokenHash Hash del token di attivazione.
     * @param string $scadenza Data e ora di scadenza del token.
     */
    public function creaInAttesa(
        int $idUtente,
        string $tokenHash,
        string $scadenza
    ): void {
        $connessione = $this->connessione ?? Database::connetti();

        $query = $connessione->prepare(
            'INSERT INTO account
                (id, password_hash, stato, activation_token_hash, activation_expires_at)
             VALUES (?, NULL, \'PENDING\', ?, ?)
             ON DUPLICATE KEY UPDATE
                activation_token_hash = IF(stato = \'PENDING\', VALUES(activation_token_hash), activation_token_hash),
                activation_expires_at = IF(stato = \'PENDING\', VALUES(activation_expires_at), activation_expires_at)'
        );
        $query->bind_param('iss', $idUtente, $tokenHash, $scadenza);
        $query->execute();
        $query->close();

        // Ogni account creato dal flusso di attivazione parte come iscritto.
        $queryRuolo = $connessione->prepare(
            "INSERT IGNORE INTO account_ruoli (account_id, ruolo_id)
             SELECT ?, ruoli.id
             FROM ruoli
             WHERE ruoli.nome = 'ISCRITTO'"
        );
        $queryRuolo->bind_param('i', $idUtente);
        $queryRuolo->execute();
        $queryRuolo->close();

        if ($this->connessione === null) {
            $connessione->close();
        }
    }

    /**
     * Cerca un account tramite l'hash del token di attivazione.
     *
     * @param string $tokenHash Hash del token di attivazione.
     * @return ?array Dati dell'account o null se non trovato.
     */
    public function trovaPerToken(string $tokenHash): ?array
    {
        $connessione = $this->connessione ?? Database::connetti();

        $query = $connessione->prepare(
            'SELECT id, activation_expires_at, activated_at, stato
             FROM account
             WHERE activation_token_hash = ?'
        );
        $query->bind_param('s', $tokenHash);
        $query->execute();
        $risultato = $query->get_result();
        $account = $risultato->fetch_assoc();
        $query->close();

        if ($this->connessione === null) {
            $connessione->close();
        }

        return $account ?: null;
    }

    /**
     * Attiva un account impostando la password e invalidando il token di attivazione.
     *
     * @param int $idAccount Identificativo dell'account da attivare.
     * @param string $passwordHash Hash della nuova password.
     */
    public function attiva(int $idAccount, string $passwordHash): void
    {
        $connessione = $this->connessione ?? Database::connetti();

        $query = $connessione->prepare(
            'UPDATE account
             SET password_hash = ?,
                 stato = \'ACTIVE\',
                 activation_token_hash = NULL,
                 activation_expires_at = NULL,
                 activated_at = CURRENT_TIMESTAMP
             WHERE id = ?'
        );
        $query->bind_param('si', $passwordHash, $idAccount);
        $query->execute();
        $query->close();

        if ($this->connessione === null) {
            $connessione->close();
        }
    }

/**
 * Recupera un account tramite il suo identificativo.
 *
 * @param int $idUtente Identificativo dell'account/utente.
 * @return ?array Dati dell'account o null se non trovato.
 */
public function trovaPerId(int $idUtente): ?array
{
    $connessione = $this->connessione ?? Database::connetti();

    $query = $connessione->prepare(
        'SELECT id, password_hash, stato
         FROM account
         WHERE id = ?
         LIMIT 1'
    );

    $query->bind_param('i', $idUtente);
    $query->execute();

    $risultato = $query->get_result();
    $account = $risultato->fetch_assoc();

    $query->close();

    if ($this->connessione === null) {
        $connessione->close();
    }

    return $account ?: null;
}


/**
 * Aggiorna la password di un account attivo.
 *
 * @param int $idUtente Identificativo dell'account/utente.
 * @param string $nuovoHash Nuovo hash della password.
 */
public function aggiornaPassword(
    int $idUtente,
    string $nuovoHash
): void {
    $connessione = $this->connessione ?? Database::connetti();

    $query = $connessione->prepare(
        "UPDATE account
         SET password_hash = ?
         WHERE id = ?
         AND stato = 'ACTIVE'"
    );

    $query->bind_param('si', $nuovoHash, $idUtente);
    $query->execute();
    $query->close();

    if ($this->connessione === null) {
        $connessione->close();
    }
}


}
