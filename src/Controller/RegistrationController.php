<?php

namespace App\Controller;

use App\Entity\FriendInvitation;
use App\Entity\FriendRequest;
use App\Entity\User;
use App\Repository\FriendInvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $userPasswordHasher,
        EntityManagerInterface $entityManager,
        RateLimiterFactoryInterface $registerLimiter,
        FriendInvitationRepository $invitationRepository,
    ): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('app_home');
        }

        // Generate Math Captcha if not present
        $session = $request->getSession();
        if (!$session->has('captcha_result')) {
            $a = rand(1, 10);
            $b = rand(1, 10);
            $session->set('captcha_result', $a + $b);
            $session->set('captcha_question', "$a + $b");
        }

        $inviteToken = (string) ($request->query->get('invite') ?? $session->get('invitation_token', ''));
        $activeInvitation = $inviteToken !== '' ? $invitationRepository->findValidByToken($inviteToken) : null;
        if ($activeInvitation) {
            $session->set('invitation_token', $activeInvitation->getToken());
        }

        if ($request->isMethod('POST')) {
            // 1. Honeypot check
            if ($request->request->get('_hp_email')) {
                // Silently fail for bots
                return $this->redirectToRoute('app_login');
            }

            // 2. Rate Limiting
            $limiter = $registerLimiter->create($request->getClientIp());
            if (false === $limiter->consume(3)->isAccepted()) {
               // throw new TooManyRequestsHttpException();
            }

            // 3. Captcha Check
            $userAnswer = (int) $request->request->get('captcha');
            $correctAnswer = $session->get('captcha_result');

            // Reset captcha after attempt
            $session->remove('captcha_result');
            $session->remove('captcha_question');

            if ($userAnswer !== $correctAnswer) {
                $this->addFlash('error', 'security.captcha.error');
                return $this->redirectToRoute('app_register');
            }

            $email = mb_strtolower(trim((string) $request->request->get('email')));
            $plainPassword = $request->request->get('password');

            if ($email && $plainPassword) {
                $user = new User();
                $user->setEmail($email);
                $user->setPassword(
                    $userPasswordHasher->hashPassword(
                        $user,
                        $plainPassword
                    )
                );

                $entityManager->persist($user);

                // Finaliser les invitations en attente pour ce nouvel utilisateur
                $pendingInvitations = $invitationRepository->findPendingByRecipientEmail($email);
                $matchedIds = [];
                if ($activeInvitation && $activeInvitation->getRecipientEmail() === $email) {
                    $this->acceptInvitationForUser($activeInvitation, $user, FriendRequest::STATUS_ACCEPTED, $entityManager);
                    $matchedIds[] = $activeInvitation->getId();
                }

                foreach ($pendingInvitations as $pendingInvitation) {
                    if (\in_array($pendingInvitation->getId(), $matchedIds, true)) {
                        continue;
                    }
                    $this->acceptInvitationForUser($pendingInvitation, $user, FriendRequest::STATUS_PENDING, $entityManager);
                }

                $session->remove('invitation_token');
                $entityManager->flush();

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('registration/register.html.twig', [
            'captcha_question' => $session->get('captcha_question'),
            'invited_by' => $activeInvitation?->getSender()?->getEmail(),
            'invited_email' => $activeInvitation?->getRecipientEmail(),
        ]);
    }

    private function acceptInvitationForUser(
        FriendInvitation $invitation,
        User $newUser,
        string $friendRequestStatus,
        EntityManagerInterface $entityManager,
    ): void {
        $friendRequest = new FriendRequest();
        $friendRequest->setRequester($invitation->getSender());
        $friendRequest->setReceiver($newUser);
        $friendRequest->setStatus($friendRequestStatus);
        $entityManager->persist($friendRequest);

        $invitation->markAccepted();
    }

    #[Route('/register/check-email', name: 'app_check_email', methods: ['POST'])]
    public function checkEmail(Request $request, EntityManagerInterface $entityManager, RateLimiterFactoryInterface $registerLimiter): Response
    {
        // Rate limiting for check-email too
        $limiter = $registerLimiter->create($request->getClientIp());
        if (false === $limiter->consume(1)->isAccepted()) {
            return $this->json(['error' => 'Too many requests'], 429);
        }

        $email = $request->getPayload()->get('email');
        if (!$email) {
            return $this->json(['exists' => false]);
        }

        $user = $entityManager->getRepository(User::class)->findOneBy(['email' => $email]);

        return $this->json(['exists' => null !== $user]);
    }
}
