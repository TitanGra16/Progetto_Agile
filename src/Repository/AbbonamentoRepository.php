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
     * Non crea ne attiva abbonamenti: tali operazioni spettano alla UE-10.
     *
     * @return array{id: int, utente_id: int, tipo_abbonamento_id: int, prezzo_concordato: string}|null
     * @throws RuntimeException Se la lettura dal database fallisce.
     */
    public function trovaPerId(int $id, bool $blocca = false): ?array
    {
        try {
            $sql = 'SELECT id, utente_id, tipo_abbonamento_id, prezzo_concordato
                    FROM abbonamenti WHERE id = ?';
            if ($blocca) {
                $sql .= ' FOR UPDATE';
            }
            $riga = $this->connessione->execute_query($sql, [$id])->fetch_assoc();
            if ($riga === null) {
                return null;
            }

            $riga['id'] = (int) $riga['id'];
            $riga['utente_id'] = (int) $riga['utente_id'];
            $riga['tipo_abbonamento_id'] = (int) $riga['tipo_abbonamento_id'];

            return $riga;
        } catch (mysqli_sql_exception $errore) {
            throw new RuntimeException('Impossibile recuperare l’acquisto.', $errore->getCode(), $errore);
        }
    }
}
