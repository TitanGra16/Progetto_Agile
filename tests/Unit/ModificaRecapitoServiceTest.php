<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\ModificaRecapitoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ModificaRecapitoServiceTest extends TestCase
{
    #[DataProvider('recapitiValidi')]
    public function testAggiornaIlRecapitoDellUtenteIndicato(string $recapito, string $salvato): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::once())
            ->method('trovaPerId')
            ->with(12)
            ->willReturn(['recapito' => '3331234567']);
        $repository->expects(self::once())
            ->method('aggiornaRecapito')
            ->with(12, $salvato);

        $risultato = (new ModificaRecapitoService($repository))->aggiorna(
            12,
            $recapito
        );

        self::assertSame('successo', $risultato['esito']);
    }

    public static function recapitiValidi(): array
    {
        return [
            'senza prefisso' => ['3451234567', '3451234567'],
            'con prefisso e spazi esterni' => ['  +39 345 1234567  ', '+39 345 1234567'],
            'con separatori' => ['(345) 123-4567', '(345) 123-4567'],
        ];
    }

    #[DataProvider('recapitiNonValidi')]
    public function testNonSalvaUnRecapitoNonValido(string $recapito): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::never())->method('trovaPerId');
        $repository->expects(self::never())->method('aggiornaRecapito');

        $risultato = (new ModificaRecapitoService($repository))->aggiorna(12, $recapito);

        self::assertSame('errore', $risultato['esito']);
    }

    public static function recapitiNonValidi(): array
    {
        return [
            'vuoto' => [''],
            'soltanto spazi' => ['   '],
            'contiene lettere' => ['telefono 3331234567'],
            'troppo lungo' => [str_repeat('3', 191)],
            'quattro cifre' => ['1234'],
            'nove cifre' => ['345123456'],
            'undici cifre' => ['34512345678'],
            'prefisso con numero corto' => ['+39 1234'],
            'prefisso diverso' => ['+44 3451234567'],
        ];
    }

    public function testNonSalvaConUnIdentificativoNonValido(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::never())->method('trovaPerId');
        $repository->expects(self::never())->method('aggiornaRecapito');

        $risultato = (new ModificaRecapitoService($repository))->aggiorna(0, '3331234567');

        self::assertSame('errore', $risultato['esito']);
    }

    public function testNonAggiornaUnUtenteInesistente(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(12)->willReturn(null);
        $repository->expects(self::never())->method('aggiornaRecapito');

        $risultato = (new ModificaRecapitoService($repository))->aggiorna(12, '3331234567');

        self::assertSame('errore', $risultato['esito']);
    }
}
