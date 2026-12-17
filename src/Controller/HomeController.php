<?php

namespace App\Controller;

use App\Entity\FriendRequest;
use App\Entity\User;
use App\Repository\FriendInvitationRepository;
use App\Repository\FriendRequestRepository;
use App\Repository\GiftRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(
        FriendRequestRepository $friendRequestRepository,
        FriendInvitationRepository $invitationRepository,
        GiftRepository $giftRepository,
    ): Response {
        $user = $this->getUser();

        if ($user instanceof User) {
            $sentAccepted = $friendRequestRepository->findBy([
                'requester' => $user,
                'status' => FriendRequest::STATUS_ACCEPTED,
            ]);
            $receivedAccepted = $friendRequestRepository->findBy([
                'receiver' => $user,
                'status' => FriendRequest::STATUS_ACCEPTED,
            ]);

            $friends = [];
            foreach ($sentAccepted as $req) {
                $friends[] = $req->getReceiver();
            }
            foreach ($receivedAccepted as $req) {
                $friends[] = $req->getRequester();
            }

            $pendingRequests = $friendRequestRepository->findBy([
                'receiver' => $user,
                'status' => FriendRequest::STATUS_PENDING,
            ]);
            $pendingInvitations = $invitationRepository->findActivePendingBySender($user);
            $myGiftsCount = $giftRepository->count(['owner' => $user]);

            return $this->render('home/index.html.twig', [
                'friends' => $friends,
                'pending_requests' => $pendingRequests,
                'pending_invitations' => $pendingInvitations,
                'my_gifts_count' => $myGiftsCount,
            ]);
        }

        return $this->render('home/index.html.twig');
    }
}
