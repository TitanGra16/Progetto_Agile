<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AbbonamentoAttivoService;
use PHPUnit\Framework\TestCase;

final class AbbonamentoAttivoServiceTest extends TestCase
{
    public function testElencaPiuAbbonamentiNellaDataIndicata(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $abbonamenti = [
            ['id' => 4, 'utente_id' => 12, 'categoria_acquistata' => 'PACCHETTO', 'ingressi_residui' => 6],
            ['id' => 5, 'utente_id' => 12, 'categoria_acquistata' => 'TEMPO', 'data_scadenza' => '2027-01-03'],
        ];
        $repository->expects(self::once())
            ->method('elencaAttivi')
            ->with(12, '2026-12-03')
            ->willReturn($abbonamenti);

        $risultato = (new AbbonamentoAttivoService($repository))->elencaPerUtente(
            12,
            new DateTimeImmutable('2026-12-03')
        );

        self::assertSame($abbonamenti, $risultato);
    }

    public function testRestituisceElencoVuotoPerUnUtenteNonValido(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->expects(self::never())->method('elencaAttivi');

        self::assertSame(
            [],
            (new AbbonamentoAttivoService($repository))->elencaPerUtente(0)
        );
    }

    public function testRestituisceElencoVuotoSeNonEsistonoAbbonamentiAttivi(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->method('elencaAttivi')->willReturn([]);

        self::assertSame(
            [],
            (new AbbonamentoAttivoService($repository))->elencaPerUtente(
                12,
                new DateTimeImmutable('2026-12-03')
            )
        );
    }

    public function testMantieneIDatiNecessariAllaVisualizzazione(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $abbonamento = [
            'id' => 8,
            'utente_id' => 12,
            'nome_acquistato' => 'Mensile completo',
            'categoria_acquistata' => 'TEMPO',
            'servizi_inclusi' => ['SALA_PESI', 'PISCINA', 'CORSI'],
            'data_scadenza' => '2027-01-03',
            'ingressi_residui' => null,
        ];
        $repository->method('elencaAttivi')->willReturn([$abbonamento]);

        $risultato = (new AbbonamentoAttivoService($repository))->elencaPerUtente(
            12,
            new DateTimeImmutable('2026-12-03')
        );

        self::assertSame('Mensile completo', $risultato[0]['nome_acquistato']);
        self::assertSame(['SALA_PESI', 'PISCINA', 'CORSI'], $risultato[0]['servizi_inclusi']);
        self::assertSame('2027-01-03', $risultato[0]['data_scadenza']);
        self::assertNull($risultato[0]['ingressi_residui']);
    }
}
