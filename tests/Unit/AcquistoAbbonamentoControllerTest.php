<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\AcquistoAbbonamentoController;
use Ladythelemons\Fitslot\Service\AcquistoAbbonamentoService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;
use PHPUnit\Framework\TestCase;

final class AcquistoAbbonamentoControllerTest extends TestCase
{
    public function testBloccaUtentiNonAutorizzatiEChiaviNonValide(): void
    {
        foreach ([
            [null, false, [], 302],
            [1, false, [], 403],
            [1, true, [], 400],
            [1, true, ['chiave_acquisto' => []], 400],
            [1, true, ['chiave_acquisto' => 'inventata'], 400],
        ] as [$id, $accesso, $input, $codice]) {
            $servizio = $this->createMock(AcquistoAbbonamentoService::class);
            $servizio->expects(self::never())->method('acquista');
            $controller = $this->controller($servizio, $id, $accesso);
            $sessione = [];
            $pagina = $controller->gestisciRichiesta('POST', $input, $sessione);
            self::assertSame($codice, $pagina['codice_http']);
            if ($id === null) {
                self::assertSame('login.php', $pagina['redirect']);
            }
        }
    }

    public function testGetNonAcquistaEPostRiuscitoPreparaRedirectEConferma(): void
    {
        $servizio = $this->createMock(AcquistoAbbonamentoService::class);
        $controller = $this->controller($servizio);
        $sessione = [];
        $modulo = $controller->gestisciRichiesta('GET', [], $sessione);
        self::assertSame('iniziale', $modulo['esito']);
        self::assertSame(64, strlen($modulo['chiave_acquisto']));
        $servizio->expects(self::once())->method('acquista')->with([
            'utente_id' => '5', 'tipo_abbonamento_id' => '2', 'metodo_pagamento' => 'CARTA',
            'chiave_acquisto' => $modulo['chiave_acquisto'],
        ])->willReturn(['esito' => 'ok', 'messaggio' => 'Acquisto completato.', 'errori' => [], 'id' => 7, 'pagamento_id' => 9]);

        $input = [
            'utente_id' => '5', 'tipo_abbonamento_id' => '2', 'metodo_pagamento' => 'CARTA',
            'chiave_acquisto' => $modulo['chiave_acquisto'], 'prezzo' => '0.01',
        ];
        $pagina = $controller->gestisciRichiesta('POST', $input, $sessione);
        self::assertSame(303, $pagina['codice_http']);
        self::assertSame('acquisto-abbonamento.php', $pagina['redirect']);
        self::assertSame(400, $controller->gestisciRichiesta('POST', $input, $sessione)['codice_http']);
        $conferma = $controller->gestisciRichiesta('GET', [], $sessione);
        self::assertSame(9, $conferma['pagamento_id']);
        self::assertNotSame($modulo['chiave_acquisto'], $conferma['chiave_acquisto']);
        self::assertSame('iniziale', $controller->gestisciRichiesta('GET', [], $sessione)['esito']);
    }

    private function controller(AcquistoAbbonamentoService $servizio, ?int $id = 1, bool $accesso = true): AcquistoAbbonamentoController
    {
        $sessione = $this->createStub(SessioneService::class);
        $sessione->method('getIdUtente')->willReturn($id);
        $autorizzazione = $this->createStub(AutorizzazioneService::class);
        $autorizzazione->method('haAccessoA')->willReturn($accesso);

        return new AcquistoAbbonamentoController($servizio, $autorizzazione, $sessione);
    }
}
