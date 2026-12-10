<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\TokenCsrf;
use Throwable;

class RegistrazioneAutonomaController
{
    private ?RegistrazioneIscrittoService $servizio;

    public function __construct(?RegistrazioneIscrittoService $servizio = null)
    {
        $this->servizio = $servizio;
    }

    public function gestisciRichiesta(string $metodo, array $richiesta, array &$sessione): array
    {
        $token = TokenCsrf::genera($sessione, 'token_registrazione_autonoma');
        $datiVuoti = [
            'nome' => '',
            'cognome' => '',
            'data_nascita' => '',
            'recapito' => '',
            'email' => '',
        ];
        $pagina = [
            'esito' => 'iniziale',
            'messaggio' => '',
            'codice_iscritto' => null,
            'dati' => $datiVuoti,
            'token' => $token,
        ];

        if ($metodo !== 'POST') {
            return $pagina;
        }

        if (!TokenCsrf::valida($sessione, 'token_registrazione_autonoma', $richiesta['token'] ?? null)) {
            $pagina['esito'] = 'errore';
            $pagina['messaggio'] = 'Il modulo è scaduto o non valido. Controlla i dati e riprova.';
            return $pagina;
        }

        foreach (array_keys($datiVuoti) as $campo) {
            $valore = $richiesta[$campo] ?? '';
            if (!is_string($valore)) {
                $pagina['esito'] = 'dati_non_validi';
                $pagina['messaggio'] = 'I campi devono contenere testo.';
                return $pagina;
            }
            $pagina['dati'][$campo] = trim($valore);
        }

        try {
            if ($this->servizio === null) {
                $this->servizio = new RegistrazioneIscrittoService(new UtenteRepository());
            }

            $dati = $pagina['dati'];
            $risultato = $this->servizio->registra(
                $dati,
                false
            );
        } catch (Throwable $errore) {
            $pagina['esito'] = 'errore';
            $pagina['messaggio'] = 'Non è stato possibile completare la registrazione. Riprova più tardi.';
            return $pagina;
        }

        return array_replace($pagina, $risultato);
    }
}