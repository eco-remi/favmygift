<?php

namespace App\Service;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Service d'envoi d'e-mails sobre, éthique et réutilisable.
 *
 * Conçu pour fonctionner aussi bien pour un envoi unitaire (invitation d'ami)
 * que pour un envoi groupé confidentiel (ex. partage d'une liste de cadeaux finie à plusieurs amis),
 * sans traceurs, sans ressources externes ni fuite d'adresses entre destinataires.
 */
class MailerService
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly string $defaultMailerFrom,
        private readonly string $appName = 'FavMyGift',
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Envoie un e-mail sobre (HTML minimal + texte brut) à un destinataire unique.
     *
     * @param array<string, mixed> $context
     *
     * @throws \InvalidArgumentException Si l'adresse destinataire est invalide
     * @throws TransportExceptionInterface Si l'envoi SMTP/transport échoue
     */
    public function sendTemplatedEmail(
        string|Address $to,
        string $subject,
        string $templateBase,
        array $context = [],
        string|Address|null $replyTo = null,
    ): void {
        $toAddress = $this->normalizeAddress($to);

        $email = (new TemplatedEmail())
            ->from(new Address($this->defaultMailerFrom, $this->appName))
            ->to($toAddress)
            ->subject($subject)
            ->htmlTemplate(sprintf('%s.html.twig', $templateBase))
            ->textTemplate(sprintf('%s.txt.twig', $templateBase))
            ->context(array_merge([
                'app_name' => $this->appName,
            ], $context));

        if ($replyTo !== null) {
            $email->replyTo($this->normalizeAddress($replyTo));
        }

        $this->mailer->send($email);
    }

    /**
     * Envoie un e-mail individuel à plusieurs destinataires sans exposer leurs adresses entre eux.
     * Réutilisable notamment pour notifier plusieurs amis lorsqu'une liste de cadeaux est finalisée.
     *
     * @param iterable<string|Address> $recipients
     * @param array<string, mixed> $sharedContext
     * @param callable(string|Address): array<string, mixed>|null $perRecipientContext
     *
     * @return int Nombre d'e-mails envoyés avec succès
     */
    public function sendToMany(
        iterable $recipients,
        string $subject,
        string $templateBase,
        array $sharedContext = [],
        ?callable $perRecipientContext = null,
        string|Address|null $replyTo = null,
    ): int {
        $sentCount = 0;
        $seen = [];

        foreach ($recipients as $recipient) {
            try {
                $address = $this->normalizeAddress($recipient);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $key = mb_strtolower($address->getAddress());
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $context = $sharedContext;
            if ($perRecipientContext !== null) {
                $context = array_merge($context, $perRecipientContext($recipient));
            }

            try {
                $this->sendTemplatedEmail($address, $subject, $templateBase, $context, $replyTo);
                $sentCount++;
            } catch (TransportExceptionInterface $e) {
                $this->logger?->error('Failed to send email to recipient in batch.', [
                    'template' => $templateBase,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        return $sentCount;
    }

    /**
     * Envoie une invitation sobre à rejoindre l'application et devenir ami.
     */
    public function sendFriendInvitation(
        User $sender,
        string $recipientEmail,
        string $invitationUrl,
        ?string $personalMessage = null,
    ): void {
        $senderEmail = (string) $sender->getEmail();
        $cleanMessage = $personalMessage !== null ? trim($personalMessage) : null;
        if ($cleanMessage === '') {
            $cleanMessage = null;
        }

        $this->sendTemplatedEmail(
            to: $recipientEmail,
            subject: sprintf('%s vous invite sur %s', $senderEmail, $this->appName),
            templateBase: 'emails/friend_invitation',
            context: [
                'sender_email' => $senderEmail,
                'invitation_url' => $invitationUrl,
                'personal_message' => $cleanMessage,
            ],
            replyTo: $senderEmail,
        );
    }

    /**
     * Préviens un utilisateur existant qu'il a reçu une demande d'ami.
     */
    public function sendFriendRequestNotification(
        User $sender,
        User $receiver,
        string $friendsUrl,
    ): void {
        $senderEmail = (string) $sender->getEmail();
        $receiverEmail = (string) $receiver->getEmail();

        $this->sendTemplatedEmail(
            to: $receiverEmail,
            subject: sprintf('%s souhaite vous ajouter en ami sur %s', $senderEmail, $this->appName),
            templateBase: 'emails/friend_request',
            context: [
                'sender_email' => $senderEmail,
                'friends_url' => $friendsUrl,
            ],
            replyTo: $senderEmail,
        );
    }

    private function normalizeAddress(string|Address $address): Address
    {
        if ($address instanceof Address) {
            return $address;
        }

        $trimmed = trim($address);
        if ($trimmed === '' || false === filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(sprintf('Invalid email address "%s".', $address));
        }

        return new Address($trimmed);
    }
}
