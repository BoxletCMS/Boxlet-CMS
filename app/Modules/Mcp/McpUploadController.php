<?php

namespace App\Modules\Mcp;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Support\Url;
use RuntimeException;

/**
 * POST /mcp/upload/{token}: the one picture start_upload made an address for (PLAN.md D-303),
 * sent by the client's shell as `curl -F file=@…`. Guards in the order a request meets them:
 *
 * 1. An Origin, where there is one, is this site's, as at /mcp: curl sends none; a page in
 *    someone's browser does, and is refused (403).
 * 2. One file, arrived whole (400, or 413 past PHP's limits).
 * 3. The token: claimed once, in its time, its key still writing (McpUploads::claim, 404).
 * 4. The key's minute's worth of calls (429).
 * 5. The file is a picture this site takes, by its bytes (McpSite::keepPicture, 422).
 *
 * The route is a visitor's POST, exempt from the session's CSRF check as /mcp is: there is no
 * session, and the token stands guard instead.
 */
final class McpUploadController
{
    public function __construct(private readonly Container $container)
    {
    }

    /**
     * @param array<string, string> $params
     */
    public function store(Request $request, string $locale, array $params): Response
    {
        $origin = $request->header('origin');
        if ($origin !== null && $origin !== '' && rtrim($origin, '/') !== rtrim(Url::withOrigin(''), '/')) {
            return self::json(403, ['error' => 'This Origin may not send here.']);
        }
        $file = $request->files['file'] ?? null;
        $error = is_array($file) ? (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || ($file === null && (int) $request->header('content-length', '0') > 0 && $request->files === [])) {
            return self::json(413, ['error' => 'The file is larger than this server takes: ' . McpUploads::maxBytes() . ' bytes at most.']);
        }
        if (!is_array($file) || $error !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_file($file['tmp_name'])) {
            return self::json(400, ['error' => 'Send one file as the form field "file": curl -F "file=@picture.jpg" <this address>.']);
        }

        $db = $this->container->get('db');
        $upload = McpUploads::claim($db, (string) ($params['token'] ?? ''), (string) $this->container->get('config')->get('app.key'));
        if ($upload === null) {
            return self::json(404, ['error' => 'This address opens nothing: it was used, its time is up, or its key may no longer write. Ask start_upload for a new one.']);
        }
        if (!McpKeys::allow($db, $upload['key_id'])) {
            $response = self::json(429, ['error' => 'Too many calls: at most ' . McpKeys::PER_MINUTE . ' a minute for one key.']);
            $response->headers['Retry-After'] = '60';

            return $response;
        }
        $name = $upload['filename'] !== '' ? $upload['filename'] : (string) pathinfo((string) ($file['name'] ?? ''), PATHINFO_FILENAME);
        try {
            $kept = (new McpSite($this->container))->keepPicture($file['tmp_name'], $name, null, $upload['alt'], $upload['locale'], microtime(true));
        } catch (RuntimeException $e) {
            return self::json(422, ['error' => $e->getMessage()]);
        }

        return self::json(200, $kept);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function json(int $status, array $body): Response
    {
        return new Response((string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $status, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
