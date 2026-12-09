# abuseip

## What does it do?

A frontend middleware that answers requests from known abusive IP
addresses with "403 Access Denied", before TYPO3 resolves the site,
handles eID requests, logs frontend users in or renders a page.

The list of addresses comes from
[borestad/blocklist-abuseipdb](https://github.com/borestad/blocklist-abuseipdb)
(AbuseIPDB reports of the last 14 days, IPv4 only). Your own addresses and
networks can be whitelisted or blacklisted in the extension configuration.

Behind a reverse proxy, configure
`$GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP']`, so the client
address is checked rather than the proxy's.

## Requirements

* PHP 8.1 or later
* TYPO3 12.4.9 or later, 13.4 or 14.3

## Installation

    composer req werkraum/abuseip

Then download the list once and keep it current, e.g. daily by cron or as
a scheduler task "Execute console commands":

    vendor/bin/typo3 abuseip:update

Frontend requests never download the list. They read it from
`var/abuseip/abuseip.json`. Without a list, requests are not checked
against it and pass through; only the blacklist still applies. A warning
naming the command is written to the TYPO3 log then, at most every five
minutes.

## Configuration

Both settings take a comma-separated list of IPv4 and IPv6 addresses and
networks in CIDR notation, e.g. `192.0.2.0/24, 2001:db8::/32`. Invalid
entries are ignored.

### whitelistIps

Never blocked, even when listed.

    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['abuseip']['whitelistIps'] = '127.0.0.1';

### blacklistIps

Always blocked. This is the only way to block IPv6 clients, as the
downloaded list holds IPv4 addresses only.

    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['abuseip']['blacklistIps'] = '';

### Another list

The source is the Symfony container parameter `abuseip.ip_source`. To use
the 30-day list, or a mirror of your own, override it in your site
package's `Configuration/Services.yaml`. The site package has to require
`werkraum/abuseip`, so its value is loaded last and wins:

    parameters:
      abuseip.ip_source: 'https://raw.githubusercontent.com/borestad/blocklist-abuseipdb/main/abuseipdb-s100-30d.ipv4'

## Upgrading from 1.0

* Run `vendor/bin/typo3 abuseip:update` after the update and schedule it
  (see Installation). The list moved from `typo3temp/assets/abuseip/` to
  `var/abuseip/`. Until the command has written the new file, the old one
  keeps being used and a warning is logged. Afterwards you can delete
  `typo3temp/assets/abuseip/`.
* TYPO3 12 needs 12.4.9 or later.

## Development

    composer install

| Command                         | Purpose                                   |
|---------------------------------|-------------------------------------------|
| `composer test:unit`            | Unit tests                                |
| `composer test:functional`      | Functional tests (needs a database, see below) |
| `composer ci:php:lint`          | PHP syntax check                          |
| `composer ci:php:stan`          | PHPStan                                   |
| `composer ci:php:cs`            | Coding standards check (`fix:php:cs` fixes) |
| `composer ci:composer:validate` | Validate composer.json                    |

Functional tests read the database from the environment, e.g. SQLite:

    typo3DatabaseDriver=pdo_sqlite composer test:functional

CI (`.github/workflows/ci.yml`) runs TYPO3 12.4 on PHP 8.1-8.4 and
TYPO3 13.4 / 14.3 on PHP 8.2-8.5.

## License

GPL-2.0-or-later, see [LICENSE.txt](LICENSE.txt).
