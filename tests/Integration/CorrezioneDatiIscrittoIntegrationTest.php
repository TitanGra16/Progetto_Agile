<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\CorrezioneDatiIscrittoService;
use PHPUnit\Framework\TestCase;

final class CorrezioneDatiIscrittoIntegrationTest extends TestCase
{
    private static ?mysqli $connessione = null;
    private static ?string $databaseProva = null;

    private UtenteRepository $repository;
    private CorrezioneDatiIscrittoService $service;

    private int $idIscritto;
    private int $idAltroIscritto;
    private int $idReception;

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

        // Database temporaneo, separato da quello reale.
        $nome = 'fitslot_test_ue55_' . bin2hex(random_bytes(8));

        try {
            self::$connessione->query(
                "CREATE DATABASE `$nome` CHARACTER SET utf8mb4"
            );

            self::$databaseProva = $nome;
            self::$connessione->select_db($nome);

            // Creiamo le tabelle necessarie alla UE-55.
            foreach ([
                '01-crea-utenti.sql',
                '03_crea_tabella_account.sql',
                '04-estende-account-attivazione.sql',
                '05-crea-ruoli-account.sql',
            ] as $file) {
                $percorso = dirname(__DIR__, 2)
                    . '/database/migrations/'
                    . $file;

                $sql = file_get_contents($percorso);
                self::assertNotFalse($sql);

                self::$connessione->multi_query($sql);

                do {
                    $risultato = self::$connessione->store_result();

                    if ($risultato instanceof mysqli_result) {
                        $risultato->free();
                    }
                } while (
                    self::$connessione->more_results()
                    && self::$connessione->next_result()
                );
            }
        } catch (Throwable $errore) {
            self::tearDownAfterClass();
            throw $errore;
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (
            self::$databaseProva !== null
            && self::$connessione !== null
        ) {
            self::$connessione->query(
                'DROP DATABASE `' . self::$databaseProva . '`'
            );

            self::$databaseProva = null;
        }

        self::$connessione?->close();
        self::$connessione = null;
    }

    protected function setUp(): void
    {
        self::$connessione->begin_transaction();

        $this->repository = new UtenteRepository(
            self::$connessione,
            false
        );

        $this->service = new CorrezioneDatiIscrittoService(
            $this->repository
        );

        // Due iscritti e un utente con ruolo RECEPTION.
        $this->idIscritto = $this->creaUtente(
            'primo@example.test',
            1
        );

        $this->idAltroIscritto = $this->creaUtente(
            'secondo@example.test',
            1
        );

        $this->idReception = $this->creaUtente(
            'reception@example.test',
            2
        );
    }

    protected function tearDown(): void
    {
        self::$connessione?->rollback();
    }

    public function testAggiornaIDatiDellIscritto(): void
    {
        $dati = $this->datiCorretti();

        $prima = $this->leggiUtente($this->idIscritto);

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $dati
        );

        self::assertSame('ok', $risultato['esito']);

        $dopo = $this->leggiUtente($this->idIscritto);

        // Tutti e cinque i campi devono essere aggiornati.
        foreach ($dati as $campo => $valore) {
            self::assertSame($valore, $dopo[$campo]);
        }

        // L'identificativo e la data di creazione restano invariati.
        self::assertSame($prima['id'], $dopo['id']);

        self::assertSame(
            $prima['created_at'],
            $dopo['created_at']
        );
    }

    public function testNonModificaGliAltriUtenti(): void
    {
        $altroPrima = $this->leggiUtente(
            $this->idAltroIscritto
        );

        $receptionPrima = $this->leggiUtente(
            $this->idReception
        );

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $this->datiCorretti()
        );

        self::assertSame('ok', $risultato['esito']);

        self::assertSame(
            $altroPrima,
            $this->leggiUtente($this->idAltroIscritto)
        );

        self::assertSame(
            $receptionPrima,
            $this->leggiUtente($this->idReception)
        );
    }

    public function testMantieneInvariatiAccountERuoli(): void
    {
        $accountPrima = $this->leggiAccount(
            $this->idIscritto
        );

        $ruoliPrima = $this->leggiRuoli(
            $this->idIscritto
        );

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $this->datiCorretti()
        );

        self::assertSame('ok', $risultato['esito']);

        self::assertSame(
            $accountPrima,
            $this->leggiAccount($this->idIscritto)
        );

        self::assertSame(
            $ruoliPrima,
            $this->leggiRuoli($this->idIscritto)
        );
    }

    public function testConsenteDiMantenereLaPropriaEmail(): void
    {
        $dati = $this->datiCorretti();

        $dati['email'] = 'primo@example.test';

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $dati
        );

        self::assertSame('ok', $risultato['esito']);

        $dopo = $this->leggiUtente($this->idIscritto);

        self::assertSame(
            'primo@example.test',
            $dopo['email']
        );

        self::assertSame(
            'Giulia',
            $dopo['nome']
        );
    }

    public function testRifiutaEmailGiaUsataDaUnAltroUtente(): void
    {
        $prima = $this->leggiUtente($this->idIscritto);

        $dati = $this->datiCorretti();

        $dati['email'] = 'secondo@example.test';

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $dati
        );

        self::assertSame(
            'email_duplicata',
            $risultato['esito']
        );

        self::assertSame(
            $prima,
            $this->leggiUtente($this->idIscritto)
        );
    }

    public function testNonModificaUnUtenteSenzaRuoloIscritto(): void
    {
        $prima = $this->leggiUtente($this->idReception);

        // Un utente con solo ruolo RECEPTION non è un iscritto.
        self::assertNull(
            $this->repository->trovaAnagraficaIscrittoPerId(
                $this->idReception
            )
        );

        $risultato = $this->service->correggi(
            $this->idReception,
            $this->datiCorretti()
        );

        self::assertSame(
            'non_trovato',
            $risultato['esito']
        );

        self::assertSame(
            $prima,
            $this->leggiUtente($this->idReception)
        );

        // Anche il Repository deve impedire la modifica diretta.
        $this->repository->aggiornaAnagraficaIscritto(
            $this->idReception,
            $this->datiCorretti()
        );

        self::assertSame(
            $prima,
            $this->leggiUtente($this->idReception)
        );
    }

    public function testIscrittoInesistenteNonModificaNessuno(): void
    {
        $prima = $this->leggiUtente($this->idIscritto);

        $risultato = $this->service->correggi(
            999999999,
            $this->datiCorretti()
        );

        self::assertSame(
            'non_trovato',
            $risultato['esito']
        );

        self::assertSame(
            $prima,
            $this->leggiUtente($this->idIscritto)
        );
    }

    public function testAggiornamentoRispettaIlRollback(): void
    {
        $prima = $this->leggiUtente($this->idIscritto);

        self::$connessione->query(
            'SAVEPOINT prima_della_correzione'
        );

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $this->datiCorretti()
        );

        self::assertSame('ok', $risultato['esito']);

        self::assertSame(
            'Giulia',
            $this->leggiUtente($this->idIscritto)['nome']
        );

        self::$connessione->query(
            'ROLLBACK TO SAVEPOINT prima_della_correzione'
        );

        self::assertSame(
            $prima,
            $this->leggiUtente($this->idIscritto)
        );
    }

    public function testCambioEmailInvalidaTokenAccountPending(): void
    {
        $token = str_repeat('a', 64);
        $scadenza = '2030-01-01 12:00:00';

        // Simuliamo un account in attesa con un link di attivazione.
        self::$connessione->execute_query(
            "UPDATE account
             SET stato = 'PENDING',
                 activation_token_hash = ?,
                 activation_expires_at = ?
             WHERE id = ?",
            [
                $token,
                $scadenza,
                $this->idIscritto,
            ]
        );

        // La Reception modifica l'email dell'iscritto.
        $dati = $this->datiCorretti();
        $dati['email'] = 'nuova-email@example.test';

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $dati
        );

        self::assertSame('ok', $risultato['esito']);

        $account = $this->leggiAccount($this->idIscritto);

        // Il vecchio token non deve più essere utilizzabile.
        self::assertNull($account['activation_token_hash']);
        self::assertNull($account['activation_expires_at']);

        // La nuova email deve essere stata salvata.
        $utente = $this->leggiUtente($this->idIscritto);

        self::assertSame(
            'nuova-email@example.test',
            $utente['email']
        );
    }

    public function testTokenRimaneValidoSeEmailNonCambia(): void
    {
        $token = str_repeat('b', 64);
        $scadenza = '2030-01-01 12:00:00';

        self::$connessione->execute_query(
            "UPDATE account
             SET stato = 'PENDING',
                 activation_token_hash = ?,
                 activation_expires_at = ?
             WHERE id = ?",
            [
                $token,
                $scadenza,
                $this->idIscritto,
            ]
        );

        // Modifichiamo il cognome, mantenendo la stessa email.
        $dati = $this->datiCorretti();
        $dati['email'] = 'primo@example.test';

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $dati
        );

        self::assertSame('ok', $risultato['esito']);

        $account = $this->leggiAccount($this->idIscritto);

        // Il token deve restare invariato.
        self::assertSame(
            $token,
            $account['activation_token_hash']
        );

        self::assertSame(
            $scadenza,
            $account['activation_expires_at']
        );
    }

    public function testRollbackRipristinaEmailETokenDiAttivazione(): void
    {
        $token = str_repeat('c', 64);
        $scadenza = '2030-01-01 12:00:00';

        // Prepariamo un account in attesa di attivazione.
        self::$connessione->execute_query(
            "UPDATE account
             SET stato = 'PENDING',
                 activation_token_hash = ?,
                 activation_expires_at = ?
             WHERE id = ?",
            [$token, $scadenza, $this->idIscritto]
        );

        $utentePrima = $this->leggiUtente($this->idIscritto);
        $accountPrima = $this->leggiAccount($this->idIscritto);

        // Memorizziamo lo stato precedente alla correzione.
        self::$connessione->query(
            'SAVEPOINT prima_della_modifica_email'
        );

        $dati = $this->datiCorretti();
        $dati['email'] = 'nuova-email@example.test';

        $risultato = $this->service->correggi(
            $this->idIscritto,
            $dati
        );

        self::assertSame('ok', $risultato['esito']);

        // Verifichiamo che il salvataggio abbia invalidato il token.
        $accountModificato = $this->leggiAccount($this->idIscritto);

        self::assertNull($accountModificato['activation_token_hash']);
        self::assertNull($accountModificato['activation_expires_at']);

        // Simuliamo l'annullamento della transazione.
        self::$connessione->query(
            'ROLLBACK TO SAVEPOINT prima_della_modifica_email'
        );

        // Devono essere ripristinati sia l'email sia il token.
        self::assertSame(
            $utentePrima,
            $this->leggiUtente($this->idIscritto)
        );

        self::assertSame(
            $accountPrima,
            $this->leggiAccount($this->idIscritto)
        );
    }

    public function testModificaIscrittoRegistratoSenzaAccount(): void
    {
        // Simuliamo la registrazione effettuata dalla Reception.
        // Viene creata soltanto l'anagrafica, senza account.
        self::$connessione->execute_query(
            'INSERT INTO utenti
             (nome, cognome, data_nascita, recapito, email)
             VALUES (?, ?, ?, ?, ?)',
            [
                'Lucia',
                'Verdi',
                '2001-05-10',
                '3331234567',
                'lucia.senza.account@example.test',
            ]
        );

        $id = (int) self::$connessione->insert_id;

        // Verifichiamo che non esista un account associato.
        $account = self::$connessione->execute_query(
            'SELECT id FROM account WHERE id = ?',
            [$id]
        )->fetch_assoc();

        self::assertNull($account);

        // L'iscritto deve comunque essere recuperabile dalla UE-55.
        self::assertNotNull(
            $this->repository->trovaAnagraficaIscrittoPerId($id)
        );

        // Correggiamo i suoi dati.
        $dati = $this->datiCorretti();
        $dati['email'] = 'lucia.corretta@example.test';

        $risultato = $this->service->correggi(
            $id,
            $dati
        );

        self::assertSame('ok', $risultato['esito']);

        // Verifichiamo che tutti i campi siano stati aggiornati.
        $utenteAggiornato = $this->leggiUtente($id);

        foreach ($dati as $campo => $valore) {
            self::assertSame(
                $valore,
                $utenteAggiornato[$campo]
            );
        }

        // La correzione non deve creare automaticamente un account.
        $accountDopo = self::$connessione->execute_query(
            'SELECT id FROM account WHERE id = ?',
            [$id]
        )->fetch_assoc();

        self::assertNull($accountDopo);
    }

    private function datiCorretti(): array
    {
        return [
            'nome' => 'Giulia',
            'cognome' => 'Bianchi',
            'data_nascita' => '1998-06-15',
            'recapito' => '3339876543',
            'email' => 'giulia@example.test',
        ];
    }

    private function creaUtente(
        string $email,
        int $ruoloId
    ): int {
        self::$connessione->execute_query(
            'INSERT INTO utenti
             (nome, cognome, data_nascita, recapito, email)
             VALUES (?, ?, ?, ?, ?)',
            [
                'Mario',
                'Rossi',
                '1990-01-15',
                '3331234567',
                $email,
            ]
        );

        $id = (int) self::$connessione->insert_id;

        self::$connessione->execute_query(
            'INSERT INTO account (id, password_hash)
             VALUES (?, ?)',
            [$id, 'hash-di-test']
        );

        self::$connessione->execute_query(
            'INSERT INTO account_ruoli (account_id, ruolo_id)
             VALUES (?, ?)',
            [$id, $ruoloId]
        );

        return $id;
    }

    private function leggiUtente(int $id): array
    {
        $risultato = self::$connessione->execute_query(
            'SELECT * FROM utenti WHERE id = ?',
            [$id]
        );

        return $risultato->fetch_assoc();
    }

    private function leggiAccount(int $id): array
    {
        $risultato = self::$connessione->execute_query(
            'SELECT * FROM account WHERE id = ?',
            [$id]
        );

        return $risultato->fetch_assoc();
    }

    private function leggiRuoli(int $id): array
    {
        $risultato = self::$connessione->execute_query(
            'SELECT ruolo_id
             FROM account_ruoli
             WHERE account_id = ?
             ORDER BY ruolo_id',
            [$id]
        );

        return $risultato->fetch_all(MYSQLI_ASSOC);
    }
}
