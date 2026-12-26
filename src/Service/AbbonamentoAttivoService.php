<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use DateTimeZone;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;

/**
 * Servizio per consultare gli abbonamenti attivi di un iscritto.
 */
class AbbonamentoAttivoService
{
    /**
     * Inizializza il servizio con il repository degli abbonamenti.
     *
     * @param AbbonamentoRepository $repository Repository per leggere gli abbonamenti.
     */
    public function __construct(private AbbonamentoRepository $repository)
    {
    }

    /**
     * Restituisce tutti gli abbonamenti utilizzabili dall'iscritto nella data indicata.
     * La verifica dei dati dell'abbonamento resta nel repository.
     *
     * @return list<array<string, mixed>>
     */
    public function elencaPerUtente(int $utenteId, ?DateTimeImmutable $data = null): array
    {
        if ($utenteId <= 0) {
            return [];
        }

        $giorno = ($data ?? new DateTimeImmutable('today', new DateTimeZone('Europe/Rome')))
            ->format('Y-m-d');

        return $this->repository->elencaAttivi($utenteId, $giorno);
    }
}
