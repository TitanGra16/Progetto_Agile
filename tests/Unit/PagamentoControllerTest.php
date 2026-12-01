<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\PagamentoController;
use Ladythelemons\Fitslot\Service\PagamentoService;
use PHPUnit\Framework\TestCase;

final class PagamentoControllerTest extends TestCase
{
    public function testGetNonRegistraPagamenti(): void
    {
        $servizio = $this->createMock(PagamentoService::class);
        $servizio->expects(self::never())->method('registra');

        $pagina = (new PagamentoController($servizio))->gestisciRichiesta('GET', [
            'abbonamento_id' => '42', 'metodo_pagamento' => 'CARTA',
        ]);

        self::assertSame('iniziale', $pagina['esito']);
        self::assertNull($pagina['id']);
    }

    public function testPostTrasmetteSoloIDatiNecessariAlServizio(): void
    {
        $servizio = $this->createMock(PagamentoService::class);
        $servizio->expects(self::once())->method('registra')->with([
            'abbonamento_id' => '42', 'metodo_pagamento' => 'CARTA',
        ])->willReturn(['esito' => 'ok', 'messaggio' => 'Pagamento registrato.', 'errori' => [], 'id' => 7]);

        $pagina = (new PagamentoController($servizio))->gestisciRichiesta('POST', [
            'abbonamento_id' => '42', 'metodo_pagamento' => 'CARTA',
            'importo' => '0.01', 'data_pagamento' => '2000-01-01',
        ]);

        self::assertSame('ok', $pagina['esito']);
        self::assertSame(7, $pagina['id']);
    }

    public function testErroreImprevistoNonEsponeDettagliDelDatabase(): void
    {
        $servizio = $this->createMock(PagamentoService::class);
        $servizio->expects(self::once())->method('registra')->willThrowException(new RuntimeException('SQL riservato'));

        $pagina = (new PagamentoController($servizio))->gestisciRichiesta('POST', []);

        self::assertSame('errore', $pagina['esito']);
        self::assertNull($pagina['id']);
        self::assertStringNotContainsString('SQL', $pagina['messaggio']);
    }
}
