<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Service\PagamentoService;

/**
 * Test di integrazione per pagamenti, ricevute storiche e calcolo degli incassi.
 */
final class PagamentiRicevuteIntegrationTest extends IntegrationTestCase
{
    private int $utenteId;
    private int $tipoId;

    /**
     * Disabilita la transazione automatica per testare le transazioni di pagamento sul database.
     *
     * @return bool
     */
    protected static function usaTransazione(): bool
    {
        return false;
    }

    /**
     * Restituisce le migrazioni necessarie alle tabelle di abbonamenti, pagamenti e ricevute.
     *
     * @return string[]
     */
    protected static function migrazioni(): array
    {
        return [
            '01-crea-utenti.sql',
            '08-tipi-abbonamento.sql',
            '09-abbonamenti-pagamenti.sql',
            '10-estende-abbonamenti.sql',
            '11-riporto-ingressi.sql',
            '12-crea-ricevute.sql',
        ];
    }

    /**
     * Crea un utente e un tipo di abbonamento base prima di ogni test.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->utenteId = $this->inserisciUtente('Ada', 'Verdi');
        $this->tipoId = $this->creaTipo('Piano A', '85.00');
    }

    /**
     * Svuota le tabelle utilizzate al termine di ogni test.
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->svuotaTabelle(['ricevute', 'pagamenti', 'abbonamenti', 'tipi_abbonamento', 'utenti']);
    }

    /**
     * Verifica che il pagamento registri il prezzo concordato e impedisca pagamenti duplicati.
     */
    public function testPagamentoServiceRegistraPrezzoConcordatoEImpedisceDuplicati(): void
    {
        $abbonamentoId = $this->creaAbbonamento($this->utenteId, $this->tipoId, '68.00', 'Piano acquistato');
        $servizio = new PagamentoService(self::$connessione);

        $primo = $servizio->registra(['abbonamento_id' => (string) $abbonamentoId, 'metodo_pagamento' => 'CONTANTI']);
        $secondo = $servizio->registra(['abbonamento_id' => (string) $abbonamentoId, 'metodo_pagamento' => 'CARTA']);

        self::assertSame('ok', $primo['esito']);
        self::assertSame('errore', $secondo['esito']);
        self::assertSame('68.00', (new PagamentoRepository(self::$connessione))->trovaPerId($primo['id'])['importo']);
    }

    /**
     * Verifica che la ricevuta conservi i dati storici dell'acquisto e impedisca duplicati.
     */
    public function testRicevutaConservaDatiStoriciEImpedisceDuplicati(): void
    {
        $abbonamentoId = $this->creaAbbonamento($this->utenteId, $this->tipoId, '68.00', 'Piano storico');
        $pagamentoId = (new PagamentoRepository(self::$connessione))->crea($abbonamentoId, '68.00', 'CARTA');
        $ricevute = new RicevutaRepository(self::$connessione);

        $id = $ricevute->crea($pagamentoId, 'Ada', 'Verdi');
        self::$connessione->execute_query('UPDATE utenti SET nome = ? WHERE id = ?', ['Modificato', $this->utenteId]);

        $ricevuta = $ricevute->trovaPerId($id);
        self::assertSame('Ada', $ricevuta['nome_iscritto']);
        self::assertSame('Piano storico', $ricevuta['abbonamento']);
        self::assertSame([$id], array_column($ricevute->elencaPerUtente($this->utenteId), 'id'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1062);
        $ricevute->crea($pagamentoId, 'Ada', 'Verdi');
    }

    /**
     * Verifica che gli incassi sommino e raggruppino solo i pagamenti con ricevuta nel periodo.
     */
    public function testIncassiSommaERaggruppaSoloPagamentiConRicevutaNelPeriodo(): void
    {
        $pagamenti = new PagamentoRepository(self::$connessione);
        $ricevute = new RicevutaRepository(self::$connessione);
        $tipoB = $this->creaTipo('Piano B', '90.00');

        $abbA = $this->creaAbbonamento($this->utenteId, $this->tipoId, '100.25', 'Storico A');
        $abbB = $this->creaAbbonamento($this->utenteId, $tipoB, '80.50', 'Storico B');
        $abbSenzaRicevuta = $this->creaAbbonamento($this->utenteId, $tipoB, '50.00', 'Senza ricevuta');

        foreach ([[$abbA, '100.25', true], [$abbB, '80.50', true], [$abbSenzaRicevuta, '50.00', false]] as [$abb, $imp, $conRic]) {
            $pagId = $pagamenti->crea($abb, $imp, 'CARTA');
            self::$connessione->execute_query('UPDATE pagamenti SET data_pagamento = ? WHERE id = ?', ['2026-12-15 12:00:00', $pagId]);
            if ($conRic) {
                $ricevute->crea($pagId, 'Ada', 'Verdi');
            }
        }

        self::assertSame('180.75', $pagamenti->sommaIncassiConRicevuta('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
        self::assertSame('0.00', $pagamenti->sommaIncassiConRicevuta('2026-11-01 00:00:00', '2026-12-01 00:00:00'));
        self::assertSame([
            ['tipo_abbonamento_id' => $this->tipoId, 'nome' => 'Piano A', 'totale' => '100.25'],
            ['tipo_abbonamento_id' => $tipoB, 'nome' => 'Piano B', 'totale' => '80.50'],
        ], $pagamenti->elencaIncassiRaggruppatiPerTipo('2026-12-01 00:00:00', '2027-01-01 00:00:00'));
    }

    /**
     * Inserisce un tipo di abbonamento a pacchetto nel database di prova e restituisce il suo ID.
     *
     * @param string $nome Nome del piano.
     * @param string $prezzo Prezzo del piano in formato decimale.
     * @return int
     */
    private function creaTipo(string $nome, string $prezzo): int
    {
        self::$connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi) VALUES (?, ?, ?, ?, ?)',
            [$nome, 'PACCHETTO', $prezzo, 8, '["CORSI"]']
        );
        return (int) self::$connessione->insert_id;
    }

    /**
     * Inserisce un abbonamento associato a utente e piano e restituisce il suo ID.
     *
     * @param int $utenteId ID dell'utente intestatario.
     * @param int $tipoId ID del tipo di abbonamento.
     * @param string $prezzo Prezzo concordato dell'abbonamento.
     * @param string $nome Nome del piano salvato al momento dell'acquisto.
     * @return int
     */
    private function creaAbbonamento(int $utenteId, int $tipoId, string $prezzo, string $nome): int
    {
        self::$connessione->execute_query(
            'INSERT INTO abbonamenti (utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato) VALUES (?, ?, ?, ?)',
            [$utenteId, $tipoId, $prezzo, $nome]
        );
        return (int) self::$connessione->insert_id;
    }
}
