<?php

namespace App\Services\Diagnostics;

/**
 * Removes private data from Plex response bodies for the diagnostics export (SPEC Q34).
 *
 * Always: drops keys that identify the server, the network or the account, and watch state; inside every
 * string, replaces the given secrets (token, host, identifiers), the server name (whole words), IP addresses,
 * plex.direct host names and the account folder in /Users/<name> or /home/<name> paths with "<removed>",
 * and strips query strings from URLs and paths.
 * With $anonymize: also replaces titles, text, people and other tags (not genres), stream titles, file
 * paths and external IDs with consistent placeholders. Technical fields (codecs, sizes, durations, dates,
 * indexes, rating keys) and unknown keys stay.
 */
final class Scrubber
{
    public const string REMOVED = '<removed>';

    /** Keys removed when they contain one of these (case-insensitive). */
    private const array REMOVED_KEY_PARTS = [
        'token', 'username', 'email', 'address', 'machineidentifier', 'friendlyname', 'userid', 'unwatched', 'unviewed',
    ];

    /** Keys removed when equal to one of these (case-insensitive). */
    private const array REMOVED_KEYS = [
        'host', 'uri', 'accountid', 'account', 'user', 'owner', 'clientidentifier', 'sourcetitle', 'ownerid',
        'librarysectionuuid', 'uuid', 'ondeck',
        'viewcount', 'viewoffset', 'lastviewedat', 'userrating', 'lastratedat', 'skipcount', 'viewedleafcount',
    ];

    private const array TITLE_KEYS = [
        'title', 'titleSort', 'originalTitle', 'parentTitle', 'grandparentTitle', 'librarySectionTitle',
        'editionTitle', 'reasonTitle', 'title1', 'title2', 'parentTitleSort', 'grandparentTitleSort',
    ];

    private const array TEXT_KEYS = ['summary', 'tagline', 'parentSummary', 'grandparentSummary', 'text', 'quote'];

    private const array GUID_KEYS = ['guid', 'parentGuid', 'grandparentGuid'];

    private const array SLUG_KEYS = ['slug', 'parentSlug', 'grandparentSlug'];

    private const array PEOPLE = ['Role', 'Director', 'Writer', 'Producer'];

    /** Tag lists whose values are anonymized; Genre is deliberately not here. */
    private const array TAGS = [
        'Role', 'Director', 'Writer', 'Producer', 'Collection', 'Label', 'Country', 'Similar', 'Mood', 'Style',
        'Autotag', 'Format', 'Subformat', 'Chapter', 'Review', 'Network',
    ];

    /** Strings that look like a URL or an absolute path; their query strings are always dropped. */
    private const string URL_PATTERN = '~^(/|https?://)~i';

    /** The folder after /Users/, /home/ or \Users\ (any case) is an operating system account name. */
    private const string ACCOUNT_FOLDER_PATTERN = '~(^|[/\\\\])(users|home)([/\\\\])[^/\\\\]+~i';

    /** Secrets shorter than this are only removed when they are a whole string value. */
    private const int MIN_SUBSTRING_LENGTH = 3;

    /** Server names too generic to replace inside other strings (the friendlyName key is still removed). */
    private const array GENERIC_SERVER_NAMES = ['plex', 'plex media server', 'server', 'media', 'media server'];

    /**
     * Replaced wherever they occur, longest first.
     *
     * @var list<string>
     */
    private array $secrets = [];

    /**
     * Replaced only when they are a whole string value.
     *
     * @var list<string>
     */
    private array $wholeValueSecrets = [];

    private ?string $serverNamePattern = null;

    /**
     * @param  list<string|null>  $secrets  strings to remove wherever they occur (token, host, identifiers)
     * @param  string|null  $serverName  removed as a whole word, unless it is a generic name such as "Plex"
     */
    public function __construct(private readonly Pseudonyms $pseudonyms, array $secrets, ?string $serverName = null)
    {
        foreach ($secrets as $secret) {
            if ($secret === null || trim($secret) === '') {
                continue;
            }

            if (mb_strlen(trim($secret)) < self::MIN_SUBSTRING_LENGTH) {
                $this->wholeValueSecrets[] = $secret;
            } else {
                $this->secrets[] = $secret;
            }
        }

        usort($this->secrets, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        $name = trim((string) $serverName);
        $normalizedName = mb_strtolower((string) preg_replace('/\s+/u', ' ', $name));

        if ($name === '' || in_array($normalizedName, self::GENERIC_SERVER_NAMES, true)) {
            return;
        }

        if (mb_strlen($name) < self::MIN_SUBSTRING_LENGTH) {
            $this->wholeValueSecrets[] = $name;
        } else {
            $this->serverNamePattern = '/(?<![\p{L}\p{N}])'.preg_quote($name, '/').'(?![\p{L}\p{N}])/iu';
        }
    }

    public function scrub(mixed $value, bool $anonymize): mixed
    {
        return $this->walk($value, $anonymize, null);
    }

    /**
     * Replace secrets, IP addresses and plex.direct names in one string and drop URL query strings.
     */
    public function clean(string $value): string
    {
        if (in_array($value, $this->wholeValueSecrets, true)) {
            return self::REMOVED;
        }

        if (preg_match(self::URL_PATTERN, $value) === 1 && str_contains($value, '?')) {
            $value = strstr($value, '?', true) ?: $value;
        }

        $value = (string) preg_replace('/X-Plex-Token=[^&\s"]*/i', 'X-Plex-Token='.self::REMOVED, $value);

        foreach ($this->secrets as $secret) {
            $value = str_ireplace($secret, self::REMOVED, $value);
        }

        if ($this->serverNamePattern !== null) {
            $value = (string) preg_replace($this->serverNamePattern, self::REMOVED, $value);
        }

        $value = (string) preg_replace(self::ACCOUNT_FOLDER_PATTERN, '$1$2$3'.self::REMOVED, $value);

        $value = (string) preg_replace('/(?:[a-z0-9-]+\.)*[a-z0-9-]+\.plex\.direct/i', self::REMOVED, $value);

        $value = (string) preg_replace_callback(
            '/(?<![\d.])\d{1,3}(?:\.\d{1,3}){3}(?!\.?\d)/',
            fn (array $match): string => self::isIpv4($match[0]) ? self::REMOVED : $match[0],
            $value,
        );

        return (string) preg_replace_callback(
            '/(?<![0-9A-Za-z:])[0-9A-Fa-f]{0,4}(?::[0-9A-Fa-f]{0,4}){2,7}(?![0-9A-Za-z:])/',
            fn (array $match): string => filter_var($match[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? self::REMOVED : $match[0],
            $value,
        );
    }

    private function walk(mixed $value, bool $anonymize, ?string $container): mixed
    {
        if (is_string($value)) {
            return $this->clean($value);
        }

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->walk($item, $anonymize, $container), $value);
        }

        $streamTitle = $anonymize && $container === 'Stream' && is_string($value['title'] ?? null) ? $value['title'] : null;
        $result = [];

        foreach ($value as $key => $item) {
            $key = (string) $key;

            if ($this->isRemoved($key) || ($anonymize && $key === 'thumb' && in_array($container, self::TAGS, true))) {
                continue;
            }

            $result[$key] = $anonymize && is_string($item)
                ? $this->anonymize($key, $item, $container, $streamTitle)
                : $this->walk($item, $anonymize, $key);
        }

        return $result;
    }

    private function anonymize(string $key, string $value, ?string $container, ?string $streamTitle): string
    {
        $isTag = in_array($container, self::TAGS, true);

        return match (true) {
            $container === 'Stream' && $key === 'title' => $this->pseudonyms->name('Stream', $value),
            $container === 'Stream' && in_array($key, ['displayTitle', 'extendedDisplayTitle'], true) => $this->clean(
                $streamTitle === null || $streamTitle === '' ? $value : str_replace($streamTitle, $this->pseudonyms->name('Stream', $streamTitle), $value),
            ),
            $container === 'Collection' && $key === 'tag' => $this->pseudonyms->title($value),
            $isTag && $key === 'tag' => $this->pseudonyms->name(in_array($container, self::PEOPLE, true) ? 'Person' : 'Tag', $value),
            $isTag && $key === 'role' => $this->pseudonyms->name('Character', $value),
            $isTag && $key === 'tagKey' => $this->pseudonyms->id($value),
            $container === 'Guid' && $key === 'id' => $this->pseudonyms->guid($value),
            $container === 'Image' && $key === 'alt' => $this->pseudonyms->title($value),
            in_array($key, self::TITLE_KEYS, true) => $this->pseudonyms->title($value),
            in_array($key, self::TEXT_KEYS, true) => $this->pseudonyms->name('Text', $value),
            $key === 'studio' => $this->pseudonyms->name('Studio', $value),
            in_array($key, self::GUID_KEYS, true) => $this->pseudonyms->guid($value),
            in_array($key, self::SLUG_KEYS, true) => $this->pseudonyms->slug($value),
            $key === 'file' => $this->pseudonyms->path($this->clean($value), isFile: true),
            $key === 'path' && $container === 'Location' => $this->pseudonyms->path($this->clean($value), isFile: false),
            $key === 'key' && str_starts_with($value, '/library/parts/') => $this->partKey($this->clean($value)),
            default => $this->clean($value),
        };
    }

    /**
     * A Part key ("/library/parts/827/1531779263/file.mkv") ends in the file name; only that segment changes.
     */
    private function partKey(string $key): string
    {
        $position = strrpos($key, '/');

        return $position === false
            ? $key
            : substr($key, 0, $position + 1).$this->pseudonyms->pathSegment(substr($key, $position + 1), hasExtension: true);
    }

    /**
     * A dotted quad whose octets are all at most 255, leading zeros allowed ("192.168.001.005").
     */
    private static function isIpv4(string $candidate): bool
    {
        $octets = array_map(fn (string $octet): string => (string) (int) $octet, explode('.', $candidate));

        return filter_var(implode('.', $octets), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    private function isRemoved(string $key): bool
    {
        $key = strtolower($key);

        if (in_array($key, self::REMOVED_KEYS, true)) {
            return true;
        }

        foreach (self::REMOVED_KEY_PARTS as $part) {
            if (str_contains($key, $part)) {
                return true;
            }
        }

        return false;
    }
}
