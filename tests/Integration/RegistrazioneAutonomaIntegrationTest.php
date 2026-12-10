<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Controller\RegistrazioneAutonomaController;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\GeneratoreTokenAttivazione;
use Ladythelemons\Fitslot\Service\InvioEmailAttivazione;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;
use PHPUnit\Framework\TestCase;

final class MittenteAttivazioneDiTest extends InvioEmailAttivazione
{
    public array $emailInviate = [];

    public function invia(string $email, string $token): void
    {
        $this->emailInviate[] = ['email' => $email, 'token' => $token];
    }
}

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

    public function testRegistraInviaAttivazioneAssegnaRuoloEAttivaAccount(): void
    {
        [$controller, $attivazione, $accountRepository, $mittente] = $this->creaFlusso();
        $sessione = ['token_registrazione_autonoma' => 'token-csrf-test'];

        $primoProfilo = $this->inviaRegistrazione($controller, $sessione, [
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'data_nascita' => '1990-05-10',
            'recapito' => '3331234567',
            'email' => 'mario-' . bin2hex(random_bytes(4)) . '@example.test',
        ]);
        $secondoProfilo = $this->inviaRegistrazione($controller, $sessione, [
            'nome' => 'Anna',
            'cognome' => 'Bianchi',
            'data_nascita' => '1992-07-12',
            'recapito' => '3337654321',
            'email' => 'anna-' . bin2hex(random_bytes(4)) . '@example.test',
        ]);

        self::assertSame('registrato', $primoProfilo['esito']);
        self::assertSame('registrato', $secondoProfilo['esito']);
        self::assertSame('inviata', $primoProfilo['attivazione']['esito']);
        self::assertGreaterThan(0, $primoProfilo['codice_iscritto']);
        self::assertNotSame($primoProfilo['codice_iscritto'], $secondoProfilo['codice_iscritto']);
        self::assertCount(2, $mittente->emailInviate);

        $email = $mittente->emailInviate[0]['email'];
        $account = $accountRepository->trovaPerEmail($email);
        self::assertSame('PENDING', $account['stato']);
        self::assertSame(['ISCRITTO'], $accountRepository->trovaRuoli($primoProfilo['codice_iscritto']));

        $risultatoAttivazione = $attivazione->attiva(
            $mittente->emailInviate[0]['token'],
            'PasswordSicura123!',
            new DateTimeImmutable()
        );

        self::assertSame('attivato', $risultatoAttivazione['esito']);
        self::assertSame('ACTIVE', $accountRepository->trovaPerEmail($email)['stato']);
        self::assertSame(['ISCRITTO'], $accountRepository->trovaRuoli($primoProfilo['codice_iscritto']));
    }

    public function testCampiMancantiEDuplicatiNonAvvianoAttivazione(): void
    {
        [$controller, , $accountRepository, $mittente] = $this->creaFlusso();
        $sessione = ['token_registrazione_autonoma' => 'token-csrf-test'];
        $dati = [
            'nome' => 'Luca',
            'cognome' => 'Verdi',
            'data_nascita' => '1991-04-15',
            'recapito' => '3339876543',
            'email' => 'luca-' . bin2hex(random_bytes(4)) . '@example.test',
        ];

        $campiMancanti = $dati;
        unset($campiMancanti['email']);
        $risultatoIncompleto = $this->inviaRegistrazione($controller, $sessione, $campiMancanti);
        self::assertSame('dati_non_validi', $risultatoIncompleto['esito']);
        self::assertSame(0, $this->conta('utenti'));
        self::assertCount(0, $mittente->emailInviate);

        $risultatoValido = $this->inviaRegistrazione($controller, $sessione, $dati);
        self::assertSame('registrato', $risultatoValido['esito']);
        self::assertCount(1, $mittente->emailInviate);

        $duplicato = $dati;
        $duplicato['email'] = 'luca-altro-' . bin2hex(random_bytes(4)) . '@example.test';
        $risultatoDuplicato = $this->inviaRegistrazione($controller, $sessione, $duplicato);

        self::assertSame('possibile_duplicato', $risultatoDuplicato['esito']);
        self::assertNull($risultatoDuplicato['codice_iscritto']);
        self::assertStringNotContainsString('Confermare', $risultatoDuplicato['messaggio']);
        self::assertCount(1, $mittente->emailInviate);
        self::assertNull($accountRepository->trovaPerEmail($duplicato['email']));
        self::assertSame(1, $this->conta('utenti'));
    }

    private function creaFlusso(): array
    {
        $utenti = new UtenteRepository(self::$connessione);
        $accountRepository = new AccountRepository(self::$connessione);
        $mittente = new MittenteAttivazioneDiTest(null, 'http://example.test');
        $attivazione = new ServizioAttivazioneAccount(
            $accountRepository,
            new GeneratoreTokenAttivazione(),
            24,
            $utenti,
            $mittente
        );
        $controller = new RegistrazioneAutonomaController(
            new RegistrazioneIscrittoService($utenti),
            $attivazione
        );

        return [$controller, $attivazione, $accountRepository, $mittente];
    }

    private function inviaRegistrazione(
        RegistrazioneAutonomaController $controller,
        array &$sessione,
        array $dati
    ): array {
        $dati['token'] = $sessione['token_registrazione_autonoma'];

        return $controller->gestisciRichiesta('POST', $dati, $sessione);
    }

    private function conta(string $tabella): int
    {
        return (int) self::$connessione->query("SELECT COUNT(*) FROM $tabella")->fetch_row()[0];
    }
}
