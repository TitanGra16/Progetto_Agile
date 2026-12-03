<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use mysqli;
use Throwable;

class CorsoRepository
{
    private mysqli $connessione;

    public function __construct(?mysqli $connessione = null)
    {
         if ($connessione === null) {
            $connessione = Database::connetti();
        }
        $this->connessione = $connessione;
    }

    public function trovaSale(): array
    {
        $risultato = $this->connessione->query(
            'SELECT id, nome, capienza, inizio_occupazione, fine_occupazione
             FROM sale
             ORDER BY nome'
        );

        $sale = [];
        while ($riga = $risultato->fetch_assoc()) {
            $sale[] = [
                'id' => (int) $riga['id'],
                'nome' => $riga['nome'],
                'capienza' => (int) $riga['capienza'],
                'inizio_occupazione' => $riga['inizio_occupazione'],
                'fine_occupazione' => $riga['fine_occupazione'],
            ];
        }
        $risultato->free();

        return $sale;
    }

    public function trovaSala(int $id): ?array
    {
        $risultato = $this->connessione->execute_query(
            'SELECT id, nome, capienza, inizio_occupazione, fine_occupazione
             FROM sale
             WHERE id = ?',
            [$id]
        );
        $riga = $risultato->fetch_assoc();
        $risultato->free();

        if ($riga === null) {
            return null;
        }

        return [
            'id' => (int) $riga['id'],
            'nome' => $riga['nome'],
            'capienza' => (int) $riga['capienza'],
            'inizio_occupazione' => $riga['inizio_occupazione'],
            'fine_occupazione' => $riga['fine_occupazione'],
        ];
    }

    public function esisteCorsoConNome(string $nome): bool
    {
        $risultato = $this->connessione->execute_query(
            'SELECT 1 FROM corsi WHERE nome = ? LIMIT 1',
            [trim($nome)]
        );
        $esiste = $risultato->num_rows > 0;
        $risultato->free();

        return $esiste;
    }

    public function salva(array $dati): int
    {
        $this->connessione->begin_transaction();

        try {
            $this->connessione->execute_query(
                'INSERT INTO corsi
                    (nome, tipo_corso, descrizione, ora_inizio, durata, minimo_partecipanti, max_partecipanti, sala_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    trim($dati['nome']),
                    $dati['tipo_corso'],
                    trim($dati['descrizione']),
                    trim($dati['ora_inizio']),
                    (int) $dati['durata'],
                    (int) $dati['minimo_partecipanti'],
                    (int) $dati['max_partecipanti'],
                    (int) $dati['sala_id'],
                ]
            );
            $idCorso = (int) $this->connessione->insert_id;

            $giorniSelezionati = $dati['giorni'];
            $valoriGiorni = array_map(
                static fn (string $giorno): int => (int) in_array($giorno, $giorniSelezionati, true),
                \Ladythelemons\Fitslot\Service\ValidatoreCorso::GIORNI
            );
            $this->connessione->execute_query(
                'INSERT INTO corsi_giorni
                    (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$idCorso, ...$valoriGiorni]
            );

            $this->connessione->commit();
            return $idCorso;
        } catch (Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }
}
