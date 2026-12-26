<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Service\PagamentoService;
use RuntimeException;

/** Gestisce le richieste di registrazione dei pagamenti degli abbonamenti. */
class PagamentoController
{
    /**
     * Inizializza il controller con il servizio pagamenti opzionale.
     *
     * @param ?PagamentoService $servizio Servizio per registrare i pagamenti.
     */
    public function __construct(private ?PagamentoService $servizio = null)
    {
    }

    /**
     * Gestisce l'invio del pagamento di un abbonamento e restituisce l'esito per la pagina.
     *
     * @param string $metodo Metodo HTTP della richiesta.
     * @param array $parametri Parametri inviati con la richiesta.
     * @return array Esito dell'operazione, messaggi, eventuali errori e id del pagamento.
     */
    public function gestisciRichiesta(string $metodo, array $parametri): array
    {
        if ($metodo !== 'POST') {
            return ['esito' => 'iniziale', 'messaggio' => '', 'errori' => [], 'id' => null];
        }

        try {
            $this->servizio ??= new PagamentoService(Database::connetti());

            return $this->servizio->registra([
                'abbonamento_id' => $parametri['abbonamento_id'] ?? null,
                'metodo_pagamento' => $parametri['metodo_pagamento'] ?? null,
            ]);
        } catch (RuntimeException) {
            return [
                'esito' => 'errore',
                'messaggio' => 'Il servizio dei pagamenti non è disponibile. Riprova più tardi.',
                'errori' => [],
                'id' => null,
            ];
        }
    }
}
