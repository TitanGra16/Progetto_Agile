<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use Ladythelemons\Fitslot\DataModel\Corso;
use Ladythelemons\Fitslot\Repository\AssegnazioneIstruttoriRepository;
use Ladythelemons\Fitslot\Repository\CorsoRepository;
use Ladythelemons\Fitslot\Repository\DisponibilitaIstruttoreRepository;
use DomainException;

/**
 * Servizio per gestire l'assegnazione di istruttori titolari e supplenti ai corsi.
 */
class AssegnazioneIstruttoriService
{
    private const GIORNI = [
        'lunedi' => 1,
        'martedi' => 2,
        'mercoledi' => 3,
        'giovedi' => 4,
        'venerdi' => 5,
        'sabato' => 6,
        'domenica' => 7,
    ];

    /**
     * Inizializza il servizio con i repository delle assegnazioni, dei corsi e delle disponibilità.
     *
     * @param AssegnazioneIstruttoriRepository $assegnazioni Repository delle assegnazioni istruttori.
     * @param CorsoRepository $corsi Repository dei corsi.
     * @param DisponibilitaIstruttoreRepository $disponibilita Repository delle disponibilità degli istruttori.
     */
    public function __construct(
        private AssegnazioneIstruttoriRepository $assegnazioni,
        private CorsoRepository $corsi,
        private DisponibilitaIstruttoreRepository $disponibilita
    ) {
    }

    /**
     * Recupera gli istruttori che possono essere selezionati.
     */
    public function elencaIstruttori(): array
    {
        return $this->assegnazioni->elencaIstruttori();
    }

    /**
     * Recupera le assegnazioni già salvate per un corso.
     */
    public function elencaPerCorso(int $corsoId): array
    {
        return $this->assegnazioni->elencaPerCorso($corsoId);
    }

    /**
     * Assegna un titolare e gli eventuali supplenti a un corso.
     */
    public function assegna(
        int $corsoId,
        mixed $titolare,
        mixed $supplenti
    ): array {
        if ($corsoId <= 0) {
            return $this->errore('Corso non valido.');
        }

        $corso = $this->corsi->trovaPerId($corsoId);

        if ($corso === null) {
            return $this->errore('Corso non trovato.');
        }

        $titolareId = $this->validaId($titolare);

        if ($titolareId === null) {
            return $this->errore('Seleziona un titolare valido.');
        }

        if (!is_array($supplenti)) {
            return $this->errore('Elenco supplenti non valido.');
        }

        $supplentiIds = [];

        foreach ($supplenti as $supplente) {
            $id = $this->validaId($supplente);

            if ($id === null) {
                return $this->errore('Uno dei supplenti selezionati non è valido.');
            }

            $supplentiIds[] = $id;
        }

        $istruttoriSelezionati = array_merge(
            [$titolareId],
            $supplentiIds
        );

        // Non permette duplicati o un titolare anche supplente.
        if (count($istruttoriSelezionati) !== count(array_unique($istruttoriSelezionati))) {
            return $this->errore(
                'Un istruttore non può essere assegnato più volte allo stesso corso.'
            );
        }

        // Recupera gli account attivi con ruolo ISTRUTTORE.
        $istruttori = $this->assegnazioni->elencaIstruttori();
        $idIstruttoriValidi = array_column($istruttori, 'account_id');

        foreach ($istruttoriSelezionati as $istruttoreId) {
            if (!in_array($istruttoreId, $idIstruttoriValidi, true)) {
                return $this->errore(
                    'Uno degli utenti selezionati non è un istruttore attivo.'
                );
            }

            if (!$this->copreOrariCorso($istruttoreId, $corso)) {
                return $this->errore(
                    'Uno degli istruttori non è disponibile in tutti i giorni e gli orari del corso.'
                );
            }
        }

        try {
            $this->assegnazioni->salva(
                $corsoId,
                $titolareId,
                $supplentiIds
            );
        } catch (DomainException $errore) {
            return $this->errore($errore->getMessage());
        }

        return [
            'esito' => 'successo',
            'messaggio' => 'Istruttori assegnati correttamente.',
        ];
    }

    /**
     * Controlla che la disponibilità copra tutti gli orari del corso.
     */
    private function copreOrariCorso(int $istruttoreId, Corso $corso): bool
    {
        $fasce = $this->disponibilita->trovaPerAccount($istruttoreId);

        $giorniCorso = $corso->getGiorni();

        if ($giorniCorso === []) {
            return false;
        }

        $oraInizio = substr($corso->getOraInizio(), 0, 5);
        $oraFine = substr($corso->getOraFine(), 0, 5);

        foreach ($giorniCorso as $giorno) {
            $numeroGiorno = self::GIORNI[$giorno] ?? null;

            if ($numeroGiorno === null) {
                return false;
            }

            $copertoFino = $oraInizio;

            // Verifica anche disponibilità suddivise in fasce consecutive.
            while ($copertoFino < $oraFine) {
                $estensione = $copertoFino;

                foreach ($fasce as $fascia) {
                    if ((int) $fascia['giorno_settimana'] !== $numeroGiorno) {
                        continue;
                    }

                    $inizioFascia = substr($fascia['ora_inizio'], 0, 5);
                    $fineFascia = substr($fascia['ora_fine'], 0, 5);

                    if ($inizioFascia <= $copertoFino && $fineFascia > $estensione) {
                        $estensione = $fineFascia;
                    }
                }

                // Nessuna fascia copre il tratto successivo.
                if ($estensione === $copertoFino) {
                    return false;
                }

                $copertoFino = $estensione;
            }
        }

        return true;
    }

    /**
     * Verifica che un ID sia un intero positivo.
     */
    private function validaId(mixed $valore): ?int
    {
        if (!is_int($valore) && !is_string($valore)) {
            return null;
        }

        $id = filter_var(
            $valore,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        return $id === false ? null : $id;
    }

    /**
     * Costruisce una risposta di errore con il messaggio specificato.
     *
     * @param string $messaggio Messaggio descrittivo dell'errore.
     * @return array Risposta formattata con esito di errore.
     */
    private function errore(string $messaggio): array
    {
        return [
            'esito' => 'errore',
            'messaggio' => $messaggio,
        ];
    }
}