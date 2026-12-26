<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Service\AutenticazioneService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\GeneratoreTokenAttivazione;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;
use Ladythelemons\Fitslot\Service\SessioneService;
use PHPUnit\Framework\TestCase;

/**
 * Test unitari per autenticazione, autorizzazione e attivazione account.
 */
final class AccessoServiceTest extends TestCase
{
    /**
     * Verifica che l'autenticazione accetti gli account attivi e rifiuti quelli inattivi o inesistenti.
     */
    public function testAutenticazioneAccettaAttivoERifiutaInattivoOInesistente(): void
    {
        $hash = password_hash('FitSlotTest123!', PASSWORD_DEFAULT);
        $repo = $this->createStub(AccountRepository::class);
        $repo->method('trovaPerEmail')->willReturnMap([
            ['attivo@example.test', ['id' => 5, 'password_hash' => $hash, 'stato' => 'ACTIVE']],
            ['pending@example.test', ['id' => 6, 'password_hash' => $hash, 'stato' => 'PENDING']],
            ['mancante@example.test', null],
        ]);
        $servizio = new AutenticazioneService($repo);

        self::assertSame(5, $servizio->verificaCredenziali('attivo@example.test', 'FitSlotTest123!'));
        self::assertNull($servizio->verificaCredenziali('attivo@example.test', 'Sbagliata!'));
        self::assertNull($servizio->verificaCredenziali('pending@example.test', 'FitSlotTest123!'));
        self::assertNull($servizio->verificaCredenziali('mancante@example.test', 'FitSlotTest123!'));
    }

    /**
     * Verifica il controllo di accesso in base ai ruoli assegnati all'utente.
     */
    public function testAutorizzazioneVerificaRuoliAssegnati(): void
    {
        $crea = function (array $ruoli): AutorizzazioneService {
            $repo = $this->createStub(AccountRepository::class);
            $repo->method('trovaRuoli')->willReturn($ruoli);
            $sessione = $this->createStub(SessioneService::class);
            $sessione->method('getIdUtente')->willReturn(7);
            return new AutorizzazioneService($repo, $sessione);
        };

        $gestore = $crea(['GESTORE']);
        self::assertTrue($gestore->haAccessoA(['RECEPTION', 'GESTORE']));
        self::assertFalse($gestore->haAccessoA(['RECEPTION']));

        $multi = $crea(['ISCRITTO', 'ISTRUTTORE']);
        self::assertTrue($multi->haAccessoA(['ISCRITTO']));
        self::assertTrue($multi->haAccessoA(['ISTRUTTORE']));
        self::assertFalse($multi->haAccessoA(['GESTORE']));
        self::assertFalse($crea([])->haAccessoA(['ISCRITTO', 'GESTORE']));
    }

    /**
     * Verifica la validazione del token e della password durante l'attivazione dell'account.
     */
    public function testAttivazioneAccountValidaTokenEPassword(): void
    {
        $repo = $this->createMock(AccountRepository::class);
        $repo->method('trovaPerToken')->willReturn([
            'id' => 10,
            'activation_expires_at' => '2030-01-02 10:00:00',
            'activated_at' => null,
            'stato' => 'PENDING',
        ]);
        $repo->expects(self::once())->method('attiva')->with(10, self::isString());

        $servizio = new ServizioAttivazioneAccount($repo, new GeneratoreTokenAttivazione());

        self::assertSame('dati_non_validi', $servizio->attiva('token', 'corta')['esito']);
        self::assertNull($servizio->verificaToken('token', new DateTimeImmutable('2030-01-03 10:00:00')));
        self::assertSame(
            'attivato',
            $servizio->attiva('token', 'PasswordProva123!', new DateTimeImmutable('2030-01-01 10:00:00'))['esito']
        );
    }
}
