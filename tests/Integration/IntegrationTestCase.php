<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use PHPUnit\Framework\TestCase;

/**
 * Classe base per i test di integrazione su un database temporaneo isolato.
 */
abstract class IntegrationTestCase extends TestCase
{
    protected static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;

    /**
     * Restituisce l'elenco dei file SQL di migrazione da eseguire prima della classe di test.
     *
     * @return string[]
     */
    abstract protected static function migrazioni(): array;

    /**
     * Indica se racchiudere ogni singolo test in una transazione con rollback automatico.
     *
     * @return bool
     */
    protected static function usaTransazione(): bool
    {
        return true;
    }

    /**
     * Crea il database temporaneo di prova ed esegue le migrazioni richieste.
     */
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

    /**
     * Elimina il database temporaneo di prova e chiude la connessione.
     */
    public static function tearDownAfterClass(): void
    {
        if (self::$databaseProva !== null && self::$connessione !== null) {
            self::$connessione->query('DROP DATABASE `' . self::$databaseProva . '`');
            self::$databaseProva = null;
        }

        self::$connessione?->close();
        self::$connessione = null;
    }

    /**
     * Avvia la transazione prima di ogni test se abilitata dalla sottoclasse.
     */
    protected function setUp(): void
    {
        if (static::usaTransazione()) {
            self::$connessione->begin_transaction();
        }
    }

    /**
     * Esegue il rollback della transazione al termine di ogni test.
     */
    protected function tearDown(): void
    {
        self::$connessione?->rollback();
    }

    /**
     * Elimina tutte le righe dalle tabelle indicate nell'ordine fornito.
     *
     * @param string[] $tabelle Elenco dei nomi delle tabelle da svuotare.
     */
    protected function svuotaTabelle(array $tabelle): void
    {
        foreach ($tabelle as $tabella) {
            self::$connessione->query("DELETE FROM $tabella");
        }
    }

    /**
     * Restituisce il numero totale di righe presenti nella tabella indicata.
     *
     * @param string $tabella Nome della tabella da interrogare.
     * @return int
     */
    protected function contaRighe(string $tabella): int
    {
        return (int) self::$connessione->query("SELECT COUNT(*) FROM $tabella")->fetch_row()[0];
    }

    /**
     * Inserisce un utente di prova nella tabella utenti e restituisce il suo ID.
     *
     * @param string $nome Nome dell'utente.
     * @param string $cognome Cognome dell'utente.
     * @param string|null $email Indirizzo email opzionale; se nullo viene generato casualmente.
     * @param string $recapito Recapito telefonico dell'utente.
     * @return int
     */
    protected function inserisciUtente(
        string $nome = 'Mario',
        string $cognome = 'Rossi',
        ?string $email = null,
        string $recapito = '3331234567'
    ): int {
        $email ??= 'utente-' . bin2hex(random_bytes(6)) . '@example.test';
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            [$nome, $cognome, '1995-05-10', $email, $recapito]
        );

        return (int) self::$connessione->insert_id;
    }

    /**
     * Esegue un file SQL dalla cartella delle migrazioni sul database di prova.
     *
     * @param string $file Nome del file SQL da eseguire.
     */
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
