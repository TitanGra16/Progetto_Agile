<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use DateTimeZone;
use Ladythelemons\Fitslot\Repository\PagamentoRepository;
use RuntimeException;

/**
 * Servizio per calcolare gli incassi complessivi e suddivisi per tipo di abbonamento.
 */
class IncassiService
{
    /**
     * Inizializza il servizio con il repository dei pagamenti.
     *
     * @param PagamentoRepository $pagamenti Repository per consultare i pagamenti.
     */
    public function __construct(private PagamentoRepository $pagamenti)
    {
    }

    /**
     * Calcola il totale e il dettaglio degli incassi con ricevuta nel periodo indicato.
     *
     * @param string $dataInizio Data iniziale del periodo in formato YYYY-MM-DD.
     * @param string $dataFine Data finale del periodo in formato YYYY-MM-DD.
     * @param ?int $tipoAbbonamentoId Eventuale filtro per tipo di abbonamento.
     * @return array Esito del calcolo con totale, dettaglio ed eventuali errori.
     */
    public function calcolaIncassi(
        string $dataInizio,
        string $dataFine,
        ?int $tipoAbbonamentoId = null
    ): array
    {
        $inizio = self::parseData($dataInizio);
        $fine = self::parseData($dataFine);
        $errori = [];

        if ($inizio === null) {
            $errori['data_inizio'] = 'Inserisci una data iniziale valida.';
        }
        if ($fine === null) {
            $errori['data_fine'] = 'Inserisci una data finale valida.';
        }
        if ($inizio !== null && $fine !== null && $fine < $inizio) {
            $errori['data_fine'] = 'La data finale non può precedere la data iniziale.';
        }
        if ($errori !== []) {
            return $this->errore($errori);
        }

        try {
            $fineEsclusiva = $fine->modify('+1 day');
            $inizioDatabase = $inizio->format('Y-m-d 00:00:00');
            $fineDatabase = $fineEsclusiva->format('Y-m-d 00:00:00');
            $totale = $tipoAbbonamentoId === null
                ? $this->pagamenti->sommaIncassiConRicevuta($inizioDatabase, $fineDatabase)
                : $this->pagamenti->sommaIncassiConRicevuta($inizioDatabase, $fineDatabase, $tipoAbbonamentoId);
            $dettaglio = $this->pagamenti->elencaIncassiRaggruppatiPerTipo(
                $inizioDatabase,
                $fineDatabase,
                $tipoAbbonamentoId
            );

            return [
                'esito' => 'ok',
                'messaggio' => 'Incassi calcolati.',
                'errori' => [],
                'data_inizio' => $inizio->format('Y-m-d'),
                'data_fine' => $fine->format('Y-m-d'),
                'totale' => $totale,
                'dettaglio' => $dettaglio,
                'tipo_abbonamento_id' => $tipoAbbonamentoId,
            ];
        } catch (RuntimeException) {
            return $this->errore([
                'generale' => 'Non è stato possibile calcolare gli incassi. Riprova più tardi.',
            ], 'Non è stato possibile calcolare gli incassi. Riprova più tardi.');
        }
    }

    /**
     * Converte una stringa YYYY-MM-DD in una data valida.
     *
     * @param string $valore Stringa da interpretare come data.
     * @return ?DateTimeImmutable Data valida oppure null se non riconosciuta.
     */
    private static function parseData(string $valore): ?DateTimeImmutable
    {
        $valore = trim($valore);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valore)) {
            return null;
        }

        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valore, new DateTimeZone('UTC'));
        $errori = DateTimeImmutable::getLastErrors();
        if (
            $data === false
            || ($errori !== false && ($errori['warning_count'] > 0 || $errori['error_count'] > 0))
            || $data->format('Y-m-d') !== $valore
        ) {
            return null;
        }

        return $data;
    }

    /**
     * Costruisce la risposta standard di errore per il calcolo degli incassi.
     *
     * @param array $errori Mappa degli errori riscontrati.
     * @param string $messaggio Messaggio riepilogativo dell'errore.
     * @return array Risposta formattata con esito di errore.
     */
    private function errore(array $errori, string $messaggio = 'Controlla il periodo selezionato.'): array
    {
        return [
            'esito' => 'errore',
            'messaggio' => $messaggio,
            'errori' => $errori,
            'data_inizio' => null,
            'data_fine' => null,
            'totale' => null,
            'dettaglio' => [],
            'tipo_abbonamento_id' => null,
        ];
    }
}
