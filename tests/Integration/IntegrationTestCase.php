<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use PHPUnit\Framework\TestCase;

/** Classe base per i test di integrazione su database temporaneo isolato. */
abstract class IntegrationTestCase extends TestCase
{
    protected static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;

    /**
     * Restituisce i file SQL di migration necessari al test.
     *
     * @return string[]
     */
    abstract protected static function migrazioni(): array;

    /** Indica se ogni test va eseguito in una transazione con rollback automatico. */
    protected static function usaTransazione(): bool
    {
        return true;
    }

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

        $nome = 'fitslot_test_' . bin2hex(random_bytes(8));

        try {
            self::$connessione->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseProva = $nome;
            self::$connessione->select_db($nome);

            foreach (static::migrazioni() as $file) {
                self::eseguiMigration($file);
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
        if (static::usaTransazione()) {
            self::$connessione->begin_transaction();
        }
    }

    protected function tearDown(): void
    {
        self::$connessione?->rollback();
    }

    /**
     * Svuota le tabelle indicate nel database temporaneo.
     *
     * @param string[] $tabelle
     */
    protected function svuotaTabelle(array $tabelle): void
    {
        foreach ($tabelle as $tabella) {
            self::$connessione->query("DELETE FROM $tabella");
        }
    }

    protected static function eseguiMigration(string $file): void
    {
        $percorso = dirname(__DIR__, 2) . '/database/migrations/' . $file;
        $sql = file_get_contents($percorso);
        self::assertNotFalse($sql, "Impossibile leggere la migration $file");

        self::$connessione->multi_query($sql);

        do {
            $risultato = self::$connessione->store_result();
            if ($risultato instanceof mysqli_result) {
                $risultato->free();
            }
        } while (self::$connessione->more_results() && self::$connessione->next_result());
    }
}
