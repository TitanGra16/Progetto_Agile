<?php
declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\DataModel\Utente;
use Ladythelemons\Fitslot\Service\RicercaIscrittoService;
use PHPUnit\Framework\TestCase;

final class RicercaIscrittoServiceTest extends TestCase
{
    public function testTrovaRisultatiPerCognome(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects($this->once())->method('cerca')->with('Rossi')->willReturn([]);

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

    public function testFiltroPerAcquistoMantieneSoloIlRuoloIscritto(): void
    {
        $anna = new Utente(1, 'Anna', 'Rossi', '2000-01-01', '0000000000');
        $marco = new Utente(2, 'Marco', 'Bianchi', '2000-01-01', '0000000000');
        $repository = $this->createStub(UtenteRepository::class);
        $repository->method('cerca')->willReturn([$anna, $marco]);
        $account = $this->createStub(AccountRepository::class);
        $account->method('trovaRuoli')->willReturnMap([[1, ['ISCRITTO']], [2, ['RECEPTION']]]);
        $servizio = new RicercaIscrittoService($repository, $account);

        self::assertSame([$anna], $servizio->cerca('a', true)['risultati']);
        self::assertSame([$anna, $marco], $servizio->cerca('a')['risultati']);
    }
}
