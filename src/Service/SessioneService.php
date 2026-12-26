<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

/**
 * Gestisce l'avvio, la lettura e la chiusura della sessione PHP dell'utente.
 */
class SessioneService{
    /**
     * Avvia o recupera la sessione PHP corrente.
     */
    public function avvia(): void{
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    /**
     * Rigenera l'ID di sessione e memorizza l'utente autenticato.
     *
     * @param int $idUtente ID dell'utente che ha effettuato l'accesso.
     */
    public function registraAccesso(int $idUtente): void{
        $this->avvia();

        session_regenerate_id(true);

        $_SESSION['utente_id'] = $idUtente;
    }

    /**
     * Recupera l'ID dell'utente autenticato dalla sessione.
     *
     * @return ?int ID dell'utente oppure null se non autenticato.
     */
    public function getIdUtente(): ?int{
        $this->avvia();

        if (!isset($_SESSION['utente_id'])) {
            return null;
        }

        return (int) $_SESSION['utente_id'];
    }

    /**
     * Termina la sessione corrente e rimuove il relativo cookie.
     */
    public function termina(): void{
        $this->avvia();

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $parametri = session_get_cookie_params();

            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => $parametri['path'],
                'domain' => $parametri['domain'],
                'secure' => $parametri['secure'],
                'httponly' => $parametri['httponly'],
                'samesite' => $parametri['samesite'] ?? 'Lax'
            ]);
        }

        session_destroy();
    }
}
