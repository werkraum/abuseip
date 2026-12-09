<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Werkraum\Abuseip\Command\UpdateCommand;
use Werkraum\Abuseip\Service\AbuseipBackend;

final class UpdateCommandTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['werkraum/abuseip'];

    protected function setUp(): void
    {
        parent::setUp();
        @unlink(Environment::getVarPath() . '/abuseip/abuseip.json');
        $this->get(CacheManager::class)->getCache('abuseip')->flush();
    }

    #[Test]
    public function commandIsRegisteredAndWired(): void
    {
        $registry = $this->get(CommandRegistry::class);

        self::assertTrue($registry->has('abuseip:update'));
        self::assertInstanceOf(UpdateCommand::class, $registry->get('abuseip:update'));
    }

    #[Test]
    public function updatesListAndReportsCount(): void
    {
        $tester = $this->commandTesterReading(__DIR__ . '/../Service/Fixtures/blocklist.ipv4');

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('3 addresses', $tester->getDisplay());
    }

    #[Test]
    public function failsWhenSourceCannotBeRead(): void
    {
        $tester = $this->commandTesterReading(__DIR__ . '/does-not-exist.ipv4');

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('Cannot read', $tester->getDisplay());
    }

    private function commandTesterReading(string $source): CommandTester
    {
        $backend = new AbuseipBackend(
            $this->get(CacheManager::class)->getCache('abuseip'),
            $this->get(RequestFactory::class),
            new NullLogger(),
            $source
        );
        return new CommandTester(new UpdateCommand($backend));
    }
}
