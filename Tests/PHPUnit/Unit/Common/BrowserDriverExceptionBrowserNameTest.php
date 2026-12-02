<?php
namespace axenox\BDT\Tests\PHPUnit\Unit\Common;

use axenox\BDT\Behat\BrowserManagers\BrowserManagerFactory;
use axenox\BDT\Behat\BrowserManagers\BrowserManagerInterface;
use axenox\BDT\Exceptions\BrowserDriverException;
use Behat\Mink\Session;
use PHPUnit\Framework\TestCase;

/**
 * Covers the caption of the browser tab in the debug widget of a BrowserDriverException.
 *
 * WHY: the caption used to be a hard-coded "Chrome". It now comes from the selected browser definition and
 * must fall back to "Browser" whenever there is no name - also when no manager exists yet, because it is
 * read while an error is being rendered and must never throw there.
 *
 * ISOLATION: the factory's process-wide instance is replaced by a manager double for each test and restored
 * afterwards, so no browser is created and no other test sees the double.
 */
class BrowserDriverExceptionBrowserNameTest extends TestCase
{
    private ?BrowserManagerInterface $originalInstance = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalInstance = $this->instanceProperty()->getValue();
    }

    protected function tearDown(): void
    {
        $this->instanceProperty()->setValue(null, $this->originalInstance);
        parent::tearDown();
    }

    private function instanceProperty(): \ReflectionProperty
    {
        return new \ReflectionProperty(BrowserManagerFactory::class, 'instance');
    }

    private function browserName(): string
    {
        $exception = new BrowserDriverException($this->createStub(Session::class), 'browser connection lost');
        return (new \ReflectionMethod($exception, 'getBrowserName'))->invoke($exception);
    }

    private function useManagerNamed(?string $name): void
    {
        $manager = $this->createStub(BrowserManagerInterface::class);
        $manager->method('getBrowserName')->willReturn($name);
        $this->instanceProperty()->setValue(null, $manager);
    }

    /**
     * The caption names the browser definition the run selected.
     */
    public function testNameOfTheSelectedBrowserDefinition(): void
    {
        $this->useManagerNamed('azure-chrome');

        $this->assertSame('azure-chrome', $this->browserName());
    }

    /**
     * Without an initialized manager the caption falls back instead of throwing.
     */
    public function testFallbackWhenNoManagerIsInitialized(): void
    {
        $this->instanceProperty()->setValue(null, null);

        $this->assertSame('Browser', $this->browserName());
        $this->assertNull($this->instanceProperty()->getValue(), 'Reading the name must not create a manager');
    }

    /**
     * A manager built from legacy keys has no definition name; the caption falls back.
     */
    public function testFallbackWhenTheManagerHasNoName(): void
    {
        $this->useManagerNamed(null);

        $this->assertSame('Browser', $this->browserName());
    }
}
