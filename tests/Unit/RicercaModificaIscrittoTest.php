<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\DataModel\Utente;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\ModificaRecapitoService;
use Ladythelemons\Fitslot\Service\RicercaIscrittoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Test unitari per ricerca iscritti e modifica del recapito telefonico. */
final class RicercaModificaIscrittoTest extends TestCase
{
    public function testTrovaRisultatiPerCognome(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::once())->method('cerca')->with('Rossi', false)->willReturn([]);

        $risultato = (new RicercaIscrittoService($repository))->cerca('Rossi');
        self::assertSame([], $risultato['risultati']);
    }

    public function testSegnalaIscrittoNonTrovato(): void
    {
        $repository = $this->createStub(UtenteRepository::class);
        $repository->method('cerca')->willReturn([]);

        $risultato = (new RicercaIscrittoService($repository))->cerca('NomeInesistente');
        self::assertSame('Iscritto non trovato', $risultato['messaggio']);
    }

    public function testDelegaFiltroRuoloEMantieneRicercaCompleta(): void
    {
        $anna = new Utente(1, 'Anna', 'Rossi', '2000-01-01', '0000000000');
        $marco = new Utente(2, 'Marco', 'Bianchi', '2000-01-01', '0000000000');
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::exactly(2))->method('cerca')->willReturnCallback(
            static fn(string $termine, bool $soloIscritti): array => $soloIscritti ? [$anna] : [$anna, $marco]
        );
        $servizio = new RicercaIscrittoService($repository);

        self::assertSame([$anna], $servizio->cerca('a', true)['risultati']);
        self::assertSame([$anna, $marco], $servizio->cerca('a')['risultati']);
    }

    #[DataProvider('recapitiValidi')]
    public function testAggiornaIlRecapitoDellUtenteIndicato(string $recapito, string $salvato): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(12)->willReturn(['recapito' => '3331234567']);
        $repository->expects(self::once())->method('aggiornaRecapito')->with(12, $salvato);

        $risultato = (new ModificaRecapitoService($repository))->aggiorna(12, $recapito);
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

        self::assertSame('errore', (new ModificaRecapitoService($repository))->aggiorna(0, '3331234567')['esito']);
    }

    public function testNonAggiornaUnUtenteInesistente(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(12)->willReturn(null);
        $repository->expects(self::never())->method('aggiornaRecapito');

        self::assertSame('errore', (new ModificaRecapitoService($repository))->aggiorna(12, '3331234567')['esito']);
    }
}
