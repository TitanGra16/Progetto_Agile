<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\RicevutaController;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;
use PHPUnit\Framework\TestCase;

final class RicevutaControllerTest extends TestCase
{
    public function testReindirizzaUtenteNonAutenticato(): void
    {
        $sessione = $this->createStub(SessioneService::class);
        $sessione->method('getIdUtente')->willReturn(null);
        $repository = $this->createMock(RicevutaRepository::class);
        $repository->expects(self::never())->method('trovaPerId');

        $pagina = (new RicevutaController($repository, sessione: $sessione))
            ->gestisciRichiesta('GET', ['id' => '1']);

        self::assertSame(302, $pagina['codice_http']);
        self::assertSame('login.php', $pagina['redirect']);
    }

    public function testRifiutaRuoliNonAutorizzati(): void
    {
        $repository = $this->createMock(RicevutaRepository::class);
        $repository->expects(self::never())->method('trovaPerId');
        $autorizzazione = $this->autorizzazione(false, false);

        $pagina = (new RicevutaController($repository, $autorizzazione, $this->sessione(8)))
            ->gestisciRichiesta('GET', ['id' => '1']);

        self::assertSame(403, $pagina['codice_http']);
        self::assertSame('Accesso non autorizzato.', $pagina['messaggio']);
    }

    public function testRifiutaMetodoNonGetEIdentificativoNonValido(): void
    {
        $repository = $this->createMock(RicevutaRepository::class);
        $repository->expects(self::never())->method('trovaPerId');
        $controller = new RicevutaController(
            $repository,
            $this->autorizzazione(true),
            $this->sessione(8)
        );

        self::assertSame(405, $controller->gestisciRichiesta('POST', ['id' => '1'])['codice_http']);
        self::assertSame(400, $controller->gestisciRichiesta('GET', ['id' => '0'])['codice_http']);
        self::assertSame(400, $controller->gestisciRichiesta('GET', ['id' => ['1']])['codice_http']);
    }

    public function testRifiutaRicevutaDiUnAltroIscritto(): void
    {
        $repository = $this->createMock(RicevutaRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(12)
            ->willReturn(['id' => 12, 'utente_id' => 99]);

        $pagina = (new RicevutaController($repository, $this->autorizzazione(true), $this->sessione(8)))
            ->gestisciRichiesta('GET', ['id' => '12']);

        self::assertSame(403, $pagina['codice_http']);
        self::assertNull($pagina['ricevuta']);
    }

    public function testIscrittoVisualizzaLaPropriaRicevuta(): void
    {
        $ricevuta = ['id' => 12, 'utente_id' => 8, 'importo' => '68.00'];
        $repository = $this->createMock(RicevutaRepository::class);
        $repository->expects(self::once())->method('trovaPerId')->with(12)->willReturn($ricevuta);

        $pagina = (new RicevutaController($repository, $this->autorizzazione(true), $this->sessione(8)))
            ->gestisciRichiesta('GET', ['id' => '12']);

        self::assertSame('ok', $pagina['esito']);
        self::assertSame($ricevuta, $pagina['ricevuta']);
        self::assertSame(200, $pagina['codice_http']);
    }

    public function testReceptionEGestorePossonoVisualizzareRicevute(): void
    {
        foreach (['RECEPTION', 'GESTORE'] as $ruolo) {
            $ricevuta = ['id' => 12, 'utente_id' => 99];
            $repository = $this->createMock(RicevutaRepository::class);
            $repository->expects(self::once())->method('trovaPerId')->with(12)->willReturn($ricevuta);

            $pagina = (new RicevutaController(
                $repository,
                $this->autorizzazione(false, true),
                $this->sessione(8)
            ))->gestisciRichiesta('GET', ['id' => '12']);

            self::assertSame('ok', $pagina['esito'], $ruolo);
            self::assertSame($ricevuta, $pagina['ricevuta'], $ruolo);
        }
    }

    public function testGestisceRicevutaInesistenteEdErroreDatabaseSenzaDettagli(): void
    {
        $repository = $this->createMock(RicevutaRepository::class);
        $chiamate = 0;
        $repository->expects(self::exactly(2))->method('trovaPerId')->willReturnCallback(
            static function () use (&$chiamate): ?array {
                if ($chiamate++ === 0) {
                    return null;
                }
                throw new RuntimeException('SQL segreto');
            }
        );
        $controller = new RicevutaController($repository, $this->autorizzazione(true), $this->sessione(8));

        $inesistente = $controller->gestisciRichiesta('GET', ['id' => '12']);
        self::assertSame(404, $inesistente['codice_http']);

        $guasto = $controller->gestisciRichiesta('GET', ['id' => '12']);
        self::assertSame(503, $guasto['codice_http']);
        self::assertStringNotContainsString('SQL', $guasto['messaggio']);
    }

    private function autorizzazione(bool $iscritto, bool $personale = false): AutorizzazioneService
    {
        $autorizzazione = $this->createStub(AutorizzazioneService::class);
        $autorizzazione->method('haAccessoA')->willReturnCallback(
            static fn(array $ruoli): bool => $ruoli === ['ISCRITTO'] ? $iscritto : $personale
        );

        return $autorizzazione;
    }

    private function sessione(?int $utenteId): SessioneService
    {
        $sessione = $this->createStub(SessioneService::class);
        $sessione->method('getIdUtente')->willReturn($utenteId);

        return $sessione;
    }
}
