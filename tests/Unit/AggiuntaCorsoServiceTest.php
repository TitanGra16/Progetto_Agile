<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Service\AggiuntaCorsoService;
use PHPUnit\Framework\TestCase;

final class AggiuntaCorsoServiceTest extends TestCase
{
    public function testAggiungeCorsoNellaCapienzaEOrarioDellaSala(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->expects($this->once())->method('trovaSala')->with(3)->willReturn($this->sala());
        $repository->expects($this->once())->method('salva')->willReturn(42);

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($this->corsoValido());

        self::assertSame('successo', $risultato['esito']);
        self::assertSame(42, $risultato['codice_corso']);
    }

    public function testRifiutaMassimoSuperioreAllaCapienzaDellaSala(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects($this->never())->method('salva');
        $corso = $this->corsoValido();
        $corso['max_partecipanti'] = '31';

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('sala_non_valida', $risultato['esito']);
    }

    public function testRifiutaCorsoFuoriDagliOrariDellaSala(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects($this->never())->method('salva');
        $corso = $this->corsoValido();
        $corso['ora_inizio'] = '19:30';

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('orario_non_valido', $risultato['esito']);
    }

    public function testRiservaPiscinaAlTipoNuoto(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala('Piscina'));
        $repository->expects($this->never())->method('salva');
        $corso = $this->corsoValido();

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('sala_non_valida', $risultato['esito']);
    }

    public function testRiservaSalaPesiAlTipoSalaPesi(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala('Sala Pesi'));
        $repository->expects($this->never())->method('salva');
        $corso = $this->corsoValido();

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('sala_non_valida', $risultato['esito']);
    }

    public function testAccettaCorsoDiNuotoNellaPiscina(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala('Piscina'));
        $repository->expects($this->once())->method('salva')->willReturn(42);
        $corso = $this->corsoValido();
        $corso['tipo_corso'] = 'NUOTO';

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('successo', $risultato['esito']);
    }

    public function testRifiutaCorsoDiNuotoFuoriDallaPiscina(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects($this->never())->method('salva');
        $corso = $this->corsoValido();
        $corso['tipo_corso'] = 'NUOTO';

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('sala_non_valida', $risultato['esito']);
    }

    public function testAccettaCorsoSalaPesiNellaSalaPesi(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala('Sala Pesi'));
        $repository->expects($this->once())->method('salva')->willReturn(42);
        $corso = $this->corsoValido();
        $corso['tipo_corso'] = 'SALA_PESI';

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('successo', $risultato['esito']);
    }

    public function testRifiutaCorsoSalaPesiFuoriDallaSalaPesi(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects($this->never())->method('salva');
        $corso = $this->corsoValido();
        $corso['tipo_corso'] = 'SALA_PESI';

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($corso);

        self::assertSame('sala_non_valida', $risultato['esito']);
    }

    public function testRifiutaNomeGiaEsistenteSenzaSalvare(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->expects($this->once())->method('esisteCorsoConNome')->with('Yoga')->willReturn(true);
        $repository->expects($this->never())->method('trovaSala');
        $repository->expects($this->never())->method('salva');

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($this->corsoValido());

        self::assertSame('nome_duplicato', $risultato['esito']);
    }

    public function testGestisceLaViolazioneDiUnicitaQuandoDueInserimentiSiIncrociano(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects($this->once())
            ->method('salva')
            ->willThrowException(new mysqli_sql_exception('Duplicate entry', 1062));

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($this->corsoValido());

        self::assertSame('nome_duplicato', $risultato['esito']);
    }

    /** @return array<string, mixed> */
    private function corsoValido(): array
    {
        return [
            'nome' => 'Yoga',
            'tipo_corso' => 'NORMALE',
            'descrizione' => 'Corso di yoga.',
            'ora_inizio' => '10:00',
            'durata' => '60',
            'minimo_partecipanti' => '5',
            'max_partecipanti' => '20',
            'sala_id' => '3',
            'giorni' => ['lunedi', 'mercoledi'],
        ];
    }

    /** @return array{id:int,nome:string,capienza:int,inizio_occupazione:string,fine_occupazione:string} */
    private function sala(string $nome = 'Sala Prova'): array
    {
        return [
            'id' => 3,
            'nome' => $nome,
            'capienza' => 30,
            'inizio_occupazione' => '08:00:00',
            'fine_occupazione' => '20:00:00',
        ];
    }
}
