<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\ConversationMessage;

/**
 * Outcome of one inbound email record attempt.
 * Seen/processed is decided from this result, not from a null return.
 */
final class InboundEmailRecordResult
{
    public const RECORDED = 'recorded';

    public const PREVIOUSLY_RECORDED = 'previously_recorded';

    public const INTENTIONALLY_IGNORED = 'intentionally_ignored';

    public const UNABLE_TO_RESOLVE = 'unable_to_resolve';

    public const TEMPORARILY_FAILED = 'temporarily_failed';

    public const PERMANENTLY_REJECTED = 'permanently_rejected';

    public function __construct(
        public readonly string $outcome,
        public readonly ?ConversationMessage $message = null,
        public readonly ?string $detail = null,
    ) {}

    public function mayMarkSeen(): bool
    {
        return in_array($this->outcome, [
            self::RECORDED,
            self::PREVIOUSLY_RECORDED,
            self::INTENTIONALLY_IGNORED,
            self::PERMANENTLY_REJECTED,
        ], true);
    }
}
