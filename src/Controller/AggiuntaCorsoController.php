<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Service\AggiuntaCorsoService;
use Ladythelemons\Fitslot\Service\ValidatoreCorso;
use Throwable;

/** Gestisce il modulo di inserimento e modifica dei corsi. */
class AggiuntaCorsoController
{
    private ?AggiuntaCorsoService $servizio;
    private ValidatoreCorso $validatore;

    /**
     * Inizializza il controller con il servizio corsi opzionale e il validatore.
     *
     * @param ?AggiuntaCorsoService $servizio Servizio per salvare o caricare i corsi.
     */
    public function __construct(?AggiuntaCorsoService $servizio = null)
    {
        $this->servizio = $servizio;
        $this->validatore = new ValidatoreCorso();
    }

    /**
     * Gestisce le richieste GET e POST per aggiungere o modificare un corso.
     *
     * @param string $metodo Metodo HTTP della richiesta.
     * @param array $richiesta Dati inviati nella richiesta.
     * @return array Stato, messaggi e dati del form da mostrare nella pagina.
     */
    public function gestisciRichiesta(string $metodo, array $richiesta): array
    {
        $datiVuoti = [
            'nome' => '',
            'tipo_corso' => 'NORMALE',
            'descrizione' => '',
            'ora_inizio' => '',
            'ora_fine' => '',
            'minimo_partecipanti' => '',
            'max_partecipanti' => '',
            'sala_id' => '',
            'giorni' => [],
        ];
        $pagina = [
            'esito' => 'iniziale',
            'messaggio' => '',
            'codice_corso' => null,
            'id_corso' => null,
            'dati' => $datiVuoti,
        ];

        $idCorso = null;
        if (array_key_exists('id', $richiesta)) {
            $idRichiesto = $richiesta['id'];
            if (
                !(is_string($idRichiesto) || is_int($idRichiesto))
                || ($idValidato = filter_var(
                    $idRichiesto,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                )) === false
            ) {
                $pagina['esito'] = 'id_non_valido';
                $pagina['messaggio'] = 'L’identificativo del corso non è valido.';
                return $pagina;
            }
            $idCorso = (int) $idValidato;
            $pagina['id_corso'] = $idCorso;
        }

        if ($metodo !== 'POST') {
            if ($idCorso !== null) {
                $corso = $this->servizio()->trovaPerId($idCorso);
                if ($corso === null) {
                    $pagina['esito'] = 'non_trovato';
                    $pagina['messaggio'] = 'Il corso richiesto non è stato trovato.';
                    return $pagina;
                }

                $pagina['dati'] = [
                    'nome' => $corso->getNome(),
                    'tipo_corso' => $corso->getTipoCorso(),
                    'descrizione' => $corso->getDescrizione(),
                    'ora_inizio' => $corso->getOraInizio(),
                    'ora_fine' => $corso->getOraFine(),
                    'minimo_partecipanti' => (string) $corso->getMinimoPartecipanti(),
                    'max_partecipanti' => (string) $corso->getMaxPartecipanti(),
                    'sala_id' => (string) $corso->getSalaId(),
                    'giorni' => $corso->getGiorni(),
                ];
            }
            return $pagina;
        }

        foreach (['nome', 'tipo_corso', 'descrizione', 'ora_inizio', 'ora_fine', 'minimo_partecipanti', 'max_partecipanti', 'sala_id'] as $campo) {
            if (!isset($richiesta[$campo]) || !is_string($richiesta[$campo])) {
                return $this->richiestaNonValida($pagina);
            }
            $pagina['dati'][$campo] = trim($richiesta[$campo]);
        }

        $giorni = $richiesta['giorni'] ?? [];
        if (!is_array($giorni)) {
            return $this->richiestaNonValida($pagina);
        }
        $pagina['dati']['giorni'] = $giorni;

        if (!$this->validatore->valida($pagina['dati'])) {
            return $this->richiestaNonValida($pagina);
        }

        try {
            $risultato = $idCorso === null
                ? $this->servizio()->aggiunge($pagina['dati'])
                : $this->servizio()->aggiorna($idCorso, $pagina['dati']);
        } catch (Throwable $errore) {
            $pagina['esito'] = 'errore';
            $pagina['messaggio'] = 'Non è stato possibile salvare il corso. Riprova più tardi o avvisa il responsabile.';
            return $pagina;
        }

        $pagina['esito'] = $risultato['esito'];
        $pagina['messaggio'] = $risultato['messaggio'];
        $pagina['codice_corso'] = $risultato['codice_corso'] ?? null;

        if ($risultato['esito'] === 'successo' && $idCorso === null) {
            $pagina['dati'] = $datiVuoti;
        }

        return $pagina;
    }

    /**
     * Restituisce il servizio di gestione corsi, creandolo alla prima chiamata se non fornito.
     *
     * @return AggiuntaCorsoService Istanza del servizio corsi.
     */
    private function servizio(): AggiuntaCorsoService
    {
        return $this->servizio ??= new AggiuntaCorsoService(new CorsoRepository());
    }

    /**
     * Imposta nella pagina l'esito e il messaggio per dati del corso non validi.
     *
     * @param array $pagina Dati correnti della pagina.
     * @return array Dati della pagina aggiornati con l'errore di validazione.
     */
    private function richiestaNonValida(array $pagina): array
    {
        $pagina['esito'] = 'dati_non_validi';
        $pagina['messaggio'] = 'Controlla i dati del corso e seleziona almeno un giorno.';
        return $pagina;
    }
}
