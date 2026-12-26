<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Tests\Unit;

use DateTimeImmutable;
use DomainException;
use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\ArchivioPdfCertificati;
use Ladythelemons\Fitslot\Service\CaricamentoCertificatoService;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use mysqli_sql_exception;
use PHPUnit\Framework\TestCase;

/** Test unitari per registrazione, validazione e caricamento dei certificati medici. */
final class CertificatoMedicoServiceTest extends TestCase
{
    public function testRifiutaScadenzaPassata(): void
    {
        $errore = CertificatoMedicoService::validaScadenza('2026-11-15', new DateTimeImmutable('2026-11-16'));
        self::assertSame('Il certificato è già scaduto.', $errore);
    }

    public function testAccettaScadenzaOdierna(): void
    {
        self::assertNull(CertificatoMedicoService::validaScadenza('2026-11-16', new DateTimeImmutable('2026-11-16')));
    }

    public function testRichiedeConfermaPrimaDiRegistrare(): void
    {
        $repository = $this->createStub(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $archivio->expects(self::never())->method('salva');

        $errore = (new CertificatoMedicoService($repository, $archivio))->registra(7, date('Y-m-d'), [], false);
        self::assertSame('Conferma di aver verificato il certificato cartaceo.', $errore);
    }

    public function testClassificaCertificatoAssente(): void
    {
        self::assertSame('ASSENTE', CertificatoMedicoService::stato(null, new DateTimeImmutable('2026-11-16')));
    }

    public function testRifiutaDataDiScadenzaImpossibile(): void
    {
        self::assertSame(
            'Inserisci una data di scadenza valida.',
            CertificatoMedicoService::validaScadenza('2026-02-30', new DateTimeImmutable('2026-01-01'))
        );
    }

    public function testBloccaRegistrazioneSeCertificatoInAttesa(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repository->expects(self::once())->method('trovaUtente')->with(7)->willReturn(['id' => 7]);
        $repository->expects(self::once())->method('trovaInAttesaPerUtente')->with(7)->willReturn([
            'id' => 10, 'utente_id' => 7, 'nome_file' => str_repeat('a', 32) . '.pdf',
        ]);
        $archivio->expects(self::never())->method('salva');
        $repository->expects(self::never())->method('salvaOaggiorna');

        $errore = (new CertificatoMedicoService($repository, $archivio))->registra(7, date('Y-m-d'), [], true);
        self::assertSame(
            'Questo iscritto ha già un certificato in attesa di verifica. Approvalo o rifiutalo prima di registrarne un altro.',
            $errore
        );
    }

    public function testEliminaPdfSeCertificatoDiventaInAttesa(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $nomePdf = str_repeat('b', 32) . '.pdf';
        $scadenza = date('Y-m-d');
        $messaggio = 'Questo iscritto ha già un certificato in attesa di verifica. Approvalo o rifiutalo prima di registrarne un altro.';

        $repository->method('trovaUtente')->willReturn(['id' => 7]);
        $repository->method('trovaInAttesaPerUtente')->willReturn(null);
        $archivio->expects(self::once())->method('salva')->willReturn($nomePdf);
        $repository->expects(self::once())->method('salvaOaggiorna')->with(7, $scadenza, $nomePdf)->willThrowException(new DomainException($messaggio));
        $archivio->expects(self::once())->method('elimina')->with($nomePdf);

        self::assertSame($messaggio, (new CertificatoMedicoService($repository, $archivio))->registra(7, $scadenza, [], true));
    }

    public function testCaricamentoRifiutaIdUtenteNonValido(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repo->expects(self::never())->method('trovaUtente');
        $archivio->expects(self::never())->method('salva');

        self::assertSame('Utente non trovato.', (new CaricamentoCertificatoService($repo, $archivio))->carica(0, []));
    }

    public function testCaricamentoRifiutaUtenteInesistente(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repo->method('trovaUtente')->willReturn(null);
        $repo->expects(self::never())->method('salvaInAttesa');
        $archivio->expects(self::never())->method('salva');

        self::assertSame('Utente non trovato.', (new CaricamentoCertificatoService($repo, $archivio))->carica(999, []));
    }

    public function testCaricamentoImpedisceDuplicato(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repo->method('trovaUtente')->willReturn(['id' => 7]);
        $repo->method('trovaInAttesaPerUtente')->willReturn(['id' => 1, 'utente_id' => 7, 'nome_file' => 'esistente.pdf']);
        $repo->expects(self::never())->method('salvaInAttesa');
        $archivio->expects(self::never())->method('salva');

        self::assertSame('Hai già un certificato in attesa di verifica.', (new CaricamentoCertificatoService($repo, $archivio))->carica(7, []));
    }

    public function testCaricamentoRifiutaPdfNonValido(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repo->method('trovaUtente')->willReturn(['id' => 7]);
        $repo->method('trovaInAttesaPerUtente')->willReturn(null);
        $archivio->expects(self::once())->method('salva')->willReturn(null);
        $repo->expects(self::never())->method('salvaInAttesa');

        self::assertSame(
            'Caricamento non riuscito. Seleziona un PDF valido di massimo 5 MB.',
            (new CaricamentoCertificatoService($repo, $archivio))->carica(7, ['error' => UPLOAD_ERR_NO_FILE])
        );
    }

    public function testCaricamentoRiuscito(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $pdf = ['name' => 'certificato.pdf'];
        $nomeSalvato = str_repeat('a', 32) . '.pdf';

        $repo->method('trovaUtente')->willReturn(['id' => 7]);
        $repo->method('trovaInAttesaPerUtente')->willReturn(null);
        $archivio->expects(self::once())->method('salva')->with($pdf)->willReturn($nomeSalvato);
        $repo->expects(self::once())->method('salvaInAttesa')->with(7, $nomeSalvato);
        $archivio->expects(self::never())->method('elimina');

        self::assertNull((new CaricamentoCertificatoService($repo, $archivio))->carica(7, $pdf));
    }

    public function testCaricamentoEliminaPdfSeDatabaseFallisce(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $nomeSalvato = str_repeat('b', 32) . '.pdf';

        $repo->method('trovaUtente')->willReturn(['id' => 7]);
        $repo->method('trovaInAttesaPerUtente')->willReturn(null);
        $archivio->method('salva')->willReturn($nomeSalvato);
        $repo->expects(self::once())->method('salvaInAttesa')->with(7, $nomeSalvato)->willThrowException(new mysqli_sql_exception('Errore database', 1000));
        $archivio->expects(self::once())->method('elimina')->with($nomeSalvato);

        self::assertSame('Impossibile registrare il certificato. Riprova più tardi.', (new CaricamentoCertificatoService($repo, $archivio))->carica(7, []));
    }

    public function testCaricamentoGestisceDuplicatoDuranteIlSalvataggio(): void
    {
        $repo = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $nomeSalvato = str_repeat('c', 32) . '.pdf';

        $repo->method('trovaUtente')->willReturn(['id' => 7]);
        $repo->method('trovaInAttesaPerUtente')->willReturn(null);
        $archivio->method('salva')->willReturn($nomeSalvato);
        $repo->expects(self::once())->method('salvaInAttesa')->with(7, $nomeSalvato)->willThrowException(new mysqli_sql_exception('Duplicato', 1062));
        $archivio->expects(self::once())->method('elimina')->with($nomeSalvato);

        self::assertSame('Hai già un certificato in attesa di verifica.', (new CaricamentoCertificatoService($repo, $archivio))->carica(7, []));
    }
}
