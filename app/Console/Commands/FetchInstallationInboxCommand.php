<?php

namespace App\Console\Commands;

use App\Ark\Installation\Mail\InboundMailboxReader;
use App\Ark\Installation\Mail\InstallationImapConfiguration;
use App\Ark\Operations\Communications\RecordInboundConversationEmail;
use App\Ark\Runtime\HostedRuntime;
use Illuminate\Console\Command;
use Throwable;

final class FetchInstallationInboxCommand extends Command
{
    protected $signature = 'mail:fetch-inbox';

    protected $description = 'Record unseen installation mailbox messages in the shared Inbox';

    public function handle(
        InstallationImapConfiguration $configuration,
        InboundMailboxReader $reader,
        RecordInboundConversationEmail $recorder,
    ): int {
        if (HostedRuntime::isHostedProduct() || ! $configuration->configured()) {
            $this->comment('Inbound mailbox is not configured.');

            return self::SUCCESS;
        }

        $recorded = 0;
        try {
            foreach ($reader->unread() as $item) {
                $result = $recorder->recordOutcome($item['email']);
                if ($result->mayMarkSeen()) {
                    $reader->markSeen($item['uid']);
                }
                if ($result->outcome === \App\Ark\Operations\Communications\InboundEmailRecordResult::RECORDED) {
                    $recorded++;
                }
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->error('The inbound mailbox could not be read.');

            return self::FAILURE;
        }

        $this->info('Recorded '.$recorded.' inbound email'.($recorded === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }
}
