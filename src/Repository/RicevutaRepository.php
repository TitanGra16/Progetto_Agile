<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;

class RicevutaRepository
{
    private mysqli $connessione;

    private const SELECT_RICEVUTA = '
        SELECT r.id, r.pagamento_id, r.nome_iscritto, r.cognome_iscritto,
               a.utente_id, a.nome_acquistato AS abbonamento,
               p.importo, p.data_pagamento, p.metodo_pagamento
        FROM ricevute r
        INNER JOIN pagamenti p ON p.id = r.pagamento_id
        INNER JOIN abbonamenti a ON a.id = p.abbonamento_id';

    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * La transazione resta al chiamante.
     *
     * @throws RuntimeException Se il salvataggio non riesce; il codice MySQL viene conservato.
     */
    public function crea(int $pagamentoId, string $nomeIscritto, string $cognomeIscritto): int
    {
        try {
            $this->connessione->execute_query(
                'INSERT INTO ricevute (pagamento_id, nome_iscritto, cognome_iscritto)
                 VALUES (?, ?, ?)',
                [$pagamentoId, $nomeIscritto, $cognomeIscritto]
            );

            return (int) $this->connessione->insert_id;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile salvare la ricevuta.', $errore->getCode(), $errore);
        }
    }

    /**
     * @return array{id: int, pagamento_id: int, nome_iscritto: string, cognome_iscritto: string, utente_id: int, abbonamento: ?string, importo: string, data_pagamento: string, metodo_pagamento: string}|null
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function trovaPerId(int $id): ?array
    {
        return $this->trova('r.id = ?', $id);
    }

    /**
     * @return array{id: int, pagamento_id: int, nome_iscritto: string, cognome_iscritto: string, utente_id: int, abbonamento: ?string, importo: string, data_pagamento: string, metodo_pagamento: string}|null
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function trovaPerPagamento(int $pagamentoId): ?array
    {
        return $this->trova('r.pagamento_id = ?', $pagamentoId);
    }

    /**
     * @return list<array{id: int, pagamento_id: int, nome_iscritto: string, cognome_iscritto: string, utente_id: int, abbonamento: ?string, importo: string, data_pagamento: string, metodo_pagamento: string}>
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function elencaPerUtente(int $utenteId): array
    {
        try {
            $risultato = $this->connessione->execute_query(
                self::SELECT_RICEVUTA . ' WHERE a.utente_id = ? ORDER BY p.data_pagamento DESC, r.id DESC',
                [$utenteId]
            );
            $ricevute = [];
            foreach ($risultato as $riga) {
                $ricevute[] = $this->normalizzaRiga($riga);
            }

            return $ricevute;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile elencare le ricevute.', $errore->getCode(), $errore);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function trova(string $condizione, int $id): ?array
    {
        try {
            $riga = $this->connessione->execute_query(
                self::SELECT_RICEVUTA . ' WHERE ' . $condizione,
                [$id]
            )->fetch_assoc();

            return $riga === null ? null : $this->normalizzaRiga($riga);
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile recuperare la ricevuta.', $errore->getCode(), $errore);
        }
    }

    private function normalizzaRiga(array $riga): array
    {
        foreach (['id', 'pagamento_id', 'utente_id'] as $campo) {
            $riga[$campo] = (int) $riga[$campo];
        }

        return $riga;
    }
}
