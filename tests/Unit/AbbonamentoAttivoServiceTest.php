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
}
