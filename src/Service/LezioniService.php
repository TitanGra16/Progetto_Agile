<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Ladythelemons\Fitslot\Repository\LezioniRepository;

/**
 * Servizio per consultare il calendario settimanale delle lezioni.
 */
class LezioniService
{
    private const SETTIMANE_VISIBILI = 8;
    private ?DateTimeImmutable $istanteFisso;

    /**
     * Inizializza il servizio con il repository delle lezioni e un eventuale istante fisso per i test.
     *
     * @param LezioniRepository $repository Repository delle lezioni.
     * @param ?DateTimeImmutable $istanteFisso Data e ora fisse di riferimento, oppure null per usare l'istante corrente.
     */
    public function __construct(
        private LezioniRepository $repository,
        ?DateTimeImmutable $istanteFisso = null
    ) {
        $this->istanteFisso = $istanteFisso;
    }

    /**
     * Genera le lezioni future nell'orizzonte visibile e restituisce quelle della settimana richiesta.
     *
     * @param ?DateTimeImmutable $riferimento Data all'interno della settimana da consultare, oppure oggi se omessa.
     * @return array Intervallo della settimana, orizzonte consultabile ed elenco delle lezioni.
     * @throws InvalidArgumentException Se la settimana richiesta è fuori dall'orizzonte consultabile.
     */
    public function consultaSettimana(?DateTimeImmutable $riferimento = null): array
    {
        $fusoOrario = new DateTimeZone('Europe/Rome');
        $adesso = ($this->istanteFisso ?? new DateTimeImmutable('now', $fusoOrario))
            ->setTimezone($fusoOrario);
        $oggi = $adesso->setTime(0, 0);
        $inizioOrizzonte = $this->inizioSettimana($oggi);
        $giorniOrizzonte = self::SETTIMANE_VISIBILI * 7 - 1;
        $fineOrizzonte = $inizioOrizzonte->modify(
            '+' . $giorniOrizzonte . ' days'
        );

        $settimanaRichiesta = $riferimento === null
            ? $oggi
            : $riferimento->setTimezone($fusoOrario);
        $inizioSettimana = $this->inizioSettimana($settimanaRichiesta);
        $ultimaSettimana = $inizioOrizzonte->modify(
            '+' . (self::SETTIMANE_VISIBILI - 1) * 7 . ' days'
        );

        if ($inizioSettimana < $inizioOrizzonte || $inizioSettimana > $ultimaSettimana) {
            throw new InvalidArgumentException(
                'La settimana richiesta non è nel periodo consultabile.'
            );
        }

        $fineGenerazione = $fineOrizzonte->setTime(23, 59, 59);
        $this->repository->generaLezioniFuture($adesso, $fineGenerazione);

        $fineSettimana = $inizioSettimana->modify('+6 days');

        return [
            'orizzonte_inizio' => $inizioOrizzonte,
            'orizzonte_fine' => $fineOrizzonte,
            'ultima_settimana' => $ultimaSettimana,
            'inizio' => $inizioSettimana,
            'fine' => $fineSettimana,
            'lezioni' => $this->repository->elencaIntervallo(
                $inizioSettimana,
                $fineSettimana
            ),
        ];
    }

    /**
     * Restituisce il lunedì a mezzanotte della settimana contenente la data indicata.
     *
     * @param DateTimeImmutable $data Data di riferimento.
     * @return DateTimeImmutable Data del lunedì di inizio settimana.
     */
    private function inizioSettimana(DateTimeImmutable $data): DateTimeImmutable
    {
        $data = $data->setTime(0, 0);
        $giorniDaLunedi = (int) $data->format('N') - 1;

        return $giorniDaLunedi === 0
            ? $data
            : $data->modify('-' . $giorniDaLunedi . ' days');
    }
}