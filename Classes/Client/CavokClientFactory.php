<?php

declare(strict_types=1);

/*
 * This file is part of the "cavok" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

namespace Fairway\Cavok\Client;

use Fairway\Cavok\Exception\CavokConfigurationException;
use Fairway\Cavok\Utility\CavokUtility;
use Fairway\CavokApi\CavokClient;
use Fairway\CavokApi\CavokClientOptions;
use Fairway\CavokApi\Exception\ConfigurationException;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;

/**
 * Builds {@see CavokClient} instances from a FAL storage driver configuration.
 * Credential fields accept `%env(VAR)%` so secrets live in the environment, not the database.
 */
class CavokClientFactory implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @param array<string, mixed> $configuration driver configuration (FlexForm)
     * @throws CavokConfigurationException
     */
    public function createFromConfiguration(array $configuration): CavokClient
    {
        try {
            $options = new CavokClientOptions(
                apiUrl: $this->resolveValue(CavokUtility::toString($configuration['apiUrl'] ?? '')),
                username: $this->resolveValue(CavokUtility::toString($configuration['apiUsername'] ?? '')),
                password: $this->resolveValue(CavokUtility::toString($configuration['apiPassword'] ?? '')),
                languageId: max(1, CavokUtility::toInt($configuration['languageId'] ?? CavokClientOptions::DEFAULT_LANGUAGE_ID, CavokClientOptions::DEFAULT_LANGUAGE_ID)),
                timeout: CavokUtility::toFloat($configuration['timeout'] ?? CavokClientOptions::DEFAULT_TIMEOUT, CavokClientOptions::DEFAULT_TIMEOUT),
            );
        } catch (ConfigurationException $e) {
            // Re-wrap so callers inside TYPO3 only deal with our exception tree.
            throw new CavokConfigurationException($e->getMessage(), 1752670002, $e);
        }

        $client = new CavokClient($options);
        if ($this->logger !== null) {
            $client->setLogger($this->logger);
        }

        return $client;
    }

    /**
     * Resolve `%env(VAR)%` placeholders; anything else is returned as-is — an unresolved
     * placeholder would otherwise be sent to the API verbatim and fail as a wrong password.
     */
    private function resolveValue(string $value): string
    {
        $value = trim($value);
        if (!str_starts_with($value, '%env(')) {
            return $value;
        }

        if (preg_match('/^%env\(([A-Za-z_][A-Za-z0-9_]*)\)%$/', $value, $matches) !== 1) {
            throw new CavokConfigurationException(
                sprintf('Malformed environment placeholder "%s". Expected %%env(VAR_NAME)%%.', $value),
                1752670003
            );
        }

        $resolved = getenv($matches[1]);
        if ($resolved === false || $resolved === '') {
            throw new CavokConfigurationException(
                sprintf('Environment variable "%s" is referenced by the Cavok storage but not set.', $matches[1]),
                1752670004
            );
        }

        return $resolved;
    }
}
