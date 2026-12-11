<?php

declare(strict_types=1);

namespace App\Submission;

use App\Package\InvalidPluginException;
use App\Package\SafeZipExtractor;

/**
 * Lit une archive soumise (zip, tar ou tar.gz, détectés par leur signature et non par l'extension) et la
 * réécrit en zip « propre » : chemins relatifs sûrs, fichiers ordinaires seulement, tailles plafonnées
 * (bombe de décompression), fichiers cachés et __MACOSX ignorés, dossier racine unique retiré.
 * Les fichiers de dépendances à la racine (composer.lock, package-lock.json) sont mis de côté pour l'analyse
 * CVE et ne sont pas livrés. Le zip produit passe ensuite les contrôles habituels (SafeZipExtractor).
 *
 * Le lecteur tar est volontairement minimal (ustar, en-têtes longs GNU et pax pour le chemin) : pas de
 * PharData, pas de lien symbolique ni physique, pas de fichier spécial.
 */
final class ArchiveNormalizer
{
    public const int MAX_UPLOAD_BYTES = 50 * 1024 * 1024;
    public const array LOCKFILES = ['composer.lock', 'package-lock.json'];
    private const int MAX_ENTRIES = 2000;
    private const int MAX_FILE_BYTES = 10 * 1024 * 1024;
    private const int MAX_LOCKFILE_BYTES = 8 * 1024 * 1024;
    private const int MAX_TOTAL_BYTES = 100 * 1024 * 1024;
    private const string SAFE_PATH = '#^[A-Za-z0-9_@+~-][A-Za-z0-9._@+~-]*(/[A-Za-z0-9_@+~-][A-Za-z0-9._@+~-]*)*$#';

    /**
     * Fichiers de l'archive (chemin relatif → contenu), après retrait du dossier racine unique.
     *
     * @return array<string, string>
     */
    public function read(string $file): array
    {
        $size = is_file($file) ? (int) filesize($file) : 0;
        if ($size < 1 || $size > self::MAX_UPLOAD_BYTES) {
            throw new InvalidPluginException('Archive absente ou de plus de 50 Mo.');
        }
        $head = (string) file_get_contents($file, length: 512);
        $files = match (true) {
            str_starts_with($head, "PK\x03\x04") => $this->readZip($file),
            str_starts_with($head, "\x1f\x8b") => $this->readTar('compress.zlib://'.$file),
            'ustar' === substr($head, 257, 5) => $this->readTar($file),
            default => throw new InvalidPluginException('Format non reconnu : archive zip, tar ou tar.gz attendue.'),
        };

        return self::stripRoot($files);
    }

    /**
     * Réécrit un paquet de plugin en zip (sans les fichiers de dépendances).
     *
     * @return array{zip: string, lockfiles: array<string, string>} chemin du zip temporaire (à supprimer par l'appelant)
     */
    public function normalizePlugin(string $file): array
    {
        $files = $this->read($file);
        $lockfiles = [];
        foreach (self::LOCKFILES as $lockfile) {
            if (isset($files[$lockfile])) {
                if (\strlen($files[$lockfile]) > self::MAX_LOCKFILE_BYTES) {
                    throw new InvalidPluginException(\sprintf('%s trop volumineux (8 Mo au plus).', $lockfile));
                }
                $lockfiles[$lockfile] = $files[$lockfile];
                unset($files[$lockfile]);
            }
        }
        if (!isset($files['plugin.json'])) {
            throw new InvalidPluginException('plugin.json introuvable à la racine de l’archive (ou dans son dossier racine unique).');
        }

        $zip = sys_get_temp_dir().'/market-normalized-'.bin2hex(random_bytes(8)).'.zip';
        $archive = new \ZipArchive();
        if (true !== $archive->open($zip, \ZipArchive::CREATE | \ZipArchive::EXCL)) {
            throw new \RuntimeException('Création de l’archive normalisée impossible.');
        }
        ksort($files, \SORT_STRING);
        foreach ($files as $path => $content) {
            $archive->addFromString($path, $content);
        }
        $archive->close();

        return ['zip' => $zip, 'lockfiles' => $lockfiles];
    }

    /** @return array<string, string> */
    private function readZip(string $file): array
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($file, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS)) {
            throw new InvalidPluginException('Archive zip illisible.');
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new InvalidPluginException(\sprintf('L’archive doit contenir entre 1 et %d entrées.', self::MAX_ENTRIES));
            }
            $files = [];
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i);
                if (false === $stat) {
                    throw new InvalidPluginException('Entrée d’archive illisible.');
                }
                $name = $stat['name'];
                if (str_ends_with($name, '/')) {
                    continue; // dossier
                }
                $zip->getExternalAttributesIndex($i, $opsys, $attr);
                $mode = \is_int($attr) ? ($attr >> 16) & 0o170000 : 0;
                if (\ZipArchive::OPSYS_UNIX === $opsys && 0 !== $mode && 0o100000 !== $mode) {
                    throw new InvalidPluginException(\sprintf('Lien symbolique ou fichier spécial refusé : %s.', mb_substr($name, 0, 200)));
                }
                $path = self::path($name);
                if (null === $path) {
                    continue;
                }
                $total += $stat['size'];
                self::checkSize($stat['size'], $total, $path);
                // Longueur = taille déclarée + 1 (≥ 1, 0 voudrait dire « tout ») : ZipArchive réserve d'emblée un tampon de
                // cette longueur et le garde, un plafond fixe (10 Mo) par fichier épuisait la mémoire dès ~25 fichiers.
                // Une taille réelle différente de la taille déclarée est refusée juste après.
                $content = $zip->getFromIndex($i, $stat['size'] + 1);
                if (false === $content || \strlen($content) !== $stat['size']) {
                    throw new InvalidPluginException(\sprintf('Taille réelle de %s différente de celle déclarée.', $path));
                }
                self::add($files, $path, $content);
            }

            return $files;
        } finally {
            $zip->close();
        }
    }

    /** @return array<string, string> */
    private function readTar(string $source): array
    {
        $in = @fopen($source, 'rb');
        if (false === $in) {
            throw new InvalidPluginException('Archive tar illisible.');
        }
        try {
            $files = [];
            $total = 0;
            $entries = 0;
            $longName = null;
            while (true) {
                $header = self::readExactly($in, 512);
                if (null === $header || '' === trim($header, "\0")) {
                    break; // fin d'archive
                }
                if (++$entries > self::MAX_ENTRIES * 2) {
                    throw new InvalidPluginException('Trop d’entrées dans l’archive.');
                }
                self::checkChecksum($header);
                $sizeField = substr($header, 124, 12);
                if (\ord($sizeField[0]) >= 0x80) {
                    throw new InvalidPluginException('Fichier trop volumineux dans l’archive.');
                }
                $size = (int) octdec(trim($sizeField, " \0"));
                $type = $header[156];
                $name = rtrim(substr($header, 0, 100), "\0");
                if ('ustar' === substr($header, 257, 5)) {
                    $prefix = rtrim(substr($header, 345, 155), "\0");
                    $name = '' !== $prefix ? $prefix.'/'.$name : $name;
                }
                if (null !== $longName) {
                    $name = $longName;
                    $longName = null;
                }
                if (\in_array($type, ['L', 'x', 'g'], true)) {
                    if ($size > 64 * 1024) {
                        throw new InvalidPluginException('En-tête d’archive trop long.');
                    }
                    $data = self::readData($in, $size);
                    if ('L' === $type) {
                        $longName = rtrim($data, "\0");
                    } elseif ('x' === $type && 1 === preg_match('/(?:^|\n)\d+ path=([^\n]*)\n/', $data, $m)) {
                        $longName = $m[1];
                    }
                    continue;
                }
                if ('5' === $type) {
                    self::readData($in, $size);
                    continue;
                }
                if ('0' !== $type && "\0" !== $type) {
                    throw new InvalidPluginException(\sprintf('Lien ou fichier spécial refusé : %s.', mb_substr($name, 0, 200)));
                }
                $total += $size;
                $path = self::path($name);
                self::checkSize($size, $total, $path ?? $name);
                $content = self::readData($in, $size);
                if (null !== $path) {
                    self::add($files, $path, $content);
                }
            }
            if ([] === $files) {
                throw new InvalidPluginException('Archive vide.');
            }

            return $files;
        } finally {
            fclose($in);
        }
    }

    /** Chemin normalisé, ou null pour un fichier ignoré (caché, __MACOSX). Refuse tout chemin dangereux. */
    private static function path(string $name): ?string
    {
        $name = preg_replace('#^\./+#', '', $name) ?? '';
        if (1 === preg_match('#(^|/)\.\.(/|$)#', $name) || str_starts_with($name, '/') || str_contains($name, '\\')) {
            throw new InvalidPluginException(\sprintf('Chemin non autorisé dans l’archive : %s.', mb_substr($name, 0, 200)));
        }
        if ('' === $name || str_starts_with($name, '__MACOSX/') || 1 === preg_match('#(^|/)\.#', $name)) {
            return null;
        }
        if (\strlen($name) > 255 || 1 !== preg_match(self::SAFE_PATH, $name)) {
            throw new InvalidPluginException(\sprintf('Chemin non autorisé dans l’archive : %s.', mb_substr($name, 0, 200)));
        }

        return $name;
    }

    /** @param array<string, string> $files */
    private static function add(array &$files, string $path, string $content): void
    {
        if (isset($files[$path])) {
            throw new InvalidPluginException(\sprintf('Entrée en double : %s.', $path));
        }
        if (\count($files) >= self::MAX_ENTRIES) {
            throw new InvalidPluginException(\sprintf('L’archive doit contenir %d fichiers au plus.', self::MAX_ENTRIES));
        }
        $files[$path] = $content;
    }

    private static function checkSize(int $size, int $total, string $path): void
    {
        $limit = \in_array($path, self::LOCKFILES, true) ? self::MAX_LOCKFILE_BYTES : self::MAX_FILE_BYTES;
        if ($size < 0 || $size > $limit) {
            throw new InvalidPluginException(\sprintf('Fichier trop volumineux : %s.', $path));
        }
        if ($total > self::MAX_TOTAL_BYTES) {
            throw new InvalidPluginException('Archive trop volumineuse une fois décompressée (100 Mo au plus).');
        }
    }

    private static function checkChecksum(string $header): void
    {
        $expected = (int) octdec(trim(substr($header, 148, 8), " \0"));
        $sum = 0;
        for ($i = 0; $i < 512; ++$i) {
            $sum += $i >= 148 && $i < 156 ? 32 : \ord($header[$i]);
        }
        if ($sum !== $expected) {
            throw new InvalidPluginException('Archive tar corrompue (somme de contrôle).');
        }
    }

    /** @param resource $in */
    private static function readData($in, int $size): string
    {
        $data = 0 === $size ? '' : self::readExactly($in, $size);
        if (null === $data) {
            throw new InvalidPluginException('Archive tar tronquée.');
        }
        $padding = (512 - $size % 512) % 512;
        if ($padding > 0 && null === self::readExactly($in, $padding)) {
            throw new InvalidPluginException('Archive tar tronquée.');
        }

        return $data;
    }

    /** @param resource $in */
    private static function readExactly($in, int $length): ?string
    {
        $data = '';
        while (\strlen($data) < $length && !feof($in)) {
            $chunk = fread($in, max(1, min(65536, $length - \strlen($data))));
            if (false === $chunk || '' === $chunk) {
                break;
            }
            $data .= $chunk;
        }

        return \strlen($data) === $length ? $data : null;
    }

    /**
     * Retire le dossier racine unique (« mon-plugin/plugin.json » → « plugin.json »), fréquent dans les archives.
     *
     * @param array<string, string> $files
     *
     * @return array<string, string>
     */
    private static function stripRoot(array $files): array
    {
        $roots = array_unique(array_map(static fn (string $p): string => str_contains($p, '/') ? explode('/', $p, 2)[0].'/' : $p, array_keys($files)));
        if (1 !== \count($roots) || !str_ends_with($roots[array_key_first($roots)], '/')) {
            return $files;
        }
        $root = $roots[array_key_first($roots)];
        $out = [];
        foreach ($files as $path => $content) {
            $out[substr($path, \strlen($root))] = $content;
        }

        return $out;
    }

    /** Supprime un fichier temporaire produit par normalizePlugin(). */
    public static function discard(string $file): void
    {
        if (is_file($file)) {
            unlink($file);
        } elseif (is_dir($file)) {
            SafeZipExtractor::removeTree($file);
        }
    }
}
