<?php

declare(strict_types=1);

namespace App\Account;

use App\Entity\ApiKey;
use App\Entity\User;
use App\Repository\ApiKeyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Clés personnelles (Authorization: Bearer icmk_…) : 256 bits aléatoires affichés une seule fois,
 * empreinte HMAC-SHA256 (clé : APP_SECRET) stockée et recherchée par index unique.
 */
final readonly class ApiKeys
{
    public const string PREFIX = 'icmk_';
    public const string PATTERN = '/^icmk_[A-Za-z0-9_-]{43}$/';
    public const int MAX_PER_USER = 10;

    public function __construct(
        private ApiKeyRepository $keys,
        private EntityManagerInterface $em,
        #[Autowire('%kernel.secret%')] private string $secret,
    ) {
    }

    /** @return array{key: ApiKey, secret: string} */
    public function create(User $user, string $name, ?int $validDays): array
    {
        $secret = self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $expiresAt = null !== $validDays ? new \DateTimeImmutable('+'.$validDays.' days') : null;
        $key = new ApiKey($user, mb_substr(trim($name), 0, 80), substr($secret, 0, 12), $this->hash($secret), $expiresAt);
        $this->em->persist($key);
        $this->em->flush();

        return ['key' => $key, 'secret' => $secret];
    }

    /** Clé valide (ni révoquée, ni expirée, compte actif) correspondant au secret, sinon null. */
    public function find(string $secret): ?ApiKey
    {
        if (1 !== preg_match(self::PATTERN, $secret)) {
            return null;
        }
        $key = $this->keys->findOneBy(['secretHash' => $this->hash($secret)]);

        return null !== $key && $key->isUsable(new \DateTimeImmutable()) ? $key : null;
    }

    /** @return list<ApiKey> */
    public function of(User $user): array
    {
        return $this->keys->findBy(['user' => $user], ['createdAt' => 'DESC']);
    }

    public function countActive(User $user): int
    {
        return \count(array_filter($this->of($user), static fn (ApiKey $k): bool => $k->isUsable(new \DateTimeImmutable())));
    }

    private function hash(string $secret): string
    {
        return hash_hmac('sha256', $secret, $this->secret);
    }
}
