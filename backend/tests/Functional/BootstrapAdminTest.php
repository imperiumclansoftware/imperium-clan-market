<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class BootstrapAdminTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private string $file;

    protected function setUp(): void
    {
        $_ENV['MARKET_SIGNING_KEY'] = $_SERVER['MARKET_SIGNING_KEY'] = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $schema = new SchemaTool($em);
        $schema->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
        $this->file = sys_get_temp_dir().'/market-admin-'.bin2hex(random_bytes(6)).'.txt';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        unset($_SERVER['MARKET_SIGNING_KEY'], $_ENV['MARKET_SIGNING_KEY']);
        parent::tearDown();
    }

    public function testCreatesTheFirstAdministratorOnceWithAPrivateCredentialsFile(): void
    {
        $tester = $this->tester();
        $tester->execute(['email' => 'Chef@Example.com', 'credentials-file' => $this->file]);
        $tester->assertCommandIsSuccessful();
        self::assertStringNotContainsString('Mot de passe :', $tester->getDisplay(), 'le mot de passe ne doit pas être affiché');

        self::assertSame(0o600, fileperms($this->file) & 0o777);
        preg_match('/Mot de passe : (\S+)/', (string) file_get_contents($this->file), $m);
        $password = $m[1] ?? '';
        self::assertNotSame('', $password);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'chef@example.com']);
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->isAdmin());
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        \assert($hasher instanceof UserPasswordHasherInterface);
        self::assertTrue($hasher->isPasswordValid($user, $password));

        // Relance (redémarrage du conteneur) : rien n'est recréé ni réécrit.
        unlink($this->file);
        $this->tester()->execute(['email' => 'autre@example.com', 'credentials-file' => $this->file]);
        self::assertFileDoesNotExist($this->file);
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testRejectsAnInvalidAddress(): void
    {
        $tester = $this->tester();
        self::assertSame(1, $tester->execute(['email' => 'pas-une-adresse', 'credentials-file' => $this->file]));
        self::assertFileDoesNotExist($this->file);
    }

    private function tester(): CommandTester
    {
        \assert(null !== self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:admin:bootstrap'));
    }
}
