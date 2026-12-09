<?php

declare(strict_types=1);

namespace App\Submission;

use App\Entity\Submission;
use App\Entity\TranslationPack;
use App\Entity\User;
use App\Package\InvalidPluginException;
use App\Package\PluginManifest;
use App\Publishing\PackagePublisher;
use App\Repository\PluginReleaseRepository;
use App\Repository\PluginRepository;
use App\Repository\SubmissionRepository;
use App\Repository\TranslationPackRepository;
use App\Translation\TranslationRules;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Uid\Uuid;

/**
 * Soumissions des utilisateurs (interface web ou clé API).
 *
 * Plugin : normalisation de l'archive → contrôles d'une instance → droits sur l'identifiant (propriétaire) →
 * analyse CVE des lockfiles → publication automatique si la gravité maximale ≤ « moderate », sinon quarantaine
 * en attendant la revue d'un administrateur.
 * Traduction : fichier(s) i18n/<langue>.json validés puis fusionnés dans le paquet (domaine, langue), publiés aussitôt.
 */
final readonly class SubmissionService
{
    private const array SEVERITY = ['none' => 'aucune', 'low' => 'faible', 'moderate' => 'moyenne', 'unknown' => 'inconnue', 'high' => 'élevée', 'critical' => 'critique'];

    public function __construct(
        private ArchiveNormalizer $normalizer,
        private OsvScanner $scanner,
        private PackagePublisher $publisher,
        private PluginRepository $plugins,
        private PluginReleaseRepository $releases,
        private SubmissionRepository $submissions,
        private TranslationPackRepository $packs,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        #[Autowire('%env(resolve:MARKET_STORAGE_DIR)%')] private string $storageDir,
    ) {
    }

    public function submitPlugin(User $user, string $file, string $originalName, string $channel, ?string $sourceUrl, string $changelog): Submission
    {
        $submission = new Submission($user, Submission::KIND_PLUGIN, $channel, self::name($originalName), $sourceUrl, mb_substr(trim($changelog), 0, 2000));
        $this->em->persist($submission);
        $zip = null;
        try {
            ['zip' => $zip, 'lockfiles' => $lockfiles] = $this->normalizer->normalizePlugin($file);
            $manifest = $this->publisher->inspect($zip)['manifest'];
            $submission->identify($manifest->id, $manifest->version);
            $this->assertCanPublish($user, $manifest);

            $scan = $this->scanner->scan($lockfiles);
            $submission->attachScan($scan);
            if (OsvScanner::allowsAutoPublish($scan['maxSeverity'])) {
                $this->publisher->publish($zip, $submission->getChangelog(), $user, $sourceUrl);
                $submission->published('Publié automatiquement (gravité maximale : '.self::SEVERITY[$scan['maxSeverity']].').');
            } else {
                $submission->awaitReview($this->quarantine($zip), $scan['checked']
                    ? 'Vulnérabilité de gravité « '.self::SEVERITY[$scan['maxSeverity']].' » : revue par un administrateur.'
                    : 'Analyse des dépendances impossible : revue par un administrateur.');
            }
        } catch (InvalidPluginException $e) {
            $submission->invalid($e->getMessage());
        } finally {
            if (null !== $zip) {
                ArchiveNormalizer::discard($zip);
            }
        }
        $this->em->flush();
        $this->logger->info('Soumission de plugin.', ['submission' => (string) $submission->getId(), 'user' => (string) $user->getId(), 'plugin' => $submission->getPluginId(), 'version' => $submission->getVersion(), 'status' => $submission->getStatus()]);

        return $submission;
    }

    /**
     * Fichier JSON unique (i18n/<langue>.json) ou archive zip / tar / tar.gz de tels fichiers, d'un même domaine.
     */
    public function submitTranslations(User $user, string $file, string $originalName, string $channel): Submission
    {
        $submission = new Submission($user, Submission::KIND_TRANSLATION, $channel, self::name($originalName));
        $this->em->persist($submission);
        try {
            $head = (string) file_get_contents($file, length: 8);
            $documents = str_starts_with(ltrim($head), '{')
                ? [self::name($originalName) => self::readJsonFile($file)]
                : $this->translationFiles($this->normalizer->read($file));
            $published = $this->publishTranslations($submission, $documents);
            $submission->published('Traductions publiées : '.implode(', ', array_map(static fn (string $l, int $n): string => $l.' ('.$n.')', array_keys($published), $published)).'.', $published);
        } catch (InvalidPluginException $e) {
            $submission->invalid($e->getMessage());
        }
        $this->em->flush();
        $this->logger->info('Soumission de traductions.', ['submission' => (string) $submission->getId(), 'user' => (string) $user->getId(), 'domain' => $submission->getPluginId(), 'status' => $submission->getStatus()]);

        return $submission;
    }

    /** Revue d'un administrateur : publication du paquet en quarantaine ou refus motivé. */
    public function review(Submission $submission, User $admin, bool $approve, string $reason): void
    {
        if (Submission::PENDING_REVIEW !== $submission->getStatus() || null === $submission->getQuarantineFile()) {
            throw new InvalidPluginException('Cette soumission n’est pas en attente de revue.');
        }
        $file = $this->quarantineDir().'/'.$submission->getQuarantineFile();
        try {
            if ($approve) {
                $this->publisher->publish($file, $submission->getChangelog(), $submission->getSubmitter(), $submission->getSourceUrl());
            }
            $submission->review($admin, $approve, $approve ? 'Publié après revue.'.('' !== trim($reason) ? ' '.trim($reason) : '') : 'Refusé : '.trim($reason));
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->em->flush();
        $this->logger->info('Revue de soumission.', ['submission' => (string) $submission->getId(), 'admin' => (string) $admin->getId(), 'approved' => $approve]);
    }

    private function assertCanPublish(User $user, PluginManifest $manifest): void
    {
        $plugin = $this->plugins->findOneByPluginId($manifest->id);
        if (null !== $plugin) {
            if (!$user->isAdmin() && true !== $plugin->getOwner()?->getId()->equals($user->getId())) {
                throw new InvalidPluginException(\sprintf('L’identifiant %s appartient à un autre éditeur.', $manifest->id));
            }
            if ($plugin->isDisabled()) {
                throw new InvalidPluginException(\sprintf('%s a été retiré du market par un administrateur.', $manifest->id));
            }
            if (null !== $this->releases->findOneFor($plugin, $manifest->version)) {
                throw new InvalidPluginException(\sprintf('%s %s est déjà publiée : une version publiée est immuable.', $manifest->id, $manifest->version));
            }
        }
        $pending = $this->submissions->findOneBy(['pluginId' => $manifest->id, 'version' => $manifest->version, 'status' => Submission::PENDING_REVIEW]);
        if (null !== $pending) {
            throw new InvalidPluginException(\sprintf('%s %s est déjà en attente de revue.', $manifest->id, $manifest->version));
        }
    }

    /**
     * @param array<string, array<mixed>> $documents nom du fichier → contenu décodé
     *
     * @return array<string, int> langue → nombre de chaînes publiées
     */
    private function publishTranslations(Submission $submission, array $documents): array
    {
        if ([] === $documents) {
            throw new InvalidPluginException('Aucun fichier de traduction (i18n/<langue>.json) dans l’envoi.');
        }
        $domain = null;
        $published = [];
        foreach ($documents as $name => $document) {
            $docDomain = \is_string($document['domain'] ?? null) ? $document['domain'] : '';
            $locale = \is_string($document['locale'] ?? null) ? $document['locale'] : (1 === preg_match('#([a-z]{2,3}(?:-[A-Z]{2})?)\.json$#', $name, $m) ? $m[1] : '');
            if (!TranslationRules::isDomain($docDomain)) {
                throw new InvalidPluginException(\sprintf('%s : champ "domain" attendu ("core" ou identifiant du plugin).', $name));
            }
            if (null !== $domain && $docDomain !== $domain) {
                throw new InvalidPluginException('Tous les fichiers d’un envoi doivent concerner le même domaine.');
            }
            $domain = $docDomain;
            if (!TranslationRules::isLocale($locale)) {
                throw new InvalidPluginException(\sprintf('%s : langue invalide (code ISO, ex. en ou pt-BR ; le français est la langue source).', $name));
            }
            $sources = null;
            if (TranslationRules::CORE !== $domain) {
                $plugin = $this->plugins->findOneByPluginId($domain);
                if (null === $plugin || $plugin->isDisabled()) {
                    throw new InvalidPluginException(\sprintf('Plugin %s inconnu du market ou retiré.', $domain));
                }
                $sources = $plugin->getTranslatableSources();
            }
            $filtered = TranslationRules::filter($document['translations'] ?? null)['entries'];
            if (null !== $sources) {
                $filtered = array_intersect_key($filtered, array_flip($sources));
            }
            if ([] === $filtered) {
                throw new InvalidPluginException(\sprintf('%s : aucune traduction valide (chaîne connue du plugin, paramètres {nom} conservés).', $name));
            }
            if (\count($filtered) > TranslationRules::MAX_ENTRIES) {
                throw new InvalidPluginException(\sprintf('%s : 5000 traductions au plus.', $name));
            }
            $pack = $this->packs->findOneFor($domain, $locale);
            if (null === $pack) {
                $pack = new TranslationPack($domain, $locale);
                $this->em->persist($pack);
            } elseif ($pack->isDisabled()) {
                throw new InvalidPluginException(\sprintf('Les traductions %s / %s ont été retirées par un administrateur.', $domain, $locale));
            }
            $pack->merge($filtered);
            $published[$locale] = \count($filtered) + ($published[$locale] ?? 0);
        }
        $submission->identify((string) $domain, null);

        return $published;
    }

    /**
     * @param array<string, string> $files
     *
     * @return array<string, array<mixed>>
     */
    private function translationFiles(array $files): array
    {
        $documents = [];
        foreach ($files as $path => $content) {
            if (1 === preg_match('#^(i18n/)?sources\.json$#', $path)) {
                continue;
            }
            if (1 !== preg_match('#^(i18n/)?[a-z]{2,3}(-[A-Z]{2})?\.json$#', $path)) {
                throw new InvalidPluginException(\sprintf('Fichier inattendu : %s (seulement i18n/<langue>.json).', $path));
            }
            $documents[$path] = self::decode($content, $path);
        }

        return $documents;
    }

    /** @return array<mixed> */
    private static function readJsonFile(string $file): array
    {
        if ((int) filesize($file) > 4 * 1024 * 1024) {
            throw new InvalidPluginException('Fichier de traduction trop volumineux (4 Mo au plus).');
        }

        return self::decode((string) file_get_contents($file), 'fichier');
    }

    /** @return array<mixed> */
    private static function decode(string $content, string $name): array
    {
        try {
            $data = json_decode($content, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidPluginException(\sprintf('%s n’est pas un JSON valide.', $name));
        }

        return \is_array($data) ? $data : throw new InvalidPluginException(\sprintf('%s : objet JSON attendu.', $name));
    }

    private function quarantine(string $zip): string
    {
        $dir = $this->quarantineDir();
        if (!is_dir($dir) && !mkdir($dir, 0o750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Quarantaine inaccessible.');
        }
        $name = Uuid::v4().'.zip';
        if (!copy($zip, $dir.'/'.$name)) {
            throw new \RuntimeException('Mise en quarantaine impossible.');
        }
        chmod($dir.'/'.$name, 0o640);

        return $name;
    }

    private function quarantineDir(): string
    {
        return $this->storageDir.'/quarantine';
    }

    private static function name(string $originalName): string
    {
        $name = preg_replace('/[^\pL\pN._ -]/u', '_', basename($originalName)) ?? 'archive';

        return mb_substr('' !== $name ? $name : 'archive', 0, 255);
    }
}
