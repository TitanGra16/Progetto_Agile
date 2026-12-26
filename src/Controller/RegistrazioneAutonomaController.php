<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;
use Ladythelemons\Fitslot\Service\GeneratoreTokenAttivazione;
use Ladythelemons\Fitslot\Service\InvioEmailAttivazione;
use Ladythelemons\Fitslot\Service\RegistrazioneIscrittoService;
use Ladythelemons\Fitslot\Service\ServizioAttivazioneAccount;
use Ladythelemons\Fitslot\Service\TokenCsrf;
use Throwable;

/** Gestisce la registrazione autonoma di un nuovo iscritto e l'invio del link di attivazione. */
class RegistrazioneAutonomaController
{
    private ?RegistrazioneIscrittoService $servizio;
    private ?ServizioAttivazioneAccount $servizioAttivazione;

    /**
     * Inizializza il controller con i servizi opzionali di registrazione e attivazione account.
     *
     * @param ?RegistrazioneIscrittoService $servizio Servizio per registrare l'iscritto.
     * @param ?ServizioAttivazioneAccount $servizioAttivazione Servizio per inviare l'attivazione account.
     */
    public function __construct(
        ?RegistrazioneIscrittoService $servizio = null,
        ?ServizioAttivazioneAccount $servizioAttivazione = null
    ) {
        $this->servizio = $servizio;
        $this->servizioAttivazione = $servizioAttivazione;
    }

    /**
     * Gestisce la registrazione autonoma controllando il token CSRF e avviando l'attivazione via email.
     *
     * @param string $metodo Metodo HTTP della richiesta.
     * @param array $richiesta Dati inviati dal form di registrazione.
     * @param array $sessione Dati della sessione corrente, aggiornati per riferimento.
     * @return array Esito, messaggi, token CSRF, dati del form e stato dell'attivazione.
     */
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
            'attivazione' => null,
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
            error_log($errore->getMessage());
            $pagina['esito'] = 'errore';
            $pagina['messaggio'] = 'Non è stato possibile completare la registrazione. Riprova più tardi.';
            return $pagina;
        }

        if ($risultato['esito'] === 'possibile_duplicato') {
            $risultato['messaggio'] = 'I dati potrebbero corrispondere a un profilo esistente. Non è stata completata la registrazione.';
        }

        if ($risultato['esito'] === 'registrato') {
            try {
                if ($this->servizioAttivazione === null) {
                    $this->servizioAttivazione = new ServizioAttivazioneAccount(
                        new AccountRepository(),
                        new GeneratoreTokenAttivazione(),
                        24,
                        new UtenteRepository(),
                        new InvioEmailAttivazione()
                    );
                }

                $attivazione = $this->servizioAttivazione->richiediPerEmail($dati['email']);
                $pagina['attivazione'] = [
                    'esito' => $attivazione['esito'],
                    'messaggio' => $attivazione['esito'] === 'inviata'
                        ? 'Ti abbiamo inviato un link per attivare l’account e impostare la password.'
                        : 'Il profilo è stato creato, ma non è stato possibile inviare il link di attivazione. Puoi richiederne uno nuovo.',
                ];
            } catch (Throwable $errore) {
                error_log($errore->getMessage());
                $pagina['attivazione'] = [
                    'esito' => 'errore',
                    'messaggio' => 'Il profilo è stato creato, ma non è stato possibile inviare il link di attivazione. Puoi richiederne uno nuovo.',
                ];
            }
        }

        return array_replace($pagina, $risultato);
    }
}