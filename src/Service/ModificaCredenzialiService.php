<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;

/**
 * Gestisce la modifica dell'email e della password di un account attivo.
 */
class ModificaCredenzialiService
{
    private AccountRepository $accountRepository;
    private UtenteRepository $utenteRepository;

    /**
     * Inizializza il servizio con i repository degli account e degli utenti.
     *
     * @param ?AccountRepository $accountRepository Repository degli account opzionale.
     * @param ?UtenteRepository $utenteRepository Repository degli utenti opzionale.
     */
    public function __construct(
        ?AccountRepository $accountRepository = null,
        ?UtenteRepository $utenteRepository = null
    ) {
        $this->accountRepository = $accountRepository ?? new AccountRepository();
        $this->utenteRepository = $utenteRepository ?? new UtenteRepository();
    }

    /**
     * Verifica che l'account sia attivo e che la password attuale sia corretta.
     *
     * @param int $idUtente ID dell'utente.
     * @param string $passwordAttuale Password attuale inserita dall'utente.
     * @return bool True se la password corrisponde, false altrimenti.
     */
    private function verificaPasswordAttuale(
        int $idUtente,
        string $passwordAttuale
    ): bool {
        $account = $this->accountRepository->trovaPerId($idUtente);

        if (
            $account === null ||
            $account['stato'] !== 'ACTIVE' ||
            empty($account['password_hash'])
        ) {
            return false;
        }

        return password_verify(
            $passwordAttuale,
            $account['password_hash']
        );
    }

/**
 * Valida i dati e aggiorna l'indirizzo email dell'utente.
 *
 * @param int $idUtente ID dell'utente.
 * @param string $nuovaEmail Nuovo indirizzo email.
 * @param string $passwordAttuale Password attuale per conferma.
 * @return array Esito dell'operazione e messaggio di risposta.
 */
public function modificaEmail(
    int $idUtente,
    string $nuovaEmail,
    string $passwordAttuale
): array {
    $nuovaEmail = trim($nuovaEmail);

    // Verifica che l'email sia valida
    if (
        !filter_var($nuovaEmail, FILTER_VALIDATE_EMAIL) ||
        strlen($nuovaEmail) > 255
    ) {
        return [
            'esito' => 'errore',
            'messaggio' => 'Inserisci un indirizzo email valido.'
        ];
    }

    // Verifica la password attuale
    if (!$this->verificaPasswordAttuale($idUtente, $passwordAttuale)) {
        return [
            'esito' => 'errore',
            'messaggio' => 'Password attuale non corretta.'
        ];
    }

    // Verifica che l'email non sia già utilizzata
    if ($this->utenteRepository->esisteEmail($nuovaEmail)) {
        return [
            'esito' => 'errore',
            'messaggio' => 'Questa email è già registrata.'
        ];
    }

    // Aggiorna l'email nel database
    $this->utenteRepository->aggiornaEmail(
        $idUtente,
        $nuovaEmail
    );

    return [
        'esito' => 'successo',
        'messaggio' => 'Email aggiornata correttamente!'
    ];
}

/**
 * Valida i dati e aggiorna la password dell'account.
 *
 * @param int $idUtente ID dell'utente.
 * @param string $passwordAttuale Password attuale.
 * @param string $nuovaPassword Nuova password scelta.
 * @param string $confermaPassword Conferma della nuova password.
 * @return array Esito dell'operazione e messaggio di risposta.
 */
public function modificaPassword(
    int $idUtente,
    string $passwordAttuale,
    string $nuovaPassword,
    string $confermaPassword
): array {

    // Verifica la password attuale
    if (!$this->verificaPasswordAttuale($idUtente, $passwordAttuale)) {
        return [
            'esito' => 'errore',
            'messaggio' => 'Password attuale non corretta.'
        ];
    }

    // Controlla la lunghezza della nuova password
    if (strlen($nuovaPassword) < 8) {
        return [
            'esito' => 'errore',
            'messaggio' => 'La nuova password deve contenere almeno 8 caratteri.'
        ];
    }
    // Impedisce password superiori a 72 byte (limite di bcrypt)
    if (strlen($nuovaPassword) > 72) {
        return [
            'esito' => 'errore',
            'messaggio' => 'La nuova password non pu� superare i 72 byte.'
        ];
    }

    // Controlla che le due password coincidano
    if ($nuovaPassword !== $confermaPassword) {
        return [
            'esito' => 'errore',
            'messaggio' => 'Le nuove password non coincidono.'
        ];
    }

    // Impedisce di riutilizzare la password attuale
    if ($this->verificaPasswordAttuale($idUtente, $nuovaPassword)) {
        return [
            'esito' => 'errore',
            'messaggio' => 'La nuova password deve essere diversa da quella attuale.'
        ];
    }

    // Genera l'hash della nuova password
    $nuovoHash = password_hash($nuovaPassword, PASSWORD_DEFAULT);

    // Aggiorna la password nel database
    $this->accountRepository->aggiornaPassword(
        $idUtente,
        $nuovoHash
    );

    return [
        'esito' => 'successo',
        'messaggio' => 'Password aggiornata correttamente!'
    ];
}

}
