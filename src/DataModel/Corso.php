<?php

namespace Ladythelemons\Fitslot\DataModel;

use InvalidArgumentException;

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

    public function getId() {
        return $this->id;
    }

    public function getNome() {
        return $this->nome;
    }

    public function getTipoCorso() {
        return $this->tipo_corso;
    }

    public function getDescrizione() {
        return $this->descrizione;
    }

    public function getOraInizio() {
        return $this->ora_inizio;
    }

    public function getOraFine() {
        return $this->ora_fine;
    }

    public function getMinimoPartecipanti() {
        return $this->minimo_partecipanti;
    }

    public function getMaxPartecipanti() {
        return $this->max_partecipanti;
    }

    public function getSalaId() {
        return $this->sala_id;
    }

    public function getGiorni(): array {
        return $this->giorni;
    }
}