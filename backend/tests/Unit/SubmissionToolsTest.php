<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Package\InvalidPluginException;
use App\Submission\ArchiveNormalizer;
use App\Submission\OsvScanner;
use App\Tests\Support;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SubmissionToolsTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/market-unit-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testTarGzIsRewrittenAsZipWithoutLockfilesAndRootFolder(): void
    {
        $files = [];
        foreach (Support::pluginFiles('1.0.0') + ['composer.lock' => '{"packages":[]}', '.DS_Store' => 'x'] as $path => $content) {
            $files['mon-plugin/'.$path] = $content;
        }
        file_put_contents($this->file, Support::tar($files));

        $result = (new ArchiveNormalizer())->normalizePlugin($this->file);
        $zip = new \ZipArchive();
        $zip->open($result['zip']);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $zip->close();
        ArchiveNormalizer::discard($result['zip']);

        self::assertSame(['backend/src/HelloPlugin.php', 'frontend/remoteEntry.json', 'i18n/sources.json', 'plugin.json'], $names);
        self::assertSame(['composer.lock' => '{"packages":[]}'], $result['lockfiles']);
    }

    /**
     * @param array<string, string> $files
     * @param array<string, string> $links
     */
    #[DataProvider('dangerousArchives')]
    public function testDangerousTarEntriesAreRefused(array $files, array $links): void
    {
        file_put_contents($this->file, Support::tar($files, $links, gzip: false));

        $this->expectException(InvalidPluginException::class);
        (new ArchiveNormalizer())->normalizePlugin($this->file);
    }

    /** @return iterable<string, array{array<string, string>, array<string, string>}> */
    public static function dangerousArchives(): iterable
    {
        yield 'lien symbolique' => [Support::pluginFiles('1.0.0'), ['backend/src/evil.php' => '/etc/passwd']];
        yield 'remontée de dossier' => [Support::pluginFiles('1.0.0') + ['../evil.php' => '<?php'], []];
        yield 'chemin absolu' => [Support::pluginFiles('1.0.0') + ['/tmp/evil.php' => '<?php'], []];
    }

    /** Régression : 75 petits fichiers (plugin de téléchargement) épuisaient 256 Mo (tampon de 10 Mo par fichier). */
    public function testAZipWithManySmallFilesIsReadWithinMemory(): void
    {
        $files = Support::pluginFiles('1.0.0');
        for ($i = 0; $i < 80; ++$i) {
            $files[\sprintf('frontend/chunk-%02d.js', $i)] = str_repeat('x', 2000);
        }
        Support::zip($files, $this->file);

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $result = (new ArchiveNormalizer())->normalizePlugin($this->file);
        $peak = memory_get_peak_usage() - $before;
        ArchiveNormalizer::discard($result['zip']);

        self::assertLessThan(16 * 1024 * 1024, $peak, 'mémoire consommée pour lire l’archive');
    }

    public function testAnEntryLargerThanDeclaredIsRefused(): void
    {
        // Entrée stockée sans compression dont la taille déclarée (en-tête central) est réduite après coup.
        Support::zip(Support::pluginFiles('1.0.0') + ['frontend/a.js' => str_repeat('y', 100)], $this->file);
        $zip = (string) file_get_contents($this->file);
        $central = strrpos($zip, "PK\x01\x02");
        self::assertNotFalse($central);
        $this->expectException(InvalidPluginException::class);
        // Taille non compressée du dernier en-tête central (frontend/a.js) ramenée à 10 octets.
        $pos = (int) strrpos($zip, 'frontend/a.js') - 46 + 24;
        file_put_contents($this->file, substr_replace($zip, pack('V', 10), $pos, 4));
        (new ArchiveNormalizer())->normalizePlugin($this->file);
    }

    public function testUnknownFormatIsRefused(): void
    {
        file_put_contents($this->file, 'Rar!'.str_repeat('x', 600));

        $this->expectException(InvalidPluginException::class);
        $this->expectExceptionMessage('zip, tar ou tar.gz');
        (new ArchiveNormalizer())->read($this->file);
    }

    public function testCvss3BaseScore(): void
    {
        self::assertSame(9.8, OsvScanner::cvss3('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H'));
        self::assertSame(6.1, OsvScanner::cvss3('CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N'));
        self::assertSame(0.0, OsvScanner::cvss3('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:N'));
        self::assertNull(OsvScanner::cvss3('CVSS:3.1/AV:N'));
    }

    public function testModerateFindingsAllowAutoPublishButHighDoNot(): void
    {
        $lock = ['composer.lock' => json_encode(['packages' => [['name' => 'acme/lib', 'version' => 'v1.0.0'], ['name' => 'acme/other', 'version' => '2.0.0']], 'packages-dev' => [['name' => 'acme/dev', 'version' => '1.0.0']]], \JSON_THROW_ON_ERROR)];
        $json = ['response_headers' => ['content-type' => 'application/json']];
        $scanner = static fn (string $severity) => new OsvScanner(new MockHttpClient([
            new MockResponse(json_encode(['results' => [['vulns' => [['id' => 'GHSA-aaaa-bbbb-cccc']]], new \stdClass()]], \JSON_THROW_ON_ERROR), $json),
            new MockResponse(json_encode(['id' => 'GHSA-aaaa-bbbb-cccc', 'summary' => 'Faille', 'database_specific' => ['severity' => $severity]], \JSON_THROW_ON_ERROR), $json),
        ]), new NullLogger(), 'https://osv.test');

        $moderate = $scanner('MODERATE')->scan($lock);
        self::assertTrue($moderate['checked']);
        self::assertSame(2, $moderate['packages']); // dépendances de développement ignorées
        self::assertSame('moderate', $moderate['maxSeverity']);
        self::assertSame('acme/lib', $moderate['findings'][0]['package']);
        self::assertTrue(OsvScanner::allowsAutoPublish($moderate['maxSeverity']));

        self::assertFalse(OsvScanner::allowsAutoPublish($scanner('HIGH')->scan($lock)['maxSeverity']));
    }

    public function testUnreachableOsvRequiresReview(): void
    {
        $scanner = new OsvScanner(new MockHttpClient([new MockResponse('', ['error' => 'Connexion refusée'])]), new NullLogger(), 'https://osv.test');
        $report = $scanner->scan(['package-lock.json' => json_encode(['packages' => ['node_modules/left-pad' => ['version' => '1.3.0']]], \JSON_THROW_ON_ERROR)]);

        self::assertFalse($report['checked']);
        self::assertFalse(OsvScanner::allowsAutoPublish($report['maxSeverity']));
    }
}
