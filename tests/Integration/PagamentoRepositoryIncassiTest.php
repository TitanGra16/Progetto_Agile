<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use PHPUnit\Framework\TestCase;

final class PagamentoRepositoryIncassiTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;
    private PagamentoRepository $pagamenti;

    public static function setUpBeforeClass(): void
    {
        $configurazione = Database::leggiConfigurazione();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::$connessione = new mysqli(
            $configurazione['indirizzo'],
            $configurazione['utente'],
            $configurazione['password'],
            '',
            $configurazione['porta']
        );
        self::$connessione->set_charset('utf8mb4');

        $nome = 'fitslot_test_pag_incassi_' . bin2hex(random_bytes(8));
        try {
            self::$connessione->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseProva = $nome;
            self::$connessione->select_db($nome);

            foreach ([
                '01-crea-utenti.sql',
                '08-tipi-abbonamento.sql',
                '09-abbonamenti-pagamenti.sql',
                '10-estende-abbonamenti.sql',
                '11-riporto-ingressi.sql',
                '12-crea-ricevute.sql',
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
        if (self::$databaseProva !== null && self::$connessione !== null) {
            self::$connessione->query('DROP DATABASE `' . self::$databaseProva . '`');
            self::$databaseProva = null;
        }
        self::$connessione?->close();
        self::$connessione = null;
    }

    protected function setUp(): void
    {
        self::$connessione->begin_transaction();
        $this->pagamenti = new PagamentoRepository(self::$connessione);
    }

    protected function tearDown(): void
    {
        self::$connessione->rollback();
    }

    public function testSommaIImportiPagatiConRicevutaNelPeriodo(): void
    {
        $utenteId = $this->creaUtente();
        $tipoA = $this->creaTipo('Piano A', '999.99');
        $tipoB = $this->creaTipo('Piano B', '888.88');
        $abbonamentoA = $this->creaAbbonamento($utenteId, $tipoA, 'Piano storico A', '125.00', 'a');
        $abbonamentoB = $this->creaAbbonamento($utenteId, $tipoB, 'Piano storico B', '95.00', 'b');

        $this->creaPagamentoConRicevuta($abbonamentoA, '100.00', '2026-12-31 23:59:59');
        $this->creaPagamentoConRicevuta($abbonamentoB, '80.00', '2026-12-31 23:59:59');

        $totale = $this->pagamenti->sommaIncassiConRicevuta(
            '2026-12-01 00:00:00',
            '2027-01-01 00:00:00'
        );

        self::assertSame('180.00', $totale);
    }

    public function testRestituisceZeroSenzaPagamentiConRicevutaNelPeriodo(): void
    {
        $utenteId = $this->creaUtente();
        $tipoId = $this->creaTipo('Piano senza ricevuta', '50.00');
        $abbonamentoId = $this->creaAbbonamento($utenteId, $tipoId, 'Piano acquistato', '50.00', 'c');
        $pagamentoId = $this->pagamenti->crea($abbonamentoId, '50.00', 'CONTANTI');
        self::$connessione->execute_query(
            'UPDATE pagamenti SET data_pagamento = ? WHERE id = ?',
            ['2026-12-15 12:00:00', $pagamentoId]
        );

        $totaleConPagamentoSenzaRicevuta = $this->pagamenti->sommaIncassiConRicevuta(
            '2026-12-01 00:00:00',
            '2027-01-01 00:00:00'
        );
        $totaleSenzaPagamenti = $this->pagamenti->sommaIncassiConRicevuta(
            '2026-11-01 00:00:00',
            '2026-12-01 00:00:00'
        );

        self::assertSame('0.00', $totaleConPagamentoSenzaRicevuta);
        self::assertSame('0.00', $totaleSenzaPagamenti);
    }

    public function testRaggruppaIncassiPerTipoUsandoImportiPagatiECentesimi(): void
    {
        $utenteId = $this->creaUtente();
        $tipoA = $this->creaTipo('Piano A', '999.99');
        $tipoB = $this->creaTipo('Piano B', '888.88');
        $abbonamentoA = $this->creaAbbonamento($utenteId, $tipoA, 'Piano storico A', '125.50', 'd');
        $abbonamentoB = $this->creaAbbonamento($utenteId, $tipoB, 'Piano storico B', '95.25', 'e');

        $this->creaPagamentoConRicevuta($abbonamentoA, '100.25', '2026-12-10 12:00:00');
        $this->creaPagamentoConRicevuta($abbonamentoB, '80.50', '2026-12-10 12:00:00');

        $righe = $this->pagamenti->elencaIncassiRaggruppatiPerTipo(
            '2026-12-01 00:00:00',
            '2027-01-01 00:00:00'
        );

        self::assertSame([
            ['tipo_abbonamento_id' => $tipoA, 'nome' => 'Piano A', 'totale' => '100.25'],
            ['tipo_abbonamento_id' => $tipoB, 'nome' => 'Piano B', 'totale' => '80.50'],
        ], $righe);
    }

    public function testRaggruppaPerIdAncheConNomiAcquistatiDiversi(): void
    {
        $utenteId = $this->creaUtente();
        $tipoId = $this->creaTipo('Piano corrente', '100.00');
        $abbonamentoA = $this->creaAbbonamento($utenteId, $tipoId, 'Piano storico A', '50.00', 'i');
        $abbonamentoB = $this->creaAbbonamento($utenteId, $tipoId, 'Piano storico B', '25.00', 'j');

        $this->creaPagamentoConRicevuta($abbonamentoA, '50.00', '2026-12-10 12:00:00');
        $this->creaPagamentoConRicevuta($abbonamentoB, '25.00', '2026-12-10 12:00:00');

        $righe = $this->pagamenti->elencaIncassiRaggruppatiPerTipo(
            '2026-12-01 00:00:00',
            '2027-01-01 00:00:00'
        );

        self::assertCount(1, $righe);
        self::assertSame($tipoId, $righe[0]['tipo_abbonamento_id']);
        self::assertSame('Piano corrente', $righe[0]['nome']);
        self::assertSame('75.00', $righe[0]['totale']);
    }

    public function testRinominaTipoMostraNomeCorrenteSenzaAlterareGruppoEImportiStorici(): void
    {
        $utenteId = $this->creaUtente();
        $tipoId = $this->creaTipo('Nome iniziale', '100.00');
        $abbonamentoA = $this->creaAbbonamento($utenteId, $tipoId, 'Nome acquistato A', '60.00', 'k');
        $abbonamentoB = $this->creaAbbonamento($utenteId, $tipoId, 'Nome acquistato B', '40.00', 'l');
        $abbonamentoC = $this->creaAbbonamento($utenteId, $tipoId, 'Nome acquistato C', '30.00', 'm');

        $this->creaPagamentoConRicevuta($abbonamentoA, '50.25', '2026-12-10 12:00:00');
        $this->creaPagamentoConRicevuta($abbonamentoB, '25.75', '2026-12-11 12:00:00');
        $pagamentoSenzaRicevuta = $this->pagamenti->crea($abbonamentoC, '99.00', 'CONTANTI');
        self::$connessione->execute_query(
            'UPDATE pagamenti SET data_pagamento = ? WHERE id = ?',
            ['2026-12-12 12:00:00', $pagamentoSenzaRicevuta]
        );

        self::$connessione->execute_query(
            'UPDATE tipi_abbonamento SET nome = ?, prezzo = ? WHERE id = ?',
            ['Nome corrente', '999.00', $tipoId]
        );

        $modalitaSqlOriginale = self::$connessione->query('SELECT @@SESSION.sql_mode')->fetch_column();
        self::$connessione->query("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY'");
        try {
            $righe = $this->pagamenti->elencaIncassiRaggruppatiPerTipo(
                '2026-12-01 00:00:00',
                '2027-01-01 00:00:00'
            );
        } finally {
            self::$connessione->execute_query('SET SESSION sql_mode = ?', [$modalitaSqlOriginale]);
        }

        self::assertSame([
            ['tipo_abbonamento_id' => $tipoId, 'nome' => 'Nome corrente', 'totale' => '76.00'],
        ], $righe);
        self::assertSame(
            [
                ['nome_acquistato' => 'Nome acquistato A', 'prezzo_concordato' => '60.00'],
                ['nome_acquistato' => 'Nome acquistato B', 'prezzo_concordato' => '40.00'],
                ['nome_acquistato' => 'Nome acquistato C', 'prezzo_concordato' => '30.00'],
            ],
            self::$connessione->execute_query(
                'SELECT nome_acquistato, prezzo_concordato FROM abbonamenti
                 WHERE tipo_abbonamento_id = ? ORDER BY id',
                [$tipoId]
            )->fetch_all(MYSQLI_ASSOC)
        );
    }

    public function testFiltraERestituisceSoloIlTipoRichiesto(): void
    {
        $utenteId = $this->creaUtente();
        $tipoA = $this->creaTipo('Piano A', '100.00');
        $tipoB = $this->creaTipo('Piano B', '80.00');
        $abbonamentoA = $this->creaAbbonamento($utenteId, $tipoA, 'Piano storico A', '100.00', 'f');
        $abbonamentoB = $this->creaAbbonamento($utenteId, $tipoB, 'Piano storico B', '80.00', 'g');

        $this->creaPagamentoConRicevuta($abbonamentoA, '100.00', '2026-12-10 12:00:00');
        $this->creaPagamentoConRicevuta($abbonamentoB, '80.00', '2026-12-10 12:00:00');

        $righe = $this->pagamenti->elencaIncassiRaggruppatiPerTipo(
            '2026-12-01 00:00:00',
            '2027-01-01 00:00:00',
            $tipoA
        );

        self::assertSame([
            ['tipo_abbonamento_id' => $tipoA, 'nome' => 'Piano A', 'totale' => '100.00'],
        ], $righe);
        self::assertSame(
            '100.00',
            $this->pagamenti->sommaIncassiConRicevuta(
                '2026-12-01 00:00:00',
                '2027-01-01 00:00:00',
                $tipoA
            )
        );
    }

    public function testGestisceNomeAcquistatoAssenteECambioPrezzoCatalogo(): void
    {
        $utenteId = $this->creaUtente();
        $tipoId = $this->creaTipo('Piano storico', '50.00');
        $abbonamentoId = $this->creaAbbonamento($utenteId, $tipoId, '', '50.00', 'h');
        $this->creaPagamentoConRicevuta($abbonamentoId, '50.00', '2026-12-10 12:00:00');

        self::$connessione->execute_query(
            "UPDATE abbonamenti SET nome_acquistato = NULL, stato = 'REGISTRATO' WHERE id = ?",
            [$abbonamentoId]
        );
        self::$connessione->execute_query(
            'UPDATE tipi_abbonamento SET prezzo = ? WHERE id = ?',
            ['999.00', $tipoId]
        );

        $righe = $this->pagamenti->elencaIncassiRaggruppatiPerTipo(
            '2026-12-01 00:00:00',
            '2027-01-01 00:00:00'
        );

        self::assertSame([
            ['tipo_abbonamento_id' => $tipoId, 'nome' => 'Piano storico', 'totale' => '50.00'],
        ], $righe);
    }

    private function creaUtente(): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito)
             VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Incassi', '1990-01-01', 'incassi-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );

        return (int) self::$connessione->insert_id;
    }

    private function creaTipo(string $nome, string $prezzo): int
    {
        self::$connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi)
             VALUES (?, ?, ?, ?, ?)',
            [$nome, 'PACCHETTO', $prezzo, 8, '[]']
        );

        return (int) self::$connessione->insert_id;
    }

    private function creaAbbonamento(
        int $utenteId,
        int $tipoId,
        string $nomeAcquistato,
        string $prezzoConcordato,
        string $chiave
    ): int {
        self::$connessione->execute_query(
            'INSERT INTO abbonamenti
                (utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato,
                 categoria_acquistata, servizi_inclusi, data_inizio, ingressi_iniziali,
                 ingressi_residui, stato, chiave_acquisto)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $utenteId,
                $tipoId,
                $prezzoConcordato,
                $nomeAcquistato,
                'PACCHETTO',
                '[]',
                '2026-01-01',
                8,
                8,
                'CONFERMATO',
                str_repeat($chiave, 64),
            ]
        );

        return (int) self::$connessione->insert_id;
    }

    private function creaPagamentoConRicevuta(int $abbonamentoId, string $importo, string $data): int
    {
        $pagamentoId = $this->pagamenti->crea($abbonamentoId, $importo, 'CARTA');
        self::$connessione->execute_query(
            'UPDATE pagamenti SET data_pagamento = ? WHERE id = ?',
            [$data, $pagamentoId]
        );
        (new RicevutaRepository(self::$connessione))->crea($pagamentoId, 'Test', 'Incassi');

        return $pagamentoId;
    }
}
