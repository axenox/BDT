<?php
namespace axenox\BDT\Behat\Common\Traits;

/**
 * Builds the Mink session entry of a Chrome browser driven over the DevTools protocol - for every Chrome manager.
 *
 * WHY IT EXISTS: GeneratedBehatConfig used to hard-code this entry (session CHROME_DEBUG_API with the `chrome`
 * driver node), so the browser-neutral config writer knew the Chrome driver layout, and a new kind of browser
 * would have needed a change there. The managers now hand over the finished entry in their
 * BrowserConfigFragment and the writer only serializes it.
 *
 * WHY A TRAIT AND NOT AbstractBrowserManager: the base class serves every kind of browser and must stay free of
 * Chrome knowledge. WHY NOT ChromeDevToolsHttpClient, the one Chrome-specific class both managers already
 * share: it is an HTTP client for the DevTools endpoint, and a Behat config layout is not part of that job.
 * Both Chrome managers (local and remote) use this one trait, so the entry exists in exactly one place.
 */
trait ChromeMinkSessionTrait
{
    /**
     * Returns the Mink sessions (session name => driver config) for a Chrome reachable at the given DevTools api_url.
     *
     * WHY THE SESSION NAME STAYS CHROME_DEBUG_API: BaseConfig.yml, Behat init and the app config refer to the
     * session by this name; the generated config must override exactly that session, not add a second one.
     *
     * WHY PRIVATE: only the two Chrome managers may know this layout; every other class - the config writer and
     * the tests included - sees it only through the BrowserConfigFragment a manager returns. A public builder
     * would invite a second caller to assemble Mink sessions on its own, which is the drift this trait ends.
     * Static because the entry depends on nothing but the api_url.
     *
     * @param string $apiUrl DevTools api_url of the browser, already normalized by the manager
     * @return array<string,array<string,mixed>> Mink `sessions` node, written unchanged into the generated config
     */
    private static function buildMinkSessions(string $apiUrl): array
    {
        return ['CHROME_DEBUG_API' => ['chrome' => ['api_url' => $apiUrl]]];
    }
}
