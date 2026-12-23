<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Http\Controllers;

use App\Domain\Text\ParticipantInformation;
use App\Http\Controllers\Controller;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\EventRegistrations\Application\DTOs\RegisterToEventDTO;
use Modules\EventRegistrations\Application\Services\EventRegistrationServiceInterface;
use Modules\EventRegistrations\Application\Services\RegistrationQueryServiceInterface;
use Modules\EventRegistrations\Domain\Enums\AnswerProblem;
use Modules\EventRegistrations\Domain\Exceptions\AccountUnavailableException;
use Modules\EventRegistrations\Domain\Exceptions\AlreadyRegisteredException;
use Modules\EventRegistrations\Domain\Exceptions\CannotCancelRegistrationException;
use Modules\EventRegistrations\Domain\Exceptions\EventFullException;
use Modules\EventRegistrations\Domain\Exceptions\EventNotFoundException;
use Modules\EventRegistrations\Domain\Exceptions\InvalidAnswersException;
use Modules\EventRegistrations\Domain\Exceptions\MembersOnlyException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationClosedException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationNotFoundException;
use Modules\EventRegistrations\Domain\Exceptions\RegistrationRejectedException;
use Modules\EventRegistrations\Http\Requests\RegisterToEventRequest;
use Modules\EventRegistrations\Http\Requests\UpdateParticipantInformationRequest;
use Modules\EventRegistrations\Infrastructure\Services\ParticipantInformationAccess;

final class EventRegistrationController extends Controller
{
    /** An answer for the person asking (the information for participants): never kept by any cache */
    private const string PERSONAL = 'no-store, private';

    public function __construct(
        private readonly EventRegistrationServiceInterface $registrationService,
        private readonly RegistrationQueryServiceInterface $queryService,
        private readonly ParticipantInformationAccess $participantInformation,
    ) {}

    /**
     * Get registration status for an event (public).
     *
     * meets_members_only is computed for the current visitor with the same check the
     * registration applies, so the page never offers a registration the server refuses. The
     * event's information for participants goes only to whoever may see it (an empty list for
     * everybody else, never the text), and its editor only to whoever proposed the event.
     */
    public function status(Request $request, string $eventId): JsonResponse
    {
        try {
            $status = $this->queryService->getEventStatus($eventId);
        } catch (EventNotFoundException) {
            return $this->eventNotFound();
        }

        $user = $request->user();
        $viewer = $user instanceof UserModel ? $user : null;

        return response()->json([
            'data' => [
                ...$status->toArray(),
                'meets_members_only' => $this->registrationService->meetsMembersOnly(
                    $eventId,
                    $user === null ? null : (string) $user->id,
                ),
                ...$this->participantInformationFor($eventId, $status->confirmationMessage, $viewer),
            ],
        ])->header('Cache-Control', self::PERSONAL);
    }

    /**
     * Whoever proposed the event changes its «Información para los inscritos» from the event
     * page, at any time and without review; the change is logged without its text.
     */
    public function updateParticipantInformation(UpdateParticipantInformationRequest $request, string $eventId): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof UserModel) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.unauthenticated'),
            ], 401);
        }

        try {
            $this->queryService->getEventStatus($eventId);
        } catch (EventNotFoundException) {
            return $this->eventNotFound();
        }

        $refusal = $this->participantInformation->editRefusal($eventId, $user);

        if ($refusal !== null) {
            return response()->json([
                'message' => $refusal === ParticipantInformationAccess::WITHOUT_REGISTRATIONS
                    ? __('event-registrations::messages.errors.participant_information_without_registrations')
                    : __('event-registrations::messages.errors.cannot_edit_participant_information'),
            ], 403);
        }

        $this->registrationService->updateParticipantInformation($eventId, $request->participantInformation(), (string) $user->id);

        $status = $this->queryService->getEventStatus($eventId);

        return response()->json([
            'data' => $this->participantInformationFor($eventId, $status->confirmationMessage, $user),
            'message' => __('event-registrations::messages.success.participant_information_saved'),
        ])->header('Cache-Control', self::PERSONAL);
    }

    /**
     * Get current user's registration for an event.
     */
    public function show(Request $request, string $eventId): JsonResponse
    {
        $user = $request->user();

        // The route requires auth: this only narrows the type, as in the other actions
        if ($user === null) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.unauthenticated'),
            ], 401);
        }

        try {
            $registration = $this->registrationService->getUserRegistration($eventId, (string) $user->id);
        } catch (EventNotFoundException) {
            return $this->eventNotFound();
        }

        return response()->json([
            'data' => $registration?->toArray(),
        ]);
    }

    /**
     * Register to an event.
     */
    public function store(RegisterToEventRequest $request, string $eventId): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.unauthenticated'),
            ], 401);
        }

        try {
            $registration = $this->registrationService->register(new RegisterToEventDTO(
                eventId: $eventId,
                userId: (string) $user->id,
                formData: $request->formAnswers(),
                notes: $request->validated('notes'),
            ));

            return response()->json([
                'data' => $registration->toArray(),
                'message' => __('event-registrations::messages.success.registered'),
            ], 201);
        } catch (RegistrationClosedException $e) {
            return response()->json([
                'message' => $e->isEventStarted()
                    ? __('event-registrations::messages.errors.event_started')
                    : __('event-registrations::messages.errors.registration_closed'),
                'error' => $e->getMessage(),
            ], 422);
        } catch (EventFullException $e) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.event_full'),
                'error' => $e->getMessage(),
            ], 422);
        } catch (AlreadyRegisteredException $e) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.already_registered'),
                'error' => $e->getMessage(),
            ], 422);
        } catch (RegistrationRejectedException $e) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.registration_rejected'),
                'error' => $e->getMessage(),
            ], 422);
        } catch (InvalidAnswersException $e) {
            return $this->invalidAnswers($e);
        } catch (AccountUnavailableException) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.account_unavailable'),
            ], 403);
        } catch (MembersOnlyException $e) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.members_only'),
                'error' => $e->getMessage(),
            ], 403);
        } catch (EventNotFoundException) {
            return $this->eventNotFound();
        }
    }

    /**
     * The shape of a validation error, so the form shows each message next to its question.
     */
    private function invalidAnswers(InvalidAnswersException $exception): JsonResponse
    {
        $errors = [];

        foreach ($exception->problems as $field => $problem) {
            $errors["form_data.{$field}"] = [match ($problem) {
                AnswerProblem::Missing => __('event-registrations::messages.validation.answer_required'),
                AnswerProblem::NotOffered => __('event-registrations::messages.validation.answer_not_offered'),
            }];
        }

        return response()->json([
            'message' => __('event-registrations::messages.errors.invalid_answers'),
            'errors' => $errors,
        ], 422);
    }

    /**
     * Cancel registration to an event.
     */
    public function destroy(Request $request, string $eventId): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.unauthenticated'),
            ], 401);
        }

        try {
            $this->registrationService->cancel($eventId, (string) $user->id);

            return response()->json([
                'message' => __('event-registrations::messages.success.cancelled'),
            ]);
        } catch (RegistrationNotFoundException $e) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.not_found'),
                'error' => $e->getMessage(),
            ], 404);
        } catch (CannotCancelRegistrationException $e) {
            return response()->json([
                'message' => $e->isEventStarted()
                    ? __('event-registrations::messages.errors.cannot_cancel_started')
                    : __('event-registrations::messages.errors.cannot_cancel'),
                'error' => $e->getMessage(),
            ], 422);
        } catch (EventNotFoundException) {
            return $this->eventNotFound();
        }
    }

    /**
     * Get all registrations for the current user, each with its event when published.
     */
    public function myRegistrations(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json([
                'message' => __('event-registrations::messages.errors.unauthenticated'),
            ], 401);
        }

        $registrations = $this->queryService->getUserRegistrationsWithEvents((string) $user->id);

        return response()->json([
            'data' => array_map(fn ($r) => $r->toArray(), $registrations),
        ]);
    }

    private function eventNotFound(): JsonResponse
    {
        return response()->json([
            'message' => __('event-registrations::messages.errors.event_not_found'),
        ], 404);
    }

    /**
     * @return array{participant_information: list<list<array{text: string, href: string|null}>>, participant_information_editor: array{text: string, max_length: int}|null}
     */
    private function participantInformationFor(string $eventId, ?string $text, ?UserModel $viewer): array
    {
        return [
            'participant_information' => $this->participantInformation->sees($eventId, $viewer)
                ? ParticipantInformation::lines($text)
                : [],
            'participant_information_editor' => $this->participantInformation->mayEdit($eventId, $viewer)
                ? ['text' => (string) $text, 'max_length' => ParticipantInformation::MAX_LENGTH]
                : null,
        ];
    }
}
