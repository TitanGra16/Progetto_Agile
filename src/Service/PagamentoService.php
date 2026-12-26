<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use mysqli;
use RuntimeException;

/**
 * Gestisce la registrazione dei pagamenti associati agli abbonamenti.
 */
class PagamentoService
{
    public const METODI = ['CONTANTI' => 'Contanti', 'CARTA' => 'Carta'];

    private PagamentoRepository $pagamenti;
    private AbbonamentoRepository $abbonamenti;

    /**
     * Inizializza il servizio con la connessione al database e i repository.
     *
     * @param mysqli $connessione Connessione al database.
     * @param ?PagamentoRepository $pagamenti Repository dei pagamenti opzionale.
     * @param ?AbbonamentoRepository $abbonamenti Repository degli abbonamenti opzionale.
     */
    public function __construct(
        private mysqli $connessione,
        ?PagamentoRepository $pagamenti = null,
        ?AbbonamentoRepository $abbonamenti = null
    ) {
        $this->pagamenti = $pagamenti ?? new PagamentoRepository($connessione);
        $this->abbonamenti = $abbonamenti ?? new AbbonamentoRepository($connessione);
    }

    /**
     * Valida i dati e registra il pagamento di un abbonamento.
     * Con $gestisciTransazione = false il chiamante deve avere gia aperto una
     * transazione sulla stessa connessione e gestire commit o rollback.
     *
     * @param array $input Dati del pagamento (abbonamento_id e metodo_pagamento).
     * @param bool $gestisciTransazione True per gestire automaticamente la transazione.
     * @return array Esito dell'operazione, messaggio, errori e ID del pagamento.
     */
    public function registra(array $input, bool $gestisciTransazione = true): array
    {
        $idInput = $input['abbonamento_id'] ?? null;
        $id = is_string($idInput) || is_int($idInput)
            ? filter_var($idInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $metodo = is_string($input['metodo_pagamento'] ?? null)
            ? strtoupper(trim($input['metodo_pagamento']))
            : '';

        $errori = [];
        if (!is_int($id)) {
            $errori['abbonamento_id'] = 'Seleziona un acquisto valido.';
        }
        if (!isset(self::METODI[$metodo])) {
            $errori['metodo_pagamento'] = 'Seleziona contanti o carta.';
        }
        if ($errori !== []) {
            return $this->errore($errori);
        }

        $transazioneAvviata = false;
        try {
            if ($gestisciTransazione) {
                $this->connessione->begin_transaction();
                $transazioneAvviata = true;
            }
            $acquisto = $this->abbonamenti->trovaPerId($id, true);
            if ($acquisto === null) {
                if ($transazioneAvviata) {
                    $transazioneAvviata = false;
                    $this->connessione->rollback();
                }
                return $this->errore(['abbonamento_id' => 'Acquisto inesistente.']);
            }

            $pagamentoId = $this->pagamenti->crea(
                $id,
                $acquisto['prezzo_concordato'],
                $metodo
            );
            if ($transazioneAvviata) {
                $this->connessione->commit();
                $transazioneAvviata = false;
            }

            return [
                'esito' => 'ok',
                'messaggio' => 'Pagamento registrato.',
                'errori' => [],
                'id' => $pagamentoId,
            ];
        } catch (RuntimeException $errore) {
            if ($transazioneAvviata) {
                $this->connessione->rollback();
            }

            if ($errore->getCode() === 1062) {
                return $this->errore([
                    'abbonamento_id' => 'Il pagamento di questo acquisto è già stato registrato.',
                ]);
            }

            return $this->errore([
                'generale' => 'Non è stato possibile registrare il pagamento. Riprova più tardi.',
            ]);
        }
    }

    /**
     * Costruisce una risposta di errore standard per il pagamento.
     *
     * @param array $errori Elenco degli errori di validazione o salvataggio.
     * @return array Risposta formattata con esito di errore.
     */
    private function errore(array $errori): array
    {
        return [
            'esito' => 'errore',
            'messaggio' => 'Pagamento non registrato.',
            'errori' => $errori,
            'id' => null,
        ];
    }
}
