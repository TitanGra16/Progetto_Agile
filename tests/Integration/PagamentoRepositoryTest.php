<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use PHPUnit\Framework\TestCase;

final class PagamentoRepositoryTest extends TestCase
{
    private ?mysqli $connessione = null;
    private PagamentoRepository $repository;
    private int $abbonamentoId;
    private int $utenteId;
    private int $tipoId;

    protected function setUp(): void
    {
        $this->connessione = Database::connetti();
        $this->connessione->begin_transaction();
        $this->repository = new PagamentoRepository($this->connessione);

        $this->connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito)
             VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Pagamento', '2000-01-01', 'test-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        $utenteId = (int) $this->connessione->insert_id;
        $this->utenteId = $utenteId;
        $this->connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi)
             VALUES (?, ?, ?, ?, ?)',
            ['Test pagamento', 'PACCHETTO', '85.00', 8, '["CORSI"]']
        );
        $tipoId = (int) $this->connessione->insert_id;
        $this->tipoId = $tipoId;
        $this->connessione->execute_query(
            'INSERT INTO abbonamenti (utente_id, tipo_abbonamento_id, prezzo_concordato) VALUES (?, ?, ?)',
            [$utenteId, $tipoId, '68.00']
        );
        $this->abbonamentoId = (int) $this->connessione->insert_id;
    }

    protected function tearDown(): void
    {
        $this->connessione?->rollback();
        $this->connessione?->close();
    }

    public function testCreaELeggeIlPagamentoConDataDelServer(): void
    {
        $prima = $this->connessione->query('SELECT CURRENT_TIMESTAMP')->fetch_row()[0];
        $id = $this->repository->crea($this->abbonamentoId, '68.00', 'CONTANTI');
        $dopo = $this->connessione->query('SELECT CURRENT_TIMESTAMP')->fetch_row()[0];
        $pagamento = $this->repository->trovaPerId($id);

        self::assertGreaterThan(0, $id);
        self::assertNotNull($pagamento);
        self::assertSame($id, $pagamento['id']);
        self::assertSame($this->abbonamentoId, $pagamento['abbonamento_id']);
        self::assertSame('68.00', $pagamento['importo']);
        self::assertSame('CONTANTI', $pagamento['metodo_pagamento']);
        self::assertGreaterThanOrEqual($prima, $pagamento['data_pagamento']);
        self::assertLessThanOrEqual($dopo, $pagamento['data_pagamento']);
    }

    public function testSalvaCartaESenzaPerdereCentesimi(): void
    {
        $this->connessione->execute_query(
            'UPDATE abbonamenti SET prezzo_concordato = ? WHERE id = ?',
            ['99999999.99', $this->abbonamentoId]
        );
        $id = $this->repository->crea($this->abbonamentoId, '99999999.99', 'CARTA');
        $pagamento = $this->repository->trovaPerId($id);

        self::assertNotNull($pagamento);
        self::assertSame('99999999.99', $pagamento['importo']);
        self::assertSame('CARTA', $pagamento['metodo_pagamento']);
    }

    public function testRestituisceNullPerPagamentoInesistente(): void
    {
        $id = $this->repository->crea($this->abbonamentoId, '68.00', 'CONTANTI');
        $this->connessione->rollback();

        self::assertNull($this->repository->trovaPerId($id));
    }

    public function testDuplicatoRestituisceErroreSenzaDettagliSql(): void
    {
        $id = $this->repository->crea($this->abbonamentoId, '68.00', 'CONTANTI');

        try {
            $this->repository->crea($this->abbonamentoId, '68.00', 'CARTA');
            self::fail('Il pagamento duplicato deve essere rifiutato.');
        } catch (RuntimeException $errore) {
            self::assertSame(1062, $errore->getCode());
            self::assertSame('Impossibile registrare il pagamento.', $errore->getMessage());
            self::assertInstanceOf(mysqli_sql_exception::class, $errore->getPrevious());
        }

        self::assertSame('CONTANTI', $this->repository->trovaPerId($id)['metodo_pagamento']);
    }

    public function testRifiutaAcquistoInesistente(): void
    {
        $this->connessione->execute_query('DELETE FROM abbonamenti WHERE id = ?', [$this->abbonamentoId]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionCode(1452);
        $this->expectExceptionMessage('Impossibile registrare il pagamento.');

        $this->repository->crea($this->abbonamentoId, '68.00', 'CONTANTI');
    }

    public function testSalvataggioPartecipaAllaTransazioneDelChiamante(): void
    {
        $id = $this->repository->crea($this->abbonamentoId, '68.00', 'CARTA');
        $this->connessione->rollback();

        self::assertNull($this->repository->trovaPerId($id));
        $risultato = $this->connessione->execute_query('SELECT id FROM abbonamenti WHERE id = ?', [$this->abbonamentoId]);
        self::assertNull($risultato->fetch_assoc());
    }

    public function testStoricoIncludePagamentiSenzaRicevutaEOrdinaPerDataEId(): void
    {
        $this->connessione->execute_query(
            'UPDATE abbonamenti SET nome_acquistato = ? WHERE id = ?',
            ['Piano acquistato', $this->abbonamentoId]
        );
        $primo = $this->repository->crea($this->abbonamentoId, '68.00', 'CARTA');
        $secondo = $this->repository->crea($this->creaAbbonamento($this->utenteId), '85.00', 'CONTANTI');
        $terzo = $this->repository->crea($this->creaAbbonamento($this->utenteId), '85.00', 'CARTA');

        foreach ([$primo => '2026-12-10 10:00:00', $secondo => '2026-12-01 10:00:00', $terzo => '2026-12-10 10:00:00'] as $id => $data) {
            $this->connessione->execute_query('UPDATE pagamenti SET data_pagamento = ? WHERE id = ?', [$data, $id]);
        }
        $this->connessione->execute_query(
            'INSERT INTO ricevute (pagamento_id, nome_iscritto, cognome_iscritto) VALUES (?, ?, ?)',
            [$primo, 'Test', 'Pagamento']
        );
        $ricevutaId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query('UPDATE tipi_abbonamento SET nome = ? WHERE id = ?', ['Nuovo nome del catalogo', $this->tipoId]);

        $storico = $this->repository->elencaPerUtente($this->utenteId);

        self::assertSame([$terzo, $primo, $secondo], array_column($storico, 'id'));
        self::assertNull($storico[0]['ricevuta_id']);
        self::assertSame($ricevutaId, $storico[1]['ricevuta_id']);
        self::assertNull($storico[2]['ricevuta_id']);
        self::assertSame('Piano acquistato', $storico[1]['abbonamento']);
        self::assertSame('68.00', $storico[1]['importo']);
        self::assertSame('CARTA', $storico[1]['metodo_pagamento']);
        self::assertSame($this->abbonamentoId, $storico[1]['abbonamento_id']);
    }

    public function testStoricoNonIncludePagamentiDiAltriUtenti(): void
    {
        $mioPagamento = $this->repository->crea($this->abbonamentoId, '68.00', 'CARTA');
        $this->connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Altro', 'Iscritto', '2000-01-01', 'storico-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        $altroUtenteId = (int) $this->connessione->insert_id;
        $altroPagamento = $this->repository->crea($this->creaAbbonamento($altroUtenteId), '85.00', 'CONTANTI');

        self::assertSame([$mioPagamento], array_column($this->repository->elencaPerUtente($this->utenteId), 'id'));
        self::assertSame([$altroPagamento], array_column($this->repository->elencaPerUtente($altroUtenteId), 'id'));
    }

    public function testStoricoVuotoPerUtenteSenzaPagamenti(): void
    {
        self::assertSame([], $this->repository->elencaPerUtente($this->utenteId));
        self::assertSame([], $this->repository->elencaPerUtente(0));
    }

    private function creaAbbonamento(int $utenteId): int
    {
        $this->connessione->execute_query(
            'INSERT INTO abbonamenti (utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato) VALUES (?, ?, ?, ?)',
            [$utenteId, $this->tipoId, '85.00', 'Altro piano acquistato']
        );

        return (int) $this->connessione->insert_id;
    }
}
