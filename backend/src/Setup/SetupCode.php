<?php

declare(strict_types=1);

namespace App\Setup;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Code d'installation : protège le formulaire de création du premier administrateur entre le démarrage et la
 * première visite. Généré au démarrage du conteneur et affiché dans ses journaux ; seule son empreinte (SHA-256)
 * est gardée, dans un fichier lisible par l'application seule. Supprimé dès que le premier compte existe.
 */
final readonly class SetupCode
{
    /** Sans caractères ambigus (0/O, 1/I/L) : 32 symboles, 5 bits chacun ; 16 symboles = 80 bits. */
    private const string ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    private const int LENGTH = 16;

    public function __construct(
        #[Autowire('%app.setup_code_file%')] private string $file,
    ) {
    }

    /** Nouveau code (remplace le précédent), au format XXXX-XXXX-XXXX-XXXX. */
    public function generate(): string
    {
        $symbols = '';
        for ($i = 0; $i < self::LENGTH; ++$i) {
            $symbols .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }
        $dir = \dirname($this->file);
        if (!is_dir($dir) && !mkdir($dir, 0o700, true) && !is_dir($dir)) {
            throw new \RuntimeException(\sprintf('Dossier %s inaccessible.', $dir));
        }
        $tmp = $this->file.'.'.bin2hex(random_bytes(4));
        $previous = umask(0o077);
        try {
            if (false === file_put_contents($tmp, hash('sha256', $symbols)) || !rename($tmp, $this->file)) {
                @unlink($tmp);
                throw new \RuntimeException(\sprintf('Écriture de %s impossible.', $this->file));
            }
        } finally {
            umask($previous);
        }

        return implode('-', str_split($symbols, 4));
    }

    /** Compare en temps constant ; espaces, tirets et casse sont ignorés. */
    public function verify(string $code): bool
    {
        $expected = is_file($this->file) ? trim((string) file_get_contents($this->file)) : '';
        $normalized = strtoupper(preg_replace('/[\s-]+/', '', $code) ?? '');

        return 64 === \strlen($expected) && '' !== $normalized && hash_equals($expected, hash('sha256', $normalized));
    }

    public function clear(): void
    {
        if (is_file($this->file)) {
            @unlink($this->file);
        }
    }
}
