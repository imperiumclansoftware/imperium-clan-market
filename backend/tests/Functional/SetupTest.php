<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use App\Setup\SetupCode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Console\Tester\CommandTester;

final class SetupTest extends WebTestCase
{
    private const string PASSWORD = 'Correct-Horse-Battery-9';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $_ENV['MARKET_SIGNING_KEY'] = $_SERVER['MARKET_SIGNING_KEY'] = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $this->client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $schema = new SchemaTool($em);
        $schema->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }

    protected function tearDown(): void
    {
        $this->code()->clear();
        unset($_SERVER['MARKET_SIGNING_KEY'], $_ENV['MARKET_SIGNING_KEY']);
        parent::tearDown();
    }

    public function testTheFirstAdministratorIsCreatedOnceWithTheCodeFromTheLogs(): void
    {
        $this->client->request('GET', '/api/setup');
        self::assertSame('{"pending":true}', $this->client->getResponse()->getContent());

        $code = $this->printedCode();
        $this->post(['code' => 'AAAA-AAAA-AAAA-AAAA', 'email' => 'chef@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));

        // Saisie tolérante : minuscules, espaces au lieu des tirets.
        $this->post(['code' => strtolower(str_replace('-', ' ', $code)), 'email' => 'Chef@Example.com', 'displayName' => 'Chef', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'chef@example.com']);
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->isAdmin());

        // Connecté d'emblée ; l'installation est close et le code supprimé.
        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertFalse($this->code()->verify($code));
        $this->client->request('GET', '/api/setup');
        self::assertSame('{"pending":false}', $this->client->getResponse()->getContent());
        $this->post(['code' => $code, 'email' => 'intrus@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testRejectsAWeakPassword(): void
    {
        $code = $this->printedCode();
        $this->post(['code' => $code, 'email' => 'chef@example.com', 'password' => 'court']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testNoCodeIsPrintedOnceAnAccountExists(): void
    {
        $this->post(['code' => $this->printedCode(), 'email' => 'chef@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
        $tester = $this->command();
        $tester->execute([]);
        self::assertStringNotContainsString('INSTALLATION', $tester->getDisplay());
    }

    /** @param array<string, string> $body */
    private function post(array $body): void
    {
        $this->client->jsonRequest('POST', '/api/setup', $body, ['HTTP_X_XSRF_TOKEN' => 'tok']);
    }

    private function printedCode(): string
    {
        $tester = $this->command();
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertSame(1, preg_match('/code d’installation = ([2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4})/', $tester->getDisplay(), $m));

        return $m[1] ?? '';
    }

    private function command(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:setup:code'));
    }

    private function code(): SetupCode
    {
        $code = self::getContainer()->get(SetupCode::class);
        \assert($code instanceof SetupCode);

        return $code;
    }
}
