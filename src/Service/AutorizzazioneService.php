<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Repository\AccountRepository;

/**
 * Servizio per controllare i ruoli e i permessi di accesso dell'utente autenticato.
 */
class AutorizzazioneService
{
    private AccountRepository $accountRepository;
    private SessioneService $sessione;

    /**
     * Inizializza il servizio con il repository degli account e la gestione sessione.
     *
     * @param ?AccountRepository $accountRepository Repository degli account.
     * @param ?SessioneService $sessione Servizio di gestione della sessione.
     */
    public function __construct(
        ?AccountRepository $accountRepository = null,
        ?SessioneService $sessione = null
    ) {
        $this->accountRepository = $accountRepository ?? new AccountRepository();
        $this->sessione = $sessione ?? new SessioneService();
    }

    /**
     * Restituisce i ruoli dell'utente autenticato.
     *
     * @return string[] Array vuoto se non c'è un utente autenticato.
     */
    public function getRuoliUtente(): array
    {
        $idUtente = $this->sessione->getIdUtente();

        if ($idUtente === null) {
            return [];
        }

        return $this->accountRepository->trovaRuoli($idUtente);
    }

    /**
     * Verifica se l'utente autenticato possiede un determinato ruolo.
     *
     * @param string $ruolo Nome del ruolo da controllare.
     * @return bool True se l'utente ha il ruolo richiesto, false altrimenti.
     */
    public function haRuolo(string $ruolo): bool
    {
        return in_array($ruolo, $this->getRuoliUtente(), true);
    }

    /**
     * Verifica se l'utente può accedere a una vista.
     *
     * @param string[] $ruoliRichiesti Ruoli abilitati alla vista.
     */
    public function haAccessoA(array $ruoliRichiesti): bool
    {
        $ruoliUtente = $this->getRuoliUtente();
        return count(array_intersect($ruoliUtente, $ruoliRichiesti)) > 0;
    }
}
