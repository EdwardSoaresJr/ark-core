<?php

namespace App\Ark\Operations\Telephony;

use App\Ark\Mobile\Push\NotifyMobileLifecyclePushAction;
use App\Ark\Operations\Telephony\Media\CallSessionMediaMetadata;

class AttachCallRecordingAction
{
    public function __construct(
        private readonly CallSessionAnalyzer $analyzer,
    ) {}

    public function findSession(?string $callSid, ?string $parentCallSid = null, ?string $dialCallSid = null): ?CallSession
    {
        foreach ([$callSid, $parentCallSid, $dialCallSid] as $sid) {
            $sid = trim((string) $sid);

            if ($sid === '') {
                continue;
            }

            $session = CallSession::query()
                ->where('provider_call_sid', $sid)
                ->first();

            if ($session !== null) {
                return $session;
            }
        }

        return null;
    }

    public function attach(
        CallSession $session,
        string $recordingUrl,
        int $duration,
        ?string $recordingSid,
        bool $voicemail = false,
    ): CallSession {
        $metadata = CallSessionMediaMetadata::forTwilioWebhook(
            $recordingUrl,
            $duration,
            $recordingSid !== '' && $recordingSid !== null ? $recordingSid : null,
        );

        if ($voicemail) {
            $session->forceFill([
                'voicemail_url' => $recordingUrl,
                'voicemail_sid' => $recordingSid !== '' && $recordingSid !== null ? $recordingSid : null,
                'voicemail_duration_seconds' => $duration > 0 ? $duration : null,
                'voicemail_capture_status' => CallSessionMediaCaptureStatus::Available,
                'voicemail_capture_error' => null,
                'voicemail_media_metadata' => $metadata,
            ])->saveQuietly();

            $fresh = $session->fresh();
            $this->analyzer->queueIfEligible($fresh);
            app(NotifyMobileLifecyclePushAction::class)->forVoicemail($fresh);
            $this->notifyInbox($fresh);

            return $fresh;
        }

        $session->forceFill([
            'recording_url' => $recordingUrl,
            'recording_sid' => $recordingSid !== '' && $recordingSid !== null ? $recordingSid : null,
            'recording_duration_seconds' => $duration > 0 ? $duration : null,
            'recording_capture_status' => CallSessionMediaCaptureStatus::Available,
            'recording_capture_error' => null,
            'recording_media_metadata' => $metadata,
        ]);

        $this->promoteFromNormalCallRecording($session, $duration);

        $session->saveQuietly();

        $fresh = $session->fresh();
        $this->analyzer->queueIfEligible($fresh);
        $this->notifyInbox($fresh);

        return $fresh;
    }

    public function markPending(CallSession $session, bool $voicemail = false): CallSession
    {
        if ($voicemail) {
            if ($session->voicemail_capture_status === CallSessionMediaCaptureStatus::Available) {
                return $session;
            }

            $session->forceFill([
                'voicemail_capture_status' => CallSessionMediaCaptureStatus::Pending,
                'voicemail_capture_error' => null,
            ])->saveQuietly();

            return $this->notifyInbox($session->fresh());
        }

        if ($session->recording_capture_status === CallSessionMediaCaptureStatus::Available) {
            return $session;
        }

        $session->forceFill([
            'recording_capture_status' => CallSessionMediaCaptureStatus::Pending,
            'recording_capture_error' => null,
        ])->saveQuietly();

        return $this->notifyInbox($session->fresh());
    }

    public function markFailed(CallSession $session, string $error, bool $voicemail = false): CallSession
    {
        if ($voicemail) {
            $session->forceFill([
                'voicemail_capture_status' => CallSessionMediaCaptureStatus::Failed,
                'voicemail_capture_error' => $error,
            ])->saveQuietly();

            return $this->notifyInbox($session->fresh());
        }

        $session->forceFill([
            'recording_capture_status' => CallSessionMediaCaptureStatus::Failed,
            'recording_capture_error' => $error,
        ])->saveQuietly();

        return $this->notifyInbox($session->fresh());
    }

    public function markMissing(CallSession $session, string $reason, bool $voicemail = false): CallSession
    {
        if ($voicemail) {
            if ($session->voicemail_capture_status === CallSessionMediaCaptureStatus::Available) {
                return $session;
            }

            $session->forceFill([
                'voicemail_capture_status' => CallSessionMediaCaptureStatus::Missing,
                'voicemail_capture_error' => $reason,
            ])->saveQuietly();

            return $this->notifyInbox($session->fresh());
        }

        if ($session->recording_capture_status === CallSessionMediaCaptureStatus::Available) {
            return $session;
        }

        $session->forceFill([
            'recording_capture_status' => CallSessionMediaCaptureStatus::Missing,
            'recording_capture_error' => $reason,
        ])->saveQuietly();

        return $this->notifyInbox($session->fresh());
    }

    private function notifyInbox(CallSession $session): CallSession
    {
        app(IncomingCallContextBroadcaster::class)->broadcastUpdate($session, null);

        return $session;
    }

    public function promoteFromNormalCallRecording(CallSession $session, int $duration): void
    {
        $this->stampAnsweredFromDialRecording($session, $duration);
    }

    private function stampAnsweredFromDialRecording(CallSession $session, int $duration): void
    {
        if ($duration <= 0) {
            return;
        }

        if ($session->answered_at === null) {
            $session->answered_at = $session->started_at ?? now();
        }

        if (in_array($session->status, [CallSessionStatus::Missed, CallSessionStatus::Ringing], true)) {
            $session->status = CallSessionStatus::Completed;
        }
    }
}
