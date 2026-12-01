<?php

declare(strict_types=1);

namespace Tests\Unit\Customer;

use App\Ark\Customer\Theme\CustomerThemes;
use App\Ark\Customer\Theme\CustomerThemeVersion;
use Tests\TestCase;

final class CustomerThemeVersionTest extends TestCase
{
    public function test_published_version_is_null_when_unbound(): void
    {
        $this->assertNull(CustomerThemes::publishedVersion());
    }

    public function test_published_version_reads_host_binding(): void
    {
        $this->app->instance(CustomerThemeVersion::class, new class implements CustomerThemeVersion
        {
            public function publishedThemeVersion(): ?string
            {
                return 'theme-rev-9';
            }
        });

        $this->assertSame('theme-rev-9', CustomerThemes::publishedVersion());
    }
}
