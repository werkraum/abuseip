<?php

declare(strict_types=1);

namespace Werkraum\Abuseip\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class AbuseipBackend
{
    private const CACHE_IDENTIFIER = 'abuseip';

    /**
     * How long a missing or unreadable local list is remembered before the
     * next request looks for the file again.
     */
    private const MISSING_LIST_LIFETIME = 300;

    public function __construct(
        #[Autowire(service: 'cache.abuseip')]
        private readonly FrontendInterface $cache,
        private readonly RequestFactory $requestFactory,
        private readonly LoggerInterface $logger,
        #[Autowire(param: 'abuseip.ip_source')]
        private readonly string $source,
    ) {}

    /**
     * The source lists IPv4 addresses only, so an IPv6 address is never
     * listed here. Block IPv6 clients through the blacklistIps setting.
     */
    public function isAbusedIp(string|int $ip): bool
    {
        if (is_string($ip)) {
            $ip = is_numeric($ip) ? (int)$ip : ip2long($ip);
        }
        if ($ip === false) {
            return false;
        }

        $ips = $this->getIps();

        return array_key_exists($ip, $ips);
    }

    /**
     * Returns the list from the cache, or from the local file the update
     * command wrote. A frontend request never downloads the list.
     *
     * Without a usable list, requests are not checked against it: a warning
     * is logged and an empty list is remembered for MISSING_LIST_LIFETIME.
     */
    public function getIps(): array
    {
        $ips = $this->cache->get(self::CACHE_IDENTIFIER);
        if (is_array($ips)) {
            return $ips;
        }

        try {
            return $this->update();
        } catch (\Throwable $e) {
            $this->logger->warning(
                'No abuse IP list available, requests are not checked against it. {reason} '
                . 'Run "vendor/bin/typo3 abuseip:update" and schedule it, e.g. daily.',
                ['reason' => $e->getMessage()]
            );
            $this->cache->set(self::CACHE_IDENTIFIER, [], [], self::MISSING_LIST_LIFETIME);
            return [];
        }
    }

    /**
     * Loads the local file into the cache. Falls back to the file version
     * 1.0 kept in typo3temp/, until the update command wrote the current one.
     *
     * @throws \RuntimeException when there is no local file yet
     * @throws \JsonException when the local file is unreadable
     */
    public function update(): array
    {
        $filePath = $this->getFilePath();
        if (!is_file($filePath)) {
            $legacyFilePath = Environment::getPublicPath() . '/typo3temp/assets/abuseip/abuseip.json';
            if (!is_file($legacyFilePath)) {
                throw new \RuntimeException('There is no local list at "' . $filePath . '" yet.', 1765296001);
            }
            $this->logger->warning(
                'Using the abuse IP list of version 1.0 from "{legacy}", which is no longer updated. '
                . 'Run "vendor/bin/typo3 abuseip:update" and schedule it, e.g. daily. '
                . 'The old file can be deleted afterwards.',
                ['legacy' => $legacyFilePath]
            );
            $filePath = $legacyFilePath;
        }

        $ipsAsLong = json_decode((string)file_get_contents($filePath), true, 512, JSON_THROW_ON_ERROR);

        // save values as keys to have a fast lookup via keys
        $ips = array_flip($ipsAsLong);
        $this->cache->set(self::CACHE_IDENTIFIER, $ips);
        return $ips;
    }

    /**
     * Downloads the list and replaces the local file.
     *
     * @return int the number of addresses written
     * @throws \RuntimeException when the source cannot be read or holds no address
     */
    public function updateFromRemoteSource(): int
    {
        $ips = $this->parseContent($this->fetchSource());
        if ($ips === []) {
            throw new \RuntimeException('The source "' . $this->source . '" holds no IP address', 1765296002);
        }

        $ipsAsLong = array_map(static fn(string $ip): int => (int)ip2long($ip), $ips);

        $filePath = $this->getFilePath();
        // Write next to the target and rename, so a concurrent request never reads half a file.
        $temporaryFilePath = $filePath . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($temporaryFilePath, json_encode($ipsAsLong, JSON_THROW_ON_ERROR));
        GeneralUtility::fixPermissions($temporaryFilePath);
        rename($temporaryFilePath, $filePath);

        return count($ipsAsLong);
    }

    private function fetchSource(): string
    {
        if (preg_match('#^https?://#i', $this->source) === 1) {
            $response = $this->requestFactory->request($this->source);
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('Fetching "' . $this->source . '" answered HTTP ' . $response->getStatusCode(), 1765296003);
            }
            return (string)$response->getBody();
        }

        $content = is_file($this->source) ? file_get_contents($this->source) : false;
        if ($content === false) {
            throw new \RuntimeException('Cannot read "' . $this->source . '"', 1765296004);
        }
        return $content;
    }

    private function getFilePath(): string
    {
        $path = Environment::getVarPath() . '/abuseip/';
        if (!is_dir($path)) {
            GeneralUtility::mkdir_deep($path);
        }
        return $path . 'abuseip.json';
    }

    /**
     * @return list<string> the IPv4 addresses of the source, without comments and duplicates
     */
    private function parseContent(string $content): array
    {
        $lines = explode("\n", $content);

        // Remove inline comments and keep the lines holding an IPv4 address
        $ips = array_filter(
            array_map(static fn(string $line): string => (string)preg_replace('/\s*#.*$/', '', trim($line)), $lines),
            static fn(string $line): bool => filter_var($line, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
        );

        return array_values(array_unique($ips));
    }
}
