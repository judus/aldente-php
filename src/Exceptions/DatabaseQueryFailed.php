<?php

declare(strict_types=1);

namespace Werft\Laravel\Exceptions;

final class DatabaseQueryFailed extends \RuntimeException implements StudioException {}
