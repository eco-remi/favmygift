<?php

namespace App\Repository;

use App\Entity\FriendInvitation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FriendInvitation>
 */
class FriendInvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FriendInvitation::class);
    }

    public function findActivePendingBySenderAndEmail(User $sender, string $email): ?FriendInvitation
    {
        $normalized = mb_strtolower(trim($email));

        return $this->createQueryBuilder('fi')
            ->andWhere('fi.sender = :sender')
            ->andWhere('fi.recipientEmail = :email')
            ->andWhere('fi.status = :status')
            ->andWhere('fi.expiresAt > :now')
            ->setParameter('sender', $sender)
            ->setParameter('email', $normalized)
            ->setParameter('status', FriendInvitation::STATUS_PENDING)
            ->setParameter('now', new \DateTimeImmutable())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return FriendInvitation[]
     */
    public function findActivePendingBySender(User $sender): array
    {
        return $this->createQueryBuilder('fi')
            ->andWhere('fi.sender = :sender')
            ->andWhere('fi.status = :status')
            ->andWhere('fi.expiresAt > :now')
            ->setParameter('sender', $sender)
            ->setParameter('status', FriendInvitation::STATUS_PENDING)
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('fi.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findValidByToken(string $token): ?FriendInvitation
    {
        return $this->createQueryBuilder('fi')
            ->andWhere('fi.token = :token')
            ->andWhere('fi.status = :status')
            ->andWhere('fi.expiresAt > :now')
            ->setParameter('token', trim($token))
            ->setParameter('status', FriendInvitation::STATUS_PENDING)
            ->setParameter('now', new \DateTimeImmutable())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return FriendInvitation[]
     */
    public function findPendingByRecipientEmail(string $email): array
    {
        $normalized = mb_strtolower(trim($email));

        return $this->createQueryBuilder('fi')
            ->andWhere('fi.recipientEmail = :email')
            ->andWhere('fi.status = :status')
            ->andWhere('fi.expiresAt > :now')
            ->setParameter('email', $normalized)
            ->setParameter('status', FriendInvitation::STATUS_PENDING)
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getResult();
    }
}
