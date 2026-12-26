<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

/**
 * Genera token casuali di attivazione account e il relativo hash.
 */
class GeneratoreTokenAttivazione
{
    /**
     * Genera un token esadecimale casuale sicuro per l'attivazione dell'account.
     *
     * @return string Token casuale in formato esadecimale.
     * @throws \Exception Se non è possibile generare byte casuali sicuri.
     */
    public function genera(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Calcola l'hash SHA-256 del token da salvare nel database.
     *
     * @param string $token Token in chiaro.
     * @return string Hash SHA-256 del token.
     */
    public function creaHash(string $token): string
    {
        return hash('sha256', $token);
    }
}
