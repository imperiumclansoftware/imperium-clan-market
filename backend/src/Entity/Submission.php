<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SubmissionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Soumission d'un utilisateur (interface ou clé API) : paquet de plugin ou fichier(s) de traduction.
 * Un plugin passe l'analyse CVE : publié automatiquement si la gravité maximale ne dépasse pas « moderate »,
 * sinon en attente de revue (fichier normalisé conservé en quarantaine hors de public/).
 */
#[ORM\Entity(repositoryClass: SubmissionRepository::class)]
#[ORM\Table(name: 'market_submission')]
#[ORM\Index(name: 'market_submission_status', columns: ['status', 'created_at'])]
class Submission
{
    public const string KIND_PLUGIN = 'plugin';
    public const string KIND_TRANSLATION = 'translation';

    public const string PUBLISHED = 'published';
    public const string PENDING_REVIEW = 'pending_review';
    public const string REJECTED = 'rejected';
    public const string INVALID = 'invalid';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 16)]
    private string $status = self::INVALID;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $pluginId = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $version = null;

    /** @var array<string, int> pour une traduction : langue → nombre de chaînes publiées, ex. {"en": 64} */
    #[ORM\Column(type: Types::JSON)]
    private array $locales = [];

    /** @var array{checked: bool, maxSeverity: string, packages: int, findings: list<array{id: string, package: string, version: string, ecosystem: string, severity: string, summary: string}>, notes: list<string>}|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $scan = null;

    #[ORM\Column(length: 1000, options: ['default' => ''])]
    private string $message = '';

    /** Archive normalisée (zip) en quarantaine, en attendant la revue. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $quarantineFile = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $reviewer = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $submitter,
        #[ORM\Column(length: 16)] private string $kind,
        #[ORM\Column(length: 16)] private string $channel,
        #[ORM\Column(length: 255)] private string $originalName,
        #[ORM\Column(length: 255, nullable: true)] private ?string $sourceUrl = null,
        #[ORM\Column(type: Types::TEXT, options: ['default' => ''])] private string $changelog = '',
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function identify(string $pluginId, ?string $version): void
    {
        $this->pluginId = $pluginId;
        $this->version = $version;
    }

    /** @param array{checked: bool, maxSeverity: string, packages: int, findings: list<array{id: string, package: string, version: string, ecosystem: string, severity: string, summary: string}>, notes: list<string>} $scan */
    public function attachScan(array $scan): void
    {
        $this->scan = $scan;
    }

    /** @param array<string, int> $locales */
    public function published(string $message = '', array $locales = []): void
    {
        $this->status = self::PUBLISHED;
        $this->message = mb_substr($message, 0, 1000);
        $this->locales = $locales;
        $this->quarantineFile = null;
    }

    public function awaitReview(string $quarantineFile, string $message): void
    {
        $this->status = self::PENDING_REVIEW;
        $this->quarantineFile = $quarantineFile;
        $this->message = mb_substr($message, 0, 1000);
    }

    public function invalid(string $message): void
    {
        $this->status = self::INVALID;
        $this->message = mb_substr($message, 0, 1000);
    }

    public function review(User $reviewer, bool $approved, string $message): void
    {
        $this->status = $approved ? self::PUBLISHED : self::REJECTED;
        $this->reviewer = $reviewer;
        $this->reviewedAt = new \DateTimeImmutable();
        $this->message = mb_substr($message, 0, 1000);
        $this->quarantineFile = null;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getSubmitter(): User
    {
        return $this->submitter;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getSourceUrl(): ?string
    {
        return $this->sourceUrl;
    }

    public function getChangelog(): string
    {
        return $this->changelog;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getPluginId(): ?string
    {
        return $this->pluginId;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    /** @return array<string, int> */
    public function getLocales(): array
    {
        return $this->locales;
    }

    /** @return array{checked: bool, maxSeverity: string, packages: int, findings: list<array{id: string, package: string, version: string, ecosystem: string, severity: string, summary: string}>, notes: list<string>}|null */
    public function getScan(): ?array
    {
        return $this->scan;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getQuarantineFile(): ?string
    {
        return $this->quarantineFile;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }

    public function getReviewer(): ?User
    {
        return $this->reviewer;
    }
}
