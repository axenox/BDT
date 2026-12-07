<?php
namespace axenox\BDT\Tests\PHPUnit\Unit\BrowserManagers;

use axenox\BDT\Behat\BrowserManagers\RemoteChromeManager;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\Log\LoggerInterface;
use exface\Core\Interfaces\WorkbenchInterface;
use PHPUnit\Framework\TestCase;

/**
 * Covers the tab snapshot of RemoteChromeManager::stop() across a failed cleanup.
 *
 * WHY: stop() used to drop the snapshot of pre-existing tabs even when the cleanup failed. The next start then
 * took a fresh snapshot that included this run's leftover tabs, so they counted as "pre-existing" and were
 * never closed - tabs piled up in the remote container. The snapshot must survive a failed cleanup so a later
 * stop() can still close them, must be dropped after a clean stop, and stop() must detach even when the
 * failure cannot be logged.
 *
 * ISOLATION: the DevTools endpoint is scripted (ScriptedRemoteChromeManager), so no browser has to be reachable.
 */
class RemoteChromeManagerStopTest extends TestCase
{
    /**
     * Cleanup fails -> snapshot kept and the failure logged as a warning -> a later stop() closes the leaked
     * tab and leaves the pre-existing one alone.
     */
    public function testFailedCleanupKeepsTheSnapshotSoALaterStopClosesTheLeakedTab(): void
    {
        $failure = new RuntimeException('Simulated unreachable endpoint');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('logException')->with($failure, LoggerInterface::WARNING);
        $manager = $this->attachedManager($logger);

        $manager->tabListFailure = $failure;
        $manager->stop();
        $this->assertSame([], $manager->closedTabs, 'Nothing can be closed while the endpoint fails');

        $manager->tabListFailure = null;
        $manager->stop();
        $this->assertSame(['leaked'], $manager->closedTabs, 'The kept snapshot must let a later stop() close the leaked tab only');
    }

    /**
     * A clean stop drops the snapshot: a following stop() closes nothing, even a tab opened in between.
     *
     * WHY: without a snapshot every tab is foreign. If a clean stop kept it, a later stop() in the same process
     * would close tabs that a following attach never owned.
     */
    public function testCleanStopDropsTheSnapshotSoAFollowingStopClosesNothing(): void
    {
        $manager = $this->attachedManager($this->createStub(LoggerInterface::class));

        $manager->stop();
        $this->assertSame(['leaked'], $manager->closedTabs);

        $manager->tabs[] = ['type' => 'page', 'id' => 'opened-later'];
        $manager->stop();
        $this->assertSame(['leaked'], $manager->closedTabs, 'Without a snapshot no tab may be closed');
    }

    /**
     * The logger itself throws during a failed cleanup: stop() still detaches and nothing escapes.
     *
     * WHY: the workbench logger writes to a database that may be exactly what is broken. An exception from it
     * must neither keep the manager attached nor escape stop() - callers rely on stop() to give the browser
     * back (e.g. a lease releasing its endpoint lock).
     */
    public function testStopDetachesEvenWhenLoggingTheCleanupFailureThrows(): void
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('logException')->willThrowException(new RuntimeException('Simulated broken log database'));
        $manager = $this->attachedManager($logger);
        $manager->tabListFailure = new RuntimeException('Simulated unreachable endpoint');

        $manager->stop();

        $this->assertFalse($manager->hasActiveSession(), 'stop() must reset the port even when logging fails');
    }

    /**
     * Builds a manager in the state doStart() leaves behind: attached on a port, with the tab "foreign" in its
     * snapshot, and the endpoint reporting that tab plus the tab "leaked" this run opened.
     *
     * WHY REFLECTION: doStart() reads the snapshot over HTTP from a real browser and both properties are private;
     * setting them directly is the only way to reach stop()'s snapshot handling without a browser.
     */
    private function attachedManager(LoggerInterface $logger): ScriptedRemoteChromeManager
    {
        $workbench = $this->createStub(WorkbenchInterface::class);
        $workbench->method('getLogger')->willReturn($logger);
        $manager = new ScriptedRemoteChromeManager($workbench, 'azure-chrome');
        $manager->realStop = true;
        foreach (['port' => 9405, 'initialPageIds' => ['foreign']] as $name => $value) {
            $property = new \ReflectionProperty(RemoteChromeManager::class, $name);
            $property->setAccessible(true);
            $property->setValue($manager, $value);
        }
        $manager->tabs = [
            ['type' => 'page', 'id' => 'foreign'],
            ['type' => 'page', 'id' => 'leaked'],
        ];
        $this->assertTrue($manager->hasActiveSession(), 'Precondition: the manager is attached');
        return $manager;
    }
}
