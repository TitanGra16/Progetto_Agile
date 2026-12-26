<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Exception\ConflittoOrarioCorsoException;
use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Repository\CorsoRepository;

/**
 * Servizio per cercare, validare, aggiungere e aggiornare i corsi.
 */
class AggiuntaCorsoService
{
    private CorsoRepository $corsi;
    private ValidatoreCorso $validatore;
    private ValidatoreSala $validatoreSala;

    /**
     * Inizializza il servizio con il repository dei corsi e i validatori.
     *
     * @param CorsoRepository $corsi Repository per la gestione dei corsi.
     */
    public function __construct(CorsoRepository $corsi)
    {
        $this->corsi = $corsi;
        $this->validatore = new ValidatoreCorso();
        $this->validatoreSala = new ValidatoreSala();
    }

    /**
     * Restituisce un corso dato il suo identificativo.
     *
     * @param int $id Identificativo del corso.
     * @return ?Corso Corso trovato oppure null se inesistente.
     */
    public function trovaPerId(int $id): ?Corso
    {
        return $this->corsi->trovaPerId($id);
    }

    /**
     * Valida e salva un nuovo corso nel sistema.
     *
     * @param array $dati Dati del corso ricevuti dal modulo.
     * @return array Esito dell'operazione con messaggio ed eventuale codice del corso.
     * @throws \mysqli_sql_exception Se si verifica un errore SQL diverso dal nome duplicato.
     */
    public function aggiunge(array $dati): array
    {
        $errore = $this->validaDati($dati);
        if ($errore !== null) {
            return $errore;
        }

        try {
            $idCorso = $this->corsi->salva($dati);
        } catch (ConflittoOrarioCorsoException) {
            return [
                'esito' => 'conflitto_orario',
                'messaggio' => 'La sala è già occupata in uno dei giorni e negli orari selezionati.',
            ];
        } catch (\mysqli_sql_exception $errore) {
            if ($errore->getCode() !== 1062) {
                throw $errore;
            }

            return [
                'esito' => 'nome_duplicato',
                'messaggio' => 'Esiste già un corso con questo nome.',
            ];
        }

        return [
            'esito' => 'successo',
            'messaggio' => 'Corso aggiunto con successo.',
            'codice_corso' => $idCorso,
        ];
    }

    /**
     * Valida e aggiorna i dati di un corso esistente.
     *
     * @param int $id Identificativo del corso da aggiornare.
     * @param array $dati Nuovi dati del corso.
     * @return array Esito dell'operazione con messaggio ed eventuale codice del corso.
     * @throws \mysqli_sql_exception Se si verifica un errore SQL diverso dal nome duplicato.
     */
    public function aggiorna(int $id, array $dati): array
    {
        if ($id < 1) {
            return [
                'esito' => 'non_trovato',
                'messaggio' => 'Il corso richiesto non è stato trovato.',
            ];
        }

        $errore = $this->validaDati($dati, $id);
        if ($errore !== null) {
            return $errore;
        }

        try {
            if (!$this->corsi->aggiorna($id, $dati)) {
                return [
                    'esito' => 'non_trovato',
                    'messaggio' => 'Il corso richiesto non è stato trovato.',
                ];
            }
        } catch (ConflittoOrarioCorsoException) {
            return [
                'esito' => 'conflitto_orario',
                'messaggio' => 'La sala è già occupata in uno dei giorni e negli orari selezionati.',
            ];
        } catch (\mysqli_sql_exception $errore) {
            if ($errore->getCode() !== 1062) {
                throw $errore;
            }

            return [
                'esito' => 'nome_duplicato',
                'messaggio' => 'Esiste già un corso con questo nome.',
            ];
        }

        return [
            'esito' => 'successo',
            'messaggio' => 'Corso aggiornato con successo.',
            'codice_corso' => $id,
        ];
    }

    /**
     * Controlla la validità dei dati del corso rispetto a nome, sala, capienza e orari.
     *
     * @param array $dati Dati del corso da verificare.
     * @param ?int $idEscluso Eventuale ID del corso da escludere nel controllo del nome duplicato.
     * @return ?array Array di errore se la validazione fallisce, oppure null se i dati sono validi.
     */
    private function validaDati(array $dati, ?int $idEscluso = null): ?array
    {
        if (!$this->validatore->valida($dati)) {
            return [
                'esito' => 'dati_non_validi',
                'messaggio' => 'Controlla i dati del corso e seleziona almeno un giorno.',
            ];
        }

        $nomeEsistente = $idEscluso === null
            ? $this->corsi->esisteCorsoConNome(trim($dati['nome']))
            : $this->corsi->esisteCorsoConNomeEscluso(trim($dati['nome']), $idEscluso);
        if ($nomeEsistente) {
            return [
                'esito' => 'nome_duplicato',
                'messaggio' => 'Esiste già un corso con questo nome.',
            ];
        }

        $sala = $this->corsi->trovaSala((int) $dati['sala_id']);
        if ($sala === null) {
            return [
                'esito' => 'sala_non_valida',
                'messaggio' => 'La sala selezionata non è disponibile.',
            ];
        }

        $tipoSala = match (mb_strtolower(trim($sala['nome']))) {
            'sala pesi' => 'SALA_PESI',
            'piscina' => 'NUOTO',
            default => 'NORMALE',
        };
        if ($dati['tipo_corso'] !== $tipoSala) {
            return [
                'esito' => 'sala_non_valida',
                'messaggio' => 'La sala pesi è riservata al corso Sala Pesi e la piscina al corso Nuoto.',
            ];
        }

        if ((int) $dati['max_partecipanti'] > $sala['capienza']) {
            return [
                'esito' => 'sala_non_valida',
                'messaggio' => 'Il numero massimo di partecipanti supera la capienza della sala.',
            ];
        }

        $inizioCorso = $this->validatoreSala->orarioInSecondi(trim($dati['ora_inizio']));
        $fineCorso = $this->validatoreSala->orarioInSecondi(trim($dati['ora_fine']));
        $inizioSala = $this->validatoreSala->orarioInSecondi($sala['inizio_occupazione']);
        $fineSala = $this->validatoreSala->orarioInSecondi($sala['fine_occupazione']);

        if ($inizioCorso < $inizioSala || $fineCorso > $fineSala) {
            return [
                'esito' => 'orario_non_valido',
                'messaggio' => 'Il corso deve rientrare negli orari di occupazione della sala.',
            ];
        }

        return null;
    }
}
