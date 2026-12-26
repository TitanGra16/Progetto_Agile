<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\AcquistoAbbonamentoController;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\AcquistoAbbonamentoService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\PagamentoService;
use Ladythelemons\Fitslot\Service\SessioneService;
use PHPUnit\Framework\TestCase;

/** Test unitari per servizio e controller di acquisto abbonamento. */
final class AcquistoAbbonamentoTest extends TestCase
{
    public function testRinnovoDataEControllaInputPrimaDellaTransazione(): void
    {
        [$servizio, $connessione, $ricevute, $stato] = $this->preparaServizio();
        $stato->storico = [
            ['stato' => 'CONFERMATO', 'categoria_acquistata' => 'TEMPO', 'data_scadenza' => '2026-02-28'],
            ['stato' => 'CONFERMATO', 'categoria_acquistata' => 'TEMPO', 'data_scadenza' => '2026-03-28'],
        ];
        $connessione->expects(self::once())->method('begin_transaction')->willReturn(true);
        $connessione->expects(self::once())->method('commit')->willReturn(true);
        $connessione->expects(self::never())->method('rollback');
        $ricevute->expects(self::once())->method('crea')->with(24, 'Ada', 'Verdi')->willReturn(36);

        $risultato = $servizio->acquista($this->input(), new DateTimeImmutable('2026-01-31'));
        self::assertSame('ok', $risultato['esito']);
        self::assertSame(36, $risultato['ricevuta_id']);
        self::assertSame('2026-03-28', $stato->salvato['data_inizio']);
        self::assertSame('2027-03-28', $stato->salvato['data_scadenza']);

        $salvato = $stato->salvato;
        $invalido = $servizio->acquista([
            'utente_id' => [], 'tipo_abbonamento_id' => 0, 'metodo_pagamento' => 'BONIFICO', 'chiave_acquisto' => '',
        ], new DateTimeImmutable('2026-01-31'));
        self::assertSame('errore', $invalido['esito']);
        self::assertCount(4, $invalido['errori']);
        self::assertSame($salvato, $stato->salvato);
    }

    public function testErroreCreandoLaRicevutaAnnullaLAcquisto(): void
    {
        [$servizio, $connessione, $ricevute] = $this->preparaServizio();
        $connessione->expects(self::once())->method('begin_transaction')->willReturn(true);
        $connessione->expects(self::never())->method('commit');
        $connessione->expects(self::once())->method('rollback')->willReturn(true);
        $ricevute->expects(self::once())->method('crea')->with(24, 'Ada', 'Verdi')
            ->willThrowException(new RuntimeException('Errore interno'));

        $risultato = $servizio->acquista($this->input(), new DateTimeImmutable('2026-01-31'));
        self::assertSame('errore', $risultato['esito']);
        self::assertNull($risultato['ricevuta_id']);
        self::assertSame('Acquisto non completato.', $risultato['messaggio']);
        self::assertStringNotContainsString('interno', implode(' ', $risultato['errori']));
    }

    public function testControllerBloccaUtentiNonAutorizzatiEChiaviNonValide(): void
    {
        foreach ([
            [null, false, [], 302],
            [1, false, [], 403],
            [1, true, [], 400],
            [1, true, ['chiave_acquisto' => []], 400],
            [1, true, ['chiave_acquisto' => 'inventata'], 400],
        ] as [$id, $accesso, $input, $codice]) {
            $servizio = $this->createMock(AcquistoAbbonamentoService::class);
            $servizio->expects(self::never())->method('acquista');
            $controller = $this->controller($servizio, $id, $accesso);
            $sessione = [];
            $pagina = $controller->gestisciRichiesta('POST', $input, $sessione);
            self::assertSame($codice, $pagina['codice_http']);
            if ($id === null) {
                self::assertSame('login.php', $pagina['redirect']);
            }
        }
    }

    public function testControllerGetNonAcquistaEPostRiuscitoPreparaRedirectEConferma(): void
    {
        $servizio = $this->createMock(AcquistoAbbonamentoService::class);
        $controller = $this->controller($servizio);
        $sessione = [];
        $modulo = $controller->gestisciRichiesta('GET', [], $sessione);
        self::assertSame('iniziale', $modulo['esito']);
        self::assertSame(64, strlen($modulo['chiave_acquisto']));
        $servizio->expects(self::once())->method('acquista')->with([
            'utente_id' => '5', 'tipo_abbonamento_id' => '2', 'metodo_pagamento' => 'CARTA',
            'chiave_acquisto' => $modulo['chiave_acquisto'],
        ])->willReturn(['esito' => 'ok', 'messaggio' => 'Acquisto completato.', 'errori' => [], 'id' => 7, 'pagamento_id' => 9]);

        $input = [
            'utente_id' => '5', 'tipo_abbonamento_id' => '2', 'metodo_pagamento' => 'CARTA',
            'chiave_acquisto' => $modulo['chiave_acquisto'], 'prezzo' => '0.01',
        ];
        $pagina = $controller->gestisciRichiesta('POST', $input, $sessione);
        self::assertSame(303, $pagina['codice_http']);
        self::assertSame('acquisto-abbonamento.php', $pagina['redirect']);
        self::assertSame(400, $controller->gestisciRichiesta('POST', $input, $sessione)['codice_http']);
        $conferma = $controller->gestisciRichiesta('GET', [], $sessione);
        self::assertSame(9, $conferma['pagamento_id']);
        self::assertNotSame($modulo['chiave_acquisto'], $conferma['chiave_acquisto']);
        self::assertSame('iniziale', $controller->gestisciRichiesta('GET', [], $sessione)['esito']);
    }

    private function preparaServizio(): array
    {
        $connessione = $this->createMock(mysqli::class);
        $utenti = $this->createStub(UtenteRepository::class);
        $account = $this->createStub(AccountRepository::class);
        $tipi = $this->createStub(TipoAbbonamentoRepository::class);
        $abbonamenti = $this->createStub(AbbonamentoRepository::class);
        $pagamenti = $this->createStub(PagamentoService::class);
        $ricevute = $this->createMock(RicevutaRepository::class);
        $stato = (object) ['storico' => [], 'salvato' => []];

        $utenti->method('trovaPerId')->willReturn(['nome' => 'Ada', 'cognome' => 'Verdi']);
        $account->method('trovaRuoli')->willReturn(['ISCRITTO']);
        $tipi->method('trovaPerId')->willReturn([
            'nome' => 'Annuale', 'categoria' => 'TEMPO', 'prezzo' => '2040.00',
            'attivo' => 1, 'ingressi_totali' => null, 'durata_mesi' => 12, 'servizi_inclusi' => ['CORSI', 'PISCINA'],
        ]);
        $abbonamenti->method('elencaPerUtente')->willReturnCallback(static fn() => $stato->storico);
        $abbonamenti->method('crea')->willReturnCallback(static function (array $dati) use ($stato): int {
            $stato->salvato = $dati;
            return 12;
        });
        $pagamenti->method('registra')->willReturn(['esito' => 'ok', 'id' => 24]);

        $servizio = new AcquistoAbbonamentoService($connessione, $utenti, $account, $tipi, $abbonamenti, $pagamenti, $ricevute);

        return [$servizio, $connessione, $ricevute, $stato];
    }

    private function input(array $modifiche = []): array
    {
        return array_replace([
            'utente_id' => 1, 'tipo_abbonamento_id' => 2, 'metodo_pagamento' => 'carta', 'chiave_acquisto' => str_repeat('a', 64),
        ], $modifiche);
    }

    private function controller(AcquistoAbbonamentoService $servizio, ?int $id = 1, bool $accesso = true): AcquistoAbbonamentoController
    {
        $sessione = $this->createStub(SessioneService::class);
        $sessione->method('getIdUtente')->willReturn($id);
        $autorizzazione = $this->createStub(AutorizzazioneService::class);
        $autorizzazione->method('haAccessoA')->willReturn($accesso);

        return new AcquistoAbbonamentoController($servizio, $autorizzazione, $sessione);
    }
}
