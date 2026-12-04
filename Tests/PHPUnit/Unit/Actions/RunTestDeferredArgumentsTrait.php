<?php
namespace axenox\BDT\Tests\PHPUnit\Unit\Actions;

use axenox\BDT\Behat\Common\BdtConfig;
use exface\Core\Interfaces\WorkbenchInterface;

/**
 * Builds the positional argument list of RunTest::performDeferred() for tests that call it directly.
 *
 * WHY A SHARED HELPER: performDeferred() takes values that performImmediately() resolves up front (the
 * whole-run timeout and the base-config setting). Tests that skip performImmediately() used to pass only the
 * first five arguments; when the timeout setting was added to the signature, the missing one arrived as NULL
 * and runInteractive() died with a TypeError. Building the list in one place keeps these tests in step with
 * the signature, and resolves the timeout exactly like performImmediately() does.
 */
trait RunTestDeferredArgumentsTrait
{
    /**
     * Arguments for performDeferred(), in the order of its signature.
     *
     * WHY THE BASE-CONFIG SETTING IS NULL: performImmediately() hands it on only when the run did not get an
     * explicit --behat_config. These tests pass the config path directly, which is the same situation.
     *
     * @param string|null $browserName Browser name as given with --browser; NULL = the configured default
     * @return array<int,mixed>
     */
    private function deferredArguments(
        WorkbenchInterface $workbench,
        string $cwd,
        string $behatConfig,
        string $tags,
        ?string $browserName = null
    ): array {
        return [
            $cwd,
            $behatConfig,
            '',
            $tags,
            '',
            $browserName,
            BdtConfig::resolveRunTestTimeout($workbench),
            null
        ];
    }
}
