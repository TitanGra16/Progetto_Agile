<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use Ladythelemons\Fitslot\Service\AssegnazioneIstruttoriService;
use PHPUnit\Framework\TestCase;

final class AssegnazioneIstruttoriServiceTest extends TestCase
{
    public function testAssegnaTitolareESupplenteDisponibili(): void
    {
        $assegnazioni = $this->createMock(
            AssegnazioneIstruttoriRepository::class
        );

        $assegnazioni->method('elencaIstruttori')
            ->willReturn([
                ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
                ['account_id' => 22, 'nome' => 'Luca', 'cognome' => 'Bianchi'],
            ]);

        $assegnazioni->expects(self::once())
            ->method('salva')
            ->with(10, 21, [22]);

        $servizio = $this->creaServizio(
            $assegnazioni,
            [
                21 => [
                    $this->fascia(21, 1, '09:00', '12:00'),
                    $this->fascia(21, 3, '09:00', '12:00'),
                ],
                22 => [
                    $this->fascia(22, 1, '10:00', '13:00'),
                    $this->fascia(22, 3, '10:00', '13:00'),
                ],
            ]
        );

        $risultato = $servizio->assegna(10, '21', ['22']);

        self::assertSame('successo', $risultato['esito']);
    }

    public function testRifiutaIstruttoreNonDisponibile(): void
    {
        $assegnazioni = $this->createMock(
            AssegnazioneIstruttoriRepository::class
        );

        $assegnazioni->method('elencaIstruttori')
            ->willReturn([
                ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
            ]);

        $assegnazioni->expects(self::never())
            ->method('salva');

        $servizio = $this->creaServizio(
            $assegnazioni,
            [
                21 => [
                    $this->fascia(21, 1, '09:00', '12:00'),
                    $this->fascia(21, 3, '14:00', '18:00'),
                ],
            ]
        );

        $risultato = $servizio->assegna(10, 21, []);

        self::assertSame('errore', $risultato['esito']);
    }

    public function testRifiutaIstruttoreSenzaDisponibilitaInUnGiorno(): void
    {
        $assegnazioni = $this->createMock(
            AssegnazioneIstruttoriRepository::class
        );

        $assegnazioni->method('elencaIstruttori')
            ->willReturn([
                ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
            ]);

        $assegnazioni->expects(self::never())
            ->method('salva');

        $servizio = $this->creaServizio(
            $assegnazioni,
            [
                21 => [
                    $this->fascia(21, 1, '09:00', '12:00'),
                ],
            ]
        );

        $risultato = $servizio->assegna(10, 21, []);

        self::assertSame('errore', $risultato['esito']);
    }

    public function testRifiutaUtenteCheNonEUnIstruttore(): void
    {
        $assegnazioni = $this->createMock(
            AssegnazioneIstruttoriRepository::class
        );

        $assegnazioni->method('elencaIstruttori')
            ->willReturn([
                ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
            ]);

        $assegnazioni->expects(self::never())
            ->method('salva');

        $servizio = $this->creaServizio($assegnazioni, []);

        $risultato = $servizio->assegna(10, 99, []);

        self::assertSame('errore', $risultato['esito']);
        self::assertStringContainsString(
            'non è un istruttore attivo',
            $risultato['messaggio']
        );
    }

    public function testRifiutaTitolarePresenteAncheTraISupplenti(): void
    {
        $assegnazioni = $this->createMock(
            AssegnazioneIstruttoriRepository::class
        );

        $assegnazioni->expects(self::never())
            ->method('salva');

        $servizio = $this->creaServizio($assegnazioni, []);

        $risultato = $servizio->assegna(10, 21, [21]);

        self::assertSame('errore', $risultato['esito']);
    }

    public function testAccettaDisponibilitaConFasceConsecutive(): void
    {
        $assegnazioni = $this->createMock(
            AssegnazioneIstruttoriRepository::class
        );

        $assegnazioni->method('elencaIstruttori')
            ->willReturn([
                ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
            ]);

        $assegnazioni->expects(self::once())
            ->method('salva')
            ->with(10, 21, []);

        $servizio = $this->creaServizio(
            $assegnazioni,
            [
                21 => [
                    $this->fascia(21, 1, '09:00', '10:00'),
                    $this->fascia(21, 1, '10:00', '11:00'),
                    $this->fascia(21, 3, '09:00', '11:00'),
                ],
            ]
        );

        $risultato = $servizio->assegna(10, 21, []);

        self::assertSame('successo', $risultato['esito']);
    }

    public function testRifiutaDisponibilitaConUnIntervalloScoperto(): void
    {
        $assegnazioni = $this->createMock(
            AssegnazioneIstruttoriRepository::class
        );

        $assegnazioni->method('elencaIstruttori')
            ->willReturn([
                ['account_id' => 21, 'nome' => 'Marco', 'cognome' => 'Rossi'],
            ]);

        $assegnazioni->expects(self::never())
            ->method('salva');

        $servizio = $this->creaServizio(
            $assegnazioni,
            [
                21 => [
                    $this->fascia(21, 1, '09:00', '10:15'),
                    $this->fascia(21, 1, '10:30', '11:00'),
                    $this->fascia(21, 3, '09:00', '11:00'),
                ],
            ]
        );

        $risultato = $servizio->assegna(10, 21, []);

        self::assertSame('errore', $risultato['esito']);
    }

    private function creaServizio(
        AssegnazioneIstruttoriRepository $assegnazioni,
        array $fascePerIstruttore
    ): AssegnazioneIstruttoriService {
        $corsi = $this->createStub(CorsoRepository::class);

        $corsi->method('trovaPerId')
            ->willReturn(new Corso(
                id: 10,
                nome: 'Yoga',
                tipo_corso: 'NORMALE',
                descrizione: 'Corso di yoga',
                ora_inizio: '10:00',
                ora_fine: '11:00',
                minimo_partecipanti: 5,
                max_partecipanti: 20,
                sala_id: 3,
                giorni: ['lunedi', 'mercoledi']
            ));

        $disponibilita = $this->createStub(
            DisponibilitaIstruttoreRepository::class
        );

        $disponibilita->method('trovaPerAccount')
            ->willReturnCallback(
                static fn (int $id): array =>
                    $fascePerIstruttore[$id] ?? []
            );

        return new AssegnazioneIstruttoriService(
            $assegnazioni,
            $corsi,
            $disponibilita
        );
    }

    private function fascia(
        int $accountId,
        int $giorno,
        string $inizio,
        string $fine
    ): array {
        return [
            'id' => 1,
            'account_id' => $accountId,
            'giorno_settimana' => $giorno,
            'ora_inizio' => $inizio . ':00',
            'ora_fine' => $fine . ':00',
        ];
    }
}
