<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Controller\RegistrazioneAutonomaController;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\GeneratoreTokenAttivazione;
use Ladythelemons\Fitslot\Service\InvioEmailAttivazione;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;

/** Test di integrazione per UtenteRepository e flusso di registrazione autonoma. */
final class UtenteERegistrazioneIntegrationTest extends IntegrationTestCase
{
    protected static function migrazioni(): array
    {
        return [
            '01-crea-utenti.sql',
            '03_crea_tabella_account.sql',
            '04-estende-account-attivazione.sql',
            '05-crea-ruoli-account.sql',
        ];
    }

    public function testAggiornaERileggeIlRecapitoSenzaCambiareAltriDatiOUtenti(): void
    {
        $repository = new UtenteRepository(self::$connessione);
        $utenteId = $this->creaUtente('primo@example.test', '3200000001');
        $altroUtenteId = $this->creaUtente('secondo@example.test', '3200000002');
        $prima = $repository->trovaPerId($utenteId);
        $altroUtente = $repository->trovaPerId($altroUtenteId);

        $repository->aggiornaRecapito($utenteId, '+393201234567');

        $lettura = new UtenteRepository(self::$connessione);
        self::assertSame(array_replace($prima, ['recapito' => '+393201234567']), $lettura->trovaPerId($utenteId));
        self::assertSame($altroUtente, $lettura->trovaPerId($altroUtenteId));
    }

    public function testIdInesistenteNonModificaGliUtentiEsistenti(): void
    {
        $repository = new UtenteRepository(self::$connessione);
        $utenteId = $this->creaUtente('primo@example.test', '3200000001');
        $altroUtenteId = $this->creaUtente('secondo@example.test', '3200000002');
        $prima = $repository->trovaPerId($utenteId);
        $altroUtente = $repository->trovaPerId($altroUtenteId);

        $repository->aggiornaRecapito(0, '3299999999');

        self::assertSame($prima, $repository->trovaPerId($utenteId));
        self::assertSame($altroUtente, $repository->trovaPerId($altroUtenteId));
        self::assertNull($repository->trovaPerId(0));
    }

    public function testAggiornamentoRispettaIlRollbackDelChiamante(): void
    {
        $repository = new UtenteRepository(self::$connessione);
        $utenteId = $this->creaUtente('primo@example.test', '3200000001');

        self::$connessione->query('SAVEPOINT prima_del_recapito');
        $repository->aggiornaRecapito($utenteId, '3299999999');
        self::assertSame('3299999999', $repository->trovaPerId($utenteId)['recapito']);
        self::$connessione->query('ROLLBACK TO SAVEPOINT prima_del_recapito');

        self::assertSame('3200000001', $repository->trovaPerId($utenteId)['recapito']);
    }

    public function testRegistraInviaAttivazioneAssegnaRuoloEAttivaAccount(): void
    {
        [$controller, $attivazione, $accountRepository, $mittente] = $this->creaFlussoRegistrazione();
        $sessione = ['token_registrazione_autonoma' => 'token-csrf-test'];

        $primo = $this->inviaRegistrazione($controller, $sessione, [
            'nome' => 'Mario', 'cognome' => 'Rossi', 'data_nascita' => '1990-05-10',
            'recapito' => '3331234567', 'email' => 'mario-' . bin2hex(random_bytes(4)) . '@example.test',
        ]);
        $secondo = $this->inviaRegistrazione($controller, $sessione, [
            'nome' => 'Anna', 'cognome' => 'Bianchi', 'data_nascita' => '1992-07-12',
            'recapito' => '3337654321', 'email' => 'anna-' . bin2hex(random_bytes(4)) . '@example.test',
        ]);

        self::assertSame('registrato', $primo['esito']);
        self::assertSame('registrato', $secondo['esito']);
        self::assertSame('inviata', $primo['attivazione']['esito']);
        self::assertNotSame($primo['codice_iscritto'], $secondo['codice_iscritto']);
        self::assertCount(2, $mittente->emailInviate);

        $email = $mittente->emailInviate[0]['email'];
        self::assertSame('PENDING', $accountRepository->trovaPerEmail($email)['stato']);
        self::assertSame(['ISCRITTO'], $accountRepository->trovaRuoli($primo['codice_iscritto']));

        $esito = $attivazione->attiva($mittente->emailInviate[0]['token'], 'PasswordSicura123!', new DateTimeImmutable());
        self::assertSame('attivato', $esito['esito']);
        self::assertSame('ACTIVE', $accountRepository->trovaPerEmail($email)['stato']);
    }

    public function testCampiMancantiEDuplicatiNonAvvianoAttivazione(): void
    {
        [$controller, , $accountRepository, $mittente] = $this->creaFlussoRegistrazione();
        $sessione = ['token_registrazione_autonoma' => 'token-csrf-test'];
        $dati = [
            'nome' => 'Luca', 'cognome' => 'Verdi', 'data_nascita' => '1991-04-15',
            'recapito' => '3339876543', 'email' => 'luca-' . bin2hex(random_bytes(4)) . '@example.test',
        ];

        $incompleto = $dati;
        unset($incompleto['email']);
        self::assertSame('dati_non_validi', $this->inviaRegistrazione($controller, $sessione, $incompleto)['esito']);
        self::assertSame(0, $this->conta('utenti'));

        self::assertSame('registrato', $this->inviaRegistrazione($controller, $sessione, $dati)['esito']);
        $duplicato = array_replace($dati, ['email' => 'luca-altro-' . bin2hex(random_bytes(4)) . '@example.test']);
        $risultatoDuplicato = $this->inviaRegistrazione($controller, $sessione, $duplicato);

        self::assertSame('possibile_duplicato', $risultatoDuplicato['esito']);
        self::assertNull($accountRepository->trovaPerEmail($duplicato['email']));
        self::assertCount(1, $mittente->emailInviate);
        self::assertSame(1, $this->conta('utenti'));
    }

    private function creaUtente(string $email, string $recapito): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            ['Test', 'Recapito', '2000-01-01', $email, $recapito]
        );
        return (int) self::$connessione->insert_id;
    }

    private function creaFlussoRegistrazione(): array
    {
        $utenti = new UtenteRepository(self::$connessione);
        $accountRepository = new AccountRepository(self::$connessione);
        $mittente = new class(null, 'http://example.test') extends InvioEmailAttivazione {
            public array $emailInviate = [];
            public function invia(string $email, string $token): void
            {
                $this->emailInviate[] = ['email' => $email, 'token' => $token];
            }
        };
        $attivazione = new ServizioAttivazioneAccount($accountRepository, new GeneratoreTokenAttivazione(), 24, $utenti, $mittente);
        $controller = new RegistrazioneAutonomaController(new RegistrazioneIscrittoService($utenti), $attivazione);

        return [$controller, $attivazione, $accountRepository, $mittente];
    }

    private function inviaRegistrazione(RegistrazioneAutonomaController $controller, array &$sessione, array $dati): array
    {
        $dati['token'] = $sessione['token_registrazione_autonoma'];
        return $controller->gestisciRichiesta('POST', $dati, $sessione);
    }

    private function conta(string $tabella): int
    {
        return (int) self::$connessione->query("SELECT COUNT(*) FROM $tabella")->fetch_row()[0];
    }
}
