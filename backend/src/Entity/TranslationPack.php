<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TranslationPackRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Traductions validées d'un domaine (« core » ou un plugin) dans une langue, diffusées à toutes les instances. */
#[ORM\Entity(repositoryClass: TranslationPackRepository::class)]
#[ORM\Table(name: 'market_translation_pack')]
#[ORM\UniqueConstraint(name: 'market_translation_pack_key', columns: ['domain', 'locale'])]
class TranslationPack
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column]
    private int $version = 0;

    /** @var array<string, string> */
    #[ORM\Column(type: Types::JSON)]
    private array $entries = [];

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** Retiré par un administrateur : n'est plus diffusé aux instances. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    #[ORM\Column(length: 500, options: ['default' => ''])]
    private string $disabledReason = '';

    public function __construct(
        #[ORM\Column(length: 64)] private string $domain,
        #[ORM\Column(length: 16)] private string $locale,
    ) {
        $this->id = Uuid::v7();
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @param array<string, string> $entries les traductions acceptées remplacent les précédentes pour les mêmes sources */
    public function merge(array $entries): void
    {
        $merged = $entries + $this->entries;
        ksort($merged, \SORT_STRING);
        $this->entries = $merged;
        ++$this->version;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function isDisabled(): bool
    {
        return null !== $this->disabledAt;
    }

    public function getDisabledReason(): string
    {
        return $this->disabledReason;
    }

    public function disable(string $reason): void
    {
        $this->disabledAt = new \DateTimeImmutable();
        $this->disabledReason = mb_substr(trim($reason), 0, 500);
    }

    public function enable(): void
    {
        $this->disabledAt = null;
        $this->disabledReason = '';
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /** @return array<string, string> */
    public function getEntries(): array
    {
        return $this->entries;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
