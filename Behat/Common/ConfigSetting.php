<?php
namespace axenox\BDT\Behat\Common;

/**
 * One resolved app-config value of a run, together with the key it came from.
 *
 * WHY A VALUE OBJECT: a run resolves its settings at the start - before a test-user slot, a run row or a browser
 * exists, so a broken value stops the run while nothing has to be cleaned up - but it reports them later, once
 * the run log exists. Between the two points the value alone is not enough: messages must name the key that
 * really supplied it (the operator may still use a legacy key), and a legacy key must be reported with the key
 * that replaces it. Carrying all of that in one immutable object means it is resolved exactly once and cannot
 * be re-read with a different result later in the run.
 */
final class ConfigSetting
{
    /** @var mixed */
    private $value;

    private ?string $sourceKey;

    private ?string $replacementKey;

    /**
     * @param mixed       $value          The resolved, validated value
     * @param string|null $sourceKey      Key that supplied it; NULL when the built-in default was used
     * @param string|null $replacementKey Key that replaces $sourceKey when that is a legacy key, otherwise NULL
     */
    public function __construct($value, ?string $sourceKey, ?string $replacementKey = null)
    {
        $this->value = $value;
        $this->sourceKey = $sourceKey;
        $this->replacementKey = $replacementKey;
    }

    /**
     * @return mixed The resolved value
     */
    public function getValue()
    {
        return $this->value;
    }

    /**
     * Key that supplied the value, so messages can name what the operator must change.
     *
     * @return string|null NULL when no config layer had any of the keys and the built-in default was used
     */
    public function getSourceKey(): ?string
    {
        return $this->sourceKey;
    }

    /**
     * Returns the key to name in a message: the source key, or - for a built-in default - the key an operator
     * would set to change it.
     *
     * WHY: "Adjust <key>" must never print an empty key name just because no layer defined one yet.
     *
     * @param string $fallbackKey Key to name when the built-in default was used
     */
    public function getSourceKeyOr(string $fallbackKey): string
    {
        return $this->sourceKey ?? $fallbackKey;
    }

    /**
     * Builds the run-log line that tells the operator to move from a legacy key to its replacement.
     *
     * WHY ONE TEXT FOR EVERY LEGACY KEY: the legacy keys are read only temporarily (until every installation
     * sets the new keys through the deployer config). Operators must find every place they still use one, and a
     * single wording is what they can search the run logs for.
     *
     * @return string|null The hint, or NULL when the value did not come from a legacy key
     */
    public function getLegacyHint(): ?string
    {
        if ($this->replacementKey === null || $this->sourceKey === null) {
            return null;
        }
        return 'Value taken from the legacy key ' . $this->sourceKey . ' - set ' . $this->replacementKey
            . ' instead; ' . $this->sourceKey . ' is read only until every installation sets ' . $this->replacementKey . '.';
    }
}
