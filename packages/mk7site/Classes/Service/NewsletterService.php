<?php

declare(strict_types=1);

namespace Mk7\Mk7site\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Newsletter-Anmeldung: entweder Weiterleitung an die Versandlösung von structureffect
 * (deren Double-Opt-in) oder lokales Double-Opt-in mit CSV-Export im Listenmodul.
 */
final class NewsletterService
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly RequestFactory $requestFactory,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {}

    public function subscribe(Site $site, string $email, string $name = '', string $source = ''): bool
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $s = $site->getSettings();
        $pid = (int)$s->get('kiosk.pages.newsletterStorage', 0);
        $forward = $s->get('kiosk.newsletter.mode', 'local') === 'forward' && trim((string)$s->get('kiosk.newsletter.endpoint', '')) !== '';
        $token = bin2hex(random_bytes(24));

        $forwarded = false;
        if ($forward) {
            $fields = [
                (string)$s->get('kiosk.newsletter.fieldEmail', 'email') => $email,
                (string)$s->get('kiosk.newsletter.fieldName', 'name') => $name,
            ];
            foreach (preg_split('/\R/', (string)$s->get('kiosk.newsletter.extraFields', '')) ?: [] as $line) {
                if (str_contains($line, '=')) {
                    [$k, $v] = array_map('trim', explode('=', $line, 2));
                    $fields[$k] = $v;
                }
            }
            try {
                $response = $this->requestFactory->request((string)$s->get('kiosk.newsletter.endpoint'), 'POST', ['form_params' => array_filter($fields), 'timeout' => 8, 'http_errors' => false]);
                $forwarded = $response->getStatusCode() < 400;
            } catch (\Throwable $e) {
                $this->logger->error('Newsletter-Weiterleitung fehlgeschlagen', ['exception' => $e->getMessage()]);
            }
        }

        $this->connectionPool->getConnectionForTable('tx_mk7site_newsletter')->insert('tx_mk7site_newsletter', [
            'pid' => $pid,
            'crdate' => time(),
            'tstamp' => time(),
            'email' => $email,
            'name' => mb_substr($name, 0, 255),
            'token' => $token,
            'source' => mb_substr($source, 0, 255),
            'forwarded' => (int)$forwarded,
        ]);

        if (!$forward) {
            $this->sendDoi($site, $email, $name, $token);
        }
        return true;
    }

    public function confirm(Site $site, string $token): bool
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return false;
        }
        $conn = $this->connectionPool->getConnectionForTable('tx_mk7site_newsletter');
        return $conn->update('tx_mk7site_newsletter', ['confirmed' => 1, 'confirmed_at' => time(), 'tstamp' => time()], ['token' => $token, 'confirmed' => 0, 'deleted' => 0]) > 0;
    }

    private function sendDoi(Site $site, string $email, string $name, string $token): void
    {
        $s = $site->getSettings();
        $brand = (string)$s->get('kiosk.brand.name', 'KI-OSK BW');
        $link = rtrim((string)$site->getBase(), '/') . '/api/newsletter/confirm?token=' . $token;
        $mail = (new MailMessage())
            ->from(new Address((string)$s->get('kiosk.mail.fromEmail'), (string)$s->get('kiosk.mail.fromName', $brand)))
            ->to($email)
            ->subject($brand . ': Bitte Newsletter-Anmeldung bestätigen')
            ->text(
                ($name ? 'Hallo ' . $name . ",\n\n" : "Hallo,\n\n")
                . "bitte bestätige deine Anmeldung zum Newsletter von {$brand} mit einem Klick:\n\n{$link}\n\n"
                . "Wenn du dich nicht angemeldet hast, ignoriere diese E-Mail einfach – es passiert dann nichts.\n\n"
                . $brand . ' · ' . $s->get('kiosk.brand.claim', '') . "\n" . rtrim((string)$site->getBase(), '/') . "\n"
            );
        try {
            $this->mailer->send($mail);
        } catch (\Throwable $e) {
            $this->logger->error('DOI-Mail konnte nicht gesendet werden', ['exception' => $e->getMessage()]);
        }
    }
}
