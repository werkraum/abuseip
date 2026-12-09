<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\Test;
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

    protected function setUp(): void
    {
        parent::setUp();
        @unlink($this->localListPath());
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
        return new AbuseipBackend($this->cache, $this->get(RequestFactory::class), $source);
    }

    private function localListPath(): string
    {
        return Environment::getVarPath() . '/abuseip/abuseip.json';
    }
}
