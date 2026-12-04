<?php

namespace axenox\BDT\Tests\PHPUnit\Unit\Common;

use axenox\BDT\Behat\Contexts\UI5Facade\JExcelElementId;
use axenox\BDT\Behat\Contexts\UI5Facade\Nodes\UI5DataImporterNode;
use axenox\BDT\Behat\Contexts\UI5Facade\Nodes\UI5DialogNode;
use axenox\BDT\Behat\Contexts\UI5Facade\UI5Browser;
use axenox\BDT\Behat\Contexts\UI5Facade\UI5FacadeNodeFactory;
use axenox\BDT\Behat\Contexts\UI5Facade\UI5WaitManager;
use axenox\BDT\Behat\DatabaseFormatter\SubstepResult;
use axenox\BDT\Behat\Events\SubstepCoverageIdentity;
use Behat\Mink\Element\NodeElement;
use Behat\Mink\Session;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\Debug\LogBookInterface;
use exface\Core\Widgets\DataImporter;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Pins CSS-based Panel discovery and the shared renderer-id contract without application data.
 */
class UI5DataImporterNodeTest extends TestCase
{
    /**
     * Supplies the renderer's actual root classes rather than marking the inner grid as a widget.
     */
    private function panel(): NodeElement
    {
        $panel = $this->createStub(NodeElement::class);
        $panel->method('getAttribute')->willReturnMap([
            ['id', 'import-panel'],
            ['class', 'sapMPanel exfw exfw-DataImporter'],
        ]);
        $panel->method('hasClass')->willReturnMap([['sapMPanel', true]]);
        $panel->method('isVisible')->willReturn(true);
        return $panel;
    }

    /**
     * Preserves reversible id conversion for both nodes, including widget ids containing underscores.
     */
    public function testSharedControlAndGridIdsRoundTrip(): void
    {
        $id = 'page__dialog_import';
        self::assertSame($id . '_jexcel', JExcelElementId::fromControlId($id));
        self::assertSame($id, JExcelElementId::toControlId(JExcelElementId::fromControlId($id)));
        self::assertSame('page__jexcel_column', JExcelElementId::toControlId('page__jexcel_column'));
        self::assertSame($id, JExcelElementId::toControlId($id));
    }

    /**
     * The scoped count must use the ordinary CSS selector and factory, not the dialog's widget model.
     */
    public function testScopedCountUsesCssMarkedPanel(): void
    {
        $panel = $this->panel();
        $scope = $this->createMock(NodeElement::class);
        $scope->method('getAttribute')->willReturn('dialog');
        $scope->expects(self::once())->method('findAll')->with('css', '.exfw-DataImporter')->willReturn([$panel]);
        $dialog = $this->createMock(UI5DialogNode::class);
        $dialog->expects(self::never())->method('getWidget');
        $browser = $this->getMockBuilder(UI5Browser::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['buildCssSelectorForWidgetType', 'resolveContainerElement', 'getSession'])
            ->getMock();
        $browser->expects(self::once())->method('buildCssSelectorForWidgetType')
            ->with('DataImporter')->willReturn('.exfw-DataImporter');
        $browser->method('resolveContainerElement')->willReturn($scope);
        $browser->method('getSession')->willReturn($this->createStub(Session::class));
        (new ReflectionProperty(UI5Browser::class, 'waitManager'))
            ->setValue($browser, $this->createStub(UI5WaitManager::class));

        $nodes = $browser->findWidgetNodesInNode($dialog, 'DataImporter', 1, 0);

        self::assertCount(1, $nodes);
        self::assertInstanceOf(UI5DataImporterNode::class, $nodes[0]);
        self::assertSame($panel, $nodes[0]->getNodeElement());
        self::assertTrue(UI5FacadeNodeFactory::hasAutomatedCheck('DataImporter'));
    }

    /**
     * Normal page-wide DOM discovery must return the Panel rather than replacing it with its grid.
     */
    public function testFactoryKeepsPanelAsNodeRoot(): void
    {
        $panel = $this->panel();
        $node = UI5FacadeNodeFactory::createFromNodeElement(
            $panel, $this->createStub(Session::class), $this->createStub(UI5Browser::class)
        );

        self::assertInstanceOf(UI5DataImporterNode::class, $node);
        self::assertSame($panel, $node->getNodeElement());
        self::assertSame('import-panel', $node->getElementId());
    }

    /**
     * A missing renderer must fail explicitly instead of treating the Panel itself as a working grid.
     */
    public function testMissingGridFails(): void
    {
        $panel = $this->panel();
        $panel->method('findAll')->willReturn([]);
        $node = new ImporterPanelProbe($panel, $this->createStub(Session::class), $this->createStub(UI5Browser::class));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Expected one jExcel grid inside the DataImporter Panel, found 0.');

        $node->readGrid();
    }

    /**
     * Multiple grids without model identity must fail rather than silently selecting a sibling editor.
     */
    public function testAmbiguousGridFails(): void
    {
        $panel = $this->panel();
        $panel->method('findAll')->willReturn([
            $this->createStub(NodeElement::class), $this->createStub(NodeElement::class),
        ]);
        $node = new ImporterPanelProbe($panel, $this->createStub(Session::class), $this->createStub(UI5Browser::class));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Expected one jExcel grid inside the DataImporter Panel, found 2.');

        $node->readGrid();
    }

    /**
     * Automatic importer checks must verify the grid without even enumerating toolbar actions.
     */
    public function testWorksAsExpectedChecksOnlyGrid(): void
    {
        $widget = $this->createMock(DataImporter::class);
        $widget->method('getWidgetType')->willReturn('DataImporter');
        $widget->method('getCaption')->willReturn('Import');
        $widget->expects(self::never())->method('getButtons');
        $logbook = $this->createStub(LogBookInterface::class);
        $node = $this->getMockBuilder(ImporterPanelProbe::class)
            ->setConstructorArgs([
                $this->panel(), $this->createStub(Session::class), $this->createStub(UI5Browser::class), $widget,
            ])
            ->onlyMethods(['checkGridWorksAsExpected'])
            ->getMock();
        $node->expects(self::once())->method('checkGridWorksAsExpected')->with($logbook);
        self::assertFalse($node->checkWorksAsExpected($logbook)->isFailed());
    }
}

/**
 * Exposes renderer resolution without binding tests to database-backed reporting infrastructure.
 */
class ImporterPanelProbe extends UI5DataImporterNode
{
    /**
     * Allows missing and ambiguous renderer checks to exercise the real node lookup.
     */
    public function readGrid(): NodeElement
    {
        return $this->getGridElement();
    }

    /**
     * Runs orchestration without screenshots, event dispatch or database-backed error logging.
     */
    public function runAsSubstep(
        callable $callable,
        string $title,
        ?string $category = null,
        ?LogBookInterface $logbook = null,
        ?callable $onFailure = null,
        ?SubstepCoverageIdentity $coverageIdentity = null
    ): SubstepResult {
        return $callable(SubstepResult::createPassed($logbook));
    }
}
