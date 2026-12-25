<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Maduser\Aldente\Laravel\Documents\Attachments;

/** Immutable history. Fan-out forks transcripts while keeping a shared spending limit. */
final readonly class Conversation
{
    /**
     * @param  list<Message>  $messages
     * @param  array<string,Tool>  $tools
     */
    public function __construct(public Budget $budget, public array $messages = [], public array $tools = [], public ?Attachments $attachments = null) {}

    public function attach(Attachments $files): self
    {
        return new self($this->budget, $this->messages, $this->tools, new Attachments([...($this->attachments->files ?? []), ...$files->files]));
    }
}
