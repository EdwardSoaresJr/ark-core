<?php

declare(strict_types=1);

namespace App\Ark\Customer;

/**
 * Optional host-provided published website chrome for customer surfaces (portal).
 * Unbound, Core keeps its own header/footer. Hosts must return only published layout —
 * never drafts — and must keep operational body structure under Core control.
 *
 * @phpstan-type Chrome array{
 *   header_html: string,
 *   footer_html: string,
 *   show_nav: bool,
 *   show_footer: bool,
 *   show_theme_toggle: bool,
 *   default_appearance: string
 * }
 */
interface CustomerSurfacePublishedChrome
{
    /**
     * Published chrome for the current shop, or null to use Core defaults.
     *
     * @return Chrome|null
     */
    public function published(): ?array;
}
