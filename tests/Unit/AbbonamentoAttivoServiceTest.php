<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AbbonamentoAttivoService;
use PHPUnit\Framework\TestCase;

final class AbbonamentoAttivoServiceTest extends TestCase
{
    public function testCercaLAbbonamentoNellaDataIndicata(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $abbonamento = [
            'id' => 4,
            'utente_id' => 12,
            'categoria_acquistata' => 'PACCHETTO',
            'ingressi_residui' => 6,
        ];
        $repository->expects(self::once())
            ->method('trovaAttivo')
            ->with(12, '2026-12-03')
            ->willReturn($abbonamento);

        $risultato = (new AbbonamentoAttivoService($repository))->trovaPerUtente(
            12,
            new DateTimeImmutable('2026-12-03')
        );

        self::assertSame($abbonamento, $risultato);
    }

    public function testRestituisceNullPerUnUtenteNonValido(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->expects(self::never())->method('trovaAttivo');

        self::assertNull(
            (new AbbonamentoAttivoService($repository))->trovaPerUtente(0)
        );
    }

    public function testRestituisceNullSeNonEsisteUnAbbonamentoAttivo(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->method('trovaAttivo')->willReturn(null);

        self::assertNull(
            (new AbbonamentoAttivoService($repository))->trovaPerUtente(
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
        $repository->method('trovaAttivo')->willReturn($abbonamento);

        $risultato = (new AbbonamentoAttivoService($repository))->trovaPerUtente(
            12,
            new DateTimeImmutable('2026-12-03')
        );

        self::assertSame('Mensile completo', $risultato['nome_acquistato']);
        self::assertSame(['SALA_PESI', 'PISCINA', 'CORSI'], $risultato['servizi_inclusi']);
        self::assertSame('2027-01-03', $risultato['data_scadenza']);
        self::assertNull($risultato['ingressi_residui']);
    }
}
