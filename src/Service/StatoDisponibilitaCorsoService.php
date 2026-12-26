<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use mysqli;
use RuntimeException;

/**
 * Verifica la disponibilità degli istruttori rispetto ai giorni e agli orari di un corso.
 */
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

    /**
     * Inizializza il servizio con la connessione al database.
     *
     * @param ?mysqli $connessione Connessione al database opzionale.
     */
    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    /**
     * Restituisce lo stato di disponibilità di ogni istruttore per il corso indicato.
     *
     * @param int $idCorso ID del corso da verificare.
     * @param array $idsIstruttori Elenco degli ID degli istruttori.
     * @return array Stato di disponibilità e motivo per ogni istruttore.
     * @throws RuntimeException Se il corso non esiste o contiene un giorno non valido.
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

    /**
     * Controlla se le fasce di disponibilità coprono l'intero orario richiesto in un giorno.
     *
     * @param array $fasce Fasce di disponibilità dell'istruttore.
     * @param int $giorno Numero del giorno della settimana (1-7).
     * @param string $inizio Ora di inizio nel formato HH:MM.
     * @param string $fine Ora di fine nel formato HH:MM.
     * @return bool True se l'orario è completamente coperto, false altrimenti.
     */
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

    /**
     * Verifica se l'istruttore ha un altro corso sovrapposto nello stesso giorno e orario.
     *
     * @param int $idIstruttore ID dell'account istruttore.
     * @param int $idCorso ID del corso corrente da escludere dal controllo.
     * @param string $giorno Nome del giorno della settimana.
     * @param string $inizio Ora di inizio nel formato HH:MM.
     * @param string $fine Ora di fine nel formato HH:MM.
     * @return bool True se esiste un conflitto di orario, false altrimenti.
     * @throws RuntimeException Se il nome del giorno non è valido.
     */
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