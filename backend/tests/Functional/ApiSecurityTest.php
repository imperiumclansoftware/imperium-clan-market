<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

final class ApiSecurityTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testSecurityHeadersAndCsrfCookie(): void
    {
        $this->client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHasHeader('Content-Security-Policy');
        self::assertResponseHasCookie(CsrfDoubleSubmitSubscriber::COOKIE);
    }

    public function testApiRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/me');

        self::assertResponseStatusCodeSame(401);
    }

    public function testUnsafeRequestWithoutCsrfHeaderIsRejected(): void
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'a@example.test', 'password' => 'x']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testLoginWithBadCredentialsReturnsGeneric401(): void
    {
        $this->withCsrf();
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'unknown@example.test', 'password' => 'x'], ['HTTP_X_XSRF_TOKEN' => 'tok']);

        self::assertResponseStatusCodeSame(401);
    }

    private function withCsrf(): void
    {
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }
}
