<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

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

    public function __construct()
    {
        $this->validatoreSala = new ValidatoreSala();
    }

    public function valida(array $corso): bool
    {
        if (
            !isset($corso['tipo_corso'])
            || !is_string($corso['tipo_corso'])
            || !in_array($corso['tipo_corso'], self::TIPI_CORSO, true)
        ) {
            return false;
        }

        foreach (['nome', 'descrizione', 'ora_inizio'] as $campo) {
            if (!isset($corso[$campo]) || !is_string($corso[$campo]) || trim($corso[$campo]) === '') {
                return false;
            }
        }

        if (mb_strlen(trim($corso['nome'])) > 100 || strlen(trim($corso['descrizione'])) > 65535) {
            return false;
        }

        if (!$this->validatoreSala->validaOrario(trim($corso['ora_inizio']))) {
            return false;
        }

        $durata = $this->interoPositivo($corso['durata'] ?? null);
        $minimo = $this->interoPositivo($corso['minimo_partecipanti'] ?? null);
        $massimo = $this->interoPositivo($corso['max_partecipanti'] ?? null);
        $salaId = $this->interoPositivo($corso['sala_id'] ?? null);

        if (
            $durata === null
            || $durata < 60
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

    private function interoPositivo(mixed $valore): ?int
    {
        if (is_int($valore)) {
            return $valore > 0 && $valore <= 4294967295 ? $valore : null;
        }

        if (!is_string($valore) || !ctype_digit($valore)) {
            return null;
        }

        $normalizzato = ltrim($valore, '0');
        if ($normalizzato === '') {
            return null;
        }

        if (strlen($normalizzato) > 10) {
            return null;
        }

        $intero = (int) $normalizzato;
        return $intero <= 4294967295 ? $intero : null;
    }
}
