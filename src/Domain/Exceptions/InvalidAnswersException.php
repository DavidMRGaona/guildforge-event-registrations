<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Domain\Exceptions;

use DomainException;
use Modules\EventRegistrations\Domain\Enums\AnswerProblem;

final class InvalidAnswersException extends DomainException
{
    /**
     * @param  array<int|string, AnswerProblem>  $problems  by field name
     */
    private function __construct(string $message, public readonly array $problems)
    {
        parent::__construct($message);
    }

    /**
     * @param  array<int|string, AnswerProblem>  $problems  by field name
     */
    public static function forEvent(string $eventId, array $problems): self
    {
        return new self("The answers to the form of event {$eventId} are not valid.", $problems);
    }
}
