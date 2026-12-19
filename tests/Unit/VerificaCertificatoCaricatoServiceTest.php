<?php
declare(strict_types=1);
namespace Ladythelemons\Fitslot\Tests\Unit;
use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;
use Ladythelemons\Fitslot\Service\ArchivioPdfCertificati;
use Ladythelemons\Fitslot\Service\CertificatoMedicoService;
use PHPUnit\Framework\TestCase;
use RuntimeException;
final class VerificaCertificatoCaricatoServiceTest extends TestCase
{
    private function scadenzaFutura(): string
    {
        return (new \DateTimeImmutable('+1 year'))->format('Y-m-d');
    }
    public function testApprovaCertificatoValido(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $nuovoPdf = str_repeat('a', 32) . '.pdf';
        $vecchioPdf = str_repeat('b', 32) . '.pdf';
        $scadenza = $this->scadenzaFutura();
        $repository->expects(self::once())
            ->method('trovaNomeFileInAttesa')
            ->with(5)
            ->willReturn($nuovoPdf);
        $archivio->expects(self::once())
            ->method('percorso')
            ->with($nuovoPdf)
            ->willReturn('/percorso/di/prova.pdf');
        $repository->expects(self::once())
            ->method('approvaInAttesa')
            ->with(5, $scadenza)
            ->willReturn([
                'precedente' => $vecchioPdf,
                'nuovo' => $nuovoPdf
            ]);
        $archivio->expects(self::once())
            ->method('elimina')
            ->with($vecchioPdf);
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertNull($servizio->approvaCaricato(5, $scadenza));
    }
    public function testApprovaSenzaCertificatoPrecedente(): void
    {
        $repository = $this->createStub(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $pdf = str_repeat('c', 32) . '.pdf';
        $repository->method('trovaNomeFileInAttesa')
            ->willReturn($pdf);
        $archivio->method('percorso')
            ->willReturn('/percorso/di/prova.pdf');
        $repository->method('approvaInAttesa')
            ->willReturn([
                'precedente' => null,
                'nuovo' => $pdf
            ]);
        $archivio->expects(self::never())
            ->method('elimina');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertNull(
            $servizio->approvaCaricato(5, $this->scadenzaFutura())
        );
    }
    public function testRifiutaScadenzaNonValida(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createStub(ArchivioPdfCertificati::class);
        $repository->expects(self::never())
            ->method('approvaInAttesa');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertSame(
            'Inserisci una data di scadenza valida.',
            $servizio->approvaCaricato(5, '2026-02-30')
        );
    }
    public function testRifiutaScadenzaPassata(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createStub(ArchivioPdfCertificati::class);
        $repository->expects(self::never())
            ->method('approvaInAttesa');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertSame(
            'Il certificato è già scaduto.',
            $servizio->approvaCaricato(5, '2020-01-01')
        );
    }
    public function testNonApprovaCertificatoInesistente(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createStub(ArchivioPdfCertificati::class);
        $repository->method('trovaNomeFileInAttesa')
            ->willReturn(null);
        $repository->expects(self::never())
            ->method('approvaInAttesa');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertSame(
            'Il certificato non è più in attesa.',
            $servizio->approvaCaricato(999, $this->scadenzaFutura())
        );
    }
    public function testNonApprovaSePdfManca(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createStub(ArchivioPdfCertificati::class);
        $repository->method('trovaNomeFileInAttesa')
            ->willReturn(str_repeat('d', 32) . '.pdf');
        $archivio->method('percorso')
            ->willReturn(null);
        $repository->expects(self::never())
            ->method('approvaInAttesa');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertSame(
            'Il PDF del certificato non è disponibile.',
            $servizio->approvaCaricato(5, $this->scadenzaFutura())
        );
    }
    public function testNonApprovaDocumentoGiaGestito(): void
    {
        $repository = $this->createStub(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repository->method('trovaNomeFileInAttesa')
            ->willReturn(str_repeat('e', 32) . '.pdf');
        $archivio->method('percorso')
            ->willReturn('/percorso/di/prova.pdf');
        $repository->method('approvaInAttesa')
            ->willReturn(null);
        $archivio->expects(self::never())
            ->method('elimina');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertSame(
            'Il certificato non è più in attesa.',
            $servizio->approvaCaricato(5, $this->scadenzaFutura())
        );
    }
    public function testGestisceErroreDatabaseDuranteApprovazione(): void
    {
        $repository = $this->createStub(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repository->method('trovaNomeFileInAttesa')
            ->willReturn(str_repeat('f', 32) . '.pdf');
        $archivio->method('percorso')
            ->willReturn('/percorso/di/prova.pdf');
        $repository->method('approvaInAttesa')
            ->willThrowException(new RuntimeException('Errore SQL'));
        $archivio->expects(self::never())
            ->method('elimina');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        $this->verificaLogErroreAtteso(function () use ($servizio): void {
            self::assertSame(
                'Impossibile approvare il certificato. Riprova più tardi.',
                $servizio->approvaCaricato(5, $this->scadenzaFutura())
            );
        });
    }
    public function testRifiutaCertificato(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $pdf = str_repeat('a', 32) . '.pdf';
        $repository->expects(self::once())
            ->method('rifiutaInAttesa')
            ->with(5)
            ->willReturn($pdf);
        $archivio->expects(self::once())
            ->method('elimina')
            ->with($pdf);
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertNull($servizio->rifiutaCaricato(5));
    }
    public function testNonRifiutaCertificatoInesistente(): void
    {
        $repository = $this->createStub(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repository->method('rifiutaInAttesa')
            ->willReturn(null);
        $archivio->expects(self::never())
            ->method('elimina');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertSame(
            'Il certificato non è più in attesa.',
            $servizio->rifiutaCaricato(999)
        );
    }
    public function testGestisceErroreDatabaseDuranteRifiuto(): void
    {
        $repository = $this->createStub(CertificatoMedicoRepository::class);
        $archivio = $this->createMock(ArchivioPdfCertificati::class);
        $repository->method('rifiutaInAttesa')
            ->willThrowException(new RuntimeException('Errore SQL'));
        $archivio->expects(self::never())
            ->method('elimina');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        $this->verificaLogErroreAtteso(function () use ($servizio): void {
            self::assertSame(
                'Impossibile rifiutare il certificato.',
                $servizio->rifiutaCaricato(5)
            );
        });
    }
    public function testRifiutaIdentificativiNonValidi(): void
    {
        $repository = $this->createMock(CertificatoMedicoRepository::class);
        $archivio = $this->createStub(ArchivioPdfCertificati::class);
        $repository->expects(self::never())
            ->method('approvaInAttesa');
        $repository->expects(self::never())
            ->method('rifiutaInAttesa');
        $servizio = new CertificatoMedicoService($repository, $archivio);
        self::assertSame(
            'Identificativo certificato non valido.',
            $servizio->approvaCaricato(0, $this->scadenzaFutura())
        );
        self::assertSame(
            'Identificativo certificato non valido.',
            $servizio->rifiutaCaricato(-1)
        );
    }

    private function verificaLogErroreAtteso(callable $azione): void
    {
        // Creiamo un file temporaneo per catturare il log del test.
        $fileLog = tempnam(sys_get_temp_dir(), 'fitslot_ue52_');

        self::assertNotFalse($fileLog);

        $logPrecedente = ini_get('error_log');

        try {
            // Durante questo test, il log viene scritto nel file temporaneo.
            self::assertNotFalse(
                ini_set('error_log', $fileLog)
            );

            $azione();

            // Controlliamo che l'errore simulato sia stato registrato.
            $contenuto = file_get_contents($fileLog);

            self::assertIsString($contenuto);

            self::assertStringContainsString(
                'UE-52: Errore SQL',
                $contenuto
            );

        } finally {
            // Ripristiniamo la configurazione originale dei log.
            if ($logPrecedente === false) {
                ini_restore('error_log');
            } else {
                ini_set('error_log', $logPrecedente);
            }

            // Eliminiamo il file temporaneo.
            @unlink($fileLog);
        }
    }
}
