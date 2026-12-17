<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string The hashed password
     */
    #[ORM\Column]
    private ?string $password = null;

    #[ORM\OneToMany(mappedBy: 'owner', targetEntity: Gift::class, orphanRemoval: true)]
    private Collection $gifts;

    #[ORM\ManyToMany(targetEntity: Gift::class, mappedBy: 'favoritedBy')]
    private Collection $favoriteGifts;

    #[ORM\OneToMany(mappedBy: 'requester', targetEntity: FriendRequest::class, orphanRemoval: true)]
    private Collection $sentFriendRequests;

    #[ORM\OneToMany(mappedBy: 'receiver', targetEntity: FriendRequest::class, orphanRemoval: true)]
    private Collection $receivedFriendRequests;

    #[ORM\OneToMany(mappedBy: 'sender', targetEntity: FriendInvitation::class, orphanRemoval: true)]
    private Collection $sentFriendInvitations;

    public function __construct()
    {
        $this->gifts = new ArrayCollection();
        $this->favoriteGifts = new ArrayCollection();
        $this->sentFriendRequests = new ArrayCollection();
        $this->receivedFriendRequests = new ArrayCollection();
        $this->sentFriendInvitations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_unique($roles);
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials(): void
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    /**
     * @return Collection<int, Gift>
     */
    public function getGifts(): Collection
    {
        return $this->gifts;
    }

    public function addGift(Gift $gift): static
    {
        if (!$this->gifts->contains($gift)) {
            $this->gifts->add($gift);
            $gift->setOwner($this);
        }

        return $this;
    }

    public function removeGift(Gift $gift): static
    {
        if ($this->gifts->removeElement($gift)) {
            // set the owning side to null (unless already changed)
            if ($gift->getOwner() === $this) {
                $gift->setOwner(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Gift>
     */
    public function getFavoriteGifts(): Collection
    {
        return $this->favoriteGifts;
    }

    public function addFavoriteGift(Gift $favoriteGift): static
    {
        if (!$this->favoriteGifts->contains($favoriteGift)) {
            $this->favoriteGifts->add($favoriteGift);
            $favoriteGift->addFavoritedBy($this);
        }

        return $this;
    }

    public function removeFavoriteGift(Gift $favoriteGift): static
    {
        if ($this->favoriteGifts->removeElement($favoriteGift)) {
            $favoriteGift->removeFavoritedBy($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, FriendRequest>
     */
    public function getSentFriendRequests(): Collection
    {
        return $this->sentFriendRequests;
    }

    public function addSentFriendRequest(FriendRequest $sentFriendRequest): static
    {
        if (!$this->sentFriendRequests->contains($sentFriendRequest)) {
            $this->sentFriendRequests->add($sentFriendRequest);
            $sentFriendRequest->setRequester($this);
        }

        return $this;
    }

    public function removeSentFriendRequest(FriendRequest $sentFriendRequest): static
    {
        if ($this->sentFriendRequests->removeElement($sentFriendRequest)) {
            // set the owning side to null (unless already changed)
            if ($sentFriendRequest->getRequester() === $this) {
                $sentFriendRequest->setRequester(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, FriendRequest>
     */
    public function getReceivedFriendRequests(): Collection
    {
        return $this->receivedFriendRequests;
    }

    public function addReceivedFriendRequest(FriendRequest $receivedFriendRequest): static
    {
        if (!$this->receivedFriendRequests->contains($receivedFriendRequest)) {
            $this->receivedFriendRequests->add($receivedFriendRequest);
            $receivedFriendRequest->setReceiver($this);
        }

        return $this;
    }

    public function removeReceivedFriendRequest(FriendRequest $receivedFriendRequest): static
    {
        if ($this->receivedFriendRequests->removeElement($receivedFriendRequest)) {
            // set the owning side to null (unless already changed)
            if ($receivedFriendRequest->getReceiver() === $this) {
                $receivedFriendRequest->setReceiver(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, FriendInvitation>
     */
    public function getSentFriendInvitations(): Collection
    {
        return $this->sentFriendInvitations;
    }

    public function addSentFriendInvitation(FriendInvitation $invitation): static
    {
        if (!$this->sentFriendInvitations->contains($invitation)) {
            $this->sentFriendInvitations->add($invitation);
            $invitation->setSender($this);
        }

        return $this;
    }

    public function removeSentFriendInvitation(FriendInvitation $invitation): static
    {
        if ($this->sentFriendInvitations->removeElement($invitation)) {
            if ($invitation->getSender() === $this) {
                $invitation->setSender(null);
            }
        }

        return $this;
    }
}
