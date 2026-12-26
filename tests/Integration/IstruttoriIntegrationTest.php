<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use Ladythelemons\Fitslot\Service\StatoDisponibilitaCorsoService;

/**
 * Test di integrazione per disponibilità settimanali e assegnazione degli istruttori ai corsi.
 */
final class IstruttoriIntegrationTest extends IntegrationTestCase
{
    private int $istruttoreA;
    private int $istruttoreB;
    private int $salaA;
    private int $salaB;

    /**
     * Disabilita la transazione automatica per verificare le transazioni interne ai repository.
     *
     * @return bool
     */
    protected static function usaTransazione(): bool
    {
        return false;
    }

    /**
     * Restituisce le migrazioni necessarie a utenti, account, sale, corsi e istruttori.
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
            '013-crea-sale.sql',
            '016-crea-corsi.sql',
            '14-crea-disponibilita-istruttori.sql',
            '17-crea-assegnazioni-istruttori-corsi.sql',
        ];
    }

    /**
     * Crea due istruttori e due sale di prova prima di ogni test.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->istruttoreA = $this->creaIstruttore('Marco');
        $this->istruttoreB = $this->creaIstruttore('Luca');
        $this->salaA = $this->creaSala('Sala A');
        $this->salaB = $this->creaSala('Sala B');
    }

    /**
     * Svuota tutte le tabelle utilizzate al termine di ogni test.
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->svuotaTabelle([
            'corsi_istruttori', 'corsi_giorni', 'corsi', 'sale',
            'disponibilita_istruttori', 'account_ruoli', 'account', 'utenti',
        ]);
    }

    /**
     * Verifica che il salvataggio settimanale aggiorni solo le proprie fasce e controlli la versione.
     */
    public function testDisponibilitaSettimanaleSostituisceSoloProprieFasceEControllaVersione(): void
    {
        $repo = new DisponibilitaIstruttoreRepository(self::$connessione);
        $repo->salva($this->istruttoreA, 1, '09:00', '12:00');
        $repo->salva($this->istruttoreB, 2, '10:00', '13:00');

        $versione = DisponibilitaIstruttoreRepository::versione($repo->trovaPerAccount($this->istruttoreA));
        $esito = (new DisponibilitaIstruttoreService($repo))->salvaSettimana(
            $this->istruttoreA,
            [['giorno_settimana' => 3, 'ora_inizio' => '09:30', 'ora_fine' => '12:00']],
            $versione
        );

        self::assertSame('ok', $esito['esito']);
        self::assertCount(1, $repo->trovaPerAccount($this->istruttoreA));
        self::assertCount(1, $repo->trovaPerAccount($this->istruttoreB));

        $this->expectException(DomainException::class);
        $repo->sostituisciSettimana($this->istruttoreA, [], $versione);
    }

    /**
     * Verifica il calcolo della copertura oraria e dei conflitti per la disponibilità su un corso.
     */
    public function testStatoDisponibilitaCorsoVerificaCoperturaEConflitti(): void
    {
        $repo = new DisponibilitaIstruttoreRepository(self::$connessione);
        $repo->salva($this->istruttoreA, 1, '09:00', '10:00');
        $repo->salva($this->istruttoreA, 1, '10:00', '12:00');

        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $pilates = $this->creaCorso('Pilates', $this->salaB, '10:30', '11:30', ['lunedi']);
        $multiGiorno = $this->creaCorso('Multi', $this->salaA, '10:00', '11:00', ['lunedi', 'martedi']);

        $service = new StatoDisponibilitaCorsoService(self::$connessione);
        self::assertTrue($service->verifica($yoga, [$this->istruttoreA])[$this->istruttoreA]['disponibile']);
        self::assertFalse($service->verifica($multiGiorno, [$this->istruttoreA])[$this->istruttoreA]['disponibile']);

        (new AssegnazioneIstruttoriRepository(self::$connessione))->salva($yoga, $this->istruttoreA, []);
        self::assertFalse($service->verifica($pilates, [$this->istruttoreA])[$this->istruttoreA]['disponibile']);
    }

    /**
     * Verifica il salvataggio di titolare e supplenti e il blocco dei conflitti orari sullo stesso giorno.
     */
    public function testAssegnazioneIstruttoriSalvaERilevaConflittiOrari(): void
    {
        $repo = new AssegnazioneIstruttoriRepository(self::$connessione);
        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $pilates = $this->creaCorso('Pilates', $this->salaB, '10:30', '11:30', ['lunedi']);
        $zumba = $this->creaCorso('Zumba', $this->salaA, '10:30', '11:30', ['martedi']);

        $repo->salva($yoga, $this->istruttoreA, [$this->istruttoreB]);
        $assegnazioni = $repo->elencaPerCorso($yoga);
        self::assertCount(2, $assegnazioni);
        self::assertSame('TITOLARE', $assegnazioni[0]['ruolo']);
        self::assertSame('SUPPLENTE', $assegnazioni[1]['ruolo']);

        // Giorno diverso consentito
        $repo->salva($zumba, $this->istruttoreA, []);
        self::assertCount(1, $repo->elencaPerCorso($zumba));

        // Stesso giorno e fascia sovrapposta rifiutato
        $this->expectException(DomainException::class);
        $repo->salva($pilates, $this->istruttoreB, [$this->istruttoreA]);
    }

    /**
     * Crea un utente con account attivo e ruolo istruttore e restituisce il suo ID.
     *
     * @param string $nome Nome dell'istruttore.
     * @return int
     */
    private function creaIstruttore(string $nome): int
    {
        $id = $this->inserisciUtente($nome, 'Istruttore');
        self::$connessione->execute_query("INSERT INTO account (id, password_hash, stato) VALUES (?, 'hash', 'ACTIVE')", [$id]);
        self::$connessione->execute_query('INSERT INTO account_ruoli (account_id, ruolo_id) VALUES (?, 3)', [$id]);
        return $id;
    }

    /**
     * Inserisce una sala di prova e restituisce il suo ID.
     *
     * @param string $nome Nome della sala.
     * @return int
     */
    private function creaSala(string $nome): int
    {
        self::$connessione->execute_query(
            'INSERT INTO sale (nome, capienza, inizio_occupazione, fine_occupazione) VALUES (?, 30, ?, ?)',
            [$nome, '08:00:00', '20:00:00']
        );
        return (int) self::$connessione->insert_id;
    }

    /**
     * Inserisce un corso di prova con i relativi giorni settimanali e restituisce il suo ID.
     *
     * @param string $nome Nome del corso.
     * @param int $salaId ID della sala associata.
     * @param string $inizio Ora di inizio del corso.
     * @param string $fine Ora di fine del corso.
     * @param string[] $giorniAttivi Giorni della settimana in cui si svolge il corso.
     * @return int
     */
    private function creaCorso(string $nome, int $salaId, string $inizio, string $fine, array $giorniAttivi): int
    {
        self::$connessione->execute_query(
            'INSERT INTO corsi (nome, tipo_corso, descrizione, ora_inizio, ora_fine, minimo_partecipanti, max_partecipanti, sala_id)
             VALUES (?, ?, ?, ?, ?, 5, 20, ?)',
            [$nome, 'NORMALE', 'Corso test', $inizio, $fine, $salaId]
        );
        $id = (int) self::$connessione->insert_id;
        $tutti = ['lunedi', 'martedi', 'mercoledi', 'giovedi', 'venerdi', 'sabato', 'domenica'];
        $flag = array_map(static fn(string $g): int => in_array($g, $giorniAttivi, true) ? 1 : 0, $tutti);
        self::$connessione->execute_query(
            'INSERT INTO corsi_giorni (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, ...$flag]
        );
        return $id;
    }
}
