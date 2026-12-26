<?php

namespace Ladythelemons\Fitslot\DataModel;

use InvalidArgumentException;

/** Rappresenta un corso con orari, limiti di partecipanti, sala e giorni di svolgimento. */
class Corso {
    private $id;
    private $nome;
    private $tipo_corso;
    private $descrizione;
    private $ora_inizio;
    private $ora_fine;
    private $minimo_partecipanti;
    private $max_partecipanti;
    private $sala_id;
    private $giorni;
    
    /**
     * Crea una nuova istanza di Corso validando i limiti di partecipanti.
     *
     * @param ?int $id Identificativo del corso.
     * @param string $nome Nome del corso.
     * @param string $tipo_corso Tipologia del corso.
     * @param string $descrizione Descrizione del corso.
     * @param string $ora_inizio Orario di inizio del corso.
     * @param string $ora_fine Orario di fine del corso.
     * @param int $minimo_partecipanti Numero minimo di partecipanti.
     * @param int $max_partecipanti Numero massimo di partecipanti.
     * @param int $sala_id Identificativo della sala assegnata.
     * @param array $giorni Giorni della settimana in cui si svolge il corso.
     * @throws InvalidArgumentException Se i limiti di partecipanti non sono validi.
     */
    public function __construct($id, $nome, $tipo_corso, $descrizione, $ora_inizio, $ora_fine, $minimo_partecipanti, $max_partecipanti, $sala_id, array $giorni = []) {
        // Validazione dei parametri
        if (!is_int($minimo_partecipanti) || $minimo_partecipanti < 0) {
            throw new InvalidArgumentException("Il numero minimo di partecipanti deve essere un intero non negativo.");
        }
        if (!is_int($max_partecipanti) || $max_partecipanti <= 0) {
            throw new InvalidArgumentException("Il numero massimo di partecipanti deve essere un intero positivo.");
        }
        if ($minimo_partecipanti > $max_partecipanti) {
            throw new InvalidArgumentException("Il numero minimo di partecipanti non può essere maggiore del numero massimo.");
        }

        $this->id = $id;
        $this->nome = $nome;
        $this->tipo_corso = $tipo_corso;
        $this->descrizione = $descrizione;
        $this->ora_inizio = $ora_inizio;
        $this->ora_fine = $ora_fine;
        $this->minimo_partecipanti = $minimo_partecipanti;
        $this->max_partecipanti = $max_partecipanti;
        $this->sala_id = $sala_id;
        $this->giorni = $giorni;
    }

    /**
     * Restituisce l'identificativo del corso.
     *
     * @return ?int Identificativo del corso.
     */
    public function getId() {
        return $this->id;
    }

    /**
     * Restituisce il nome del corso.
     *
     * @return string Nome del corso.
     */
    public function getNome() {
        return $this->nome;
    }

    /**
     * Restituisce la tipologia del corso.
     *
     * @return string Tipologia del corso.
     */
    public function getTipoCorso() {
        return $this->tipo_corso;
    }

    /**
     * Restituisce la descrizione del corso.
     *
     * @return string Descrizione del corso.
     */
    public function getDescrizione() {
        return $this->descrizione;
    }

    /**
     * Restituisce l'orario di inizio del corso.
     *
     * @return string Orario di inizio.
     */
    public function getOraInizio() {
        return $this->ora_inizio;
    }

    /**
     * Restituisce l'orario di fine del corso.
     *
     * @return string Orario di fine.
     */
    public function getOraFine() {
        return $this->ora_fine;
    }

    /**
     * Restituisce il numero minimo di partecipanti.
     *
     * @return int Numero minimo di partecipanti.
     */
    public function getMinimoPartecipanti() {
        return $this->minimo_partecipanti;
    }

    /**
     * Restituisce il numero massimo di partecipanti.
     *
     * @return int Numero massimo di partecipanti.
     */
    public function getMaxPartecipanti() {
        return $this->max_partecipanti;
    }

    /**
     * Restituisce l'identificativo della sala assegnata.
     *
     * @return int Identificativo della sala.
     */
    public function getSalaId() {
        return $this->sala_id;
    }

    /**
     * Restituisce i giorni della settimana in cui si svolge il corso.
     *
     * @return array Elenco dei giorni del corso.
     */
    public function getGiorni(): array {
        return $this->giorni;
    }
}