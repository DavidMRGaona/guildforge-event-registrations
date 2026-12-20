<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\Support;

use App\Application\Mail\Content\DTOs\MailContentBlock;
use App\Notifications\Support\EscapesMarkdown;
use App\Notifications\Support\MailPart;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * A mail line naming what people write (an event's title or place, a name), whose Markdown must never
 * count (event-registrations#156). Laravel reads every line as Markdown for the HTML part and prints it
 * as it is in the plain text part, so escaping the value in the line itself would show its backslashes
 * there. A value with Markdown punctuation goes instead in a MailPart of the core: escaped with
 * EscapesMarkdown in the HTML, as written in the plain text. A value without any keeps the plain line,
 * exactly as the mail always wrote it.
 */
final class LiteralLine
{
    /**
     * A translated line whose replacements are all literal text.
     *
     * @param  array<string, string|int>  $values
     */
    public static function trans(string $key, array $values): string|MailPart
    {
        $text = __($key, $values);
        $escaped = array_map(static fn (string|int $value): string => EscapesMarkdown::escape((string) $value), $values);

        if ($escaped === array_map(strval(...), $values)) {
            return $text;
        }

        return self::part(__($key, $escaped), $text);
    }

    /**
     * The greeting, by the same rule. Laravel prints it after «# » with Blade's {{ }}, which draws an
     * Htmlable as it is, like any line; only its docblock says string.
     *
     * @param  array<string, string|int>  $values
     */
    public static function greet(MailMessage $mail, string $key, array $values): MailMessage
    {
        // @phpstan-ignore argument.type (a MailPart greeting is drawn like a MailPart line: see above)
        return $mail->greeting(self::trans($key, $values));
    }

    /**
     * «**Label:** value», the label in bold and the value literal.
     */
    public static function labelled(string $label, string $value): string|MailPart
    {
        $text = '**'.$label.':** '.$value;
        $escaped = EscapesMarkdown::escape($value);

        if ($escaped === $value) {
            return $text;
        }

        return self::part('**'.$label.':** '.$escaped, $text);
    }

    /**
     * The HTML is what Blade would print for the escaped line: the mail's Markdown reads it next.
     */
    private static function part(string $markdown, string $text): MailPart
    {
        return MailPart::of(new MailContentBlock(e($markdown), $text));
    }
}
