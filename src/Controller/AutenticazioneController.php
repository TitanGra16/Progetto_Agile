<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Service\AutenticazioneService;

/** Gestisce l'autenticazione degli utenti tramite email e password. */
class AutenticazioneController
{
    private AutenticazioneService $service;

    /**
     * Inizializza il controller con il servizio di autenticazione opzionale.
     *
     * @param ?AutenticazioneService $service Servizio che verifica le credenziali.
     */
    public function __construct(?AutenticazioneService $service = null)
    {
        $this->service = $service ?? new AutenticazioneService();
    }

    /**
     * Verifica le credenziali di accesso dell'utente.
     *
     * @param string $email Indirizzo email inserito.
     * @param string $password Password inserita.
     * @return ?int Identificativo dell'utente autenticato, oppure null se le credenziali non sono valide.
     */
    public function accedi(string $email, string $password): ?int
    {
        return $this->service->verificaCredenziali($email, $password);
    }
}
