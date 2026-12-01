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
        $this->connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi)
             VALUES (?, ?, ?, ?, ?)',
            ['Test pagamento', 'PACCHETTO', '85.00', 8, '["CORSI"]']
        );
        $tipoId = (int) $this->connessione->insert_id;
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
}
