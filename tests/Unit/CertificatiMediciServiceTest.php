<?php

declare(strict_types=1);

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\ArchivioPdfCertificati;
use Ladythelemons\Fitslot\Service\CaricamentoCertificatoService;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use PHPUnit\Framework\TestCase;

/**
 * Test unitari per la gestione e verifica dei certificati medici.
 */
final class CertificatiMediciServiceTest extends TestCase
{
    /**
     * Verifica la validazione della data di scadenza e il calcolo dello stato del certificato.
     */
    public function testValidaScadenzaEStatoCertificato(): void
    {
        $oggi = new DateTimeImmutable('2026-11-16');
        self::assertNull(CertificatoMedicoService::validaScadenza('2026-11-16', $oggi));
        self::assertSame('Il certificato è già scaduto.', CertificatoMedicoService::validaScadenza('2026-11-15', $oggi));
        self::assertSame('Inserisci una data di scadenza valida.', CertificatoMedicoService::validaScadenza('2026-02-30', $oggi));
        self::assertSame('ASSENTE', CertificatoMedicoService::stato(null, $oggi));
    }

    /**
     * Verifica che la registrazione richieda conferma e venga bloccata se un certificato è già in attesa.
     */
    public function testRegistrazioneRichiedeConfermaEBloccaSeGiaInAttesa(): void
    {
        $repo = $this->createStub(CertificatoMedicoRepository::class);
        $repo->method('trovaUtente')->willReturn(['id' => 7]);
        $repo->method('trovaInAttesaPerUtente')->willReturn(['id' => 10, 'nome_file' => 'attesa.pdf']);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $archivio->expects(self::never())->method('salva');

        $servizio = new CertificatoMedicoService($repo, $archivio);

        self::assertSame('Conferma di aver verificato il certificato cartaceo.', $servizio->registra(7, date('Y-m-d'), [], false));
        self::assertStringContainsString('in attesa di verifica', (string) $servizio->registra(7, date('Y-m-d'), [], true));
    }

    /**
     * Verifica il salvataggio del PDF caricato e il rifiuto di richieste duplicate in attesa.
     */
    public function testCaricamentoCertificatoSalvaPdfERifiutaDuplicati(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $repo->method('trovaUtente')->willReturn(['id' => 7]);
        $repo->method('trovaInAttesaPerUtente')->willReturnOnConsecutiveCalls(null, ['id' => 1, 'nome_file' => 'esistente.pdf']);
        $repo->expects(self::once())->method('salvaInAttesa')->with(7, 'nuovo.pdf');

        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $archivio->expects(self::once())->method('salva')->willReturn('nuovo.pdf');

        $servizio = new CaricamentoCertificatoService($repo, $archivio);

        self::assertSame('Utente non trovato.', $servizio->carica(0, []));
        self::assertNull($servizio->carica(7, ['name' => 'certificato.pdf']));
        self::assertSame('Hai già un certificato in attesa di verifica.', $servizio->carica(7, []));
    }

    /**
     * Verifica l'approvazione e il rifiuto di un certificato medico caricato dall'iscritto.
     */
    public function testApprovaERifiutaCertificatoCaricato(): void
    {
        $scadenza = (new DateTimeImmutable('+1 year'))->format('Y-m-d');
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $repo->method('trovaNomeFileInAttesa')->willReturn('nuovo.pdf');
        $repo->expects(self::once())->method('approvaInAttesa')->with(5, $scadenza)
            ->willReturn(['precedente' => 'vecchio.pdf', 'nuovo' => 'nuovo.pdf']);
        $repo->expects(self::once())->method('rifiutaInAttesa')->with(6)->willReturn('rifiutato.pdf');

        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $archivio->method('percorso')->willReturn('/tmp/nuovo.pdf');
        $archivio->expects(self::exactly(2))->method('elimina');

        $servizio = new CertificatoMedicoService($repo, $archivio);

        self::assertNull($servizio->approvaCaricato(5, $scadenza));
        self::assertSame('Il certificato è già scaduto.', $servizio->approvaCaricato(5, '2020-01-01'));
        self::assertNull($servizio->rifiutaCaricato(6));
    }
}
