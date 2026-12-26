<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use Ladythelemons\Fitslot\Service\StatoDisponibilitaCorsoService;

/** Test di integrazione per disponibilità settimanale, stato disponibilità corsi e assegnazione istruttori. */
final class IstruttoriEDisponibilitaIntegrationTest extends IntegrationTestCase
{
    private DisponibilitaIstruttoreRepository $disponibilitaRepo;
    private AssegnazioneIstruttoriRepository $assegnazioniRepo;
    private int $istruttoreA;
    private int $istruttoreB;
    private int $salaA;
    private int $salaB;

    protected static function usaTransazione(): bool
    {
        return false;
    }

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

    protected function setUp(): void
    {
        parent::setUp();
        $this->disponibilitaRepo = new DisponibilitaIstruttoreRepository(self::$connessione);
        $this->assegnazioniRepo = new AssegnazioneIstruttoriRepository(self::$connessione);
        $this->istruttoreA = $this->creaIstruttore('Marco');
        $this->istruttoreB = $this->creaIstruttore('Luca');
        $this->salaA = $this->creaSala('Sala A');
        $this->salaB = $this->creaSala('Sala B');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->svuotaTabelle([
            'corsi_istruttori', 'corsi_giorni', 'corsi', 'sale',
            'disponibilita_istruttori', 'account_ruoli', 'account', 'utenti',
        ]);
    }

    public function testSostituisceSoloLaSettimanaDellIstruttore(): void
    {
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '09:00', '12:00');
        $this->disponibilitaRepo->salva($this->istruttoreB, 2, '10:00', '13:00');
        $altro = $this->disponibilitaRepo->trovaPerAccount($this->istruttoreB);

        $risultato = (new DisponibilitaIstruttoreService($this->disponibilitaRepo))->salvaSettimana(
            $this->istruttoreA,
            [['giorno_settimana' => 3, 'ora_inizio' => '09:30', 'ora_fine' => '12:00']],
            $this->versione($this->istruttoreA)
        );

        self::assertSame('ok', $risultato['esito']);
        $fasce = $this->disponibilitaRepo->trovaPerAccount($this->istruttoreA);
        self::assertCount(1, $fasce);
        self::assertSame(3, $fasce[0]['giorno_settimana']);
        self::assertSame($altro, $this->disponibilitaRepo->trovaPerAccount($this->istruttoreB));
    }

    public function testUnaSettimanaVuotaRimuoveSoloLeProprieFasce(): void
    {
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '09:00', '12:00');
        $this->disponibilitaRepo->salva($this->istruttoreB, 2, '10:00', '13:00');

        $this->disponibilitaRepo->sostituisciSettimana($this->istruttoreA, [], $this->versione($this->istruttoreA));

        self::assertSame([], $this->disponibilitaRepo->trovaPerAccount($this->istruttoreA));
        self::assertCount(1, $this->disponibilitaRepo->trovaPerAccount($this->istruttoreB));
    }

    public function testSalvaLUltimaMezzOraFinoAMezzanotte(): void
    {
        $risultato = (new DisponibilitaIstruttoreService($this->disponibilitaRepo))->salvaSettimana(
            $this->istruttoreA,
            [['giorno_settimana' => 7, 'ora_inizio' => '23:30', 'ora_fine' => '24:00']],
            $this->versione($this->istruttoreA)
        );

        self::assertSame('ok', $risultato['esito']);
        $fasce = $this->disponibilitaRepo->trovaPerAccount($this->istruttoreA);
        self::assertSame('23:30:00', $fasce[0]['ora_inizio']);
        self::assertSame('24:00:00', $fasce[0]['ora_fine']);
    }

    public function testUnaVersioneVecchiaNonSovrascriveAltreModifiche(): void
    {
        $versione = $this->versione($this->istruttoreA);
        $this->disponibilitaRepo->salva($this->istruttoreA, 4, '14:00', '17:00');
        $prima = $this->disponibilitaRepo->trovaPerAccount($this->istruttoreA);

        try {
            $this->disponibilitaRepo->sostituisciSettimana($this->istruttoreA, [], $versione);
            self::fail('Una versione vecchia deve essere respinta.');
        } catch (DomainException) {
            self::assertSame($prima, $this->disponibilitaRepo->trovaPerAccount($this->istruttoreA));
        }
    }

    public function testUnErroreRipristinaTuttaLaSettimanaPrecedente(): void
    {
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '09:00', '12:00');
        $prima = $this->disponibilitaRepo->trovaPerAccount($this->istruttoreA);

        try {
            $this->disponibilitaRepo->sostituisciSettimana($this->istruttoreA, [
                ['giorno_settimana' => 2, 'ora_inizio' => '10:00', 'ora_fine' => '12:00'],
                ['giorno_settimana' => 8, 'ora_inizio' => '10:00', 'ora_fine' => '12:00'],
            ], $this->versione($this->istruttoreA));
            self::fail('Il giorno non valido deve causare rollback.');
        } catch (mysqli_sql_exception) {
            self::assertSame($prima, $this->disponibilitaRepo->trovaPerAccount($this->istruttoreA));
        }
    }

    public function testIstruttoreDisponibileInTuttiIGiorni(): void
    {
        $corso = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi', 'martedi']);
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '10:00', '11:00');
        $this->disponibilitaRepo->salva($this->istruttoreA, 2, '10:00', '11:00');

        $stato = $this->verificaStato($corso);
        self::assertTrue($stato['disponibile']);
        self::assertSame('Disponibile', $stato['motivo']);
    }

    public function testIstruttoreNonDisponibileIlMartedi(): void
    {
        $corso = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi', 'martedi']);
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '10:00', '11:00');

        $stato = $this->verificaStato($corso);
        self::assertFalse($stato['disponibile']);
        self::assertSame('Non disponibile martedì', $stato['motivo']);
    }

    public function testFasceConsecutiveCopronoIlCorso(): void
    {
        $corso = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '09:00', '10:00');
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '10:00', '11:00');

        self::assertTrue($this->verificaStato($corso)['disponibile']);
    }

    public function testIstruttoreGiaImpegnatoInUnAltroCorso(): void
    {
        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $pilates = $this->creaCorso('Pilates', $this->salaB, '10:30', '11:30', ['lunedi']);
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '09:00', '12:00');
        $this->assegnazioniRepo->salva($yoga, $this->istruttoreA, []);

        $stato = $this->verificaStato($pilates);
        self::assertFalse($stato['disponibile']);
        self::assertSame('Già impegnato lunedì', $stato['motivo']);
    }

    public function testCorsiConsecutiviNonSonoInConflitto(): void
    {
        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $pilates = $this->creaCorso('Pilates', $this->salaB, '11:00', '12:00', ['lunedi']);
        $this->disponibilitaRepo->salva($this->istruttoreA, 1, '09:00', '12:00');
        $this->assegnazioniRepo->salva($yoga, $this->istruttoreA, []);

        self::assertTrue($this->verificaStato($pilates)['disponibile']);
    }

    public function testSalvaTitolareESupplente(): void
    {
        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $this->assegnazioniRepo->salva($yoga, $this->istruttoreA, [$this->istruttoreB]);

        $assegnazioni = $this->assegnazioniRepo->elencaPerCorso($yoga);
        self::assertCount(2, $assegnazioni);
        self::assertSame('TITOLARE', $assegnazioni[0]['ruolo']);
        self::assertSame('SUPPLENTE', $assegnazioni[1]['ruolo']);
    }

    public function testRifiutaIstruttoreImpegnatoInAltroCorso(): void
    {
        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $pilates = $this->creaCorso('Pilates', $this->salaB, '10:30', '11:30', ['lunedi']);
        $this->assegnazioniRepo->salva($yoga, $this->istruttoreA, []);

        try {
            $this->assegnazioniRepo->salva($pilates, $this->istruttoreB, [$this->istruttoreA]);
            self::fail('Il conflitto doveva essere rilevato.');
        } catch (DomainException $errore) {
            self::assertStringContainsString('già assegnato', $errore->getMessage());
        }
        self::assertCount(0, $this->assegnazioniRepo->elencaPerCorso($pilates));
        self::assertCount(1, $this->assegnazioniRepo->elencaPerCorso($yoga));
    }

    public function testPermetteAssegnazioniInGiorniDiversi(): void
    {
        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $zumba = $this->creaCorso('Zumba', $this->salaA, '10:30', '11:30', ['martedi']);
        $this->assegnazioniRepo->salva($yoga, $this->istruttoreA, []);
        $this->assegnazioniRepo->salva($zumba, $this->istruttoreA, []);

        self::assertCount(1, $this->assegnazioniRepo->elencaPerCorso($yoga));
        self::assertCount(1, $this->assegnazioniRepo->elencaPerCorso($zumba));
    }

    public function testErroreNonCancellaAssegnazionePrecedente(): void
    {
        $yoga = $this->creaCorso('Yoga', $this->salaA, '10:00', '11:00', ['lunedi']);
        $this->assegnazioniRepo->salva($yoga, $this->istruttoreA, []);

        try {
            $this->assegnazioniRepo->salva($yoga, $this->istruttoreB, [$this->istruttoreB]);
            self::fail('Il database doveva rifiutare il duplicato.');
        } catch (Throwable) {
            self::assertSame($this->istruttoreA, $this->assegnazioniRepo->elencaPerCorso($yoga)[0]['account_id']);
        }
    }

    private function verificaStato(int $corso): array
    {
        return (new StatoDisponibilitaCorsoService(self::$connessione))->verifica($corso, [$this->istruttoreA])[$this->istruttoreA];
    }

    private function versione(int $accountId): string
    {
        return DisponibilitaIstruttoreRepository::versione($this->disponibilitaRepo->trovaPerAccount($accountId));
    }

    private function creaIstruttore(string $nome): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            [$nome, 'Test', '1995-01-01', bin2hex(random_bytes(8)) . '@example.test', '3331234567']
        );
        $id = (int) self::$connessione->insert_id;
        self::$connessione->execute_query("INSERT INTO account (id, password_hash, stato) VALUES (?, 'hash-test', 'ACTIVE')", [$id]);
        self::$connessione->execute_query('INSERT INTO account_ruoli (account_id, ruolo_id) VALUES (?, 3)', [$id]);
        return $id;
    }

    private function creaSala(string $nome): int
    {
        self::$connessione->execute_query(
            'INSERT INTO sale (nome, capienza, inizio_occupazione, fine_occupazione) VALUES (?, 30, ?, ?)',
            [$nome, '08:00:00', '20:00:00']
        );
        return (int) self::$connessione->insert_id;
    }

    private function creaCorso(string $nome, int $salaId, string $inizio, string $fine, array $giorniAttivi): int
    {
        self::$connessione->execute_query(
            'INSERT INTO corsi (nome, tipo_corso, descrizione, ora_inizio, ora_fine, minimo_partecipanti, max_partecipanti, sala_id)
             VALUES (?, ?, ?, ?, ?, 5, 20, ?)',
            [$nome, 'NORMALE', 'Corso di test', $inizio, $fine, $salaId]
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
