<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Ladythelemons\Fitslot\Repository\LezioniRepository;
use Ladythelemons\Fitslot\Service\LezioniService;
use PHPUnit\Framework\TestCase;

final class LezioniServiceTest extends TestCase
{
    public function testGeneraOttoSettimaneEConsultaLaSettimanaRichiesta(): void
    {
        $fusoOrario = new DateTimeZone('Europe/Rome');
        $adesso = new DateTimeImmutable('2026-12-21 10:30:00', $fusoOrario);
        $inizioOrizzonte = $adesso->setTime(0, 0);
        $fineOrizzonte = $inizioOrizzonte->modify('+55 days');
        $ultimaSettimana = $inizioOrizzonte->modify('+49 days');
        $inizioRichiesto = $ultimaSettimana;
        $fineRichiesta = $inizioRichiesto->modify('+6 days');
        $riferimento = $inizioRichiesto->modify('+2 days');

        $lezioni = [
            [
                'id' => 12,
                'corso_id' => 3,
                'data_lezione' => $riferimento->format('Y-m-d'),
                'ora_inizio' => '18:00:00',
                'ora_fine' => '19:00:00',
                'corso_nome' => 'Yoga',
                'descrizione' => 'Corso di yoga',
                'tipo_corso' => 'NORMALE',
                'sala_nome' => 'Sala A',
            ],
        ];

        $repository = $this->createMock(LezioniRepository::class);
        $repository->expects(self::once())
            ->method('generaLezioniFuture')
            ->with(
                self::equalTo($adesso),
                self::equalTo($fineOrizzonte->setTime(23, 59, 59))
            );
        $repository->expects(self::once())
            ->method('elencaIntervallo')
            ->with(self::equalTo($inizioRichiesto), self::equalTo($fineRichiesta))
            ->willReturn($lezioni);

        $service = new LezioniService($repository, $adesso);
        $risultato = $service->consultaSettimana($riferimento);

        self::assertEquals($inizioRichiesto, $risultato['inizio']);
        self::assertEquals($fineRichiesta, $risultato['fine']);
        self::assertEquals($inizioOrizzonte, $risultato['orizzonte_inizio']);
        self::assertEquals($fineOrizzonte, $risultato['orizzonte_fine']);
        self::assertEquals($ultimaSettimana, $risultato['ultima_settimana']);
        self::assertSame($lezioni, $risultato['lezioni']);
    }

    public function testRifiutaSettimanaPrecedenteAllaFinestra(): void
    {
        $fusoOrario = new DateTimeZone('Europe/Rome');
        $adesso = new DateTimeImmutable('2026-12-21 10:30:00', $fusoOrario);
        $inizioCorrente = $adesso->setTime(0, 0);
        $settimanaPrecedente = $inizioCorrente->modify('-7 days');

        $repository = $this->createMock(LezioniRepository::class);
        $repository->expects(self::never())->method('generaLezioniFuture');
        $repository->expects(self::never())->method('elencaIntervallo');

        $this->expectException(InvalidArgumentException::class);
        $service = new LezioniService($repository, $adesso);
        $service->consultaSettimana($settimanaPrecedente);
    }

    public function testRifiutaSettimanaSuccessivaAllOttava(): void
    {
        $fusoOrario = new DateTimeZone('Europe/Rome');
        $adesso = new DateTimeImmutable('2026-12-21 10:30:00', $fusoOrario);
        $inizioCorrente = $adesso->setTime(0, 0);
        $settimanaSuccessiva = $inizioCorrente->modify('+56 days');

        $repository = $this->createMock(LezioniRepository::class);
        $repository->expects(self::never())->method('generaLezioniFuture');
        $repository->expects(self::never())->method('elencaIntervallo');

        $this->expectException(InvalidArgumentException::class);
        $service = new LezioniService($repository, $adesso);
        $service->consultaSettimana($settimanaSuccessiva);
    }

    public function testConsultaTuttaLaSettimanaAncheSeUnaParteETrascorsa(): void
    {
        $fusoOrario = new DateTimeZone('Europe/Rome');
        $adesso = new DateTimeImmutable('2026-12-23 15:00:00', $fusoOrario);
        $inizioSettimana = new DateTimeImmutable('2026-12-21 00:00:00', $fusoOrario);
        $fineSettimana = $inizioSettimana->modify('+6 days');

        $repository = $this->createMock(LezioniRepository::class);
        $repository->expects(self::once())
            ->method('generaLezioniFuture')
            ->with(
                self::equalTo($adesso),
                self::equalTo($inizioSettimana->modify('+55 days')->setTime(23, 59, 59))
            );
        $repository->expects(self::once())
            ->method('elencaIntervallo')
            ->with(self::equalTo($inizioSettimana), self::equalTo($fineSettimana))
            ->willReturn([]);

        $risultato = (new LezioniService($repository, $adesso))
            ->consultaSettimana($inizioSettimana);

        self::assertSame([], $risultato['lezioni']);
        self::assertEquals($inizioSettimana, $risultato['inizio']);
        self::assertEquals($fineSettimana, $risultato['fine']);
    }
}
