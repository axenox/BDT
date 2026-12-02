<?php
namespace axenox\BDT\Exceptions;

use exface\Core\Exceptions\RuntimeException;

/**
* Thrown when the connection to the browser is lost or the browser hangs, so the browser must be recovered.
* Caught by UI5ContainerNode (and the step hooks of UI5BrowserContext) to trigger recovery instead of
* marking the test as failed.
*
* WHY "BROWSER" AND NOT A BROWSER PRODUCT: the callers only decide THAT the browser must be recovered;
* HOW (restart a process BDT owns or reattach to a remote one) is the selected browser manager's business.
*/
class BrowserHangException extends RuntimeException {
}
