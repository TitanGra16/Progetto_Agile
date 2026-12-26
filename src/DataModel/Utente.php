<?php
namespace Ladythelemons\Fitslot\DataModel;

/** Rappresenta l'anagrafica dell'iscritto e l'eventuale email di contatto. */
class Utente {
    private $id;
    private $nome;
    private $cognome;
    private $data_nascita;
    private $recapito;
    private $email;
    /**
     * Crea una nuova istanza di Utente con i dati anagrafici e di contatto.
     *
     * @param ?int $id Identificativo dell'utente.
     * @param string $nome Nome dell'utente.
     * @param string $cognome Cognome dell'utente.
     * @param string $data_nascita Data di nascita dell'utente.
     * @param string $recapito Recapito telefonico o altro contatto.
     * @param ?string $email Indirizzo email dell'utente, se presente.
     */
    public function __construct($id, $nome, $cognome, $data_nascita, $recapito, $email = null) {
        $this->id = $id;
        $this->nome = $nome;
        $this->cognome = $cognome;
        $this->data_nascita = $data_nascita;
        $this->recapito = $recapito;
        $this->email = $email;
    }

    /**
     * Restituisce l'identificativo dell'utente.
     *
     * @return ?int Identificativo dell'utente.
     */
    public function getId() {
        return $this->id;
    }

    /**
     * Restituisce il nome dell'utente.
     *
     * @return string Nome dell'utente.
     */
    public function getNome() {
        return $this->nome;
    }

    /**
     * Restituisce la data di nascita dell'utente.
     *
     * @return string Data di nascita dell'utente.
     */
    public function getDataNascita() {
        return $this->data_nascita;
    }

    /**
     * Restituisce il cognome dell'utente.
     *
     * @return string Cognome dell'utente.
     */
    public function getCognome() {
        return $this->cognome;
    }

    /**
     * Restituisce l'indirizzo email dell'utente.
     *
     * @return ?string Indirizzo email, oppure null se assente.
     */
    public function getEmail() {
        return $this->email;
    }

    /**
     * Restituisce il recapito dell'utente.
     *
     * @return string Recapito dell'utente.
     */
    public function getRecapito() {
        return $this->recapito;
    }

}
