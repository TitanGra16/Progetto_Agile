<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\DataModel\Utente;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;

class RicercaIscrittoService
{
    private UtenteRepository $archivio;

    public function __construct(UtenteRepository $archivio, private ?AccountRepository $account = null)
    {
        $this->archivio = $archivio;
    }


    public function cerca(string $termine, bool $soloIscritti = false): array
    {
        $risultati = $this->archivio->cerca($termine);
        $messaggio = '';

        if ($soloIscritti && $risultati !== []) {
            $this->account ??= new AccountRepository();
            $risultati = array_values(array_filter(
                $risultati,
                fn(Utente $utente): bool => in_array('ISCRITTO', $this->account->trovaRuoli((int) $utente->getId()), true)
            ));
            if ($risultati === []) {
                $messaggio = 'Gli utenti trovati non hanno il ruolo ISCRITTO.';
            }
        }

        if ($risultati === [] && $messaggio === '') {
            $messaggio = 'Iscritto non trovato';
        }

        return ['risultati' => $risultati, 'messaggio' => $messaggio];
    }
}
