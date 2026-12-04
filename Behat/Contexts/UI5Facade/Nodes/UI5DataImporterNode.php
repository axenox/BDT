<?php

namespace axenox\BDT\Behat\Contexts\UI5Facade\Nodes;

use axenox\BDT\Behat\Common\Assert;
use axenox\BDT\Behat\Contexts\UI5Facade\JExcelElementId;
use axenox\BDT\Behat\Contexts\UI5Facade\UI5FacadeNodeFactory;
use axenox\BDT\Behat\DatabaseFormatter\SubstepResult;
use axenox\BDT\Interfaces\TestResultInterface;
use Behat\Mink\Element\NodeElement;
use exface\Core\Exceptions\RuntimeException;
use exface\Core\Interfaces\Debug\LogBookInterface;
use exface\Core\Widgets\DataImporter;

/**
 * Checks a write-only importer through its CSS-marked Panel without inheriting data-table APIs.
 */
class UI5DataImporterNode extends UI5AbstractNode
{
    /**
     * Lets container sweeps resolve the Panel instead of waiting for the HTML control's absent DOM.
     *
     * The renderer's CSS-marked Panel has a generated id; the canonical facade id belongs to its
     * inner HTML control. Normal CSS discovery already supplies the Panel directly.
     */
    public function usesOwnDomElement(): bool
    {
        return false;
    }

    /**
     * Keeps the toolbar and grid in the same Panel when a container sweep supplies a larger scope.
     *
     * A known model widget identifies its exact grid; the nearest CSS-marked ancestor must then be
     * an importer Panel. Missing classes or grids fail instead of substituting the dialog or a sibling.
     */
    public function getNodeElement(): NodeElement
    {
        $scope = parent::getNodeElement();
        $type = UI5FacadeNodeFactory::findWidgetType($scope);
        if ($scope->hasClass('sapMPanel') && $type !== null
            && UI5FacadeNodeFactory::isWidgetTypeDerivedFrom($type, 'DataImporter')) {
            return $scope;
        }
        if ($this->widget === null) {
            throw new RuntimeException('Cannot resolve DataImporter: expected its CSS-marked Panel root.');
        }
        $grid = $this->findGridInScope($scope);
        $panel = $grid->find('xpath', 'ancestor::*[contains(concat(" ", normalize-space(@class), " "), " exfw ")][1]');
        $type = $panel === null ? null : UI5FacadeNodeFactory::findWidgetType($panel);
        if ($panel === null || !$panel->hasClass('sapMPanel') || $type === null
            || !UI5FacadeNodeFactory::isWidgetTypeDerivedFrom($type, 'DataImporter')) {
            throw new RuntimeException('Cannot find the CSS-marked DataImporter Panel owning its jExcel grid.');
        }
        return $panel;
    }

    /**
     * Resolves the widget from the inner control id, not the Panel's generated UI5 id.
     *
     * Rejecting an unexpected model type prevents checks from passing for another widget's grid.
     */
    public function getWidget(): DataImporter
    {
        if ($this->widget === null) {
            $gridId = (string) $this->getGridElement()->getAttribute('id');
            $this->widget = $this->getWidgetFromElementId(JExcelElementId::toControlId($gridId));
        }
        if (!$this->widget instanceof DataImporter) {
            throw new RuntimeException('The DataImporter Panel resolved to a different widget type.');
        }
        return $this->widget;
    }

    /**
     * Prevents root resolution and checks from using different grids within one Panel.
     *
     * Without a known widget, exactly one renderer must exist. Ambiguous and missing renderers
     * are defects, not reasons to use the first grid or to report an empty importer as successful.
     */
    private function findGridInScope(NodeElement $scope): NodeElement
    {
        if ($this->widget !== null) {
            $id = JExcelElementId::fromControlId($this->getBrowser()->getElementIdFromWidget($this->widget));
            $grid = $scope->findById($id);
            if ($grid === null || !$grid->hasClass('sapUiTable')) {
                throw new RuntimeException('Cannot find DataImporter jExcel grid "' . $id . '" inside its root.');
            }
            return $grid;
        }
        $grids = $scope->findAll('css', JExcelElementId::GRID_SELECTOR);
        if (count($grids) !== 1) {
            throw new RuntimeException('Expected one jExcel grid inside the DataImporter Panel, found ' . count($grids) . '.');
        }
        return $grids[0];
    }

    /**
     * Restricts every grid operation to this node's own Panel, including after UI5 rerenders.
     */
    protected function getGridElement(): NodeElement
    {
        return $this->findGridInScope($this->getNodeElement());
    }

    /**
     * Verifies the importer grid without triggering toolbar actions.
     *
     * Preview, add-row and import actions may call the server or persist data, so toolbar buttons
     * are not clicked generically. Future button coverage requires a dedicated, explicitly scoped
     * check rather than becoming part of this automatic grid verification.
     */
    public function checkWorksAsExpected(LogBookInterface $logbook): TestResultInterface
    {
        $widget = $this->getWidget();
        $title = 'Looking at ' . $widget->getWidgetType() . ' "' . $widget->getCaption() . '"';
        $logbook->addLine($title);
        return $this->runAsSubstep(
            /**
             * Keeps grid failures inside the normal substep reporting boundary.
             */
            function (SubstepResult $result): TestResultInterface {
                $logbook = $result->getLogbook();
                $this->checkGridWorksAsExpected($logbook);
                return $result;
            },
            $title,
            null,
            $logbook
        );
    }

    /**
     * Distinguishes a visible, initialized import editor from an empty or incomplete HTML control.
     *
     * Empty input data is valid. Missing headers, model columns or renderer methods are not; checking
     * the real renderer API avoids mistaking static table markup for a working import editor.
     */
    protected function checkGridWorksAsExpected(LogBookInterface $logbook): void
    {
        $grid = $this->getGridElement();
        Assert::assertTrue($this->getNodeElement()->isVisible(), 'DataImporter Panel is not visible.');
        Assert::assertTrue($grid->isVisible(), 'DataImporter jExcel grid is not visible.');
        $table = $grid->find('css', 'table.jexcel');
        if ($table === null) {
            throw new RuntimeException('Cannot find the jExcel table inside the DataImporter grid.');
        }
        $headers = $table->findAll('css', 'thead:not(.footer) > tr:first-child > td[data-x]');
        Assert::assertNotEmpty($headers, 'DataImporter jExcel grid has no column headers.');
        Assert::assertCount(count($this->getWidget()->getColumns()), $headers, 'DataImporter grid does not render all configured columns.');

        $idJs = json_encode($grid->getAttribute('id'), JSON_THROW_ON_ERROR);
        $ready = $this->getFromJavascript(<<<JS
(function(id) {
    var element = document.getElementById(id);
    if (!element || !element.exfWidget || typeof element.exfWidget.getJExcel !== 'function') {
        throw new Error('DataImporter renderer is not initialized: ' + id);
    }
    var editor = element.exfWidget.getJExcel();
    if (!editor || typeof editor.getData !== 'function' || !Array.isArray(editor.getData(false))) {
        throw new Error('DataImporter jExcel data API is not ready: ' + id);
    }
    return true;
})($idJs)
JS
        );
        Assert::assertSame(true, $ready, 'DataImporter renderer did not confirm readiness.');
        $logbook->addLine('DataImporter Panel and grid are visible; configured columns and renderer readiness are verified.');
    }
}
