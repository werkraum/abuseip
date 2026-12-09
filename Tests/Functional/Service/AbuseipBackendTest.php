<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Werkraum\Abuseip\Service\AbuseipBackend;

final class AbuseipBackendTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['werkraum/abuseip'];

    private FrontendInterface $cache;

    /**
     * @var AbstractLogger&object{records: list<array{level: mixed, message: string}>}
     */
    private AbstractLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();
        @unlink($this->localListPath());
        @unlink($this->legacyListPath());
        $this->logger = new class extends AbstractLogger {
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string)$message];
            }
        };
        $this->cache = $this->get(CacheManager::class)->getCache('abuseip');
        $this->cache->flush();
    }

    #[Test]
    public function updateFromRemoteSourceWritesParsedListToVarPath(): void
    {
        $subject = $this->subjectReading(__DIR__ . '/Fixtures/blocklist.ipv4');

        self::assertSame(3, $subject->updateFromRemoteSource());
        self::assertFileExists($this->localListPath());
        self::assertFileDoesNotExist(Environment::getPublicPath() . '/typo3temp/assets/abuseip/abuseip.json');
    }

    #[Test]
    public function updateLoadsLocalListIntoCache(): void
    {
        $subject = $this->subjectReading(__DIR__ . '/Fixtures/blocklist.ipv4');
        $subject->updateFromRemoteSource();
        $subject->update();

        self::assertTrue($subject->isAbusedIp('192.0.2.1'));
        self::assertTrue($subject->isAbusedIp('198.51.100.23'));
        self::assertTrue($subject->isAbusedIp('203.0.113.77'));
        self::assertFalse($subject->isAbusedIp('203.0.113.78'));
        self::assertCount(3, $subject->getIps());
    }

    #[Test]
    public function getIpsReadsLocalListWhenCacheIsEmpty(): void
    {
        $subject = $this->subjectReading(__DIR__ . '/Fixtures/blocklist.ipv4');
        $subject->updateFromRemoteSource();
        $this->cache->flush();

        self::assertTrue($subject->isAbusedIp('192.0.2.1'));
    }

    #[Test]
    public function getIpsNeverFetchesTheSourceAndRemembersTheMissingList(): void
    {
        $subject = $this->subjectReading(__DIR__ . '/Fixtures/blocklist.ipv4');

        self::assertSame([], $subject->getIps());
        self::assertFileDoesNotExist($this->localListPath());
        self::assertSame([], $this->cache->get('abuseip'));
    }

    #[Test]
    public function missingListLogsOneWarningNamingTheCommand(): void
    {
        $subject = $this->subjectReading(__DIR__ . '/Fixtures/blocklist.ipv4');

        self::assertFalse($subject->isAbusedIp('192.0.2.1'));
        self::assertFalse($subject->isAbusedIp('198.51.100.23'));

        self::assertCount(1, $this->logger->records);
        self::assertSame('warning', $this->logger->records[0]['level']);
        self::assertStringContainsString('abuseip:update', $this->logger->records[0]['message']);
    }

    #[Test]
    public function getIpsFallsBackToListOfVersionOne(): void
    {
        $this->writeLegacyList([ip2long('192.0.2.1')]);
        $subject = $this->subjectReading(__DIR__ . '/Fixtures/blocklist.ipv4');

        self::assertTrue($subject->isAbusedIp('192.0.2.1'));
        self::assertCount(1, $this->logger->records);
        self::assertSame('warning', $this->logger->records[0]['level']);
        self::assertStringContainsString('abuseip:update', $this->logger->records[0]['message']);
    }

    #[Test]
    public function currentListWinsOverListOfVersionOne(): void
    {
        $this->writeLegacyList([ip2long('203.0.113.250')]);
        $subject = $this->subjectReading(__DIR__ . '/Fixtures/blocklist.ipv4');
        $subject->updateFromRemoteSource();

        self::assertTrue($subject->isAbusedIp('192.0.2.1'));
        self::assertFalse($subject->isAbusedIp('203.0.113.250'));
        self::assertSame([], $this->logger->records);
    }

    #[Test]
    public function updateFromRemoteSourceFailsForUnreadableSource(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1765296004);

        $this->subjectReading(__DIR__ . '/Fixtures/does-not-exist.ipv4')->updateFromRemoteSource();
    }

    #[Test]
    public function updateFromRemoteSourceFailsForSourceWithoutAddresses(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1765296002);

        $this->subjectReading(__DIR__ . '/Fixtures/empty.ipv4')->updateFromRemoteSource();
    }

    private function subjectReading(string $source): AbuseipBackend
    {
        return new AbuseipBackend($this->cache, $this->get(RequestFactory::class), $this->logger, $source);
    }

    /**
     * @param list<int> $ipsAsLong
     */
    private function writeLegacyList(array $ipsAsLong): void
    {
        @mkdir(dirname($this->legacyListPath()), 0777, true);
        file_put_contents($this->legacyListPath(), json_encode($ipsAsLong));
    }

    private function legacyListPath(): string
    {
        return Environment::getPublicPath() . '/typo3temp/assets/abuseip/abuseip.json';
    }

    private function localListPath(): string
    {
        return Environment::getVarPath() . '/abuseip/abuseip.json';
    }
}
