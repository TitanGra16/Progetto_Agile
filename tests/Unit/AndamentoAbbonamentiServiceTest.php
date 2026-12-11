<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Service\AndamentoAbbonamentiService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AndamentoAbbonamentiServiceTest extends TestCase
{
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
        $repository->expects(self::once())->method('riepilogoAndamento')
            ->willThrowException(new RuntimeException('Errore di test'));

        $risultato = (new AndamentoAbbonamentiService($repository))->calcola('2026-12-01', '2026-12-31');

        self::assertSame('errore', $risultato['esito']);
        self::assertNull($risultato['conteggi']);
        self::assertArrayHasKey('generale', $risultato['errori']);
    }
}
