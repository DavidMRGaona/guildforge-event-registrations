<?php

declare(strict_types=1);

namespace Modules\EventRegistrations\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\DTOs\PolicyListItemDTO;
use App\Application\Legal\DTOs\PolicyUseDTO;
use App\Domain\Legal\Enums\PolicyListSlot;
use App\Domain\PersonalData\PersonalDataLegalBasis;

/**
 * What the privacy policy says about the registrations for events (event-registrations#190). In Spanish and written here, as the policy is
 * only put together in Spanish. It has no dependencies: the core also asks for it while the module is off.
 *
 * Nobody signs up for an event without an account, so guests are not named here. Whoever changes what is
 * asked, who hears of a registration or what an erasure leaves goes over these texts too.
 */
final class EventRegistrationsPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function uses(): array
    {
        return [
            new PolicyUseDTO(
                key: 'event-registrations.notification_addresses',
                title: 'Correo de avisos de quien organiza',
                data: 'El correo que la asociación indica en un evento para recibir los avisos de sus inscripciones, que puede ser el de quien lo organiza.',
                legalBasis: 'Interés legítimo en que quien organiza reciba los avisos de su evento (art. 6.1.f RGPD).',
                legalBases: [PersonalDataLegalBasis::LegitimateInterests],
                mandatory: 'No. Si pide que se quite, deja de recibir esos avisos.',
                retention: 'Mientras el evento lo tenga indicado o hasta que pida que se quite.',
                order: 10,
            ),
        ];
    }

    public function recipients(): array
    {
        return [
            new PolicyLineDTO('Quien recibe por correo los avisos de las inscripciones de un evento, que ve su nombre público, si lo tiene, su correo y el estado de su inscripción. Quienes gestionan las inscripciones de la asociación ven el nombre de su cuenta.'),
        ];
    }

    public function listItems(): array
    {
        return [
            new PolicyListItemDTO(PolicyListSlot::Places, 'eventos'),
            new PolicyListItemDTO(PolicyListSlot::Participation, 'inscripciones'),
            new PolicyListItemDTO(PolicyListSlot::Notes, 'sus inscripciones'),
            new PolicyListItemDTO(PolicyListSlot::OwnRecords, 'inscripciones'),
            new PolicyListItemDTO(PolicyListSlot::MandatoryNotices, 'inscripciones'),
        ];
    }
}
