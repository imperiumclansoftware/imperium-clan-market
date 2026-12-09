<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Account\ApiKeys;
use App\Entity\Submission;
use App\Entity\User;
use App\Package\SafeZipExtractor;
use App\Repository\SubmissionRepository;
use App\Repository\UserRepository;
use App\Submission\SubmissionService;
use App\Tests\Support;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Publication par les utilisateurs : clé API, formats d'archive, propriété des identifiants, analyse CVE
 * (OSV injoignable en test → revue), traductions, retrait par un administrateur.
 */
final class SubmissionTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $dir;

    protected function setUp(): void
    {
        $_ENV['MARKET_SIGNING_KEY'] = $_SERVER['MARKET_SIGNING_KEY'] = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $this->client = self::createClient();
        $em = self::service(EntityManagerInterface::class);
        $schema = new SchemaTool($em);
        $schema->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
        $this->dir = sys_get_temp_dir().'/market-sub-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        SafeZipExtractor::removeTree($this->dir);
        unset($_SERVER['MARKET_SIGNING_KEY'], $_ENV['MARKET_SIGNING_KEY']);
        parent::tearDown();
    }

    public function testPublisherKeyPublishesTarGzWithoutLockfileAutomatically(): void
    {
        $key = $this->key($this->user('editeur@test.dev'));

        $response = $this->submit($key, 'plugins', $this->file('plugin.tar.gz', Support::tar(Support::pluginFiles('1.0.0'))), ['sourceUrl' => 'https://git.example.org/test/hello', 'changelog' => 'Première version']);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('published', $response['status']);
        self::assertSame('api', $response['channel']);
        self::assertSame('none', self::arr($response['scan'])['maxSeverity']);
        $plugin = $this->get('/api/v1/plugins/test.hello');
        self::assertSame('https://git.example.org/test/hello', $plugin['sourceUrl']);
        self::assertSame('1.0.0', $plugin['latestVersion']);
    }

    public function testIdentifierBelongsToItsFirstPublisher(): void
    {
        $owner = $this->key($this->user('editeur@test.dev'));
        $other = $this->key($this->user('autre@test.dev'));
        $this->submit($owner, 'plugins', $this->file('a.zip', null, Support::pluginFiles('1.0.0')));

        $response = $this->submit($other, 'plugins', $this->file('b.zip', null, Support::pluginFiles('1.1.0')));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('invalid', $response['status']);
        self::assertStringContainsString('appartient à un autre éditeur', self::str($response['message']));
    }

    public function testUncheckableDependenciesWaitForReviewThenAdminPublishes(): void
    {
        $user = $this->user('editeur@test.dev');
        $files = Support::pluginFiles('1.0.0') + ['composer.lock' => json_encode(['packages' => [['name' => 'acme/lib', 'version' => '1.0.0']]], \JSON_THROW_ON_ERROR)];

        $response = $this->submit($this->key($user), 'plugins', $this->file('p.tar', Support::tar($files, gzip: false)));

        self::assertResponseStatusCodeSame(202);
        self::assertSame('pending_review', $response['status']);
        $this->client->request('GET', '/api/v1/plugins/test.hello');
        self::assertResponseStatusCodeSame(404);

        $submission = self::service(SubmissionRepository::class)->findOneBy(['status' => Submission::PENDING_REVIEW]);
        self::assertNotNull($submission);
        self::service(SubmissionService::class)->review($submission, $this->user('admin@test.dev', admin: true), true, '');

        self::assertSame('1.0.0', $this->get('/api/v1/plugins/test.hello')['latestVersion']);
        self::assertSame('published', $submission->getStatus());
    }

    public function testTranslationsArePublishedAndCheckedAgainstPluginSources(): void
    {
        $key = $this->key($this->user('editeur@test.dev'));
        $this->submit($key, 'plugins', $this->file('a.zip', null, Support::pluginFiles('1.0.0')));
        $document = json_encode(['schema' => 1, 'domain' => 'test.hello', 'locale' => 'en', 'translations' => [
            'Salutations' => 'Greetings',
            'Bonjour {name}' => 'Hello',          // paramètre perdu : écarté
            'Chaîne inconnue' => 'Unknown string', // absente de i18n/sources.json : écartée
        ]], \JSON_THROW_ON_ERROR);

        $response = $this->submit($key, 'translations', $this->file('en.json', $document));

        self::assertResponseStatusCodeSame(201);
        self::assertSame(['en' => 1], $response['locales']);
        self::assertSame(['Salutations' => 'Greetings'], $this->get('/api/v1/translations/test.hello/en')['entries']);
    }

    public function testAdminDisablesPluginForInstances(): void
    {
        $this->submit($this->key($this->user('editeur@test.dev')), 'plugins', $this->file('a.zip', null, Support::pluginFiles('1.0.0')));
        $admin = $this->user('admin@test.dev', admin: true);
        $this->client->loginUser($admin);
        // Double soumission CSRF : le cookie posé par une réponse précédente, recopié dans l'en-tête.
        $token = $this->client->getCookieJar()->get('XSRF-TOKEN')?->getValue();
        if (null === $token) {
            $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie('XSRF-TOKEN', $token = 'jeton'));
        }

        $this->client->request('POST', '/api/admin/plugins/test.hello/availability', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_XSRF_TOKEN' => $token], content: '{"available":false,"reason":"Faille signalée"}');
        self::assertResponseIsSuccessful();

        self::assertSame(0, $this->get('/api/v1/plugins')['total']);
        $this->client->request('GET', '/api/v1/plugins/test.hello/releases/1.0.0/download');
        self::assertResponseStatusCodeSame(410);
        $status = self::arr($this->get('/api/v1/status?ids=test.hello,inconnu.plugin')['items']);
        self::assertCount(1, $status);
        self::assertSame(['id' => 'test.hello', 'disabled' => true, 'reason' => 'Faille signalée', 'disabledReleases' => [], 'latestVersion' => '1.0.0'], $status[0]);
    }

    public function testKeyIsRequiredAndRevocationIsImmediate(): void
    {
        $user = $this->user('editeur@test.dev');
        $this->client->request('GET', '/api/v1/publisher/me');
        self::assertResponseStatusCodeSame(401);

        $created = self::service(ApiKeys::class)->create($user, 'IA', null);
        $this->client->request('GET', '/api/v1/publisher/me', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$created['secret']]);
        self::assertResponseIsSuccessful();

        $key = self::service(\App\Repository\ApiKeyRepository::class)->find($created['key']->getId());
        self::assertNotNull($key);
        $key->revoke();
        self::service(EntityManagerInterface::class)->flush();
        $this->client->request('GET', '/api/v1/publisher/me', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$created['secret']]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testNonAdminCannotUseAdministration(): void
    {
        $this->client->loginUser($this->user('editeur@test.dev'));
        $this->client->request('GET', '/api/admin/users');
        self::assertResponseStatusCodeSame(403);
    }

    private function user(string $email, bool $admin = false): User
    {
        $existing = self::service(UserRepository::class)->findOneBy(['email' => $email]);
        if (null !== $existing) {
            return $existing;
        }
        $user = new User($email);
        $user->setAdmin($admin);
        $user->setPassword('!');
        $em = self::service(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function key(User $user): string
    {
        return self::service(ApiKeys::class)->create($user, 'tests', 30)['secret'];
    }

    /** @param array<string, string>|null $zipFiles */
    private function file(string $name, ?string $content, ?array $zipFiles = null): UploadedFile
    {
        $path = $this->dir.'/'.bin2hex(random_bytes(4)).'-'.$name;
        null !== $zipFiles ? Support::zip($zipFiles, $path) : file_put_contents($path, (string) $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<mixed>
     */
    private function submit(string $key, string $kind, UploadedFile $file, array $fields = []): array
    {
        $this->client->request('POST', '/api/v1/publisher/'.$kind, $fields, ['file' => $file], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$key,
            'CONTENT_TYPE' => 'multipart/form-data; boundary=tests',
        ]);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /** @return array<mixed> */
    private function get(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 32, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    /** @return array<mixed> */
    private static function arr(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    private static function str(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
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
