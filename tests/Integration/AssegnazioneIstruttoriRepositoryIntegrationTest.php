<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use PHPUnit\Framework\TestCase;

final class AssegnazioneIstruttoriRepositoryIntegrationTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseTest = null;

    private AssegnazioneIstruttoriRepository $repository;

    private int $istruttoreA;
    private int $istruttoreB;
    private int $yoga;
    private int $pilates;
    private int $zumba;

    public static function setUpBeforeClass(): void
    {
        $config = Database::leggiConfigurazione();

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        $conn = new mysqli(
            $config['indirizzo'],
            $config['utente'],
            $config['password'],
            '',
            $config['porta']
        );

        $conn->set_charset('utf8mb4');

        $nome = 'fitslot_test_ue15_' . bin2hex(random_bytes(6));

        try {
            $conn->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseTest = $nome;
            $conn->select_db($nome);

            $migration = [
                '01-crea-utenti.sql',
                '03_crea_tabella_account.sql',
                '04-estende-account-attivazione.sql',
                '05-crea-ruoli-account.sql',
                '013-crea-sale.sql',
                '016-crea-corsi.sql',
                '14-crea-disponibilita-istruttori.sql',
                '17-crea-assegnazioni-istruttori-corsi.sql',
            ];

            foreach ($migration as $file) {
                $percorso = dirname(__DIR__, 2)
                    . '/database/migrations/' . $file;

                $sql = file_get_contents($percorso);

                if ($sql === false) {
                    throw new RuntimeException(
                        'Migration non trovata: ' . $file
                    );
                }

                try {
                    $conn->multi_query($sql);

                    do {
                        $risultato = $conn->store_result();

                        if ($risultato instanceof mysqli_result) {
                            $risultato->free();
                        }
                    } while ($conn->more_results() && $conn->next_result());

                } catch (mysqli_sql_exception $errore) {
                    throw new RuntimeException(
                        "Errore nella migration {$file}: {$errore->getMessage()}",
                        (int) $errore->getCode(),
                        $errore
                    );
                }
            }

            self::$connessione = $conn;

        } catch (Throwable $errore) {
            if (self::$databaseTest !== null) {
                $conn->query("DROP DATABASE `$nome`");
                self::$databaseTest = null;
            }

            $conn->close();
            throw $errore;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$connessione === null) {
            return;
        }

        if (self::$databaseTest !== null) {
            $nome = self::$databaseTest;
            self::$connessione->query("DROP DATABASE `$nome`");
        }

        self::$connessione->close();
        self::$connessione = null;
        self::$databaseTest = null;
    }

    protected function setUp(): void
    {
        $this->repository = new AssegnazioneIstruttoriRepository(
            self::$connessione
        );

        $this->istruttoreA = $this->creaIstruttore('Marco');
        $this->istruttoreB = $this->creaIstruttore('Luca');

        $salaA = $this->creaSala('Sala A');
        $salaB = $this->creaSala('Sala B');

        $this->yoga = $this->creaCorso(
            'Yoga', $salaA, '10:00', '11:00', 'lunedi'
        );

        $this->pilates = $this->creaCorso(
            'Pilates', $salaB, '10:30', '11:30', 'lunedi'
        );

        $this->zumba = $this->creaCorso(
            'Zumba', $salaA, '10:30', '11:30', 'martedi'
        );
    }

    protected function tearDown(): void
    {
        foreach ([
            'corsi_istruttori',
            'corsi_giorni',
            'corsi',
            'sale',
            'account_ruoli',
            'account',
            'utenti',
        ] as $tabella) {
            self::$connessione->query("DELETE FROM $tabella");
        }
    }

    public function testSalvaTitolareESupplente(): void
    {
        $this->repository->salva(
            $this->yoga,
            $this->istruttoreA,
            [$this->istruttoreB]
        );

        $assegnazioni = $this->repository->elencaPerCorso(
            $this->yoga
        );

        self::assertCount(2, $assegnazioni);

        self::assertSame(
            $this->istruttoreA,
            $assegnazioni[0]['account_id']
        );

        self::assertSame(
            'TITOLARE',
            $assegnazioni[0]['ruolo']
        );

        self::assertSame(
            $this->istruttoreB,
            $assegnazioni[1]['account_id']
        );

        self::assertSame(
            'SUPPLENTE',
            $assegnazioni[1]['ruolo']
        );
    }

    public function testRifiutaIstruttoreImpegnatoInAltroCorso(): void
    {
        $this->repository->salva(
            $this->yoga,
            $this->istruttoreA,
            []
        );

        try {
            $this->repository->salva(
                $this->pilates,
                $this->istruttoreB,
                [$this->istruttoreA]
            );

            self::fail('Il conflitto doveva essere rilevato.');

        } catch (DomainException $errore) {
            self::assertStringContainsString(
                'già assegnato',
                $errore->getMessage()
            );
        }

        self::assertCount(
            0,
            $this->repository->elencaPerCorso($this->pilates)
        );

        self::assertCount(
            1,
            $this->repository->elencaPerCorso($this->yoga)
        );
    }

    public function testPermetteAssegnazioniInGiorniDiversi(): void
    {
        $this->repository->salva(
            $this->yoga,
            $this->istruttoreA,
            []
        );

        $this->repository->salva(
            $this->zumba,
            $this->istruttoreA,
            []
        );

        self::assertCount(
            1,
            $this->repository->elencaPerCorso($this->yoga)
        );

        self::assertCount(
            1,
            $this->repository->elencaPerCorso($this->zumba)
        );
    }

    public function testErroreNonCancellaAssegnazionePrecedente(): void
    {
        $this->repository->salva(
            $this->yoga,
            $this->istruttoreA,
            []
        );

        try {
            // L'istruttore B viene inserito due volte:
            // come titolare e come supplente.
            $this->repository->salva(
                $this->yoga,
                $this->istruttoreB,
                [$this->istruttoreB]
            );

            self::fail('Il database doveva rifiutare il duplicato.');

        } catch (mysqli_sql_exception $errore) {
            self::assertSame(1062, $errore->getCode());
        }

        $assegnazioni = $this->repository->elencaPerCorso(
            $this->yoga
        );

        self::assertCount(1, $assegnazioni);

        self::assertSame(
            $this->istruttoreA,
            $assegnazioni[0]['account_id']
        );
    }

    private function creaIstruttore(string $nome): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti
                (nome, cognome, data_nascita, email, recapito)
             VALUES (?, ?, ?, ?, ?)',
            [
                $nome,
                'Test',
                '1995-01-01',
                bin2hex(random_bytes(8)) . '@example.test',
                '3331234567',
            ]
        );

        $id = (int) self::$connessione->insert_id;

        self::$connessione->execute_query(
            "INSERT INTO account (id, password_hash, stato)
             VALUES (?, 'hash-test', 'ACTIVE')",
            [$id]
        );

        self::$connessione->execute_query(
            'INSERT INTO account_ruoli (account_id, ruolo_id)
             VALUES (?, 3)',
            [$id]
        );

        return $id;
    }

    private function creaSala(string $nome): int
    {
        self::$connessione->execute_query(
            'INSERT INTO sale
                (nome, capienza, inizio_occupazione, fine_occupazione)
             VALUES (?, 30, ?, ?)',
            [$nome, '08:00:00', '20:00:00']
        );

        return (int) self::$connessione->insert_id;
    }

    private function creaCorso(
        string $nome,
        int $salaId,
        string $inizio,
        string $fine,
        string $giorno
    ): int {
        self::$connessione->execute_query(
            'INSERT INTO corsi
                (nome, tipo_corso, descrizione,
                 ora_inizio, ora_fine,
                 minimo_partecipanti, max_partecipanti, sala_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $nome,
                'NORMALE',
                'Corso di test',
                $inizio,
                $fine,
                5,
                20,
                $salaId,
            ]
        );

        $id = (int) self::$connessione->insert_id;

        $giorni = [
            'lunedi' => 0,
            'martedi' => 0,
            'mercoledi' => 0,
            'giovedi' => 0,
            'venerdi' => 0,
            'sabato' => 0,
            'domenica' => 0,
        ];

        $giorni[$giorno] = 1;

        self::$connessione->execute_query(
            'INSERT INTO corsi_giorni
                (corso_id, lunedi, martedi, mercoledi,
                 giovedi, venerdi, sabato, domenica)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, ...array_values($giorni)]
        );

        return $id;
    }
}
