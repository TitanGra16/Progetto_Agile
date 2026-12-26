<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\AssegnazioneIstruttoriService;
use Ladythelemons\Fitslot\Service\DisponibilitaIstruttoreService;
use PHPUnit\Framework\TestCase;

/**
 * Test unitari per disponibilità settimanale e assegnazione degli istruttori ai corsi.
 */
final class IstruttoriServiceTest extends TestCase
{
    /**
     * Verifica validazione, salvataggio settimanale e rilevamento di sovrapposizioni nelle disponibilità.
     */
    public function testDisponibilitaValidaSalvaSettimanaERilevaSovrapposizioni(): void
    {
        $repo = $this->createMock(DisponibilitaIstruttoreRepository::class);
        $repo->expects(self::once())->method('sostituisciSettimana');
        $repo->method('trovaPerAccount')->willReturn([
            ['id' => 7, 'account_id' => 12, 'giorno_settimana' => 1, 'ora_inizio' => '15:00:00', 'ora_fine' => '19:00:00'],
        ]);
        $repo->expects(self::never())->method('salva');

        $servizio = new DisponibilitaIstruttoreService($repo);

        self::assertSame([], $servizio->valida(7, ['giorno_settimana' => 1, 'ora_inizio' => '05:00', 'ora_fine' => '24:00'])['errori']);
        self::assertNotEmpty($servizio->valida(7, ['giorno_settimana' => 1, 'ora_inizio' => '09:10', 'ora_fine' => '10:00'])['errori']);

        $fasce = [['giorno_settimana' => 1, 'ora_inizio' => '09:30', 'ora_fine' => '12:00']];
        self::assertSame('ok', $servizio->salvaSettimana(7, $fasce, str_repeat('a', 64))['esito']);
        self::assertSame('errore', $servizio->salvaSettimana(7, $fasce, 'versione-non-valida')['esito']);
        self::assertSame('errore', $servizio->crea(12, ['giorno_settimana' => '1', 'ora_inizio' => '18:00', 'ora_fine' => '20:00'])['esito']);
    }

    /**
     * Verifica che l'assegnazione degli istruttori controlli disponibilità, ruolo e assenza di duplicati.
     */
    public function testAssegnazioneIstruttoriVerificaDisponibilitaERuolo(): void
    {
        $assegnazioni = $this->createMock(AssegnazioneIstruttoriRepository::class);
        $assegnazioni->method('elencaIstruttori')->willReturn([
            ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
            ['account_id' => 22, 'nome' => 'Luca', 'cognome' => 'Bianchi'],
        ]);
        $assegnazioni->expects(self::once())->method('salva')->with(10, 21, [22]);

        $corsi = $this->createStub(CorsoRepository::class);
        $corsi->method('trovaPerId')->willReturn(new Corso(
            id: 10, nome: 'Yoga', tipo_corso: 'NORMALE', descrizione: 'Corso',
            ora_inizio: '10:00', ora_fine: '11:00', minimo_partecipanti: 5, max_partecipanti: 20,
            sala_id: 3, giorni: ['lunedi', 'mercoledi']
        ));
        $disponibilita = $this->createStub(DisponibilitaIstruttoreRepository::class);
        $disponibilita->method('trovaPerAccount')->willReturnMap([
            [21, [
                ['id' => 1, 'account_id' => 21, 'giorno_settimana' => 1, 'ora_inizio' => '09:00:00', 'ora_fine' => '12:00:00'],
                ['id' => 2, 'account_id' => 21, 'giorno_settimana' => 3, 'ora_inizio' => '09:00:00', 'ora_fine' => '12:00:00'],
            ]],
            [22, [
                ['id' => 3, 'account_id' => 22, 'giorno_settimana' => 1, 'ora_inizio' => '10:00:00', 'ora_fine' => '13:00:00'],
                ['id' => 4, 'account_id' => 22, 'giorno_settimana' => 3, 'ora_inizio' => '10:00:00', 'ora_fine' => '13:00:00'],
            ]],
        ]);

        $servizio = new AssegnazioneIstruttoriService($assegnazioni, $corsi, $disponibilita);

        self::assertSame('successo', $servizio->assegna(10, '21', ['22'])['esito']);
        self::assertSame('errore', $servizio->assegna(10, 99, [])['esito']);
        self::assertSame('errore', $servizio->assegna(10, 21, [21])['esito']);
    }
}
