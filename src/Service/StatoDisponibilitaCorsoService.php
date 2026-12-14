<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use mysqli;
use RuntimeException;

class StatoDisponibilitaCorsoService
{
    private mysqli $connessione;

    private const GIORNI = [
        'lunedi' => [1, 'lunedì'],
        'martedi' => [2, 'martedì'],
        'mercoledi' => [3, 'mercoledì'],
        'giovedi' => [4, 'giovedì'],
        'venerdi' => [5, 'venerdì'],
        'sabato' => [6, 'sabato'],
        'domenica' => [7, 'domenica'],
    ];

    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * Restituisce lo stato di disponibilità di ogni istruttore.
     *
     * @param int[] $idsIstruttori
     * @return array<int, array{disponibile: bool, motivo: string}>
     */
    public function verifica(int $idCorso, array $idsIstruttori): array
    {
        $corso = (new CorsoRepository($this->connessione))
            ->trovaPerId($idCorso);

        if ($corso === null) {
            throw new RuntimeException('Corso non trovato.');
        }

        $repositoryDisponibilita =
            new DisponibilitaIstruttoreRepository($this->connessione);

        $inizio = substr($corso->getOraInizio(), 0, 5);
        $fine = substr($corso->getOraFine(), 0, 5);

        $stati = [];

        foreach ($idsIstruttori as $idIstruttore) {
            $idIstruttore = (int) $idIstruttore;

            $fasce = $repositoryDisponibilita
                ->trovaPerAccount($idIstruttore);

            $stati[$idIstruttore] = [
                'disponibile' => true,
                'motivo' => 'Disponibile',
            ];

            if ($corso->getGiorni() === []) {
                $stati[$idIstruttore] = [
                    'disponibile' => false,
                    'motivo' => 'Il corso non ha giorni programmati.',
                ];

                continue;
            }

            foreach ($corso->getGiorni() as $giorno) {
                if (!isset(self::GIORNI[$giorno])) {
                    throw new RuntimeException(
                        'Giorno del corso non valido.'
                    );
                }

                [$numeroGiorno, $nomeGiorno] = self::GIORNI[$giorno];

                // Verifica che le disponibilità coprano
                // tutto l'orario del corso.
                if (!$this->copreOrario(
                    $fasce,
                    $numeroGiorno,
                    $inizio,
                    $fine
                )) {
                    $stati[$idIstruttore] = [
                        'disponibile' => false,
                        'motivo' => "Non disponibile $nomeGiorno",
                    ];

                    break;
                }

                // Verifica eventuali altri corsi sovrapposti.
                if ($this->haConflitto(
                    $idIstruttore,
                    $idCorso,
                    $giorno,
                    $inizio,
                    $fine
                )) {
                    $stati[$idIstruttore] = [
                        'disponibile' => false,
                        'motivo' => "Già impegnato $nomeGiorno",
                    ];

                    break;
                }
            }
        }

        return $stati;
    }

    private function copreOrario(
        array $fasce,
        int $giorno,
        string $inizio,
        string $fine
    ): bool {
        $intervalli = [];

        foreach ($fasce as $fascia) {
            if ((int) $fascia['giorno_settimana'] !== $giorno) {
                continue;
            }

            $intervalli[] = [
                'inizio' => substr($fascia['ora_inizio'], 0, 5),
                'fine' => substr($fascia['ora_fine'], 0, 5),
            ];
        }

        usort(
            $intervalli,
            static fn(array $a, array $b): int =>
                strcmp($a['inizio'], $b['inizio'])
        );

        $copertoFino = $inizio;

        foreach ($intervalli as $intervallo) {
            if ($intervallo['inizio'] > $copertoFino) {
                break;
            }

            if ($intervallo['fine'] > $copertoFino) {
                $copertoFino = $intervallo['fine'];
            }

            if ($copertoFino >= $fine) {
                return true;
            }
        }

        return false;
    }

    private function haConflitto(
        int $idIstruttore,
        int $idCorso,
        string $giorno,
        string $inizio,
        string $fine
    ): bool {
        // Il giorno proviene esclusivamente
        // dall'elenco di colonne consentite.
        if (!isset(self::GIORNI[$giorno])) {
            throw new RuntimeException('Giorno non valido.');
        }

        $sql = "
            SELECT 1
            FROM corsi_istruttori ci
            JOIN corsi c ON c.id = ci.corso_id
            JOIN corsi_giorni cg ON cg.corso_id = c.id
            WHERE ci.account_id = ?
              AND ci.corso_id <> ?
              AND cg.$giorno = 1
              AND c.ora_inizio < ?
              AND c.ora_fine > ?
            LIMIT 1
        ";

        $risultato = $this->connessione->execute_query(
            $sql,
            [$idIstruttore, $idCorso, $fine, $inizio]
        );

        $conflitto = $risultato->num_rows > 0;
        $risultato->free();

        return $conflitto;
    }
}