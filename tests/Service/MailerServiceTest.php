<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\MailerService;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\RawMessage;

class MailerServiceTest extends TestCase
{
    public function testSendFriendInvitation(): void
    {
        /** @var TemplatedEmail[] $sent */
        $sent = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())
            ->method('send')
            ->willReturnCallback(function (RawMessage $message) use (&$sent): void {
                $this->assertInstanceOf(TemplatedEmail::class, $message);
                $sent[] = $message;
            });

        $service = new MailerService($mailer, 'no-reply@favmygift.local', 'FavMyGift');

        $sender = (new User())->setEmail('alice@example.com');
        $service->sendFriendInvitation(
            $sender,
            'bob@example.com',
            'https://favmygift.local/invitation/abc123',
            '  Coucou Bob !  ',
        );

        $this->assertCount(1, $sent);
        $email = $sent[0];
        $this->assertSame('alice@example.com vous invite sur FavMyGift', $email->getSubject());
        $this->assertSame('bob@example.com', $email->getTo()[0]->getAddress());
        $this->assertSame('alice@example.com', $email->getReplyTo()[0]->getAddress());
        $this->assertSame('emails/friend_invitation.html.twig', $email->getHtmlTemplate());
        $this->assertSame('emails/friend_invitation.txt.twig', $email->getTextTemplate());
        $this->assertSame('Coucou Bob !', $email->getContext()['personal_message']);
    }

    public function testSendToManyDeduplicatesAndKeepsRecipientsPrivate(): void
    {
        /** @var TemplatedEmail[] $sent */
        $sent = [];
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->exactly(2))
            ->method('send')
            ->willReturnCallback(function (RawMessage $message) use (&$sent): void {
                $this->assertInstanceOf(TemplatedEmail::class, $message);
                $sent[] = $message;
            });

        $service = new MailerService($mailer, 'no-reply@favmygift.local', 'FavMyGift');

        $count = $service->sendToMany(
            ['bob@example.com', 'BOB@example.com', 'invalid-email', 'claire@example.com'],
            'Ma liste de cadeaux est prête',
            'emails/wishlist_finished',
            ['owner' => 'alice@example.com'],
            fn (string $recipient) => ['recipient_tag' => $recipient],
            'alice@example.com',
        );

        $this->assertSame(2, $count);
        $this->assertSame('bob@example.com', $sent[0]->getTo()[0]->getAddress());
        $this->assertSame('claire@example.com', $sent[1]->getTo()[0]->getAddress());
        $this->assertEmpty($sent[0]->getCc());
        $this->assertEmpty($sent[0]->getBcc());
        $this->assertSame('bob@example.com', $sent[0]->getContext()['recipient_tag']);
    }

    public function testInvalidEmailThrowsException(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->never())->method('send');

        $service = new MailerService($mailer, 'no-reply@favmygift.local', 'FavMyGift');

        $this->expectException(\InvalidArgumentException::class);
        $service->sendTemplatedEmail('not-an-email', 'Test', 'emails/friend_request');
    }
}
