<?php
namespace axenox\BDT\Tests\PHPUnit\Unit\Common;

use axenox\BDT\Behat\BrowserManagers\BrowserManagerInterface;
use axenox\BDT\Behat\BrowserManagers\OwnsBrowserProcessInterface;
use axenox\BDT\Tests\Behat\Contexts\UI5Facade\UI5BrowserContext;
use PHPUnit\Framework\TestCase;

/**
 * Covers which recovery message UI5BrowserContext reports for which kind of browser manager.
 *
 * WHY: the message used to be chosen by checking for one concrete manager class; it now depends on whether
 * the manager owns the browser process. Only such a manager can restart a dead browser - any other manager
 * must never announce a restart it cannot do. Manager doubles keep this free of any real browser.
 */
class UI5BrowserContextRecoveryMessageTest extends TestCase
{
    private function describe(BrowserManagerInterface $manager, bool $browserAlive): string
    {
        return (new \ReflectionMethod(UI5BrowserContext::class, 'describeRecoveryAction'))
            ->invoke(null, $manager, $browserAlive);
    }

    /**
     * A manager that owns a dead browser process restarts it.
     */
    public function testOwnedDeadBrowserIsRestarted(): void
    {
        $manager = $this->createStubForIntersectionOfInterfaces([BrowserManagerInterface::class, OwnsBrowserProcessInterface::class]);
        $manager->method('describe')->willReturn('local Chrome, headless, port 9201');

        $this->assertSame(
            'The browser was lost (local Chrome, headless, port 9201) - restarting it and logging in again. Target: ',
            $this->describe($manager, false)
        );
    }

    /**
     * A manager that owns a browser process that is still alive only reattaches to it.
     */
    public function testOwnedLiveBrowserIsReattached(): void
    {
        $manager = $this->createStubForIntersectionOfInterfaces([BrowserManagerInterface::class, OwnsBrowserProcessInterface::class]);
        $manager->method('describe')->willReturn('local Chrome, headless, port 9201');

        $this->assertSame(
            'The browser page was lost (local Chrome, headless, port 9201) - reattaching and logging in again. Target: ',
            $this->describe($manager, true)
        );
    }

    /**
     * A manager that does not own the browser process only reattaches - even when the browser does not answer.
     */
    public function testBrowserNotOwnedIsOnlyReattached(): void
    {
        $manager = $this->createStub(BrowserManagerInterface::class);
        $manager->method('describe')->willReturn('remote Chrome at http://bdt-chrome.internal:9222');

        foreach ([false, true] as $browserAlive) {
            $this->assertSame(
                'The browser session was lost (remote Chrome at http://bdt-chrome.internal:9222) - reattaching and logging in again. Target: ',
                $this->describe($manager, $browserAlive)
            );
        }
    }
}
