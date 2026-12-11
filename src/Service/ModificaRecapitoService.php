<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Repository\UtenteRepository;

class ModificaRecapitoService
{
    private UtenteRepository $repository;

    public function __construct(?UtenteRepository $repository = null)
    {
        $this->repository = $repository ?? new UtenteRepository();
    }

    public function aggiorna(int $idUtente, string $recapito): array
    {
        if ($idUtente <= 0) {
            return ['esito' => 'errore', 'messaggio' => 'Utente non valido.'];
        }

        $recapito = trim($recapito);
        $numero = str_replace([' ', '-', '(', ')'], '', $recapito);
        if (
            $recapito === '' ||
            mb_strlen($recapito) > 190 ||
            preg_match('/^(?:\+39)?[0-9]{10}$/D', $numero) !== 1
        ) {
            return [
                'esito' => 'errore',
                'messaggio' => 'Inserisci un numero di 10 cifre, con prefisso +39 facoltativo.',
            ];
        }

        if ($this->repository->trovaPerId($idUtente) === null) {
            return ['esito' => 'errore', 'messaggio' => 'Profilo utente non trovato.'];
        }

        $this->repository->aggiornaRecapito($idUtente, $recapito);

        return ['esito' => 'successo', 'messaggio' => 'Recapito aggiornato correttamente.'];
    }
}
