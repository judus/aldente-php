<?php

declare(strict_types=1);

namespace Werft\Laravel\Exceptions;

final class RunCancelled extends \RuntimeException implements StudioException {}
