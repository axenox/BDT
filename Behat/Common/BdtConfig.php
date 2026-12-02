<?php
namespace axenox\BDT\Behat\Common;

use axenox\BDT\BDTApp;
use axenox\BDT\Exceptions\ConfigException;
use exface\Core\Exceptions\OutOfBoundsException;
use exface\Core\Interfaces\AppInterface;
use exface\Core\Interfaces\ConfigurationInterface;
use exface\Core\Interfaces\WorkbenchInterface;

/**
 * App-config keys of axenox.BDT that more than one class reads, and the resolvers whose meaning must be
 * identical for every reader.
 *
 * WHY IT EXISTS: the TEST_USER.* keys were spelled out in UI5Browser, TestDataReaper and RunTest, and
 * PARALLEL.WORKER_TIMEOUT_SECONDS was read by RunTest and RunParallel with two different meanings - RunParallel
 * treated 0 as "disabled" while RunTest's `?:` turned the same 0 into 1800 seconds, and the 1800 default was
 * written down twice. An operator who set 0 to disable the ceiling got exactly that for the fleet and a
 * 30-minute kill for every interactive run. Every key here has one default and one resolver.
 *
 * WHY RUN.* AND RUN_TEST.* KEYS: PARALLEL.BEHAT_CONFIG was read by RunTest as well although nothing about it is
 * parallel, and PARALLEL.WORKER_TIMEOUT_SECONDS meant "per feature" in RunParallel but "the whole run" in
 * RunTest - one key with two meanings cannot be tuned for both. Each meaning now has its own key; the old
 * PARALLEL.* keys are still honoured as fallbacks because installations keep their config files (the deployer
 * never deletes keys). That fallback is TEMPORARY: it is removed once every installation sets the new keys
 * through the deployer config.
 *
 * KEY NAMING CONVENTION - the prefix says which action reads the key, so a key can never again silently mean
 * two things:
 *   - RUN.*      shared by RunTest and RunParallel, with the same meaning for both;
 *   - RUN_TEST.* RunTest only;
 *   - PARALLEL.* RunParallel only.
 * A key that is needed by a second action with a different meaning gets a second key, not a second meaning.
 * (TEST_USER.* and BROWSER.* predate the convention and are read by both actions with one meaning.)
 */
final class BdtConfig
{
    /**
     * Base behat.yml for RunTest and RunParallel when --behat_config is not given. Not shipped.
     */
    public const RUN_BEHAT_CONFIG = 'RUN.BEHAT_CONFIG';

    /**
     * Legacy name of RUN_BEHAT_CONFIG, still read when no operator set RUN.BEHAT_CONFIG (temporary fallback).
     *
     * @deprecated use RUN_BEHAT_CONFIG. Read only until every installation sets RUN.BEHAT_CONFIG through the
     *             deployer config; then resolveBehatConfigSetting() stops reading it and this constant is removed.
     */
    public const LEGACY_PARALLEL_BEHAT_CONFIG = 'PARALLEL.BEHAT_CONFIG';

    /**
     * Wall-clock ceiling of one whole RunTest run in seconds (RunTest only).
     */
    public const RUN_TEST_TIMEOUT_SECONDS = 'RUN_TEST.TIMEOUT_SECONDS';

    /**
     * RunTest's legacy reading of PARALLEL.WORKER_TIMEOUT_SECONDS as its whole-run ceiling.
     *
     * WHY A CONSTANT OF ITS OWN: the key itself is not deprecated - it stays RunParallel's per-feature ceiling
     * (PARALLEL_WORKER_TIMEOUT_SECONDS). Only RunTest's use of it is, and that use must be findable and
     * removable without touching RunParallel.
     *
     * @deprecated use RUN_TEST_TIMEOUT_SECONDS. RunTest reads it only until every installation sets
     *             RUN_TEST.TIMEOUT_SECONDS through the deployer config; then resolveRunTestTimeout() stops
     *             reading it and this constant is removed.
     */
    public const LEGACY_RUN_TEST_TIMEOUT_SECONDS = 'PARALLEL.WORKER_TIMEOUT_SECONDS';

    /**
     * RunTest ceiling used when neither RUN_TEST.TIMEOUT_SECONDS nor an operator-set legacy key exists.
     *
     * WHY 1800: the value RunTest used for an absent key before the split, so an installation whose config
     * layers lack every timeout key behaves exactly as before. The shipped config sets the key explicitly.
     */
    public const DEFAULT_RUN_TEST_TIMEOUT_SECONDS = 1800;

    public const TEST_USER_USERNAME = 'TEST_USER.USERNAME';
    public const TEST_USER_PASSWORD = 'TEST_USER.PASSWORD';
    public const TEST_USER_FIRST_NAME = 'TEST_USER.FIRST_NAME';
    public const TEST_USER_LAST_NAME = 'TEST_USER.LAST_NAME';

    /**
     * Size of the pool of interactive test-user slots (see LaneNaming::interactiveLaneId()).
     */
    public const TEST_USER_INTERACTIVE_SLOTS = 'TEST_USER.INTERACTIVE_SLOTS';

    /**
     * Wall-clock limit in seconds of one RunParallel feature process. RunTest reads the same key only as a
     * deprecated fallback (LEGACY_RUN_TEST_TIMEOUT_SECONDS).
     */
    public const PARALLEL_WORKER_TIMEOUT_SECONDS = 'PARALLEL.WORKER_TIMEOUT_SECONDS';

    /**
     * Idle (no progress) limit in seconds of one RunParallel feature process.
     */
    public const PARALLEL_WORKER_IDLE_TIMEOUT_SECONDS = 'PARALLEL.WORKER_IDLE_TIMEOUT_SECONDS';

    /**
     * Idle limit used when PARALLEL.WORKER_IDLE_TIMEOUT_SECONDS is not configured at all.
     *
     * WHY 600: equal to the shipped value. Ten minutes without console output AND without a new run_step row
     * of the lane's feature is a genuine hang, not a slow step.
     */
    public const DEFAULT_WORKER_IDLE_TIMEOUT_SECONDS = 600;

    /**
     * Wall-clock ceiling used when PARALLEL.WORKER_TIMEOUT_SECONDS is not configured at all.
     *
     * WHY 1800: a Behat process needs far longer than any generic CLI default (60 s), and half an hour is a
     * realistic upper bound for one feature. It is a fallback only; the shipped config sets the key explicitly.
     */
    public const DEFAULT_WORKER_TIMEOUT_SECONDS = 1800;

    /**
     * Lane ceiling of RunParallel; also named in its startup banner ("limited by PARALLEL.MAX_WORKERS=...").
     */
    public const PARALLEL_MAX_WORKERS = 'PARALLEL.MAX_WORKERS';

    /**
     * Lane ceiling used when PARALLEL.MAX_WORKERS is not configured at all.
     *
     * WHY 4: equal to the value shipped in Config/axenox.BDT.config.json, so an installation whose config
     * layers lack the key behaves like a stock one.
     */
    public const DEFAULT_MAX_WORKERS = 4;

    /**
     * Resolves the wall-clock timeout of one RunParallel feature process - the ONE meaning of
     * PARALLEL.WORKER_TIMEOUT_SECONDS.
     *
     * WHY ONE RESOLVER: see the class docblock - two readers had drifted into opposite meanings of 0. RunTest
     * has its own key and resolver (resolveRunTestTimeout()), so this one is "per feature" only.
     *
     * WHY THE CALLER RESOLVES IT AT RUN START: a broken value must stop the run before a run row or a lane
     * browser exists; resolved inside the fleet it opened a run and started browsers first.
     *
     * Meaning: key absent -> DEFAULT_WORKER_TIMEOUT_SECONDS; a positive value -> that many seconds; 0 or a
     * negative value -> disabled (NULL), so the process is bounded only by the lane's idle timeout. Anything
     * that is not a number is refused (see secondsOrDisabled()). Symfony Process accepts NULL as "no timeout".
     *
     * @param WorkbenchInterface $workbench Workbench whose BDT app config is read
     * @return ConfigSetting Seconds as float, or NULL when disabled; source key NULL when the default was used
     * @throws ConfigException if the key holds a value that is not a number
     */
    public static function resolveWorkerTimeout(WorkbenchInterface $workbench): ConfigSetting
    {
        return self::resolveSecondsOrDefault(
            $workbench,
            self::PARALLEL_WORKER_TIMEOUT_SECONDS,
            self::DEFAULT_WORKER_TIMEOUT_SECONDS
        );
    }

    /**
     * Resolves the idle (no progress) timeout of one RunParallel feature process - the ONE meaning of
     * PARALLEL.WORKER_IDLE_TIMEOUT_SECONDS.
     *
     * WHY HERE AND NOT IN RunParallel: RunParallel had a private reader that cast the value with (float), so a
     * typo such as "6OO" became 0 - "disabled" - and a hung lane was no longer killed by it. Routing it through
     * the same rule as the other timeouts (secondsOrDisabled()) refuses the typo, and resolving it at run start
     * refuses it before anything is reserved.
     *
     * The idle timer resets whenever the lane shows progress (new console output OR a new run_step row of its
     * feature), so only a genuine hang trips it. Meaning: key absent -> DEFAULT_WORKER_IDLE_TIMEOUT_SECONDS;
     * > 0 -> seconds; 0 or negative -> disabled (NULL). Disabling BOTH RunParallel timeouts lets a hung worker
     * block its lane forever, so at least one should stay enabled.
     *
     * @param WorkbenchInterface $workbench Workbench whose BDT app config is read
     * @return ConfigSetting Seconds as float, or NULL when disabled; source key NULL when the default was used
     * @throws ConfigException if the key holds a value that is not a number
     */
    public static function resolveWorkerIdleTimeout(WorkbenchInterface $workbench): ConfigSetting
    {
        return self::resolveSecondsOrDefault(
            $workbench,
            self::PARALLEL_WORKER_IDLE_TIMEOUT_SECONDS,
            self::DEFAULT_WORKER_IDLE_TIMEOUT_SECONDS
        );
    }

    /**
     * Resolves the wall-clock ceiling of one whole RunTest run, together with the key that supplied it.
     *
     * WHY A SEPARATE KEY: PARALLEL.WORKER_TIMEOUT_SECONDS bounds ONE feature in RunParallel but a whole,
     * possibly multi-feature selection in RunTest; one value could not be right for both.
     *
     * WHY NOT A PLAIN hasOption(): RUN_TEST.TIMEOUT_SECONDS is shipped in the app's default config, so it is
     * always present. A plain presence check would therefore always pick it and silently override an
     * installation that set PARALLEL.WORKER_TIMEOUT_SECONDS = 0 to switch RunTest's ceiling off - that
     * installation would get a timeout back after the update. So only keys an OPERATOR set count first:
     *   1. RUN_TEST.TIMEOUT_SECONDS set in the installation or user config,
     *   2. PARALLEL.WORKER_TIMEOUT_SECONDS set in the installation or user config (legacy),
     *   3. RUN_TEST.TIMEOUT_SECONDS in any other layer (shipped) - the legacy key is deliberately NOT read
     *      from the shipped layer, because shipping it is not an operator decision,
     *   4. DEFAULT_RUN_TEST_TIMEOUT_SECONDS when no layer has it.
     *
     * THE LEGACY STEP IS TEMPORARY: PARALLEL.WORKER_TIMEOUT_SECONDS stops being read here once every
     * installation sets RUN_TEST.TIMEOUT_SECONDS through the deployer config. Until then the returned setting
     * carries the replacement key, and RunTest writes ConfigSetting::getLegacyHint() to the run log.
     *
     * WHY THE CALLER RESOLVES IT AT RUN START: RunTest used to read it at step 7, after the test-user slot,
     * the run row and the browser session were reserved - a typo opened a run and started a browser first.
     *
     * Value meaning (same as before the split): > 0 -> that many seconds; 0 or negative -> disabled (NULL);
     * anything that is not a number is refused (see secondsOrDisabled()).
     *
     * TRADE-OFF OF DISABLING: RunTest has no idle timeout. With 0 a hung interactive Behat process keeps its
     * port, its test-user slot and its open run row until somebody kills it by hand.
     *
     * @param WorkbenchInterface $workbench Workbench whose BDT app config is read
     * @return ConfigSetting Seconds as float, or NULL when disabled; source key NULL when the default was used
     * @throws ConfigException if the chosen key holds a value that is not a number
     */
    public static function resolveRunTestTimeout(WorkbenchInterface $workbench): ConfigSetting
    {
        $cfg = $workbench->getApp(BDTApp::APP_ALIAS)->getConfig();
        $source = self::pickKey($cfg, [self::RUN_TEST_TIMEOUT_SECONDS, self::LEGACY_RUN_TEST_TIMEOUT_SECONDS], true)
            ?? self::pickKey($cfg, [self::RUN_TEST_TIMEOUT_SECONDS], false);
        if ($source === null) {
            return new ConfigSetting((float) self::DEFAULT_RUN_TEST_TIMEOUT_SECONDS, null);
        }
        // getOption() returns the merged value, i.e. the operator's one whenever an operator layer has the key.
        return new ConfigSetting(
            self::secondsOrDisabled($cfg->getOption($source), $source),
            $source,
            $source === self::LEGACY_RUN_TEST_TIMEOUT_SECONDS ? self::RUN_TEST_TIMEOUT_SECONDS : null
        );
    }

    /**
     * Resolves the base behat.yml configured for RunTest and RunParallel (used when --behat_config is not given).
     *
     * WHY HERE AND NOT IN RunScope: the choice between the new and the legacy key follows the same
     * "operator setting vs. shipped default" rule as resolveRunTestTimeout(), and that rule lives in this class.
     * A plain hasOption() would let a RUN.BEHAT_CONFIG shipped one day silently shadow an operator's
     * PARALLEL.BEHAT_CONFIG - the run would use a different base config and nothing would report it. Order:
     *   1. RUN.BEHAT_CONFIG set in the installation or user config,
     *   2. PARALLEL.BEHAT_CONFIG set in the installation or user config (legacy),
     *   3. RUN.BEHAT_CONFIG, then PARALLEL.BEHAT_CONFIG, present in any other layer (shipped),
     *   4. value NULL - the caller uses the installation-root behat.yml.
     * A blank value at the chosen step also means NULL; an operator can therefore set RUN.BEHAT_CONFIG to ""
     * to go back to the root behat.yml although a legacy key is still present.
     *
     * THE LEGACY STEP IS TEMPORARY: PARALLEL.BEHAT_CONFIG stops being read once every installation sets
     * RUN.BEHAT_CONFIG through the deployer config. Until then the returned setting carries the replacement
     * key, and both actions write ConfigSetting::getLegacyHint() to the run log.
     *
     * WHY A NON-STRING VALUE IS REFUSED: a JSON object or number used to be cast to a string - an object became
     * "Array" with a PHP warning, and the run then failed with "behat_config does not exist: Array", which names
     * neither the key nor the real mistake.
     *
     * @param WorkbenchInterface $workbench Workbench whose BDT app config is read
     * @return ConfigSetting Configured path as written (resolving it is the caller's job) or NULL for none
     * @throws ConfigException if the chosen key holds a value that is neither a string nor NULL
     */
    public static function resolveBehatConfigSetting(WorkbenchInterface $workbench): ConfigSetting
    {
        $cfg = $workbench->getApp(BDTApp::APP_ALIAS)->getConfig();
        $keys = [self::RUN_BEHAT_CONFIG, self::LEGACY_PARALLEL_BEHAT_CONFIG];
        $source = self::pickKey($cfg, $keys, true) ?? self::pickKey($cfg, $keys, false);
        if ($source === null) {
            return new ConfigSetting(null, null);
        }

        $value = $cfg->getOption($source);
        if ($value !== null && ! is_string($value)) {
            throw new ConfigException(
                'App config ' . $source . ' must be a file name (string), got ' . get_debug_type($value)
                . '. Set it to the name of a behat.yml in the installation root, or remove it to use the root behat.yml.'
            );
        }
        return new ConfigSetting(
            $value === '' ? null : $value,
            $source,
            $source === self::LEGACY_PARALLEL_BEHAT_CONFIG ? self::RUN_BEHAT_CONFIG : null
        );
    }

    /**
     * Resolves the RunParallel lane ceiling - the ONE meaning of PARALLEL.MAX_WORKERS.
     *
     * WHY CONFIG-DRIVEN: the sensible parallelism level depends on the host (CPU/RAM, number of browser
     * instances it can host), so ops tune it without code changes. There is deliberately NO user-pool
     * ceiling - users are provisioned per role at run-time, so the real cap is this value vs. the number
     * of features.
     *
     * WHY hasOption() FIRST: getOption() on a key no config layer defines throws instead of returning a
     * value, so a missing key aborted the whole parallel run with a generic config error. Absent now means
     * DEFAULT_MAX_WORKERS (same pattern as resolveWorkerTimeout()); a present value below 1 is a real
     * operator error and still fails loudly instead of silently running with some other count.
     *
     * WHY THE CALLER RESOLVES IT AT RUN START: it used to be read after the run row and the lane set existed,
     * so a value below 1 left a run behind that had to be closed as failed.
     *
     * WHY ONLY WHOLE NUMBERS: an (int) cast turned "4abc" into 4, "2.9" into 2 and "abc", "", NULL or FALSE into
     * 0 (refused with a misleading "got 0"), TRUE into 1 - a typo silently changed the lane count or produced an
     * error that hid the real value. Only an integer or a string of digits is accepted.
     *
     * @param WorkbenchInterface $workbench Workbench whose BDT app config is read
     * @return ConfigSetting Maximum number of concurrent lanes (int, at least 1); source key NULL for the default
     * @throws ConfigException if the key is present but not a whole number, or below 1
     */
    public static function resolveMaxWorkers(WorkbenchInterface $workbench): ConfigSetting
    {
        $cfg = $workbench->getApp(BDTApp::APP_ALIAS)->getConfig();
        if (! $cfg->hasOption(self::PARALLEL_MAX_WORKERS)) {
            return new ConfigSetting(self::DEFAULT_MAX_WORKERS, null);
        }
        $raw = $cfg->getOption(self::PARALLEL_MAX_WORKERS);
        if (! is_int($raw) && ! (is_string($raw) && preg_match('/^-?\d+$/', $raw) === 1)) {
            throw new ConfigException(
                'App config ' . self::PARALLEL_MAX_WORKERS . ' must be a whole number of lanes, got '
                . (is_string($raw) ? '"' . $raw . '"' : get_debug_type($raw)) . '.'
            );
        }
        $max = (int) $raw;
        if ($max < 1) {
            throw new ConfigException(self::PARALLEL_MAX_WORKERS . ' must be >= 1, got ' . $max);
        }
        return new ConfigSetting($max, self::PARALLEL_MAX_WORKERS);
    }

    /**
     * Tells whether an operator set the key in the installation or user config, as opposed to the value
     * shipped with the app.
     *
     * WHY: a shipped default is always present, so hasOption() without a scope cannot tell "the operator chose
     * this" from "the app ships this". The browser selection, the RunTest timeout fallback and the base-config
     * fallback all need that distinction; one helper keeps the scope handling identical for all of them.
     *
     * WHY THE USER-SCOPE EXCEPTION IS IGNORED: core registers the user scope only if the app configuration is
     * first loaded after workbench startup, and its scope check throws when that scope was not registered - no
     * user file was loaded then, so the key cannot be set there. The installation scope is always registered,
     * so a missing one is a real error and propagates.
     *
     * @param ConfigurationInterface $config App config to inspect
     * @param string                 $key    Config key
     * @return bool TRUE if the installation or user config file contains the key
     */
    public static function isSetByOperator(ConfigurationInterface $config, string $key): bool
    {
        foreach ([AppInterface::CONFIG_SCOPE_INSTALLATION, AppInterface::CONFIG_SCOPE_USER] as $scope) {
            try {
                if ($config->hasOption($key, $scope)) {
                    return true;
                }
            } catch (OutOfBoundsException $e) {
                if ($scope !== AppInterface::CONFIG_SCOPE_USER) {
                    throw $e;
                }
            }
        }
        return false;
    }

    /**
     * Returns the first of the given keys that is set - by an operator only, or in any config layer.
     *
     * WHY: every renamed key is resolved in two passes - first "did an operator set the new or the legacy key"
     * (isSetByOperator()), then "is any of them present at all" (the shipped layer). Written out per resolver,
     * the two passes were near-identical loops that could drift apart; one helper keeps the order rule in one
     * place.
     *
     * @param ConfigurationInterface $config       App config to inspect
     * @param string[]               $keys         Candidate keys, highest priority first
     * @param bool                   $operatorOnly TRUE = only installation/user scope counts; FALSE = any layer
     * @return string|null The first matching key, NULL if none matches
     */
    private static function pickKey(ConfigurationInterface $config, array $keys, bool $operatorOnly): ?string
    {
        foreach ($keys as $key) {
            if ($operatorOnly ? self::isSetByOperator($config, $key) : $config->hasOption($key)) {
                return $key;
            }
        }
        return null;
    }

    /**
     * Resolves a single-key timeout: the built-in default when no layer has the key, otherwise its value.
     *
     * WHY SHARED: RunParallel's two timeouts follow exactly the same "absent = default, present = validated
     * value" rule; one implementation keeps them from drifting apart again.
     *
     * @param WorkbenchInterface $workbench      Workbench whose BDT app config is read
     * @param string             $key            Config key
     * @param int                $defaultSeconds Value when no layer has the key
     * @return ConfigSetting Seconds as float, or NULL when disabled
     * @throws ConfigException if the key holds a value that is not a number
     */
    private static function resolveSecondsOrDefault(WorkbenchInterface $workbench, string $key, int $defaultSeconds): ConfigSetting
    {
        $cfg = $workbench->getApp(BDTApp::APP_ALIAS)->getConfig();
        // Distinguish "not configured" (fall back to the default) from an explicit 0 (disable).
        if (! $cfg->hasOption($key)) {
            return new ConfigSetting((float) $defaultSeconds, null);
        }
        return new ConfigSetting(self::secondsOrDisabled($cfg->getOption($key), $key), $key);
    }

    /**
     * Converts a configured timeout into Symfony Process' form: positive seconds, or NULL for "no timeout".
     *
     * WHY SHARED: every timeout key must give 0 and negative values the same meaning ("disabled") - the drift
     * between two readers of that rule is what this class was created to end.
     *
     * WHY ANYTHING BUT A NUMBER IS REFUSED: a plain (float) cast turns a typo such as "72OO" (letter O), an empty
     * string, NULL or FALSE into 0, and 0 means "disabled" - a mistyped limit silently became no limit at all;
     * TRUE became a 1-second limit. Refusing names the key and the value, so the operator fixes the typo
     * instead of discovering it when a hung run never ends.
     *
     * @param mixed  $value Raw config value
     * @param string $key   Key the value was read from, named in the error
     * @return float|null Seconds, or NULL when disabled
     * @throws ConfigException if the value is not numeric
     */
    private static function secondsOrDisabled($value, string $key): ?float
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            throw new ConfigException(
                'App config ' . $key . ' must be a number of seconds (0 or negative = no limit), got '
                . (is_string($value) ? '"' . $value . '"' : get_debug_type($value)) . '.'
            );
        }
        $seconds = (float) $value;
        return $seconds > 0 ? $seconds : null;
    }
}
