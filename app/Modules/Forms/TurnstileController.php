<?php

namespace App\Modules\Forms;

use App\Core\Container;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Activity;
use App\Modules\Mailer\MailSettings;
use App\Support\Url;

/**
 * Settings → Forms (PLAN.md D-306): what protects every form, and Cloudflare Turnstile switched
 * on or off with its two keys. The checks that are always on are said, not offered: they cost a
 * visitor nothing, so there is nothing to choose.
 */
final class TurnstileController
{
    public function __construct(private readonly Container $container)
    {
    }

    /**
     * @param array<string, string> $params
     */
    public function save(Request $request, string $locale, array $params): Response
    {
        $input = [
            'on' => $request->input('turnstile_on') === '1',
            'site_key' => $request->input('turnstile_site_key'),
            'secret' => $request->input('turnstile_secret'),
        ];
        $errors = Turnstile::save($this->db(), $input, $this->appKey());
        $session = $this->container->get('session');
        if ($errors !== []) {
            // The secret is never put back into the page, even as it was typed.
            $session->set('turnstile_form', ['errors' => $errors, 'old' => ['on' => $input['on'], 'site_key' => $input['site_key']]]);
            $session->set('flash', t('turnstile.not_saved'));
            $session->set('flash_kind', 'error');
        } else {
            // A refusal left from before is not what the tab shows once the settings are saved.
            $session->remove('turnstile_form');
            Activity::record($this->db(), 'settings', $input['on'] ? 'turnstile_on' : 'turnstile_off', null, '');
            $session->set('flash', t($input['on'] ? 'turnstile.saved_on' : 'turnstile.saved_off'));
        }

        return Response::redirect(Url::admin('settings', 'forms'));
    }

    /**
     * What the tab draws: the stored values, or the ones just refused with why.
     *
     * @return array{turnstile: array{on: bool, site_key: string, secret: string}, turnstileErrors: array<string, string>}
     */
    public static function panel(Container $container): array
    {
        $stored = Turnstile::stored($container->get('db'));
        $refused = $container->get('session')->get('turnstile_form');
        $container->get('session')->remove('turnstile_form');
        $old = is_array($refused) && is_array($refused['old'] ?? null) ? $refused['old'] : [];
        $errors = is_array($refused) && is_array($refused['errors'] ?? null) ? array_map('strval', $refused['errors']) : [];

        return [
            'turnstile' => [
                'on' => array_key_exists('on', $old) ? $old['on'] === true : $stored['on'],
                'site_key' => is_string($old['site_key'] ?? null) ? $old['site_key'] : $stored['site_key'],
                // As the mail keys show theirs: the first and last few characters, never the whole.
                'secret' => MailSettings::trace($stored['secret'], (string) $container->get('config')->get('app.key'), true),
            ],
            'turnstileErrors' => $errors,
        ];
    }

    private function appKey(): string
    {
        return (string) $this->container->get('config')->get('app.key');
    }

    private function db(): Db
    {
        return $this->container->get('db');
    }
}
