<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use Ladythelemons\Fitslot\Repository\AccountRepository;
use Ladythelemons\Fitslot\Repository\UtenteRepository;

/**
 * Gestisce la richiesta, la verifica del token e l'attivazione degli account.
 */
class ServizioAttivazioneAccount
{
    private AccountRepository $repository;
    private GeneratoreTokenAttivazione $generatore;
    private int $oreValidita;
    private ?UtenteRepository $utenti;
    private ?InvioEmailAttivazione $invioEmail;

    /**
     * Inizializza il servizio con repository, generatore di token e opzioni di invio email.
     *
     * @param AccountRepository $repository Repository degli account.
     * @param GeneratoreTokenAttivazione $generatore Generatore dei token di attivazione.
     * @param int $oreValidita Durata di validità del token in ore.
     * @param ?UtenteRepository $utenti Repository utenti opzionale.
     * @param ?InvioEmailAttivazione $invioEmail Servizio di invio email opzionale.
     */
    public function __construct(
        AccountRepository $repository,
        GeneratoreTokenAttivazione $generatore,
        int $oreValidita = 24,
        ?UtenteRepository $utenti = null,
        ?InvioEmailAttivazione $invioEmail = null
    ) {
        $this->repository = $repository;
        $this->generatore = $generatore;
        $this->oreValidita = $oreValidita;
        $this->utenti = $utenti;
        $this->invioEmail = $invioEmail;
    }

    /**
     * Crea una richiesta di attivazione per un iscritto.
     *
     * @param int $idUtente ID dell'utente iscritto.
     * @param ?DateTimeImmutable $adesso Data e ora di riferimento opzionali.
     * @return array Token generato e data di scadenza.
     */
    public function creaRichiesta(
        int $idUtente,
        ?DateTimeImmutable $adesso = null
    ): array {
        $adesso = $adesso ?? new DateTimeImmutable();
        $token = $this->generatore->genera();
        $tokenHash = $this->generatore->creaHash($token);
        $scadenza = $adesso->modify('+' . $this->oreValidita . ' hours');
        $scadenzaTesto = $scadenza->format('Y-m-d H:i:s');

        $this->repository->creaInAttesa($idUtente, $tokenHash, $scadenzaTesto);

        return [
            'token' => $token,
            'scadenza' => $scadenzaTesto,
        ];
    }

    /**
     * Restituisce l'account associato al token se il token è ancora valido.
     *
     * @param string $token Token di attivazione ricevuto.
     * @param ?DateTimeImmutable $adesso Data e ora di riferimento opzionali.
     * @return ?array Dati dell'account oppure null se il token non è valido o è scaduto.
     */
    public function verificaToken(
        string $token,
        ?DateTimeImmutable $adesso = null
    ): ?array {
        if (trim($token) === '') {
            return null;
        }

        $adesso = $adesso ?? new DateTimeImmutable();
        $tokenHash = $this->generatore->creaHash($token);
        $account = $this->repository->trovaPerToken($tokenHash);

        if ($account === null || $account['stato'] !== 'PENDING') {
            return null;
        }

        $scadenza = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $account['activation_expires_at']
        );

        if ($scadenza === false || $scadenza <= $adesso) {
            return null;
        }

        return $account;
    }

    /**
     * Avvia la procedura di attivazione tramite email e invia il link all'iscritto.
     *
     * @param string $email Indirizzo email dell'iscritto.
     * @param ?DateTimeImmutable $adesso Data e ora di riferimento opzionali.
     * @return array Esito dell'operazione e messaggio di risposta.
     * @throws InvalidArgumentException Se i servizi per utenti o invio email non sono configurati.
     */
    public function richiediPerEmail(string $email, ?DateTimeImmutable $adesso = null): array
    {
        if ($this->utenti === null || $this->invioEmail === null) {
            throw new InvalidArgumentException('Servizio non configurato per la richiesta email.');
        }

        $email = trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['esito' => 'dati_non_validi', 'messaggio' => 'Inserisci un indirizzo email valido.'];
        }

        $utente = $this->utenti->trovaPerEmail($email);
        if ($utente === null) {
            return ['esito' => 'non_trovato', 'messaggio' => 'Email non associata a un iscritto.'];
        }

        $account = $this->repository->trovaPerEmail($email);
        if ($account !== null && $account['stato'] === 'ACTIVE') {
            return ['esito' => 'gia_attivo', 'messaggio' => 'L’account è già attivo.'];
        }

        $richiesta = $this->creaRichiesta((int) $utente['id'], $adesso);
        $this->invioEmail->invia($email, $richiesta['token']);

        return ['esito' => 'inviata', 'messaggio' => 'Email di attivazione inviata.'];
    }

    /**
     * Attiva l'account verificando il token e impostando la nuova password.
     *
     * @param string $token Token di attivazione.
     * @param string $password Password scelta dall'utente.
     * @param ?DateTimeImmutable $adesso Data e ora di riferimento opzionali.
     * @return array Esito dell'operazione e messaggio di risposta.
     */
    public function attiva(string $token, string $password, ?DateTimeImmutable $adesso = null): array
    {
        if (strlen($password) < 8) {
            return ['esito' => 'dati_non_validi', 'messaggio' => 'La password deve contenere almeno 8 caratteri.'];
        }

        $account = $this->verificaToken($token, $adesso);
        if ($account === null) {
            return ['esito' => 'token_non_valido', 'messaggio' => 'Il link non è valido o è scaduto.'];
        }

        $this->repository->attiva((int) $account['id'], password_hash($password, PASSWORD_DEFAULT));
        return ['esito' => 'attivato', 'messaggio' => 'Account attivato correttamente.'];
    }
}
