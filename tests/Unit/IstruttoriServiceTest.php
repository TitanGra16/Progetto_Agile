<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\AssegnazioneIstruttoriService;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use PHPUnit\Framework\TestCase;

/** Test unitari per disponibilità settimanale e assegnazione degli istruttori ai corsi. */
final class IstruttoriServiceTest extends TestCase
{
    public function testAccettaSoloFasceIntereNellOrarioDiApertura(): void
    {
        $servizio = new DisponibilitaIstruttoreService($this->createStub(DisponibilitaIstruttoreRepository::class));
        foreach ([['05:00', '05:30'], ['23:30', '24:00'], ['05:00', '24:00']] as [$inizio, $fine]) {
            self::assertSame([], $servizio->valida(7, ['giorno_settimana' => 1, 'ora_inizio' => $inizio, 'ora_fine' => $fine])['errori']);
        }
        foreach ([['04:30', '05:30'], ['23:30', '24:30'], ['09:10', '10:00'], ['24:00', '24:00'], ['23:30', '00:00']] as [$inizio, $fine]) {
            self::assertNotEmpty($servizio->valida(7, ['giorno_settimana' => 1, 'ora_inizio' => $inizio, 'ora_fine' => $fine])['errori']);
        }
    }

    public function testSalvaLaSettimanaSoloPerLAccountIndicato(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $fasce = [['giorno_settimana' => 1, 'ora_inizio' => '09:30', 'ora_fine' => '12:00']];
        $versione = str_repeat('a', 64);
        $repository->expects(self::once())->method('sostituisciSettimana')->with(7, $fasce, $versione);
        $input = $fasce;
        $input[0]['account_id'] = 999;

        self::assertSame('ok', (new DisponibilitaIstruttoreService($repository))->salvaSettimana(7, $input, $versione)['esito']);
    }

    public function testRifiutaSettimaneNonValidePrimaDiScrivere(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::never())->method('sostituisciSettimana');
        $servizio = new DisponibilitaIstruttoreService($repository);
        $fascia = ['giorno_settimana' => 1, 'ora_inizio' => '09:00', 'ora_fine' => '12:00'];
        foreach ([null, ['non valida'], [$fascia, $fascia], [array_replace($fascia, ['giorno_settimana' => 8])], [array_replace($fascia, ['ora_inizio' => '09:10'])]] as $fasce) {
            self::assertSame('errore', $servizio->salvaSettimana(7, $fasce, str_repeat('a', 64))['esito']);
        }
        self::assertSame('errore', $servizio->salvaSettimana(7, [], 'versione-non-valida')['esito']);
        self::assertSame('errore', $servizio->salvaSettimana(0, [], str_repeat('a', 64))['esito']);
    }

    public function testSegnalaUnaSettimanaModificataInUnAltraScheda(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('sostituisciSettimana')->willThrowException(new DomainException('Settimana modificata.'));

        $risultato = (new DisponibilitaIstruttoreService($repository))->salvaSettimana(7, [], str_repeat('a', 64));
        self::assertSame('errore', $risultato['esito']);
        self::assertSame('Settimana modificata.', $risultato['errori']['settimana']);
    }

    public function testCreaUnaDisponibilitaValida(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('trovaPerAccount')->with(12)->willReturn([]);
        $repository->expects(self::once())->method('salva')->with(12, 1, '15:00', '19:00')->willReturn(25);

        $risultato = (new DisponibilitaIstruttoreService($repository))->crea(12, ['giorno_settimana' => '1', 'ora_inizio' => '15:00', 'ora_fine' => '19:00']);
        self::assertSame('ok', $risultato['esito']);
        self::assertSame(25, $risultato['id']);
    }

    public function testSegnalaUnErroreSeIlSalvataggioFallisce(): void
    {
        $repository = $this->createStub(DisponibilitaIstruttoreRepository::class);
        $repository->method('trovaPerAccount')->willReturn([]);
        $repository->method('salva')->willThrowException(new mysqli_sql_exception('Errore di test'));

        $risultato = (new DisponibilitaIstruttoreService($repository))->crea(12, ['giorno_settimana' => '1', 'ora_inizio' => '15:00', 'ora_fine' => '19:00']);
        self::assertSame('errore', $risultato['esito']);
        self::assertSame('Non è stato possibile salvare la disponibilità.', $risultato['errori']['database']);
    }

    public function testRifiutaUnIntervalloConOrarioFinaleNonValido(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::never())->method('salva');

        $risultato = (new DisponibilitaIstruttoreService($repository))->valida(12, ['giorno_settimana' => '1', 'ora_inizio' => '19:00', 'ora_fine' => '15:00']);
        self::assertArrayHasKey('orari', $risultato['errori']);
    }

    public function testRifiutaUnaSovrapposizioneNelloStessoGiorno(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('trovaPerAccount')->willReturn([$this->fascia(12, 1, '15:00', '19:00')]);
        $repository->expects(self::never())->method('salva');

        $risultato = (new DisponibilitaIstruttoreService($repository))->crea(12, ['giorno_settimana' => '1', 'ora_inizio' => '18:00', 'ora_fine' => '20:00']);
        self::assertSame('errore', $risultato['esito']);
        self::assertArrayHasKey('orari', $risultato['errori']);
    }

    public function testPermetteFasceAdiacenti(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->method('trovaPerAccount')->willReturn([$this->fascia(12, 1, '15:00', '17:00')]);
        $repository->expects(self::once())->method('salva')->willReturn(8);

        self::assertSame('ok', (new DisponibilitaIstruttoreService($repository))->crea(12, ['giorno_settimana' => '1', 'ora_inizio' => '17:00', 'ora_fine' => '19:00'])['esito']);
    }

    public function testAggiornaLaDisponibilitaDellAccount(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(7, 12)->willReturn($this->fascia(12, 1, '15:00', '19:00'));
        $repository->method('trovaPerAccount')->willReturn([]);
        $repository->expects(self::once())->method('aggiorna')->with(7, 12, 2, '16:00', '20:00');

        self::assertSame('ok', (new DisponibilitaIstruttoreService($repository))->aggiorna(7, 12, ['giorno_settimana' => '2', 'ora_inizio' => '16:00', 'ora_fine' => '20:00'])['esito']);
    }

    public function testNonPermetteDiEliminareLaDisponibilitaDiUnAltroAccount(): void
    {
        $repository = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(7, 12)->willReturn(null);
        $repository->expects(self::never())->method('elimina');

        $risultato = (new DisponibilitaIstruttoreService($repository))->elimina(7, 12);
        self::assertSame('errore', $risultato['esito']);
        self::assertArrayHasKey('id', $risultato['errori']);
    }

    public function testAssegnaTitolareESupplenteDisponibili(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->method('elencaIstruttori')->willReturn([
            ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
            ['account_id' => 22, 'nome' => 'Luca', 'cognome' => 'Bianchi'],
        ]);
        $assegnazioni->expects(self::once())->method('salva')->with(10, 21, [22]);

        $servizio = $this->creaServizioAssegnazione($assegnazioni, [
            21 => [$this->fascia(21, 1, '09:00', '12:00'), $this->fascia(21, 3, '09:00', '12:00')],
            22 => [$this->fascia(22, 1, '10:00', '13:00'), $this->fascia(22, 3, '10:00', '13:00')],
        ]);

        self::assertSame('successo', $servizio->assegna(10, '21', ['22'])['esito']);
    }

    public function testRifiutaIstruttoreNonDisponibile(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->method('elencaIstruttori')->willReturn([['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi']]);
        $assegnazioni->expects(self::never())->method('salva');

        $servizio = $this->creaServizioAssegnazione($assegnazioni, [
            21 => [$this->fascia(21, 1, '09:00', '12:00'), $this->fascia(21, 3, '14:00', '18:00')],
        ]);
        self::assertSame('errore', $servizio->assegna(10, 21, [])['esito']);
    }

    public function testRifiutaIstruttoreSenzaDisponibilitaInUnGiorno(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->method('elencaIstruttori')->willReturn([['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi']]);
        $assegnazioni->expects(self::never())->method('salva');

        $servizio = $this->creaServizioAssegnazione($assegnazioni, [21 => [$this->fascia(21, 1, '09:00', '12:00')]]);
        self::assertSame('errore', $servizio->assegna(10, 21, [])['esito']);
    }

    public function testRifiutaUtenteCheNonEUnIstruttore(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->method('elencaIstruttori')->willReturn([['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi']]);
        $assegnazioni->expects(self::never())->method('salva');

        $risultato = $this->creaServizioAssegnazione($assegnazioni, [])->assegna(10, 99, []);
        self::assertSame('errore', $risultato['esito']);
        self::assertStringContainsString('non è un istruttore attivo', $risultato['messaggio']);
    }

    public function testRifiutaTitolarePresenteAncheTraISupplenti(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->expects(self::never())->method('salva');

        self::assertSame('errore', $this->creaServizioAssegnazione($assegnazioni, [])->assegna(10, 21, [21])['esito']);
    }

    public function testAccettaDisponibilitaConFasceConsecutive(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->method('elencaIstruttori')->willReturn([['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi']]);
        $assegnazioni->expects(self::once())->method('salva')->with(10, 21, []);

        $servizio = $this->creaServizioAssegnazione($assegnazioni, [
            21 => [$this->fascia(21, 1, '09:00', '10:00'), $this->fascia(21, 1, '10:00', '11:00'), $this->fascia(21, 3, '09:00', '11:00')],
        ]);
        self::assertSame('successo', $servizio->assegna(10, 21, [])['esito']);
    }

    public function testRifiutaDisponibilitaConUnIntervalloScoperto(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->method('elencaIstruttori')->willReturn([['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi']]);
        $assegnazioni->expects(self::never())->method('salva');

        $servizio = $this->creaServizioAssegnazione($assegnazioni, [
            21 => [$this->fascia(21, 1, '09:00', '10:15'), $this->fascia(21, 1, '10:30', '11:00'), $this->fascia(21, 3, '09:00', '11:00')],
        ]);
        self::assertSame('errore', $servizio->assegna(10, 21, [])['esito']);
    }

    private function creaServizioAssegnazione(AssegnazioneIstruttoriRepository $assegnazioni, array $fascePerIstruttore): AssegnazioneIstruttoriService
    {
        $corsi = $this->createStub(CorsoRepository::class);
        $corsi->method('trovaPerId')->willReturn(new Corso(
            id: 10, nome: 'Yoga', tipo_corso: 'NORMALE', descrizione: 'Corso di yoga',
            ora_inizio: '10:00', ora_fine: '11:00', minimo_partecipanti: 5, max_partecipanti: 20,
            sala_id: 3, giorni: ['lunedi', 'mercoledi']
        ));
        $disponibilita = $this->createStub(DisponibilitaIstruttoreRepository::class);
        $disponibilita->method('trovaPerAccount')->willReturnCallback(static fn(int $id): array => $fascePerIstruttore[$id] ?? []);

        return new AssegnazioneIstruttoriService($assegnazioni, $corsi, $disponibilita);
    }

    private function fascia(int $accountId, int $giorno, string $inizio, string $fine): array
    {
        return ['id' => 7, 'account_id' => $accountId, 'giorno_settimana' => $giorno, 'ora_inizio' => $inizio . ':00', 'ora_fine' => $fine . ':00'];
    }
}
