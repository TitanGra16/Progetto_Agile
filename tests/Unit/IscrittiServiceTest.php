<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\DataModel\Utente;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\CorrezioneDatiIscrittoService;
use Ladythelemons\Fitslot\Service\ModificaRecapitoService;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\RicercaIscrittoService;
use Ladythelemons\Fitslot\Service\ValidatoreIscritto;
use PHPUnit\Framework\TestCase;

/**
 * Test unitari per registrazione, ricerca e modifica dei dati degli iscritti.
 */
final class IscrittiServiceTest extends TestCase
{
    /**
     * Restituisce un set di dati anagrafici validi per i test sugli iscritti.
     *
     * @return array
     */
    private function datiValidi(): array
    {
        return [
            'nome' => 'Anna',
            'cognome' => 'Rossi',
            'data_nascita' => '2000-02-29',
            'email' => 'anna@example.test',
            'recapito' => '3331234567',
        ];
    }

    /**
     * Verifica la validazione dei dati e la registrazione con controllo di email e duplicati.
     */
    public function testValidatoreERegistrazioneIscritto(): void
    {
        $validatore = new ValidatoreIscritto();
        self::assertTrue($validatore->validaIscritto($this->datiValidi()));
        self::assertFalse($validatore->validaIscritto(array_replace($this->datiValidi(), ['data_nascita' => '2000-02-30'])));

        $repo = $this->createMock(UtenteRepository::class);
        $repo->method('esisteEmail')->willReturnOnConsecutiveCalls(false, true, false);
        $repo->method('esistePotenzialeDuplicato')->willReturnOnConsecutiveCalls(false, true);
        $repo->expects(self::once())->method('salva')->willReturn(73);
        $servizio = new RegistrazioneIscrittoService($repo);

        $ok = $servizio->registra($this->datiValidi());
        self::assertSame('registrato', $ok['esito']);
        self::assertSame(73, $ok['codice_iscritto']);
        self::assertSame('email_duplicata', $servizio->registra($this->datiValidi())['esito']);
        self::assertSame('possibile_duplicato', $servizio->registra($this->datiValidi())['esito']);
        self::assertSame('dati_non_validi', $servizio->registra(array_diff_key($this->datiValidi(), ['email' => true]))['esito']);
    }

    /**
     * Verifica la ricerca degli iscritti con filtro e il messaggio in caso di assenza di risultati.
     */
    public function testRicercaIscrittoDelegaFiltroEGestisceAssenza(): void
    {
        $anna = new Utente(1, 'Anna', 'Rossi', '2000-01-01', '0000000000');
        $repo = $this->createStub(UtenteRepository::class);
        $repo->method('cerca')->willReturnCallback(
            static fn(string $termine, bool $soloIscritti): array => $termine === 'Rossi' ? [$anna] : []
        );
        $servizio = new RicercaIscrittoService($repo);

        self::assertSame([$anna], $servizio->cerca('Rossi', true)['risultati']);
        self::assertSame('Iscritto non trovato', $servizio->cerca('Inesistente')['messaggio']);
    }

    /**
     * Verifica la validazione e l'aggiornamento del recapito telefonico di un utente.
     */
    public function testModificaRecapitoValidaEAggiorna(): void
    {
        $repo = $this->createMock(UtenteRepository::class);
        $repo->expects(self::once())->method('trovaPerId')->with(12)->willReturn(['recapito' => '3331234567']);
        $repo->expects(self::once())->method('aggiornaRecapito')->with(12, '+39 345 1234567');
        $servizio = new ModificaRecapitoService($repo);

        self::assertSame('successo', $servizio->aggiorna(12, '  +39 345 1234567  ')['esito']);
        self::assertSame('errore', $servizio->aggiorna(12, 'non-valido')['esito']);
        self::assertSame('errore', $servizio->aggiorna(0, '3331234567')['esito']);
    }

    /**
     * Verifica la correzione dell'anagrafica iscritto e il rifiuto di email duplicate o utenti inesistenti.
     */
    public function testCorrezioneDatiIscrittoAggiornaRifiutaDuplicatiEInesistenti(): void
    {
        $repo = $this->createMock(UtenteRepository::class);
        $repo->method('trovaAnagraficaIscrittoPerId')->willReturnMap([
            [42, ['id' => 42]],
            [999, null],
        ]);
        $repo->method('trovaPerEmail')->willReturnOnConsecutiveCalls(
            ['id' => 42, 'email' => 'anna@example.test'],
            ['id' => 99, 'email' => 'anna@example.test']
        );
        $repo->expects(self::once())->method('aggiornaAnagraficaIscritto')->with(42, $this->datiValidi());

        $servizio = new CorrezioneDatiIscrittoService($repo);

        self::assertSame('ok', $servizio->correggi(42, $this->datiValidi())['esito']);
        self::assertSame('email_duplicata', $servizio->correggi(42, $this->datiValidi())['esito']);
        self::assertSame('non_trovato', $servizio->correggi(999, $this->datiValidi())['esito']);
        self::assertSame('dati_non_validi', $servizio->correggi(42, array_replace($this->datiValidi(), ['email' => 'errata']))['esito']);
    }
}
