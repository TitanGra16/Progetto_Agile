<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Tests\Unit;

use DateTimeImmutable;
use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\ArchivioPdfCertificati;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use PHPUnit\Framework\TestCase;

final class CertificatoMedicoServiceTest extends TestCase
{
    public function testRifiutaScadenzaPassata(): void
    {
        $errore = CertificatoMedicoService::validaScadenza(
            '2026-11-15',
            new DateTimeImmutable('2026-11-16')
        );
        self::assertSame('Il certificato è già scaduto.', $errore);
    }

    public function testAccettaScadenzaOdierna(): void
    {
        self::assertNull(CertificatoMedicoService::validaScadenza(
            '2026-11-16',
            new DateTimeImmutable('2026-11-16')
        ));
    }

    public function testRichiedeConfermaPrimaDiRegistrare(): void
    {
        $repository = $this->createStub(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $archivio->expects(self::never())->method('salva');

        $errore = (new CertificatoMedicoService($repository, $archivio))
            ->registra(7, date('Y-m-d'), [], false);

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

        $repository->expects(self::once())
            ->method('trovaUtente')
            ->with(7)
            ->willReturn(['id' => 7]);

        $repository->expects(self::once())
            ->method('trovaInAttesaPerUtente')
            ->with(7)
            ->willReturn([
                'id' => 10,
                'utente_id' => 7,
                'nome_file' => str_repeat('a', 32) . '.pdf'
            ]);

        // Non deve salvare un nuovo PDF.
        $archivio->expects(self::never())
            ->method('salva');

        // Non deve registrare un certificato verificato.
        $repository->expects(self::never())
            ->method('salvaOaggiorna');

        $servizio = new CertificatoMedicoService(
            $repository,
            $archivio
        );

        $errore = $servizio->registra(
            7,
            date('Y-m-d'),
            [],
            true
        );

        self::assertSame(
            'Questo iscritto ha già un certificato in attesa di verifica. '
                . 'Approvalo o rifiutalo prima di registrarne un altro.',
            $errore
        );
    }

    public function testEliminaPdfSeCertificatoDiventaInAttesa(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);

        $nomePdf = str_repeat('b', 32) . '.pdf';
        $scadenza = date('Y-m-d');

        $messaggio = 'Questo iscritto ha già un certificato in attesa di verifica. '
            . 'Approvalo o rifiutalo prima di registrarne un altro.';

        $repository->method('trovaUtente')
            ->willReturn(['id' => 7]);

        // Al primo controllo non c'è ancora un certificato in attesa.
        $repository->method('trovaInAttesaPerUtente')
            ->willReturn(null);

        $archivio->expects(self::once())
            ->method('salva')
            ->willReturn($nomePdf);

        // Durante il salvataggio, il repository blocca l'operazione.
        $repository->expects(self::once())
            ->method('salvaOaggiorna')
            ->with(7, $scadenza, $nomePdf)
            ->willThrowException(new \DomainException($messaggio));

        // Il PDF appena caricato non deve rimanere inutilizzato.
        $archivio->expects(self::once())
            ->method('elimina')
            ->with($nomePdf);

        $servizio = new CertificatoMedicoService(
            $repository,
            $archivio
        );

        self::assertSame(
            $messaggio,
            $servizio->registra(7, $scadenza, [], true)
        );
    }
}
