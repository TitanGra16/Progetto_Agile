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
        if (
            $recapito === '' ||
            mb_strlen($recapito) > 190 ||
            preg_match('/^\+?[0-9][0-9 ()-]*$/D', $recapito) !== 1
        ) {
            return [
                'esito' => 'errore',
                'messaggio' => 'Inserisci un numero di telefono valido, di massimo 190 caratteri.',
            ];
        }

        if ($this->repository->trovaPerId($idUtente) === null) {
            return ['esito' => 'errore', 'messaggio' => 'Profilo utente non trovato.'];
        }

        $this->repository->aggiornaRecapito($idUtente, $recapito);

        return ['esito' => 'successo', 'messaggio' => 'Recapito aggiornato correttamente.'];
    }
}
