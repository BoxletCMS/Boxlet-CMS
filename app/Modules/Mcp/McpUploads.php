<?php

namespace App\Modules\Mcp;

use App\Core\Db;
use App\Support\Bytes;
use App\Support\Url;
use RuntimeException;

/**
 * A PICTURE FROM THE OWNER'S OWN COMPUTER (PLAN.md D-303; the owner, 2026-12-08). A model cannot
 * carry a file's bytes in a tool call, so start_upload gives it an address and the line that
 * sends a file there; the client's own shell runs it (curl), and the bytes never pass through the
 * model. POST /mcp/upload/{token} (McpUploadController) takes the one file.
 *
 * The address is a secret of its own, made here, shown once, kept as a keyed hash. It works:
 *   - once: claimed by the UPDATE that marks it used, so two sends at once cannot both be taken;
 *   - for MINUTES minutes;
 *   - only while the key that asked for it is still there, not revoked, and may still write.
 *
 * @phpstan-import-type Key from McpKeys
 */
final class McpUploads
{
    public const MINUTES = 15;
    private const PREFIX = 'bxu_';

    /**
     * An address for one picture from the client's own computer, and the line that sends it
     * (D-303). The client's shell sends the file; the bytes never pass through the model.
     *
     * @param Key $key
     * @return array<string, mixed>
     */
    public static function offer(\App\Core\Container $container, array $key, string $filename, string $alt, string $locale): array
    {
        if ($filename === '') {
            throw new RuntimeException('filename is the name of the file to send.');
        }
        $upload = self::start($container->get('db'), $key['id'], $filename, $alt, (new McpSite($container))->locale($locale), (string) $container->get('config')->get('app.key'));
        $max = self::maxBytes();

        return [
            'upload_url' => $upload['url'],
            'command' => 'curl -sS -F ' . escapeshellarg('file=@' . $filename) . ' ' . escapeshellarg($upload['url']),
            'expires_at' => $upload['expires_at'],
            'max_bytes' => $max,
            'note' => 'Run the command from the folder the file is in, or put the file\'s full path after file=@. It works once; the answer is the picture as list_media gives it. A file over max_bytes is refused by this server.',
        ];
    }

    /**
     * A new address for one picture, with what it will be called and described as.
     *
     * @return array{token: string, url: string, expires_at: string}
     */
    public static function start(Db $db, int $keyId, string $filename, string $alt, string $locale, string $appKey): array
    {
        $now = time();
        $db->query('DELETE FROM mcp_uploads WHERE expires_at < ?', [gmdate('Y-m-d H:i:s', $now - 86400)]);
        $token = self::PREFIX . bin2hex(random_bytes(24));
        $expires = gmdate('Y-m-d H:i:s', $now + self::MINUTES * 60);
        $name = (string) pathinfo(trim($filename), PATHINFO_FILENAME);
        $db->query(
            'INSERT INTO mcp_uploads (key_id, token_hash, filename, alt, locale, expires_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$keyId, self::hash($token, $appKey), mb_substr($name, 0, 190), mb_substr(trim($alt), 0, 500), $locale, $expires, gmdate('Y-m-d H:i:s', $now)],
        );

        return ['token' => $token, 'url' => Url::withOrigin('/mcp/upload/' . $token), 'expires_at' => $expires . ' UTC'];
    }

    /**
     * The upload a token opens, claimed so it opens nothing again; null when it is not one, is
     * used, is past its time, or its key may no longer write.
     *
     * @return array{key_id: int, filename: string, alt: string, locale: string}|null
     */
    public static function claim(Db $db, string $token, string $appKey): ?array
    {
        if (!str_starts_with($token, self::PREFIX) || strlen($token) > 100) {
            return null;
        }
        $hash = self::hash($token, $appKey);
        $now = gmdate('Y-m-d H:i:s');
        $claimed = $db->query(
            'UPDATE mcp_uploads SET used_at = ? WHERE token_hash = ? AND used_at IS NULL AND expires_at >= ?
               AND key_id IN (SELECT id FROM mcp_keys WHERE revoked_at IS NULL AND can_write = 1)',
            [$now, $hash, $now],
        )->rowCount();
        if ($claimed !== 1) {
            return null;
        }
        $row = $db->one('SELECT key_id, filename, alt, locale FROM mcp_uploads WHERE token_hash = ?', [$hash]);

        return $row === null ? null : ['key_id' => (int) $row['key_id'], 'filename' => (string) $row['filename'], 'alt' => (string) $row['alt'], 'locale' => (string) $row['locale']];
    }

    /** The largest file this server takes in one request, in bytes: the smaller of PHP's two limits. */
    public static function maxBytes(): int
    {
        $limits = Bytes::limits();
        $sizes = array_filter([$limits['file'], $limits['request']], static fn (int $n): bool => $n > 0);

        return $sizes === [] ? 0 : min($sizes);
    }

    private static function hash(string $token, string $appKey): string
    {
        return hash_hmac('sha256', 'upload:' . $token, $appKey);
    }
}
