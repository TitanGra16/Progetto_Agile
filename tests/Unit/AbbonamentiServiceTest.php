<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\AcquistoAbbonamentoController;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\AbbonamentoAttivoService;
use Ladythelemons\Fitslot\Service\AcquistoAbbonamentoService;
use Ladythelemons\Fitslot\Service\AndamentoAbbonamentiService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\PagamentoService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Ladythelemons\Fitslot\Service\TipoAbbonamentoService;
use PHPUnit\Framework\TestCase;

/**
 * Test unitari per servizi e controller relativi agli abbonamenti.
 */
final class AbbonamentiServiceTest extends TestCase
{
    /**
     * Verifica la validazione delle categorie di abbonamento e il calcolo dello sconto studenti.
     */
    public function testTipoAbbonamentoValidaCategorieEScontoStudenti(): void
    {
        $servizio = new TipoAbbonamentoService($this->createStub(TipoAbbonamentoRepository::class));

        $pacchetto = $servizio->valida([
            'nome' => 'Pacchetto 10', 'categoria' => 'PACCHETTO', 'prezzo' => '100',
            'ingressi_totali' => '10', 'durata_mesi' => '', 'servizi_inclusi' => ['SALA_PESI'], 'attivo' => '1',
        ]);
        self::assertSame([], $pacchetto['errori']);
        self::assertSame(10, $pacchetto['dati']['ingressi_totali']);

        $tempo = $servizio->valida([
            'nome' => 'Mensile', 'categoria' => 'TEMPO', 'prezzo' => '200',
            'ingressi_totali' => '', 'durata_mesi' => '1', 'servizi_inclusi' => ['SALA_PESI'], 'attivo' => '1',
        ]);
        self::assertSame([], $tempo['errori']);

        $invalido = $servizio->valida([
            'nome' => 'Errato', 'categoria' => 'TEMPO', 'prezzo' => '0',
            'ingressi_totali' => '5', 'durata_mesi' => '1', 'servizi_inclusi' => ['SALA_PESI'],
            'agevolazione_studenti' => '1', 'attivo' => '1',
        ]);
        self::assertArrayHasKey('prezzo', $invalido['errori']);
        self::assertArrayHasKey('ingressi_totali', $invalido['errori']);
        self::assertArrayHasKey('agevolazione_studenti', $invalido['errori']);
        self::assertSame('80.00', TipoAbbonamentoService::calcolaPrezzoStudente('100.00', 20));
    }

    /**
     * Verifica il calcolo del rinnovo nell'acquisto e il rollback in caso di errore sulla ricevuta.
     */
    public function testAcquistoAbbonamentoCalcolaRinnovoEEsegueRollbackSuErroreRicevuta(): void
    {
        $connessione = $this->createMock(mysqli::class);
        $connessione->expects(self::exactly(2))->method('begin_transaction')->willReturn(true);
        $connessione->expects(self::once())->method('commit')->willReturn(true);
        $connessione->expects(self::once())->method('rollback')->willReturn(true);

        $utenti = $this->createStub(UtenteRepository::class);
        $utenti->method('trovaPerId')->willReturn(['nome' => 'Ada', 'cognome' => 'Verdi']);
        $account = $this->createStub(AccountRepository::class);
        $account->method('trovaRuoli')->willReturn(['ISCRITTO']);
        $tipi = $this->createStub(TipoAbbonamentoRepository::class);
        $tipi->method('trovaPerId')->willReturn([
            'nome' => 'Annuale', 'categoria' => 'TEMPO', 'prezzo' => '2040.00',
            'attivo' => 1, 'ingressi_totali' => null, 'durata_mesi' => 12, 'servizi_inclusi' => ['CORSI'],
        ]);
        $salvato = [];
        $abbonamenti = $this->createStub(AbbonamentoRepository::class);
        $abbonamenti->method('elencaPerUtente')->willReturn([
            ['stato' => 'CONFERMATO', 'categoria_acquistata' => 'TEMPO', 'data_scadenza' => '2026-03-28'],
        ]);
        $abbonamenti->method('crea')->willReturnCallback(function (array $dati) use (&$salvato): int {
            $salvato = $dati;
            return 12;
        });
        $pagamenti = $this->createStub(PagamentoService::class);
        $pagamenti->method('registra')->willReturn(['esito' => 'ok', 'id' => 24]);
        $ricevute = $this->createMock(RicevutaRepository::class);
        $ricevute->expects(self::exactly(2))->method('crea')
            ->willReturnCallback(static function () {
                static $chiamata = 0;
                if (++$chiamata === 1) {
                    return 36;
                }
                throw new RuntimeException('Errore interno');
            });

        $servizio = new AcquistoAbbonamentoService($connessione, $utenti, $account, $tipi, $abbonamenti, $pagamenti, $ricevute);
        $input = ['utente_id' => 1, 'tipo_abbonamento_id' => 2, 'metodo_pagamento' => 'carta', 'chiave_acquisto' => str_repeat('a', 64)];

        $ok = $servizio->acquista($input, new DateTimeImmutable('2026-01-31'));
        self::assertSame('ok', $ok['esito']);
        self::assertSame('2026-03-28', $salvato['data_inizio']);
        self::assertSame('2027-03-28', $salvato['data_scadenza']);

        $fallito = $servizio->acquista($input, new DateTimeImmutable('2026-01-31'));
        self::assertSame('errore', $fallito['esito']);
        self::assertNull($fallito['ricevuta_id']);
    }

    /**
     * Verifica il controllo di accesso e l'uso della chiave di acquisto monouso nel controller.
     */
    public function testAcquistoControllerVerificaAccessoEChiaveMonouso(): void
    {
        $servizio = $this->createMock(AcquistoAbbonamentoService::class);
        $sessione = $this->createStub(SessioneService::class);
        $sessione->method('getIdUtente')->willReturn(1);
        $auth = $this->createStub(AutorizzazioneService::class);
        $auth->method('haAccessoA')->willReturn(true);
        $controller = new AcquistoAbbonamentoController($servizio, $auth, $sessione);

        $statoSessione = [];
        $modulo = $controller->gestisciRichiesta('GET', [], $statoSessione);
        $servizio->expects(self::once())->method('acquista')->willReturn([
            'esito' => 'ok', 'messaggio' => 'Ok', 'errori' => [], 'id' => 7, 'pagamento_id' => 9,
        ]);

        $input = ['utente_id' => '5', 'tipo_abbonamento_id' => '2', 'metodo_pagamento' => 'CARTA', 'chiave_acquisto' => $modulo['chiave_acquisto']];
        self::assertSame(303, $controller->gestisciRichiesta('POST', $input, $statoSessione)['codice_http']);
        self::assertSame(400, $controller->gestisciRichiesta('POST', $input, $statoSessione)['codice_http']);
    }

    /**
     * Verifica il recupero degli abbonamenti attivi e il calcolo dell'andamento nel periodo.
     */
    public function testAbbonamentoAttivoEAndamento(): void
    {
        $repo = $this->createMock(AbbonamentoRepository::class);
        $repo->expects(self::once())->method('elencaAttivi')->with(12, '2026-12-03')->willReturn([['id' => 4]]);
        $attivi = new AbbonamentoAttivoService($repo);

        self::assertCount(1, $attivi->elencaPerUtente(12, new DateTimeImmutable('2026-12-03')));
        self::assertSame([], $attivi->elencaPerUtente(0));

        $repo->expects(self::once())->method('riepilogoAndamento')
            ->with('2026-12-01 00:00:00', '2027-01-01 00:00:00')
            ->willReturn(['nuovi' => 5, 'rinnovi' => 3, 'scadenze' => 2]);
        $andamento = new AndamentoAbbonamentiService($repo);

        self::assertSame(['nuovi' => 5, 'rinnovi' => 3, 'scadenze' => 2], $andamento->calcola('2026-12-01', '2026-12-31')['conteggi']);
        self::assertSame('errore', $andamento->calcola('2026-12-31', '2026-12-01')['esito']);
    }
}
