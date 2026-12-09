<?php

namespace App\Ark\Operations\Intake;

use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\PhoneNumber;

final class IntakeEntryQuery
{
    /**
     * @param  array{
     *     concern?: string|null,
     *     callback_name?: string|null,
     *     callback_phone?: string|null,
     *     callback_email?: string|null,
     *     first_name?: string|null,
     *     last_name?: string|null,
     * }  $data
     * @return array<string, int|string>
     */
    public static function fromWebsiteLead(array $data): array
    {
        $params = [];

        $phone = PhoneNumber::normalize($data['callback_phone'] ?? null);
        if ($phone !== null) {
            $params['phone'] = $phone;
        }

        $concern = trim((string) ($data['concern'] ?? ''));
        if ($concern !== '') {
            $params['concern'] = $concern;
        }

        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName = trim((string) ($data['last_name'] ?? ''));
        $name = trim((string) ($data['callback_name'] ?? ''));

        if ($firstName === '' && $lastName === '' && $name !== '') {
            $parts = \App\Ark\Operations\Leads\LeadContactNameParser::split($name);
            $firstName = $parts['first_name'];
            $lastName = $parts['last_name'];
        }

        if ($name === '') {
            $name = \App\Ark\Operations\Leads\LeadContactNameParser::contactNameFromParts($firstName, $lastName);
        }

        if ($name !== '' && ! isset($params['customer_id'])) {
            $params['q'] = $name;
        }

        // Explicit name parts survive the same way phone does: query-string fallback for Alpine.
        if ($firstName !== '') {
            $params['first_name'] = $firstName;
        }

        if ($lastName !== '') {
            $params['last_name'] = $lastName;
        }

        $email = trim((string) ($data['callback_email'] ?? ''));
        if ($email !== '') {
            $params['email'] = $email;
        }

        return $params;
    }

    /**
     * @return array<string, int|string>
     */
    public static function fromLead(Lead $lead): array
    {
        $parts = \App\Ark\Operations\Leads\LeadContactNameParser::split($lead->contact_name);
        $metadata = is_array($lead->metadata) ? $lead->metadata : [];
        $metaFirst = trim((string) ($metadata['first_name'] ?? $metadata['contact_first_name'] ?? ''));
        $metaLast = trim((string) ($metadata['last_name'] ?? $metadata['contact_last_name'] ?? ''));

        $params = self::fromWebsiteLead([
            'concern' => $lead->concern,
            'callback_name' => $lead->contact_name,
            'callback_phone' => $lead->contact_phone,
            'callback_email' => $lead->contact_email,
            'first_name' => $parts['first_name'] !== '' ? $parts['first_name'] : $metaFirst,
            'last_name' => $parts['last_name'] !== '' ? $parts['last_name'] : $metaLast,
        ]);

        $params['lead_id'] = $lead->id;

        return $params;
    }

    /**
     * @return array<string, string>
     */
    public static function fromInboundPhoneMessage(string $phone, string $body): array
    {
        return self::fromUnmatchedContact(
            phone: $phone,
            email: null,
            name: null,
            body: $body,
        );
    }

    /**
     * Prefill Check In for an unmatched conversation contact without selecting a customer.
     *
     * @return array<string, string>
     */
    public static function fromUnmatchedContact(
        ?string $phone,
        ?string $email,
        ?string $name,
        string $body = '',
    ): array {
        $params = [];

        $normalizedPhone = PhoneNumber::normalize($phone);
        if ($normalizedPhone !== null) {
            $params['phone'] = $normalizedPhone;
        }

        $email = trim((string) $email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $params['email'] = $email;
        }

        $name = trim((string) $name);
        if ($name !== '') {
            $parts = \App\Ark\Operations\Leads\LeadContactNameParser::split($name);
            if ($parts['first_name'] !== '') {
                $params['first_name'] = $parts['first_name'];
            }
            if ($parts['last_name'] !== '') {
                $params['last_name'] = $parts['last_name'];
            }
            // Keep search q so Find Customer can offer matches without auto-selecting.
            $params['q'] = $name;
        }

        $concern = trim($body);
        if ($concern !== '') {
            $params['concern'] = mb_substr($concern, 0, 5000);
        }

        return $params;
    }

    public static function fromAppointment(\App\Ark\Operations\Appointments\Appointment $appointment): array
    {
        if ($appointment->lead_id !== null && $appointment->lead !== null) {
            $params = self::fromLead($appointment->lead);
        } elseif ($appointment->customer_id !== null) {
            $params = ['customer_id' => (int) $appointment->customer_id];
            if ($appointment->vehicle_id !== null) {
                $params['vehicle_id'] = (int) $appointment->vehicle_id;
            }
        } else {
            $params = self::fromInboundPhoneMessage(
                (string) ($appointment->contact_phone ?? ''),
                (string) ($appointment->concern ?? ''),
            );
            $name = trim((string) ($appointment->contact_name ?? ''));
            if ($name !== '') {
                $params['q'] = $name;
            }
        }

        if ($appointment->vehicle_id !== null && ! isset($params['vehicle_id'])) {
            $params['vehicle_id'] = (int) $appointment->vehicle_id;
        }

        $concern = trim((string) ($appointment->concern ?? ''));
        if ($concern !== '' && ! isset($params['concern'])) {
            $params['concern'] = mb_substr($concern, 0, 5000);
        }

        $params['appointment_id'] = $appointment->id;

        return $params;
    }

    /**
     * @return list<array{customer_states: string, recommendation_intent: string, billing_posture: string}>
     */
    public static function initialConcernRowsFromRequest(string $concern): array
    {
        $concern = trim($concern);

        if ($concern === '') {
            return [];
        }

        return [[
            'customer_states' => $concern,
            'recommendation_intent' => '',
            'billing_posture' => '',
        ]];
    }
}
