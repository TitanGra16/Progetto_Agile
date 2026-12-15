<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;
use mysqli;
use Throwable;

class LezioniRepository
{
    private mysqli $connessione;

    public function __construct(?mysqli $connessione = null)
    {
        $this->connessione = $connessione ?? Database::connetti();
    }

    public function generaIntervallo(
        DateTimeImmutable $inizio,
        DateTimeImmutable $fine
    ): void {
        $inizio = $inizio->setTime(0, 0);
        $fine = $fine->setTime(0, 0);

        if ($fine < $inizio) {
            throw new InvalidArgumentException(
                'La data iniziale deve essere precedente o uguale alla data finale.'
            );
        }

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
                 ORDER BY corsi.id'
            );

            $corsi = [];
            while (($corso = $risultato->fetch_assoc()) !== null) {
                $corsi[] = $corso;
            }
            $risultato->free();

            for (
                $data = $inizio;
                $data <= $fine;
                $data = $data->modify('+1 day')
            ) {
                $giorno = $giorniSettimana[(int) $data->format('N')];

                foreach ($corsi as $corso) {
                    if (!(bool) $corso[$giorno]) {
                        continue;
                    }

                    $this->connessione->execute_query(
                        'INSERT INTO lezioni
                            (corso_id, data_lezione, ora_inizio, ora_fine, sala_id)
                         VALUES (?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE id = id',
                        [
                            (int) $corso['id'],
                            $data->format('Y-m-d'),
                            $corso['ora_inizio'],
                            $corso['ora_fine'],
                            (int) $corso['sala_id'],
                        ]
                    );
                }
            }

            $this->connessione->commit();
        } catch (Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     corso_id: int,
     *     data_lezione: string,
     *     ora_inizio: string,
     *     ora_fine: string,
     *     corso_nome: string,
     *     descrizione: string,
     *     tipo_corso: string,
     *     sala_nome: string
     * }>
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