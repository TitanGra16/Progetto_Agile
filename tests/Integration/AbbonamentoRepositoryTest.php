<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use PHPUnit\Framework\TestCase;

final class AbbonamentoRepositoryTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;
    private AbbonamentoRepository $repository;
    private PagamentoRepository $pagamenti;
    private int $utenteId;
    private int $tipoId;

    public static function setUpBeforeClass(): void
    {
        $configurazione = Database::leggiConfigurazione();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::$connessione = new mysqli(
            $configurazione['indirizzo'], $configurazione['utente'],
            $configurazione['password'], '', $configurazione['porta']
        );
        self::$connessione->set_charset('utf8mb4');
        // Il DDL fa commit implicito: le migration vengono provate fuori da fitslot.
        $nome = 'fitslot_test_abbonamenti_' . bin2hex(random_bytes(8));
        try {
            self::$connessione->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseProva = $nome;
            self::$connessione->select_db($nome);
            foreach (['01-crea-utenti.sql', '08-tipi-abbonamento.sql', '09-abbonamenti-pagamenti.sql', '10-estende-abbonamenti.sql', '11-riporto-ingressi.sql'] as $file) {
                self::eseguiMigration($file);
            }
        } catch (Throwable $errore) {
            self::tearDownAfterClass();
            throw $errore;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$databaseProva !== null) {
            self::$connessione->query('DROP DATABASE `' . self::$databaseProva . '`');
            self::$databaseProva = null;
        }
        self::$connessione?->close();
        self::$connessione = null;
    }

    protected function setUp(): void
    {
        self::$connessione->begin_transaction();
        $this->repository = new AbbonamentoRepository(self::$connessione);
        $this->pagamenti = new PagamentoRepository(self::$connessione);
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Abbonamenti', '2000-01-01', 'test@example.test', '0000000000']
        );
        $this->utenteId = (int) self::$connessione->insert_id;
        $this->tipoId = (new TipoAbbonamentoRepository(self::$connessione))->crea([
            'nome' => 'Pacchetto 8 ingressi', 'categoria' => 'PACCHETTO', 'prezzo' => '85.00',
            'ingressi_totali' => 8, 'durata_mesi' => null, 'servizi_inclusi' => ['CORSI', 'PISCINA'],
            'sconto_studenti_percentuale' => 0, 'studenti_dalle' => null, 'studenti_alle' => null, 'attivo' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        self::$connessione?->rollback();
    }

    public function testSalvaELeggeLeCondizioniAcquistate(): void
    {
        $dati = $this->dati();
        $dati['nome_acquistato'] = "Pacchetto dell'iscritto";
        $id = $this->repository->crea($dati);
        self::assertGreaterThan(0, $id);
        $riga = $this->repository->trovaPerId($id, true);
        self::assertNotNull($riga);
        self::assertSame($dati, array_intersect_key($riga, $dati));

        self::$connessione->execute_query(
            "UPDATE tipi_abbonamento SET nome = 'Modificato', prezzo = 99.00,
             ingressi_totali = 12, servizi_inclusi = JSON_ARRAY('SALA_PESI'), attivo = 0 WHERE id = ?",
            [$this->tipoId]
        );
        self::assertSame($riga, $this->repository->trovaPerId($id));
        
        self::$connessione->execute_query(
            'INSERT INTO abbonamenti (utente_id, tipo_abbonamento_id, prezzo_concordato) VALUES (?, ?, ?)',
            [$this->utenteId, $this->tipoId, '85.00']
        );
        $legacyId = (int) self::$connessione->insert_id;
        $this->pagamenti->crea($legacyId, '85.00', 'CARTA');
        $legacy = $this->repository->trovaPerId($legacyId);
        self::assertSame('REGISTRATO', $legacy['stato']);
        self::assertSame('85.00', $legacy['prezzo_concordato']);
        self::assertNull($legacy['servizi_inclusi']);
        self::assertNull($this->repository->trovaAttivo($this->utenteId, '2026-12-01'));
    }

    public function testElencaSoloGliAbbonamentiDellUtenteInclusiIRinnoviFuturi(): void
    {
        $futuro = $this->creaAbbonamento(['data_inizio' => '2027-01-01']);
        $corrente = $this->creaAbbonamento();
        $righe = $this->repository->elencaPerUtente($this->utenteId);
        self::assertSame([$corrente, $futuro], array_column($righe, 'id'));
        self::assertSame([], $this->repository->elencaPerUtente(0));
    }

    public function testTrovaPacchettoAttivoSoloSePagatoValidoEConIngressi(): void
    {
        $futuro = $this->creaAbbonamento(['data_inizio' => '2027-01-01']);
        $this->pagamenti->crea($futuro, '85.00', 'CARTA');
        self::assertNull($this->repository->trovaAttivo($this->utenteId, '2026-12-01'));

        $id = $this->creaAbbonamento();
        self::assertNull($this->repository->trovaAttivo($this->utenteId, '2026-12-01'));
        $this->pagamenti->crea($id, '85.00', 'CONTANTI');
        self::assertSame($id, $this->repository->trovaAttivo($this->utenteId, '2026-12-01')['id']);
        self::assertSame($id, $this->repository->trovaAttivo($this->utenteId, '2036-12-01')['id']);
        self::assertNull($this->repository->trovaAttivo(0, '2026-12-01'));
        foreach (['ANNULLATO', 'REGISTRATO'] as $stato) {
            self::$connessione->execute_query('UPDATE abbonamenti SET stato = ? WHERE id = ?', [$stato, $id]);
            self::assertNull($this->repository->trovaAttivo($this->utenteId, '2026-12-01'));
        }
        self::$connessione->execute_query(
            "UPDATE abbonamenti SET stato = 'CONFERMATO', ingressi_residui = 0 WHERE id = ?", [$id]
        );
        self::assertNull($this->repository->trovaAttivo($this->utenteId, '2026-12-01'));
        self::assertNull($this->repository->trovaAttivo($this->utenteId, '2026-11-30'));
    }

    public function testRinnovoTemporaleIniziaAllaScadenzaEsclusaDelPrecedente(): void
    {
        $tempo = [
            'categoria_acquistata' => 'TEMPO', 'nome_acquistato' => 'Mensile', 'durata_mesi' => 1,
            'data_scadenza' => '2027-01-01', 'ingressi_iniziali' => null, 'ingressi_residui' => null,
            'prezzo_concordato' => '200.00',
        ];
        $id = $this->creaAbbonamento($tempo);
        $rinnovo = $this->creaAbbonamento(array_replace($tempo, [
            'data_inizio' => '2027-01-01', 'data_scadenza' => '2027-02-01',
        ]));
        $this->pagamenti->crea($id, '200.00', 'CARTA');
        $this->pagamenti->crea($rinnovo, '200.00', 'CARTA');
        self::assertSame($id, $this->repository->trovaAttivo($this->utenteId, '2026-12-31')['id']);
        $attivo = $this->repository->trovaAttivo($this->utenteId, '2027-01-01');
        self::assertSame($rinnovo, $attivo['id']);
        self::assertNull($attivo['ingressi_residui']);
        self::assertSame(1, $attivo['durata_mesi']);
        self::assertNull($this->repository->trovaAttivo($this->utenteId, '2027-02-01'));
    }

    public function testSalvaIngressoSingolo(): void
    {
        $id = $this->creaAbbonamento([
            'categoria_acquistata' => 'SINGOLO', 'nome_acquistato' => 'Singolo',
            'ingressi_iniziali' => 1, 'ingressi_residui' => 1, 'prezzo_concordato' => '15.00',
        ]);
        $this->pagamenti->crea($id, '15.00', 'CONTANTI');
        self::assertSame(1, $this->repository->trovaAttivo($this->utenteId, '2026-12-01')['ingressi_residui']);
    }

    public function testNonRestituisceLAbbonamentoAttivoDiUnAltroUtente(): void
    {
        $altroUtente = self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito)
             VALUES (?, ?, ?, ?, ?)',
            ['Altro', 'Utente', '2000-01-01', 'altro@example.test', '0000000001']
        );
        $altroUtenteId = (int) self::$connessione->insert_id;

        $id = $this->repository->crea($this->dati([
            'utente_id' => $altroUtenteId,
        ]));
        $this->pagamenti->crea($id, '85.00', 'CARTA');

        self::assertNull(
            $this->repository->trovaAttivo($this->utenteId, '2026-12-01')
        );
        self::assertSame(
            $id,
            $this->repository->trovaAttivo($altroUtenteId, '2026-12-01')['id']
        );
    }

    public function testElencaTuttiGliAttiviDellIscrittoConPianiDiversi(): void
    {
        $pacchetto = $this->creaAbbonamento(['servizi_inclusi' => ['SALA_PESI']]);
        $mensile = $this->creaAbbonamento([
            'nome_acquistato' => 'Mensile piscina', 'categoria_acquistata' => 'TEMPO',
            'servizi_inclusi' => ['PISCINA'], 'durata_mesi' => 1,
            'data_scadenza' => '2027-01-01', 'ingressi_iniziali' => null, 'ingressi_residui' => null,
        ]);
        $altroUtente = $this->creaUtenteAndamento();
        $altroPiano = $this->creaAbbonamento(['utente_id' => $altroUtente]);
        $futuro = $this->creaAbbonamento(['data_inizio' => '2027-01-01']);
        $esaurito = $this->creaAbbonamento(['ingressi_residui' => 0]);
        foreach ([$pacchetto, $mensile, $altroPiano, $futuro, $esaurito] as $id) {
            $this->pagamenti->crea($id, '85.00', 'CARTA');
        }
        $this->creaAbbonamento(); // Senza pagamento non deve comparire.

        $attivi = $this->repository->elencaAttivi($this->utenteId, '2026-12-15');

        self::assertSame([$pacchetto, $mensile], array_column($attivi, 'id'));
        self::assertSame(['SALA_PESI'], $attivi[0]['servizi_inclusi']);
        self::assertSame(['PISCINA'], $attivi[1]['servizi_inclusi']);
        self::assertSame([$altroPiano], array_column($this->repository->elencaAttivi($altroUtente, '2026-12-15'), 'id'));
        self::assertSame([], $this->repository->elencaAttivi(0, '2026-12-15'));
    }

    public function testErroriMysqlERollbackSonoGestitiDalChiamante(): void
    {
        $dati = $this->dati();
        $id = $this->repository->crea($dati);
        $errore = $this->assertErroreMysql(1062, fn() => $this->repository->crea($dati));
        self::assertSame('Impossibile salvare l’abbonamento.', $errore->getMessage());
        self::assertInstanceOf(mysqli_sql_exception::class, $errore->getPrevious());
        self::assertCount(1, $this->repository->elencaPerUtente($this->utenteId));

        $this->assertErroreMysql(1452, fn() => $this->creaAbbonamento(['utente_id' => 0]));
        $pagamentoId = $this->pagamenti->crea($id, '85.00', 'CONTANTI');
        self::$connessione->rollback();
        self::assertNull($this->repository->trovaPerId($id));
        self::assertNull($this->pagamenti->trovaPerId($pagamentoId));
    }

    public function testAndamentoConCinqueNuoviTreRinnoviEDueScadenze(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $utenteId = $i === 0 ? $this->utenteId : $this->creaUtenteAndamento();
            $id = $this->creaAbbonamento(['utente_id' => $utenteId]);
            $this->pagaPerAndamento($id, '2026-12-01 10:00:00');
            if ($i < 3) {
                $rinnovo = $this->creaAbbonamento(['utente_id' => $utenteId]);
                $this->pagaPerAndamento($rinnovo, '2026-12-20 10:00:00');
            }
        }
        for ($i = 0; $i < 2; $i++) {
            $id = $this->creaAbbonamento([
                'utente_id' => $this->creaUtenteAndamento(),
                'categoria_acquistata' => 'TEMPO', 'durata_mesi' => 1,
                'data_inizio' => '2026-11-01', 'data_scadenza' => '2026-12-01',
                'ingressi_iniziali' => null, 'ingressi_residui' => null,
            ]);
            $this->pagaPerAndamento($id, '2026-11-01 10:00:00');
        }

        self::assertSame(['nuovi' => 5, 'rinnovi' => 3, 'scadenze' => 2],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    public function testRinnovoConsideraLoStoricoAncheCambiandoTipoEConInizioFuturo(): void
    {
        $precedente = $this->creaAbbonamento();
        $this->pagaPerAndamento($precedente, '2026-11-01 10:00:00');
        self::$connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi)
             VALUES (?, ?, ?, ?, ?)', ['Altro piano', 'PACCHETTO', '100.00', 10, '[]']
        );
        $altroTipo = (int) self::$connessione->insert_id;
        $rinnovo = $this->creaAbbonamento(['tipo_abbonamento_id' => $altroTipo, 'data_inizio' => '2027-01-01']);
        $this->pagaPerAndamento($rinnovo, '2026-12-10 10:00:00');

        self::assertSame(['nuovi' => 0, 'rinnovi' => 1, 'scadenze' => 0],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 0],
            $this->repository->riepilogoAndamento('2027-01-01 00:00:00', '2027-02-01 00:00:00'));
    }

    public function testAcquistiAlloStessoIstanteContanoUnSoloNuovo(): void
    {
        for ($i = 0; $i < 2; $i++) {
            $this->pagaPerAndamento($this->creaAbbonamento(), '2026-12-10 10:00:00');
        }
        self::assertSame(['nuovi' => 1, 'rinnovi' => 1, 'scadenze' => 0],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    public function testOrdinaLoStoricoPerPagamentoAncheSeInseritoDopo(): void
    {
        $this->pagaPerAndamento($this->creaAbbonamento(), '2026-12-10 10:00:00');
        $this->pagaPerAndamento($this->creaAbbonamento(), '2026-11-10 10:00:00');
        self::assertSame(['nuovi' => 0, 'rinnovi' => 1, 'scadenze' => 0],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    public function testEscludeAcquistiNonConfermatiESenzaPagamento(): void
    {
        foreach (['REGISTRATO', 'ANNULLATO'] as $stato) {
            $id = $this->creaAbbonamento(['stato' => $stato]);
            $this->pagaPerAndamento($id, '2026-11-01 10:00:00');
        }
        $this->creaAbbonamento();
        $this->pagaPerAndamento($this->creaAbbonamento(), '2026-12-10 10:00:00');
        self::assertSame(['nuovi' => 1, 'rinnovi' => 0, 'scadenze' => 0],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    public function testAndamentoRispettaGliEstremiDelPeriodo(): void
    {
        foreach (['2026-11-30 23:59:59', '2026-12-01 00:00:00', '2026-12-31 23:59:59', '2027-01-01 00:00:00'] as $data) {
            $id = $this->creaAbbonamento(['utente_id' => $this->creaUtenteAndamento()]);
            $this->pagaPerAndamento($id, $data);
        }
        self::assertSame(['nuovi' => 2, 'rinnovi' => 0, 'scadenze' => 0],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    public function testScadenzeUsanoLaFineValiditaEdEscludonoTitoliNonPagatiOAnnullati(): void
    {
        foreach (['2026-11-30', '2026-12-01', '2026-12-31', '2027-01-01'] as $fine) {
            $id = $this->creaAbbonamento([
                'utente_id' => $this->creaUtenteAndamento(),
                'categoria_acquistata' => 'TEMPO', 'durata_mesi' => 12,
                'data_inizio' => ((int) substr($fine, 0, 4) - 1) . substr($fine, 4),
                'data_scadenza' => $fine,
                'ingressi_iniziali' => null, 'ingressi_residui' => null,
            ]);
            $this->pagaPerAndamento($id, '2025-11-01 10:00:00');
        }
        $dati = [
            'categoria_acquistata' => 'TEMPO', 'durata_mesi' => 1,
            'data_inizio' => '2026-11-15', 'data_scadenza' => '2026-12-15',
            'ingressi_iniziali' => null, 'ingressi_residui' => null,
        ];
        $this->creaAbbonamento($dati);
        $annullato = $this->creaAbbonamento(array_replace($dati, ['stato' => 'ANNULLATO']));
        $this->pagaPerAndamento($annullato, '2026-11-15 10:00:00');

        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 2],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    public function testAndamentoSenzaDatiRestituisceZero(): void
    {
        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 0],
            $this->repository->riepilogoAndamento('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    public function testTipoAbbonamentoCreaELeggeUnPiano(): void
    {
        $repo = new TipoAbbonamentoRepository(self::$connessione);
        $dati = $this->datiTipo();
        $id = $repo->crea($dati);

        self::assertGreaterThan(0, $id);
        $piano = $repo->trovaPerId($id);
        self::assertNotNull($piano);
        self::assertSame($dati, array_intersect_key($piano, $dati));
    }

    public function testTipoAbbonamentoAggiornaNomePrezzoEStato(): void
    {
        $repo = new TipoAbbonamentoRepository(self::$connessione);
        $id = $repo->crea($this->datiTipo());
        $dati = array_replace($this->datiTipo(), ['nome' => 'Piano aggiornato', 'prezzo' => '95.00', 'attivo' => 0]);

        $repo->aggiorna($id, $dati);
        $piano = $repo->trovaPerId($id);

        self::assertSame('Piano aggiornato', $piano['nome']);
        self::assertSame('95.00', $piano['prezzo']);
        self::assertSame(0, $piano['attivo']);
    }

    public function testTipoAbbonamentoElencaIncludeIlPianoCreato(): void
    {
        $repo = new TipoAbbonamentoRepository(self::$connessione);
        $id = $repo->crea($this->datiTipo());

        self::assertContains($id, array_column($repo->elenca(), 'id'));
    }

    public function testTipoAbbonamentoRestituisceNullPerIdInesistente(): void
    {
        self::assertNull((new TipoAbbonamentoRepository(self::$connessione))->trovaPerId(999999999));
    }

    private function datiTipo(): array
    {
        return [
            'nome' => 'Test ' . bin2hex(random_bytes(5)), 'categoria' => 'PACCHETTO', 'prezzo' => '85.00',
            'ingressi_totali' => 8, 'durata_mesi' => null, 'servizi_inclusi' => ['SALA_PESI', 'CORSI'],
            'sconto_studenti_percentuale' => 20, 'studenti_dalle' => '08:00', 'studenti_alle' => '13:30', 'attivo' => 1,
        ];
    }

    private function creaUtenteAndamento(): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Andamento', '2000-01-01', bin2hex(random_bytes(8)) . '@example.test', '3331234567']
        );
        return (int) self::$connessione->insert_id;
    }

    private function pagaPerAndamento(int $abbonamentoId, string $data): void
    {
        $id = $this->pagamenti->crea($abbonamentoId, '85.00', 'CARTA');
        self::$connessione->execute_query('UPDATE pagamenti SET data_pagamento = ? WHERE id = ?', [$data, $id]);
    }

    private static function eseguiMigration(string $file): void
    {
        $percorso = dirname(__DIR__, 2) . '/database/migrations/' . $file;
        $sql = file_get_contents($percorso);
        self::assertNotFalse($sql, "Migration non trovata: $file");

        self::$connessione->multi_query($sql);
        do {
            $risultato = self::$connessione->store_result();
            if ($risultato instanceof mysqli_result) {
                $risultato->free();
            }
        } while (self::$connessione->more_results() && self::$connessione->next_result());
    }

    private function creaAbbonamento(array $modifiche = []): int
    {
        return $this->repository->crea($this->dati($modifiche));
    }

    private function assertErroreMysql(int $codice, callable $azione): RuntimeException
    {
        try {
            $azione();
            self::fail("Atteso errore MySQL $codice.");
        } catch (RuntimeException $errore) {
            self::assertSame($codice, $errore->getCode());
            return $errore;
        }
    }

    private function dati(array $modifiche = []): array
    {
        return array_replace([
            'utente_id' => $this->utenteId, 'tipo_abbonamento_id' => $this->tipoId,
            'prezzo_concordato' => '85.00', 'nome_acquistato' => 'Pacchetto 8 ingressi',
            'categoria_acquistata' => 'PACCHETTO', 'servizi_inclusi' => ['CORSI', 'PISCINA'],
            'durata_mesi' => null, 'data_inizio' => '2026-12-01', 'data_scadenza' => null,
            'ingressi_iniziali' => 8, 'ingressi_residui' => 8, 'stato' => 'CONFERMATO',
            'chiave_acquisto' => bin2hex(random_bytes(32)),
        ], $modifiche);
    }
}
