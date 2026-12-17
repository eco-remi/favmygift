<?php

namespace App\Tests\Entity;

use App\Entity\FriendInvitation;
use PHPUnit\Framework\TestCase;

class FriendInvitationTest extends TestCase
{
    public function testDefaultsAndNormalization(): void
    {
        $invitation = new FriendInvitation();
        $invitation->setRecipientEmail('  Bob@Example.COM ');

        $this->assertSame('bob@example.com', $invitation->getRecipientEmail());
        $this->assertSame(FriendInvitation::STATUS_PENDING, $invitation->getStatus());
        $this->assertNotEmpty($invitation->getToken());
        $this->assertSame(64, strlen($invitation->getToken()));
        $this->assertTrue($invitation->isUsable());
        $this->assertFalse($invitation->isExpired());
    }

    public function testExpirationAndAcceptance(): void
    {
        $invitation = new FriendInvitation();
        $invitation->setExpiresAt(new \DateTimeImmutable('-1 hour'));

        $this->assertTrue($invitation->isExpired());
        $this->assertFalse($invitation->isUsable());

        $invitation->setExpiresAt(new \DateTimeImmutable('+1 day'));
        $invitation->markAccepted();

        $this->assertSame(FriendInvitation::STATUS_ACCEPTED, $invitation->getStatus());
        $this->assertNotNull($invitation->getAcceptedAt());
        $this->assertFalse($invitation->isUsable());
    }
}
