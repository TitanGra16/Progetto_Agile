<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use PHPUnit\Framework\TestCase;

final class DisponibilitaSettimanaleIntegrationTest extends TestCase
{
    private static ?mysqli $db = null;
    private static ?string $databaseProva = null;
    private DisponibilitaIstruttoreRepository $repository;
    private int $accountId;
    private int $altroId;

    public static function setUpBeforeClass(): void
    {
        $config = Database::leggiConfigurazione();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::$db = new mysqli($config['indirizzo'], $config['utente'], $config['password'], '', $config['porta']);
        self::$db->set_charset('utf8mb4');
        $nome = 'fitslot_test_settimana_' . bin2hex(random_bytes(6));
        try {
            self::$db->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseProva = $nome;
            self::$db->select_db($nome);
            foreach (['01-crea-utenti.sql', '03_crea_tabella_account.sql', '14-crea-disponibilita-istruttori.sql'] as $file) {
                self::$db->multi_query(file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . $file));
                do {
                    $risultato = self::$db->store_result();
                    if ($risultato instanceof mysqli_result) $risultato->free();
                } while (self::$db->more_results() && self::$db->next_result());
            }
        } catch (Throwable $errore) {
            self::tearDownAfterClass();
            throw $errore;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$databaseProva !== null) {
            self::$db->query('DROP DATABASE `' . self::$databaseProva . '`');
            self::$databaseProva = null;
        }
        self::$db?->close();
        self::$db = null;
    }

    protected function setUp(): void
    {
        $this->repository = new DisponibilitaIstruttoreRepository(self::$db);
        $this->accountId = $this->creaAccount('primo@example.test');
        $this->altroId = $this->creaAccount('secondo@example.test');
        $this->repository->salva($this->accountId, 1, '09:00', '12:00');
        $this->repository->salva($this->altroId, 2, '10:00', '13:00');
    }

    protected function tearDown(): void
    {
        self::$db->rollback();
        foreach (['disponibilita_istruttori', 'account', 'utenti'] as $tabella) {
            self::$db->query("DELETE FROM $tabella");
        }
    }

    public function testSostituisceSoloLaSettimanaDellIstruttore(): void
    {
        $altro = $this->repository->trovaPerAccount($this->altroId);
        $risultato = (new DisponibilitaIstruttoreService($this->repository))->salvaSettimana(
            $this->accountId,
            [['giorno_settimana' => 3, 'ora_inizio' => '09:30', 'ora_fine' => '12:00']],
            $this->versione()
        );

        self::assertSame('ok', $risultato['esito']);
        $fasce = $this->repository->trovaPerAccount($this->accountId);
        self::assertCount(1, $fasce);
        self::assertSame(3, $fasce[0]['giorno_settimana']);
        self::assertSame('09:30:00', $fasce[0]['ora_inizio']);
        self::assertSame('12:00:00', $fasce[0]['ora_fine']);
        self::assertSame($altro, $this->repository->trovaPerAccount($this->altroId));
    }

    public function testUnaSettimanaVuotaRimuoveSoloLeProprieFasce(): void
    {
        $this->repository->sostituisciSettimana($this->accountId, [], $this->versione());

        self::assertSame([], $this->repository->trovaPerAccount($this->accountId));
        self::assertCount(1, $this->repository->trovaPerAccount($this->altroId));
    }

    public function testSalvaLUltimaMezzOraFinoAMezzanotte(): void
    {
        $risultato = (new DisponibilitaIstruttoreService($this->repository))->salvaSettimana(
            $this->accountId,
            [['giorno_settimana' => 7, 'ora_inizio' => '23:30', 'ora_fine' => '24:00']],
            $this->versione()
        );

        self::assertSame('ok', $risultato['esito']);
        $fasce = $this->repository->trovaPerAccount($this->accountId);
        self::assertCount(1, $fasce);
        self::assertSame('23:30:00', $fasce[0]['ora_inizio']);
        self::assertSame('24:00:00', $fasce[0]['ora_fine']);
    }

    public function testUnaVersioneVecchiaNonSovrascriveAltreModifiche(): void
    {
        $versione = $this->versione();
        $this->repository->salva($this->accountId, 4, '14:00', '17:00');
        $prima = $this->repository->trovaPerAccount($this->accountId);
        try {
            $this->repository->sostituisciSettimana($this->accountId, [], $versione);
            self::fail('Una versione vecchia deve essere respinta.');
        } catch (DomainException) {
            self::assertSame($prima, $this->repository->trovaPerAccount($this->accountId));
        }
    }

    public function testUnErroreRipristinaTuttaLaSettimanaPrecedente(): void
    {
        $prima = $this->repository->trovaPerAccount($this->accountId);
        try {
            $this->repository->sostituisciSettimana($this->accountId, [
                ['giorno_settimana' => 2, 'ora_inizio' => '10:00', 'ora_fine' => '12:00'],
                ['giorno_settimana' => 8, 'ora_inizio' => '10:00', 'ora_fine' => '12:00'],
            ], $this->versione());
            self::fail('Il giorno non valido deve causare rollback.');
        } catch (mysqli_sql_exception) {
            self::assertSame($prima, $this->repository->trovaPerAccount($this->accountId));
        }
    }

    private function versione(): string
    {
        return DisponibilitaIstruttoreRepository::versione($this->repository->trovaPerAccount($this->accountId));
    }

    private function creaAccount(string $email): int
    {
        self::$db->execute_query('INSERT INTO utenti(nome,cognome,data_nascita,email,recapito) VALUES(?,?,?,?,?)', ['Test', 'Settimana', '1990-01-01', $email, '3331234567']);
        $id = (int) self::$db->insert_id;
        self::$db->execute_query('INSERT INTO account(id,password_hash) VALUES(?,?)', [$id, 'hash-di-prova']);
        return $id;
    }
}
