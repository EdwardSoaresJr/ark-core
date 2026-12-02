<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Routing;

use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;

/** Where a message would go, and why. Read-only value; resolving never sends or changes anything. */
final class ResolvedRecipient
{
    public const SOURCE_CUSTOMER_DEFAULT = 'customer_default';

    public const SOURCE_VEHICLE_ASSIGNMENT = 'vehicle_assignment';

    public const SOURCE_CUSTOMER_ASSIGNMENT = 'customer_assignment';

    public function __construct(
        public readonly ?string $email,
        public readonly ?string $phone,
        public readonly string $emailSource,
        public readonly string $phoneSource,
        public readonly ?DirectoryPerson $emailPerson,
        public readonly ?DirectoryPerson $phonePerson,
        public readonly ?CustomerContactRole $emailRole,
        public readonly ?CustomerContactRole $phoneRole,
    ) {}

    public function emailIsAssigned(): bool
    {
        return $this->emailSource !== self::SOURCE_CUSTOMER_DEFAULT && filled($this->email);
    }

    public function phoneIsAssigned(): bool
    {
        return $this->phoneSource !== self::SOURCE_CUSTOMER_DEFAULT && filled($this->phone);
    }

    /** One line for the "suggested recipient" preview, for example "Jane Doe (Billing / AP) jane@example.test". */
    public function emailPreview(): ?string
    {
        if (blank($this->email)) {
            return null;
        }

        if (! $this->emailIsAssigned()) {
            return $this->email;
        }

        return sprintf('%s (%s) %s', $this->emailPerson?->name() ?? 'Contact', $this->emailRole?->label() ?? 'Contact', $this->email);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'email' => $this->email,
            'phone' => $this->phone,
            'email_source' => $this->emailSource,
            'phone_source' => $this->phoneSource,
            'email_person' => $this->emailPerson?->name(),
            'email_role' => $this->emailRole?->value,
            'email_preview' => $this->emailPreview(),
        ];
    }
}
