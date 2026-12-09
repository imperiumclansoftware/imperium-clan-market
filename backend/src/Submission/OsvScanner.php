<?php

declare(strict_types=1);

namespace App\Submission;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Analyse des dépendances déclarées par un paquet (composer.lock, package-lock.json) auprès de la base
 * publique OSV.dev. Seules les dépendances d'exécution sont vérifiées (pas les dépendances de développement).
 *
 * Gravité retenue par vulnérabilité : celle de la base (GitHub Advisory), sinon le score CVSS v3 calculé,
 * sinon « unknown ». Gravité maximale ≤ « moderate » : publication automatique ; au-delà (ou analyse impossible)
 * : revue par un administrateur.
 */
final readonly class OsvScanner
{
    public const array ORDER = ['none' => 0, 'low' => 1, 'moderate' => 2, 'unknown' => 3, 'high' => 4, 'critical' => 5];
    public const string AUTO_PUBLISH_MAX = 'moderate';
    private const int MAX_PACKAGES = 3000;
    private const int MAX_DETAILS = 60;

    public function __construct(
        private HttpClientInterface $client,
        private LoggerInterface $logger,
        #[Autowire('%env(MARKET_OSV_URL)%')] private string $baseUrl,
    ) {
    }

    public static function allowsAutoPublish(string $maxSeverity): bool
    {
        return (self::ORDER[$maxSeverity] ?? 99) <= self::ORDER[self::AUTO_PUBLISH_MAX];
    }

    /**
     * @param array<string, string> $lockfiles nom → contenu
     *
     * @return array{checked: bool, maxSeverity: string, packages: int, findings: list<array{id: string, package: string, version: string, ecosystem: string, severity: string, summary: string}>, notes: list<string>}
     */
    public function scan(array $lockfiles): array
    {
        $notes = [];
        $packages = [];
        foreach ($lockfiles as $name => $content) {
            try {
                $parsed = 'composer.lock' === $name ? self::composer($content) : self::npm($content);
            } catch (\JsonException) {
                return self::report(false, 'unknown', 0, [], [\sprintf('%s illisible : analyse impossible.', $name)]);
            }
            $notes[] = \sprintf('%s : %d dépendance(s) d’exécution.', $name, \count($parsed));
            $packages = [...$packages, ...$parsed];
        }
        if ([] === $lockfiles) {
            return self::report(true, 'none', 0, [], ['Aucun fichier de dépendances (composer.lock, package-lock.json) : dépendances non vérifiées.']);
        }
        $packages = array_values(array_unique($packages, \SORT_REGULAR));
        if (\count($packages) > self::MAX_PACKAGES) {
            return self::report(false, 'unknown', \count($packages), [], ['Trop de dépendances pour l’analyse automatique.']);
        }

        try {
            $hits = $this->query($packages);
            $details = $this->details(array_slice(array_values(array_unique(array_merge(...array_values($hits ?: [[]])))), 0, self::MAX_DETAILS));
        } catch (HttpException|\JsonException|\UnexpectedValueException $e) {
            $this->logger->warning('Analyse OSV impossible.', ['error' => $e->getMessage()]);

            return self::report(false, 'unknown', \count($packages), [], [...$notes, 'Base OSV.dev injoignable : analyse impossible, revue manuelle.']);
        }

        $findings = [];
        $max = 'none';
        foreach ($hits as $index => $ids) {
            $package = $packages[$index];
            foreach ($ids as $id) {
                $detail = $details[$id] ?? ['severity' => 'unknown', 'summary' => ''];
                if ('withdrawn' === $detail['severity']) {
                    continue;
                }
                $findings[] = ['id' => $id, 'package' => $package['name'], 'version' => $package['version'], 'ecosystem' => $package['ecosystem'], 'severity' => $detail['severity'], 'summary' => $detail['summary']];
                if (self::ORDER[$detail['severity']] > self::ORDER[$max]) {
                    $max = $detail['severity'];
                }
            }
        }
        usort($findings, static fn (array $a, array $b): int => self::ORDER[$b['severity']] <=> self::ORDER[$a['severity']]);

        return self::report(true, $max, \count($packages), \array_slice($findings, 0, 200), $notes);
    }

    /**
     * @param list<array{name: string, version: string, ecosystem: string}> $packages
     *
     * @return array<int, list<string>> indice du paquet → identifiants des vulnérabilités
     */
    private function query(array $packages): array
    {
        $hits = [];
        foreach (array_chunk($packages, 1000, true) as $chunk) {
            $response = $this->client->request('POST', rtrim($this->baseUrl, '/').'/v1/querybatch', [
                'json' => ['queries' => array_values(array_map(static fn (array $p): array => ['package' => ['name' => $p['name'], 'ecosystem' => $p['ecosystem']], 'version' => $p['version']], $chunk))],
                'timeout' => 20,
                'max_duration' => 40,
            ]);
            $data = json_decode($response->getContent(), true, 16, \JSON_THROW_ON_ERROR);
            $results = \is_array($data) && \is_array($data['results'] ?? null) ? $data['results'] : throw new \UnexpectedValueException('Réponse OSV inattendue.');
            foreach (array_keys($chunk) as $position => $index) {
                $result = $results[$position] ?? null;
                $vulns = \is_array($result) ? ($result['vulns'] ?? []) : [];
                $ids = [];
                foreach (\is_array($vulns) ? $vulns : [] as $vuln) {
                    if (\is_array($vuln) && \is_string($vuln['id'] ?? null) && 1 === preg_match('/^[A-Za-z0-9._:-]{3,64}$/', $vuln['id'])) {
                        $ids[] = $vuln['id'];
                    }
                }
                if ([] !== $ids) {
                    $hits[$index] = $ids;
                }
            }
        }

        return $hits;
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, array{severity: string, summary: string}>
     */
    private function details(array $ids): array
    {
        $responses = [];
        foreach ($ids as $id) {
            $responses[$id] = $this->client->request('GET', rtrim($this->baseUrl, '/').'/v1/vulns/'.rawurlencode($id), ['timeout' => 20]);
        }
        $details = [];
        foreach ($responses as $id => $response) {
            $data = json_decode($response->getContent(), true, 64, \JSON_THROW_ON_ERROR);
            $data = \is_array($data) ? $data : [];
            $details[$id] = [
                'severity' => isset($data['withdrawn']) ? 'withdrawn' : self::severity($data),
                'summary' => mb_substr(\is_string($data['summary'] ?? null) ? $data['summary'] : '', 0, 300),
            ];
        }

        return $details;
    }

    /** @param array<mixed> $vuln */
    private static function severity(array $vuln): string
    {
        $specific = $vuln['database_specific'] ?? null;
        $declared = \is_array($specific) ? ($specific['severity'] ?? null) : null;
        if (\is_string($declared)) {
            $normalized = match (strtolower($declared)) {
                'low' => 'low',
                'moderate', 'medium' => 'moderate',
                'high' => 'high',
                'critical' => 'critical',
                default => null,
            };
            if (null !== $normalized) {
                return $normalized;
            }
        }
        foreach (\is_array($vuln['severity'] ?? null) ? $vuln['severity'] : [] as $entry) {
            if (\is_array($entry) && 'CVSS_V3' === ($entry['type'] ?? null) && \is_string($entry['score'] ?? null)) {
                $score = self::cvss3($entry['score']);
                if (null !== $score) {
                    return match (true) {
                        $score >= 9.0 => 'critical',
                        $score >= 7.0 => 'high',
                        $score >= 4.0 => 'moderate',
                        $score > 0.0 => 'low',
                        default => 'none',
                    };
                }
            }
        }

        return 'unknown';
    }

    /** Score de base CVSS v3.x d'un vecteur (spécification FIRST), null si le vecteur est incomplet. */
    public static function cvss3(string $vector): ?float
    {
        $metrics = [];
        foreach (explode('/', $vector) as $part) {
            [$key, $value] = array_pad(explode(':', $part, 2), 2, '');
            $metrics[$key] = $value;
        }
        $weights = [
            'AV' => ['N' => 0.85, 'A' => 0.62, 'L' => 0.55, 'P' => 0.2],
            'AC' => ['L' => 0.77, 'H' => 0.44],
            'UI' => ['N' => 0.85, 'R' => 0.62],
            'C' => ['H' => 0.56, 'L' => 0.22, 'N' => 0.0],
            'I' => ['H' => 0.56, 'L' => 0.22, 'N' => 0.0],
            'A' => ['H' => 0.56, 'L' => 0.22, 'N' => 0.0],
        ];
        foreach (['AV', 'AC', 'PR', 'UI', 'S', 'C', 'I', 'A'] as $key) {
            if (!isset($metrics[$key])) {
                return null;
            }
        }
        $changed = 'C' === $metrics['S'];
        $pr = ['N' => 0.85, 'L' => $changed ? 0.68 : 0.62, 'H' => $changed ? 0.5 : 0.27][$metrics['PR']] ?? null;
        $av = $weights['AV'][$metrics['AV']] ?? null;
        $ac = $weights['AC'][$metrics['AC']] ?? null;
        $ui = $weights['UI'][$metrics['UI']] ?? null;
        $c = $weights['C'][$metrics['C']] ?? null;
        $i = $weights['I'][$metrics['I']] ?? null;
        $a = $weights['A'][$metrics['A']] ?? null;
        if (null === $pr || null === $av || null === $ac || null === $ui || null === $c || null === $i || null === $a) {
            return null;
        }
        $iss = 1 - ((1 - $c) * (1 - $i) * (1 - $a));
        $impact = $changed ? 7.52 * ($iss - 0.029) - 3.25 * (($iss - 0.02) ** 15) : 6.42 * $iss;
        if ($impact <= 0) {
            return 0.0;
        }
        $exploitability = 8.22 * $av * $ac * $pr * $ui;
        $base = $changed ? min(1.08 * ($impact + $exploitability), 10) : min($impact + $exploitability, 10);

        return ceil(round($base * 100000) / 10000) / 10; // arrondi supérieur à une décimale
    }

    /**
     * @return list<array{name: string, version: string, ecosystem: string}>
     *
     * @throws \JsonException
     */
    private static function composer(string $content): array
    {
        $data = json_decode($content, true, 64, \JSON_THROW_ON_ERROR);
        $out = [];
        foreach (\is_array($data) && \is_array($data['packages'] ?? null) ? $data['packages'] : [] as $package) {
            $name = \is_array($package) ? ($package['name'] ?? null) : null;
            $version = \is_array($package) ? ($package['version'] ?? null) : null;
            if (\is_string($name) && \is_string($version) && 1 === preg_match('#^[a-z0-9_.-]+/[a-z0-9_.-]+$#', $name) && !str_starts_with($version, 'dev-')) {
                $out[] = ['name' => $name, 'version' => ltrim($version, 'v'), 'ecosystem' => 'Packagist'];
            }
        }

        return $out;
    }

    /**
     * @return list<array{name: string, version: string, ecosystem: string}>
     *
     * @throws \JsonException
     */
    private static function npm(string $content): array
    {
        $data = json_decode($content, true, 128, \JSON_THROW_ON_ERROR);
        $out = [];
        $add = static function (string $name, mixed $entry) use (&$out): void {
            if (\is_array($entry) && \is_string($entry['version'] ?? null) && true !== ($entry['dev'] ?? false) && true !== ($entry['link'] ?? false)
                && 1 === preg_match('#^(@[a-z0-9._-]+/)?[a-z0-9._-]+$#', $name) && 1 === preg_match('/^\d+\.\d+\.\d+/', $entry['version'])) {
                $out[] = ['name' => $name, 'version' => $entry['version'], 'ecosystem' => 'npm'];
            }
        };
        if (\is_array($data) && \is_array($data['packages'] ?? null)) { // lockfileVersion 2 et 3
            foreach ($data['packages'] as $path => $entry) {
                if (\is_string($path) && str_contains($path, 'node_modules/')) {
                    $add(substr($path, (int) strrpos($path, 'node_modules/') + 13), $entry);
                }
            }
        } elseif (\is_array($data) && \is_array($data['dependencies'] ?? null)) { // lockfileVersion 1
            $walk = static function (array $deps) use (&$walk, $add): void {
                foreach ($deps as $name => $entry) {
                    $add((string) $name, $entry);
                    if (\is_array($entry) && \is_array($entry['dependencies'] ?? null)) {
                        $walk($entry['dependencies']);
                    }
                }
            };
            $walk($data['dependencies']);
        }

        return $out;
    }

    /**
     * @param list<array{id: string, package: string, version: string, ecosystem: string, severity: string, summary: string}> $findings
     * @param list<string>                                                                                                    $notes
     *
     * @return array{checked: bool, maxSeverity: string, packages: int, findings: list<array{id: string, package: string, version: string, ecosystem: string, severity: string, summary: string}>, notes: list<string>}
     */
    private static function report(bool $checked, string $max, int $packages, array $findings, array $notes): array
    {
        return ['checked' => $checked, 'maxSeverity' => $checked ? $max : 'unknown', 'packages' => $packages, 'findings' => $findings, 'notes' => $notes];
    }
}
