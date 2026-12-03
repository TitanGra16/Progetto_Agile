<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use PHPUnit\Framework\TestCase;

final class VerificaCertificatoUE52IntegrationTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseTest = null;

    private CertificatoMedicoRepository $repository;
    private int $utenteId;
    private int $certificatoId;
    private string $nomePdf;

    public static function setUpBeforeClass(): void
    {
        $config = Database::leggiConfigurazione();

        $conn = new mysqli(
            $config['indirizzo'],
            $config['utente'],
            $config['password'],
            '',
            $config['porta']
        );

        $conn->set_charset('utf8mb4');

        $nome = 'fitslot_test_ue52_' . bin2hex(random_bytes(6));

        try {
            $conn->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseTest = $nome;
            $conn->select_db($nome);

            foreach ([
                '01-crea-utenti.sql',
                '05-certificati-medici.sql',
                '51-certificati-in-attesa.sql'
            ] as $file) {
                $sql = file_get_contents(
                    dirname(__DIR__, 2) . '/database/migrations/' . $file
                );

                self::assertNotFalse($sql);
                $conn->query($sql);
            }

            self::$connessione = $conn;

        } catch (Throwable $errore) {
            if (self::$databaseTest !== null) {
                $conn->query("DROP DATABASE IF EXISTS `$nome`");
                self::$databaseTest = null;
            }

            $conn->close();
            throw $errore;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$connessione !== null) {
            if (self::$databaseTest !== null) {
                $nome = self::$databaseTest;
                self::$connessione->query("DROP DATABASE `$nome`");
            }

            self::$connessione->close();
            self::$connessione = null;
            self::$databaseTest = null;
        }
    }

    protected function setUp(): void
    {
        $this->repository = new CertificatoMedicoRepository(
            self::$connessione
        );

        self::$connessione->execute_query(
            'INSERT INTO utenti
                (nome, cognome, data_nascita, email, recapito)
             VALUES (?, ?, ?, ?, ?)',
            [
                'Utente',
                'Test',
                '2000-01-01',
                bin2hex(random_bytes(8)) . '@example.test',
                '0000000000'
            ]
        );

        $this->utenteId = (int) self::$connessione->insert_id;
        $this->nomePdf = str_repeat('a', 32) . '.pdf';

        self::$connessione->execute_query(
            'INSERT INTO certificati_medici_in_attesa
                (utente_id, nome_file)
             VALUES (?, ?)',
            [$this->utenteId, $this->nomePdf]
        );

        $this->certificatoId = (int) self::$connessione->insert_id;
    }

    protected function tearDown(): void
    {
        foreach ([
            'certificati_medici_in_attesa',
            'certificati_medici',
            'utenti'
        ] as $tabella) {
            self::$connessione->query("DELETE FROM $tabella");
        }
    }

    private function creaCertificatoPrecedente(): void
    {
        self::$connessione->execute_query(
            'INSERT INTO certificati_medici
                (utente_id, data_scadenza, verificato_at, nome_file)
             VALUES (?, ?, ?, ?)',
            [
                $this->utenteId,
                '2027-06-30',
                '2026-11-15 12:00:00',
                str_repeat('b', 32) . '.pdf'
            ]
        );
    }

    public function testApprovazioneRegistraIlCertificato(): void
    {
        $scadenza = '2027-12-31';

        $esito = $this->repository->approvaInAttesa(
            $this->certificatoId,
            $scadenza
        );

        self::assertSame($this->nomePdf, $esito['nuovo']);
        self::assertNull($esito['precedente']);

        $verificato = $this->repository->trovaPerUtente(
            $this->utenteId
        );

        self::assertSame($scadenza, $verificato['data_scadenza']);
        self::assertSame($this->nomePdf, $verificato['nome_file']);
        self::assertNotEmpty($verificato['verificato_at']);

        self::assertNull(
            $this->repository->trovaInAttesaPerUtente($this->utenteId)
        );
    }

    public function testApprovazioneSostituisceCertificatoPrecedente(): void
    {
        $this->creaCertificatoPrecedente();

        $esito = $this->repository->approvaInAttesa(
            $this->certificatoId,
            '2028-01-31'
        );

        self::assertSame(
            str_repeat('b', 32) . '.pdf',
            $esito['precedente']
        );

        $verificato = $this->repository->trovaPerUtente(
            $this->utenteId
        );

        self::assertSame($this->nomePdf, $verificato['nome_file']);
        self::assertSame('2028-01-31', $verificato['data_scadenza']);
    }

    public function testRifiutoMantieneIlCertificatoPrecedente(): void
    {
        $this->creaCertificatoPrecedente();

        $precedente = $this->repository->trovaPerUtente(
            $this->utenteId
        );

        $nomeRifiutato = $this->repository->rifiutaInAttesa(
            $this->certificatoId
        );

        self::assertSame($this->nomePdf, $nomeRifiutato);

        self::assertSame(
            $precedente,
            $this->repository->trovaPerUtente($this->utenteId)
        );

        self::assertNull(
            $this->repository->trovaInAttesaPerUtente($this->utenteId)
        );
    }

    public function testDocumentoNonPuoEssereGestitoDueVolte(): void
    {
        $this->repository->rifiutaInAttesa($this->certificatoId);

        self::assertNull(
            $this->repository->rifiutaInAttesa($this->certificatoId)
        );

        self::assertNull(
            $this->repository->approvaInAttesa(
                $this->certificatoId,
                '2027-12-31'
            )
        );
    }

    public function testErroreDuranteApprovazioneEsegueRollback(): void
    {
        // Vincolo temporaneo che impedisce di eliminare
        // il certificato in attesa.
        self::$connessione->query(
            'CREATE TABLE ue52_blocco_test (
                certificato_id BIGINT UNSIGNED PRIMARY KEY,
                FOREIGN KEY (certificato_id)
                    REFERENCES certificati_medici_in_attesa(id)
                    ON DELETE RESTRICT
            ) ENGINE=InnoDB'
        );

        try {
            self::$connessione->execute_query(
                'INSERT INTO ue52_blocco_test (certificato_id)
                 VALUES (?)',
                [$this->certificatoId]
            );

            try {
                $this->repository->approvaInAttesa(
                    $this->certificatoId,
                    '2027-12-31'
                );

                self::fail('L’approvazione doveva fallire.');

            } catch (mysqli_sql_exception $errore) {
                self::assertSame(1451, $errore->getCode());
            }

            // Il rollback deve annullare anche l'INSERT
            // nella tabella dei certificati verificati.
            self::assertNull(
                $this->repository->trovaPerUtente($this->utenteId)
            );

            self::assertNotNull(
                $this->repository->trovaInAttesaPerUtente(
                    $this->utenteId
                )
            );

        } finally {
            self::$connessione->query(
                'DROP TABLE ue52_blocco_test'
            );
        }
    }
}
