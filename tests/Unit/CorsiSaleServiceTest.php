<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Exception\ConflittoOrarioCorsoException;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\LezioniRepository;
use Ladythelemons\Fitslot\Repository\SaleRepository;
use Ladythelemons\Fitslot\Service\AggiuntaCorsoService;
use Ladythelemons\Fitslot\Service\AggiuntaSalaService;
use Ladythelemons\Fitslot\Service\LezioniService;
use Ladythelemons\Fitslot\Service\ValidatoreCorso;
use PHPUnit\Framework\TestCase;

/**
 * Test unitari per servizi di gestione sale, corsi e palinsesto lezioni.
 */
final class CorsiSaleServiceTest extends TestCase
{
    /**
     * Verifica la validazione dei dati di una nuova sala e il rifiuto di nomi duplicati.
     */
    public function testAggiuntaSalaValidaERifiutaDuplicati(): void
    {
        $repo = $this->createMock(SaleRepository::class);
        $repo->method('esisteSalaConNome')->willReturnOnConsecutiveCalls(false, true);
        $repo->expects(self::once())->method('salva')->willReturn(42);
        $servizio = new AggiuntaSalaService($repo);

        $valida = ['nome' => 'Sala Prova', 'capienza' => 20, 'inizio_occupazione' => '08:00', 'fine_occupazione' => '20:00'];
        self::assertSame('successo', $servizio->aggiunge($valida)['esito']);
        self::assertSame('nome_duplicato', $servizio->aggiunge($valida)['esito']);
        self::assertSame('dati_non_validi', $servizio->aggiunge(array_replace($valida, ['capienza' => 0]))['esito']);
    }

    /**
     * Verifica la validazione del corso e la gestione di conflitti di orario o capienza sala.
     */
    public function testValidatoreCorsoEAggiuntaCorsoService(): void
    {
        $corso = [
            'nome' => 'Yoga', 'tipo_corso' => 'NORMALE', 'descrizione' => 'Corso di yoga.',
            'ora_inizio' => '10:00', 'ora_fine' => '11:00', 'minimo_partecipanti' => '5',
            'max_partecipanti' => '20', 'sala_id' => '3', 'giorni' => ['lunedi', 'mercoledi'],
        ];
        $validatore = new ValidatoreCorso();
        self::assertTrue($validatore->valida($corso));
        self::assertFalse($validatore->valida(array_replace($corso, ['ora_fine' => '10:59'])));
        self::assertFalse($validatore->valida(array_replace($corso, ['tipo_corso' => 'PISCINA'])));

        $sala = ['id' => 3, 'nome' => 'Sala Prova', 'capienza' => 30, 'inizio_occupazione' => '08:00:00', 'fine_occupazione' => '20:00:00'];
        $repo = $this->createMock(CorsoRepository::class);
        $repo->method('esisteCorsoConNome')->willReturn(false);
        $repo->method('trovaSala')->willReturn($sala);
        $repo->expects(self::exactly(2))->method('salva')->willReturnCallback(static function () {
            static $n = 0;
            if (++$n === 1) {
                return 42;
            }
            throw new ConflittoOrarioCorsoException();
        });
        $servizio = new AggiuntaCorsoService($repo);

        self::assertSame('successo', $servizio->aggiunge($corso)['esito']);
        self::assertSame('conflitto_orario', $servizio->aggiunge($corso)['esito']);
        self::assertSame('sala_non_valida', $servizio->aggiunge(array_replace($corso, ['max_partecipanti' => '31']))['esito']);
        self::assertSame('orario_non_valido', $servizio->aggiunge(array_replace($corso, ['ora_inizio' => '19:30', 'ora_fine' => '20:30']))['esito']);
    }

    /**
     * Verifica la generazione delle lezioni nella finestra di otto settimane e il blocco fuori intervallo.
     */
    public function testLezioniServiceGeneraFinestraOttoSettimaneEBloccaFuoriIntervallo(): void
    {
        $tz = new DateTimeZone('Europe/Rome');
        $adesso = new DateTimeImmutable('2026-12-21 10:30:00', $tz);
        $inizio = $adesso->setTime(0, 0);

        $repo = $this->createMock(LezioniRepository::class);
        $repo->expects(self::once())->method('generaLezioniFuture');
        $repo->expects(self::once())->method('elencaIntervallo')->willReturn([['id' => 12, 'corso_nome' => 'Yoga']]);

        $servizio = new LezioniService($repo, $adesso);
        $risultato = $servizio->consultaSettimana($inizio->modify('+2 days'));
        self::assertCount(1, $risultato['lezioni']);

        $this->expectException(InvalidArgumentException::class);
        $servizio->consultaSettimana($inizio->modify('+56 days'));
    }
}
