<?php
namespace axenox\BDT\Behat\BrowserManagers;

/**
 * What a generated Behat config needs from the browser: the finished Mink session entry, the optional Mink
 * base_url and the DatabaseFormatterExtension `browser` node (name + per-run config).
 *
 * WHY IT EXISTS: GeneratedBehatConfig used to receive the manager, a port and a profile dir and branched on
 * the kind of browser itself - so it had to know LocalChromeManager, the DevTools endpoint normalization and
 * the Chrome session layout. Only the browser manager knows those. The manager now hands over this finished
 * description, and the config writer only serializes it; a new kind of browser needs no change there.
 *
 * WHY THE WHOLE SESSION ENTRY AND NOT ONLY AN api_url: an api_url alone still forced the writer to know which
 * Mink session and which driver node it belongs to - which is driver knowledge, i.e. the manager's.
 *
 * WHY IMMUTABLE: one fragment is read by the config writer while the lease that produced it still owns the
 * resources it describes. A fragment that could be changed afterwards could describe a port or profile the
 * lease does not hold.
 */
final class BrowserConfigFragment
{
    /**
     * Holds the values exactly as they go into the generated config.
     *
     * @param array<string,array<string,mixed>> $minkSessions  Mink `sessions` node (session name => driver config), written unchanged
     * @param string|null                       $baseUrl       Mink base_url; NULL = not written, the base config's value applies
     * @param string|null                       $browserName   browser.name - the definition the coordinator resolved; NULL on the legacy path
     * @param array<string,mixed>               $browserConfig browser.config - per-run values only; may be empty but is always written
     */
    public function __construct(
        private array $minkSessions,
        private ?string $baseUrl,
        private ?string $browserName,
        private array $browserConfig
    ) {
    }

    /**
     * Returns the Mink `sessions` node built by the manager, so the Behat child talks to exactly the browser
     * the manager reserved, through the driver the manager chose.
     *
     * @return array<string,array<string,mixed>>
     */
    public function getMinkSessions(): array
    {
        return $this->minkSessions;
    }

    /**
     * Returns the Mink base_url, or NULL when the browser reaches the application the same way the server does.
     *
     * WHY NULLABLE: only an attached browser sees the application under another address; for a local browser
     * the base config's base_url must stay in force, so nothing may be written.
     */
    public function getBaseUrl(): ?string
    {
        return $this->baseUrl;
    }

    /**
     * Returns browser.name, so the Behat child builds exactly the definition the coordinator resolved.
     */
    public function getBrowserName(): ?string
    {
        return $this->browserName;
    }

    /**
     * Returns browser.config - the per-run values (e.g. port and profile dir) of this session.
     *
     * @return array<string,mixed>
     */
    public function getBrowserConfig(): array
    {
        return $this->browserConfig;
    }
}
