<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\AcquistoAbbonamentoService;
use Ladythelemons\Fitslot\Service\PagamentoService;
use PHPUnit\Framework\TestCase;

final class AcquistoAbbonamentoServiceTest extends TestCase
{
    private mysqli $connessione;
    private AcquistoAbbonamentoService $servizio;
    private array $storico = [];
    private array $salvato = [];
    private RicevutaRepository $ricevute;

    protected function setUp(): void
    {
        $this->connessione = $this->createMock(mysqli::class);
        $utenti = $this->createStub(UtenteRepository::class);
        $account = $this->createStub(AccountRepository::class);
        $tipi = $this->createStub(TipoAbbonamentoRepository::class);
        $abbonamenti = $this->createStub(AbbonamentoRepository::class);
        $pagamenti = $this->createStub(PagamentoService::class);
        $this->ricevute = $this->createMock(RicevutaRepository::class);
        $piano = [
            'nome' => 'Annuale', 'categoria' => 'TEMPO', 'prezzo' => '2040.00',
            'attivo' => 1, 'ingressi_totali' => null, 'durata_mesi' => 12,
            'servizi_inclusi' => ['CORSI', 'PISCINA'],
        ];
        $utenti->method('trovaPerId')->willReturn(['nome' => 'Ada', 'cognome' => 'Verdi']);
        $account->method('trovaRuoli')->willReturn(['ISCRITTO']);
        $tipi->method('trovaPerId')->willReturn($piano);
        $abbonamenti->method('elencaPerUtente')->willReturnCallback(fn() => $this->storico);
        $abbonamenti->method('crea')->willReturnCallback(function (array $dati): int {
            $this->salvato = $dati;
            return 12;
        });
        $pagamenti->method('registra')->willReturn(['esito' => 'ok', 'id' => 24]);
        $this->servizio = new AcquistoAbbonamentoService(
            $this->connessione, $utenti, $account, $tipi, $abbonamenti, $pagamenti, $this->ricevute
        );
    }

    public function testRinnovoDataEControllaInputPrimaDellaTransazione(): void
    {
        $this->storico = [
            ['stato' => 'CONFERMATO', 'categoria_acquistata' => 'TEMPO', 'data_scadenza' => '2026-02-28'],
            ['stato' => 'CONFERMATO', 'categoria_acquistata' => 'TEMPO', 'data_scadenza' => '2026-03-28'],
        ];
        $this->connessione->expects(self::once())->method('begin_transaction')->willReturn(true);
        $this->connessione->expects(self::once())->method('commit')->willReturn(true);
        $this->connessione->expects(self::never())->method('rollback');
        $this->ricevute->expects(self::once())->method('crea')
            ->with(24, 'Ada', 'Verdi')->willReturn(36);
        $risultato = $this->acquista();
        self::assertSame('ok', $risultato['esito']);
        self::assertSame(36, $risultato['ricevuta_id']);
        self::assertSame('2026-03-28', $this->salvato['data_inizio']);
        self::assertSame('2027-03-28', $this->salvato['data_scadenza']);
        $salvato = $this->salvato;
        $risultato = $this->acquista([
            'utente_id' => [], 'tipo_abbonamento_id' => 0,
            'metodo_pagamento' => 'BONIFICO', 'chiave_acquisto' => '',
        ]);
        self::assertSame('errore', $risultato['esito']);
        self::assertCount(4, $risultato['errori']);
        self::assertSame($salvato, $this->salvato);
    }

    public function testErroreCreandoLaRicevutaAnnullaLAcquisto(): void
    {
        $this->connessione->expects(self::once())->method('begin_transaction')->willReturn(true);
        $this->connessione->expects(self::never())->method('commit');
        $this->connessione->expects(self::once())->method('rollback')->willReturn(true);
        $this->ricevute->expects(self::once())->method('crea')
            ->with(24, 'Ada', 'Verdi')
            ->willThrowException(new RuntimeException('Errore interno'));

        $risultato = $this->acquista();

        self::assertSame('errore', $risultato['esito']);
        self::assertNull($risultato['ricevuta_id']);
        self::assertSame('Acquisto non completato.', $risultato['messaggio']);
        self::assertStringNotContainsString('interno', implode(' ', $risultato['errori']));
    }

    private function acquista(array $modifiche = []): array
    {
        return $this->servizio->acquista(array_replace([
            'utente_id' => 1, 'tipo_abbonamento_id' => 2,
            'metodo_pagamento' => 'carta', 'chiave_acquisto' => str_repeat('a', 64),
        ], $modifiche), new DateTimeImmutable('2026-01-31'));
    }

}
