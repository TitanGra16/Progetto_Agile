<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\AggiuntaCorsoController;
use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Exception\ConflittoOrarioCorsoException;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\SaleRepository;
use Ladythelemons\Fitslot\Service\AggiuntaCorsoService;
use Ladythelemons\Fitslot\Service\AggiuntaSalaService;
use Ladythelemons\Fitslot\Service\ValidatoreCorso;
use PHPUnit\Framework\TestCase;

/** Test unitari per gestione sale, validazione corsi, servizio e controller corsi. */
final class CorsoESalaServiceTest extends TestCase
{
    public function testAggiungeSalaValida(): void
    {
        $repository = $this->createMock(SaleRepository::class);
        $repository->method('esisteSalaConNome')->willReturn(false);
        $repository->expects(self::once())->method('salva')->willReturn(42);

        $risultato = (new AggiuntaSalaService($repository))->aggiunge([
            'nome' => 'Sala Prova', 'capienza' => 20, 'inizio_occupazione' => '08:00', 'fine_occupazione' => '20:00',
        ]);
        self::assertSame('successo', $risultato['esito']);
    }

    public function testRifiutaDatiSalaNonValidi(): void
    {
        $repository = $this->createMock(SaleRepository::class);
        $repository->expects(self::never())->method('esisteSalaConNome');

        $risultato = (new AggiuntaSalaService($repository))->aggiunge([
            'nome' => 'Sala Prova', 'capienza' => 0, 'inizio_occupazione' => '21:00', 'fine_occupazione' => '20:00',
        ]);
        self::assertSame('dati_non_validi', $risultato['esito']);
    }

    public function testRifiutaNomeSalaGiaEsistente(): void
    {
        $repository = $this->createMock(SaleRepository::class);
        $repository->method('esisteSalaConNome')->willReturn(true);
        $repository->expects(self::never())->method('salva');

        $risultato = (new AggiuntaSalaService($repository))->aggiunge([
            'nome' => 'Sala Prova', 'capienza' => 20, 'inizio_occupazione' => '08:00', 'fine_occupazione' => '20:00',
        ]);
        self::assertSame('nome_duplicato', $risultato['esito']);
    }

    public function testValidatoreAccettaCorsoValidoConGiorniRicorrenti(): void
    {
        self::assertTrue((new ValidatoreCorso())->valida($this->corsoValido()));
    }

    public function testValidatoreRifiutaCorsoSottoDurataMinima(): void
    {
        self::assertFalse((new ValidatoreCorso())->valida(array_replace($this->corsoValido(), ['ora_fine' => '10:59'])));
    }

    public function testValidatoreRifiutaCorsoSenzaGiorniValidi(): void
    {
        self::assertFalse((new ValidatoreCorso())->valida(array_replace($this->corsoValido(), ['giorni' => ['lunedi', 'giorno-inesistente']])));
    }

    public function testValidatoreRifiutaMinimoPartecipantiSuperioreAlMassimo(): void
    {
        self::assertFalse((new ValidatoreCorso())->valida(array_replace($this->corsoValido(), ['minimo_partecipanti' => '21'])));
    }

    public function testValidatoreRifiutaTipologiaNonSupportata(): void
    {
        self::assertFalse((new ValidatoreCorso())->valida(array_replace($this->corsoValido(), ['tipo_corso' => 'PISCINA'])));
    }

    public function testValidatoreAccettaIdSalaSuperioreAlRangeDiIntUnsigned(): void
    {
        self::assertTrue((new ValidatoreCorso())->valida(array_replace($this->corsoValido(), ['sala_id' => '4294967296'])));
    }

    public function testAggiungeCorsoNellaCapienzaEOrarioDellaSala(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->expects(self::once())->method('trovaSala')->with(3)->willReturn($this->sala());
        $repository->expects(self::once())->method('salva')->willReturn(42);

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge($this->corsoValido());
        self::assertSame('successo', $risultato['esito']);
        self::assertSame(42, $risultato['codice_corso']);
    }

    public function testRifiutaMassimoSuperioreAllaCapienzaDellaSala(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects(self::never())->method('salva');

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge(array_replace($this->corsoValido(), ['max_partecipanti' => '31']));
        self::assertSame('sala_non_valida', $risultato['esito']);
    }

    public function testRifiutaCorsoFuoriDagliOrariDellaSala(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects(self::never())->method('salva');

        $risultato = (new AggiuntaCorsoService($repository))->aggiunge(array_replace($this->corsoValido(), ['ora_inizio' => '19:30', 'ora_fine' => '20:30']));
        self::assertSame('orario_non_valido', $risultato['esito']);
    }

    public function testRifiutaCorsoSeLaSalaEOccupataNelloStessoOrario(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala());
        $repository->expects(self::once())->method('salva')->willThrowException(new ConflittoOrarioCorsoException());

        self::assertSame('conflitto_orario', (new AggiuntaCorsoService($repository))->aggiunge($this->corsoValido())['esito']);
    }

    public function testRiservaSalaPesiAlTipoSalaPesi(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala('Sala Pesi'));
        $repository->expects(self::never())->method('salva');

        self::assertSame('sala_non_valida', (new AggiuntaCorsoService($repository))->aggiunge($this->corsoValido())['esito']);
    }

    public function testAccettaCorsoDiNuotoNellaPiscina(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->method('esisteCorsoConNome')->willReturn(false);
        $repository->method('trovaSala')->willReturn($this->sala('Piscina'));
        $repository->expects(self::once())->method('salva')->willReturn(42);

        self::assertSame('successo', (new AggiuntaCorsoService($repository))->aggiunge(array_replace($this->corsoValido(), ['tipo_corso' => 'NUOTO']))['esito']);
    }

    public function testRifiutaNomeCorsoGiaEsistenteSenzaSalvare(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->expects(self::once())->method('esisteCorsoConNome')->with('Yoga')->willReturn(true);
        $repository->expects(self::never())->method('trovaSala');
        $repository->expects(self::never())->method('salva');

        self::assertSame('nome_duplicato', (new AggiuntaCorsoService($repository))->aggiunge($this->corsoValido())['esito']);
    }

    public function testAggiornaCorsoEscludendoIlProprioNomeDaiDuplicati(): void
    {
        $repository = $this->createMock(CorsoRepository::class);
        $repository->expects(self::once())->method('esisteCorsoConNomeEscluso')->with('Yoga', 42)->willReturn(false);
        $repository->expects(self::once())->method('trovaSala')->with(3)->willReturn($this->sala());
        $repository->expects(self::once())->method('aggiorna')->with(42, $this->corsoValido())->willReturn(true);

        $risultato = (new AggiuntaCorsoService($repository))->aggiorna(42, $this->corsoValido());
        self::assertSame('successo', $risultato['esito']);
        self::assertSame(42, $risultato['codice_corso']);
    }

    public function testControllerCaricaIlCorsoQuandoRiceveUnId(): void
    {
        $corso = new Corso(42, 'Yoga', 'NORMALE', 'Corso di yoga.', '10:00', '11:00', 5, 20, 3, ['lunedi', 'mercoledi']);
        $servizio = $this->createMock(AggiuntaCorsoService::class);
        $servizio->expects(self::once())->method('trovaPerId')->with(42)->willReturn($corso);

        $pagina = (new AggiuntaCorsoController($servizio))->gestisciRichiesta('GET', ['id' => '42']);
        self::assertSame(42, $pagina['id_corso']);
        self::assertSame('Yoga', $pagina['dati']['nome']);
        self::assertSame(['lunedi', 'mercoledi'], $pagina['dati']['giorni']);
    }

    public function testControllerAggiornaIlCorsoQuandoIlPostIncludeUnId(): void
    {
        $dati = $this->corsoValido();
        $servizio = $this->createMock(AggiuntaCorsoService::class);
        $servizio->expects(self::once())->method('aggiorna')->with(42, $dati)->willReturn([
            'esito' => 'successo', 'messaggio' => 'Corso aggiornato con successo.', 'codice_corso' => 42,
        ]);

        $pagina = (new AggiuntaCorsoController($servizio))->gestisciRichiesta('POST', ['id' => '42'] + $dati);
        self::assertSame('successo', $pagina['esito']);
        self::assertSame(42, $pagina['id_corso']);
    }

    private function corsoValido(): array
    {
        return [
            'nome' => 'Yoga', 'tipo_corso' => 'NORMALE', 'descrizione' => 'Corso di yoga.',
            'ora_inizio' => '10:00', 'ora_fine' => '11:00', 'minimo_partecipanti' => '5',
            'max_partecipanti' => '20', 'sala_id' => '3', 'giorni' => ['lunedi', 'mercoledi'],
        ];
    }

    private function sala(string $nome = 'Sala Prova'): array
    {
        return ['id' => 3, 'nome' => $nome, 'capienza' => 30, 'inizio_occupazione' => '08:00:00', 'fine_occupazione' => '20:00:00'];
    }
}
