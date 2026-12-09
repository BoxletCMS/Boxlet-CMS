<?php

use App\Support\Dates;
use App\Support\Url;

/**
 * The page cache (PLAN.md D-053): on or off, which pages are kept and since when, each let go
 * on its own (D-306), and Clear now. Required by settings.php.
 *
 * @var array{on: bool, kept: list<array{id: string, address: string, kept: int}>, zone: string} $pageCache
 * @var string $csrf
 */
$count = count($pageCache['kept']);
?>
        <div class="panel stack" id="cache">
            <h2><?= e(t('cache.title')) ?></h2>
            <p class="hint"><?= e(t('cache.intro')) ?></p>
            <form method="post" action="<?= e(Url::admin('settings', 'cache')) ?>" class="stack">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <label class="checkbox">
                    <input type="checkbox" name="page_cache" value="1"<?= $pageCache['on'] ? ' checked' : '' ?>>
                    <?= e(t('cache.on')) ?>
                </label>
                <p class="hint"><?= e($pageCache['on'] ? t('cache.kept', ['count' => (string) $count]) : t('cache.off_now')) ?></p>
                <div class="form-actions">
                    <button type="submit" class="button button-secondary"><?= e(t('cache.save')) ?></button>
<?php if ($pageCache['on'] && $count > 0): ?>
                    <button type="submit" name="action" value="clear" class="button button-ghost"><?= e(t('cache.clear')) ?></button>
<?php endif; ?>
                </div>
            </form>
<?php if ($pageCache['on'] && $count > 0): ?>
            <?php /* Outside the form above: each row's Remove is a form of its own, and HTML has no
                     nested forms. */ ?>
            <div class="table-wrap">
                <table class="table cache-pages">
                    <caption class="visually-hidden"><?= e(t('cache.list')) ?></caption>
                    <thead>
                        <tr>
                            <th scope="col"><?= e(t('cache.col.page')) ?></th>
                            <th scope="col"><?= e(t('cache.col.kept')) ?></th>
                            <th scope="col"><span class="visually-hidden"><?= e(t('cache.col.actions')) ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
<?php foreach ($pageCache['kept'] as $page):
    $path = $page['address'] === '' ? '' : (string) (parse_url($page['address'], PHP_URL_PATH) ?? '/'); ?>
                        <tr>
                            <td class="row-title"><?php if ($path === ''): ?><?= e(t('cache.address_unknown')) ?><?php else: ?><a href="<?= e($page['address']) ?>" target="_blank" rel="noopener"><?= e($path) ?></a><?php endif; ?></td>
                            <td><?= e(Dates::local(gmdate('Y-m-d H:i:s', $page['kept']), $pageCache['zone'])) ?></td>
                            <td class="row-actions">
                                <form method="post" action="<?= e(Url::admin('cache', 'forget')) ?>">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="page" value="<?= e($page['id']) ?>">
                                    <button type="submit" class="button button-ghost"><?= e(t('cache.forget')) ?><span class="visually-hidden"> <?= e($path) ?></span></button>
                                </form>
                            </td>
                        </tr>
<?php endforeach; ?>
                    </tbody>
                </table>
            </div>
<?php endif; ?>
        </div>
