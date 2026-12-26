<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

/**
 * Valida i dati necessari alla creazione o modifica di un corso.
 */
class ValidatoreCorso
{
    public const TIPI_CORSO = ['NORMALE', 'SALA_PESI', 'NUOTO'];

    public const GIORNI = [
        'lunedi',
        'martedi',
        'mercoledi',
        'giovedi',
        'venerdi',
        'sabato',
        'domenica',
    ];

    private ValidatoreSala $validatoreSala;

    /**
     * Inizializza il validatore di corso e il validatore di supporto per gli orari.
     */
    public function __construct()
    {
        $this->validatoreSala = new ValidatoreSala();
    }

    /**
     * Controlla la validità di tutti i campi di un corso.
     *
     * @param array $corso Dati del corso da validare.
     * @return bool True se tutti i campi sono validi, false altrimenti.
     */
    public function valida(array $corso): bool
    {
        if (
            !isset($corso['tipo_corso'])
            || !is_string($corso['tipo_corso'])
            || !in_array($corso['tipo_corso'], self::TIPI_CORSO, true)
        ) {
            return false;
        }

        foreach (['nome', 'descrizione', 'ora_inizio', 'ora_fine'] as $campo) {
            if (!isset($corso[$campo]) || !is_string($corso[$campo]) || trim($corso[$campo]) === '') {
                return false;
            }
        }

        if (mb_strlen(trim($corso['nome'])) > 100 || strlen(trim($corso['descrizione'])) > 65535) {
            return false;
        }

        if (
            !$this->validatoreSala->validaOrario(trim($corso['ora_inizio']))
            || !$this->validatoreSala->validaOrario(trim($corso['ora_fine']))
        ) {
            return false;
        }

        $inizioCorso = $this->validatoreSala->orarioInSecondi(trim($corso['ora_inizio']));
        $fineCorso = $this->validatoreSala->orarioInSecondi(trim($corso['ora_fine']));
        $minimo = $this->interoPositivo($corso['minimo_partecipanti'] ?? null);
        $massimo = $this->interoPositivo($corso['max_partecipanti'] ?? null);
        $salaId = $this->interoPositivo($corso['sala_id'] ?? null);

        if (
            $fineCorso <= $inizioCorso
            || $fineCorso - $inizioCorso < 3600
            || $minimo === null
            || $massimo === null
            || $minimo > $massimo
            || $salaId === null
        ) {
            return false;
        }

        $giorni = $corso['giorni'] ?? null;
        if (!is_array($giorni) || $giorni === []) {
            return false;
        }

        foreach ($giorni as $giorno) {
            if (!is_string($giorno) || !in_array($giorno, self::GIORNI, true)) {
                return false;
            }
        }

        return count(array_unique($giorni)) === count($giorni);
    }

    /**
     * Converte un valore in intero positivo se valido.
     *
     * @param mixed $valore Valore da controllare.
     * @return ?int Intero positivo oppure null se non valido.
     */
    private function interoPositivo(mixed $valore): ?int
    {
        if (
            !(is_int($valore) || (is_string($valore) && ctype_digit($valore)))
            || (int) $valore <= 0
        ) {
            return null;
        }

        return (int) $valore;
    }
}
