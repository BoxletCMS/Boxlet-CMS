<?php

namespace App\Modules\Forms;

use App\Core\Db;
use App\Core\Settings;
use App\Support\Secret;
use Closure;
use Throwable;

/**
 * CLOUDFLARE TURNSTILE ON EVERY FORM, AS AN ADDITION (PLAN.md D-306; the owner, 2026-12-08, chose
 * it over "one or the other"). The honeypot, the three-second token and five sends in ten minutes
 * stay on whatever is chosen here: they cost a visitor nothing. Turnstile is switched on for the
 * whole site with the two keys Cloudflare gives for it, the site key drawn in the page and the
 * secret one kept sealed with APP_KEY (D-045), as the mail passwords are.
 *
 * A send is checked with Cloudflare's siteverify before anything is kept, emailed or sent on. When
 * Cloudflare cannot be reached at all, the send is let through on the other checks rather than
 * lost: a message nobody can send because a third party is down is worse than one more piece of
 * spam, and the failure is in the server's log.
 */
final class Turnstile
{
    public const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js';
    public const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** The field Cloudflare's widget adds to the form it sits in. */
    public const FIELD = 'cf-turnstile-response';

    /**
     * What is stored: on or off, the site key, the secret one sealed.
     *
     * @return array{on: bool, site_key: string, secret: string}
     */
    public static function stored(Db $db): array
    {
        return [
            'on' => Settings::text($db, 'turnstile_on') === '1',
            'site_key' => Settings::text($db, 'turnstile_site_key'),
            'secret' => Settings::text($db, 'turnstile_secret'),
        ];
    }

    /** The site key to draw, or '' while Turnstile is off or not set up whole. */
    public static function siteKey(Db $db, string $appKey): string
    {
        $stored = self::stored($db);

        return $stored['on'] && $stored['site_key'] !== '' && Secret::open($stored['secret'], $appKey) !== '' ? $stored['site_key'] : '';
    }

    /**
     * Saves the owner's choice. A secret left empty keeps the one saved, as the mail passwords
     * do: the field never shows it again. Returns the problems by field, none when saved.
     *
     * @param array{on: bool, site_key: string, secret: string} $input
     * @return array<string, string>
     */
    public static function save(Db $db, array $input, string $appKey): array
    {
        $stored = self::stored($db);
        $siteKey = trim($input['site_key']);
        $secret = trim($input['secret']);
        $errors = [];
        // Cloudflare's keys are letters, digits, hyphens and underscores: anything else is a
        // paste gone wrong, and the site key is written into every page with a form.
        if ($siteKey !== '' && preg_match('~^[0-9A-Za-z_-]{10,100}$~', $siteKey) !== 1) {
            $errors['site_key'] = t('turnstile.site_key_invalid');
        }
        if ($secret !== '' && preg_match('~^[0-9A-Za-z_-]{10,100}$~', $secret) !== 1) {
            $errors['secret'] = t('turnstile.secret_invalid');
        }
        $keptSecret = $secret !== '' ? $secret : Secret::open($stored['secret'], $appKey);
        if ($input['on'] && ($siteKey === '' || $keptSecret === '')) {
            $errors['on'] = t('turnstile.needs_keys');
        }
        if ($errors !== []) {
            return $errors;
        }
        Settings::set($db, 'turnstile_on', $input['on'] ? '1' : '0');
        Settings::set($db, 'turnstile_site_key', $siteKey);
        if ($secret !== '') {
            Settings::set($db, 'turnstile_secret', Secret::seal($secret, $appKey));
        }

        return [];
    }

    /**
     * Whether Cloudflare says this send came from a person: true or false, or null when it could
     * not be asked.
     *
     * @param Closure(string, list<string>, string): array{int, string} $post as FormWebhook::post
     */
    public static function verify(Closure $post, string $secret, string $token, string $ip): ?bool
    {
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }
        try {
            [$status, $body] = $post(self::VERIFY, ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['secret' => $secret, 'response' => $token, 'remoteip' => $ip]));
        } catch (Throwable $e) {
            error_log('Boxlet Turnstile: Cloudflare could not be asked: ' . $e->getMessage());

            return null;
        }
        $answer = json_decode($body, true);
        if ($status !== 200 || !is_array($answer) || !is_bool($answer['success'] ?? null)) {
            error_log('Boxlet Turnstile: Cloudflare answered ' . $status . ' with no verdict.');

            return null;
        }

        // A secret Cloudflare does not know is the owner's setting gone wrong, not a robot: every
        // visitor would be refused by it. Let through and logged, as when Cloudflare is down.
        $codes = is_array($answer['error-codes'] ?? null) ? $answer['error-codes'] : [];
        if (!$answer['success'] && array_intersect($codes, ['missing-input-secret', 'invalid-input-secret']) !== []) {
            error_log('Boxlet Turnstile: Cloudflare does not know the secret key in Settings → Forms.');

            return null;
        }

        return $answer['success'];
    }
}
