<?php

declare(strict_types=1);

namespace App\Entity;

use App\Package\PluginManifest;
use App\Package\PluginType;
use App\Repository\PluginRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** Plugin du catalogue. Ses informations sont celles du manifeste de sa dernière version publiée. */
#[ORM\Entity(repositoryClass: PluginRepository::class)]
#[ORM\Table(name: 'market_plugin')]
class Plugin
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 80)]
    private string $name;

    #[ORM\Column(length: 80)]
    private string $vendor;

    #[ORM\Column(length: 300)]
    private string $summary;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    #[ORM\Column(length: 32)]
    private string $latestVersion;

    #[ORM\Column(length: 16, enumType: PluginType::class, options: ['default' => 'feature'])]
    private PluginType $type = PluginType::Feature;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Éditeur propriétaire : seul lui (ou un administrateur) publie de nouvelles versions. Null = administrateurs seulement. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $owner = null;

    /** Dépôt des sources (https), indiqué à la soumission. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $sourceUrl = null;

    /** @var list<string>|null chaînes traduisibles de la dernière version (i18n/sources.json), pour valider les traductions soumises */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $translatableSources = null;

    /** Retiré par un administrateur : absent du catalogue, téléchargements refusés, signalé aux instances. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    #[ORM\Column(length: 500, options: ['default' => ''])]
    private string $disabledReason = '';

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, PluginRelease> */
    #[ORM\OneToMany(targetEntity: PluginRelease::class, mappedBy: 'plugin')]
    private Collection $releases;

    public function __construct(
        #[ORM\Column(length: 64, unique: true)]
        private string $pluginId,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->releases = new ArrayCollection();
    }

    /** Les champs affichés suivent la version la plus récente publiée. */
    public function describe(PluginManifest $manifest, string $latestVersion): void
    {
        \assert($manifest->id === $this->pluginId);
        $this->name = $manifest->name;
        $this->vendor = $manifest->vendor;
        $this->description = $manifest->description;
        $this->summary = mb_substr($manifest->description, 0, 300);
        $this->latestVersion = $latestVersion;
        $this->type = $manifest->type;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): void
    {
        $this->owner = $owner;
    }

    public function getSourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function setSourceUrl(?string $sourceUrl): void
    {
        $this->sourceUrl = $sourceUrl;
    }

    /** @return list<string>|null */
    public function getTranslatableSources(): ?array
    {
        return $this->translatableSources;
    }

    /** @param list<string>|null $sources */
    public function setTranslatableSources(?array $sources): void
    {
        $this->translatableSources = $sources;
    }

    public function isDisabled(): bool
    {
        return null !== $this->disabledAt;
    }

    public function getDisabledAt(): ?\DateTimeImmutable
    {
        return $this->disabledAt;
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

    /** Version la plus récente encore disponible (après retrait d'une version). */
    public function setLatestVersion(string $version): void
    {
        $this->latestVersion = $version;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPluginId(): string
    {
        return $this->pluginId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getVendor(): string
    {
        return $this->vendor;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getType(): PluginType
    {
        return $this->type;
    }

    public function getLatestVersion(): string
    {
        return $this->latestVersion;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
