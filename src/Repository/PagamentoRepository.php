<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;

class PagamentoRepository
{
    private mysqli $connessione;

    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * Registra un saldo gia avvenuto e restituisce il suo identificativo.
     * L'importo e una stringa decimale per evitare conversioni in float.
     * La transazione resta al chiamante, anche per l'integrazione con UE-10.
     *
     * @throws RuntimeException Il codice MySQL e conservato per distinguere i duplicati (1062).
     */
    public function crea(int $abbonamentoId, string $importo, string $metodoPagamento): int
    {
        try {
            // La data di registrazione viene generata dal database.
            $this->connessione->execute_query(
                'INSERT INTO pagamenti (abbonamento_id, importo, metodo_pagamento)
                 VALUES (?, ?, ?)',
                [$abbonamentoId, $importo, $metodoPagamento]
            );

            return (int) $this->connessione->insert_id;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile registrare il pagamento.', $errore->getCode(), $errore);
        }
    }

    /**
     * @return array{id: int, abbonamento_id: int, importo: string, data_pagamento: string, metodo_pagamento: string}|null
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function trovaPerId(int $id): ?array
    {
        try {
            $risultato = $this->connessione->execute_query(
                'SELECT id, abbonamento_id, importo, data_pagamento, metodo_pagamento
                 FROM pagamenti WHERE id = ?',
                [$id]
            );
            $riga = $risultato->fetch_assoc();

            if ($riga === null) {
                return null;
            }

            $riga['id'] = (int) $riga['id'];
            $riga['abbonamento_id'] = (int) $riga['abbonamento_id'];

            return $riga;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile recuperare il pagamento.', $errore->getCode(), $errore);
        }
    }

    /**
     * Include anche i pagamenti che non hanno ancora una ricevuta associata.
     *
     * @return list<array{id: int, abbonamento_id: int, abbonamento: ?string, importo: string, data_pagamento: string, metodo_pagamento: string, ricevuta_id: ?int}>
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function elencaPerUtente(int $utenteId): array
    {
        try {
            $risultato = $this->connessione->execute_query(
                'SELECT p.id, p.abbonamento_id, a.nome_acquistato AS abbonamento,
                        p.importo, p.data_pagamento, p.metodo_pagamento,
                        r.id AS ricevuta_id
                 FROM pagamenti p
                 INNER JOIN abbonamenti a ON a.id = p.abbonamento_id
                 LEFT JOIN ricevute r ON r.pagamento_id = p.id
                 WHERE a.utente_id = ?
                 ORDER BY p.data_pagamento DESC, p.id DESC',
                [$utenteId]
            );
            $pagamenti = [];
            foreach ($risultato as $riga) {
                $riga['id'] = (int) $riga['id'];
                $riga['abbonamento_id'] = (int) $riga['abbonamento_id'];
                $riga['ricevuta_id'] = $riga['ricevuta_id'] === null ? null : (int) $riga['ricevuta_id'];
                $pagamenti[] = $riga;
            }

            return $pagamenti;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile recuperare lo storico dei pagamenti.', $errore->getCode(), $errore);
        }
    }

    /**
     * Somma gli importi dei pagamenti con ricevuta nell'intervallo [inizio, fine esclusiva).
     *
     * @return string Totale decimale senza conversioni in float.
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function sommaIncassiConRicevuta(
        string $dataInizio,
        string $dataFineEsclusiva,
        ?int $tipoAbbonamentoId = null
    ): string
    {
        try {
            $sql = 'SELECT COALESCE(SUM(p.importo), 0.00) AS totale
                    FROM pagamenti p
                    INNER JOIN ricevute r ON r.pagamento_id = p.id';
            $parametri = [$dataInizio, $dataFineEsclusiva];

            if ($tipoAbbonamentoId === null) {
                $sql .= ' WHERE p.data_pagamento >= ? AND p.data_pagamento < ?';
            } else {
                $sql .= ' INNER JOIN abbonamenti a ON a.id = p.abbonamento_id
                          WHERE p.data_pagamento >= ? AND p.data_pagamento < ?
                            AND a.tipo_abbonamento_id = ?';
                $parametri[] = $tipoAbbonamentoId;
            }

            $riga = $this->connessione->execute_query(
                $sql,
                $parametri
            )->fetch_assoc();

            return $riga['totale'];
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile calcolare gli incassi.', $errore->getCode(), $errore);
        }
    }

    /**
     * Raggruppa gli incassi con ricevuta per tipologia stabile.
     *
     * @return list<array{tipo_abbonamento_id:int,nome:string,totale:string}>
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function elencaIncassiRaggruppatiPerTipo(
        string $dataInizio,
        string $dataFineEsclusiva,
        ?int $tipoAbbonamentoId = null
    ): array
    {
        try {
            $sql = 'SELECT a.tipo_abbonamento_id,
                           MIN(COALESCE(NULLIF(a.nome_acquistato, ""), t.nome)) AS nome,
                           COALESCE(SUM(p.importo), 0.00) AS totale
                    FROM pagamenti p
                    INNER JOIN ricevute r ON r.pagamento_id = p.id
                    INNER JOIN abbonamenti a ON a.id = p.abbonamento_id
                    INNER JOIN tipi_abbonamento t ON t.id = a.tipo_abbonamento_id
                    WHERE p.data_pagamento >= ? AND p.data_pagamento < ?';
            $parametri = [$dataInizio, $dataFineEsclusiva];

            if ($tipoAbbonamentoId !== null) {
                $sql .= ' AND a.tipo_abbonamento_id = ?';
                $parametri[] = $tipoAbbonamentoId;
            }

            $sql .= ' GROUP BY a.tipo_abbonamento_id
                      ORDER BY a.tipo_abbonamento_id';

            $risultato = $this->connessione->execute_query($sql, $parametri);
            $righe = [];
            foreach ($risultato as $riga) {
                $righe[] = [
                    'tipo_abbonamento_id' => (int) $riga['tipo_abbonamento_id'],
                    'nome' => (string) $riga['nome'],
                    'totale' => (string) $riga['totale'],
                ];
            }

            return $righe;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile raggruppare gli incassi.', $errore->getCode(), $errore);
        }
    }
}
