<?php

namespace App\Modules\Forms;

use App\Core\Container;
use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
use App\Modules\Admin\Activity;
use App\Modules\Pages\Page;
use App\Modules\Pages\PageController;
use App\Support\ClientIp;
use App\Support\Secret;
use App\Support\Url;

/**
 * A visitor sending a form (PLAN.md D-046, SPEC §6).
 *
 * In order: the form must exist; the honeypot must be empty and the form must have been
 * on screen for three seconds (FormToken) — a send failing either is answered exactly as a
 * real one is, so a script learns nothing; one sender may send at most five messages in
 * ten minutes; every field is checked; where the owner switched it on, Cloudflare Turnstile
 * says the sender is a person (D-306). A refused send draws the page again with the
 * answers kept and each problem beside its field. A send that passes is stored where the
 * form keeps its messages (D-269), the owner is told and the sender answered where the form
 * says so (FormMail), it is sent on to the form's web address where there is one
 * (FormWebhook, O-77), and the visitor is sent back to the page with the thank-you — a
 * redirect, so reloading does not send twice. A form that keeps nothing, could not email the
 * owner and has no web address says so to the visitor instead of thanking them; one whose web
 * address did not take the message keeps it to be sent again, so it is not lost.
 */
final class FormSubmitController
{
    private const WINDOW_MINUTES = 10;
    private const PER_WINDOW = 5;

    public function __construct(private readonly Container $container)
    {
    }

    /**
     * @param array<string, string> $params
     */
    public function submit(Request $request, string $locale, array $params): Response
    {
        $db = $this->db();
        $form = Form::find($db, (int) $params['id']);
        if ($form === null) {
            return Response::html(e(site_t('site.not_found.title', $locale)), 404);
        }
        $page = $this->page((int) $request->input('page'), $form['locale']);
        $back = $page === null ? Url::page($form['locale']) : Url::page((string) $page['locale'], (string) $page['slug']);
        $thanks = Response::redirect($back . '?sent=' . $form['id'] . '#form-' . $form['id'], 303);

        $appKey = (string) $this->container->get('config')->get('app.key');
        $age = FormToken::age($request->input('started'), $form['id'], $appKey);
        if ($request->input('website') !== '' || $age === null || $age < FormToken::MIN_SECONDS) {
            return $thanks;
        }

        // Behind a proxy, every sender would otherwise share one address and one limit (O-20).
        $ipHash = hash_hmac('sha256', ClientIp::of($request, Settings::text($db, 'trusted_proxies')), $appKey);
        // Counted from the sends, not the kept messages, which a form may not keep (D-269);
        // a send older than the window is deleted, its use over.
        $since = gmdate('Y-m-d H:i:s', time() - self::WINDOW_MINUTES * 60);
        $db->query('DELETE FROM form_sends WHERE created_at < ?', [$since]);
        $recent = (int) ($db->one('SELECT COUNT(*) AS n FROM form_sends WHERE ip_hash = ? AND created_at >= ?', [$ipHash, $since])['n'] ?? 0);

        $posted = is_array($request->body['f'] ?? null) ? $request->body['f'] : [];
        [$answers, $old, $errors] = self::check($form['fields'], $posted, $form['locale']);
        if ($recent >= self::PER_WINDOW) {
            return $this->again($page, $form['id'], [], $old, site_t('site.form.too_many', $form['locale']), 429);
        }
        if ($errors !== []) {
            return $this->again($page, $form['id'], $errors, $old, '', 422);
        }
        // Cloudflare Turnstile, where the owner switched it on (D-306): asked only of a send that
        // passed everything else, so a mistyped field costs no check. Null is Cloudflare not
        // answering, let through on the checks above (Turnstile's own comment says why).
        if (Turnstile::siteKey($db, $appKey) !== '') {
            $human = Turnstile::verify(
                $this->container->get('turnstile_post'),
                Secret::open(Turnstile::stored($db)['secret'], $appKey),
                $request->input(Turnstile::FIELD),
                ClientIp::of($request, Settings::text($db, 'trusted_proxies')),
            );
            if ($human === false) {
                return $this->again($page, $form['id'], [], $old, site_t('site.form.turnstile', $form['locale']), 422);
            }
        }

        $now = gmdate('Y-m-d H:i:s');
        $db->query('INSERT INTO form_sends (form_id, ip_hash, created_at) VALUES (?, ?, ?)', [$form['id'], $ipHash, $now]);
        // What the visitor wrote is kept only where the owner chose to keep it (D-269, GDPR) —
        // or, below, where it could not be sent on and must wait to be sent again (O-77).
        $keep = static function (?string $failed) use ($db, $form, $page, $answers, $ipHash, $now): int {
            $db->query(
                'INSERT INTO form_submissions (form_id, page_id, data_json, ip_hash, webhook_error, created_at) VALUES (?, ?, ?, ?, ?, ?)',
                [$form['id'], $page === null ? null : (int) $page['id'], json_encode($answers, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $ipHash, $failed, $now],
            );

            return (int) $db->lastInsertId();
        };
        $kept = $form['settings']['keep'] ? $keep(null) : 0;
        $notified = FormMail::send($this->container, $form, $answers, $page);
        $heldForWebhook = false;
        if ($form['settings']['webhook'] !== '') {
            self::prune($db, $form);
            $failed = FormWebhook::send($this->container, $form, FormWebhook::payload($form, $answers, $page, $now));
            if ($failed !== '') {
                if ($kept > 0) {
                    $db->query('UPDATE form_submissions SET webhook_error = ? WHERE id = ?', [$failed, $kept]);
                } else {
                    $keep($failed);
                    $heldForWebhook = true;
                }
                Activity::record($db, 'message', 'webhook_failed', (int) $form['id'], (string) $form['name']);
            }
        }
        // Kept nowhere, not emailed and sent nowhere, the message would be lost behind a
        // thank-you: the visitor is told, with what they wrote still in the form, to try again.
        if (!$form['settings']['keep'] && !$notified && $form['settings']['webhook'] === '') {
            return $this->again($page, $form['id'], [], $old, site_t('site.form.not_sent', $form['locale']), 503);
        }
        // A visitor's message, logged against its form: the owner's Overview says one came, and,
        // from a form that keeps nothing, where it went instead (the owner, 2026-11-08: two came
        // in on boxletcms.org and Messages was empty, as it is meant to be for such a form).
        $went = match (true) {
            $form['settings']['keep'] || $heldForWebhook => 'received',
            $notified => 'emailed',
            default => 'sent_on',
        };
        Activity::record($db, 'message', $went, (int) $form['id'], (string) $form['name']);

        return $thanks;
    }

    /**
     * A message kept only because its web address did not take it goes after thirty days
     * (O-77), where the form keeps nothing else: the owner had a month to send it again.
     *
     * @param array{id: int, settings: array{keep: bool}} $form
     */
    public static function prune(Db $db, array $form): void
    {
        if (!$form['settings']['keep']) {
            $db->query(
                'DELETE FROM form_submissions WHERE form_id = ? AND webhook_error IS NOT NULL AND created_at < ?',
                [$form['id'], gmdate('Y-m-d H:i:s', time() - FormWebhook::KEEP_DAYS * 86400)],
            );
        }
    }

    /**
     * Every field checked against what it is: required, an email address, one of a list's
     * choices, and no longer than a person writes.
     *
     * @param list<array{key: string, type: string, label: string, required: bool, options: list<string>}> $fields
     * @param array<mixed> $posted
     * @return array{list<array{key: string, label: string, type: string, value: string}>, array<string, string>, array<string, string>}
     *         the answers as stored, what to draw back into the fields, and the errors by key
     */
    public static function check(array $fields, array $posted, string $locale): array
    {
        $answers = [];
        $old = [];
        $errors = [];
        foreach ($fields as $field) {
            $raw = $posted[$field['key']] ?? '';
            $value = is_string($raw) ? trim(str_replace("\0", '', $raw)) : '';
            $value = mb_substr($value, 0, $field['type'] === 'textarea' ? 5000 : 500);
            if ($field['type'] === 'checkbox') {
                $value = $value === '1' ? '1' : '';
            }
            $old[$field['key']] = $value;

            if ($value === '') {
                if ($field['required']) {
                    $errors[$field['key']] = site_t('site.form.required', $locale);
                }
            } elseif ($field['type'] === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                $errors[$field['key']] = site_t('site.form.email', $locale);
            } elseif ($field['type'] === 'select' && !in_array($value, $field['options'], true)) {
                $errors[$field['key']] = site_t('site.form.required', $locale);
            }
            $answers[] = ['key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'], 'value' => $value];
        }

        return [$answers, $old, $errors];
    }

    /**
     * The page the form was sent from, drawn again with what was sent — or, when it was
     * sent from nowhere this site can draw, the form's language's home.
     *
     * @param array<string, mixed>|null $page
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    private function again(?array $page, int $formId, array $errors, array $old, string $notice, int $status): Response
    {
        FormState::set($formId, $errors, $old, $notice);
        if ($page === null) {
            return Response::html(e($notice !== '' ? $notice : site_t('site.form.error', 'en')), $status);
        }
        $response = (new PageController($this->container))->show(
            $this->container->get('request'),
            (string) $page['locale'],
            (string) $page['slug'] === '' ? [] : ['slug' => (string) $page['slug']],
        );
        $response->status = $status;

        return $response;
    }

    /**
     * The published page a form was sent from, in the form's language; null for anything
     * else, so a posted page id can only lead back to a page a visitor could have been on.
     *
     * @return array<string, mixed>|null
     */
    private function page(int $pageId, string $locale): ?array
    {
        $page = $pageId > 0 ? Page::find($this->db(), $pageId) : null;

        return $page !== null && $page['status'] === 'published' && $page['locale'] === $locale ? $page : null;
    }

    private function db(): Db
    {
        return $this->container->get('db');
    }
}
