<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Service\AcquistoAbbonamentoService;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Throwable;

class AcquistoAbbonamentoController
{
    public function __construct(
        private ?AcquistoAbbonamentoService $servizio = null,
        private ?AutorizzazioneService $autorizzazione = null,
        private ?SessioneService $sessioneService = null
    ) {
    }

    /** La pagina passa $_SESSION e applica codice_http e redirect prima di mostrare HTML. */
    public function gestisciRichiesta(string $metodo, array $parametri, array &$sessione): array
    {
        $pagina = [
            'esito' => 'iniziale', 'messaggio' => '', 'errori' => [],
            'id' => null, 'pagamento_id' => null, 'codice_http' => 200, 'redirect' => null,
            'chiave_acquisto' => '',
        ];

        try {
            $this->sessioneService ??= new SessioneService();
            if ($this->sessioneService->getIdUtente() === null) {
                $pagina['redirect'] = 'login.php';
                $pagina['codice_http'] = 302;
                return $pagina;
            }
            $this->autorizzazione ??= new AutorizzazioneService(sessione: $this->sessioneService);
            if (!$this->autorizzazione->haAccessoA(['RECEPTION', 'GESTORE'])) {
                return $this->errore($pagina, 'Accesso non autorizzato.', 403);
            }
            if (!in_array($metodo, ['GET', 'POST'], true)) {
                return $this->errore($pagina, 'Metodo non consentito.', 405);
            }

            $sessione['chiave_acquisto_abbonamento'] ??= bin2hex(random_bytes(32));
            $pagina['chiave_acquisto'] = $sessione['chiave_acquisto_abbonamento'];
            if ($metodo === 'GET') {
                $pagina = array_replace($pagina, $sessione['acquisto_abbonamento_conferma'] ?? []);
                unset($sessione['acquisto_abbonamento_conferma']);
                return $pagina;
            }

            $chiaveRicevuta = $parametri['chiave_acquisto'] ?? null;
            if (!is_string($chiaveRicevuta) || !hash_equals($pagina['chiave_acquisto'], $chiaveRicevuta)) {
                return $this->errore($pagina, 'Modulo già utilizzato o non valido. Ricarica la pagina.', 400);
            }

            $this->servizio ??= new AcquistoAbbonamentoService(Database::connetti());
            // Prezzo, condizioni e validazione dei dati di acquisto spettano al servizio.
            $risultato = $this->servizio->acquista([
                'utente_id' => $parametri['utente_id'] ?? null,
                'tipo_abbonamento_id' => $parametri['tipo_abbonamento_id'] ?? null,
                'metodo_pagamento' => $parametri['metodo_pagamento'] ?? null,
                'chiave_acquisto' => $pagina['chiave_acquisto'],
            ]);
            $pagina = array_replace($pagina, $risultato);
            if ($risultato['esito'] === 'ok') {
                $sessione['acquisto_abbonamento_conferma'] = $risultato;
                unset($sessione['chiave_acquisto_abbonamento']);
                $pagina['redirect'] = 'acquisto-abbonamento.php';
                $pagina['codice_http'] = 303;
            }

            return $pagina;
        } catch (Throwable) {
            return $this->errore($pagina, 'Il servizio di acquisto non è disponibile. Riprova più tardi.', 503);
        }
    }

    private function errore(array $pagina, string $messaggio, int $codice): array
    {
        $pagina['esito'] = 'errore';
        $pagina['messaggio'] = $messaggio;
        $pagina['codice_http'] = $codice;

        return $pagina;
    }
}
