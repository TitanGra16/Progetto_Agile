<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;

/**
 * Gestisce il catalogo delle tipologie di abbonamento.
 */
class TipoAbbonamentoRepository
{
    private mysqli $connessione;

    /**
     * Inizializza il repository con una connessione esistente o ne apre una nuova.
     *
     * @param ?mysqli $connessione Connessione MySQL opzionale da riutilizzare.
     */
    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * Restituisce tutte le tipologie di abbonamento del catalogo.
     *
     * @return array Elenco delle tipologie di abbonamento.
     */
    public function elenca(): array
    {
        // Le categorie seguono l'ordine definito nella tabella.
        $risultato = $this->connessione->query(
            'SELECT * FROM tipi_abbonamento
             ORDER BY categoria, ingressi_totali, durata_mesi, id'
        );
        $righe = [];
        foreach ($risultato as $riga) {
            $righe[] = $this->normalizzaRiga($riga);
        }

        return $righe;
    }

    /**
     * Recupera una tipologia di abbonamento tramite il suo ID.
     *
     * @param int $id Identificativo della tipologia di abbonamento.
     * @param bool $blocca Se true, acquisisce un blocco in scrittura sulla riga.
     * @return ?array Dati della tipologia o null se non trovata.
     */
    public function trovaPerId(int $id, bool $blocca = false): ?array
    {
        // Il blocco impedisce modifiche al catalogo durante la transazione di acquisto.
        $sql = 'SELECT * FROM tipi_abbonamento WHERE id = ?';
        if ($blocca) {
            $sql .= ' FOR UPDATE';
        }
        $risultato = $this->connessione->execute_query($sql, [$id]);
        $riga = $risultato->fetch_assoc();

        if ($riga === null) {
            return null;
        }

        return $this->normalizzaRiga($riga);
    }

    /**
     * Crea una nuova tipologia di abbonamento nel catalogo.
     *
     * @param array $dati Dati della tipologia da inserire.
     * @return int Identificativo della tipologia creata.
     * @throws \JsonException Se la codifica dei servizi inclusi fallisce.
     */
    public function crea(array $dati): int
    {
        $servizi = json_encode($dati['servizi_inclusi'], JSON_THROW_ON_ERROR);
        $this->connessione->execute_query(
            'INSERT INTO tipi_abbonamento
             (nome, categoria, prezzo, ingressi_totali, durata_mesi, servizi_inclusi,
              sconto_studenti_percentuale, studenti_dalle, studenti_alle, attivo)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $dati['nome'], $dati['categoria'], $dati['prezzo'],
                $dati['ingressi_totali'], $dati['durata_mesi'], $servizi,
                $dati['sconto_studenti_percentuale'], $dati['studenti_dalle'],
                $dati['studenti_alle'], $dati['attivo'],
            ]
        );

        return (int) $this->connessione->insert_id;
    }

    /**
     * Aggiorna i dati di una tipologia di abbonamento esistente.
     *
     * @param int $id Identificativo della tipologia da aggiornare.
     * @param array $dati Nuovi dati della tipologia.
     * @throws \JsonException Se la codifica dei servizi inclusi fallisce.
     */
    public function aggiorna(int $id, array $dati): void
    {
        $servizi = json_encode($dati['servizi_inclusi'], JSON_THROW_ON_ERROR);
        $this->connessione->execute_query(
            'UPDATE tipi_abbonamento SET
                nome = ?, categoria = ?, prezzo = ?, ingressi_totali = ?, durata_mesi = ?,
                servizi_inclusi = ?, sconto_studenti_percentuale = ?, studenti_dalle = ?,
                studenti_alle = ?, attivo = ?
             WHERE id = ?',
            [
                $dati['nome'], $dati['categoria'], $dati['prezzo'],
                $dati['ingressi_totali'], $dati['durata_mesi'], $servizi,
                $dati['sconto_studenti_percentuale'], $dati['studenti_dalle'],
                $dati['studenti_alle'], $dati['attivo'], $id,
            ]
        );
    }

    /**
     * Normalizza i campi numerici, i servizi inclusi e gli orari della fascia studenti.
     *
     * @param array $riga Riga letta dal database.
     * @return array Riga normalizzata.
     */
    private function normalizzaRiga(array $riga): array
    {
        $campiNumerici = ['id', 'ingressi_totali', 'durata_mesi', 'sconto_studenti_percentuale', 'attivo'];
        foreach ($campiNumerici as $campo) {
            if ($riga[$campo] !== null) {
                $riga[$campo] = (int) $riga[$campo];
            }
        }

        $riga['servizi_inclusi'] = json_decode($riga['servizi_inclusi'], true);

        foreach (['studenti_dalle', 'studenti_alle'] as $campo) {
            if ($riga[$campo] !== null) {
                $riga[$campo] = substr($riga[$campo], 0, 5);
            }
        }

        return $riga;
    }
}
