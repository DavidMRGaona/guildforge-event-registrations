<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Notifications\EditableMails;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\Content\DTOs\EditableMailSlotsDTO;
use App\Application\Mail\Content\DTOs\MailPlaceholderDTO;
use App\Domain\Mail\Content\MailButton;

/**
 * What the mails to whoever registers for an event have in common as editable mails
 * (event-registrations#151): the association may change the subject, the general line of the
 * mail, a closing line and, except in the «only text» ones, add two buttons of its own. The
 * greeting, the lines with the event's data and the button to the event stay the module's.
 */
abstract readonly class RegistrationEditableMail implements EditableMailInterface
{
    private const string MODULE_PREFIX = 'event-registrations.';

    private const string EMAILS = 'event-registrations::messages.emails.';

    public function label(): string
    {
        return __(self::EMAILS.'editable.'.$this->type().'.label');
    }

    public function description(): string
    {
        return __(self::EMAILS.'editable.'.$this->type().'.description');
    }

    public function placeholders(): array
    {
        return [
            $this->placeholder('name'),
            $this->placeholder('site'),
            $this->placeholder('event'),
            $this->placeholder('date'),
            // An event may have no place
            $this->placeholder('location', mayBeEmpty: true),
            $this->placeholder('event_url', isLink: true),
            ...$this->extraPlaceholders(),
        ];
    }

    public function slots(): EditableMailSlotsDTO
    {
        // The main button leads to the event: it is what the mail is for, never the association's
        return new EditableMailSlotsDTO(
            subject: true,
            body: true,
            signOff: true,
            mainButton: false,
            extraButtons: $this->offersButtons(),
        );
    }

    public function defaultSubject(): string
    {
        return __(self::EMAILS.$this->subjectLine(), ['event' => '{{event}}', 'date' => '{{date}}']);
    }

    public function defaultBody(): string
    {
        $line = $this->generalLine();

        return $line === null ? '' : '<p>'.e(__(self::EMAILS.$line)).'</p>';
    }

    public function defaultSignOff(): string
    {
        return '';
    }

    public function defaultMainButton(): ?MailButton
    {
        return null;
    }

    public function variants(): array
    {
        return [];
    }

    /**
     * The translation of the mail's subject, under `emails.`.
     */
    abstract protected function subjectLine(): string;

    /**
     * The translation of the general line the association's text replaces, under `emails.`;
     * null when the mail has none and the text only adds.
     */
    abstract protected function generalLine(): ?string;

    /**
     * Whether the association may add buttons of its own; «only text» otherwise.
     */
    protected function offersButtons(): bool
    {
        return true;
    }

    /**
     * What only this mail knows, after the placeholders every registration mail offers.
     *
     * @return list<MailPlaceholderDTO>
     */
    protected function extraPlaceholders(): array
    {
        return [];
    }

    protected function placeholder(string $name, bool $isLink = false, bool $mayBeEmpty = false): MailPlaceholderDTO
    {
        return new MailPlaceholderDTO(
            $name,
            __(self::EMAILS.'editable.placeholders.'.$name),
            isLink: $isLink,
            mayBeEmpty: $mayBeEmpty,
        );
    }

    /**
     * The mail's name in the translations, `waiting_list` for `event-registrations.waiting_list`.
     */
    private function type(): string
    {
        return substr($this->key(), strlen(self::MODULE_PREFIX));
    }
}
