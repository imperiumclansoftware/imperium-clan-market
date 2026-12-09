<?php

declare(strict_types=1);

namespace App\Package;

/**
 * Copie de imperium-clan-central (src/Plugin) : le market applique les mêmes règles que les instances.
 * À extraire dans un paquet commun (SDK) — garder les deux copies synchronisées d’ici là.
 *
 * Extraction défensive d'une archive de plugin (déjà authentifiée par sa signature, mais on ne
 * fait confiance qu'au strict nécessaire) :
 * - chemins relatifs uniquement, sans « .. », « \ », fichier caché ni lien symbolique (zip slip) ;
 * - arborescence imposée : plugin.json, README.md, LICENSE, backend/, frontend/, docs/*.md, i18n/*.json ;
 * - PHP uniquement sous backend/src et backend/migrations, extensions web connues sous frontend/ ;
 * - nombre d'entrées, taille par fichier et taille totale plafonnés (zip bomb), tailles réelles vérifiées.
 */
final class SafeZipExtractor
{
    public const int MAX_ENTRIES = 2000;
    public const int MAX_FILE_BYTES = 10 * 1024 * 1024;
    public const int MAX_TOTAL_BYTES = 100 * 1024 * 1024;

    private const array ROOT_FILES = ['plugin.json', 'README.md', 'LICENSE'];
    private const array FRONTEND_EXTENSIONS = ['js', 'mjs', 'json', 'css', 'svg', 'png', 'webp', 'jpg', 'woff2', 'txt'];
    private const int S_IFMT = 0170000;
    private const int S_IFREG = 0100000;
    private const int S_IFDIR = 0040000;

    public function extract(string $archive, string $target): void
    {
        if (file_exists($target)) {
            throw new \LogicException('Le répertoire cible existe déjà.');
        }

        $zip = new \ZipArchive();
        if (true !== $zip->open($archive, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS)) {
            throw new InvalidPluginException('Archive du plugin illisible.');
        }

        try {
            $entries = $this->inspect($zip);
            if (!isset($entries['plugin.json'])) {
                throw new InvalidPluginException('plugin.json absent de la racine de l\'archive.');
            }

            if (!mkdir($target, 0o755, true)) {
                throw new \RuntimeException('Création du répertoire du plugin impossible.');
            }
            foreach ($entries as $name => [$index, $size]) {
                $this->extractEntry($zip, $index, $size, $target.'/'.$name);
            }
        } catch (\Throwable $e) {
            if (is_dir($target)) {
                self::removeTree($target);
            }
            throw $e;
        } finally {
            $zip->close();
        }
    }

    public static function removeTree(string $dir): void
    {
        if (is_link($dir) || !is_dir($dir)) {
            @unlink($dir);

            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            \assert($item instanceof \SplFileInfo);
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    /** @return array<string, array{int, int}> fichier → [index, taille] */
    private function inspect(\ZipArchive $zip): array
    {
        if ($zip->numFiles < 1 || $zip->numFiles > self::MAX_ENTRIES) {
            throw new InvalidPluginException(\sprintf('L\'archive doit contenir entre 1 et %d entrées.', self::MAX_ENTRIES));
        }

        $files = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stat = $zip->statIndex($i);
            if (false === $stat) {
                throw new InvalidPluginException('Entrée d\'archive illisible.');
            }
            $name = $stat['name'];
            $isDir = str_ends_with($name, '/');
            $path = $isDir ? substr($name, 0, -1) : $name;

            $this->assertSafePath($path);
            $this->assertRegularEntry($zip, $i, $isDir, $path);

            if ($isDir) {
                continue;
            }
            $this->assertAllowedFile($path);

            $size = $stat['size'];
            $total += $size;
            if ($size > self::MAX_FILE_BYTES || $total > self::MAX_TOTAL_BYTES) {
                throw new InvalidPluginException('Archive trop volumineuse une fois décompressée.');
            }
            if (isset($files[$path])) {
                throw new InvalidPluginException(\sprintf('Entrée en double : %s.', $path));
            }
            $files[$path] = [$i, $size];
        }

        return $files;
    }

    private function assertSafePath(string $path): void
    {
        if ('' === $path || \strlen($path) > 255 || 1 !== preg_match('#^[A-Za-z0-9_\-./@]+$#', $path)) {
            throw new InvalidPluginException('Nom de fichier non autorisé dans l\'archive.');
        }
        foreach (explode('/', $path) as $segment) {
            // Pas de segment vide (« // » ou « /x »), pas de « . », « .. » ni de fichier caché (.htaccess, .user.ini…).
            if ('' === $segment || str_starts_with($segment, '.')) {
                throw new InvalidPluginException(\sprintf('Chemin non autorisé dans l\'archive : %s.', $path));
            }
        }
    }

    private function assertRegularEntry(\ZipArchive $zip, int $index, bool $isDir, string $path): void
    {
        $opsys = 0;
        $attr = 0;
        $zip->getExternalAttributesIndex($index, $opsys, $attr);
        $mode = \is_int($attr) ? ($attr >> 16) & self::S_IFMT : 0;
        if (\ZipArchive::OPSYS_UNIX === $opsys && 0 !== $mode && $mode !== ($isDir ? self::S_IFDIR : self::S_IFREG)) {
            throw new InvalidPluginException(\sprintf('Lien symbolique ou fichier spécial refusé : %s.', $path));
        }
    }

    private function assertAllowedFile(string $path): void
    {
        $extension = strtolower(pathinfo($path, \PATHINFO_EXTENSION));
        $allowed = match (true) {
            \in_array($path, self::ROOT_FILES, true) => true,
            str_starts_with($path, 'backend/src/'), str_starts_with($path, 'backend/migrations/') => \in_array($extension, ['php', 'yaml'], true),
            str_starts_with($path, 'backend/') => \in_array($extension, ['yaml', 'json', 'md'], true),
            str_starts_with($path, 'frontend/') => \in_array($extension, self::FRONTEND_EXTENSIONS, true),
            // Documentation technique (Markdown seulement, affichée dans l'espace Documentation des administrateurs).
            str_starts_with($path, 'docs/') => 'md' === $extension && 1 === preg_match('#^docs/[a-z0-9][a-z0-9-]*\.md$#', $path),
            // Chaînes traduisibles (sources.json) et traductions livrées (<locale>.json), lues comme données JSON.
            str_starts_with($path, 'i18n/') => 1 === preg_match('#^i18n/(sources|[a-z]{2,3}(-[A-Z]{2})?)\.json$#', $path),
            default => false,
        };
        if (!$allowed) {
            throw new InvalidPluginException(\sprintf('Fichier non autorisé à cet emplacement : %s.', $path));
        }
    }

    private function extractEntry(\ZipArchive $zip, int $index, int $size, string $destination): void
    {
        $dir = \dirname($destination);
        if (!is_dir($dir) && !mkdir($dir, 0o755, true)) {
            throw new \RuntimeException('Création de répertoire impossible.');
        }

        $in = $zip->getStreamIndex($index);
        $out = fopen($destination, 'x');
        if (false === $in || false === $out) {
            throw new InvalidPluginException('Extraction impossible.');
        }
        try {
            // On lit au plus taille déclarée + 1 octet : une entrée qui ment sur sa taille est détectée.
            $written = stream_copy_to_stream($in, $out, $size + 1);
        } finally {
            fclose($in);
            fclose($out);
        }
        if ($written !== $size) {
            throw new InvalidPluginException('Taille réelle d\'un fichier différente de celle déclarée.');
        }
        chmod($destination, 0o644);
    }
}
