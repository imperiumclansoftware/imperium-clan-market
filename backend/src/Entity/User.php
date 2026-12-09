<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    /** Nom affiché (éditeur des plugins publiés) ; vide = adresse e-mail. */
    #[ORM\Column(length: 80, options: ['default' => ''])]
    private string $displayName = '';

    /** Compte suspendu : connexion et clés personnelles refusées (UserChecker). */
    #[ORM\Column(options: ['default' => true])]
    private bool $enabled = true;

    #[ORM\Column(options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    public function __construct(
        #[ORM\Column(length: 180, unique: true)]
        private string $email,
    ) {
        // UUID v7 : ordonné dans le temps, bon pour les index. Ce n'est PAS un contrôle d'accès.
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    public function isAdmin(): bool
    {
        return \in_array(self::ROLE_ADMIN, $this->roles, true);
    }

    public function setAdmin(bool $admin): void
    {
        $this->roles = $admin ? [self::ROLE_ADMIN] : [];
    }

    public function getDisplayName(): string
    {
        return '' !== $this->displayName ? $this->displayName : $this->email;
    }

    public function setDisplayName(string $displayName): void
    {
        $this->displayName = mb_substr(trim($displayName), 0, 80);
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function markLoggedIn(): void
    {
        $this->lastLoginAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        \assert('' !== $this->email);

        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): void
    {
        $this->roles = $roles;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    /** Reçoit TOUJOURS un hash produit par UserPasswordHasherInterface, jamais un mot de passe en clair. */
    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }
}
