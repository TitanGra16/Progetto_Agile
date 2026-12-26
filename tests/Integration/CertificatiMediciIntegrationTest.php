<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;

/** Test di integrazione per certificati medici in attesa, approvazione e rifiuto. */
final class CertificatiMediciIntegrationTest extends IntegrationTestCase
{
    private CertificatoMedicoRepository $repository;
    private int $utenteId;
    private int $altroUtenteId;

    protected static function usaTransazione(): bool
    {
        return false;
    }

    protected static function migrazioni(): array
    {
        return [
            '01-crea-utenti.sql',
            '05-certificati-medici.sql',
            '51-certificati-in-attesa.sql',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new CertificatoMedicoRepository(self::$connessione);
        $this->utenteId = $this->creaUtente('Utente', 'Uno');
        $this->altroUtenteId = $this->creaUtente('Utente', 'Due');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->svuotaTabelle(['certificati_medici_in_attesa', 'certificati_medici', 'utenti']);
    }

    public function testTrovaUtenteEsistente(): void
    {
        $utente = $this->repository->trovaUtente($this->utenteId);
        self::assertNotNull($utente);
        self::assertSame('Utente', $utente['nome']);
        self::assertSame('Uno', $utente['cognome']);
    }

    public function testUtenteInesistente(): void
    {
        self::assertNull($this->repository->trovaUtente(999999));
    }

    public function testCertificatoInAttesaAssente(): void
    {
        self::assertNull($this->repository->trovaInAttesaPerUtente($this->utenteId));
    }

    public function testSalvaERecuperaCertificatoInAttesa(): void
    {
        $nomeFile = str_repeat('a', 32) . '.pdf';
        $this->repository->salvaInAttesa($this->utenteId, $nomeFile);

        $certificato = $this->repository->trovaInAttesaPerUtente($this->utenteId);
        self::assertNotNull($certificato);
        self::assertSame($nomeFile, $certificato['nome_file']);
    }

    public function testCertificatiSeparatiPerUtente(): void
    {
        $pdf1 = str_repeat('a', 32) . '.pdf';
        $pdf2 = str_repeat('b', 32) . '.pdf';
        $this->repository->salvaInAttesa($this->utenteId, $pdf1);
        $this->repository->salvaInAttesa($this->altroUtenteId, $pdf2);

        $c1 = $this->repository->trovaInAttesaPerUtente($this->utenteId);
        $c2 = $this->repository->trovaInAttesaPerUtente($this->altroUtenteId);
        self::assertSame($pdf1, $c1['nome_file']);
        self::assertSame($pdf2, $c2['nome_file']);
        self::assertNotSame($c1['id'], $c2['id']);
    }

    public function testImpedisceDuplicatiNelDatabase(): void
    {
        $primoPdf = str_repeat('a', 32) . '.pdf';
        $this->repository->salvaInAttesa($this->utenteId, $primoPdf);

        try {
            $this->repository->salvaInAttesa($this->utenteId, str_repeat('b', 32) . '.pdf');
            self::fail('Il database doveva rifiutare il duplicato.');
        } catch (mysqli_sql_exception $errore) {
            self::assertSame(1062, $errore->getCode());
        }
        self::assertSame($primoPdf, $this->repository->trovaInAttesaPerUtente($this->utenteId)['nome_file']);
    }

    public function testNonModificaCertificatoGiaVerificato(): void
    {
        $this->creaCertificatoVerificato('2030-12-31', 'certificato-verificato.pdf');
        $nuovoPdf = str_repeat('c', 32) . '.pdf';
        $this->repository->salvaInAttesa($this->utenteId, $nuovoPdf);

        self::assertSame('certificato-verificato.pdf', $this->repository->trovaPerUtente($this->utenteId)['nome_file']);
        self::assertSame($nuovoPdf, $this->repository->trovaInAttesaPerUtente($this->utenteId)['nome_file']);
    }

    public function testApprovazioneRegistraIlCertificato(): void
    {
        $nomePdf = str_repeat('a', 32) . '.pdf';
        $certificatoId = $this->creaInAttesa($nomePdf);

        $esito = $this->repository->approvaInAttesa($certificatoId, '2027-12-31');
        self::assertSame($nomePdf, $esito['nuovo']);
        self::assertNull($esito['precedente']);
        self::assertSame('2027-12-31', $this->repository->trovaPerUtente($this->utenteId)['data_scadenza']);
        self::assertNull($this->repository->trovaInAttesaPerUtente($this->utenteId));
    }

    public function testApprovazioneSostituisceCertificatoPrecedente(): void
    {
        $vecchio = str_repeat('b', 32) . '.pdf';
        $nuovo = str_repeat('a', 32) . '.pdf';
        $this->creaCertificatoVerificato('2027-06-30', $vecchio);
        $certificatoId = $this->creaInAttesa($nuovo);

        $esito = $this->repository->approvaInAttesa($certificatoId, '2028-01-31');
        self::assertSame($vecchio, $esito['precedente']);
        self::assertSame($nuovo, $this->repository->trovaPerUtente($this->utenteId)['nome_file']);
        self::assertSame('2028-01-31', $this->repository->trovaPerUtente($this->utenteId)['data_scadenza']);
    }

    public function testRifiutoMantieneIlCertificatoPrecedente(): void
    {
        $this->creaCertificatoVerificato('2027-06-30', str_repeat('b', 32) . '.pdf');
        $precedente = $this->repository->trovaPerUtente($this->utenteId);
        $nuovo = str_repeat('a', 32) . '.pdf';
        $certificatoId = $this->creaInAttesa($nuovo);

        self::assertSame($nuovo, $this->repository->rifiutaInAttesa($certificatoId));
        self::assertSame($precedente, $this->repository->trovaPerUtente($this->utenteId));
        self::assertNull($this->repository->trovaInAttesaPerUtente($this->utenteId));
    }

    public function testDocumentoNonPuoEssereGestitoDueVolte(): void
    {
        $certificatoId = $this->creaInAttesa(str_repeat('a', 32) . '.pdf');
        $this->repository->rifiutaInAttesa($certificatoId);

        self::assertNull($this->repository->rifiutaInAttesa($certificatoId));
        self::assertNull($this->repository->approvaInAttesa($certificatoId, '2027-12-31'));
    }

    public function testErroreDuranteApprovazioneEsegueRollback(): void
    {
        $certificatoId = $this->creaInAttesa(str_repeat('a', 32) . '.pdf');
        self::$connessione->query(
            'CREATE TABLE ue52_blocco_test (
                certificato_id BIGINT UNSIGNED PRIMARY KEY,
                FOREIGN KEY (certificato_id) REFERENCES certificati_medici_in_attesa(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB'
        );

        try {
            self::$connessione->execute_query('INSERT INTO ue52_blocco_test (certificato_id) VALUES (?)', [$certificatoId]);
            try {
                $this->repository->approvaInAttesa($certificatoId, '2027-12-31');
                self::fail('L’approvazione doveva fallire.');
            } catch (mysqli_sql_exception $errore) {
                self::assertSame(1451, $errore->getCode());
            }
            self::assertNull($this->repository->trovaPerUtente($this->utenteId));
            self::assertNotNull($this->repository->trovaInAttesaPerUtente($this->utenteId));
        } finally {
            self::$connessione->query('DROP TABLE ue52_blocco_test');
        }
    }

    private function creaUtente(string $nome, string $cognome): int
    {
        self::$connessione->execute_query(
            'INSERT INTO utenti (nome, cognome, data_nascita, email, recapito) VALUES (?, ?, ?, ?, ?)',
            [$nome, $cognome, '2000-01-01', bin2hex(random_bytes(8)) . '@example.test', '0000000000']
        );
        return (int) self::$connessione->insert_id;
    }

    private function creaCertificatoVerificato(string $scadenza, string $nomeFile): void
    {
        self::$connessione->execute_query(
            'INSERT INTO certificati_medici (utente_id, data_scadenza, verificato_at, nome_file) VALUES (?, ?, ?, ?)',
            [$this->utenteId, $scadenza, '2026-11-15 12:00:00', $nomeFile]
        );
    }

    private function creaInAttesa(string $nomePdf): int
    {
        $this->repository->salvaInAttesa($this->utenteId, $nomePdf);
        return (int) $this->repository->trovaInAttesaPerUtente($this->utenteId)['id'];
    }
}
