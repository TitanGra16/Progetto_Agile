<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Ladythelemons\Fitslot\Controller\RegistrazioneAutonomaController;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;

class RegistrazioneAutonomaControllerTest extends TestCase
{
    public function testRegistrazioneConDatiValidi(): void
    {
        $dati = [
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'data_nascita' => '2000-05-10',
            'recapito' => '3331234567',
            'email' => 'mario@example.com'
        ];

        $servizio = $this->createMock(
            RegistrazioneIscrittoService::class
        );

        $servizio->expects($this->once())
            ->method('registra')
            ->with($dati, false)
            ->willReturn([
                'esito' => 'registrato',
                'messaggio' => 'Iscritto registrato correttamente.',
                'codice_iscritto' => 42
            ]);

        $controller = new RegistrazioneAutonomaController(
            $servizio
        );

        $sessione = [
            'token_registrazione_autonoma' => 'token-test'
        ];

        $richiesta = $dati;
        $richiesta['token'] = 'token-test';

        $risultato = $controller->gestisciRichiesta(
            'POST',
            $richiesta,
            $sessione
        );

        $this->assertSame(
            'registrato',
            $risultato['esito']
        );

        $this->assertSame(
            42,
            $risultato['codice_iscritto']
        );
    }
}