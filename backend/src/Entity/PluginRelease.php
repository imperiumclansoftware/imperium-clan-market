<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\PluginReleaseRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Version publiée, immuable : un couple plugin + version n'est jamais republié avec un autre contenu.
 * L'archive est stockée hors de public/ sous un nom aléatoire et servie par le contrôleur.
 */
#[ORM\Entity(repositoryClass: PluginReleaseRepository::class)]
#[ORM\Table(name: 'plugin_release')]
#[ORM\UniqueConstraint(columns: ['plugin_id', 'version'])]
class PluginRelease
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column]
    private \DateTimeImmutable $publishedAt;

    /** Version retirée par un administrateur : plus téléchargeable, signalée aux instances. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    #[ORM\Column(length: 500, options: ['default' => ''])]
    private string $disabledReason = '';

    /** @var array<string, string> plugins requis par cette version : identifiant → contrainte (plugin.json) */
    #[ORM\Column(type: Types::JSON, options: ['default' => '{}'])]
    private array $dependencies = [];

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'releases')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Plugin $plugin,
        #[ORM\Column(length: 32)]
        private string $version,
        #[ORM\Column(length: 64)]
        private string $coreConstraint,
        #[ORM\Column(type: Types::TEXT)]
        private string $changelog,
        #[ORM\Column]
        private int $size,
        #[ORM\Column(length: 64)]
        private string $sha256,
        #[ORM\Column(length: 64)]
        private string $keyId,
        #[ORM\Column(length: 100)]
        private string $signature,
        #[ORM\Column(length: 64)]
        private string $storageFile,
    ) {
        $this->id = Uuid::v7();
        $this->publishedAt = new \DateTimeImmutable();
    }

    /** @param array<string, string> $dependencies */
    public function setDependencies(array $dependencies): void
    {
        $this->dependencies = $dependencies;
    }

    /** @return array<string, string> */
    public function getDependencies(): array
    {
        return $this->dependencies;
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

    public function getPlugin(): Plugin
    {
        return $this->plugin;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getCoreConstraint(): string
    {
        return $this->coreConstraint;
    }

    public function getChangelog(): string
    {
        return $this->changelog;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }

    public function getKeyId(): string
    {
        return $this->keyId;
    }

    public function getSignature(): string
    {
        return $this->signature;
    }

    public function getStorageFile(): string
    {
        return $this->storageFile;
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }
}
