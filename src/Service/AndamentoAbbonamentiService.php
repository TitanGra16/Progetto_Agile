<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use DateTimeZone;
use Ladythelemons\Fitslot\Repository\AbbonamentoRepository;
use RuntimeException;

/**
 * Servizio per calcolare il riepilogo dell'andamento degli abbonamenti in un periodo.
 */
class AndamentoAbbonamentiService
{
    /**
     * Inizializza il servizio con il repository degli abbonamenti.
     *
     * @param AbbonamentoRepository $repository Repository per interrogare gli abbonamenti.
     */
    public function __construct(private AbbonamentoRepository $repository)
    {
    }

    /**
     * Calcola i conteggi sull'andamento degli abbonamenti nell'intervallo di date richiesto.
     *
     * @param string $dataInizio Data iniziale del periodo in formato YYYY-MM-DD.
     * @param string $dataFine Data finale del periodo in formato YYYY-MM-DD.
     * @return array Risultato del calcolo con esito, errori e conteggi.
     */
    public function calcola(string $dataInizio, string $dataFine): array
    {
        $inizio = $this->leggiData($dataInizio);
        $fine = $this->leggiData($dataFine);
        $errori = [];
        if ($inizio === null) {
            $errori['data_inizio'] = 'Inserisci una data iniziale valida.';
        }
        if ($fine === null) {
            $errori['data_fine'] = 'Inserisci una data finale valida.';
        }
        if ($inizio !== null && $fine !== null && $fine < $inizio) {
            $errori['data_fine'] = 'La data finale non può precedere quella iniziale.';
        }
        if ($errori !== []) {
            return ['esito' => 'errore', 'errori' => $errori, 'conteggi' => null];
        }

        try {
            $conteggi = $this->repository->riepilogoAndamento(
                $inizio->format('Y-m-d 00:00:00'),
                $fine->modify('+1 day')->format('Y-m-d 00:00:00')
            );
            return [
                'esito' => 'ok', 'errori' => [], 'conteggi' => $conteggi,
                'data_inizio' => $inizio->format('Y-m-d'),
                'data_fine' => $fine->format('Y-m-d'),
            ];
        } catch (RuntimeException) {
            return [
                'esito' => 'errore',
                'errori' => ['generale' => 'Non è stato possibile calcolare il report. Riprova più tardi.'],
                'conteggi' => null,
            ];
        }
    }

    /**
     * Converte una stringa YYYY-MM-DD in una data valida.
     *
     * @param string $valore Stringa da interpretare come data.
     * @return ?DateTimeImmutable Data valida oppure null se il formato non è corretto.
     */
    private function leggiData(string $valore): ?DateTimeImmutable
    {
        $valore = trim($valore);
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $valore)) {
            return null;
        }
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valore, new DateTimeZone('UTC'));
        $errori = DateTimeImmutable::getLastErrors();
        if ($data === false || ($errori !== false && ($errori['warning_count'] > 0 || $errori['error_count'] > 0))) {
            return null;
        }
        return $data->format('Y-m-d') === $valore ? $data : null;
    }
}
