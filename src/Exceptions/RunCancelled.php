<?php

declare(strict_types=1);

namespace Werft\Laravel\Exceptions;

use Werft\Graph\Exceptions\GraphException;

final class RunCancelled extends \RuntimeException implements GraphException, StudioException {}
