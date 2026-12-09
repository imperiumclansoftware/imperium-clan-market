<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TranslationContributionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Traductions envoyées par une instance, en attente de modération (jamais diffusées avant acceptation). */
#[ORM\Entity(repositoryClass: TranslationContributionRepository::class)]
#[ORM\Table(name: 'market_translation_contribution')]
#[ORM\Index(name: 'market_translation_contribution_status', columns: ['status', 'created_at'])]
class TranslationContribution
{
    public const string PENDING = 'pending';
    public const string ACCEPTED = 'accepted';
    public const string REJECTED = 'rejected';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 16)]
    private string $status = self::PENDING;

    #[ORM\Column(length: 500)]
    private string $reason = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    /** @param array<string, string> $entries texte source → traduction */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Instance $instance,
        #[ORM\Column(length: 64)] private string $domain,
        #[ORM\Column(length: 16)] private string $locale,
        #[ORM\Column(type: Types::JSON)] private array $entries,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function accept(): void
    {
        $this->review(self::ACCEPTED, '');
    }

    public function reject(string $reason): void
    {
        $this->review(self::REJECTED, $reason);
    }

    private function review(string $status, string $reason): void
    {
        if (self::PENDING !== $this->status) {
            throw new \LogicException('Contribution déjà modérée.');
        }
        $this->status = $status;
        $this->reason = mb_substr($reason, 0, 500);
        $this->reviewedAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getInstance(): Instance
    {
        return $this->instance;
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    /** @return array<string, string> */
    public function getEntries(): array
    {
        return $this->entries;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }
}
