<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AbbonamentoAttivoService;
use Ladythelemons\Fitslot\Service\AndamentoAbbonamentiService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Test unitari per abbonamenti attivi e calcolo dell'andamento abbonamenti. */
final class AbbonamentoAttivoEAndamentoTest extends TestCase
{
    public function testElencaPiuAbbonamentiNellaDataIndicata(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $abbonamenti = [
            ['id' => 4, 'utente_id' => 12, 'categoria_acquistata' => 'PACCHETTO', 'ingressi_residui' => 6],
            ['id' => 5, 'utente_id' => 12, 'categoria_acquistata' => 'TEMPO', 'data_scadenza' => '2027-01-03'],
        ];
        $repository->expects(self::once())->method('elencaAttivi')->with(12, '2026-12-03')->willReturn($abbonamenti);

        self::assertSame($abbonamenti, (new AbbonamentoAttivoService($repository))->elencaPerUtente(12, new DateTimeImmutable('2026-12-03')));
    }

    public function testRestituisceElencoVuotoPerUnUtenteNonValido(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->expects(self::never())->method('elencaAttivi');

        self::assertSame([], (new AbbonamentoAttivoService($repository))->elencaPerUtente(0));
    }

    public function testRestituisceElencoVuotoSeNonEsistonoAbbonamentiAttivi(): void
    {
        $repository = $this->createStub(AbbonamentoRepository::class);
        $repository->method('elencaAttivi')->willReturn([]);

        self::assertSame([], (new AbbonamentoAttivoService($repository))->elencaPerUtente(12, new DateTimeImmutable('2026-12-03')));
    }

    public function testMantieneIDatiNecessariAllaVisualizzazione(): void
    {
        $repository = $this->createStub(AbbonamentoRepository::class);
        $abbonamento = [
            'id' => 8, 'utente_id' => 12, 'nome_acquistato' => 'Mensile completo', 'categoria_acquistata' => 'TEMPO',
            'servizi_inclusi' => ['SALA_PESI', 'PISCINA', 'CORSI'], 'data_scadenza' => '2027-01-03', 'ingressi_residui' => null,
        ];
        $repository->method('elencaAttivi')->willReturn([$abbonamento]);

        $risultato = (new AbbonamentoAttivoService($repository))->elencaPerUtente(12, new DateTimeImmutable('2026-12-03'));
        self::assertSame('Mensile completo', $risultato[0]['nome_acquistato']);
        self::assertSame(['SALA_PESI', 'PISCINA', 'CORSI'], $risultato[0]['servizi_inclusi']);
        self::assertSame('2027-01-03', $risultato[0]['data_scadenza']);
        self::assertNull($risultato[0]['ingressi_residui']);
    }

    #[DataProvider('periodiValidi')]
    public function testIncludeTuttaLaDataFinale(string $inizio, string $fine, string $fineEsclusiva): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->expects(self::once())->method('riepilogoAndamento')
            ->with($inizio . ' 00:00:00', $fineEsclusiva . ' 00:00:00')
            ->willReturn(['nuovi' => 5, 'rinnovi' => 3, 'scadenze' => 2]);

        $risultato = (new AndamentoAbbonamentiService($repository))->calcola($inizio, $fine);
        self::assertSame('ok', $risultato['esito']);
        self::assertSame(['nuovi' => 5, 'rinnovi' => 3, 'scadenze' => 2], $risultato['conteggi']);
    }

    public static function periodiValidi(): array
    {
        return [
            ['2026-12-01', '2026-12-31', '2027-01-01'],
            ['2026-12-10', '2026-12-10', '2026-12-11'],
            ['2028-02-01', '2028-02-29', '2028-03-01'],
        ];
    }

    #[DataProvider('periodiNonValidi')]
    public function testRifiutaDateNonValideSenzaLeggereIlDatabase(string $inizio, string $fine): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->expects(self::never())->method('riepilogoAndamento');

        $risultato = (new AndamentoAbbonamentiService($repository))->calcola($inizio, $fine);
        self::assertSame('errore', $risultato['esito']);
        self::assertNull($risultato['conteggi']);
        self::assertNotEmpty($risultato['errori']);
    }

    public static function periodiNonValidi(): array
    {
        return [
            ['', '2026-12-31'], ['2026-12-01', ''],
            ['2026-02-30', '2026-03-01'], ['2026-12-01', '2026-13-01'],
            ['2026-12-11', '2026-12-10'], ['11/12/2026', '2026-12-31'],
        ];
    }

    public function testNonMostraZeroSeLaLetturaFallisce(): void
    {
        $repository = $this->createMock(AbbonamentoRepository::class);
        $repository->expects(self::once())->method('riepilogoAndamento')->willThrowException(new RuntimeException('Errore di test'));

        $risultato = (new AndamentoAbbonamentiService($repository))->calcola('2026-12-01', '2026-12-31');
        self::assertSame('errore', $risultato['esito']);
        self::assertNull($risultato['conteggi']);
        self::assertArrayHasKey('generale', $risultato['errori']);
    }
}
