<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Exceptions;

/** An explicit terminal failure, never a recoverable node exception. */
final class WorkflowFailed extends \RuntimeException implements GraphException {}
