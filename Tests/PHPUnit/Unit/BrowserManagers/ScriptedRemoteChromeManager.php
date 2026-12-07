<?php
namespace axenox\BDT\Tests\PHPUnit\Unit\BrowserManagers;

use axenox\BDT\Behat\BrowserManagers\BrowserStartResult;
use axenox\BDT\Behat\BrowserManagers\RemoteChromeManager;

/**
 * Remote manager whose attach and detach are scripted, so the reservation runs without a reachable browser.
 *
 * WHY ITS OWN FILE: RemoteChromeManager's config fragment is private and reachable only through
 * reserveSession(). Tests outside RemoteChromeSessionLeaseTest select this class in an in-memory browser
 * definition to reserve a real lease; a class declared inside another test file is not autoloadable.
 */
class ScriptedRemoteChromeManager extends RemoteChromeManager
{
    public int $starts = 0;
    public int $stops = 0;
    public ?\Throwable $startFailure = null;
    public ?\Throwable $stopFailure = null;

    /**
     * TRUE runs RemoteChromeManager's real stop() (tab cleanup and snapshot handling) after counting.
     */
    public bool $realStop = false;

    /** @var array<int,array<string,string>> Tab list the scripted DevTools endpoint reports */
    public array $tabs = [];
    public ?\Throwable $tabListFailure = null;

    /** @var string[] Target ids closeTab() was called with, in order */
    public array $closedTabs = [];

    /**
     * Counts the attach and fails it when scripted to.
     */
    protected function doStart(): BrowserStartResult
    {
        $this->starts++;
        if ($this->startFailure !== null) {
            throw $this->startFailure;
        }
        return new BrowserStartResult(9405, null, 0.0);
    }

    /**
     * Counts the detach and fails it when scripted to; with $realStop it runs the real cleanup.
     *
     * WHY OPT-IN: the lease tests only need to count detaches; the stop tests need the real snapshot logic.
     */
    public function stop(): void
    {
        $this->stops++;
        if ($this->stopFailure !== null) {
            throw $this->stopFailure;
        }
        if ($this->realStop) {
            parent::stop();
        }
    }

    /**
     * Returns the scripted tab list, or fails like an unreachable endpoint when scripted to.
     *
     * WHY: the real list comes over HTTP from a browser; the stop tests must run without one.
     */
    public function getTabList(): array
    {
        if ($this->tabListFailure !== null) {
            throw $this->tabListFailure;
        }
        return $this->tabs;
    }

    /**
     * Records the close instead of sending it, so a test can assert exactly which tabs were closed.
     */
    public function closeTab(string $targetId): void
    {
        $this->closedTabs[] = $targetId;
        $this->tabs = array_values(array_filter($this->tabs, fn (array $tab) => ($tab['id'] ?? null) !== $targetId));
    }
}
