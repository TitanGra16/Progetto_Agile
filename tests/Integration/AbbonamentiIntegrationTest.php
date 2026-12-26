<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AcquistoAbbonamentoService;
use Ladythelemons\Fitslot\Service\AndamentoAbbonamentiService;
use Ladythelemons\Fitslot\Service\PagamentoService;

/**
 * Test di integrazione per tipi di abbonamento, acquisti, rinnovi e andamento.
 */
final class AbbonamentiIntegrationTest extends IntegrationTestCase
{
    private int $utenteId;
    private int $tipoId;

    /**
     * Disabilita la transazione automatica per testare commit e rollback reali.
     *
     * @return bool
     */
    protected static function usaTransazione(): bool
    {
        return false;
    }

    /**
     * Restituisce le migrazioni necessarie alle tabelle di utenti, abbonamenti, pagamenti e ricevute.
     *
     * @return string[]
     */
    protected static function migrazioni(): array
    {
        return [
            '01-crea-utenti.sql',
            '03_crea_tabella_account.sql',
            '04-estende-account-attivazione.sql',
            '05-crea-ruoli-account.sql',
            '08-tipi-abbonamento.sql',
            '09-abbonamenti-pagamenti.sql',
            '10-estende-abbonamenti.sql',
            '11-riporto-ingressi.sql',
            '12-crea-ricevute.sql',
        ];
    }

    /**
     * Prepara un utente iscritto con account e un tipo di abbonamento base prima di ogni test.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->utenteId = $this->inserisciUtente('Test', 'Abbonamenti');
        self::$connessione->execute_query('INSERT INTO account (id) VALUES (?)', [$this->utenteId]);
        self::$connessione->execute_query('INSERT INTO account_ruoli (account_id, ruolo_id) VALUES (?, 1)', [$this->utenteId]);
        $this->tipoId = $this->creaTipo();
    }

    /**
     * Ripulisce le tabelle coinvolte al termine di ogni test.
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->svuotaTabelle(['ricevute', 'pagamenti', 'abbonamenti', 'account_ruoli', 'account', 'tipi_abbonamento', 'utenti']);
    }

    /**
     * Verifica lettura, aggiornamento ed elenco dei tipi di abbonamento sul database.
     */
    public function testCrudTipoAbbonamento(): void
    {
        $repo = new TipoAbbonamentoRepository(self::$connessione);
        $piano = $repo->trovaPerId($this->tipoId);
        self::assertNotNull($piano);
        self::assertSame('Piano test', $piano['nome']);

        $piano['nome'] = 'Piano aggiornato';
        $piano['prezzo'] = '95.00';
        $repo->aggiorna($this->tipoId, $piano);

        self::assertSame('Piano aggiornato', $repo->trovaPerId($this->tipoId)['nome']);
        self::assertContains($this->tipoId, array_column($repo->elenca(), 'id'));
        self::assertNull($repo->trovaPerId(999999));
    }

    /**
     * Verifica acquisto, rinnovo con riporto degli ingressi residui e generazione della ricevuta.
     */
    public function testAcquistoRinnovoConRiportoCreditiERicevuta(): void
    {
        $servizio = new AcquistoAbbonamentoService(self::$connessione);
        $data = new DateTimeImmutable('2026-01-31');

        $primo = $servizio->acquista($this->input(), $data);
        self::assertSame('ok', $primo['esito']);
        self::assertSame(1, $this->contaRighe('ricevute'));
        $ricevuta = (new RicevutaRepository(self::$connessione))->trovaPerPagamento($primo['pagamento_id']);
        self::assertSame('85.00', $ricevuta['importo']);

        self::$connessione->execute_query('UPDATE abbonamenti SET ingressi_residui = 3 WHERE id = ?', [$primo['id']]);
        $altroTipo = $this->creaTipo(['nome' => 'Pacchetto 7', 'ingressi_totali' => 7, 'prezzo' => '75.00']);
        $inputRinnovo = $this->input(['tipo_abbonamento_id' => $altroTipo]);
        $secondo = $servizio->acquista($inputRinnovo, $data);

        self::assertSame('ok', $secondo['esito']);
        $repo = new AbbonamentoRepository(self::$connessione);
        self::assertSame(0, $repo->trovaPerId($primo['id'])['ingressi_residui']);
        $attivo = $repo->trovaAttivo($this->utenteId, '2026-01-31');
        self::assertSame($secondo['id'], $attivo['id']);
        self::assertSame(10, $attivo['ingressi_residui']);
        self::assertSame(3, $attivo['ingressi_riportati']);
        self::assertSame('errore', $servizio->acquista($inputRinnovo, $data)['esito']);
    }

    /**
     * Verifica che un errore durante pagamento o ricevuta annulli l'intera transazione di acquisto.
     */
    public function testErroreInPagamentoORicevutaEsegueRollback(): void
    {
        $pagamentiGuasti = new PagamentoService(
            self::$connessione,
            new class(self::$connessione) extends PagamentoRepository {
                public function crea(int $abbonamentoId, string $importo, string $metodoPagamento): int
                {
                    parent::crea($abbonamentoId, $importo, $metodoPagamento);
                    throw new RuntimeException('Errore SQL simulato');
                }
            }
        );
        $servizio = new AcquistoAbbonamentoService(self::$connessione, pagamenti: $pagamentiGuasti);
        $esito = $servizio->acquista($this->input(), new DateTimeImmutable('2026-01-31'));

        self::assertSame('errore', $esito['esito']);
        self::assertSame(0, $this->contaRighe('abbonamenti'));
        self::assertSame(0, $this->contaRighe('pagamenti'));
        self::assertSame(0, $this->contaRighe('ricevute'));
    }

    /**
     * Verifica il conteggio di nuovi abbonamenti, rinnovi e scadenze nei diversi mesi.
     */
    public function testAndamentoContaNuoviRinnoviEScadenze(): void
    {
        $servizio = new AcquistoAbbonamentoService(self::$connessione);
        $mensile = $this->creaTipo(['nome' => 'Mensile', 'categoria' => 'TEMPO', 'durata_mesi' => 1, 'ingressi_totali' => null]);

        $primo = $servizio->acquista($this->input(['tipo_abbonamento_id' => $mensile]), new DateTimeImmutable('2026-01-31'));
        $rinnovo = $servizio->acquista($this->input(['tipo_abbonamento_id' => $mensile]), new DateTimeImmutable('2026-01-31'));

        foreach ([$primo['pagamento_id'], $rinnovo['pagamento_id']] as $id) {
            self::$connessione->execute_query('UPDATE pagamenti SET data_pagamento = ? WHERE id = ?', ['2026-01-31 10:00:00', $id]);
        }

        $report = new AndamentoAbbonamentiService(new AbbonamentoRepository(self::$connessione));
        self::assertSame(['nuovi' => 1, 'rinnovi' => 1, 'scadenze' => 0], $report->calcola('2026-01-01', '2026-01-31')['conteggi']);
        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 1], $report->calcola('2026-02-01', '2026-02-28')['conteggi']);
        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 1], $report->calcola('2026-03-01', '2026-03-31')['conteggi']);
    }

    /**
     * Costruisce i dati di input per un acquisto di abbonamento con eventuali sovrascritture.
     *
     * @param array $modifiche Campi da sostituire rispetto ai valori predefiniti.
     * @return array
     */
    private function input(array $modifiche = []): array
    {
        return array_replace([
            'utente_id' => $this->utenteId,
            'tipo_abbonamento_id' => $this->tipoId,
            'metodo_pagamento' => 'CARTA',
            'chiave_acquisto' => bin2hex(random_bytes(32)),
        ], $modifiche);
    }

    /**
     * Crea un tipo di abbonamento nel database di prova e restituisce il suo ID.
     *
     * @param array $modifiche Campi da personalizzare rispetto al piano predefinito.
     * @return int
     */
    private function creaTipo(array $modifiche = []): int
    {
        return (new TipoAbbonamentoRepository(self::$connessione))->crea(array_replace([
            'nome' => 'Piano test',
            'categoria' => 'PACCHETTO',
            'prezzo' => '85.00',
            'ingressi_totali' => 8,
            'durata_mesi' => null,
            'servizi_inclusi' => ['CORSI', 'PISCINA'],
            'sconto_studenti_percentuale' => 20,
            'studenti_dalle' => '08:00',
            'studenti_alle' => '13:30',
            'attivo' => 1,
        ], $modifiche));
    }
}
