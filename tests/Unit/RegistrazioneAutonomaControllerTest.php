<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Ladythelemons\Fitslot\Controller\RegistrazioneAutonomaController;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;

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

        $servizioAttivazione = $this->createMock(ServizioAttivazioneAccount::class);
        $servizioAttivazione->expects($this->once())
            ->method('richiediPerEmail')
            ->with($dati['email'])
            ->willReturn([
                'esito' => 'inviata',
                'messaggio' => 'Email di attivazione inviata.',
            ]);

        $controller = new RegistrazioneAutonomaController(
            $servizio,
            $servizioAttivazione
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

        $this->assertSame(
            'inviata',
            $risultato['attivazione']['esito']
        );
    }

    public function testNonRichiedeAttivazioneSeLaRegistrazioneNonRiesce(): void
    {
        $servizio = $this->createStub(RegistrazioneIscrittoService::class);
        $servizio->method('registra')->willReturn([
            'esito' => 'possibile_duplicato',
            'messaggio' => 'Possibile duplicato.',
            'codice_iscritto' => null,
        ]);

        $servizioAttivazione = $this->createMock(ServizioAttivazioneAccount::class);
        $servizioAttivazione->expects($this->never())->method('richiediPerEmail');

        $controller = new RegistrazioneAutonomaController($servizio, $servizioAttivazione);
        $sessione = ['token_registrazione_autonoma' => 'token-test'];
        $richiesta = [
            'nome' => 'Mario',
            'cognome' => 'Rossi',
            'data_nascita' => '2000-05-10',
            'recapito' => '3331234567',
            'email' => 'mario@example.com',
            'token' => 'token-test',
        ];

        $risultato = $controller->gestisciRichiesta('POST', $richiesta, $sessione);

        $this->assertSame('possibile_duplicato', $risultato['esito']);
        $this->assertStringNotContainsString('Confermare', $risultato['messaggio']);
        $this->assertNull($risultato['attivazione']);
    }
}