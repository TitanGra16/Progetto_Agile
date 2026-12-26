<?php

declare(strict_types=1);

require_once __DIR__ . '/IntegrationTestCase.php';

use Ladythelemons\Fitslot\Repository\CertificatoMedicoRepository;

/**
 * Test di integrazione per il salvataggio, l'approvazione e il rifiuto dei certificati medici.
 */
final class CertificatiMediciIntegrationTest extends IntegrationTestCase
{
    private CertificatoMedicoRepository $repository;
    private int $utenteId;

    /**
     * Disabilita la transazione automatica per verificare le transazioni interne del repository.
     *
     * @return bool
     */
    protected static function usaTransazione(): bool
    {
        return false;
    }

    /**
     * Restituisce le migrazioni necessarie alle tabelle degli utenti e dei certificati medici.
     *
     * @return string[]
     */
    protected static function migrazioni(): array
    {
        return [
            '01-crea-utenti.sql',
            '05-certificati-medici.sql',
            '51-certificati-in-attesa.sql',
        ];
    }

    /**
     * Inizializza il repository e crea un utente di prova prima di ogni test.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->repository = new CertificatoMedicoRepository(self::$connessione);
        $this->utenteId = $this->inserisciUtente('Utente', 'Certificato');
    }

    /**
     * Svuota le tabelle dei certificati e degli utenti al termine di ogni test.
     */
    protected function tearDown(): void
    {
        parent::tearDown();
        $this->svuotaTabelle(['certificati_medici_in_attesa', 'certificati_medici', 'utenti']);
    }

    /**
     * Verifica il salvataggio di un certificato in attesa e il vincolo di unicità per utente.
     */
    public function testSalvaCertificatoInAttesaEImpedisceDuplicati(): void
    {
        $pdf = str_repeat('a', 32) . '.pdf';
        $this->repository->salvaInAttesa($this->utenteId, $pdf);

        $inAttesa = $this->repository->trovaInAttesaPerUtente($this->utenteId);
        self::assertNotNull($inAttesa);
        self::assertSame($pdf, $inAttesa['nome_file']);

        $this->expectException(mysqli_sql_exception::class);
        $this->expectExceptionCode(1062);
        $this->repository->salvaInAttesa($this->utenteId, str_repeat('b', 32) . '.pdf');
    }

    /**
     * Verifica che l'approvazione registri il nuovo certificato sostituendo quello precedente.
     */
    public function testApprovazioneRegistraESostituisceCertificatoPrecedente(): void
    {
        self::$connessione->execute_query(
            'INSERT INTO certificati_medici (utente_id, data_scadenza, verificato_at, nome_file) VALUES (?, ?, ?, ?)',
            [$this->utenteId, '2027-06-30', '2026-11-15 12:00:00', 'vecchio.pdf']
        );
        $nuovoPdf = str_repeat('a', 32) . '.pdf';
        $this->repository->salvaInAttesa($this->utenteId, $nuovoPdf);
        $idInAttesa = (int) $this->repository->trovaInAttesaPerUtente($this->utenteId)['id'];

        $esito = $this->repository->approvaInAttesa($idInAttesa, '2028-01-31');

        self::assertSame($nuovoPdf, $esito['nuovo']);
        self::assertSame('vecchio.pdf', $esito['precedente']);
        self::assertSame('2028-01-31', $this->repository->trovaPerUtente($this->utenteId)['data_scadenza']);
        self::assertNull($this->repository->trovaInAttesaPerUtente($this->utenteId));
    }

    /**
     * Verifica che il rifiuto mantenga il certificato valido esistente e impedisca una doppia gestione.
     */
    public function testRifiutoMantieneCertificatoPrecedenteEImpedisceDoppiaGestione(): void
    {
        self::$connessione->execute_query(
            'INSERT INTO certificati_medici (utente_id, data_scadenza, verificato_at, nome_file) VALUES (?, ?, ?, ?)',
            [$this->utenteId, '2027-06-30', '2026-11-15 12:00:00', 'vecchio.pdf']
        );
        $nuovoPdf = str_repeat('c', 32) . '.pdf';
        $this->repository->salvaInAttesa($this->utenteId, $nuovoPdf);
        $idInAttesa = (int) $this->repository->trovaInAttesaPerUtente($this->utenteId)['id'];

        self::assertSame($nuovoPdf, $this->repository->rifiutaInAttesa($idInAttesa));
        self::assertSame('vecchio.pdf', $this->repository->trovaPerUtente($this->utenteId)['nome_file']);
        self::assertNull($this->repository->rifiutaInAttesa($idInAttesa));
        self::assertNull($this->repository->approvaInAttesa($idInAttesa, '2028-01-31'));
    }
}
