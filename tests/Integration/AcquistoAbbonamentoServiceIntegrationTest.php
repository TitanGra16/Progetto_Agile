<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Repository\TipoAbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AcquistoAbbonamentoService;
use Ladythelemons\Fitslot\Service\AndamentoAbbonamentiService;
use Ladythelemons\Fitslot\Service\PagamentoService;
use PHPUnit\Framework\TestCase;

final class AcquistoAbbonamentoServiceIntegrationTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;
    private int $utenteId;
    private int $tipoId;
    private AcquistoAbbonamentoService $servizio;

    public static function setUpBeforeClass(): void
    {
        $configurazione = Database::leggiConfigurazione();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::$connessione = new mysqli(
            $configurazione['indirizzo'], $configurazione['utente'],
            $configurazione['password'], '', $configurazione['porta']
        );
        self::$connessione->set_charset('utf8mb4');
        $nome = 'fitslot_test_acquisti_' . bin2hex(random_bytes(8));
        try {
            self::$connessione->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseProva = $nome;
            self::$connessione->select_db($nome);
            foreach ([
                '01-crea-utenti.sql', '03_crea_tabella_account.sql', '04-estende-account-attivazione.sql',
                '05-crea-ruoli-account.sql', '08-tipi-abbonamento.sql', '09-abbonamenti-pagamenti.sql',
                '10-estende-abbonamenti.sql', '11-riporto-ingressi.sql', '12-crea-ricevute.sql',
            ] as $file) {
                $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . $file);
                self::assertNotFalse($sql);
                self::$connessione->multi_query($sql);
                do {
                    $risultato = self::$connessione->store_result();
                    if ($risultato instanceof mysqli_result) {
                        $risultato->free();
                    }
                } while (self::$connessione->more_results() && self::$connessione->next_result());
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
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Acquisto', '2000-01-01', 'acquisto@example.test', '0000000000']
        );
        $this->utenteId = (int) self::$connessione->insert_id;
        self::$connessione->execute_query('INSERT INTO account (id) VALUES (?)', [$this->utenteId]);
        self::$connessione->execute_query('INSERT INTO account_ruoli (account_id, ruolo_id) VALUES (?, 1)', [$this->utenteId]);
        $this->tipoId = $this->creaTipo();
        $this->servizio = new AcquistoAbbonamentoService(self::$connessione);
    }

    protected function tearDown(): void
    {
        self::$connessione->rollback();
        // Tutte queste righe appartengono esclusivamente al database di prova.
        foreach (['ricevute', 'pagamenti', 'abbonamenti', 'account_ruoli', 'account', 'tipi_abbonamento', 'utenti'] as $tabella) {
            self::$connessione->query("DELETE FROM $tabella");
        }
    }

    public function testRinnovoSommaCreditiERollbackAnnullaUnAcquistoFallito(): void
    {
        $primo = $this->acquista();
        self::assertSame('ok', $primo['esito']);
        self::assertSame(1, $this->conta('ricevute'));
        $ricevuta = (new RicevutaRepository(self::$connessione))->trovaPerPagamento($primo['pagamento_id']);
        self::assertNotNull($ricevuta);
        self::assertSame($this->utenteId, $ricevuta['utente_id']);
        self::assertSame('Test', $ricevuta['nome_iscritto']);
        self::assertSame('Acquisto', $ricevuta['cognome_iscritto']);
        self::assertSame('Piano test', $ricevuta['abbonamento']);
        self::assertSame('85.00', $ricevuta['importo']);
        self::assertSame('CARTA', $ricevuta['metodo_pagamento']);
        self::$connessione->execute_query('UPDATE abbonamenti SET ingressi_residui = 3 WHERE id = ?', [$primo['id']]);

        $fallimento = $this->acquistaConErrorePagamento($this->input());
        self::assertSame('errore', $fallimento['esito']);
        self::assertSame(1, $this->conta('abbonamenti'));
        self::assertSame(1, $this->conta('pagamenti'));
        self::assertSame(1, $this->conta('ricevute'));
        self::assertSame(3, (new AbbonamentoRepository(self::$connessione))->trovaPerId($primo['id'])['ingressi_residui']);
        self::assertStringNotContainsString('SQL', implode(' ', $fallimento['errori']));

        $setteIngressi = $this->creaTipo(['ingressi_totali' => 7, 'prezzo' => '75.00']);
        $input = $this->input(['tipo_abbonamento_id' => $setteIngressi, 'prezzo' => '0.01']);
        $secondo = $this->acquista($input);
        self::assertSame('ok', $secondo['esito']);
        $repository = new AbbonamentoRepository(self::$connessione);
        $precedente = $repository->trovaPerId($primo['id']);
        $nuovo = $repository->trovaAttivo($this->utenteId, '2026-01-31');
        self::assertSame(0, $precedente['ingressi_residui']);
        self::assertSame(8, $precedente['ingressi_iniziali']);
        self::assertSame('85.00', $precedente['prezzo_concordato']);
        self::assertSame($secondo['id'], $nuovo['id']);
        self::assertSame(7, $nuovo['ingressi_iniziali']);
        self::assertSame(3, $nuovo['ingressi_riportati']);
        self::assertSame(10, $nuovo['ingressi_residui']);
        self::assertSame('75.00', $nuovo['prezzo_concordato']);
        self::assertSame(2, $this->conta('ricevute'));
        self::assertCount(1, array_filter($repository->elencaPerUtente($this->utenteId), fn(array $riga) => $riga['ingressi_residui'] > 0));
        self::assertSame('errore', $this->acquista($input)['esito']);
        self::assertSame(2, $this->conta('abbonamenti'));
        self::assertSame(2, $this->conta('pagamenti'));
        self::assertSame(2, $this->conta('ricevute'));
    }

    public function testErroreCreandoLaRicevutaEsegueRollbackDiAbbonamentoEPagamento(): void
    {
        $ricevuteGuaste = new class(self::$connessione) extends RicevutaRepository {
            public function crea(int $pagamentoId, string $nomeIscritto, string $cognomeIscritto): int
            {
                parent::crea($pagamentoId, $nomeIscritto, $cognomeIscritto);
                throw new RuntimeException('Errore riservato durante il salvataggio della ricevuta');
            }
        };
        $servizio = new AcquistoAbbonamentoService(self::$connessione, ricevute: $ricevuteGuaste);

        $risultato = $servizio->acquista($this->input(), new DateTimeImmutable('2026-01-31'));

        self::assertSame('errore', $risultato['esito']);
        self::assertNull($risultato['ricevuta_id']);
        self::assertSame(0, $this->conta('abbonamenti'));
        self::assertSame(0, $this->conta('pagamenti'));
        self::assertSame(0, $this->conta('ricevute'));
        self::assertStringNotContainsString('riservato', implode(' ', $risultato['errori']));
    }

    public function testAndamentoDopoAcquistoRinnovoConCambioPianoETentativoFallito(): void
    {
        $primo = $this->acquista();
        self::assertSame('ok', $primo['esito']);
        $altroTipo = $this->creaTipo(['nome' => 'Pacchetto 7 ingressi', 'ingressi_totali' => 7]);
        $rinnovo = $this->acquista(['tipo_abbonamento_id' => $altroTipo]);
        self::assertSame('ok', $rinnovo['esito']);
        $fallito = $this->acquistaConErrorePagamento($this->input());
        self::assertSame('errore', $fallito['esito']);

        foreach ([$primo['pagamento_id'] => '2026-01-31 00:00:00', $rinnovo['pagamento_id'] => '2026-01-31 23:59:59'] as $id => $data) {
            self::$connessione->execute_query('UPDATE pagamenti SET data_pagamento = ? WHERE id = ?', [$data, $id]);
        }
        $abbonamenti = new AbbonamentoRepository(self::$connessione);
        $primaDelReport = $abbonamenti->elencaPerUtente($this->utenteId);
        $report = new AndamentoAbbonamentiService($abbonamenti);

        $giornoAcquisti = $report->calcola('2026-01-31', '2026-01-31');
        self::assertSame('ok', $giornoAcquisti['esito']);
        self::assertSame(['nuovi' => 1, 'rinnovi' => 1, 'scadenze' => 0], $giornoAcquisti['conteggi']);
        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 0],
            $report->calcola('2026-02-01', '2026-02-28')['conteggi']);
        self::assertSame($primaDelReport, $abbonamenti->elencaPerUtente($this->utenteId));
        self::assertSame(2, $this->conta('pagamenti'));
        self::assertSame(2, $this->conta('ricevute'));
    }

    public function testAndamentoContaIlRinnovoAnticipatoAlPagamentoELeScadenzeAllaFineValidita(): void
    {
        $tipo = $this->creaTipo([
            'nome' => 'Mensile', 'categoria' => 'TEMPO',
            'durata_mesi' => 1, 'ingressi_totali' => null,
        ]);
        $primo = $this->acquista(['tipo_abbonamento_id' => $tipo]);
        $rinnovo = $this->acquista(['tipo_abbonamento_id' => $tipo]);
        self::assertSame('ok', $primo['esito']);
        self::assertSame('ok', $rinnovo['esito']);

        foreach ([$primo['pagamento_id'], $rinnovo['pagamento_id']] as $id) {
            self::$connessione->execute_query('UPDATE pagamenti SET data_pagamento = ? WHERE id = ?', ['2026-01-31 10:00:00', $id]);
        }
        $abbonamenti = new AbbonamentoRepository(self::$connessione);
        self::assertSame('2026-02-28', $abbonamenti->trovaPerId($rinnovo['id'])['data_inizio']);
        $report = new AndamentoAbbonamentiService($abbonamenti);

        self::assertSame(['nuovi' => 1, 'rinnovi' => 1, 'scadenze' => 0],
            $report->calcola('2026-01-01', '2026-01-31')['conteggi']);
        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 1],
            $report->calcola('2026-02-01', '2026-02-28')['conteggi']);
        self::assertSame(['nuovi' => 0, 'rinnovi' => 0, 'scadenze' => 1],
            $report->calcola('2026-03-01', '2026-03-31')['conteggi']);
    }

    private function acquistaConErrorePagamento(array $input): array
    {
        $repositoryGuasto = new class(self::$connessione) extends PagamentoRepository {
            public function crea(int $abbonamentoId, string $importo, string $metodoPagamento): int
            {
                parent::crea($abbonamentoId, $importo, $metodoPagamento);
                throw new RuntimeException('Errore SQL riservato dopo INSERT');
            }
        };
        $pagamenti = new PagamentoService(self::$connessione, $repositoryGuasto);
        $servizio = new AcquistoAbbonamentoService(self::$connessione, pagamenti: $pagamenti);

        return $servizio->acquista($input, new DateTimeImmutable('2026-01-31'));
    }

    private function acquista(array $modifiche = []): array
    {
        return $this->servizio->acquista($this->input($modifiche), new DateTimeImmutable('2026-01-31'));
    }

    private function input(array $modifiche = []): array
    {
        return array_replace([
            'utente_id' => $this->utenteId, 'tipo_abbonamento_id' => $this->tipoId,
            'metodo_pagamento' => 'CARTA', 'chiave_acquisto' => bin2hex(random_bytes(32)),
        ], $modifiche);
    }

    private function creaTipo(array $modifiche = []): int
    {
        return (new TipoAbbonamentoRepository(self::$connessione))->crea(array_replace([
            'nome' => 'Piano test', 'categoria' => 'PACCHETTO', 'prezzo' => '85.00', 'ingressi_totali' => 8,
            'durata_mesi' => null, 'servizi_inclusi' => ['CORSI', 'PISCINA'],
            'sconto_studenti_percentuale' => 20, 'studenti_dalle' => '08:00', 'studenti_alle' => '13:30', 'attivo' => 1,
        ], $modifiche));
    }

    private function conta(string $tabella): int
    {
        return (int) self::$connessione->query("SELECT COUNT(*) FROM $tabella")->fetch_row()[0];
    }
}
