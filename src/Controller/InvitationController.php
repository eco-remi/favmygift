<?php

namespace App\Controller;

use App\Entity\FriendRequest;
use App\Entity\User;
use App\Repository\FriendInvitationRepository;
use App\Repository\FriendRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class InvitationController extends AbstractController
{
    #[Route('/invitation/{token}', name: 'app_friend_invitation', methods: ['GET'])]
    public function accept(
        string $token,
        Request $request,
        FriendInvitationRepository $invitationRepository,
        FriendRequestRepository $friendRequestRepository,
        EntityManagerInterface $entityManager,
    ): Response {
        $invitation = $invitationRepository->findValidByToken($token);

        if (!$invitation) {
            $this->addFlash('error', 'flash.invitation.invalid');

            return $this->redirectToRoute('app_home');
        }

        $currentUser = $this->getUser();
        if ($currentUser instanceof User) {
            $sender = $invitation->getSender();
            if ($sender === $currentUser) {
                $this->addFlash('warning', 'flash.invitation.self');

                return $this->redirectToRoute('app_friend_index');
            }

            $existing = $friendRequestRepository->createQueryBuilder('fr')
                ->where('(fr.requester = :me AND fr.receiver = :them) OR (fr.requester = :them AND fr.receiver = :me)')
                ->setParameter('me', $currentUser)
                ->setParameter('them', $sender)
                ->getQuery()
                ->getOneOrNullResult();

            if (!$existing) {
                $friendRequest = new FriendRequest();
                $friendRequest->setRequester($sender);
                $friendRequest->setReceiver($currentUser);
                $friendRequest->setStatus(FriendRequest::STATUS_ACCEPTED);
                $entityManager->persist($friendRequest);
            } elseif ($existing->getStatus() === FriendRequest::STATUS_PENDING) {
                $existing->setStatus(FriendRequest::STATUS_ACCEPTED);
            }

            $invitation->markAccepted();
            $entityManager->flush();

            $this->addFlash('success', 'flash.invitation.accepted');

            return $this->redirectToRoute('app_friend_index');
        }

        $request->getSession()->set('invitation_token', $token);

        return $this->redirectToRoute('app_register');
    }
}
