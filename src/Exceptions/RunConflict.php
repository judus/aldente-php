<?php

declare(strict_types=1);

namespace Werft\Laravel\Exceptions;

final class RunConflict extends \RuntimeException implements StudioException {}
