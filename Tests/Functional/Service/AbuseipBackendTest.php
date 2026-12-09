<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Werkraum\Abuseip\Service\AbuseipBackend;

final class AbuseipBackendTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['werkraum/abuseip'];

    private AbuseipBackend $subject;

    protected function setUp(): void
    {
        parent::setUp();
        @unlink(Environment::getPublicPath() . '/typo3temp/assets/abuseip/abuseip.json');
        $this->subject = new AbuseipBackend(
            $this->get(CacheManager::class)->getCache('abuseip'),
            __DIR__ . '/Fixtures/blocklist.ipv4'
        );
    }

    #[Test]
    public function updateParsesSourceIntoCache(): void
    {
        $this->subject->update();

        self::assertTrue($this->subject->isAbusedIp('192.0.2.1'));
        self::assertTrue($this->subject->isAbusedIp('198.51.100.23'));
        self::assertTrue($this->subject->isAbusedIp('203.0.113.77'));
        self::assertFalse($this->subject->isAbusedIp('203.0.113.78'));
        self::assertCount(3, $this->subject->getIps());
    }

    #[Test]
    public function getIpsFillsEmptyCacheFromSource(): void
    {
        $this->get(CacheManager::class)->getCache('abuseip')->flush();

        self::assertTrue($this->subject->isAbusedIp('192.0.2.1'));
        self::assertFileExists(Environment::getPublicPath() . '/typo3temp/assets/abuseip/abuseip.json');
    }
}
