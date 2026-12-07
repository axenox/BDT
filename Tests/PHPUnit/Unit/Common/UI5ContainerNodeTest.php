<?php

namespace axenox\BDT\Tests\PHPUnit\Unit\Common;

use axenox\BDT\Behat\Contexts\UI5Facade\Nodes\UI5ContainerNode;
use axenox\BDT\Behat\Contexts\UI5Facade\UI5Browser;
use axenox\BDT\Interfaces\TestResultInterface;
use Behat\Mink\Element\NodeElement;
use Behat\Mink\Exception\DriverException;
use Behat\Mink\Session;
use exface\Core\Interfaces\Debug\LogBookInterface;
use exface\Core\Interfaces\Model\UiPageInterface;
use exface\Core\Interfaces\WidgetInterface;
use exface\Core\Widgets\DataColumn;
use exface\Core\Widgets\DataImporter;
use exface\Core\Widgets\Dialog;
use exface\Core\Widgets\Tabs;
use exface\Core\Widgets\WidgetGroup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Prevents rootless-container discovery from skipping alternate-root leaves or checking absent groups.
 */
class UI5ContainerNodeTest extends TestCase
{
    /**
     * Supplies a real importer node with a model that needs no workbench or metadata reads.
     */
    private function importer(): DataImporter
    {
        $widget = $this->createStub(DataImporter::class);
        $widget->method('getId')->willReturn('import');
        $widget->method('getWidgetType')->willReturn('DataImporter');
        $widget->method('getCaption')->willReturn('Import');
        $widget->method('isHidden')->willReturn(false);
        $widget->method('getColumns')->willReturn([$this->createStub(DataColumn::class)]);
        return $widget;
    }

    /**
     * Makes the canonical importer id absent while its actual Panel and jExcel grid are rendered.
     */
    private function renderedImporterScope(): NodeElement
    {
        $scope = $this->createStub(NodeElement::class);
        $scope->method('getAttribute')->willReturn('exfw exfw-Dialog');
        $scope->method('find')->willReturn(null);
        $panel = $this->createStub(NodeElement::class);
        $panel->method('getAttribute')->willReturn('sapMPanel exfw exfw-DataImporter');
        $panel->method('hasClass')->willReturnMap([['sapMPanel', true]]);
        $panel->method('isVisible')->willReturn(true);
        $grid = $this->createStub(NodeElement::class);
        $grid->method('getAttribute')->willReturn('page__import_jexcel');
        $grid->method('hasClass')->willReturnMap([['sapUiTable', true]]);
        $grid->method('isVisible')->willReturn(true);
        $table = $this->createStub(NodeElement::class);
        $table->method('findAll')->willReturn([$this->createStub(NodeElement::class)]);
        $grid->method('find')->willReturnMap([
            ['xpath', 'ancestor::*[contains(concat(" ", normalize-space(@class), " "), " exfw ")][1]', $panel],
            ['css', 'table.jexcel', $table],
        ]);
        $scope->method('findById')->willReturnMap([['page__import_jexcel', $grid]]);
        $panel->method('findById')->willReturnMap([['page__import_jexcel', $grid]]);
        return $scope;
    }

    /**
     * Keeps the real child and importer checks while isolating UI5 scripts and event listeners.
     *
     * @return array{ContainerChildProbe, Session, UI5Browser}
     */
    private function context(NodeElement $scope): array
    {
        $page = $this->createStub(UiPageInterface::class);
        $page->method('getAliasWithNamespace')->willReturn('test.page');
        $parent = $this->createStub(Dialog::class);
        $parent->method('getWidgetType')->willReturn('Dialog');
        $parent->method('getPage')->willReturn($page);
        $session = $this->createMock(Session::class);
        $browser = $this->createMock(UI5Browser::class);
        $browser->method('getElementIdFromWidget')->willReturnCallback(
            /**
             * Gives every model widget a distinct canonical id without invoking a facade.
             */
            static fn(WidgetInterface $widget): string => 'page__' . $widget->getId()
        );
        $browser->method('getPageCurrent')->willReturn($page);
        return [new ContainerChildProbe($scope, $session, $browser, $parent), $session, $browser];
    }

    /**
     * A direct non-container child must run its real grid check before empty-control detection.
     */
    public function testAlternateRootLeafIsCheckedEarly(): void
    {
        [$node, $session, $browser] = $this->context($this->renderedImporterScope());
        $session->expects(self::once())->method('evaluateScript')
            ->with(self::stringContains('getJExcel'))->willReturn(true);
        $browser->expects(self::once())->method('getEventDispatcher')->willReturn(new EventDispatcher());
        $logbook = $this->createMock(LogBookInterface::class);
        $logbook->expects(self::exactly(2))->method('addLine')->willReturnSelf();

        self::assertFalse($node->checkChild($this->importer(), $logbook)->isFailed());
    }

    /**
     * A suffixed grid must establish that an otherwise rootless group has content worth checking.
     */
    public function testImporterIsCheckedInsideRootlessGroup(): void
    {
        [$node, $session, $browser] = $this->context($this->renderedImporterScope());
        $importer = $this->importer();
        $group = $this->createStub(WidgetGroup::class);
        $group->method('getId')->willReturn('group');
        $group->method('getWidgetType')->willReturn('WidgetGroup');
        $group->method('getWidgets')->willReturn([$importer]);
        $group->method('getPage')->willReturn($browser->getPageCurrent());
        $session->expects(self::exactly(2))->method('evaluateScript')->willReturn(true);
        $browser->expects(self::once())->method('getEventDispatcher')->willReturn(new EventDispatcher());
        $lines = [];
        $logbook = $this->createMock(LogBookInterface::class);
        $logbook->expects(self::exactly(3))->method('addLine')->willReturnCallback(
            /**
             * Records the actual check's log, so descending without checking the grid cannot pass.
             */
            static function (string $line) use (&$lines, &$logbook): LogBookInterface {
                $lines[] = $line;
                return $logbook;
            }
        );

        self::assertFalse($node->checkChild($group, $logbook)->isFailed());
        self::assertStringContainsString('renderer readiness are verified', implode("\n", $lines));
        self::assertStringNotContainsString('not on screen', implode("\n", $lines));
    }

    /**
     * Transport failures during alternate-root lookup must escape instead of passing as absent content.
     */
    public function testAlternateRootDriverFailurePropagates(): void
    {
        $scope = $this->createMock(NodeElement::class);
        $scope->method('getAttribute')->willReturn('exfw exfw-Dialog');
        $scope->method('find')->willReturn(null);
        $scope->expects(self::once())->method('findById')
            ->with('page__import_jexcel')
            ->willThrowException(new DriverException('CDP connection lost.'));
        [$node, $session, $browser] = $this->context($scope);
        $group = $this->createStub(WidgetGroup::class);
        $group->method('getId')->willReturn('group');
        $group->method('getWidgetType')->willReturn('WidgetGroup');
        $group->method('getWidgets')->willReturn([$this->importer()]);
        $session->expects(self::once())->method('evaluateScript')->willReturn(true);
        $browser->expects(self::never())->method('getEventDispatcher');
        $logbook = $this->createMock(LogBookInterface::class);
        $logbook->expects(self::never())->method('addLine');
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage('CDP connection lost.');

        $node->checkChild($group, $logbook);
    }

    /**
     * Off-screen leaves and scope-returning containers must not manufacture rendered group content.
     */
    public function testOffScreenGroupPassesOnceWithoutChildRows(): void
    {
        $scope = $this->createStub(NodeElement::class);
        $scope->method('getAttribute')->willReturn('exfw exfw-Dialog');
        $scope->method('find')->willReturn(null);
        $scope->method('findById')->willReturn(null);
        [$node, $session, $browser] = $this->context($scope);
        $tabs = $this->createStub(Tabs::class);
        $tabs->method('getId')->willReturn('tabs');
        $tabs->method('getWidgetType')->willReturn('Tabs');
        $nestedGroup = $this->createStub(WidgetGroup::class);
        $nestedGroup->method('getId')->willReturn('nested');
        $nestedGroup->method('getWidgetType')->willReturn('WidgetGroup');
        $group = $this->createStub(WidgetGroup::class);
        $group->method('getId')->willReturn('group');
        $group->method('getWidgetType')->willReturn('WidgetGroup');
        $group->method('getWidgets')->willReturn([$this->importer(), $tabs, $nestedGroup]);
        $session->expects(self::once())->method('evaluateScript')->willReturn(true);
        $browser->expects(self::never())->method('getEventDispatcher');
        $lines = [];
        $logbook = $this->createMock(LogBookInterface::class);
        $logbook->expects(self::exactly(2))->method('addLine')->willReturnCallback(
            /**
             * Distinguishes one group-level skip from per-child checks or missing-element rows.
             */
            static function (string $line) use (&$lines, &$logbook): LogBookInterface {
                $lines[] = $line;
                return $logbook;
            }
        );

        self::assertFalse($node->checkChild($group, $logbook)->isFailed());
        self::assertCount(1, array_filter(
            $lines,
            /**
             * Counts only the group verdict, not the alternate-root discovery diagnostic.
             */
            static fn(string $line): bool => str_contains($line, 'not on screen')
        ));
        self::assertStringNotContainsString('Cannot find DOM element', implode("\n", $lines));
    }
}

/**
 * Exposes the protected child boundary without replacing the behavior under regression.
 */
class ContainerChildProbe extends UI5ContainerNode
{
    /**
     * Allows focused tests to validate one child without the unrelated parent sibling sweep.
     */
    public function checkChild(WidgetInterface $widget, LogBookInterface $logbook): TestResultInterface
    {
        return $this->checkChildWorksAsExpected($widget, $logbook);
    }
}
