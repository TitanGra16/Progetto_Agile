<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use DateTimeZone;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;

class AbbonamentoAttivoService
{
    public function __construct(private AbbonamentoRepository $repository)
    {
    }

    /**
     * Restituisce l'abbonamento utilizzabile dall'iscritto nella data indicata.
     * La verifica dei dati dell'abbonamento resta nel repository.
     *
     * @return array<string, mixed>|null
     */
    public function trovaPerUtente(int $utenteId, ?DateTimeImmutable $data = null): ?array
    {
        if ($utenteId <= 0) {
            return null;
        }

        $giorno = ($data ?? new DateTimeImmutable('today', new DateTimeZone('Europe/Rome')))
            ->format('Y-m-d');

        return $this->repository->trovaAttivo($utenteId, $giorno);
    }
}
