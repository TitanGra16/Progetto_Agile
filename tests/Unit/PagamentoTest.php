<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\PagamentoController;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Service\PagamentoService;
use PHPUnit\Framework\TestCase;

/** Test unitari per servizio e controller di registrazione pagamenti. */
final class PagamentoTest extends TestCase
{
    private function creaServizio(): array
    {
        $connessione = $this->createMock(mysqli::class);
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $abbonamenti = $this->createMock(AbbonamentoRepository::class);

        return [new PagamentoService($connessione, $pagamenti, $abbonamenti), $connessione, $pagamenti, $abbonamenti];
    }

    public function testRegistraIlPrezzoConcordatoInUnaTransazione(): void
    {
        [$servizio, $connessione, $pagamenti, $abbonamenti] = $this->creaServizio();
        $abbonamenti->expects(self::once())->method('trovaPerId')->with(42, true)->willReturn(['prezzo_concordato' => '68.00']);
        $pagamenti->expects(self::once())->method('crea')->with(42, '68.00', 'CARTA')->willReturn(7);
        $connessione->expects(self::once())->method('begin_transaction')->willReturn(true);
        $connessione->expects(self::once())->method('commit')->willReturn(true);
        $connessione->expects(self::never())->method('rollback');

        $risultato = $servizio->registra(['abbonamento_id' => '42', 'metodo_pagamento' => 'carta']);
        self::assertSame('ok', $risultato['esito']);
        self::assertSame(7, $risultato['id']);
    }

    public function testRifiutaInputNonValidoPrimaDiAprireLaTransazione(): void
    {
        [$servizio, $connessione, $pagamenti, $abbonamenti] = $this->creaServizio();
        $connessione->expects(self::never())->method('begin_transaction');
        $pagamenti->expects(self::never())->method('crea');
        $abbonamenti->expects(self::never())->method('trovaPerId');

        $risultato = $servizio->registra(['abbonamento_id' => '0', 'metodo_pagamento' => 'BONIFICO']);
        self::assertSame(['abbonamento_id', 'metodo_pagamento'], array_keys($risultato['errori']));
    }

    public function testRestituisceErroreSeNonRiesceAdAprireLaTransazione(): void
    {
        [$servizio, $connessione, $pagamenti, $abbonamenti] = $this->creaServizio();
        $connessione->method('begin_transaction')->willThrowException(new mysqli_sql_exception('Database non disponibile'));
        $connessione->expects(self::never())->method('rollback');
        $pagamenti->expects(self::never())->method('crea');
        $abbonamenti->expects(self::never())->method('trovaPerId');

        $risultato = $servizio->registra(['abbonamento_id' => '42', 'metodo_pagamento' => 'CONTANTI']);
        self::assertArrayHasKey('generale', $risultato['errori']);
    }

    public function testRifiutaUnAcquistoInesistente(): void
    {
        [$servizio, $connessione, $pagamenti, $abbonamenti] = $this->creaServizio();
        $abbonamenti->expects(self::once())->method('trovaPerId')->willReturn(null);
        $pagamenti->expects(self::never())->method('crea');
        $connessione->expects(self::once())->method('rollback')->willReturn(true);

        $risultato = $servizio->registra(['abbonamento_id' => '42', 'metodo_pagamento' => 'CONTANTI']);
        self::assertSame('Acquisto inesistente.', $risultato['errori']['abbonamento_id']);
    }

    public function testRifiutaUnPagamentoDuplicato(): void
    {
        [$servizio, $connessione, $pagamenti, $abbonamenti] = $this->creaServizio();
        $abbonamenti->expects(self::once())->method('trovaPerId')->willReturn(['prezzo_concordato' => '68.00']);
        $pagamenti->expects(self::once())->method('crea')->willThrowException(new RuntimeException('Duplicate entry', 1062));
        $connessione->expects(self::once())->method('rollback')->willReturn(true);

        $risultato = $servizio->registra(['abbonamento_id' => '42', 'metodo_pagamento' => 'CONTANTI']);
        self::assertSame('Il pagamento di questo acquisto è già stato registrato.', $risultato['errori']['abbonamento_id']);
    }

    public function testPartecipaAllaTransazioneDelChiamanteSenzaCommit(): void
    {
        [$servizio, $connessione, $pagamenti, $abbonamenti] = $this->creaServizio();
        $connessione->expects(self::never())->method('begin_transaction');
        $connessione->expects(self::never())->method('commit');
        $connessione->expects(self::never())->method('rollback');
        $abbonamenti->expects(self::once())->method('trovaPerId')->with(42, true)->willReturn(['prezzo_concordato' => '85.00']);
        $pagamenti->expects(self::once())->method('crea')->with(42, '85.00', 'CARTA')->willReturn(7);

        $risultato = $servizio->registra(['abbonamento_id' => 42, 'metodo_pagamento' => 'CARTA'], false);
        self::assertSame('ok', $risultato['esito']);
        self::assertSame(7, $risultato['id']);
    }

    public function testControllerGetNonRegistraPagamenti(): void
    {
        $servizio = $this->createMock(PagamentoService::class);
        $servizio->expects(self::never())->method('registra');

        $pagina = (new PagamentoController($servizio))->gestisciRichiesta('GET', ['abbonamento_id' => '42', 'metodo_pagamento' => 'CARTA']);
        self::assertSame('iniziale', $pagina['esito']);
        self::assertNull($pagina['id']);
    }

    public function testControllerPostTrasmetteSoloIDatiNecessariAlServizio(): void
    {
        $servizio = $this->createMock(PagamentoService::class);
        $servizio->expects(self::once())->method('registra')->with([
            'abbonamento_id' => '42', 'metodo_pagamento' => 'CARTA',
        ])->willReturn(['esito' => 'ok', 'messaggio' => 'Pagamento registrato.', 'errori' => [], 'id' => 7]);

        $pagina = (new PagamentoController($servizio))->gestisciRichiesta('POST', [
            'abbonamento_id' => '42', 'metodo_pagamento' => 'CARTA', 'importo' => '0.01', 'data_pagamento' => '2000-01-01',
        ]);
        self::assertSame('ok', $pagina['esito']);
        self::assertSame(7, $pagina['id']);
    }

    public function testControllerErroreImprevistoNonEsponeDettagliDelDatabase(): void
    {
        $servizio = $this->createMock(PagamentoService::class);
        $servizio->expects(self::once())->method('registra')->willThrowException(new RuntimeException('SQL riservato'));

        $pagina = (new PagamentoController($servizio))->gestisciRichiesta('POST', []);
        self::assertSame('errore', $pagina['esito']);
        self::assertNull($pagina['id']);
        self::assertStringNotContainsString('SQL', $pagina['messaggio']);
    }
}
