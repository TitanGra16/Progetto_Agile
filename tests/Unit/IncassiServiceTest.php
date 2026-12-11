<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Service\IncassiService;
use PHPUnit\Framework\TestCase;

final class IncassiServiceTest extends TestCase
{
    public function testCalcolaGliIncassiIncludendoTuttaLaDataFinale(): void
    {
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $pagamenti->expects(self::once())
            ->method('sommaIncassiConRicevuta')
            ->with('2026-12-01 00:00:00', '2027-01-01 00:00:00')
            ->willReturn('180.00');
        $pagamenti->expects(self::once())
            ->method('elencaIncassiRaggruppatiPerTipo')
            ->with('2026-12-01 00:00:00', '2027-01-01 00:00:00', null)
            ->willReturn([
                ['tipo_abbonamento_id' => 3, 'nome' => 'Piano A', 'totale' => '100.00'],
                ['tipo_abbonamento_id' => 4, 'nome' => 'Piano B', 'totale' => '80.00'],
            ]);

        $risultato = (new IncassiService($pagamenti))->calcolaIncassi('2026-12-01', '2026-12-31');

        self::assertSame('ok', $risultato['esito']);
        self::assertSame('2026-12-01', $risultato['data_inizio']);
        self::assertSame('2026-12-31', $risultato['data_fine']);
        self::assertSame('180.00', $risultato['totale']);
        self::assertCount(2, $risultato['dettaglio']);
        self::assertSame([], $risultato['errori']);
    }

    public function testFiltraGliIncassiPerIdentificativoTipo(): void
    {
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $pagamenti->expects(self::once())
            ->method('sommaIncassiConRicevuta')
            ->with('2026-12-01 00:00:00', '2027-01-01 00:00:00', 3)
            ->willReturn('100.00');
        $pagamenti->expects(self::once())
            ->method('elencaIncassiRaggruppatiPerTipo')
            ->with('2026-12-01 00:00:00', '2027-01-01 00:00:00', 3)
            ->willReturn([
                ['tipo_abbonamento_id' => 3, 'nome' => 'Piano A', 'totale' => '100.00'],
            ]);

        $risultato = (new IncassiService($pagamenti))->calcolaIncassi('2026-12-01', '2026-12-31', 3);

        self::assertSame('100.00', $risultato['totale']);
        self::assertSame([['tipo_abbonamento_id' => 3, 'nome' => 'Piano A', 'totale' => '100.00']], $risultato['dettaglio']);
        self::assertSame(3, $risultato['tipo_abbonamento_id']);
    }

    public function testRifiutaDateMancantiSenzaInterrogareIlRepository(): void
    {
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $pagamenti->expects(self::never())->method('sommaIncassiConRicevuta');
        $servizio = new IncassiService($pagamenti);

        $inizioMancante = $servizio->calcolaIncassi('', '2026-12-31');
        $fineMancante = $servizio->calcolaIncassi('2026-12-01', '  ');

        self::assertArrayHasKey('data_inizio', $inizioMancante['errori']);
        self::assertArrayHasKey('data_fine', $fineMancante['errori']);
    }

    public function testRifiutaDateInesistentiSenzaInterrogareIlRepository(): void
    {
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $pagamenti->expects(self::never())->method('sommaIncassiConRicevuta');
        $servizio = new IncassiService($pagamenti);

        $inizioInvalido = $servizio->calcolaIncassi('2026-02-30', '2026-03-01');
        $fineInvalida = $servizio->calcolaIncassi('2026-02-01', '2026-13-01');

        self::assertArrayHasKey('data_inizio', $inizioInvalido['errori']);
        self::assertArrayHasKey('data_fine', $fineInvalida['errori']);
    }

    public function testRifiutaIntervalloInvertitoSenzaInterrogareIlRepository(): void
    {
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $pagamenti->expects(self::never())->method('sommaIncassiConRicevuta');

        $risultato = (new IncassiService($pagamenti))->calcolaIncassi('2026-12-02', '2026-12-01');

        self::assertArrayHasKey('data_fine', $risultato['errori']);
    }

    public function testRestituisceErroreSeIlRepositoryNonRiesceACalcolareGliIncassi(): void
    {
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $pagamenti->expects(self::once())
            ->method('sommaIncassiConRicevuta')
            ->willThrowException(new RuntimeException('Database non disponibile'));

        $risultato = (new IncassiService($pagamenti))->calcolaIncassi('2026-12-01', '2026-12-31');

        self::assertSame('errore', $risultato['esito']);
        self::assertSame('Non è stato possibile calcolare gli incassi. Riprova più tardi.', $risultato['messaggio']);
        self::assertArrayHasKey('generale', $risultato['errori']);
        self::assertNull($risultato['totale']);
    }
}
