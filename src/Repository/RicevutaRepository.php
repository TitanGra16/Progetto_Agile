<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;
use mysqli_sql_exception;
use RuntimeException;

/**
 * Gestisce la creazione e la consultazione delle ricevute di pagamento.
 */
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
     * Registra una nuova ricevuta associata a un pagamento; la transazione resta al chiamante.
     *
     * @param int $pagamentoId Identificativo del pagamento.
     * @param string $nomeIscritto Nome dell'iscritto da riportare in ricevuta.
     * @param string $cognomeIscritto Cognome dell'iscritto da riportare in ricevuta.
     * @return int Identificativo della ricevuta creata.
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
     * Recupera una ricevuta tramite il suo identificativo.
     *
     * @param int $id Identificativo della ricevuta.
     * @return ?array Dati completi della ricevuta o null se non trovata.
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function trovaPerId(int $id): ?array
    {
        return $this->trova('r.id = ?', $id);
    }

    /**
     * Recupera la ricevuta associata a un pagamento.
     *
     * @param int $pagamentoId Identificativo del pagamento.
     * @return ?array Dati completi della ricevuta o null se non trovata.
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function trovaPerPagamento(int $pagamentoId): ?array
    {
        return $this->trova('r.pagamento_id = ?', $pagamentoId);
    }

    /**
     * Restituisce tutte le ricevute di un utente ordinate dalla più recente.
     *
     * @param int $utenteId Identificativo dell'utente.
     * @return array Elenco delle ricevute trovate.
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
     * Recupera una singola ricevuta applicando la condizione SQL indicata.
     *
     * @param string $condizione Clausola WHERE parametrizzata.
     * @param int $id Valore intero da associare al segnaposto.
     * @return ?array Dati della ricevuta o null se non trovata.
     * @throws RuntimeException Se la lettura dal database fallisce.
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

    /**
     * Converte in interi gli identificativi presenti nella riga letta dal database.
     *
     * @param array $riga Riga restituita dalla query.
     * @return array Riga normalizzata.
     */
    private function normalizzaRiga(array $riga): array
    {
        foreach (['id', 'pagamento_id', 'utente_id'] as $campo) {
            $riga[$campo] = (int) $riga[$campo];
        }

        return $riga;
    }
}
