<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\TranslationContribution;
use App\Repository\TranslationContributionRepository;
use App\Translation\InstanceTokens;
use App\Translation\TranslationModeration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Partage des traductions : contribution authentifiée par jeton d'instance, diffusion après modération seulement. */
final class TranslationTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $em = self::service(EntityManagerInterface::class);
        $schema = new SchemaTool($em);
        $schema->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
    }

    public function testContributionIsPublishedOnlyAfterModeration(): void
    {
        $token = self::service(InstanceTokens::class)->create('instance de test')['token'];

        $response = $this->post($token, ['domain' => 'core', 'locale' => 'de', 'entries' => [
            'Annuler' => 'Abbrechen',
            'Compte {email} créé.' => 'Konto {email} erstellt.',
            'Erreur {status}.' => 'Fehler.', // paramètre perdu : écarté
        ]]);
        self::assertSame(202, $this->client->getResponse()->getStatusCode());
        self::assertSame('pending', $response['status']);
        self::assertSame(2, $response['accepted']);
        self::assertSame(1, $response['rejected']);
        $id = $response['id'];
        self::assertIsString($id);

        // En attente : rien n'est diffusé.
        self::assertSame([], $this->get('/api/v1/translations')['items']);
        $this->client->request('GET', '/api/v1/translations/core/de');
        self::assertResponseStatusCodeSame(404);

        $contribution = self::service(TranslationContributionRepository::class)->findPending()[0] ?? null;
        self::assertInstanceOf(TranslationContribution::class, $contribution);
        self::service(TranslationModeration::class)->accept($contribution);

        $pack = $this->get('/api/v1/translations/core/de');
        self::assertSame(1, $pack['version']);
        self::assertSame(['Annuler' => 'Abbrechen', 'Compte {email} créé.' => 'Konto {email} erstellt.'], $pack['entries']);
        $items = $this->get('/api/v1/translations?locale=de')['items'];
        self::assertIsArray($items);
        self::assertCount(1, $items);

        $this->client->request('GET', '/api/v1/translations/contributions/'.$id, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$token]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"accepted"', (string) $this->client->getResponse()->getContent());
    }

    public function testContributionRequiresAValidInstanceToken(): void
    {
        $this->post(null, ['domain' => 'core', 'locale' => 'de', 'entries' => ['Annuler' => 'Abbrechen']]);
        self::assertResponseStatusCodeSame(401);

        $this->post('iccm_'.str_repeat('A', 43), ['domain' => 'core', 'locale' => 'de', 'entries' => ['Annuler' => 'Abbrechen']]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testInvalidContributionsAreRejected(): void
    {
        $token = self::service(InstanceTokens::class)->create('instance de test')['token'];

        $this->post($token, ['domain' => 'core', 'locale' => 'fr', 'entries' => ['Annuler' => 'Annuler']]);
        self::assertResponseStatusCodeSame(422); // le français est la langue source

        $this->post($token, ['domain' => 'inconnu.plugin', 'locale' => 'de', 'entries' => ['Annuler' => 'Abbrechen']]);
        self::assertResponseStatusCodeSame(422); // plugin absent du market

        $this->post($token, ['domain' => 'core', 'locale' => 'de', 'entries' => ['Erreur {status}.' => 'Fehler.']]);
        self::assertResponseStatusCodeSame(422); // aucune entrée valide
    }

    public function testContributionStatusIsOnlyVisibleToItsInstance(): void
    {
        $tokens = self::service(InstanceTokens::class);
        $first = $tokens->create('première')['token'];
        $second = $tokens->create('seconde')['token'];
        $id = $this->post($first, ['domain' => 'core', 'locale' => 'de', 'entries' => ['Annuler' => 'Abbrechen']])['id'];
        self::assertIsString($id);

        $this->client->request('GET', '/api/v1/translations/contributions/'.$id, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$second]);
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<mixed>
     */
    private function post(?string $token, array $body): array
    {
        $server = ['CONTENT_TYPE' => 'application/json'] + (null !== $token ? ['HTTP_AUTHORIZATION' => 'Bearer '.$token] : []);
        $this->client->request('POST', '/api/v1/translations/contributions', server: $server, content: json_encode($body, \JSON_THROW_ON_ERROR));
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /** @return array<mixed> */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
