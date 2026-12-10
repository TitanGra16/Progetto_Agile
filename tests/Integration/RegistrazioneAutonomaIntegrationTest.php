<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\GeneratoreTokenAttivazione;
use Ladythelemons\Fitslot\Service\InvioEmailAttivazione;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;
use PHPUnit\Framework\TestCase;

final class RegistrazioneAutonomaIntegrationTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;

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

        $nome = 'fitslot_test_reg_auton_' . bin2hex(random_bytes(8));
        try {
            self::$connessione->query("CREATE DATABASE `$nome` CHARACTER SET utf8mb4");
            self::$databaseProva = $nome;
            self::$connessione->select_db($nome);

            foreach ([
                '01-crea-utenti.sql',
                '03_crea_tabella_account.sql',
                '04-estende-account-attivazione.sql',
                '05-crea-ruoli-account.sql',
            ] as $file) {
                $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/' . $file);
                self::assertNotFalse($sql);
                self::$connessione->multi_query($sql);
                do {
                    $risultato = self::$connessione->store_result();
                    if ($risultato instanceof mysqli_result) {
                        $risultato->free();
                    }
                } while (self::$connessione->more_results() && self::$connessione->next_result());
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
        self::$connessione->begin_transaction();
    }

    protected function tearDown(): void
    {
        self::$connessione->rollback();
    }

    public function testCreaProfiloCodiceUnivocoAccountIscrittoECompletaAttivazione(): void
    {
        $utenti = new UtenteRepository(self::$connessione);
        $registrazione = new RegistrazioneIscrittoService($utenti);
        $primoProfilo = $registrazione->registra([
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'data_nascita' => '1990-05-10',
            'recapito' => '3331234567',
            'email' => 'mario-' . bin2hex(random_bytes(4)) . '@example.test',
        ]);
        $secondoProfilo = $registrazione->registra([
            'nome' => 'Anna',
            'cognome' => 'Bianchi',
            'data_nascita' => '1992-07-12',
            'recapito' => '3337654321',
            'email' => 'anna-' . bin2hex(random_bytes(4)) . '@example.test',
        ]);

        self::assertSame('registrato', $primoProfilo['esito']);
        self::assertSame('registrato', $secondoProfilo['esito']);
        self::assertGreaterThan(0, $primoProfilo['codice_iscritto']);
        self::assertNotSame($primoProfilo['codice_iscritto'], $secondoProfilo['codice_iscritto']);

        $invioEmail = new class(null, 'http://example.test') extends InvioEmailAttivazione {
            public array $emailInviate = [];

            public function invia(string $email, string $token): void
            {
                $this->emailInviate[] = ['email' => $email, 'token' => $token];
            }
        };
        $accountRepository = new AccountRepository(self::$connessione);
        $generatore = new GeneratoreTokenAttivazione();
        $attivazione = new ServizioAttivazioneAccount(
            $accountRepository,
            $generatore,
            24,
            $utenti,
            $invioEmail
        );
        $email = $utenti->trovaPerId($primoProfilo['codice_iscritto'])['email'];
        $adesso = new DateTimeImmutable('2026-12-10 17:00:00');

        $risultatoRichiesta = $attivazione->richiediPerEmail($email, $adesso);

        self::assertSame('inviata', $risultatoRichiesta['esito']);
        self::assertSame($email, $invioEmail->emailInviate[0]['email']);
        $account = $accountRepository->trovaPerEmail($email);
        self::assertSame('PENDING', $account['stato']);
        self::assertSame(['ISCRITTO'], $accountRepository->trovaRuoli($primoProfilo['codice_iscritto']));

        $risultatoAttivazione = $attivazione->attiva(
            $invioEmail->emailInviate[0]['token'],
            'PasswordSicura123!',
            $adesso->modify('+1 hour')
        );

        self::assertSame('attivato', $risultatoAttivazione['esito']);
        self::assertSame('ACTIVE', $accountRepository->trovaPerEmail($email)['stato']);
        self::assertSame(['ISCRITTO'], $accountRepository->trovaRuoli($primoProfilo['codice_iscritto']));
    }
}
