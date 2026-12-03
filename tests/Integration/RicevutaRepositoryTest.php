<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use PHPUnit\Framework\TestCase;

final class RicevutaRepositoryTest extends TestCase
{
    private ?mysqli $connessione = null;
    private RicevutaRepository $repository;
    private int $utenteId;
    private int $tipoId;
    private int $pagamentoId;

    protected function setUp(): void
    {
        $this->connessione = Database::connetti();
        $this->connessione->begin_transaction();
        $this->repository = new RicevutaRepository($this->connessione);

        $this->connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito)
             VALUES (?, ?, ?, ?, ?)',
            ['Ada', 'Verdi', '2000-01-01', 'ricevuta-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        $this->utenteId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi)
             VALUES (?, ?, ?, ?, ?)',
            ['Piano di catalogo', 'PACCHETTO', '85.00', 8, '["CORSI"]']
        );
        $this->tipoId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query(
            'INSERT INTO abbonamenti
             (utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato)
             VALUES (?, ?, ?, ?)',
            [$this->utenteId, $this->tipoId, '68.00', 'Piano acquistato']
        );
        $abbonamentoId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query(
            'INSERT INTO pagamenti (abbonamento_id, importo, metodo_pagamento) VALUES (?, ?, ?)',
            [$abbonamentoId, '68.00', 'CARTA']
        );
        $this->pagamentoId = (int) $this->connessione->insert_id;
    }

    protected function tearDown(): void
    {
        $this->connessione?->rollback();
        $this->connessione?->close();
    }

    public function testCreaERicercaRicevutaPerIdEPagamento(): void
    {
        $id = $this->repository->crea($this->pagamentoId, 'Ada', 'Verdi');
        $perId = $this->repository->trovaPerId($id);
        $perPagamento = $this->repository->trovaPerPagamento($this->pagamentoId);

        self::assertGreaterThan(0, $id);
        self::assertSame($perId, $perPagamento);
        self::assertSame($id, $perId['id']);
        self::assertSame($this->pagamentoId, $perId['pagamento_id']);
        self::assertSame($this->utenteId, $perId['utente_id']);
        self::assertSame('Ada', $perId['nome_iscritto']);
        self::assertSame('Verdi', $perId['cognome_iscritto']);
        self::assertSame('Piano acquistato', $perId['abbonamento']);
        self::assertSame('68.00', $perId['importo']);
        self::assertSame('CARTA', $perId['metodo_pagamento']);
        self::assertNotEmpty($perId['data_pagamento']);
    }

    public function testConservaDatiStoriciDellaRicevuta(): void
    {
        $id = $this->repository->crea($this->pagamentoId, 'Ada', 'Verdi');
        $this->connessione->execute_query(
            'UPDATE utenti SET nome = ?, cognome = ? WHERE id = ?',
            ['Nome', 'Aggiornato', $this->utenteId]
        );
        $this->connessione->execute_query(
            'UPDATE tipi_abbonamento SET nome = ? WHERE id = ?',
            ['Nome di catalogo aggiornato', $this->tipoId]
        );

        $ricevuta = $this->repository->trovaPerId($id);
        self::assertSame('Ada', $ricevuta['nome_iscritto']);
        self::assertSame('Verdi', $ricevuta['cognome_iscritto']);
        self::assertSame('Piano acquistato', $ricevuta['abbonamento']);
        self::assertSame('68.00', $ricevuta['importo']);
    }

    public function testElencaSoloLeRicevuteDellIscritto(): void
    {
        $prima = $this->repository->crea($this->pagamentoId, 'Ada', 'Verdi');
        $altroPagamentoId = $this->creaPagamentoPerAltroUtente();
        $altra = $this->repository->crea($altroPagamentoId, 'Lia', 'Neri');

        $ricevute = $this->repository->elencaPerUtente($this->utenteId);
        self::assertSame([$prima], array_column($ricevute, 'id'));
        self::assertSame($this->utenteId, $ricevute[0]['utente_id']);
        self::assertSame([], $this->repository->elencaPerUtente(0));
        $ricevutaAltra = $this->repository->trovaPerPagamento($altroPagamentoId);
        self::assertSame([$altra], array_column($this->repository->elencaPerUtente($ricevutaAltra['utente_id']), 'id'));
    }

    public function testNonSalvaDueRicevutePerLoStessoPagamento(): void
    {
        $this->repository->crea($this->pagamentoId, 'Ada', 'Verdi');

        try {
            $this->repository->crea($this->pagamentoId, 'Ada', 'Verdi');
            self::fail('Il pagamento non deve avere ricevute duplicate.');
        } catch (RuntimeException $errore) {
            self::assertSame(1062, $errore->getCode());
            self::assertSame('Impossibile salvare la ricevuta.', $errore->getMessage());
        }
    }

    public function testRestituisceNullPerRicevuteInesistenti(): void
    {
        self::assertNull($this->repository->trovaPerId(0));
        self::assertNull($this->repository->trovaPerPagamento(0));
    }

    public function testRifiutaPagamentiInesistenti(): void
    {
        try {
            $this->repository->crea(0, 'Ada', 'Verdi');
            self::fail('Una ricevuta deve riferirsi a un pagamento esistente.');
        } catch (RuntimeException $errore) {
            self::assertSame(1452, $errore->getCode());
            self::assertSame('Impossibile salvare la ricevuta.', $errore->getMessage());
        }
    }

    public function testLaRicevutaPartecipaAllaTransazioneDelChiamante(): void
    {
        $id = $this->repository->crea($this->pagamentoId, 'Ada', 'Verdi');
        $this->connessione->rollback();

        self::assertNull($this->repository->trovaPerId($id));
    }

    private function creaPagamentoPerAltroUtente(): int
    {
        $this->connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito)
             VALUES (?, ?, ?, ?, ?)',
            ['Lia', 'Neri', '2000-01-01', 'altra-ricevuta-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        $altroUtenteId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query(
            'INSERT INTO abbonamenti
             (utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato)
             VALUES (?, ?, ?, ?)',
            [$altroUtenteId, $this->tipoId, '68.00', 'Piano acquistato']
        );
        $abbonamentoId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query(
            'INSERT INTO pagamenti (abbonamento_id, importo, metodo_pagamento) VALUES (?, ?, ?)',
            [$abbonamentoId, '68.00', 'CONTANTI']
        );

        return (int) $this->connessione->insert_id;
    }
}
