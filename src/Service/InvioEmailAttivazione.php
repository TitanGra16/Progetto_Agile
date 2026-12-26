<?php

declare(strict_types=1);

namespace Ladythelemons\Fitslot\Service;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Gestisce l'invio dell'email con il link di attivazione account.
 */
class InvioEmailAttivazione
{
    private PHPMailer $mailer;
    private string $urlBase;

    /**
     * Inizializza il mittente email e l'URL base dell'applicazione.
     *
     * @param ?PHPMailer $mailer Istanza di PHPMailer per l'invio delle email.
     * @param ?string $urlBase URL base utilizzato per comporre il link di attivazione.
     */
    public function __construct(?PHPMailer $mailer = null, ?string $urlBase = null)
    {
        $this->mailer = $mailer ?? new PHPMailer(true);
        $this->urlBase = rtrim($urlBase ?? ($_ENV['APP_URL'] ?? 'http://127.0.0.1:8000'), '/');
    }

    /**
     * Invia l'email contenente il link di attivazione all'indirizzo indicato.
     *
     * @param string $email Indirizzo email del destinatario.
     * @param string $token Token di attivazione da includere nel link.
     * @throws \PHPMailer\PHPMailer\Exception Se l'invio dell'email fallisce.
     */
    public function invia(string $email, string $token): void
    {
        $this->mailer->isSMTP();
        $this->mailer->Host = $_ENV['MAIL_HOST'] ?? '127.0.0.1';
        $this->mailer->Port = (int) ($_ENV['MAIL_PORT'] ?? 1025);
        $this->mailer->SMTPAuth = false;
        $this->mailer->CharSet = 'UTF-8';
        $this->mailer->setFrom(
            $_ENV['MAIL_FROM_ADDRESS'] ?? 'no-reply@fitslot.test',
            $_ENV['MAIL_FROM_NAME'] ?? 'FitSlot'
        );
        $this->mailer->addAddress($email);

        $link = $this->urlBase . '/attiva-account.php?token=' . urlencode($token);
        $this->mailer->isHTML(false);
        $this->mailer->Subject = 'Attiva il tuo account FitSlot';
        $this->mailer->Body = "Per attivare il tuo account FitSlot apri questo link:\n\n" . $link . "\n\nIl link è valido per un tempo limitato.";
        $this->mailer->send();
    }
}
