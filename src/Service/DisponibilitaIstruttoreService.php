<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use DomainException;

/**
 * Servizio per gestire le fasce orarie di disponibilità settimanale degli istruttori.
 */
class DisponibilitaIstruttoreService
{
    public const ORA_APERTURA = '05:00';
    public const ORA_CHIUSURA = '24:00';
    public const PRIMA_FASCIA = 10;
    public const FINE_FASCE = 48;

    public const GIORNI = [
        1 => 'Lunedì',
        2 => 'Martedì',
        3 => 'Mercoledì',
        4 => 'Giovedì',
        5 => 'Venerdì',
        6 => 'Sabato',
        7 => 'Domenica',
    ];

    /**
     * Inizializza il servizio con il repository delle disponibilità.
     *
     * @param DisponibilitaIstruttoreRepository $repository Repository delle disponibilità istruttori.
     */
    public function __construct(private DisponibilitaIstruttoreRepository $repository)
    {
    }

    /**
     * Restituisce tutte le fasce di disponibilità salvate per un istruttore.
     *
     * @param int $accountId Identificativo dell'account istruttore.
     * @return array Elenco delle fasce di disponibilità dell'istruttore.
     */
    public function elencaPerAccount(int $accountId): array
    {
        return $this->repository->trovaPerAccount($accountId);
    }

    /**
     * Restituisce le fasce di disponibilità di tutti gli istruttori.
     *
     * @return array Elenco completo delle disponibilità registrate.
     */
    public function elencaTutte(): array
    {
        return $this->repository->trovaTutte();
    }

    /**
     * Valida e sostituisce l'intera settimana di disponibilità di un istruttore.
     *
     * @param int $accountId Identificativo dell'account istruttore.
     * @param mixed $fasce Elenco delle fasce orarie inviate dal client.
     * @param mixed $versione Token di versione per evitare conflitti di salvataggio.
     * @return array Esito dell'operazione con eventuali errori.
     */
    public function salvaSettimana(int $accountId, mixed $fasce, mixed $versione): array
    {
        if ($accountId <= 0 || !is_array($fasce) || !array_is_list($fasce)
            || count($fasce) > 1000 || !is_string($versione)
            || !preg_match('/^[a-f0-9]{64}$/D', $versione)) {
            return $this->errore(['settimana' => 'La settimana inviata non è valida. Ricarica la pagina e riprova.']);
        }
        $dati = [];
        $esistenti = [];
        foreach ($fasce as $fascia) {
            if (!is_array($fascia)) {
                return $this->errore(['settimana' => 'Le fasce inviate non sono valide.']);
            }
            $verifica = $this->valida($accountId, $fascia, $esistenti);
            if ($verifica['errori'] !== []) {
                return $this->errore($verifica['errori']);
            }
            $dati[] = $verifica['dati'];
            $esistenti[] = $verifica['dati'] + ['id' => count($dati)];
        }
        try {
            $this->repository->sostituisciSettimana($accountId, $dati, $versione);
        } catch (DomainException $errore) {
            return $this->errore(['settimana' => $errore->getMessage()]);
        } catch (\mysqli_sql_exception) {
            return $this->errore(['database' => 'Non è stato possibile salvare la settimana. Le disponibilità precedenti sono state conservate.']);
        }
        return ['esito' => 'ok', 'messaggio' => 'Settimana aggiornata.', 'errori' => [], 'id' => null];
    }

    /**
     * Valida e crea una nuova fascia di disponibilità per un istruttore.
     *
     * @param int $accountId Identificativo dell'account istruttore.
     * @param array $input Dati della fascia oraria da inserire.
     * @return array Esito dell'operazione con eventuali errori o ID creato.
     */
    public function crea(int $accountId, array $input): array
    {
        try {
            $disponibilita = $this->repository->trovaPerAccount($accountId);
            $verifica = $this->valida($accountId, $input, $disponibilita);
            if ($verifica['errori'] !== []) {
                return $this->errore($verifica['errori']);
            }

            $id = $this->repository->salva(
                $accountId,
                $verifica['dati']['giorno_settimana'],
                $verifica['dati']['ora_inizio'],
                $verifica['dati']['ora_fine']
            );
        } catch (\mysqli_sql_exception) {
            return $this->errore(['database' => 'Non è stato possibile salvare la disponibilità.']);
        }

        return [
            'esito' => 'ok',
            'messaggio' => 'Disponibilità salvata.',
            'errori' => [],
            'id' => $id,
        ];
    }

    /**
     * Valida e aggiorna una fascia di disponibilità esistente.
     *
     * @param int $id Identificativo della fascia da modificare.
     * @param int $accountId Identificativo dell'account istruttore.
     * @param array $input Nuovi dati della fascia oraria.
     * @return array Esito dell'operazione con eventuali errori.
     */
    public function aggiorna(int $id, int $accountId, array $input): array
    {
        try {
            $esistente = $this->repository->trovaPerId($id, $accountId);
            if ($esistente === null) {
                return $this->errore(['id' => 'Disponibilità non trovata.']);
            }

            $disponibilita = $this->repository->trovaPerAccount($accountId);
            $verifica = $this->valida($accountId, $input, $disponibilita, $id);
            if ($verifica['errori'] !== []) {
                return $this->errore($verifica['errori']);
            }

            $this->repository->aggiorna(
                $id,
                $accountId,
                $verifica['dati']['giorno_settimana'],
                $verifica['dati']['ora_inizio'],
                $verifica['dati']['ora_fine']
            );
        } catch (\mysqli_sql_exception) {
            return $this->errore(['database' => 'Non è stato possibile aggiornare la disponibilità.']);
        }

        return [
            'esito' => 'ok',
            'messaggio' => 'Disponibilità aggiornata.',
            'errori' => [],
            'id' => $id,
        ];
    }

    /**
     * Elimina una fascia di disponibilità di un istruttore.
     *
     * @param int $id Identificativo della fascia da eliminare.
     * @param int $accountId Identificativo dell'account istruttore.
     * @return array Esito dell'operazione con eventuali errori.
     */
    public function elimina(int $id, int $accountId): array
    {
        try {
            if ($this->repository->trovaPerId($id, $accountId) === null) {
                return $this->errore(['id' => 'Disponibilità non trovata.']);
            }

            $this->repository->elimina($id, $accountId);
        } catch (\mysqli_sql_exception) {
            return $this->errore(['database' => 'Non è stato possibile eliminare la disponibilità.']);
        }

        return [
            'esito' => 'ok',
            'messaggio' => 'Disponibilità eliminata.',
            'errori' => [],
            'id' => $id,
        ];
    }

    /**
     * Valida giorno, orari e assenza di sovrapposizioni per una fascia di disponibilità.
     *
     * @param int $accountId Identificativo dell'account istruttore.
     * @param array $input Dati della fascia oraria da validare.
     * @param array $esistenti Elenco delle fasce già presenti per controllare sovrapposizioni.
     * @param ?int $idDaEscludere Eventuale ID della fascia da escludere dal controllo.
     * @return array Array contenente i dati normalizzati e gli eventuali errori riscontrati.
     */
    public function valida(
        int $accountId,
        array $input,
        array $esistenti = [],
        ?int $idDaEscludere = null
    ): array {
        $errori = [];
        $giorno = filter_var($input['giorno_settimana'] ?? null, FILTER_VALIDATE_INT);
        $oraInizio = $this->normalizzaOra($input['ora_inizio'] ?? null);
        $oraFine = $this->normalizzaOra($input['ora_fine'] ?? null);

        if ($accountId <= 0) {
            $errori['account_id'] = 'Account istruttore non valido.';
        }
        if (!is_int($giorno) || !isset(self::GIORNI[$giorno])) {
            $errori['giorno_settimana'] = 'Seleziona un giorno della settimana valido.';
        }
        if ($oraInizio === null) {
            $errori['ora_inizio'] = 'Inserisci un orario di inizio valido, a intervalli di 30 minuti.';
        }
        if ($oraFine === null) {
            $errori['ora_fine'] = 'Inserisci un orario di fine valido, a intervalli di 30 minuti.';
        }

        if ($oraInizio !== null && $oraFine !== null) {
            if ($oraInizio < self::ORA_APERTURA || $oraFine > self::ORA_CHIUSURA) {
                $errori['orari'] = 'Le disponibilità devono rientrare nell’orario di apertura: 05:00–24:00.';
            }
            if ($oraInizio >= $oraFine) {
                $errori['orari'] = 'L’orario di fine deve essere successivo all’orario di inizio.';
            }
        }

        if ($errori === [] && $this->sovrapposta($giorno, $oraInizio, $oraFine, $esistenti, $idDaEscludere)) {
            $errori['orari'] = 'La disponibilità si sovrappone a un intervallo già inserito.';
        }

        return [
            'dati' => [
                'giorno_settimana' => is_int($giorno) ? $giorno : 0,
                'ora_inizio' => $oraInizio ?? '',
                'ora_fine' => $oraFine ?? '',
            ],
            'errori' => $errori,
        ];
    }

    /**
     * Controlla se una fascia oraria si sovrappone ad altre già esistenti nello stesso giorno.
     *
     * @param int $giorno Numero del giorno della settimana (1-7).
     * @param string $oraInizio Orario di inizio in formato HH:MM.
     * @param string $oraFine Orario di fine in formato HH:MM.
     * @param array $esistenti Elenco delle fasce esistenti.
     * @param ?int $idDaEscludere Eventuale ID della fascia da ignorare nel confronto.
     * @return bool True se esiste una sovrapposizione, false altrimenti.
     */
    private function sovrapposta(
        int $giorno,
        string $oraInizio,
        string $oraFine,
        array $esistenti,
        ?int $idDaEscludere
    ): bool {
        foreach ($esistenti as $esistente) {
            if ($esistente['id'] === $idDaEscludere || $esistente['giorno_settimana'] !== $giorno) {
                continue;
            }

            if ($oraInizio < substr($esistente['ora_fine'], 0, 5)
                && $oraFine > substr($esistente['ora_inizio'], 0, 5)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica che un orario sia una stringa valida a scatti di 30 minuti tra 00:00 e 24:00.
     *
     * @param mixed $valore Valore dell'orario da controllare.
     * @return ?string Orario valido oppure null se il formato non è corretto.
     */
    private function normalizzaOra(mixed $valore): ?string
    {
        if (!is_string($valore) || !preg_match('/^(?:(?:[01]\d|2[0-3]):(?:00|30)|24:00)$/D', $valore)) {
            return null;
        }

        return $valore;
    }

    /**
     * Costruisce la risposta standard di errore per le operazioni sulle disponibilità.
     *
     * @param array $errori Mappa degli errori riscontrati.
     * @return array Risposta formattata con esito di errore.
     */
    private function errore(array $errori): array
    {
        return [
            'esito' => 'errore',
            'messaggio' => 'Controlla gli errori segnalati.',
            'errori' => $errori,
            'id' => null,
        ];
    }
}
