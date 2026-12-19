<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;

class AbbonamentoRepository
{
    private mysqli $connessione;

    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * Con $blocca = true, il chiamante deve avere gia aperto una transazione.
     *
     * @return array<string, mixed>|null
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function trovaPerId(int $id, bool $blocca = false): ?array
    {
        try {
            $sql = 'SELECT * FROM abbonamenti WHERE id = ?';
            if ($blocca) {
                $sql .= ' FOR UPDATE';
            }
            $riga = $this->connessione->execute_query($sql, [$id])->fetch_assoc();
            if ($riga === null) {
                return null;
            }

            return $this->normalizzaRiga($riga);
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile recuperare l’acquisto.', $errore->getCode(), $errore);
        }
    }

    /**
     * Salva le condizioni gia validate dal servizio, senza aprire o chiudere transazioni.
     * Il codice MySQL viene conservato per riconoscere una chiave acquisto duplicata.
     *
     * @param array<string, mixed> $dati
     */
    public function crea(array $dati): int
    {
        $servizi = json_encode($dati['servizi_inclusi'], JSON_THROW_ON_ERROR);

        try {
            $this->connessione->execute_query(
                'INSERT INTO abbonamenti
                 (utente_id, tipo_abbonamento_id, prezzo_concordato, nome_acquistato,
                  categoria_acquistata, servizi_inclusi, durata_mesi, data_inizio,
                  data_scadenza, ingressi_iniziali, ingressi_residui, stato, chiave_acquisto, ingressi_riportati)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $dati['utente_id'], $dati['tipo_abbonamento_id'], $dati['prezzo_concordato'],
                    $dati['nome_acquistato'], $dati['categoria_acquistata'], $servizi,
                    $dati['durata_mesi'], $dati['data_inizio'], $dati['data_scadenza'],
                    $dati['ingressi_iniziali'], $dati['ingressi_residui'], $dati['stato'],
                    $dati['chiave_acquisto'], $dati['ingressi_riportati'] ?? 0,
                ]
            );

            return (int) $this->connessione->insert_id;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile salvare l’abbonamento.', $errore->getCode(), $errore);
        }
    }

    /**
     * Include lo storico e i rinnovi con data di inizio futura.
     *
     * @return list<array<string, mixed>>
     */
    public function elencaPerUtente(int $utenteId, bool $blocca = false): array
    {
        $sql = 'SELECT * FROM abbonamenti WHERE utente_id = ? ORDER BY data_inizio, id';
        if ($blocca) {
            $sql .= ' FOR UPDATE';
        }
        $risultato = $this->connessione->execute_query(
            $sql,
            [$utenteId]
        );
        $abbonamenti = [];
        foreach ($risultato as $riga) {
            $abbonamenti[] = $this->normalizzaRiga($riga);
        }

        return $abbonamenti;
    }

    /** I crediti vengono riportati sul nuovo acquisto nella stessa transazione. */
    public function trasferisciResidui(int $id): void
    {
        $this->connessione->execute_query(
            'UPDATE abbonamenti SET ingressi_residui = 0 WHERE id = ?', [$id]
        );
    }

    /**
     * La data e in formato YYYY-MM-DD. La scadenza e esclusa dall'intervallo.
     * Verifica solo l'abbonamento, non l'idoneita a prenotare o accedere al centro.
     *
     * @return array<string, mixed>|null
     */
    public function trovaAttivo(int $utenteId, string $data): ?array
    {
        return $this->elencaAttivi($utenteId, $data)[0] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public function elencaAttivi(int $utenteId, string $data): array
    {
        $risultato = $this->connessione->execute_query(
            "SELECT a.* FROM abbonamenti a
             INNER JOIN pagamenti p ON p.abbonamento_id = a.id
             WHERE a.utente_id = ? AND a.stato = 'CONFERMATO' AND a.data_inizio <= ?
               AND (
                   (a.categoria_acquistata = 'TEMPO' AND a.data_scadenza > ?)
                   OR (a.categoria_acquistata IN ('SINGOLO', 'PACCHETTO') AND a.ingressi_residui > 0)
               )
             ORDER BY a.data_inizio, a.id",
            [$utenteId, $data, $data]
        );

        $abbonamenti = [];
        foreach ($risultato as $riga) {
            $abbonamenti[] = $this->normalizzaRiga($riga);
        }

        return $abbonamenti;
    }

    /**
     * Conta gli acquisti confermati e pagati nell'intervallo [inizio, fine esclusiva).
     * Le scadenze usano la fine validità; i pacchetti senza scadenza sono esclusi.
     *
     * @return array{nuovi:int, rinnovi:int, scadenze:int}
     */
    public function riepilogoAndamento(string $inizio, string $fineEsclusiva): array
    {
        try {
            $riga = $this->connessione->execute_query(
                "SELECT COUNT(*) AS acquisti,
                        COALESCE(SUM(CASE WHEN EXISTS (
                            SELECT 1
                            FROM abbonamenti precedente
                            INNER JOIN pagamenti pagamento_precedente
                                ON pagamento_precedente.abbonamento_id = precedente.id
                            WHERE precedente.utente_id = a.utente_id
                              AND precedente.stato = 'CONFERMATO'
                              AND (
                                  pagamento_precedente.data_pagamento < p.data_pagamento
                                  OR (pagamento_precedente.data_pagamento = p.data_pagamento
                                      AND pagamento_precedente.id < p.id)
                              )
                        ) THEN 0 ELSE 1 END), 0) AS nuovi,
                        (
                            SELECT COUNT(*)
                            FROM abbonamenti in_scadenza
                            INNER JOIN pagamenti pagamento_scadenza
                                ON pagamento_scadenza.abbonamento_id = in_scadenza.id
                            WHERE in_scadenza.stato = 'CONFERMATO'
                              AND in_scadenza.data_scadenza >= ?
                              AND in_scadenza.data_scadenza < ?
                        ) AS scadenze
                 FROM abbonamenti a
                 INNER JOIN pagamenti p ON p.abbonamento_id = a.id
                 WHERE a.stato = 'CONFERMATO'
                   AND p.data_pagamento >= ? AND p.data_pagamento < ?",
                [$inizio, $fineEsclusiva, $inizio, $fineEsclusiva]
            )->fetch_assoc();

            $nuovi = (int) $riga['nuovi'];
            return [
                'nuovi' => $nuovi,
                'rinnovi' => (int) $riga['acquisti'] - $nuovi,
                'scadenze' => (int) $riga['scadenze'],
            ];
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile calcolare l’andamento degli abbonamenti.', $errore->getCode(), $errore);
        }
    }

    private function normalizzaRiga(array $riga): array
    {
        foreach (['id', 'utente_id', 'tipo_abbonamento_id', 'durata_mesi', 'ingressi_iniziali', 'ingressi_residui', 'ingressi_riportati'] as $campo) {
            if (isset($riga[$campo])) {
                $riga[$campo] = (int) $riga[$campo];
            }
        }
        if (isset($riga['servizi_inclusi'])) {
            $riga['servizi_inclusi'] = json_decode($riga['servizi_inclusi'], true, 512, JSON_THROW_ON_ERROR);
        }

        return $riga;
    }
}
