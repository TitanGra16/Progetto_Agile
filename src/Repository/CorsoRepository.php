<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Repository;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Exception\ConflittoOrarioCorsoException;
use Ladythelemons\Fitslot\Service\ValidatoreCorso;
use Ladythelemons\Fitslot\DataModel\Corso;
use DateTimeImmutable;
use DateTimeZone;
use mysqli;
use Throwable;

/**
 * Gestisce la persistenza dei corsi, delle loro ricorrenze settimanali e la sincronizzazione delle lezioni future.
 */
class CorsoRepository
{
    private mysqli $connessione;
    private ?DateTimeImmutable $istanteFisso;

    /**
     * Inizializza il repository con una connessione opzionale e un istante di riferimento per i test.
     *
     * @param ?mysqli $connessione Connessione MySQL opzionale da riutilizzare.
     * @param ?DateTimeImmutable $istanteFisso Istante fisso opzionale usato al posto dell'orario corrente.
     */
    public function __construct(
        ?mysqli $connessione = null,
        ?DateTimeImmutable $istanteFisso = null
    ) {
         if ($connessione === null) {
            $connessione = Database::connetti();
        }
        $this->connessione = $connessione;
        $this->istanteFisso = $istanteFisso;
    }

    /**
     * Restituisce l'elenco di tutte le sale ordinate per nome.
     *
     * @return array Elenco delle sale disponibili.
     */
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

    /**
     * Recupera i dettagli di una sala tramite il suo ID.
     *
     * @param int $id Identificativo della sala.
     * @return ?array Dati della sala o null se non trovata.
     */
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

    /**
     * Verifica se esiste già un corso con il nome indicato.
     *
     * @param string $nome Nome del corso da verificare.
     * @return bool True se esiste già un corso con quel nome, false altrimenti.
     */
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

    /**
     * Verifica se esiste un altro corso con lo stesso nome, escludendo quello indicato.
     *
     * @param string $nome Nome del corso da verificare.
     * @param int $idCorso Identificativo del corso da escludere dal controllo.
     * @return bool True se esiste un altro corso con quel nome, false altrimenti.
     */
    public function esisteCorsoConNomeEscluso(string $nome, int $idCorso): bool
    {
        $risultato = $this->connessione->execute_query(
            'SELECT 1 FROM corsi WHERE nome = ? AND id <> ? LIMIT 1',
            [trim($nome), $idCorso]
        );
        $esiste = $risultato->num_rows > 0;
        $risultato->free();

        return $esiste;
    }

    /**
     * Salva un nuovo corso e i suoi giorni settimanali in una transazione.
     *
     * @param array $dati Dati del corso da salvare.
     * @return int Identificativo del corso creato.
     * @throws ConflittoOrarioCorsoException Se la sala è già occupata negli orari e giorni indicati.
     * @throws Throwable Se si verifica un errore durante la transazione.
     */
    public function salva(array $dati): int
    {
        $this->connessione->begin_transaction();

        try {
            $salaId = (int) $dati['sala_id'];
            $salaBloccata = $this->connessione->execute_query(
                'SELECT id FROM sale WHERE id = ? FOR UPDATE',
                [$salaId]
            );
            $salaBloccata->free();

            if ($this->haConflittoOrario($dati)) {
                throw new ConflittoOrarioCorsoException(
                    'La sala è già occupata in uno dei giorni e negli orari selezionati.'
                );
            }

            $this->connessione->execute_query(
                'INSERT INTO corsi
                    (nome, tipo_corso, descrizione, ora_inizio, ora_fine, minimo_partecipanti, max_partecipanti, sala_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    trim($dati['nome']),
                    $dati['tipo_corso'],
                    trim($dati['descrizione']),
                    trim($dati['ora_inizio']),
                    trim($dati['ora_fine']),
                    (int) $dati['minimo_partecipanti'],
                    (int) $dati['max_partecipanti'],
                    $salaId,
                ]
            );
            $idCorso = (int) $this->connessione->insert_id;

            $giorniSelezionati = $dati['giorni'];
            $valoriGiorni = array_map(
                static fn (string $giorno): int => (int) in_array($giorno, $giorniSelezionati, true),
                ValidatoreCorso::GIORNI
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

    /**
     * Aggiorna un corso esistente, i suoi giorni e le lezioni future associate.
     *
     * @param int $idCorso Identificativo del corso da aggiornare.
     * @param array $dati Nuovi dati del corso.
     * @return bool True se il corso è stato aggiornato, false se non esiste.
     * @throws ConflittoOrarioCorsoException Se la sala è già occupata negli orari e giorni indicati.
     * @throws Throwable Se si verifica un errore durante la transazione.
     */
    public function aggiorna(int $idCorso, array $dati): bool
    {
        $this->connessione->begin_transaction();

        try {
            $corsoBloccato = $this->connessione->execute_query(
                'SELECT id FROM corsi WHERE id = ? FOR UPDATE',
                [$idCorso]
            );
            $esisteCorso = $corsoBloccato->num_rows > 0;
            $corsoBloccato->free();

            if (!$esisteCorso) {
                $this->connessione->rollback();
                return false;
            }

            $salaId = (int) $dati['sala_id'];
            $salaBloccata = $this->connessione->execute_query(
                'SELECT id FROM sale WHERE id = ? FOR UPDATE',
                [$salaId]
            );
            $salaBloccata->free();

            if ($this->haConflittoOrario($dati, $idCorso)) {
                throw new ConflittoOrarioCorsoException(
                    'La sala è già occupata in uno dei giorni e negli orari selezionati.'
                );
            }

            $this->connessione->execute_query(
                'UPDATE corsi
                 SET nome = ?, tipo_corso = ?, descrizione = ?, ora_inizio = ?, ora_fine = ?,
                     minimo_partecipanti = ?, max_partecipanti = ?, sala_id = ?
                 WHERE id = ?',
                [
                    trim($dati['nome']),
                    $dati['tipo_corso'],
                    trim($dati['descrizione']),
                    trim($dati['ora_inizio']),
                    trim($dati['ora_fine']),
                    (int) $dati['minimo_partecipanti'],
                    (int) $dati['max_partecipanti'],
                    $salaId,
                    $idCorso,
                ]
            );

            $giorniSelezionati = $dati['giorni'];
            $valoriGiorni = array_map(
                static fn (string $giorno): int => (int) in_array($giorno, $giorniSelezionati, true),
                ValidatoreCorso::GIORNI
            );
            $this->connessione->execute_query(
                'INSERT INTO corsi_giorni
                    (corso_id, lunedi, martedi, mercoledi, giovedi, venerdi, sabato, domenica)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    lunedi = VALUES(lunedi),
                    martedi = VALUES(martedi),
                    mercoledi = VALUES(mercoledi),
                    giovedi = VALUES(giovedi),
                    venerdi = VALUES(venerdi),
                    sabato = VALUES(sabato),
                    domenica = VALUES(domenica)',
                [$idCorso, ...$valoriGiorni]
            );

            $this->sincronizzaLezioniFuture($idCorso, $dati);

            $this->connessione->commit();
            return true;
        } catch (Throwable $errore) {
            $this->connessione->rollback();
            throw $errore;
        }
    }

    /**
     * Aggiorna orari e sala delle lezioni future del corso ed elimina quelle non più previste.
     *
     * @param int $idCorso Identificativo del corso.
     * @param array $dati Dati aggiornati del corso.
     */
    private function sincronizzaLezioniFuture(int $idCorso, array $dati): void
    {
        $adesso = ($this->istanteFisso ?? new DateTimeImmutable(
            'now',
            new DateTimeZone('Europe/Rome')
        ))->setTimezone(new DateTimeZone('Europe/Rome'));
        $oggi = $adesso->format('Y-m-d');
        $oraCorrente = $adesso->format('H:i:s');
        $oraInizioRichiesta = trim($dati['ora_inizio']);
        $nuovoInizioGiaPassato = $oraInizioRichiesta <= $oraCorrente;

        $this->connessione->execute_query(
            'UPDATE lezioni
             SET ora_inizio = ?, ora_fine = ?, sala_id = ?
             WHERE corso_id = ?
               AND (data_lezione > ? OR (data_lezione = ? AND ora_inizio > ?))
               AND (data_lezione > ? OR (data_lezione = ? AND ? > ?))',
            [
                $oraInizioRichiesta,
                trim($dati['ora_fine']),
                (int) $dati['sala_id'],
                $idCorso,
                $oggi,
                $oggi,
                $oraCorrente,
                $oggi,
                $oggi,
                $oraInizioRichiesta,
                $oraCorrente,
            ]
        );

        if ($nuovoInizioGiaPassato) {
            // La lezione odierna non può iniziare nel passato: elimina solo quella
            // ancora da iniziare e lascia intatte quelle già iniziate.
            $this->connessione->execute_query(
                'DELETE FROM lezioni
                 WHERE corso_id = ?
                   AND data_lezione = ?
                   AND ora_inizio > ?',
                [$idCorso, $oggi, $oraCorrente]
            );
        }

        $giorniDaEliminare = [];
        foreach (ValidatoreCorso::GIORNI as $indice => $giorno) {
            if (!\in_array($giorno, $dati['giorni'], true)) {
                $giorniDaEliminare[] = $indice;
            }
        }

        if ($giorniDaEliminare === []) {
            return;
        }

        $segnaposto = implode(
            ', ',
            array_fill(0, \count($giorniDaEliminare), '?')
        );
        $this->connessione->execute_query(
            'DELETE FROM lezioni
             WHERE corso_id = ?
               AND (data_lezione > ? OR (data_lezione = ? AND ora_inizio > ?))
               AND WEEKDAY(data_lezione) IN (' . $segnaposto . ')',
            [$idCorso, $oggi, $oggi, $oraCorrente, ...$giorniDaEliminare]
        );
    }

    /**
     * Controlla se esiste un altro corso nella stessa sala con giorni e orari sovrapposti.
     *
     * @param array $dati Dati del corso da controllare.
     * @param ?int $idCorsoEscluso Eventuale ID del corso da escludere in caso di modifica.
     * @return bool True se esiste un conflitto di orario, false altrimenti.
     * @throws \InvalidArgumentException Se non è selezionato alcun giorno valido.
     */
    private function haConflittoOrario(array $dati, ?int $idCorsoEscluso = null): bool
    {
        $giorniSelezionati = array_values(array_filter(
            ValidatoreCorso::GIORNI,
            static fn (string $giorno): bool => in_array($giorno, $dati['giorni'], true)
        ));
        if ($giorniSelezionati === []) {
            throw new \InvalidArgumentException('Selezionare almeno un giorno valido per il corso.');
        }

        $condizioniGiorno = array_map(
            static fn (string $giorno): string => 'corsi_giorni.' . $giorno . ' = 1',
            $giorniSelezionati
        );
        $query = 'SELECT 1
             FROM corsi
             JOIN corsi_giorni ON corsi_giorni.corso_id = corsi.id
             WHERE corsi.sala_id = ?
               AND corsi.ora_inizio < ?
               AND corsi.ora_fine > ?
               AND (' . implode(' OR ', $condizioniGiorno) . ')';
        $parametri = [
            (int) $dati['sala_id'],
            trim($dati['ora_fine']),
            trim($dati['ora_inizio']),
        ];
        if ($idCorsoEscluso !== null) {
            $query .= ' AND corsi.id <> ?';
            $parametri[] = $idCorsoEscluso;
        }
        $risultato = $this->connessione->execute_query($query . ' LIMIT 1', $parametri);
        $conflitto = $risultato->num_rows > 0;
        $risultato->free();

        return $conflitto;
    }

    /**
     * Recupera un corso completo dei suoi giorni settimanali tramite ID.
     *
     * @param int $id Identificativo del corso.
     * @return ?Corso Oggetto Corso trovato o null se inesistente.
     */
    public function trovaPerId(int $id): ?Corso
    {
        $risultato = $this->connessione->execute_query(
            'SELECT corsi.*,
                    corsi_giorni.lunedi,
                    corsi_giorni.martedi,
                    corsi_giorni.mercoledi,
                    corsi_giorni.giovedi,
                    corsi_giorni.venerdi,
                    corsi_giorni.sabato,
                    corsi_giorni.domenica
             FROM corsi
             LEFT JOIN corsi_giorni ON corsi_giorni.corso_id = corsi.id
             WHERE corsi.id = ?',
            [$id]
        );
        $row = $risultato->fetch_assoc();
        $risultato->free();

        return $row === null ? null : $this->creaCorsoDaRiga($row);
    }

    /**
     * Restituisce tutti i corsi ordinati per nome.
     *
     * @return array Elenco di oggetti Corso.
     */
    public function trovaTutti(): array
    {
        $risultato = $this->connessione->execute_query(
            'SELECT corsi.*,
                    corsi_giorni.lunedi,
                    corsi_giorni.martedi,
                    corsi_giorni.mercoledi,
                    corsi_giorni.giovedi,
                    corsi_giorni.venerdi,
                    corsi_giorni.sabato,
                    corsi_giorni.domenica
             FROM corsi
             LEFT JOIN corsi_giorni ON corsi_giorni.corso_id = corsi.id
             ORDER BY corsi.nome'
        );
        $corsi = [];
        while ($row = $risultato->fetch_assoc()) {
            $corsi[] = $this->creaCorsoDaRiga($row);
        }
        $risultato->free();
        return $corsi;
    }

    /**
     * Costruisce un oggetto Corso a partire da una riga del database.
     *
     * @param array $row Riga restituita dalla query su corsi e corsi_giorni.
     * @return Corso Istanza del corso costruita.
     */
    private function creaCorsoDaRiga(array $row): Corso
    {
        $giorni = [];
        foreach (ValidatoreCorso::GIORNI as $giorno) {
            if ((bool) ($row[$giorno] ?? false)) {
                $giorni[] = $giorno;
            }
        }

        return new Corso(
            id: (int) $row['id'],
            nome: $row['nome'],
            tipo_corso: $row['tipo_corso'],
            descrizione: $row['descrizione'],
            ora_inizio: $row['ora_inizio'],
            ora_fine: $row['ora_fine'],
            minimo_partecipanti: (int) $row['minimo_partecipanti'],
            max_partecipanti: (int) $row['max_partecipanti'],
            sala_id: (int) $row['sala_id'],
            giorni: $giorni
        );
    }

    /**
     * Restituisce il nome di una sala a partire dal suo identificativo.
     *
     * @param int $salaId Identificativo della sala.
     * @return ?string Nome della sala o null se non trovata.
     */
    public function getSalaByID(int $salaId): ?string
    {
        $risultato = $this->connessione->execute_query(
            'SELECT nome FROM sale WHERE id = ?',
            [$salaId]
        );
        $riga = $risultato->fetch_assoc();
        $risultato->free();

        if ($riga === null) {
            return null;
        }

        return $riga['nome'];
    }
}
