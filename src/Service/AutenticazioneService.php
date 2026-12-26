<?php

declare(strict_types=1);
namespace Ladythelemons\Fitslot\Service;
use Ladythelemons\Fitslot\Repository\AccountRepository;

/**
 * Servizio per verificare le credenziali di accesso degli account.
 */
class AutenticazioneService{
    private AccountRepository $repository;
    private ?string $errore = null;

    /**
     * Inizializza il servizio con il repository degli account.
     *
     * @param ?AccountRepository $repository Repository degli account.
     */
    public function __construct(?AccountRepository $repository = null)
    {
        $this->repository = $repository ?? new AccountRepository();
    }

    /**
     * Restituisce l'ultimo messaggio di errore registrato.
     *
     * @return ?string Messaggio di errore oppure null se assente.
     */
    public function getErrore(): ?string
    {
        return $this->errore;
    }

    /**
     * Verifica se la password inserita corrisponde all'hash memorizzato.
     *
     * @param string $passwordInserita Password in chiaro inserita dall'utente.
     * @param string $hashMemorizzato Hash della password salvato nel database.
     * @return bool True se la password è corretta, false altrimenti.
     */
    public function verificaPassword(
        string $passwordInserita,
        string $hashMemorizzato
    ): bool {
        return password_verify($passwordInserita, $hashMemorizzato);
    }

    /**
     * Verifica email e password e restituisce l'ID dell'account se attivo e valido.
     *
     * @param string $email Indirizzo email dell'account.
     * @param string $password Password in chiaro.
     * @return ?int Identificativo dell'account autenticato oppure null se l'accesso fallisce.
     */
    public function verificaCredenziali(
        string $email,
        string $password
    ): ?int {
        $this->errore = null;

        $account = $this->repository->trovaPerEmail($email);

        // Se l'account non esiste, il login fallisce e se la password non corrisponde, il login fallisce
        if (
            $account === null
            || ($account['stato'] ?? null) !== 'ACTIVE'
            || empty($account['password_hash'])
            || !$this->verificaPassword($password, $account['password_hash'])
        ) {
            return null;
        }

        // Le credenziali sono corrette
        return (int) $account['id'];
    }
}
