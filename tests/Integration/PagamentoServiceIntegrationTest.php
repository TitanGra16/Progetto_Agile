<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use Ladythelemons\Fitslot\Service\PagamentoService;
use PHPUnit\Framework\TestCase;

final class PagamentoServiceIntegrationTest extends TestCase
{
    private ?mysqli $connessione = null;
    private ?int $utenteId = null;
    private ?int $tipoId = null;
    private ?int $abbonamentoId = null;

    protected function setUp(): void
    {
        $this->connessione = Database::connetti();
        $this->connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Pagamento servizio', '2000-01-01', 'test-' . bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        $this->utenteId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query(
            'INSERT INTO tipi_abbonamento (nome, categoria, prezzo, ingressi_totali, servizi_inclusi)
             VALUES (?, ?, ?, ?, ?)',
            ['Test pagamento', 'PACCHETTO', '85.00', 8, '["CORSI"]']
        );
        $this->tipoId = (int) $this->connessione->insert_id;
        $this->connessione->execute_query(
            'INSERT INTO abbonamenti (utente_id, tipo_abbonamento_id, prezzo_concordato) VALUES (?, ?, ?)',
            [$this->utenteId, $this->tipoId, '68.00']
        );
        $this->abbonamentoId = (int) $this->connessione->insert_id;
    }

    protected function tearDown(): void
    {
        if ($this->connessione === null) {
            return;
        }
        if ($this->abbonamentoId !== null) {
            $this->connessione->execute_query('DELETE FROM pagamenti WHERE abbonamento_id = ?', [$this->abbonamentoId]);
            $this->connessione->execute_query('DELETE FROM abbonamenti WHERE id = ?', [$this->abbonamentoId]);
        }
        if ($this->tipoId !== null) {
            $this->connessione->execute_query('DELETE FROM tipi_abbonamento WHERE id = ?', [$this->tipoId]);
        }
        if ($this->utenteId !== null) {
            $this->connessione->execute_query('DELETE FROM utenti WHERE id = ?', [$this->utenteId]);
        }
        $this->connessione->close();
    }

    public function testRegistraIlPrezzoConcordatoEImpedisceIlDuplicato(): void
    {
        $servizio = new PagamentoService($this->connessione);
        $primo = $servizio->registra([
            'abbonamento_id' => (string) $this->abbonamentoId,
            'metodo_pagamento' => 'CONTANTI',
        ]);
        $secondo = $servizio->registra([
            'abbonamento_id' => (string) $this->abbonamentoId,
            'metodo_pagamento' => 'CARTA',
        ]);

        self::assertSame('ok', $primo['esito']);
        self::assertSame('errore', $secondo['esito']);
        self::assertSame(
            '68.00',
            (new PagamentoRepository($this->connessione))->trovaPerId($primo['id'])['importo']
        );
    }
}
