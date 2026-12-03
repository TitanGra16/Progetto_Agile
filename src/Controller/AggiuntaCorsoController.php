<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Service\AggiuntaCorsoService;
use Ladythelemons\Fitslot\Service\ValidatoreCorso;
use Throwable;

class AggiuntaCorsoController
{
    private ?AggiuntaCorsoService $servizio;
    private ValidatoreCorso $validatore;

    public function __construct(?AggiuntaCorsoService $servizio = null)
    {
        $this->servizio = $servizio;
        $this->validatore = new ValidatoreCorso();
    }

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
            'dati' => $datiVuoti,
        ];

        if ($metodo !== 'POST') {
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
            $this->servizio ??= new AggiuntaCorsoService(new CorsoRepository());
            $risultato = $this->servizio->aggiunge($pagina['dati']);
        } catch (Throwable $errore) {
            $pagina['esito'] = 'errore';
            $pagina['messaggio'] = 'Non è stato possibile aggiungere il corso. Riprova più tardi o avvisa il responsabile.';
            return $pagina;
        }

        $pagina['esito'] = $risultato['esito'];
        $pagina['messaggio'] = $risultato['messaggio'];
        $pagina['codice_corso'] = $risultato['codice_corso'] ?? null;

        if ($risultato['esito'] === 'successo') {
            $pagina['dati'] = $datiVuoti;
        }

        return $pagina;
    }

    private function richiestaNonValida(array $pagina): array
    {
        $pagina['esito'] = 'dati_non_validi';
        $pagina['messaggio'] = 'Controlla i dati del corso e seleziona almeno un giorno.';
        return $pagina;
    }
}
