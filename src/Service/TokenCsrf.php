<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

/**
 * Gestisce la generazione e la verifica dei token CSRF salvati in sessione.
 */
class TokenCsrf
{
    /**
     * Restituisce il token CSRF presente in sessione oppure ne genera uno nuovo.
     *
     * @param array $sessione Array di sessione passato per riferimento.
     * @param string $chiave Chiave sotto cui memorizzare il token.
     * @return string Token CSRF in formato esadecimale.
     */
    public static function genera(array &$sessione, string $chiave): string
    {
        if (!isset($sessione[$chiave]) || !is_string($sessione[$chiave])) {
            $sessione[$chiave] = bin2hex(random_bytes(32));
        }

        return $sessione[$chiave];
    }

    /**
     * Verifica che il token CSRF ricevuto corrisponda a quello salvato in sessione.
     *
     * @param array $sessione Array di sessione.
     * @param string $chiave Chiave del token atteso in sessione.
     * @param mixed $tokenRicevuto Token inviato dalla richiesta.
     * @return bool True se il token è valido, false altrimenti.
     */
    public static function valida(array $sessione, string $chiave, mixed $tokenRicevuto): bool
    {
        $tokenAtteso = $sessione[$chiave] ?? null;

        return is_string($tokenAtteso)
            && is_string($tokenRicevuto)
            && hash_equals($tokenAtteso, $tokenRicevuto);
    }
}
