<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\RicevutaController;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\IncassiService;
use Ladythelemons\Fitslot\Service\PagamentoService;
use Ladythelemons\Fitslot\Service\SessioneService;
use PHPUnit\Framework\TestCase;

/**
 * Test unitari per registrazione pagamenti, consultazione ricevute e calcolo incassi.
 */
final class PagamentiRicevuteServiceTest extends TestCase
{
    /**
     * Verifica la registrazione dei pagamenti, la validazione dei campi e la gestione dei duplicati.
     */
    public function testPagamentoServiceRegistraValidaEGestisceDuplicati(): void
    {
        $conn = $this->createMock(mysqli::class);
        $conn->expects(self::exactly(2))->method('begin_transaction')->willReturn(true);
        $conn->expects(self::once())->method('commit')->willReturn(true);
        $conn->expects(self::once())->method('rollback')->willReturn(true);

        $abbonamenti = $this->createStub(AbbonamentoRepository::class);
        $abbonamenti->method('trovaPerId')->willReturn(['prezzo_concordato' => '68.00']);
        $pagamenti = $this->createMock(PagamentoRepository::class);
        $pagamenti->expects(self::exactly(2))->method('crea')->willReturnCallback(static function () {
            static $n = 0;
            if (++$n === 1) {
                return 7;
            }
            throw new RuntimeException('Duplicate entry', 1062);
        });

        $servizio = new PagamentoService($conn, $pagamenti, $abbonamenti);

        self::assertSame(['abbonamento_id', 'metodo_pagamento'], array_keys($servizio->registra(['abbonamento_id' => '0', 'metodo_pagamento' => 'BONIFICO'])['errori']));
        self::assertSame('ok', $servizio->registra(['abbonamento_id' => '42', 'metodo_pagamento' => 'carta'])['esito']);
        self::assertSame('Il pagamento di questo acquisto è già stato registrato.', $servizio->registra(['abbonamento_id' => '42', 'metodo_pagamento' => 'CONTANTI'])['errori']['abbonamento_id']);
    }

    /**
     * Verifica i controlli di proprietà, accesso e metodo HTTP nel controller delle ricevute.
     */
    public function testRicevutaControllerVerificaProprietaEAccesso(): void
    {
        $repo = $this->createStub(RicevutaRepository::class);
        $repo->method('trovaPerId')->willReturnMap([
            [12, ['id' => 12, 'utente_id' => 8, 'importo' => '68.00']],
            [13, ['id' => 13, 'utente_id' => 99, 'importo' => '68.00']],
            [14, null],
        ]);
        $sessione = $this->createStub(SessioneService::class);
        $sessione->method('getIdUtente')->willReturn(8);
        $authIscritto = $this->createStub(AutorizzazioneService::class);
        $authIscritto->method('haAccessoA')->willReturnCallback(static fn(array $r): bool => $r === ['ISCRITTO']);

        $controller = new RicevutaController($repo, $authIscritto, $sessione);

        self::assertSame(200, $controller->gestisciRichiesta('GET', ['id' => '12'])['codice_http']);
        self::assertSame(403, $controller->gestisciRichiesta('GET', ['id' => '13'])['codice_http']);
        self::assertSame(404, $controller->gestisciRichiesta('GET', ['id' => '14'])['codice_http']);
        self::assertSame(405, $controller->gestisciRichiesta('POST', ['id' => '12'])['codice_http']);
    }

    /**
     * Verifica il calcolo degli incassi nel periodo selezionato e la validazione delle date.
     */
    public function testIncassiServiceCalcolaPeriodoEValidaDate(): void
    {
        $repo = $this->createMock(PagamentoRepository::class);
        $repo->expects(self::once())->method('sommaIncassiConRicevuta')
            ->with('2026-12-01 00:00:00', '2027-01-01 00:00:00', 3)
            ->willReturn('100.00');
        $repo->expects(self::once())->method('elencaIncassiRaggruppatiPerTipo')
            ->with('2026-12-01 00:00:00', '2027-01-01 00:00:00', 3)
            ->willReturn([['tipo_abbonamento_id' => 3, 'nome' => 'Piano A', 'totale' => '100.00']]);

        $servizio = new IncassiService($repo);
        $ok = $servizio->calcolaIncassi('2026-12-01', '2026-12-31', 3);

        self::assertSame('ok', $ok['esito']);
        self::assertSame('100.00', $ok['totale']);
        self::assertArrayHasKey('data_inizio', $servizio->calcolaIncassi('2026-02-30', '2026-03-01')['errori']);
        self::assertArrayHasKey('data_fine', $servizio->calcolaIncassi('2026-12-02', '2026-12-01')['errori']);
    }
}
