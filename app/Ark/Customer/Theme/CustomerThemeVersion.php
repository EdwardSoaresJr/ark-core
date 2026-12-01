<?php

declare(strict_types=1);

namespace App\Ark\Customer\Theme;

/**
 * Optional host seam: published theme revision identity for portal/website parity checks.
 * Draft builder changes must not change this value until publish.
 */
interface CustomerThemeVersion
{
    /** Content hash or monotonic revision of the published customer theme, or null when unset. */
    public function publishedThemeVersion(): ?string;
}
