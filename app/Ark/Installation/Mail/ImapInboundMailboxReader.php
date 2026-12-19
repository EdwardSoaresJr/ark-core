<?php

namespace App\Ark\Installation\Mail;

use DateTimeImmutable;
use IMAP\Connection;
use RuntimeException;

/**
 * Reads unseen IMAP messages for a standalone installation.
 * Credentials stay in shop settings and are never logged.
 */
final class ImapInboundMailboxReader implements InboundMailboxReader
{
    /** @var resource|Connection|null */
    private $connection = null;

    public function __construct(
        private readonly InstallationImapConfiguration $configuration,
    ) {}

    public function unread(): array
    {
        $mailbox = $this->open();
        $uids = imap_search($mailbox, 'UNSEEN', SE_UID) ?: [];
        $messages = [];

        foreach ($uids as $uid) {
            $uid = (string) $uid;
            $header = imap_rfc822_parse_headers((string) imap_fetchheader($mailbox, $uid, FT_UID));
            $from = $this->firstAddress($header->from ?? []);
            if ($from === null) {
                continue;
            }

            $structure = imap_fetchstructure($mailbox, $uid, FT_UID);
            [$body, $attachments] = $this->parts($mailbox, $uid, $structure);
            $date = isset($header->date) ? strtotime((string) $header->date) : false;

            $messages[] = [
                'uid' => $uid,
                'email' => new InboundConversationEmail(
                    from: $from['email'],
                    fromName: $from['name'],
                    to: $this->addresses($header->to ?? []),
                    cc: $this->addresses($header->cc ?? []),
                    subject: $this->decode((string) ($header->subject ?? '')),
                    body: $body,
                    messageId: isset($header->message_id) ? trim((string) $header->message_id) : null,
                    inReplyTo: isset($header->in_reply_to) ? trim((string) $header->in_reply_to) : null,
                    references: isset($header->references) ? trim((string) $header->references) : null,
                    providerMessageId: 'imap:'.$uid,
                    occurredAt: $date !== false ? (new DateTimeImmutable)->setTimestamp($date) : null,
                    attachments: $attachments,
                ),
            ];
        }

        return $messages;
    }

    public function markSeen(string $uid): void
    {
        $mailbox = $this->open();
        imap_setflag_full($mailbox, $uid, '\\Seen', ST_UID);
    }

    /**
     * @return resource|Connection
     */
    private function open()
    {
        if ($this->connection !== null) {
            return $this->connection;
        }

        if (! function_exists('imap_open')) {
            throw new RuntimeException('IMAP is not available on this installation.');
        }

        $config = $this->configuration->resolved();
        if ($config === null) {
            throw new RuntimeException('Inbound mailbox is not configured.');
        }

        imap_timeout(IMAP_OPENTIMEOUT, 10);
        imap_timeout(IMAP_READTIMEOUT, 20);

        $flags = match ($config['encryption']) {
            'ssl' => '/imap/ssl',
            'tls' => '/imap/tls',
            default => '/imap/notls',
        };
        $mailbox = sprintf('{%s:%d%s}%s', $config['host'], $config['port'], $flags, $config['mailbox']);
        $connection = @imap_open($mailbox, $config['username'], $config['password'], 0, 1);
        if ($connection === false) {
            throw new RuntimeException('The inbound mailbox could not be opened.');
        }

        $this->connection = $connection;

        return $connection;
    }

    /**
     * @param  resource|Connection  $mailbox
     * @return array{0: string, 1: list<array{filename: string, mime: string, bytes: string}>}
     */
    private function parts($mailbox, string $uid, object|false $structure): array
    {
        if ($structure === false) {
            return [trim((string) imap_body($mailbox, $uid, FT_UID | FT_PEEK)), []];
        }

        $text = '';
        $html = '';
        $attachments = [];
        $this->walk($mailbox, $uid, $structure, '', $text, $html, $attachments);

        if ($text === '' && $html !== '') {
            $stripped = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
            $text = trim(html_entity_decode(strip_tags(preg_replace('#<br\s*/?>|</p>#i', "\n", $stripped) ?? ''), ENT_QUOTES | ENT_HTML5));
        }

        return [mb_substr(preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $text)) ?? '', 0, 20000), $attachments];
    }

    /**
     * @param  resource|Connection  $mailbox
     * @param  list<array{filename: string, mime: string, bytes: string}>  $attachments
     */
    private function walk($mailbox, string $uid, object $structure, string $partNumber, string &$text, string &$html, array &$attachments): void
    {
        if (! empty($structure->parts) && is_array($structure->parts)) {
            foreach ($structure->parts as $index => $part) {
                $next = $partNumber === '' ? (string) ($index + 1) : $partNumber.'.'.($index + 1);
                $this->walk($mailbox, $uid, $part, $next, $text, $html, $attachments);
            }

            return;
        }

        $section = $partNumber === '' ? '1' : $partNumber;
        $raw = (string) imap_fetchbody($mailbox, $uid, $section, FT_UID | FT_PEEK);
        $decoded = $this->decodePart($raw, (int) ($structure->encoding ?? 0));
        $type = $this->mime($structure);
        $filename = $this->filename($structure);
        $disposition = strtolower((string) ($structure->disposition ?? ''));

        if ($filename !== '' || $disposition === 'attachment') {
            $attachments[] = [
                'filename' => $filename !== '' ? $filename : 'attachment',
                'mime' => $type,
                'bytes' => $decoded,
            ];

            return;
        }

        if ($type === 'text/plain' && $text === '') {
            $text = $decoded;
        } elseif ($type === 'text/html' && $html === '') {
            $html = $decoded;
        }
    }

    private function decodePart(string $raw, int $encoding): string
    {
        return match ($encoding) {
            ENCBASE64 => (string) base64_decode($raw, true),
            ENCQUOTEDPRINTABLE => quoted_printable_decode($raw),
            default => $raw,
        };
    }

    private function mime(object $structure): string
    {
        $primary = ['text', 'multipart', 'message', 'application', 'audio', 'image', 'video', 'other'][(int) ($structure->type ?? 7)] ?? 'application';
        $subtype = strtolower((string) ($structure->subtype ?? 'octet-stream'));

        return $primary.'/'.$subtype;
    }

    private function filename(object $structure): string
    {
        foreach (['dparameters', 'parameters'] as $group) {
            foreach ((array) ($structure->{$group} ?? []) as $parameter) {
                $attribute = strtolower((string) ($parameter->attribute ?? ''));
                if (in_array($attribute, ['filename', 'name'], true)) {
                    return $this->decode((string) ($parameter->value ?? ''));
                }
            }
        }

        return '';
    }

    /**
     * @param  list<object>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        $normalized = [];
        foreach ($addresses as $address) {
            $parsed = $this->address($address);
            if ($parsed !== null) {
                $normalized[] = $parsed['email'];
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @param  list<object>  $addresses
     * @return array{email: string, name: ?string}|null
     */
    private function firstAddress(array $addresses): ?array
    {
        foreach ($addresses as $address) {
            $parsed = $this->address($address);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    /**
     * @return array{email: string, name: ?string}|null
     */
    private function address(object $address): ?array
    {
        $mailbox = strtolower(trim((string) ($address->mailbox ?? '')));
        $host = strtolower(trim((string) ($address->host ?? '')));
        $email = $mailbox !== '' && $host !== '' ? $mailbox.'@'.$host : '';
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $name = isset($address->personal) ? $this->decode((string) $address->personal) : null;

        return ['email' => $email, 'name' => $name !== '' ? $name : null];
    }

    private function decode(string $value): string
    {
        $decoded = imap_utf8($value);

        return trim($decoded !== false ? $decoded : $value);
    }
}
