<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Controller;

use Ladythelemons\Fitslot\Config\Database;
use Ladythelemons\Fitslot\Repository\RicevutaRepository;
use Ladythelemons\Fitslot\Service\AutorizzazioneService;
use Ladythelemons\Fitslot\Service\SessioneService;
use Throwable;

class RicevutaController
{
    public function __construct(
        private ?RicevutaRepository $ricevute = null,
        private ?AutorizzazioneService $autorizzazione = null,
        private ?SessioneService $sessione = null
    ) {
    }

    /**
     * Restituisce la ricevuta solo all'iscritto proprietario o ai ruoli autorizzati.
     *
     * @return array{esito: string, ricevuta: ?array, messaggio: string, codice_http: int, redirect: ?string}
     */
    public function gestisciRichiesta(string $metodo, array $parametri): array
    {
        $pagina = [
            'esito' => 'errore', 'ricevuta' => null, 'messaggio' => '',
            'codice_http' => 200, 'redirect' => null,
        ];

        try {
            $this->sessione ??= new SessioneService();
            $utenteId = $this->sessione->getIdUtente();
            if ($utenteId === null) {
                $pagina['redirect'] = 'login.php';
                $pagina['codice_http'] = 302;
                return $pagina;
            }
            if ($metodo !== 'GET') {
                return $this->errore($pagina, 'Metodo non consentito.', 405);
            }

            $this->autorizzazione ??= new AutorizzazioneService(sessione: $this->sessione);
            $iscritto = $this->autorizzazione->haAccessoA(['ISCRITTO']);
            $personale = $this->autorizzazione->haAccessoA(['RECEPTION', 'GESTORE']);
            if (!$iscritto && !$personale) {
                return $this->errore($pagina, 'Accesso non autorizzato.', 403);
            }

            $idInput = $parametri['id'] ?? null;
            $id = is_string($idInput) || is_int($idInput)
                ? filter_var($idInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if (!is_int($id)) {
                return $this->errore($pagina, 'Identificativo ricevuta non valido.', 400);
            }

            $this->ricevute ??= new RicevutaRepository(Database::connetti());
            $ricevuta = $this->ricevute->trovaPerId($id);
            if ($ricevuta === null) {
                return $this->errore($pagina, 'Ricevuta non trovata.', 404);
            }
            if (!$personale && $ricevuta['utente_id'] !== $utenteId) {
                return $this->errore($pagina, 'Accesso non autorizzato.', 403);
            }

            $pagina['esito'] = 'ok';
            $pagina['ricevuta'] = $ricevuta;

            return $pagina;
        } catch (Throwable) {
            return $this->errore($pagina, 'Il servizio delle ricevute non è disponibile. Riprova più tardi.', 503);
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
