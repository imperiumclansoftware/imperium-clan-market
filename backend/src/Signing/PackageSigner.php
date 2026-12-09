<?php

declare(strict_types=1);

namespace App\Signing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Signe les versions publiées (Ed25519, libsodium) selon le contrat v1 :
 * statement = "ICC-PLUGIN-V1\n{id}\n{version}\n{sha256}".
 *
 * La clé secrète vient de MARKET_SIGNING_KEY (coffre Symfony en production, jamais dans Git).
 * Les instances Imperium Clan Central approuvent la clé publique (ICC_PLUGIN_TRUSTED_KEYS).
 */
final class PackageSigner
{
    public function __construct(
        #[Autowire('%env(default::MARKET_SIGNING_KEY)%')] private readonly ?string $secretKey,
        #[Autowire('%env(MARKET_SIGNING_KEY_ID)%')] private readonly string $keyId,
    ) {
    }

    public static function statement(string $pluginId, string $version, string $sha256): string
    {
        return "ICC-PLUGIN-V1\n".$pluginId."\n".$version."\n".strtolower($sha256);
    }

    public function keyId(): string
    {
        return $this->keyId;
    }

    /** @return string signature détachée, base64 */
    public function sign(string $pluginId, string $version, string $sha256): string
    {
        return base64_encode(sodium_crypto_sign_detached(self::statement($pluginId, $version, $sha256), $this->secret()));
    }

    /** Clé publique base64, à approuver côté instances. Null si aucune clé n'est configurée. */
    public function publicKey(): ?string
    {
        return null === $this->secretKey || '' === $this->secretKey ? null : base64_encode(sodium_crypto_sign_publickey_from_secretkey($this->secret()));
    }

    /** @return non-empty-string */
    private function secret(): string
    {
        $raw = base64_decode((string) $this->secretKey, true);
        if (false === $raw || \SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== \strlen($raw)) {
            throw new \RuntimeException('MARKET_SIGNING_KEY absente ou invalide (bin/console market:keygen).');
        }

        return $raw;
    }
}
