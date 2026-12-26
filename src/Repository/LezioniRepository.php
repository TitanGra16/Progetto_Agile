<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use mysqli;
use Throwable;

/**
 * Gestisce la generazione e la consultazione del calendario delle lezioni.
 */
class LezioniRepository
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
     * Genera nel database le lezioni future mancanti per tutti i corsi nell'intervallo indicato.
     *
     * @param DateTimeImmutable $inizio Data e ora di inizio dell'intervallo.
     * @param DateTimeImmutable $fine Data e ora di fine dell'intervallo.
     * @throws InvalidArgumentException Se la fine precede l'inizio.
     * @throws Throwable Se si verifica un errore durante la transazione.
     */
    public function generaLezioniFuture(
        DateTimeImmutable $inizio,
        DateTimeImmutable $fine
    ): void {
        $fusoOrario = new DateTimeZone('Europe/Rome');
        $inizio = $inizio->setTimezone($fusoOrario);
        $fine = $fine->setTimezone($fusoOrario);

        if ($fine < $inizio) {
            throw new InvalidArgumentException(
                'L’inizio della generazione deve precedere o coincidere con la fine.'
            );
        }

        $inizioGiorno = $inizio->setTime(0, 0);
        $fineGiorno = $fine->setTime(0, 0);
        $giorniSettimana = [
            1 => 'lunedi',
            2 => 'martedi',
            3 => 'mercoledi',
            4 => 'giovedi',
            5 => 'venerdi',
            6 => 'sabato',
            7 => 'domenica',
        ];

        $this->connessione->begin_transaction();

        try {
            // Stesso ordine di blocco di CorsoRepository::aggiorna(): prima i corsi,
            // ordinati per id. Il lock resta attivo fino all'inserimento delle lezioni.
            $corsiBloccati = $this->connessione->execute_query(
                'SELECT id FROM corsi ORDER BY id FOR UPDATE'
            );
            while ($corsiBloccati->fetch_assoc() !== null) {
                // Consuma tutte le righe per acquisire i lock prima di leggere la ricorrenza.
            }
            $corsiBloccati->free();

            $risultato = $this->connessione->execute_query(
                'SELECT corsi.id,
                        corsi.ora_inizio,
                        corsi.ora_fine,
                        corsi.sala_id,
                        corsi_giorni.lunedi,
                        corsi_giorni.martedi,
                        corsi_giorni.mercoledi,
                        corsi_giorni.giovedi,
                        corsi_giorni.venerdi,
                        corsi_giorni.sabato,
                        corsi_giorni.domenica
                 FROM corsi
                 JOIN corsi_giorni ON corsi_giorni.corso_id = corsi.id
                 ORDER BY corsi.id
                 FOR UPDATE'
            );

            $corsi = [];
            while (($corso = $risultato->fetch_assoc()) !== null) {
                $corsi[] = $corso;
            }
            $risultato->free();

            $lezioniEsistenti = $this->connessione->execute_query(
                'SELECT corso_id, data_lezione
                 FROM lezioni
                 WHERE data_lezione BETWEEN ? AND ?',
                [
                    $inizioGiorno->format('Y-m-d'),
                    $fineGiorno->format('Y-m-d'),
                ]
            );
            $occorrenzeEsistenti = [];
            while (($lezione = $lezioniEsistenti->fetch_assoc()) !== null) {
                $occorrenzeEsistenti[
                    (int) $lezione['corso_id'] . '|' . $lezione['data_lezione']
                ] = true;
            }
            $lezioniEsistenti->free();

            $inserimenti = [];
            for (
                $data = $inizioGiorno;
                $data <= $fineGiorno;
                $data = $data->modify('+1 day')
            ) {
                $giorno = $giorniSettimana[(int) $data->format('N')];

                foreach ($corsi as $corso) {
                    if (!(bool) $corso[$giorno]) {
                        continue;
                    }

                    $dataLezione = $data->format('Y-m-d');
                    $oraInizio = (string) $corso['ora_inizio'];
                    if (
                        ($dataLezione === $inizio->format('Y-m-d')
                            && $oraInizio <= $inizio->format('H:i:s'))
                        || ($dataLezione === $fine->format('Y-m-d')
                            && $oraInizio > $fine->format('H:i:s'))
                    ) {
                        continue;
                    }

                    $chiaveOccorrenza = (int) $corso['id'] . '|' . $dataLezione;
                    if (isset($occorrenzeEsistenti[$chiaveOccorrenza])) {
                        continue;
                    }

                    $inserimenti[] = [
                        (int) $corso['id'],
                        $dataLezione,
                        $oraInizio,
                        (string) $corso['ora_fine'],
                        (int) $corso['sala_id'],
                    ];
                }
            }

            foreach (array_chunk($inserimenti, 250) as $blocco) {
                $valori = implode(', ', array_fill(0, count($blocco), '(?, ?, ?, ?, ?)'));
                $parametri = array_merge(...$blocco);
                $this->connessione->execute_query(
                    'INSERT INTO lezioni
                        (corso_id, data_lezione, ora_inizio, ora_fine, sala_id)
                     VALUES ' . $valori . '
                     ON DUPLICATE KEY UPDATE id = id',
                    $parametri
                );
            }

            $this->connessione->commit();
        } catch (Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }

    /**
     * Restituisce le lezioni programmate nell'intervallo di date indicato.
     * La data, gli orari e la sala_id sono salvati sulla lezione; nome, descrizione,
     * tipo di corso e nome della sala provengono invece dal catalogo corrente.
     *
     * @param DateTimeImmutable $inizio Data iniziale dell'intervallo.
     * @param DateTimeImmutable $fine Data finale dell'intervallo.
     * @return array Elenco delle lezioni ordinate per data, orario e nome del corso.
     * @throws InvalidArgumentException Se la data finale precede quella iniziale.
     */
    public function elencaIntervallo(
        DateTimeImmutable $inizio,
        DateTimeImmutable $fine
    ): array {
        $inizio = $inizio->setTime(0, 0);
        $fine = $fine->setTime(0, 0);

        if ($fine < $inizio) {
            throw new InvalidArgumentException(
                'La data iniziale deve essere precedente o uguale alla data finale.'
            );
        }

        $risultato = $this->connessione->execute_query(
            'SELECT lezioni.id,
                    lezioni.corso_id,
                    lezioni.data_lezione,
                    lezioni.ora_inizio,
                    lezioni.ora_fine,
                    corsi.nome AS corso_nome,
                    corsi.descrizione,
                    corsi.tipo_corso,
                    sale.nome AS sala_nome
             FROM lezioni
             JOIN corsi ON corsi.id = lezioni.corso_id
             JOIN sale ON sale.id = lezioni.sala_id
             WHERE lezioni.data_lezione BETWEEN ? AND ?
             ORDER BY lezioni.data_lezione, lezioni.ora_inizio, corsi.nome',
            [
                $inizio->format('Y-m-d'),
                $fine->format('Y-m-d'),
            ]
        );

        $lezioni = [];
        while (($riga = $risultato->fetch_assoc()) !== null) {
            $lezioni[] = [
                'id' => (int) $riga['id'],
                'corso_id' => (int) $riga['corso_id'],
                'data_lezione' => $riga['data_lezione'],
                'ora_inizio' => $riga['ora_inizio'],
                'ora_fine' => $riga['ora_fine'],
                'corso_nome' => $riga['corso_nome'],
                'descrizione' => $riga['descrizione'],
                'tipo_corso' => $riga['tipo_corso'],
                'sala_nome' => $riga['sala_nome'],
            ];
        }
        $risultato->free();

        return $lezioni;
    }

}
