<?php

declare(strict_types=1);

namespace App\Tests;

/** Fabrique d'archives de test : zip et tar(.gz) écrits à la main (types d'entrées choisis, liens compris). */
final class Support
{
    /**
     * @param array<string, string> $dependencies plugins requis : identifiant → contrainte
     *
     * @return array<string, string> fichiers d'un plugin minimal valide
     */
    public static function pluginFiles(string $version, string $id = 'test.hello', string $namespace = 'Plugin\\Test\\Hello\\', array $dependencies = []): array
    {
        return [
            'plugin.json' => json_encode([
                'schema' => 1, 'id' => $id, 'name' => 'Salut', 'version' => $version, 'vendor' => 'Tests',
                'description' => 'Plugin de test', 'core' => '^0.1',
                'backend' => ['namespace' => $namespace, 'bundle' => $namespace.'HelloPlugin'],
                'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes'],
                ...([] === $dependencies ? [] : ['dependencies' => $dependencies]),
            ], \JSON_THROW_ON_ERROR),
            'backend/src/HelloPlugin.php' => '<?php',
            'frontend/remoteEntry.json' => json_encode(['name' => $id], \JSON_THROW_ON_ERROR),
            'i18n/sources.json' => json_encode(['schema' => 1, 'domain' => $id, 'sources' => ['Salutations', 'Bonjour {name}']], \JSON_THROW_ON_ERROR),
        ];
    }

    /**
     * @param array<string, string> $files
     * @param array<string, string> $links chemin → cible (lien symbolique, type « 2 »)
     */
    public static function tar(array $files, array $links = [], bool $gzip = true): string
    {
        $tar = '';
        foreach ($files as $path => $content) {
            $tar .= self::header($path, \strlen($content), '0').$content.str_repeat("\0", (512 - \strlen($content) % 512) % 512);
        }
        foreach ($links as $path => $target) {
            $tar .= self::header($path, 0, '2', $target);
        }
        $tar .= str_repeat("\0", 1024);

        return $gzip ? (string) gzencode($tar) : $tar;
    }

    /** @param array<string, string> $files */
    public static function zip(array $files, string $file): string
    {
        $zip = new \ZipArchive();
        $zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $path => $content) {
            $zip->addFromString($path, $content);
        }
        $zip->close();

        return $file;
    }

    private static function header(string $name, int $size, string $type, string $link = ''): string
    {
        $header = str_pad($name, 100, "\0").str_pad('0000644', 8, "\0").str_pad('0000000', 8, "\0").str_pad('0000000', 8, "\0")
            .str_pad(\sprintf('%011o', $size), 12, "\0").str_pad(\sprintf('%011o', 0), 12, "\0").'        '.$type
            .str_pad($link, 100, "\0")."ustar\0".'00'.str_repeat("\0", 32 + 32 + 8 + 8 + 155 + 12);
        $sum = 0;
        for ($i = 0; $i < 512; ++$i) {
            $sum += \ord($header[$i]);
        }

        return substr_replace($header, \sprintf("%06o\0 ", $sum), 148, 8);
    }
}
