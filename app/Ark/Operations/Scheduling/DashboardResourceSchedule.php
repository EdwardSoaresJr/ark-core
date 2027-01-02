<?php

namespace App\Ark\Operations\Scheduling;

use App\Ark\Operations\Settings\ShopSettings;

/**
 * Per-shop dashboard resource groups. Unsaved shops keep the current bay and truck behavior.
 */
final class DashboardResourceSchedule
{
    public const KINDS = ['bays', 'trucks', 'technicians', 'custom', 'appointments'];

    /**
     * @return array{default_view: string, groups: list<array<string, mixed>>}
     */
    public static function current(): array
    {
        $settings = ShopSettings::current();
        $saved = $settings->dashboard_schedule;
        if (is_string($saved)) {
            $saved = json_decode($saved, true);
        }

        return self::normalize(is_array($saved) ? $saved : self::defaults($settings->serviceOperationMode()));
    }

    /**
     * @return array{default_view: string, groups: list<array<string, mixed>>}
     */
    public static function defaults(ServiceOperationMode $mode): array
    {
        $groups = [];
        if ($mode->usesBays()) {
            $groups[] = self::group('bays', 'Bays', 'bays', true, 10);
        }
        if ($mode->usesTrucks()) {
            $groups[] = self::group('trucks', 'Service trucks', 'trucks', $mode !== ServiceOperationMode::SoloMobile, 20);
        }
        $groups[] = self::group('technicians', 'Technicians', 'technicians', false, 30);
        $groups[] = self::group('custom', 'Shop resources', 'custom', false, 40, []);
        if ($mode !== ServiceOperationMode::Shop) {
            $groups[] = self::group('appointments', 'Appointments', 'appointments', true, 50);
        }

        $visible = array_values(array_filter($groups, fn (array $group): bool => $group['visible']));

        return [
            'default_view' => $visible[0]['key'] ?? 'bays',
            'groups' => $groups,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{default_view: string, groups: list<array<string, mixed>>}
     */
    public static function normalize(array $input): array
    {
        $groups = [];
        foreach (($input['groups'] ?? []) as $group) {
            if (! is_array($group)) {
                continue;
            }
            $kind = (string) ($group['kind'] ?? $group['key'] ?? '');
            if (! in_array($kind, self::KINDS, true)) {
                continue;
            }
            $key = (string) ($group['key'] ?? $kind);
            $resources = [];
            foreach (($group['resources'] ?? []) as $resource) {
                $name = is_array($resource) ? trim((string) ($resource['name'] ?? '')) : trim((string) $resource);
                if ($name !== '') {
                    $resources[] = ['name' => mb_substr($name, 0, 120)];
                }
            }
            $groups[] = self::group(
                $key !== '' ? $key : $kind,
                trim((string) ($group['label'] ?? '')) !== '' ? trim((string) $group['label']) : self::defaultLabel($kind),
                $kind,
                (bool) ($group['visible'] ?? false),
                (int) ($group['order'] ?? 0),
                $kind === 'custom' ? $resources : [],
            );
        }

        if ($groups === []) {
            return self::defaults(ShopSettings::current()->serviceOperationMode());
        }

        usort($groups, fn (array $left, array $right): int => $left['order'] <=> $right['order']);
        $visibleKeys = array_values(array_map(
            fn (array $group): string => $group['key'],
            array_filter($groups, fn (array $group): bool => $group['visible']),
        ));
        $default = (string) ($input['default_view'] ?? '');
        if (! in_array($default, $visibleKeys, true)) {
            $default = $visibleKeys[0] ?? ($groups[0]['key'] ?? 'bays');
        }

        return [
            'default_view' => $default,
            'groups' => array_values($groups),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function save(array $input): void
    {
        $settings = ShopSettings::current();
        $settings->forceFill([
            'dashboard_schedule' => self::normalize($input),
        ])->save();
        ShopSettings::forgetCurrent();
    }

    /**
     * @param  list<array{name: string}>  $resources
     * @return array<string, mixed>
     */
    private static function group(string $key, string $label, string $kind, bool $visible, int $order, array $resources = []): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'kind' => $kind,
            'visible' => $visible,
            'order' => $order,
            'resources' => $resources,
        ];
    }

    private static function defaultLabel(string $kind): string
    {
        return match ($kind) {
            'bays' => 'Bays',
            'trucks' => 'Service trucks',
            'technicians' => 'Technicians',
            'custom' => 'Shop resources',
            default => 'Appointments',
        };
    }

    public static function titleFor(array $visibleGroups): string
    {
        if (count($visibleGroups) !== 1) {
            return 'Resource Schedule';
        }

        return match ($visibleGroups[0]['kind']) {
            'bays' => 'Bay Schedule',
            'trucks' => 'Service Truck Schedule',
            'technicians' => 'Technician Schedule',
            'custom' => $visibleGroups[0]['label'].' Schedule',
            default => 'Appointment Schedule',
        };
    }
}
