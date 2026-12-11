<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use PHPUnit\Framework\TestCase;

final class UtenteRepositoryTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;
    private UtenteRepository $repository;
    private int $utenteId;
    private int $altroUtenteId;

    public static function setUpBeforeClass(): void
    {
        $configurazione = Database::leggiConfigurazione();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::$connessione = new mysqli(
            $configurazione['indirizzo'], $configurazione['utente'],
            $configurazione['password'], '', $configurazione['porta']
        );
        self::$connessione->set_charset('utf8mb4');
        $nome = 'fitslot_test_recapiti_' . bin2hex(random_bytes(8));
        try {
            self::$connessione->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseProva = $nome;
            self::$connessione->select_db($nome);
            $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/01-crea-utenti.sql');
            self::assertNotFalse($sql);
            self::$connessione->query($sql);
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
        $this->repository = new UtenteRepository(self::$connessione);
        $this->utenteId = $this->creaUtente('primo@example.test', '3200000001');
        $this->altroUtenteId = $this->creaUtente('secondo@example.test', '3200000002');
    }

    protected function tearDown(): void
    {
        self::$connessione?->rollback();
    }

    public function testAggiornaERileggeIlRecapitoSenzaCambiareAltriDatiOUtenti(): void
    {
        $prima = $this->repository->trovaPerId($this->utenteId);
        $altroUtente = $this->repository->trovaPerId($this->altroUtenteId);

        $this->repository->aggiornaRecapito($this->utenteId, '+393201234567');

        $lettura = new UtenteRepository(self::$connessione);
        self::assertSame(
            array_replace($prima, ['recapito' => '+393201234567']),
            $lettura->trovaPerId($this->utenteId)
        );
        self::assertSame($altroUtente, $lettura->trovaPerId($this->altroUtenteId));
    }

    public function testIdInesistenteNonModificaGliUtentiEsistenti(): void
    {
        $prima = $this->repository->trovaPerId($this->utenteId);
        $altroUtente = $this->repository->trovaPerId($this->altroUtenteId);

        $this->repository->aggiornaRecapito(0, '3299999999');

        self::assertSame($prima, $this->repository->trovaPerId($this->utenteId));
        self::assertSame($altroUtente, $this->repository->trovaPerId($this->altroUtenteId));
        self::assertNull($this->repository->trovaPerId(0));
    }

    public function testAggiornamentoRispettaIlRollbackDelChiamante(): void
    {
        // Salva i dati iniziali, poi annulla soltanto la modifica del recapito.
        self::$connessione->query('SAVEPOINT prima_del_recapito');
        $this->repository->aggiornaRecapito($this->utenteId, '3299999999');
        self::assertSame('3299999999', $this->repository->trovaPerId($this->utenteId)['recapito']);

        self::$connessione->query('ROLLBACK TO SAVEPOINT prima_del_recapito');

        self::assertSame('3200000001', $this->repository->trovaPerId($this->utenteId)['recapito']);
    }

    private function creaUtente(string $email, string $recapito): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Recapito', '2000-01-01', $email, $recapito]
        );
        return (int) self::$connessione->insert_id;
    }
}
