<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Service\PagamentoService;
use PHPUnit\Framework\TestCase;

final class PagamentoServiceTest extends TestCase
{
    private mysqli $connessione;
    private PagamentoRepository $pagamenti;
    private AbbonamentoRepository $abbonamenti;
    private PagamentoService $servizio;

    protected function setUp(): void
    {
        $this->connessione = $this->createMock(mysqli::class);
        $this->pagamenti = $this->createMock(PagamentoRepository::class);
        $this->abbonamenti = $this->createMock(AbbonamentoRepository::class);
        $this->servizio = new PagamentoService($this->connessione, $this->pagamenti, $this->abbonamenti);
    }

    public function testRegistraIlPrezzoConcordatoInUnaTransazione(): void
    {
        $this->abbonamenti->expects(self::once())
            ->method('trovaPerId')
            ->with(42, true)
            ->willReturn(['prezzo_concordato' => '68.00']);
        $this->pagamenti->expects(self::once())
            ->method('crea')
            ->with(42, '68.00', 'CARTA')
            ->willReturn(7);
        $this->connessione->expects(self::once())->method('begin_transaction')->willReturn(true);
        $this->connessione->expects(self::once())->method('commit')->willReturn(true);
        $this->connessione->expects(self::never())->method('rollback');

        $risultato = $this->servizio->registra([
            'abbonamento_id' => '42',
            'metodo_pagamento' => 'carta',
        ]);

        self::assertSame('ok', $risultato['esito']);
        self::assertSame(7, $risultato['id']);
    }

    public function testRifiutaInputNonValidoPrimaDiAprireLaTransazione(): void
    {
        $this->connessione->expects(self::never())->method('begin_transaction');
        $this->pagamenti->expects(self::never())->method('crea');
        $this->abbonamenti->expects(self::never())->method('trovaPerId');

        $risultato = $this->servizio->registra([
            'abbonamento_id' => '0',
            'metodo_pagamento' => 'BONIFICO',
        ]);

        self::assertSame(['abbonamento_id', 'metodo_pagamento'], array_keys($risultato['errori']));
    }

    public function testRestituisceErroreSeNonRiesceAdAprireLaTransazione(): void
    {
        $this->connessione->method('begin_transaction')
            ->willThrowException(new mysqli_sql_exception('Database non disponibile'));
        $this->connessione->expects(self::never())->method('rollback');
        $this->pagamenti->expects(self::never())->method('crea');
        $this->abbonamenti->expects(self::never())->method('trovaPerId');

        $risultato = $this->servizio->registra([
            'abbonamento_id' => '42',
            'metodo_pagamento' => 'CONTANTI',
        ]);

        self::assertArrayHasKey('generale', $risultato['errori']);
    }

    public function testRifiutaUnAcquistoInesistente(): void
    {
        $this->abbonamenti->expects(self::once())->method('trovaPerId')->willReturn(null);
        $this->pagamenti->expects(self::never())->method('crea');
        $this->connessione->expects(self::once())->method('rollback')->willReturn(true);

        $risultato = $this->servizio->registra([
            'abbonamento_id' => '42',
            'metodo_pagamento' => 'CONTANTI',
        ]);

        self::assertSame('Acquisto inesistente.', $risultato['errori']['abbonamento_id']);
    }

    public function testRifiutaUnPagamentoDuplicato(): void
    {
        $this->abbonamenti->expects(self::once())
            ->method('trovaPerId')
            ->willReturn(['prezzo_concordato' => '68.00']);
        $this->pagamenti->expects(self::once())
            ->method('crea')
            ->willThrowException(new RuntimeException('Duplicate entry', 1062));
        $this->connessione->expects(self::once())->method('rollback')->willReturn(true);

        $risultato = $this->servizio->registra([
            'abbonamento_id' => '42',
            'metodo_pagamento' => 'CONTANTI',
        ]);

        self::assertSame(
            'Il pagamento di questo acquisto è già stato registrato.',
            $risultato['errori']['abbonamento_id']
        );
    }

    public function testPartecipaAllaTransazioneDelChiamanteSenzaCommit(): void
    {
        $this->connessione->expects(self::never())->method('begin_transaction');
        $this->connessione->expects(self::never())->method('commit');
        $this->connessione->expects(self::never())->method('rollback');
        $this->abbonamenti->expects(self::once())->method('trovaPerId')
            ->with(42, true)->willReturn(['prezzo_concordato' => '85.00']);
        $this->pagamenti->expects(self::once())->method('crea')->with(42, '85.00', 'CARTA')->willReturn(7);

        $risultato = $this->servizio->registra([
            'abbonamento_id' => 42, 'metodo_pagamento' => 'CARTA',
        ], false);

        self::assertSame('ok', $risultato['esito']);
        self::assertSame(7, $risultato['id']);
    }
}
