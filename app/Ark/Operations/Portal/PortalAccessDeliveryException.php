<?php

namespace App\Ark\Operations\Portal;

use RuntimeException;

/**
 * Sign-in code could not be delivered (mail/SMS not configured or outbound refused).
 */
final class PortalAccessDeliveryException extends RuntimeException
{
}
