<?php

use App\Support\Url;

/**
 * Settings → Forms (PLAN.md D-306): what keeps robots out of every form. The three checks that
 * are always on are said in a list; Cloudflare Turnstile is the one choice, with its keys.
 * Required by tabs/forms.php; TurnstileController::panel() provides it.
 *
 * @var array{on: bool, site_key: string, secret: string} $turnstile the secret as its trace only
 * @var array<string, string> $turnstileErrors
 * @var string $csrf
 */
$turnstileError = static fn (string $key): string => isset($turnstileErrors[$key])
    ? '<p class="field-error" role="alert">' . e($turnstileErrors[$key]) . '</p>'
    : '';
$secretSet = $turnstile['secret'] !== '';
?>
        <div class="panel stack" id="spam">
            <h2><?= e(t('turnstile.title')) ?></h2>
            <p class="hint"><?= e(t('turnstile.always')) ?></p>
            <ul class="hint">
                <li><?= e(t('turnstile.always.trap')) ?></li>
                <li><?= e(t('turnstile.always.time')) ?></li>
                <li><?= e(t('turnstile.always.limit')) ?></li>
            </ul>
        </div>

        <div class="panel stack" id="turnstile">
            <h2><?= e(t('turnstile.cloudflare')) ?></h2>
            <p class="hint"><?= e(t('turnstile.intro')) ?> <a href="https://developers.cloudflare.com/turnstile/get-started/" target="_blank" rel="noopener"><?= e(t('turnstile.get_keys')) ?></a></p>
            <form method="post" action="<?= e(Url::admin('settings', 'forms')) ?>" class="stack">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <div class="field">
                    <label class="checkbox"><input type="checkbox" name="turnstile_on" value="1"<?= $turnstile['on'] ? ' checked' : '' ?>> <span><?= e(t('turnstile.on')) ?></span></label>
                    <span class="hint"><?= e(t('turnstile.on_hint')) ?></span>
                    <?= $turnstileError('on') ?>
                </div>
                <div class="field">
                    <label for="turnstile_site_key"><?= e(t('turnstile.site_key')) ?></label>
                    <input type="text" id="turnstile_site_key" name="turnstile_site_key" value="<?= e($turnstile['site_key']) ?>" autocomplete="off" spellcheck="false" aria-describedby="turnstile_site_key-hint">
                    <span class="hint" id="turnstile_site_key-hint"><?= e(t('turnstile.site_key_hint')) ?></span>
                    <?= $turnstileError('site_key') ?>
                </div>
                <div class="field">
                    <label for="turnstile_secret"><?= e(t('turnstile.secret')) ?></label>
                    <input type="password" id="turnstile_secret" name="turnstile_secret" value="" autocomplete="new-password" spellcheck="false" aria-describedby="turnstile_secret-hint"<?= $secretSet ? ' placeholder="' . e($turnstile['secret']) . '"' : '' ?>>
                    <span class="hint" id="turnstile_secret-hint"><?= e(t($secretSet ? 'mail.secret_set' : 'mail.secret_unset')) ?></span>
                    <?= $turnstileError('secret') ?>
                </div>
                <div class="form-actions">
                    <button type="submit" class="button button-primary"><?= e(t('turnstile.save')) ?></button>
                </div>
            </form>
        </div>
