<?php

namespace axenox\BDT\Behat\Contexts\UI5Facade;

/**
 * Keeps spreadsheet and importer renderer ids aligned with their widget-model control ids.
 */
final class JExcelElementId
{
    private const SUFFIX = '_jexcel';

    public const GRID_SELECTOR = '.sapUiTable[id$="' . self::SUFFIX . '"]';

    /**
     * Gives every jExcel node the same renderer id for a known facade control.
     */
    public static function fromControlId(string $controlId): string
    {
        return $controlId . self::SUFFIX;
    }

    /**
     * Prevents model lookups from treating the renderer suffix as part of the widget id.
     *
     * Unsuffixed ids remain unchanged to preserve the existing spreadsheet lookup contract.
     */
    public static function toControlId(string $gridId): string
    {
        return str_ends_with($gridId, self::SUFFIX)
            ? substr($gridId, 0, -strlen(self::SUFFIX))
            : $gridId;
    }
}
