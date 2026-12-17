<?php

namespace App\Controller;

use App\Entity\FriendInvitation;
use App\Entity\FriendRequest;
use App\Entity\User;
use App\Repository\FriendInvitationRepository;
use App\Repository\FriendRequestRepository;
use App\Repository\UserRepository;
use App\Service\MailerService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/friends')]
class FriendController extends AbstractController
{
    #[Route('/', name: 'app_friend_index', methods: ['GET'])]
    public function index(
        FriendRequestRepository $friendRequestRepository,
        FriendInvitationRepository $invitationRepository,
    ): Response {
        /** @var User $user */
        $user = $this->getUser();

        // Get accepted friends
        $sentAccepted = $friendRequestRepository->findBy(['requester' => $user, 'status' => FriendRequest::STATUS_ACCEPTED]);
        $receivedAccepted = $friendRequestRepository->findBy(['receiver' => $user, 'status' => FriendRequest::STATUS_ACCEPTED]);

        $friends = [];
        foreach ($sentAccepted as $req) {
            $friends[] = $req->getReceiver();
        }
        foreach ($receivedAccepted as $req) {
            $friends[] = $req->getRequester();
        }

        // Get pending updates
        $pendingReceived = $friendRequestRepository->findBy(['receiver' => $user, 'status' => FriendRequest::STATUS_PENDING]);
        $pendingInvitations = $invitationRepository->findActivePendingBySender($user);

        return $this->render('friend/index.html.twig', [
            'friends' => $friends,
            'pending_requests' => $pendingReceived,
            'pending_invitations' => $pendingInvitations,
        ]);
    }

    #[Route('/search', name: 'app_friend_search', methods: ['GET', 'POST'])]
    public function search(
        Request $request,
        UserRepository $userRepository,
        FriendRequestRepository $frRepository,
        FriendInvitationRepository $invitationRepository,
        EntityManagerInterface $em,
        MailerService $mailerService,
        RateLimiterFactoryInterface $friendInviteLimiter,
        ?LoggerInterface $logger = null,
    ): Response {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('friend_invite', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'flash.csrf_invalid');

                return $this->redirectToRoute('app_friend_index');
            }

            /** @var User $currentUser */
            $currentUser = $this->getUser();

            $limiter = $friendInviteLimiter->create((string) $currentUser->getId());
            if (false === $limiter->consume(1)->isAccepted()) {
                $this->addFlash('error', 'security.rate_limit');

                return $this->redirectToRoute('app_friend_index');
            }

            $email = mb_strtolower(trim((string) $request->request->get('email')));
            if ($email === '' || false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->addFlash('error', 'flash.friend.invalid_email');

                return $this->redirectToRoute('app_friend_index');
            }

            if ($email === mb_strtolower((string) $currentUser->getEmail())) {
                $this->addFlash('error', 'flash.friend.self_invite');

                return $this->redirectToRoute('app_friend_index');
            }

            $targetUser = $userRepository->findOneBy(['email' => $email]);

            if ($targetUser) {
                $existing = $frRepository->createQueryBuilder('fr')
                    ->where('fr.requester = :me AND fr.receiver = :them')
                    ->orWhere('fr.requester = :them AND fr.receiver = :me')
                    ->setParameter('me', $currentUser)
                    ->setParameter('them', $targetUser)
                    ->getQuery()
                    ->getOneOrNullResult();

                if (!$existing) {
                    $req = new FriendRequest();
                    $req->setRequester($currentUser);
                    $req->setReceiver($targetUser);
                    $em->persist($req);
                    $em->flush();

                    try {
                        $mailerService->sendFriendRequestNotification(
                            $currentUser,
                            $targetUser,
                            $this->generateUrl('app_friend_index', [], UrlGeneratorInterface::ABSOLUTE_URL),
                        );
                    } catch (TransportExceptionInterface $e) {
                        $logger?->error('Failed to send friend request notification email.', [
                            'exception' => $e->getMessage(),
                        ]);
                    }

                    $this->addFlash('success', 'flash.friend.sent');
                } else {
                    $this->addFlash('warning', 'flash.friend.exists');
                }

                return $this->redirectToRoute('app_friend_index');
            }

            // Utilisateur non inscrit : envoi d'une invitation par e-mail
            $existingInvitation = $invitationRepository->findActivePendingBySenderAndEmail($currentUser, $email);
            if ($existingInvitation) {
                $this->addFlash('warning', 'flash.friend.invitation_exists');

                return $this->redirectToRoute('app_friend_index');
            }

            $personalMessage = mb_substr(trim((string) $request->request->get('message', '')), 0, 300);

            $invitation = new FriendInvitation();
            $invitation->setSender($currentUser);
            $invitation->setRecipientEmail($email);
            $em->persist($invitation);
            $em->flush();

            try {
                $invitationUrl = $this->generateUrl(
                    'app_friend_invitation',
                    ['token' => $invitation->getToken()],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                );
                $mailerService->sendFriendInvitation($currentUser, $email, $invitationUrl, $personalMessage);
                $this->addFlash('success', 'flash.friend.invitation_sent');
            } catch (TransportExceptionInterface $e) {
                $logger?->error('Failed to send friend invitation email.', [
                    'exception' => $e->getMessage(),
                ]);
                $em->remove($invitation);
                $em->flush();
                $this->addFlash('error', 'flash.friend.invitation_failed');
            }

            return $this->redirectToRoute('app_friend_index');
        }

        return $this->redirectToRoute('app_friend_index');
    }

    #[Route('/request/{id}/{action}', name: 'app_friend_request_action', methods: ['POST'])]
    public function requestAction(Request $request, FriendRequest $friendRequest, string $action, EntityManagerInterface $em): Response
    {
        if ($friendRequest->getReceiver() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('friend_request_' . $friendRequest->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'flash.csrf_invalid');

            return $this->redirectToRoute('app_friend_index');
        }

        if ($action === 'accept') {
            $friendRequest->setStatus(FriendRequest::STATUS_ACCEPTED);
        } elseif ($action === 'reject') {
            $friendRequest->setStatus(FriendRequest::STATUS_REJECTED);
        }

        $em->flush();

        return $this->redirectToRoute('app_friend_index');
    }

    #[Route('/invitation/{id}/cancel', name: 'app_friend_invitation_cancel', methods: ['POST'])]
    public function cancelInvitation(Request $request, FriendInvitation $invitation, EntityManagerInterface $em): Response
    {
        if ($invitation->getSender() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        if ($this->isCsrfTokenValid('cancel_invitation_' . $invitation->getId(), (string) $request->request->get('_token'))) {
            $em->remove($invitation);
            $em->flush();
            $this->addFlash('success', 'flash.friend.invitation_cancelled');
        }

        return $this->redirectToRoute('app_friend_index');
    }

    #[Route('/{id}', name: 'app_friend_show', methods: ['GET'])]
    public function show(User $friend, FriendRequestRepository $frRepository): Response
    {
        // Verify friendship
        $currentUser = $this->getUser();
        $isFriend = $frRepository->createQueryBuilder('fr')
            ->where('fr.status = :status')
            ->andWhere('(fr.requester = :me AND fr.receiver = :them) OR (fr.requester = :them AND fr.receiver = :me)')
            ->setParameter('status', FriendRequest::STATUS_ACCEPTED)
            ->setParameter('me', $currentUser)
            ->setParameter('them', $friend)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$isFriend) {
            throw $this->createAccessDeniedException('You are not friends with this user.');
        }

        return $this->render('friend/show.html.twig', [
            'friend' => $friend,
            'gifts' => $friend->getGifts(),
        ]);
    }
}
