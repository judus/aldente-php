<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

use DateTimeImmutable;
use Exception;

/** Live server-side failure. Context objects retain identity, not a deep copy. */
final readonly class NodeError
{
    public string $nodeId;

    public string $message;

    public string $exceptionClass;

    public int|string $code;

    public function __construct(
        public string $nodeType,
        public ExecutionContextInterface $context,
        public Exception $exception,
        public DateTimeImmutable $occurredAt = new DateTimeImmutable,
    ) {
        $this->nodeId = $context->nodeId();
        $this->message = $exception->getMessage();
        $this->exceptionClass = $exception::class;
        $this->code = $exception->getCode();
    }
}
