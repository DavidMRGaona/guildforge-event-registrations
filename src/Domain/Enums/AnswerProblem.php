<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Domain\Enums;

/**
 * Why an answer to the event's form is refused.
 */
enum AnswerProblem: string
{
    /** The question must be answered and was not. */
    case Missing = 'missing';

    /** The answer is not one of the options the question offers. */
    case NotOffered = 'not_offered';
}
