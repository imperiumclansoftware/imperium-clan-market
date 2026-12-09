<?php

declare(strict_types=1);

namespace App\Translation;

use App\Entity\Instance;
use App\Repository\InstanceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Jetons d'instance (en-tête Authorization: Bearer) : 256 bits aléatoires, affichés une seule fois à la création,
 * stockés sous forme d'empreinte HMAC-SHA256 (clé : APP_SECRET). Recherche par empreinte (index unique).
 */
final readonly class InstanceTokens
{
    private const string PREFIX = 'iccm_';

    public function __construct(
        private InstanceRepository $instances,
        private EntityManagerInterface $em,
        #[Autowire('%kernel.secret%')] private string $secret,
    ) {
    }

    /** @return array{instance: Instance, token: string} le jeton en clair n'est jamais conservé */
    public function create(string $name): array
    {
        $token = self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $instance = new Instance(mb_substr(trim($name), 0, 80), $this->hash($token));
        $this->em->persist($instance);
        $this->em->flush();

        return ['instance' => $instance, 'token' => $token];
    }

    /** Instance authentifiée par la requête, ou null (jeton absent, inconnu ou révoqué). */
    public function authenticate(Request $request): ?Instance
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (1 !== preg_match('/^Bearer ('.self::PREFIX.'[A-Za-z0-9_-]{43})$/', $header, $m)) {
            return null;
        }
        $instance = $this->instances->findOneByTokenHash($this->hash($m[1]));
        if (null === $instance || $instance->isRevoked()) {
            return null;
        }
        $instance->markUsed();

        return $instance;
    }

    private function hash(string $token): string
    {
        return hash_hmac('sha256', $token, $this->secret);
    }
}
