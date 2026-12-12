<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Service\StatoDisponibilitaCorsoService;
use PHPUnit\Framework\TestCase;

final class StatoDisponibilitaCorsoServiceIntegrationTest extends TestCase
{
    private static mysqli $db;
    private static string $databaseOriginale;
    private static string $databaseTest;

    private const GIORNI = [
        'lunedi',
        'martedi',
        'mercoledi',
        'giovedi',
        'venerdi',
        'sabato',
        'domenica',
    ];

    public static function setUpBeforeClass(): void
    {
        self::$db = Database::connetti();

        self::$databaseOriginale = self::$db
            ->query('SELECT DATABASE()')
            ->fetch_row()[0];

        self::$databaseTest = 'fitslot_test_stato_'
            . bin2hex(random_bytes(5));

        self::$db->query(
            'CREATE DATABASE `' . self::$databaseTest . '`'
        );

        self::$db->select_db(self::$databaseTest);

        self::$db->query(
            "CREATE TABLE corsi (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                nome VARCHAR(100) NOT NULL,
                tipo_corso VARCHAR(40) NOT NULL,
                descrizione TEXT NOT NULL,
                ora_inizio TIME NOT NULL,
                ora_fine TIME NOT NULL,
                minimo_partecipanti INT NOT NULL,
                max_partecipanti INT NOT NULL,
                sala_id BIGINT UNSIGNED NOT NULL
            )"
        );

        self::$db->query(
            "CREATE TABLE corsi_giorni (
                corso_id BIGINT UNSIGNED PRIMARY KEY,
                lunedi BOOLEAN NOT NULL DEFAULT FALSE,
                martedi BOOLEAN NOT NULL DEFAULT FALSE,
                mercoledi BOOLEAN NOT NULL DEFAULT FALSE,
                giovedi BOOLEAN NOT NULL DEFAULT FALSE,
                venerdi BOOLEAN NOT NULL DEFAULT FALSE,
                sabato BOOLEAN NOT NULL DEFAULT FALSE,
                domenica BOOLEAN NOT NULL DEFAULT FALSE
            )"
        );

        self::$db->query(
            "CREATE TABLE disponibilita_istruttori (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                account_id BIGINT UNSIGNED NOT NULL,
                giorno_settimana TINYINT UNSIGNED NOT NULL,
                ora_inizio TIME NOT NULL,
                ora_fine TIME NOT NULL
            )"
        );

        self::$db->query(
            "CREATE TABLE corsi_istruttori (
                corso_id BIGINT UNSIGNED NOT NULL,
                account_id BIGINT UNSIGNED NOT NULL,
                ruolo ENUM('TITOLARE', 'SUPPLENTE') NOT NULL,
                PRIMARY KEY (corso_id, account_id)
            )"
        );
    }

    protected function setUp(): void
    {
        self::$db->query('DELETE FROM corsi_istruttori');
        self::$db->query('DELETE FROM disponibilita_istruttori');
        self::$db->query('DELETE FROM corsi_giorni');
        self::$db->query('DELETE FROM corsi');
    }

    public static function tearDownAfterClass(): void
    {
        self::$db->select_db(self::$databaseOriginale);

        self::$db->query(
            'DROP DATABASE IF EXISTS `' . self::$databaseTest . '`'
        );

        self::$db->close();
    }

    private function creaCorso(
        array $giorni,
        string $inizio = '10:00',
        string $fine = '11:00'
    ): int {
        self::$db->execute_query(
            "INSERT INTO corsi (
                nome,
                tipo_corso,
                descrizione,
                ora_inizio,
                ora_fine,
                minimo_partecipanti,
                max_partecipanti,
                sala_id
            ) VALUES (
                'Corso di prova',
                'Normale',
                'Test disponibilità',
                ?, ?, 1, 10, 1
            )",
            [$inizio, $fine]
        );

        $idCorso = (int) self::$db->insert_id;

        $valori = array_map(
            static fn(string $giorno): int =>
                in_array($giorno, $giorni, true) ? 1 : 0,
            self::GIORNI
        );

        self::$db->execute_query(
            "INSERT INTO corsi_giorni (
                corso_id,
                lunedi,
                martedi,
                mercoledi,
                giovedi,
                venerdi,
                sabato,
                domenica
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$idCorso, ...$valori]
        );

        return $idCorso;
    }

    private function aggiungiDisponibilita(
        int $istruttore,
        int $giorno,
        string $inizio,
        string $fine
    ): void {
        self::$db->execute_query(
            "INSERT INTO disponibilita_istruttori (
                account_id,
                giorno_settimana,
                ora_inizio,
                ora_fine
            ) VALUES (?, ?, ?, ?)",
            [$istruttore, $giorno, $inizio, $fine]
        );
    }

    private function verifica(
        int $corso,
        int $istruttore = 100
    ): array {
        $service = new StatoDisponibilitaCorsoService(
            self::$db
        );

        return $service->verifica(
            $corso,
            [$istruttore]
        )[$istruttore];
    }

    public function testIstruttoreDisponibileInTuttiIGiorni(): void
    {
        $corso = $this->creaCorso([
            'lunedi',
            'martedi',
        ]);

        $this->aggiungiDisponibilita(
            100, 1, '10:00', '11:00'
        );

        $this->aggiungiDisponibilita(
            100, 2, '10:00', '11:00'
        );

        $stato = $this->verifica($corso);

        self::assertTrue($stato['disponibile']);
        self::assertSame(
            'Disponibile',
            $stato['motivo']
        );
    }

    public function testIstruttoreNonDisponibileIlMartedi(): void
    {
        $corso = $this->creaCorso([
            'lunedi',
            'martedi',
        ]);

        $this->aggiungiDisponibilita(
            100, 1, '10:00', '11:00'
        );

        $stato = $this->verifica($corso);

        self::assertFalse($stato['disponibile']);
        self::assertSame(
            'Non disponibile martedì',
            $stato['motivo']
        );
    }

    public function testFasceConsecutiveCopronoIlCorso(): void
    {
        $corso = $this->creaCorso(['lunedi']);

        $this->aggiungiDisponibilita(
            100, 1, '09:00', '10:00'
        );

        $this->aggiungiDisponibilita(
            100, 1, '10:00', '11:00'
        );

        $stato = $this->verifica($corso);

        self::assertTrue($stato['disponibile']);
    }

    public function testIstruttoreGiaImpegnatoInUnAltroCorso(): void
    {
        $yoga = $this->creaCorso(['lunedi']);

        $pilates = $this->creaCorso(
            ['lunedi'],
            '10:30',
            '11:30'
        );

        $this->aggiungiDisponibilita(
            100, 1, '09:00', '12:00'
        );

        self::$db->execute_query(
            "INSERT INTO corsi_istruttori (
                corso_id,
                account_id,
                ruolo
            ) VALUES (?, ?, 'TITOLARE')",
            [$yoga, 100]
        );

        $stato = $this->verifica($pilates);

        self::assertFalse($stato['disponibile']);
        self::assertSame(
            'Già impegnato lunedì',
            $stato['motivo']
        );
    }

    public function testCorsiConsecutiviNonSonoInConflitto(): void
    {
        $yoga = $this->creaCorso(
            ['lunedi'],
            '10:00',
            '11:00'
        );

        $pilates = $this->creaCorso(
            ['lunedi'],
            '11:00',
            '12:00'
        );

        $this->aggiungiDisponibilita(
            100, 1, '09:00', '12:00'
        );

        self::$db->execute_query(
            "INSERT INTO corsi_istruttori (
                corso_id,
                account_id,
                ruolo
            ) VALUES (?, ?, 'TITOLARE')",
            [$yoga, 100]
        );

        $stato = $this->verifica($pilates);

        self::assertTrue($stato['disponibile']);
    }
}