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
 * Newsletter-Anmeldung, je nach Site-Setting kiosk.newsletter.mode:
 * - rapidmail: Empfänger per API (v3) in die Liste eintragen, rapidmail schickt die Bestätigungsmail (Double-Opt-in)
 * - forward:   POST an den Formular-Endpunkt einer Versandlösung (deren Double-Opt-in)
 * - local:     lokales Double-Opt-in mit CSV-Export im Listenmodul
 * Jede Anmeldung wird zusätzlich in tx_mk7site_newsletter protokolliert (forwarded = beim Anbieter angekommen).
 *
 * rapidmail-Zugang nie ins Repository: config/system/settings.php
 *   $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['mk7site']['rapidmail'] = ['user' => '…', 'password' => '…'];
 * oder Umgebungsvariablen RAPIDMAIL_API_USER / RAPIDMAIL_API_PASSWORD.
 */
final class NewsletterService
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly RequestFactory $requestFactory,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {}

    private const RAPIDMAIL_API = 'https://apiv3.emailsys.net/v1/recipients';

    public function subscribe(Site $site, string $email, string $name = '', string $source = '', string $firstName = '', string $lastName = '', string $ip = ''): bool
    {
        $firstName = trim($firstName);
        $lastName = trim($lastName);
        if ($name === '') {
            $name = trim($firstName . ' ' . $lastName);
        }
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $s = $site->getSettings();
        $pid = (int)$s->get('kiosk.pages.newsletterStorage', 0);
        $mode = (string)$s->get('kiosk.newsletter.mode', 'local');
        $forward = $mode === 'forward' && trim((string)$s->get('kiosk.newsletter.endpoint', '')) !== '';
        $token = bin2hex(random_bytes(24));
        $this->logger->info('Newsletter-Anmeldung eingegangen', ['mode' => $mode, 'source' => $source]);

        $forwarded = false;
        if ($mode === 'rapidmail') {
            $forwarded = $this->rapidmail($site, $email, $firstName, $lastName, $ip);
        } elseif ($forward) {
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

        if ($mode !== 'rapidmail' && !$forward) {
            $this->sendDoi($site, $email, $name, $token);
        }
        return true;
    }

    /**
     * Empfänger mit Status „new“ anlegen, rapidmail verschickt die in der Liste hinterlegte Bestätigungsmail.
     * Ist die Adresse schon in der Liste, antwortet rapidmail mit einem Fehler – das gilt hier als erledigt
     * (der Besucher bekommt dieselbe Bestätigung, es wird nichts über bestehende Adressen verraten).
     */
    private function rapidmail(Site $site, string $email, string $firstName, string $lastName, string $ip): bool
    {
        $listId = (int)$site->getSettings()->get('kiosk.newsletter.rapidmailList', 0);
        $conf = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['mk7site']['rapidmail'] ?? [];
        $user = (string)($conf['user'] ?? getenv('RAPIDMAIL_API_USER') ?: '');
        $password = (string)($conf['password'] ?? getenv('RAPIDMAIL_API_PASSWORD') ?: '');
        if ($listId <= 0 || $user === '' || $password === '') {
            $this->logger->error('rapidmail: Empfängerliste oder API-Zugang fehlt', [
                'list' => $listId,
                'user' => $user !== '',
                'password' => $password !== '',
            ]);
            return false;
        }
        // Nachweis der Einwilligung: öffentliche IP des Besuchers. Eine interne Adresse ist die des Proxys
        // vor dem Server – dann fehlt reverseProxyIP in env-vars.php (SYS), siehe env-vars.example.php.
        $ip = trim($ip);
        if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $this->logger->warning('rapidmail: keine öffentliche Besucher-IP, created_ip fehlt – Reverse Proxy in TYPO3 eintragen', ['ip' => $ip]);
            $ip = '';
        }
        $data = array_filter([
            'recipientlist_id' => $listId,
            'email' => $email,
            'firstname' => mb_substr($firstName, 0, 255),
            'lastname' => mb_substr($lastName, 0, 255),
            'status' => 'new',
            'created_ip' => $ip,
            'created_host' => $site->getBase()->getHost(),
        ], static fn($v) => $v !== '' && $v !== 0);
        try {
            $response = $this->requestFactory->request(self::RAPIDMAIL_API . '?send_activationmail=yes', 'POST', [
                'auth' => [$user, $password],
                'json' => $data,
                'headers' => ['Accept' => 'application/json'],
                'timeout' => 8,
                'http_errors' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status < 300) {
                $body = json_decode((string)$response->getBody(), true);
                $this->logger->info('rapidmail: Anmeldung übermittelt', [
                    'list' => $listId,
                    'status' => $status,
                    'recipient' => is_array($body) ? ($body['id'] ?? null) : null,
                    'recipientStatus' => is_array($body) ? ($body['status'] ?? null) : null,
                    'ipSent' => $ip !== '',
                    'ipStored' => is_array($body) && !empty($body['created_ip']),
                ]);
                return true;
            }
            $detail = mb_substr((string)$response->getBody(), 0, 500);
            if (in_array($status, [409, 422], true) && stripos($detail, 'exist') !== false) {
                // bestehender Eintrag bleibt unverändert, auch created_ip – für Tests immer eine neue Adresse
                $this->logger->info('rapidmail: Adresse ist schon in der Liste', ['list' => $listId]);
                return true;
            }
            $this->logger->error('rapidmail: Anmeldung abgelehnt', ['list' => $listId, 'status' => $status, 'detail' => $detail]);
        } catch (\Throwable $e) {
            $this->logger->error('rapidmail: Anfrage fehlgeschlagen', ['exception' => $e->getMessage()]);
        }
        return false;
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
        $brand = (string)$s->get('kiosk.brand.name', 'KI-osk BW');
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
