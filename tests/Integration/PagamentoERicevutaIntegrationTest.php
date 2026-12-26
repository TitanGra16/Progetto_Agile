<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Service\PagamentoService;

/** Test di integrazione per PagamentoRepository, PagamentoService e RicevutaRepository. */
final class PagamentoERicevutaIntegrationTest extends IntegrationTestCase
{
    private PagamentoRepository $pagamenti;
    private RicevutaRepository $ricevute;
    private int $utenteId;
    private int $tipoId;
    private int $abbonamentoId;

    protected static function usaTransazione(): bool
    {
        return false;
    }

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

    protected function setUp(): void
    {
        parent::setUp();
        $this->pagamenti = new PagamentoRepository(self::$connessione);
        $this->ricevute = new RicevutaRepository(self::$connessione);

        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Ada', 'Verdi', '2000-01-01', 'test-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        $this->utenteId = (int) self::$connessione->insert_id;
        self::$connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi) VALUES (?, ?, ?, ?, ?)',
            ['Piano di catalogo', 'PACCHETTO', '85.00', 8, '["CORSI"]']
        );
        $this->tipoId = (int) self::$connessione->insert_id;
        $this->abbonamentoId = $this->creaAbbonamento($this->utenteId, '68.00', 'Piano acquistato');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->svuotaTabelle(['ricevute', 'pagamenti', 'abbonamenti', 'tipi_abbonamento', 'utenti']);
    }

    public function testCreaELeggeIlPagamentoConDataDelServer(): void
    {
        $prima = self::$connessione->query('SELECT CURRENT_TIMESTAMP')->fetch_row()[0];
        $id = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CONTANTI');
        $dopo = self::$connessione->query('SELECT CURRENT_TIMESTAMP')->fetch_row()[0];
        $pagamento = $this->pagamenti->trovaPerId($id);

        self::assertGreaterThan(0, $id);
        self::assertSame($this->abbonamentoId, $pagamento['abbonamento_id']);
        self::assertSame('68.00', $pagamento['importo']);
        self::assertSame('CONTANTI', $pagamento['metodo_pagamento']);
        self::assertGreaterThanOrEqual($prima, $pagamento['data_pagamento']);
        self::assertLessThanOrEqual($dopo, $pagamento['data_pagamento']);
    }

    public function testSalvaCartaESenzaPerdereCentesimi(): void
    {
        self::$connessione->execute_query('UPDATE abbonamenti SET prezzo_concordato = ? WHERE id = ?', ['99999999.99', $this->abbonamentoId]);
        $id = $this->pagamenti->crea($this->abbonamentoId, '99999999.99', 'CARTA');
        $pagamento = $this->pagamenti->trovaPerId($id);

        self::assertSame('99999999.99', $pagamento['importo']);
        self::assertSame('CARTA', $pagamento['metodo_pagamento']);
    }

    public function testRestituisceNullPerPagamentoInesistente(): void
    {
        self::assertNull($this->pagamenti->trovaPerId(999999));
    }

    public function testDuplicatoRestituisceErroreSenzaDettagliSql(): void
    {
        $id = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CONTANTI');
        try {
            $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
            self::fail('Il pagamento duplicato deve essere rifiutato.');
        } catch (RuntimeException $errore) {
            self::assertSame(1062, $errore->getCode());
            self::assertSame('Impossibile registrare il pagamento.', $errore->getMessage());
            self::assertInstanceOf(mysqli_sql_exception::class, $errore->getPrevious());
        }
        self::assertSame('CONTANTI', $this->pagamenti->trovaPerId($id)['metodo_pagamento']);
    }

    public function testRifiutaAcquistoInesistente(): void
    {
        self::$connessione->execute_query('DELETE FROM abbonamenti WHERE id = ?', [$this->abbonamentoId]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1452);
        $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CONTANTI');
    }

    public function testSalvataggioPartecipaAllaTransazioneDelChiamante(): void
    {
        self::$connessione->begin_transaction();
        $id = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
        self::$connessione->rollback();

        self::assertNull($this->pagamenti->trovaPerId($id));
    }

    public function testStoricoIncludePagamentiSenzaRicevutaEOrdinaPerDataEId(): void
    {
        $primo = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
        $secondo = $this->pagamenti->crea($this->creaAbbonamento($this->utenteId), '85.00', 'CONTANTI');
        $terzo = $this->pagamenti->crea($this->creaAbbonamento($this->utenteId), '85.00', 'CARTA');

        foreach ([$primo => '2026-12-10 10:00:00', $secondo => '2026-12-01 10:00:00', $terzo => '2026-12-10 10:00:00'] as $id => $data) {
            self::$connessione->execute_query('UPDATE pagamenti SET data_pagamento = ? WHERE id = ?', [$data, $id]);
        }
        $ricevutaId = $this->ricevute->crea($primo, 'Ada', 'Verdi');
        self::$connessione->execute_query('UPDATE tipi_abbonamento SET nome = ? WHERE id = ?', ['Nuovo nome catalogo', $this->tipoId]);

        $storico = $this->pagamenti->elencaPerUtente($this->utenteId);
        self::assertSame([$terzo, $primo, $secondo], array_column($storico, 'id'));
        self::assertNull($storico[0]['ricevuta_id']);
        self::assertSame($ricevutaId, $storico[1]['ricevuta_id']);
        self::assertSame('Piano acquistato', $storico[1]['abbonamento']);
    }

    public function testStoricoNonIncludePagamentiDiAltriUtenti(): void
    {
        $mio = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
        $altroUtente = $this->creaAltroUtente();
        $altro = $this->pagamenti->crea($this->creaAbbonamento($altroUtente), '85.00', 'CONTANTI');

        self::assertSame([$mio], array_column($this->pagamenti->elencaPerUtente($this->utenteId), 'id'));
        self::assertSame([$altro], array_column($this->pagamenti->elencaPerUtente($altroUtente), 'id'));
    }

    public function testStoricoVuotoPerUtenteSenzaPagamenti(): void
    {
        self::assertSame([], $this->pagamenti->elencaPerUtente($this->utenteId));
        self::assertSame([], $this->pagamenti->elencaPerUtente(0));
    }

    public function testServizioRegistraIlPrezzoConcordatoEImpedisceIlDuplicato(): void
    {
        $servizio = new PagamentoService(self::$connessione);
        $primo = $servizio->registra(['abbonamento_id' => (string) $this->abbonamentoId, 'metodo_pagamento' => 'CONTANTI']);
        $secondo = $servizio->registra(['abbonamento_id' => (string) $this->abbonamentoId, 'metodo_pagamento' => 'CARTA']);

        self::assertSame('ok', $primo['esito']);
        self::assertSame('errore', $secondo['esito']);
        self::assertSame('68.00', $this->pagamenti->trovaPerId($primo['id'])['importo']);
    }

    public function testCreaERicercaRicevutaPerIdEPagamento(): void
    {
        $pagamentoId = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
        $id = $this->ricevute->crea($pagamentoId, 'Ada', 'Verdi');
        $perId = $this->ricevute->trovaPerId($id);

        self::assertSame($perId, $this->ricevute->trovaPerPagamento($pagamentoId));
        self::assertSame('Ada', $perId['nome_iscritto']);
        self::assertSame('Piano acquistato', $perId['abbonamento']);
        self::assertSame('68.00', $perId['importo']);
    }

    public function testConservaDatiStoriciDellaRicevuta(): void
    {
        $pagamentoId = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
        $id = $this->ricevute->crea($pagamentoId, 'Ada', 'Verdi');
        self::$connessione->execute_query('UPDATE utenti SET nome = ?, cognome = ? WHERE id = ?', ['Nome', 'Aggiornato', $this->utenteId]);
        self::$connessione->execute_query('UPDATE tipi_abbonamento SET nome = ? WHERE id = ?', ['Catalogo aggiornato', $this->tipoId]);

        $ricevuta = $this->ricevute->trovaPerId($id);
        self::assertSame('Ada', $ricevuta['nome_iscritto']);
        self::assertSame('Piano acquistato', $ricevuta['abbonamento']);
    }

    public function testElencaSoloLeRicevuteDellIscritto(): void
    {
        $prima = $this->ricevute->crea($this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA'), 'Ada', 'Verdi');
        $altroUtente = $this->creaAltroUtente();
        $altra = $this->ricevute->crea($this->pagamenti->crea($this->creaAbbonamento($altroUtente), '68.00', 'CONTANTI'), 'Lia', 'Neri');

        self::assertSame([$prima], array_column($this->ricevute->elencaPerUtente($this->utenteId), 'id'));
        self::assertSame([$altra], array_column($this->ricevute->elencaPerUtente($altroUtente), 'id'));
        self::assertSame([], $this->ricevute->elencaPerUtente(0));
    }

    public function testNonSalvaDueRicevutePerLoStessoPagamento(): void
    {
        $pagamentoId = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
        $this->ricevute->crea($pagamentoId, 'Ada', 'Verdi');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1062);
        $this->ricevute->crea($pagamentoId, 'Ada', 'Verdi');
    }

    public function testRestituisceNullPerRicevuteInesistenti(): void
    {
        self::assertNull($this->ricevute->trovaPerId(0));
        self::assertNull($this->ricevute->trovaPerPagamento(0));
    }

    public function testRifiutaRicevutaPerPagamentiInesistenti(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1452);
        $this->ricevute->crea(0, 'Ada', 'Verdi');
    }

    public function testLaRicevutaPartecipaAllaTransazioneDelChiamante(): void
    {
        $pagamentoId = $this->pagamenti->crea($this->abbonamentoId, '68.00', 'CARTA');
        self::$connessione->begin_transaction();
        $id = $this->ricevute->crea($pagamentoId, 'Ada', 'Verdi');
        self::$connessione->rollback();

        self::assertNull($this->ricevute->trovaPerId($id));
    }

    private function creaAltroUtente(): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Lia', 'Neri', '2000-01-01', 'altro-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        return (int) self::$connessione->insert_id;
    }

    private function creaAbbonamento(int $utenteId, string $prezzo = '85.00', string $nome = 'Altro piano'): int
    {
        self::$connessione->execute_query(
            'INSERT INTO abbonamenti (utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato) VALUES (?, ?, ?, ?)',
            [$utenteId, $this->tipoId, $prezzo, $nome]
        );
        return (int) self::$connessione->insert_id;
    }
}
