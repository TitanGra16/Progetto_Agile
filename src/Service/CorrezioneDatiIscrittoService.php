<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Repository\UtenteRepository;
use mysqli_sql_exception;

/**
 * Servizio per validare e aggiornare i dati anagrafici di un iscritto.
 */
class CorrezioneDatiIscrittoService
{
    private ValidatoreIscritto $validatore;

    /**
     * Inizializza il servizio con il repository degli utenti e il validatore anagrafico.
     *
     * @param UtenteRepository $utenti Repository degli utenti.
     */
    public function __construct(private UtenteRepository $utenti)
    {
        $this->validatore = new ValidatoreIscritto();
    }

    /**
     * Corregge i dati anagrafici di un iscritto esistente.
     *
     * @param array<string, mixed> $dati
     * @return array{esito:string, messaggio:string}
     */
    public function correggi(int $idIscritto, array $dati): array
    {
        if ($idIscritto <= 0) {
            return [
                'esito' => 'non_trovato',
                'messaggio' => 'Iscritto non trovato.',
            ];
        }

        // Accettiamo soltanto i cinque campi anagrafici previsti.
        $campi = [
            'nome',
            'cognome',
            'data_nascita',
            'recapito',
            'email',
        ];

        $datiPuliti = [];

        foreach ($campi as $campo) {
            if (!isset($dati[$campo]) || !is_string($dati[$campo])) {
                return [
                    'esito' => 'dati_non_validi',
                    'messaggio' => 'I dati inseriti sono mancanti o non validi.',
                ];
            }

            $datiPuliti[$campo] = trim($dati[$campo]);
        }

        // Riutilizziamo le regole della registrazione iscritti.
        if (!$this->validatore->validaIscritto($datiPuliti)) {
            return [
                'esito' => 'dati_non_validi',
                'messaggio' => 'Controlla i dati inseriti e riprova.',
            ];
        }

        // Applichiamo le stesse regole della UE-56 al recapito telefonico.
        $numero = str_replace(
            [' ', '-', '(', ')'],
            '',
            $datiPuliti['recapito']
        );

        if (preg_match('/^(?:\+39)?[0-9]{10}$/D', $numero) !== 1) {
            return [
                'esito' => 'dati_non_validi',
                'messaggio' => 'Inserisci un numero di 10 cifre, con prefisso +39 facoltativo.',
            ];
        }

        // Verifichiamo che l'iscritto esista realmente.
        $iscritto = $this->utenti->trovaAnagraficaIscrittoPerId(
            $idIscritto
        );

        if ($iscritto === null) {
            return [
                'esito' => 'non_trovato',
                'messaggio' => 'Iscritto non trovato.',
            ];
        }

        // L'email può appartenere all'iscritto stesso,
        // ma non a un altro utente.
        $utenteConEmail = $this->utenti->trovaPerEmail(
            $datiPuliti['email']
        );

        if (
            $utenteConEmail !== null
            && (int) $utenteConEmail['id'] !== $idIscritto
        ) {
            return [
                'esito' => 'email_duplicata',
                'messaggio' => 'Questa email è già associata a un altro utente.',
            ];
        }

        // Salviamo le modifiche.
        try {
            $this->utenti->aggiornaAnagraficaIscritto(
                $idIscritto,
                $datiPuliti
            );
        } catch (mysqli_sql_exception $errore) {
            // Protezione anche in caso di modifiche concorrenti.
            if ($errore->getCode() === 1062) {
                return [
                    'esito' => 'email_duplicata',
                    'messaggio' => 'Questa email è già associata a un altro utente.',
                ];
            }

            throw $errore;
        }

        return [
            'esito' => 'ok',
            'messaggio' => 'Dati dell\'iscritto aggiornati correttamente.',
        ];
    }
}
