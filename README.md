# abuseip

## What does it do?
    TODO

## Requirements
    php >= 8.1
    TYPO3 core 12.4, 13.4 or 14.3+

## Installation

``composer req werkraum/abuseip``

### Configuration

#### whitelistIps
Comma-separated list of whitelist IPs
``$GLOBALS['TYPO3_CONF_VARS']['EXTENSION']['abuseip']['whitelistIps'] = '127.0.0.1'``

#### blacklistIps
Comma-separated list of blacklist IPs
``$GLOBALS['TYPO3_CONF_VARS']['EXTENSION']['abuseip']['blacklistIps'] = ''``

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

## Known issues

## License
    TODO