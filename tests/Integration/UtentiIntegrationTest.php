<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Controller\RegistrazioneAutonomaController;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\CorrezioneDatiIscrittoService;
use Ladythelemons\Fitslot\Service\GeneratoreTokenAttivazione;
use Ladythelemons\Fitslot\Service\InvioEmailAttivazione;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;

/**
 * Test di integrazione per aggiornamento recapito, registrazione autonoma e correzione dati iscritti.
 */
final class UtentiIntegrationTest extends IntegrationTestCase
{
    /**
     * Restituisce le migrazioni necessarie alle tabelle di utenti, account e ruoli.
     *
     * @return string[]
     */
    protected static function migrazioni(): array
    {
        return [
            '01-crea-utenti.sql',
            '03_crea_tabella_account.sql',
            '04-estende-account-attivazione.sql',
            '05-crea-ruoli-account.sql',
        ];
    }

    /**
     * Verifica che l'aggiornamento del recapito modifichi solo l'utente selezionato.
     */
    public function testAggiornaRecapitoSenzaModificareAltriUtenti(): void
    {
        $repo = new UtenteRepository(self::$connessione);
        $primo = $this->inserisciUtente('Anna', 'Bianchi', 'anna@example.test', '3200000001');
        $secondo = $this->inserisciUtente('Luca', 'Verdi', 'luca@example.test', '3200000002');
        $primaAltro = $repo->trovaPerId($secondo);

        $repo->aggiornaRecapito($primo, '+393201234567');

        self::assertSame('+393201234567', $repo->trovaPerId($primo)['recapito']);
        self::assertSame($primaAltro, $repo->trovaPerId($secondo));
    }

    /**
     * Verifica la registrazione autonoma, l'attivazione dell'account e il blocco dei duplicati.
     */
    public function testRegistrazioneAutonomaAttivaAccountEBloccaDuplicati(): void
    {
        $utenti = new UtenteRepository(self::$connessione);
        $accountRepo = new AccountRepository(self::$connessione);
        $mittente = new class(null, 'http://example.test') extends InvioEmailAttivazione {
            public array $emailInviate = [];
            public function invia(string $email, string $token): void
            {
                $this->emailInviate[] = ['email' => $email, 'token' => $token];
            }
        };
        $attivazione = new ServizioAttivazioneAccount(
            $accountRepo,
            new GeneratoreTokenAttivazione(),
            24,
            $utenti,
            $mittente
        );
        $controller = new RegistrazioneAutonomaController(new RegistrazioneIscrittoService($utenti), $attivazione);
        $sessione = ['token_registrazione_autonoma' => 'csrf-test'];

        $dati = [
            'token' => 'csrf-test',
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'data_nascita' => '1990-05-10',
            'recapito' => '3331234567',
            'email' => 'mario@example.test',
        ];
        $esito = $controller->gestisciRichiesta('POST', $dati, $sessione);
        self::assertSame('registrato', $esito['esito']);
        self::assertCount(1, $mittente->emailInviate);
        self::assertSame('PENDING', $accountRepo->trovaPerEmail('mario@example.test')['stato']);
        self::assertSame(['ISCRITTO'], $accountRepo->trovaRuoli($esito['codice_iscritto']));

        $attivo = $attivazione->attiva($mittente->emailInviate[0]['token'], 'PasswordSicura123!', new DateTimeImmutable());
        self::assertSame('attivato', $attivo['esito']);
        self::assertSame('ACTIVE', $accountRepo->trovaPerEmail('mario@example.test')['stato']);

        $duplicato = $controller->gestisciRichiesta('POST', array_replace($dati, [
            'token' => $sessione['token_registrazione_autonoma'],
            'email' => 'altro@example.test',
        ]), $sessione);
        self::assertSame('possibile_duplicato', $duplicato['esito']);
        self::assertSame(1, $this->contaRighe('utenti'));
    }

    /**
     * Verifica la correzione anagrafica, l'invalidazione del token pendente e gli iscritti senza account.
     */
    public function testCorrezioneDatiIscrittoAggiornaInvalidaTokenEGestisceSenzaAccount(): void
    {
        $repo = new UtenteRepository(self::$connessione, false);
        $service = new CorrezioneDatiIscrittoService($repo);

        $idIscritto = $this->inserisciUtente('Prima', 'Prova', 'prima@example.test', '3331111111');
        $idAltro = $this->inserisciUtente('Altro', 'Utente', 'altro@example.test', '3332222222');
        $idSenzaAccount = $this->inserisciUtente('Senza', 'Account', 'senza@example.test', '3333333333');

        self::$connessione->execute_query(
            "INSERT INTO account (id, password_hash, stato, activation_token_hash, activation_expires_at)
             VALUES (?, NULL, 'PENDING', ?, '2030-01-01 12:00:00')",
            [$idIscritto, str_repeat('a', 64)]
        );
        self::$connessione->execute_query('INSERT INTO account_ruoli (account_id, ruolo_id) VALUES (?, 1)', [$idIscritto]);

        // Rifiuta email già usata da un altro utente
        $duplicata = $service->correggi($idIscritto, [
            'nome' => 'Nuovo', 'cognome' => 'Nome', 'data_nascita' => '1999-01-01',
            'email' => 'altro@example.test', 'recapito' => '3339999999',
        ]);
        self::assertSame('email_duplicata', $duplicata['esito']);

        // Cambio email aggiorna anagrafica e invalida il token PENDING
        $ok = $service->correggi($idIscritto, [
            'nome' => 'Nuovo', 'cognome' => 'Nome', 'data_nascita' => '1999-01-01',
            'email' => 'nuova@example.test', 'recapito' => '3339999999',
        ]);
        self::assertSame('ok', $ok['esito']);
        self::assertSame('nuova@example.test', $repo->trovaPerId($idIscritto)['email']);
        $token = self::$connessione->execute_query(
            'SELECT activation_token_hash FROM account WHERE id = ?',
            [$idIscritto]
        )->fetch_column();
        self::assertNull($token);

        // Consente modifica anche per iscritto senza account
        $senzaAccount = $service->correggi($idSenzaAccount, [
            'nome' => 'Aggiornato', 'cognome' => 'Account', 'data_nascita' => '1998-02-02',
            'email' => 'senza@example.test', 'recapito' => '3334444444',
        ]);
        self::assertSame('ok', $senzaAccount['esito']);
        self::assertSame('Aggiornato', $repo->trovaPerId($idSenzaAccount)['nome']);
    }
}
