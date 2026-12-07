<?php
namespace axenox\BDT\Tests\PHPUnit\Unit;

use exface\Core\CommonLogic\Configuration;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\AppInterface;
use exface\Core\Interfaces\WorkbenchInterface;

/**
 * Builds a real BDT app configuration from layered files (shipped, installation, optional user scope).
 *
 * WHY REAL FILES: core's scope check (hasOption($key, $scope)) re-reads the file registered for that scope,
 * and in-memory setOption()/loadConfigUxon() discard layer provenance. Logic that tells an operator setting
 * from a shipped default can therefore only be tested with scope files - and building them here keeps such
 * tests independent of the developer's own installation config. Shared so the browser selection tests and the
 * timeout fallback tests do not each carry a copy.
 *
 * Users must call removeScopeFiles() from tearDown().
 */
trait ScopedAppConfigFixtureTrait
{
    private array $scopeFiles = [];

    /**
     * Loads the shipped layer, then the installation layer and, if given, the user layer.
     *
     * WHY THE USER LAYER IS OPTIONAL: without it the user scope is not registered at all, exactly like an app
     * config loaded before workbench startup - a case production code must tolerate.
     *
     * @param array<string,mixed>      $installation Options of the installation scope file
     * @param array<string,mixed>|null $user         Options of the user scope file; NULL = scope not registered
     * @param array<string,mixed>|null $shipped      Options of the unscoped base layer; NULL = the real Config/axenox.BDT.config.json
     */
    private function loadScopedAppConfig(
        WorkbenchInterface $workbench,
        array $installation,
        ?array $user = null,
        ?array $shipped = null
    ): Configuration {
        $config = new Configuration($workbench);
        $config->loadConfigFile($shipped === null ? self::shippedConfigPath() : $this->createScopeFile($shipped));
        $config->loadConfigFile($this->createScopeFile($installation), AppInterface::CONFIG_SCOPE_INSTALLATION);
        if ($user !== null) {
            $config->loadConfigFile($this->createScopeFile($user), AppInterface::CONFIG_SCOPE_USER);
        }
        return $config;
    }

    /**
     * Replaces the BDT app config of a REAL workbench with a layered one built by loadScopedAppConfig().
     *
     * WHY: tests that drive a real action need a real workbench, but the resolvers decide by whether an
     * OPERATOR set a key, which core answers from the installation/user config FILES. In-memory setOption()
     * is invisible to that check, so the developer's own installation config used to decide which path a test
     * took.
     *
     * WHY REFLECTION, AND ONLY HERE: core offers no public way to inject an app config - App::setConfig() is
     * protected and not part of AppInterface. Keeping the reflection in this one method means only one place
     * breaks if core changes it. REVISIT this method if core renames or removes App::setConfig() or adds a
     * public way to replace an app's configuration.
     *
     * @param array<string,mixed>      $installation Options of the installation scope file
     * @param array<string,mixed>|null $user         Options of the user scope file; NULL = scope not registered
     * @param array<string,mixed>|null $shipped      Options of the unscoped base layer; NULL = the real shipped config
     */
    private function injectScopedAppConfig(
        WorkbenchInterface $workbench,
        string $appAlias,
        array $installation,
        ?array $user = null,
        ?array $shipped = null
    ): Configuration {
        $config = $this->loadScopedAppConfig($workbench, $installation, $user, $shipped);
        $app = $workbench->getApp($appAlias);
        (new \ReflectionMethod($app, 'setConfig'))->invoke($app, $config);
        return $config;
    }

    /**
     * Path of the config file shipped with the app, so tests see the same defaults as production.
     */
    private static function shippedConfigPath(): string
    {
        return dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'axenox.BDT.config.json';
    }

    /**
     * Writes one temporary config file and remembers it for removeScopeFiles().
     *
     * @param array<string,mixed> $options Config options by key
     * @return string Absolute path of the file
     */
    private function createScopeFile(array $options): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bdt_config_');
        if ($path === false) {
            throw new RuntimeException('Cannot create temporary configuration file.');
        }
        $this->scopeFiles[] = $path;
        if (file_put_contents($path, json_encode($options, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Cannot write temporary configuration file: ' . $path);
        }
        return $path;
    }

    /**
     * Removes only files created by this fixture; called from tearDown() so it also runs after failures.
     */
    private function removeScopeFiles(): void
    {
        foreach ($this->scopeFiles as $path) {
            if (is_file($path) && ! unlink($path)) {
                throw new RuntimeException('Cannot remove temporary configuration file: ' . $path);
            }
        }
        $this->scopeFiles = [];
    }
}
