<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Controller\RegistrazioneAutonomaController;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;
use Ladythelemons\Fitslot\Service\ValidatoreIscritto;
use PHPUnit\Framework\TestCase;

/** Test unitari per validazione, registrazione iscritto e controller di registrazione autonoma. */
final class RegistrazioneIscrittoTest extends TestCase
{
    private function dati(): array
    {
        return [
            'nome' => 'Anna',
            'cognome' => 'Rossi',
            'data_nascita' => '2000-02-29',
            'email' => 'anna@example.test',
            'recapito' => '3331234567',
        ];
    }

    public function testAccettaDatiValidiERifiutaDataScorretta(): void
    {
        $validatore = new ValidatoreIscritto();
        $dati = $this->dati();

        self::assertTrue($validatore->validaIscritto($dati));
        $dati['data_nascita'] = '2000-02-30';
        self::assertFalse($validatore->validaIscritto($dati));
    }

    public function testRegistraIscrittoValido(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->method('esisteEmail')->willReturn(false);
        $repository->method('esistePotenzialeDuplicato')->willReturn(false);
        $repository->expects(self::once())->method('salva')->willReturn(73);

        $risultato = (new RegistrazioneIscrittoService($repository))->registra($this->dati());
        self::assertSame('registrato', $risultato['esito']);
        self::assertSame(73, $risultato['codice_iscritto']);
    }

    public function testRifiutaCampiObbligatoriMancanti(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->expects(self::never())->method('esisteEmail');
        $repository->expects(self::never())->method('esistePotenzialeDuplicato');
        $repository->expects(self::never())->method('salva');
        $dati = $this->dati();
        unset($dati['email']);

        $risultato = (new RegistrazioneIscrittoService($repository))->registra($dati);
        self::assertSame('dati_non_validi', $risultato['esito']);
        self::assertNull($risultato['codice_iscritto']);
    }

    public function testRifiutaDuplicatoNonConfermato(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->method('esisteEmail')->willReturn(false);
        $repository->method('esistePotenzialeDuplicato')->willReturn(true);
        $repository->expects(self::never())->method('salva');

        $risultato = (new RegistrazioneIscrittoService($repository))->registra($this->dati());
        self::assertSame('possibile_duplicato', $risultato['esito']);
    }

    public function testRifiutaEmailGiaUtilizzata(): void
    {
        $repository = $this->createMock(UtenteRepository::class);
        $repository->method('esisteEmail')->willReturn(true);
        $repository->expects(self::never())->method('salva');

        $risultato = (new RegistrazioneIscrittoService($repository))->registra($this->dati());
        self::assertSame('email_duplicata', $risultato['esito']);
    }

    public function testRegistrazioneAutonomaConDatiValidi(): void
    {
        $dati = [
            'nome' => 'Mario', 'cognome' => 'Rossi', 'data_nascita' => '2000-05-10',
            'recapito' => '3331234567', 'email' => 'mario@example.com',
        ];
        $servizio = $this->createMock(RegistrazioneIscrittoService::class);
        $servizio->expects(self::once())->method('registra')->with($dati, false)->willReturn([
            'esito' => 'registrato', 'messaggio' => 'Iscritto registrato correttamente.', 'codice_iscritto' => 42,
        ]);
        $attivazione = $this->createMock(ServizioAttivazioneAccount::class);
        $attivazione->expects(self::once())->method('richiediPerEmail')->with($dati['email'])->willReturn([
            'esito' => 'inviata', 'messaggio' => 'Email di attivazione inviata.',
        ]);

        $controller = new RegistrazioneAutonomaController($servizio, $attivazione);
        $sessione = ['token_registrazione_autonoma' => 'token-test'];
        $risultato = $controller->gestisciRichiesta('POST', $dati + ['token' => 'token-test'], $sessione);

        self::assertSame('registrato', $risultato['esito']);
        self::assertSame(42, $risultato['codice_iscritto']);
        self::assertSame('inviata', $risultato['attivazione']['esito']);
    }

    public function testNonRichiedeAttivazioneSeLaRegistrazioneNonRiesce(): void
    {
        $servizio = $this->createStub(RegistrazioneIscrittoService::class);
        $servizio->method('registra')->willReturn([
            'esito' => 'possibile_duplicato', 'messaggio' => 'Possibile duplicato.', 'codice_iscritto' => null,
        ]);
        $attivazione = $this->createMock(ServizioAttivazioneAccount::class);
        $attivazione->expects(self::never())->method('richiediPerEmail');

        $controller = new RegistrazioneAutonomaController($servizio, $attivazione);
        $sessione = ['token_registrazione_autonoma' => 'token-test'];
        $richiesta = [
            'nome' => 'Mario', 'cognome' => 'Rossi', 'data_nascita' => '2000-05-10',
            'recapito' => '3331234567', 'email' => 'mario@example.com', 'token' => 'token-test',
        ];
        $risultato = $controller->gestisciRichiesta('POST', $richiesta, $sessione);

        self::assertSame('possibile_duplicato', $risultato['esito']);
        self::assertStringNotContainsString('Confermare', $risultato['messaggio']);
        self::assertNull($risultato['attivazione']);
    }
}
