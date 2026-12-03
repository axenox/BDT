<?php
namespace axenox\BDT\Tests\PHPUnit\Unit\Common;

use axenox\BDT\Behat\Common\BdtConfig;
use axenox\BDT\Behat\Common\RunOptions;
use axenox\BDT\Exceptions\ConfigException;
use axenox\BDT\Tests\PHPUnit\Unit\ScopedAppConfigFixtureTrait;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\AppInterface;
use exface\Core\Interfaces\ConfigurationInterface;
use exface\Core\Interfaces\Tasks\TaskInterface;
use exface\Core\Interfaces\WorkbenchInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the shared input readers RunTest and RunParallel both depend on.
 *
 * WHY: PARALLEL.WORKER_TIMEOUT_SECONDS = 0 disabled the fleet's ceiling but gave every RunTest run a 1800 s
 * kill, and RunParallel read --tags=" " as "given" for its scope guard while dropping it from the worker
 * command. RunTest's whole-run ceiling later got its own key (RUN_TEST.TIMEOUT_SECONDS) whose fallback to the
 * legacy key must not bring back a ceiling an operator had switched off. These readers are pinned here once.
 */
class SharedRunInputsTest extends TestCase
{
    use ScopedAppConfigFixtureTrait;

    /**
     * Removes the temporary scope files of the timeout fallback tests, also after a failure.
     */
    protected function tearDown(): void
    {
        $this->removeScopeFiles();
    }

    /**
     * Builds a workbench stub whose BDT config consists of exactly the given layers.
     *
     * WHY THE SHIPPED LAYER IS EXPLICIT: a resolver result must not depend on what Config/axenox.BDT.config.json
     * happens to ship today - that value is pinned by its own test (testShippedConfigDefinesAPositiveRunTestTimeout).
     *
     * @param array<string,mixed>      $installation Installation scope options
     * @param array<string,mixed>|null $user         User scope options, NULL = scope not registered
     * @param array<string,mixed>      $shipped      Unscoped (shipped) options
     */
    private function workbenchWithLayers(array $installation, ?array $user = null, array $shipped = []): WorkbenchInterface
    {
        $workbench = $this->createStub(WorkbenchInterface::class);
        $config = $this->loadScopedAppConfig($workbench, $installation, $user, $shipped);
        $app = $this->createStub(AppInterface::class);
        $app->method('getConfig')->willReturn($config);
        $workbench->method('getApp')->willReturn($app);
        return $workbench;
    }

    /**
     * RunParallel's two timeouts share one rule: 0 and negative values disable, a positive value is used as given.
     */
    #[DataProvider('timeoutValues')]
    public function testParallelTimeoutsHaveOneMeaning(string $resolver, string $key, mixed $configured, ?float $expected): void
    {
        $setting = BdtConfig::$resolver($this->workbenchWithLayers([$key => $configured]));

        $this->assertSame($expected, $setting->getValue());
        $this->assertSame($key, $setting->getSourceKey());
    }

    public static function timeoutValues(): array
    {
        $cases = [];
        foreach ([
            'per-feature' => ['resolveWorkerTimeout', BdtConfig::PARALLEL_WORKER_TIMEOUT_SECONDS],
            'idle' => ['resolveWorkerIdleTimeout', BdtConfig::PARALLEL_WORKER_IDLE_TIMEOUT_SECONDS]
        ] as $name => [$resolver, $key]) {
            $cases[$name . ': zero disables'] = [$resolver, $key, 0, null];
            $cases[$name . ': negative disables'] = [$resolver, $key, -1, null];
            $cases[$name . ': positive is used'] = [$resolver, $key, 7200, 7200.0];
            $cases[$name . ': numeric string is used'] = [$resolver, $key, '3600', 3600.0];
        }
        return $cases;
    }

    /**
     * An absent RunParallel timeout key means its built-in default, reported without a source key.
     */
    #[DataProvider('parallelTimeoutDefaults')]
    public function testAbsentParallelTimeoutUsesItsDefault(string $resolver, float $expected): void
    {
        $setting = BdtConfig::$resolver($this->workbenchWithLayers([]));

        $this->assertSame($expected, $setting->getValue());
        $this->assertNull($setting->getSourceKey());
    }

    public static function parallelTimeoutDefaults(): array
    {
        return [
            'per-feature' => ['resolveWorkerTimeout', (float) BdtConfig::DEFAULT_WORKER_TIMEOUT_SECONDS],
            'idle' => ['resolveWorkerIdleTimeout', (float) BdtConfig::DEFAULT_WORKER_IDLE_TIMEOUT_SECONDS],
        ];
    }

    /**
     * RunTest's ceiling: operator RUN_TEST key > operator legacy key > shipped RUN_TEST key > built-in default.
     *
     * WHY SCOPE FILES: the shipped RUN_TEST.TIMEOUT_SECONDS is always present, so only the installation and user
     * scopes can tell an operator's legacy setting apart - and those are read from files, not from setOption().
     * The shipped layer carries 5400, deliberately not the real shipped value, to prove it is the one used.
     *
     * @param array<string,mixed>      $installation Installation scope options
     * @param array<string,mixed>|null $user         User scope options, NULL = scope not registered
     * @param array<string,mixed>      $shipped      Shipped options
     */
    #[DataProvider('runTestTimeoutLayers')]
    public function testRunTestTimeoutFallbackOrder(
        array $installation,
        ?array $user,
        array $shipped,
        ?float $expectedSeconds,
        ?string $expectedSource
    ): void {
        $workbench = $this->workbenchWithLayers($installation, $user, $shipped);
        $setting = BdtConfig::resolveRunTestTimeout($workbench);

        $this->assertSame([$expectedSeconds, $expectedSource], [$setting->getValue(), $setting->getSourceKey()]);
    }

    public static function runTestTimeoutLayers(): array
    {
        $new = BdtConfig::RUN_TEST_TIMEOUT_SECONDS;
        $legacy = BdtConfig::PARALLEL_WORKER_TIMEOUT_SECONDS;
        $shipped = [$new => 5400, $legacy => 7200];
        return [
            'nothing set by the operator uses the shipped new key' => [[], null, $shipped, 5400.0, $new],
            'legacy key = 0 still disables the ceiling' => [[$legacy => 0], null, $shipped, null, $legacy],
            'legacy positive value is used' => [[$legacy => 3600], null, $shipped, 3600.0, $legacy],
            'legacy key in the user scope is honoured' => [[], [$legacy => 0], $shipped, null, $legacy],
            'operator new key wins over operator legacy key' => [[$new => 900, $legacy => 0], null, $shipped, 900.0, $new],
            'new key in user scope wins over legacy in installation' => [[$legacy => 0], [$new => 600], $shipped, 600.0, $new],
            'operator new key = 0 disables' => [[$new => 0], null, $shipped, null, $new],
            'shipped legacy key alone is not an operator setting' => [[], null, [$legacy => 0], 1800.0, null],
        ];
    }

    /**
     * The app ships RUN_TEST.TIMEOUT_SECONDS as a positive number.
     *
     * WHY: resolveRunTestTimeout() falls back to the shipped value whenever no operator set a key. If the key
     * vanished from the shipped file, RunTest would quietly drop to the 1800 s built-in default; if it were 0 or
     * text, every stock installation would run without a limit or fail.
     */
    public function testShippedConfigDefinesAPositiveRunTestTimeout(): void
    {
        $shipped = json_decode((string) file_get_contents(self::shippedConfigPath()), true, 512, JSON_THROW_ON_ERROR);

        $this->assertArrayHasKey(BdtConfig::RUN_TEST_TIMEOUT_SECONDS, $shipped);
        $value = $shipped[BdtConfig::RUN_TEST_TIMEOUT_SECONDS];
        $this->assertTrue(is_int($value) || is_float($value), 'Shipped value must be a JSON number');
        $this->assertGreaterThan(0, $value);
    }

    /**
     * A timeout that is not a number used to be cast silently: a typo ("72OO"), an empty string, NULL and FALSE
     * became 0 ("no limit") and TRUE became 1 s. Each is refused with the key that holds it, for every timeout
     * key - including RunTest reading the legacy key.
     */
    #[DataProvider('nonNumericTimeouts')]
    public function testNonNumericTimeoutIsRefused(string $resolver, string $key, mixed $value): void
    {
        $workbench = $this->workbenchWithLayers([$key => $value]);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('App config ' . $key . ' must be a number of seconds');
        BdtConfig::$resolver($workbench);
    }

    public static function nonNumericTimeouts(): array
    {
        $cases = [];
        foreach ([
            'RunParallel per-feature key' => ['resolveWorkerTimeout', BdtConfig::PARALLEL_WORKER_TIMEOUT_SECONDS],
            'RunParallel idle key' => ['resolveWorkerIdleTimeout', BdtConfig::PARALLEL_WORKER_IDLE_TIMEOUT_SECONDS],
            'RunTest key' => ['resolveRunTestTimeout', BdtConfig::RUN_TEST_TIMEOUT_SECONDS],
            'RunTest reading the legacy key' => ['resolveRunTestTimeout', BdtConfig::PARALLEL_WORKER_TIMEOUT_SECONDS],
        ] as $name => [$resolver, $key]) {
            foreach (['typo' => '72OO', 'empty string' => '', 'null' => null, 'true' => true, 'false' => false] as $valueName => $value) {
                $cases[$name . ': ' . $valueName] = [$resolver, $key, $value];
            }
        }
        return $cases;
    }

    /**
     * A setting taken from a legacy key carries a run-log hint naming the key that replaces it; a setting from
     * the new key carries none.
     *
     * WHY: the legacy keys are read only temporarily. The hint is how operators find out they still use one,
     * so it must appear for exactly those settings.
     */
    public function testOnlyLegacyKeysProduceAHint(): void
    {
        $legacyTimeout = BdtConfig::resolveRunTestTimeout($this->workbenchWithLayers([BdtConfig::PARALLEL_WORKER_TIMEOUT_SECONDS => 0]));
        $legacyBase = BdtConfig::resolveBehatConfigSetting($this->workbenchWithLayers([BdtConfig::LEGACY_PARALLEL_BEHAT_CONFIG => 'legacy.yml']));
        $newTimeout = BdtConfig::resolveRunTestTimeout($this->workbenchWithLayers([BdtConfig::RUN_TEST_TIMEOUT_SECONDS => 60]));
        $newBase = BdtConfig::resolveBehatConfigSetting($this->workbenchWithLayers([BdtConfig::RUN_BEHAT_CONFIG => 'run.yml']));

        $this->assertStringContainsString(
            'legacy key ' . BdtConfig::PARALLEL_WORKER_TIMEOUT_SECONDS . ' - set ' . BdtConfig::RUN_TEST_TIMEOUT_SECONDS . ' instead',
            (string) $legacyTimeout->getLegacyHint()
        );
        $this->assertStringContainsString(
            'legacy key ' . BdtConfig::LEGACY_PARALLEL_BEHAT_CONFIG . ' - set ' . BdtConfig::RUN_BEHAT_CONFIG . ' instead',
            (string) $legacyBase->getLegacyHint()
        );
        $this->assertNull($newTimeout->getLegacyHint());
        $this->assertNull($newBase->getLegacyHint());
    }

    /**
     * Base config setting: operator RUN.BEHAT_CONFIG > operator PARALLEL.BEHAT_CONFIG > shipped keys > none.
     *
     * WHY: the key was renamed because RunTest reads it too; installations keep the old key, so it must still
     * work - and a RUN.BEHAT_CONFIG shipped one day must not shadow it.
     *
     * @param array<string,mixed>      $installation Installation scope options
     * @param array<string,mixed>|null $user         User scope options, NULL = scope not registered
     * @param array<string,mixed>      $shipped      Shipped options
     */
    #[DataProvider('behatConfigLayers')]
    public function testBehatConfigSettingFallbackOrder(array $installation, ?array $user, array $shipped, ?string $expected): void
    {
        $workbench = $this->workbenchWithLayers($installation, $user, $shipped);

        $this->assertSame($expected, BdtConfig::resolveBehatConfigSetting($workbench)->getValue());
    }

    public static function behatConfigLayers(): array
    {
        $new = BdtConfig::RUN_BEHAT_CONFIG;
        $legacy = BdtConfig::LEGACY_PARALLEL_BEHAT_CONFIG;
        return [
            'nothing configured' => [[], null, [], null],
            'operator new key wins over operator legacy key' => [[$new => 'run.yml', $legacy => 'legacy.yml'], null, [], 'run.yml'],
            'operator legacy key used when new key absent' => [[$legacy => 'legacy.yml'], null, [], 'legacy.yml'],
            'legacy key in the user scope is honoured' => [[], [$legacy => 'legacy.yml'], [], 'legacy.yml'],
            'shipped new key does not shadow operator legacy key' => [[$legacy => 'legacy.yml'], null, [$new => 'shipped.yml'], 'legacy.yml'],
            'shipped new key used when the operator set nothing' => [[], null, [$new => 'shipped.yml'], 'shipped.yml'],
            'blank operator new key means none, legacy ignored' => [[$new => '', $legacy => 'legacy.yml'], null, [], null],
        ];
    }

    /**
     * A base config setting that is not a string used to become "Array" with a PHP warning; it is refused with
     * the key that holds it.
     */
    #[DataProvider('nonStringBehatConfigs')]
    public function testNonStringBehatConfigSettingIsRefused(array $installation, string $key): void
    {
        $workbench = $this->workbenchWithLayers($installation);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('App config ' . $key . ' must be a file name (string)');
        BdtConfig::resolveBehatConfigSetting($workbench);
    }

    public static function nonStringBehatConfigs(): array
    {
        return [
            'object in the new key' => [[BdtConfig::RUN_BEHAT_CONFIG => ['path' => 'run.yml']], BdtConfig::RUN_BEHAT_CONFIG],
            'number in the legacy key' => [[BdtConfig::LEGACY_PARALLEL_BEHAT_CONFIG => 5], BdtConfig::LEGACY_PARALLEL_BEHAT_CONFIG],
        ];
    }

    /**
     * A missing PARALLEL.MAX_WORKERS used to abort RunParallel with a generic config error; it now means 4.
     */
    public function testMaxWorkersFallsBackToTheShippedDefaultWhenAbsent(): void
    {
        $setting = BdtConfig::resolveMaxWorkers($this->workbenchWithMaxWorkers(null));

        $this->assertSame(4, $setting->getValue());
        $this->assertNull($setting->getSourceKey());
    }

    /**
     * A present value below 1 is an operator mistake and must still fail loudly, not fall back to the default.
     */
    public function testMaxWorkersBelowOneIsRefused(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage(BdtConfig::PARALLEL_MAX_WORKERS . ' must be >= 1, got 0');

        BdtConfig::resolveMaxWorkers($this->workbenchWithMaxWorkers(0));
    }

    /**
     * Integers and strings of digits are accepted as given.
     */
    #[DataProvider('validMaxWorkers')]
    public function testMaxWorkersAcceptsWholeNumbers(mixed $configured, int $expected): void
    {
        $setting = BdtConfig::resolveMaxWorkers($this->workbenchWithLayers([BdtConfig::PARALLEL_MAX_WORKERS => $configured]));

        $this->assertSame($expected, $setting->getValue());
        $this->assertSame(BdtConfig::PARALLEL_MAX_WORKERS, $setting->getSourceKey());
    }

    public static function validMaxWorkers(): array
    {
        return ['integer' => [6, 6], 'integer string' => ['4', 4]];
    }

    /**
     * Anything that is not a whole number used to be cast with (int): "4abc" ran 4 lanes, "2.9" ran 2, and "abc",
     * "", NULL, FALSE ended as a misleading "got 0". Each is refused with the key that holds it.
     */
    #[DataProvider('nonIntegerMaxWorkers')]
    public function testMaxWorkersRefusesValuesThatAreNotWholeNumbers(mixed $configured): void
    {
        $workbench = $this->workbenchWithLayers([BdtConfig::PARALLEL_MAX_WORKERS => $configured]);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('App config ' . BdtConfig::PARALLEL_MAX_WORKERS . ' must be a whole number of lanes');
        BdtConfig::resolveMaxWorkers($workbench);
    }

    public static function nonIntegerMaxWorkers(): array
    {
        return [
            'trailing letters' => ['4abc'],
            'decimal string' => ['2.9'],
            'float' => [2.9],
            'text' => ['abc'],
            'empty string' => [''],
            'null' => [null],
            'true' => [true],
            'false' => [false],
        ];
    }

    /**
     * Builds a workbench whose BDT config holds only PARALLEL.MAX_WORKERS (or nothing when NULL).
     *
     * WHY STUBS AND NOT A REAL WORKBENCH: a real one layers the installation's own config over the shipped
     * one, which defines the key - "absent" could then never be tested, and the result would depend on the
     * developer's machine.
     */
    private function workbenchWithMaxWorkers(?int $value): WorkbenchInterface
    {
        $config = $this->createStub(ConfigurationInterface::class);
        $config->method('hasOption')->willReturnCallback(
            fn (string $key) => $value !== null && $key === BdtConfig::PARALLEL_MAX_WORKERS
        );
        $config->method('getOption')->willReturnCallback(function (string $key) use ($value) {
            if ($value === null || $key !== BdtConfig::PARALLEL_MAX_WORKERS) {
                throw new RuntimeException('Config key "' . $key . '" read although it is absent');
            }
            return $value;
        });
        $app = $this->createStub(AppInterface::class);
        $app->method('getConfig')->willReturn($config);
        $workbench = $this->createStub(WorkbenchInterface::class);
        $workbench->method('getApp')->willReturn($app);
        return $workbench;
    }

    /**
     * A whitespace-only option is the same as an absent one; a real value is trimmed.
     */
    #[DataProvider('optionValues')]
    public function testOptionReaderTrims(?string $given, ?string $expected): void
    {
        $task = $this->createStub(TaskInterface::class);
        $task->method('hasParameter')->willReturn($given !== null);
        $task->method('getParameter')->willReturn($given);

        $this->assertSame($expected, RunOptions::read($task, RunOptions::TAGS));
    }

    public static function optionValues(): array
    {
        return [
            'absent' => [null, null],
            'whitespace only' => ["  \t ", null],
            'padded value' => [' @Smoke ', '@Smoke'],
        ];
    }
}
