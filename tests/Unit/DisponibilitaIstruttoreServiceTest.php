<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use PHPUnit\Framework\TestCase;

final class DisponibilitaIstruttoreServiceTest extends TestCase
{
    public function testCreaUnaDisponibilitaValida(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())
            ->method('trovaPerAccount')
            ->with(12)
            ->willReturn([]);
        $repository->expects(self::once())
            ->method('salva')
            ->with(12, 1, '15:00', '19:00')
            ->willReturn(25);

        $risultato = (new DisponibilitaIstruttoreService($repository))->crea(12, [
            'giorno_settimana' => '1',
            'ora_inizio' => '15:00',
            'ora_fine' => '19:00',
        ]);

        self::assertSame('ok', $risultato['esito']);
        self::assertSame(25, $risultato['id']);
    }

    public function testSegnalaUnErroreSeIlSalvataggioFallisce(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->method('trovaPerAccount')->willReturn([]);
        $repository->method('salva')->willThrowException(new mysqli_sql_exception('Errore di test'));

        $risultato = (new DisponibilitaIstruttoreService($repository))->crea(12, [
            'giorno_settimana' => '1',
            'ora_inizio' => '15:00',
            'ora_fine' => '19:00',
        ]);

        self::assertSame('errore', $risultato['esito']);
        self::assertSame('Non è stato possibile salvare la disponibilità.', $risultato['errori']['database']);
    }

    public function testRifiutaUnIntervalloConOrarioFinaleNonValido(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::never())->method('salva');

        $risultato = (new DisponibilitaIstruttoreService($repository))->valida(12, [
            'giorno_settimana' => '1',
            'ora_inizio' => '19:00',
            'ora_fine' => '15:00',
        ]);

        self::assertArrayHasKey('orari', $risultato['errori']);
    }

    public function testRifiutaUnaSovrapposizioneNelloStessoGiorno(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('trovaPerAccount')->willReturn([
            [
                'id' => 7,
                'account_id' => 12,
                'giorno_settimana' => 1,
                'ora_inizio' => '15:00:00',
                'ora_fine' => '19:00:00',
            ],
        ]);
        $repository->expects(self::never())->method('salva');

        $risultato = (new DisponibilitaIstruttoreService($repository))->crea(12, [
            'giorno_settimana' => '1',
            'ora_inizio' => '18:00',
            'ora_fine' => '20:00',
        ]);

        self::assertSame('errore', $risultato['esito']);
        self::assertArrayHasKey('orari', $risultato['errori']);
    }

    public function testPermetteFasceAdiacenti(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->method('trovaPerAccount')->willReturn([
            [
                'id' => 7,
                'account_id' => 12,
                'giorno_settimana' => 1,
                'ora_inizio' => '15:00:00',
                'ora_fine' => '17:00:00',
            ],
        ]);
        $repository->expects(self::once())->method('salva')->willReturn(8);

        $risultato = (new DisponibilitaIstruttoreService($repository))->crea(12, [
            'giorno_settimana' => '1',
            'ora_inizio' => '17:00',
            'ora_fine' => '19:00',
        ]);

        self::assertSame('ok', $risultato['esito']);
    }

    public function testAggiornaLaDisponibilitaDellAccount(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(7, 12)->willReturn([
            'id' => 7,
            'account_id' => 12,
            'giorno_settimana' => 1,
            'ora_inizio' => '15:00:00',
            'ora_fine' => '19:00:00',
        ]);
        $repository->method('trovaPerAccount')->willReturn([]);
        $repository->expects(self::once())
            ->method('aggiorna')
            ->with(7, 12, 2, '16:00', '20:00');

        $risultato = (new DisponibilitaIstruttoreService($repository))->aggiorna(7, 12, [
            'giorno_settimana' => '2',
            'ora_inizio' => '16:00',
            'ora_fine' => '20:00',
        ]);

        self::assertSame('ok', $risultato['esito']);
    }

    public function testNonPermetteDiEliminareLaDisponibilitaDiUnAltroAccount(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(7, 12)->willReturn(null);
        $repository->expects(self::never())->method('elimina');

        $risultato = (new DisponibilitaIstruttoreService($repository))->elimina(7, 12);

        self::assertSame('errore', $risultato['esito']);
        self::assertArrayHasKey('id', $risultato['errori']);
    }
}
