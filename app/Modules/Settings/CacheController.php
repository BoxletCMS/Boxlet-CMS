<?php

namespace App\Modules\Settings;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
use App\Modules\Admin\Activity;
use App\Support\PageCache;
use App\Support\Url;

/**
 * The page cache's switch, its Clear now (PLAN.md D-053), and one kept page let go (D-306). Clearing needs nothing here:
 * every POST to the admin empties the cache on its way out (public/index.php), this one
 * included. It is done here as well so the screen that comes back counts none.
 */
final class CacheController
{
    public function __construct(private readonly Container $container)
    {
    }

    /**
     * @param array<string, string> $params
     */
    public function save(Request $request, string $locale, array $params): Response
    {
        $db = $this->container->get('db');
        $session = $this->container->get('session');
        if ($request->input('action') === 'clear') {
            PageCache::clear();
            $session->set('flash', t('cache.cleared'));
        } else {
            $on = $request->input('page_cache') === '1';
            Settings::set($db, 'page_cache', $on ? '1' : '0');
            PageCache::clear();
            Activity::record($db, 'settings', $on ? 'cache_on' : 'cache_off', null, '');
            $session->set('flash', t($on ? 'cache.turned_on' : 'cache.turned_off'));
        }
        $session->set('flash_kind', 'success');

        return Response::redirect(Url::admin('settings', 'maintenance') . '#cache');
    }

    /**
     * One kept page let go (D-306): the next visitor to it gets it made afresh. Its route is one
     * of PageCache's NOT_CHANGES, or the POST would empty every other kept page with it.
     *
     * @param array<string, string> $params
     */
    public function forget(Request $request, string $locale, array $params): Response
    {
        $id = $request->input('page');
        $address = '';
        foreach (PageCache::kept() as $page) {
            if ($page['id'] === $id) {
                $address = $page['address'];
            }
        }
        PageCache::forget($id);
        $session = $this->container->get('session');
        $session->set('flash', $address !== '' ? t('cache.forgotten', ['address' => $address]) : t('cache.forgotten_one'));
        $session->set('flash_kind', 'success');

        return Response::redirect(Url::admin('settings', 'maintenance') . '#cache');
    }
}
