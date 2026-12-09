<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Package\InvalidPluginException;
use App\Package\SafeZipExtractor;
use App\Publishing\PackagePublisher;
use App\Signing\PackageSigner;
use App\Tests\Support;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class CatalogTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $dir;

    protected function setUp(): void
    {
        // Clé de test générée à la volée : aucune clé secrète dans le dépôt.
        $_ENV['MARKET_SIGNING_KEY'] = $_SERVER['MARKET_SIGNING_KEY'] = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $this->client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $schema = new SchemaTool($em);
        $schema->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
        $this->dir = sys_get_temp_dir().'/market-test-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        SafeZipExtractor::removeTree($this->dir);
        unset($_SERVER['MARKET_SIGNING_KEY'], $_ENV['MARKET_SIGNING_KEY']);
        parent::tearDown();
    }

    public function testPublishedReleaseIsListedAndVerifiableByAnInstance(): void
    {
        $this->publisher()->publish($this->archive('1.0.0'), 'Première version');
        $this->publisher()->publish($this->archive('1.1.0'));

        $list = $this->getJson('/api/v1/plugins?q=SALUT');
        self::assertSame(1, $list['total']);
        self::assertSame('1.1.0', self::str(self::arr(self::arr($list['items'])[0])['latestVersion']));

        $plugin = $this->getJson('/api/v1/plugins/test.hello');
        self::assertSame(['1.1.0', '1.0.0'], array_column(self::arr($plugin['releases']), 'version'));

        $release = $this->getJson('/api/v1/plugins/test.hello/releases/1.0.0');
        $keys = $this->getJson('/api/v1/keys');
        $keyId = self::str($release['keyId']);
        self::assertArrayHasKey($keyId, $keys);

        $this->client->request('GET', self::str($release['downloadUrl']));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/zip');
        $bytes = $this->client->getInternalResponse()->getContent();
        $sha256 = hash('sha256', $bytes);
        self::assertSame($release['sha256'], $sha256);
        self::assertSame($release['size'], \strlen($bytes));

        // Vérification faite par Imperium Clan Central à l'installation.
        $signature = (string) base64_decode(self::str($release['signature']), true);
        $publicKey = (string) base64_decode(self::str($keys[$keyId]), true);
        self::assertSame(\SODIUM_CRYPTO_SIGN_BYTES, \strlen($signature));
        self::assertSame(\SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, \strlen($publicKey));
        \assert('' !== $signature && '' !== $publicKey);
        self::assertTrue(sodium_crypto_sign_verify_detached($signature, PackageSigner::statement('test.hello', '1.0.0', $sha256), $publicKey));
    }

    public function testDependenciesMustBePublishedAndAreListed(): void
    {
        $fan = Support::zip(Support::pluginFiles('1.0.0', 'test.fan', 'Plugin\\Test\\Fan\\', ['test.hello' => '^1.1']), $this->dir.'/fan.zip');
        try {
            $this->publisher()->publish($fan);
            self::fail('Dépendance absente du market acceptée.');
        } catch (InvalidPluginException $e) {
            self::assertStringContainsString('test.hello ^1.1', $e->getMessage());
        }

        $this->publisher()->publish($this->archive('1.0.0'));
        try {
            $this->publisher()->publish($fan); // 1.0.0 ne satisfait pas ^1.1
            self::fail('Dépendance incompatible acceptée.');
        } catch (InvalidPluginException) {
        }

        $this->publisher()->publish($this->archive('1.1.0'));
        $this->publisher()->publish($fan);

        $items = self::arr($this->getJson('/api/v1/plugins?q=test.fan')['items'] ?? null);
        self::assertSame(['test.hello' => '^1.1'], self::arr(self::arr($items[0] ?? null)['dependencies'] ?? null));
        self::assertSame(['test.hello' => '^1.1'], self::arr($this->getJson('/api/v1/plugins/test.fan/releases/1.0.0')['dependencies'] ?? null));
        $this->getJson('/api/v1/plugins/test.hello/releases/1.1.0');
        self::assertStringContainsString('"dependencies":{}', (string) $this->client->getResponse()->getContent(), 'objet vide, pas une liste');
    }

    public function testPublishedVersionIsImmutable(): void
    {
        $this->publisher()->publish($this->archive('1.0.0'));

        $this->expectException(InvalidPluginException::class);
        $this->publisher()->publish($this->archive('1.0.0', 'autre contenu'));
    }

    public function testMaliciousArchiveIsRefused(): void
    {
        $path = $this->dir.'/evil.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('plugin.json', '{}');
        $zip->addFromString('../../public/shell.php', '<?php');
        $zip->close();

        $this->expectException(InvalidPluginException::class);
        $this->publisher()->publish($path);
    }

    public function testInconsistentRemoteEntryIsRefused(): void
    {
        $this->expectException(InvalidPluginException::class);
        $this->publisher()->publish($this->archive('1.0.0', remoteName: 'autre.plugin'));
    }

    public function testUnknownPluginAndPathsAreNotFound(): void
    {
        $this->client->request('GET', '/api/v1/plugins/absent.plugin');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/v1/plugins/test.hello/releases/1.0.0/download');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/v1/plugins/..%2F..%2Fetc/releases/1.0.0');
        self::assertResponseStatusCodeSame(404);
    }

    public function testPageSizeIsCapped(): void
    {
        $this->publisher()->publish($this->archive('1.0.0'));
        $list = $this->getJson('/api/v1/plugins?limit=100000&page=-5');
        self::assertSame(1, $list['page']);
        self::assertCount(1, self::arr($list['items']));
    }

    private function publisher(): PackagePublisher
    {
        $publisher = self::getContainer()->get(PackagePublisher::class);
        \assert($publisher instanceof PackagePublisher);

        return $publisher;
    }

    private function archive(string $version, string $readme = '', string $remoteName = 'test.hello'): string
    {
        $path = $this->dir.'/'.bin2hex(random_bytes(4)).'.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('plugin.json', json_encode([
            'schema' => 1, 'id' => 'test.hello', 'name' => 'Salut', 'version' => $version, 'vendor' => 'Tests',
            'description' => 'Plugin de test', 'core' => '^0.1',
            'backend' => ['namespace' => 'Plugin\\Test\\Hello\\', 'bundle' => 'Plugin\\Test\\Hello\\HelloPlugin'],
            'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes'],
        ], \JSON_THROW_ON_ERROR));
        $zip->addFromString('README.md', $readme);
        $zip->addFromString('backend/src/HelloPlugin.php', '<?php');
        $zip->addFromString('frontend/remoteEntry.json', json_encode(['name' => $remoteName], \JSON_THROW_ON_ERROR));
        $zip->close();

        return $path;
    }

    /** @return array<string, mixed> */
    private function getJson(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        $result = [];
        foreach ($data as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    private static function str(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    /** @return array<mixed> */
    private static function arr(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }
}
