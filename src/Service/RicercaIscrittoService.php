<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\DataModel\Utente;
use Ladythelemons\Fitslot\Repository\UtenteRepository;

/**
 * Gestisce la ricerca degli iscritti nell'archivio utenti.
 */
class RicercaIscrittoService
{
    private UtenteRepository $archivio;

    /**
     * Inizializza il servizio con il repository degli utenti.
     *
     * @param UtenteRepository $archivio Repository degli utenti.
     */
    public function __construct(UtenteRepository $archivio)
    {
        $this->archivio = $archivio;
    }


    /**
     * Cerca gli iscritti che corrispondono al termine inserito.
     *
     * @param string $termine Testo da cercare.
     * @param bool $soloIscritti True per limitare la ricerca ai soli iscritti.
     * @return array Elenco dei risultati trovati ed eventuale messaggio informativo.
     */
    public function cerca(string $termine, bool $soloIscritti = false): array
    {
        $risultati = $this->archivio->cerca($termine, $soloIscritti);
        $messaggio = '';

        if ($risultati === []) {
            $messaggio = 'Iscritto non trovato';
        }

        return ['risultati' => $risultati, 'messaggio' => $messaggio];
    }
}
