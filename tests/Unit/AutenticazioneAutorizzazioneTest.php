<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Service\AutenticazioneService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\GeneratoreTokenAttivazione;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;
use Ladythelemons\Fitslot\Service\SessioneService;
use PHPUnit\Framework\TestCase;

/** Test unitari per autenticazione, autorizzazione e attivazione account. */
final class AutenticazioneAutorizzazioneTest extends TestCase
{
    public function testAccettaCredenzialiValide(): void
    {
        $hash = password_hash('FitSlotTest123!', PASSWORD_DEFAULT);
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('trovaPerEmail')->willReturn(['id' => 5, 'password_hash' => $hash, 'stato' => 'ACTIVE']);

        self::assertSame(5, (new AutenticazioneService($repository))->verificaCredenziali('test@example.test', 'FitSlotTest123!'));
    }

    public function testRifiutaPasswordErrataOAccountInattivo(): void
    {
        $hash = password_hash('FitSlotTest123!', PASSWORD_DEFAULT);
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('trovaPerEmail')->willReturn(['id' => 5, 'password_hash' => $hash, 'stato' => 'PENDING']);

        self::assertNull((new AutenticazioneService($repository))->verificaCredenziali('test@example.test', 'FitSlotTest123!'));
    }

    public function testRifiutaEmailInesistente(): void
    {
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('trovaPerEmail')->willReturn(null);

        self::assertNull((new AutenticazioneService($repository))->verificaCredenziali('inesistente@example.test', 'FitSlotTest123!'));
    }

    public function testGestoreAccedeAllaPropriaAreaEAlleFunzioniReceptionAbilitate(): void
    {
        $servizio = $this->autorizzazioneConRuoli(['GESTORE']);

        self::assertTrue($servizio->haAccessoA(['GESTORE']));
        self::assertTrue($servizio->haAccessoA(['RECEPTION', 'GESTORE']));
        self::assertFalse($servizio->haRuolo('RECEPTION'));
        self::assertFalse($servizio->haAccessoA(['RECEPTION']));
        self::assertFalse($servizio->haAccessoA(['ISTRUTTORE']));
    }

    public function testUtenteMultiRuoloAccedeAlleAreeAssegnate(): void
    {
        $servizio = $this->autorizzazioneConRuoli(['ISCRITTO', 'ISTRUTTORE']);

        self::assertTrue($servizio->haAccessoA(['ISCRITTO']));
        self::assertTrue($servizio->haAccessoA(['ISTRUTTORE']));
        self::assertFalse($servizio->haAccessoA(['GESTORE']));
        self::assertFalse($servizio->haAccessoA(['RECEPTION', 'GESTORE']));
    }

    public function testUtenteSenzaRuoliNonAccede(): void
    {
        $servizio = $this->autorizzazioneConRuoli([]);

        self::assertFalse($servizio->haAccessoA(['ISCRITTO', 'RECEPTION', 'ISTRUTTORE', 'GESTORE']));
    }

    public function testUtenteSenzaRuoloIscrittoNonAccedeAlPalinsesto(): void
    {
        self::assertFalse($this->autorizzazioneConRuoli(['ISTRUTTORE'])->haAccessoA(['ISCRITTO']));
    }

    public function testRifiutaTokenScaduto(): void
    {
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('trovaPerToken')->willReturn([
            'id' => 10, 'activation_expires_at' => '2030-01-01 09:00:00', 'activated_at' => null, 'stato' => 'PENDING',
        ]);

        $servizio = new ServizioAttivazioneAccount($repository, new GeneratoreTokenAttivazione());
        self::assertNull($servizio->verificaToken('token-di-prova', new DateTimeImmutable('2030-01-01 10:00:00')));
    }

    public function testAttivaAccountConPasswordValida(): void
    {
        $repository = $this->createMock(AccountRepository::class);
        $repository->method('trovaPerToken')->willReturn([
            'id' => 10, 'activation_expires_at' => '2030-01-02 10:00:00', 'activated_at' => null, 'stato' => 'PENDING',
        ]);
        $repository->expects(self::once())->method('attiva')->with(10, self::callback(static fn(mixed $hash): bool => is_string($hash)));

        $servizio = new ServizioAttivazioneAccount($repository, new GeneratoreTokenAttivazione());
        $risultato = $servizio->attiva('token-di-prova', 'PasswordProva123!', new DateTimeImmutable('2030-01-01 10:00:00'));
        self::assertSame('attivato', $risultato['esito']);
    }

    public function testRifiutaPasswordTroppoCorta(): void
    {
        $repository = $this->createMock(AccountRepository::class);
        $repository->expects(self::never())->method('trovaPerToken');

        $risultato = (new ServizioAttivazioneAccount($repository, new GeneratoreTokenAttivazione()))->attiva('token-di-prova', 'corta');
        self::assertSame('dati_non_validi', $risultato['esito']);
    }

    private function autorizzazioneConRuoli(array $ruoli): AutorizzazioneService
    {
        $repository = $this->createStub(AccountRepository::class);
        $repository->method('trovaRuoli')->willReturn($ruoli);
        $sessione = $this->createStub(SessioneService::class);
        $sessione->method('getIdUtente')->willReturn(7);

        return new AutorizzazioneService($repository, $sessione);
    }
}
