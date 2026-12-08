<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\AggiuntaCorsoController;
use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Service\AggiuntaCorsoService;
use PHPUnit\Framework\TestCase;

final class AggiuntaCorsoControllerTest extends TestCase
{
    public function testCaricaIlCorsoQuandoRiceveUnId(): void
    {
        $corso = new Corso(
            42,
            'Yoga',
            'NORMALE',
            'Corso di yoga.',
            '10:00',
            '11:00',
            5,
            20,
            3,
            ['lunedi', 'mercoledi']
        );
        $servizio = $this->createMock(AggiuntaCorsoService::class);
        $servizio->expects($this->once())->method('trovaPerId')->with(42)->willReturn($corso);

        $pagina = (new AggiuntaCorsoController($servizio))->gestisciRichiesta('GET', ['id' => '42']);

        self::assertSame(42, $pagina['id_corso']);
        self::assertSame('Yoga', $pagina['dati']['nome']);
        self::assertSame('3', $pagina['dati']['sala_id']);
        self::assertSame(['lunedi', 'mercoledi'], $pagina['dati']['giorni']);
    }

    public function testAggiornaIlCorsoQuandoIlPostIncludeUnId(): void
    {
        $dati = [
            'nome' => 'Yoga',
            'tipo_corso' => 'NORMALE',
            'descrizione' => 'Corso di yoga.',
            'ora_inizio' => '10:00',
            'ora_fine' => '11:00',
            'minimo_partecipanti' => '5',
            'max_partecipanti' => '20',
            'sala_id' => '3',
            'giorni' => ['lunedi', 'mercoledi'],
        ];
        $servizio = $this->createMock(AggiuntaCorsoService::class);
        $servizio->expects($this->once())
            ->method('aggiorna')
            ->with(42, $dati)
            ->willReturn([
                'esito' => 'successo',
                'messaggio' => 'Corso aggiornato con successo.',
                'codice_corso' => 42,
            ]);

        $pagina = (new AggiuntaCorsoController($servizio))->gestisciRichiesta(
            'POST',
            ['id' => '42'] + $dati
        );

        self::assertSame('successo', $pagina['esito']);
        self::assertSame(42, $pagina['id_corso']);
        self::assertSame($dati, $pagina['dati']);
    }
}
