<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Service\PagamentoService;
use RuntimeException;

class PagamentoController
{
    public function __construct(private ?PagamentoService $servizio = null)
    {
    }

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
