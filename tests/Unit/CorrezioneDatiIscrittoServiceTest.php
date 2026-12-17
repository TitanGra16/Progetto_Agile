<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\CorrezioneDatiIscrittoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CorrezioneDatiIscrittoServiceTest extends TestCase
{
    private function datiValidi(): array
    {
        return [
            'nome' => 'Anna',
            'cognome' => 'Rossi',
            'data_nascita' => '2000-02-29',
            'email' => 'anna@example.test',
            'recapito' => '3331234567',
        ];
    }

    public function testAggiornaCorrettamenteIDatiAnagrafici(): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->expects(self::once())
            ->method('trovaAnagraficaIscrittoPerId')
            ->with(42)
            ->willReturn(['id' => 42]);

        $repository->expects(self::once())
            ->method('trovaPerEmail')
            ->with('anna@example.test')
            ->willReturn(null);

        $repository->expects(self::once())
            ->method('aggiornaAnagraficaIscritto')
            ->with(42, $this->datiValidi());

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(42, $this->datiValidi());

        self::assertSame('ok', $risultato['esito']);
    }

    public function testConsenteDiMantenereLaPropriaEmail(): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->method('trovaAnagraficaIscrittoPerId')
            ->willReturn(['id' => 42]);

        $repository->method('trovaPerEmail')
            ->willReturn([
                'id' => 42,
                'email' => 'anna@example.test',
            ]);

        $repository->expects(self::once())
            ->method('aggiornaAnagraficaIscritto')
            ->with(42, $this->datiValidi());

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(42, $this->datiValidi());

        self::assertSame('ok', $risultato['esito']);
    }

    public function testRifiutaEmailDiUnAltroUtente(): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->method('trovaAnagraficaIscrittoPerId')
            ->willReturn(['id' => 42]);

        $repository->method('trovaPerEmail')
            ->willReturn([
                'id' => 99,
                'email' => 'anna@example.test',
            ]);

        $repository->expects(self::never())
            ->method('aggiornaAnagraficaIscritto');

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(42, $this->datiValidi());

        self::assertSame('email_duplicata', $risultato['esito']);
    }

    public function testRifiutaIscrittoInesistente(): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->expects(self::once())
            ->method('trovaAnagraficaIscrittoPerId')
            ->with(999)
            ->willReturn(null);

        $repository->expects(self::never())
            ->method('trovaPerEmail');

        $repository->expects(self::never())
            ->method('aggiornaAnagraficaIscritto');

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(999, $this->datiValidi());

        self::assertSame('non_trovato', $risultato['esito']);
    }

    public function testRifiutaIdentificativoNonValido(): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->expects(self::never())
            ->method('trovaAnagraficaIscrittoPerId');

        $repository->expects(self::never())
            ->method('aggiornaAnagraficaIscritto');

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(0, $this->datiValidi());

        self::assertSame('non_trovato', $risultato['esito']);
    }

    #[DataProvider('datiNonValidi')]
    public function testRifiutaDatiNonValidi(array $modifiche): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->expects(self::never())
            ->method('trovaAnagraficaIscrittoPerId');

        $repository->expects(self::never())
            ->method('aggiornaAnagraficaIscritto');

        $dati = array_replace($this->datiValidi(), $modifiche);

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(42, $dati);

        self::assertSame('dati_non_validi', $risultato['esito']);
    }

    public static function datiNonValidi(): array
    {
        return [
            'nome vuoto' => [
                ['nome' => ''],
            ],
            'cognome vuoto' => [
                ['cognome' => ''],
            ],
            'data inesistente' => [
                ['data_nascita' => '2000-02-30'],
            ],
            'data futura' => [
                ['data_nascita' => '2099-01-01'],
            ],
            'email non valida' => [
                ['email' => 'email-non-valida'],
            ],
            'recapito vuoto' => [
                ['recapito' => ''],
            ],
            'recapito non numerico' => [
                ['recapito' => 'abc'],
            ],
            'recapito troppo corto' => [
                ['recapito' => '12345'],
            ],
            'nome non testuale' => [
                ['nome' => 123],
            ],
        ];
    }

    public function testRimuoveGliSpaziSuperflui(): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->method('trovaAnagraficaIscrittoPerId')
            ->willReturn(['id' => 42]);

        $repository->method('trovaPerEmail')
            ->willReturn(null);

        $repository->expects(self::once())
            ->method('aggiornaAnagraficaIscritto')
            ->with(42, $this->datiValidi());

        $dati = $this->datiValidi();

        $dati['nome'] = '  Anna  ';
        $dati['email'] = '  anna@example.test  ';

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(42, $dati);

        self::assertSame('ok', $risultato['esito']);
    }

    public function testGestisceEmailDuplicataDuranteIlSalvataggio(): void
    {
        $repository = $this->createMock(UtenteRepository::class);

        $repository->method('trovaAnagraficaIscrittoPerId')
            ->willReturn(['id' => 42]);

        $repository->method('trovaPerEmail')
            ->willReturn(null);

        $repository->expects(self::once())
            ->method('aggiornaAnagraficaIscritto')
            ->willThrowException(
                new mysqli_sql_exception('Email duplicata', 1062)
            );

        $service = new CorrezioneDatiIscrittoService($repository);

        $risultato = $service->correggi(42, $this->datiValidi());

        self::assertSame('email_duplicata', $risultato['esito']);
    }

    public function testNonNascondeAltriErroriDelDatabase(): void
    {
        $repository = $this->createStub(UtenteRepository::class);

        $repository->method('trovaAnagraficaIscrittoPerId')
            ->willReturn(['id' => 42]);

        $repository->method('trovaPerEmail')
            ->willReturn(null);

        $repository->method('aggiornaAnagraficaIscritto')
            ->willThrowException(
                new mysqli_sql_exception('Errore database', 1213)
            );

        $service = new CorrezioneDatiIscrittoService($repository);

        $this->expectException(mysqli_sql_exception::class);
        $this->expectExceptionCode(1213);

        $service->correggi(42, $this->datiValidi());
    }
}
