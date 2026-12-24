<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Exceptions;

use Maduser\Aldente\Graph\Exceptions\GraphException;

final class RunCancelled extends \RuntimeException implements GraphException, StudioException {}
