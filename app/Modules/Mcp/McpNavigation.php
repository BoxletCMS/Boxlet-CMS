<?php

namespace App\Modules\Mcp;

use App\Core\Container;
use App\Core\Db;
use App\Modules\Admin\Activity;
use App\Modules\Menus\Menu;
use App\Modules\Menus\MenuTree;
use App\Modules\Pages\PageLinks;
use App\Modules\Settings\ChromeWords;
use App\Modules\Settings\SiteChrome;
use App\Support\PageCache;
use App\Support\SafeUrl;
use RuntimeException;

/**
 * MENUS, THE HEADER'S BUTTON AND THE FOOTER, OVER MCP (PLAN.md D-303; the owner, 2026-12-08:
 * "kreiranje menu-a … pristup postavkama footera"). Read by every key; changed only by a key
 * that publishes, because neither has a draft: what is saved is what visitors see, at once
 * (the owner's choice, "Samo ključ koji objavljuje"). The header's arrangement and look stay
 * Appearance's; only its menu and its button are here, as on the Navigation screen.
 *
 * Through the same model calls and the same checks the Navigation screen uses: Menu (a page of
 * the menu's own language, an address SafeUrl allows, one level of submenu), ChromeWords'
 * footer whitelist, SafeUrl::isLink for the button. A menu is saved whole: its items are the
 * ones given, in that order. Kept pages are emptied, as after the admin's own save.
 */
final class McpNavigation
{
    public function __construct(private readonly Container $container)
    {
    }

    /**
     * Every language's menus with their items, and what the header and footer show.
     *
     * @return array<string, mixed>
     */
    public function read(): array
    {
        $db = $this->db();
        $languages = [];
        foreach ($this->locales() as $locale) {
            $menus = [];
            foreach (Menu::all($db) as $menu) {
                if ($menu['locale'] === $locale) {
                    $menus[] = ['name' => $menu['name'], 'items' => $this->items($db, $menu['id'])];
                }
            }
            $header = SiteChrome::header($db, $locale);
            $footer = SiteChrome::footer($db, $locale);
            $languages[$locale] = [
                'menus' => $menus,
                'button' => ['label' => $header['button']['label'], 'url' => $header['button']['url'], 'page_id' => $this->pageOf($db, $header['button']['url'], $locale)],
                'footer_columns' => array_map(static fn (array $c): array => ['title' => $c['title'], 'text' => $c['text']], $footer['columns']),
                'small_print' => $footer['small_print'],
            ];
        }

        return [
            'header_menu' => SiteChrome::menuName($db),
            'footer_menus' => array_values(SiteChrome::footerMenus($db)),
            'languages' => $languages,
            'note' => 'A menu is named once for the whole site: each language shows its own menu of that name. footer_menus: one per column, "header" for the header\'s menu, "none" for none, or a menu\'s name.',
        ];
    }

    /**
     * A menu of one language made, or its items replaced by the ones given.
     *
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    public function saveMenu(array $arguments): array
    {
        $db = $this->db();
        $locale = $this->locale($arguments['locale'] ?? '');
        $name = is_string($arguments['name'] ?? null) ? trim($arguments['name']) : '';
        if ($name === '' || mb_strlen($name) > 100) {
            throw new RuntimeException('name is the menu\'s name, 1 to 100 characters.');
        }
        $items = is_array($arguments['items'] ?? null) ? array_values($arguments['items']) : throw new RuntimeException('items must be a list.');
        if (count($items) > 50) {
            throw new RuntimeException('A menu holds 50 items at most.');
        }
        // Everything checked before anything is written: a menu half replaced is worse than none.
        $plan = [];
        foreach ($items as $n => $item) {
            $children = is_array($item) && is_array($item['children'] ?? null) ? array_values($item['children']) : [];
            foreach ($children as $c => $child) {
                if (is_array($child) && !empty($child['children'])) {
                    throw new RuntimeException("items[{$n}].children[{$c}]: a menu has one level of children, no more.");
                }
            }
            $plan[] = [$this->item($db, $item, $locale, "items[{$n}]"), array_map(fn (mixed $child, int $c): array => $this->item($db, $child, $locale, "items[{$n}].children[{$c}]"), $children, array_keys($children))];
        }

        $made = false;
        $id = $db->transaction(function () use ($db, $locale, $name, $plan, &$made): int {
            $row = $db->one('SELECT id FROM menus WHERE locale = ? AND name = ?', [$locale, $name]);
            $made = $row === null;
            $id = $row === null ? Menu::create($db, $locale, $name) : (int) $row['id'];
            $db->query('DELETE FROM menu_items WHERE menu_id = ? AND parent_id IS NOT NULL', [$id]);
            $db->query('DELETE FROM menu_items WHERE menu_id = ?', [$id]);
            foreach ($plan as [$top, $children]) {
                $parent = Menu::addItem($db, $id, null, $top['page_id'], $top['url'], $top['label']);
                foreach ($children as $child) {
                    Menu::addItem($db, $id, $parent, $child['page_id'], $child['url'], $child['label']);
                }
            }

            return $id;
        });
        Activity::record($db, 'menu', $made ? 'ai_created' : 'ai_edited', $id, $name);
        PageCache::clear();
        $shown = $name === SiteChrome::menuName($db) || in_array($name, SiteChrome::footerMenus($db), true);

        return [
            'menu' => ['name' => $name, 'locale' => $locale, 'made' => $made, 'items' => $this->items($db, $id)],
            'shown' => $shown ? 'on the site now' : 'not shown anywhere yet: set_header_footer puts it in the header or a footer column',
        ];
    }

    /**
     * What the header's menu and button and the footer show; only what is given changes.
     *
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    public function saveChrome(array $arguments): array
    {
        $db = $this->db();
        $names = Menu::names($db);
        $menu = SiteChrome::menuName($db);
        if (array_key_exists('header_menu', $arguments)) {
            $menu = is_string($arguments['header_menu']) ? trim($arguments['header_menu']) : '';
            if ($menu !== '' && !in_array($menu, $names, true)) {
                throw new RuntimeException("There is no menu called {$menu}; get_navigation lists them.");
            }
        }
        $footerMenus = SiteChrome::footerMenus($db);
        if (array_key_exists('footer_menus', $arguments)) {
            foreach (is_array($arguments['footer_menus']) ? array_values($arguments['footer_menus']) : [] as $n => $value) {
                $value = is_string($value) ? trim($value) : '';
                if ($n >= SiteChrome::FOOTER_COLUMNS) {
                    throw new RuntimeException('The footer has ' . SiteChrome::FOOTER_COLUMNS . ' columns.');
                }
                if (!in_array($value, [SiteChrome::FOOTER_MENU_HEADER, SiteChrome::FOOTER_MENU_NONE], true) && !in_array($value, $names, true)) {
                    throw new RuntimeException("footer_menus[{$n}]: \"header\", \"none\" or the name of a menu get_navigation lists.");
                }
                $footerMenus[$n + 1] = $value;
            }
        }

        $words = [];
        if (array_key_exists('locale', $arguments)) {
            $locale = $this->locale($arguments['locale']);
            $header = SiteChrome::header($db, $locale);
            $footer = SiteChrome::footer($db, $locale);
            $entry = ['button_label' => $header['button']['label'], 'button_url' => $header['button']['url'], 'columns' => $footer['columns'], 'small_print' => $footer['small_print']];
            if (is_array($arguments['button'] ?? null)) {
                $button = $arguments['button'];
                $entry['button_label'] = is_string($button['label'] ?? null) ? mb_substr(trim($button['label']), 0, 100) : $entry['button_label'];
                if (isset($button['page_id'])) {
                    $entry['button_url'] = PageLinks::to($this->group($db, $button['page_id'], $locale, 'button.page_id'));
                } elseif (is_string($button['url'] ?? null)) {
                    $url = SafeUrl::normalize($button['url']);
                    if ($url !== '' && !SafeUrl::isLink($url)) {
                        throw new RuntimeException('button.url is not an address this site links to (https, mailto:, tel: or a path on this site).');
                    }
                    $entry['button_url'] = $url;
                }
            }
            foreach (is_array($arguments['footer_columns'] ?? null) ? array_values($arguments['footer_columns']) : [] as $n => $column) {
                if ($n >= SiteChrome::FOOTER_COLUMNS || !is_array($column)) {
                    throw new RuntimeException('footer_columns: ' . SiteChrome::FOOTER_COLUMNS . ' columns at most, each {title, text}.');
                }
                $entry['columns'][$n] = [
                    'title' => is_string($column['title'] ?? null) ? mb_substr(trim($column['title']), 0, 100) : $entry['columns'][$n]['title'],
                    'text' => is_string($column['text'] ?? null) ? ChromeWords::cleanText($column['text']) : $entry['columns'][$n]['text'],
                ];
            }
            if (is_string($arguments['small_print'] ?? null)) {
                $entry['small_print'] = mb_substr(trim($arguments['small_print']), 0, 300);
            }
            $words[$locale] = $entry;
        } elseif (isset($arguments['button']) || isset($arguments['footer_columns']) || isset($arguments['small_print'])) {
            throw new RuntimeException('The button, footer_columns and small_print are each language\'s own: give locale.');
        }

        SiteChrome::saveShared($db, $menu, $footerMenus);
        ChromeWords::save($db, $words);
        Activity::record($db, 'design', 'ai_header_saved', null, '');
        PageCache::clear();

        return $this->read();
    }

    /**
     * One item as given, checked: a label, and a page of this language or an address.
     *
     * @return array{label: string|null, page_id: int|null, url: string|null}
     */
    private function item(Db $db, mixed $item, string $locale, string $where): array
    {
        if (!is_array($item)) {
            throw new RuntimeException("{$where} must be an object: {label, page_id} or {label, url}.");
        }
        $label = is_string($item['label'] ?? null) ? trim($item['label']) : '';
        if (isset($item['page_id'])) {
            $id = is_int($item['page_id']) || (is_string($item['page_id']) && ctype_digit($item['page_id'])) ? (int) $item['page_id'] : 0;
            if ($db->one('SELECT id FROM pages WHERE id = ? AND locale = ?', [$id, $locale]) === null) {
                throw new RuntimeException("{$where}.page_id: no page {$id} in {$locale}; list_pages gives them.");
            }

            return ['label' => $label === '' ? null : $label, 'page_id' => $id, 'url' => null];
        }
        $url = is_string($item['url'] ?? null) ? SafeUrl::normalize($item['url']) : '';
        if ($url === '' || !SafeUrl::isAllowed($url)) {
            throw new RuntimeException("{$where}: a page_id, or a url this site allows (https, mailto:, tel: or a path).");
        }
        if ($label === '') {
            throw new RuntimeException("{$where}: an address needs a label.");
        }

        return ['label' => $label, 'page_id' => null, 'url' => $url];
    }

    /** @return list<array<string, mixed>> */
    private function items(Db $db, int $menuId): array
    {
        $top = [];
        $children = [];
        foreach (MenuTree::admin($db, $menuId) as $row) {
            $item = ['label' => $row['label'], 'page_id' => $row['page_id'], 'url' => $row['page_id'] === null ? $row['target'] : null];
            if ($row['parent_id'] === null) {
                $top[$row['id']] = $item;
            } else {
                $children[$row['parent_id']][] = $item;
            }
        }
        $tree = [];
        foreach ($top as $id => $item) {
            $tree[] = $item + ['children' => $children[$id] ?? []];
        }

        return $tree;
    }

    /** A page reference's page in $locale, for the model to read as list_pages' id. */
    private function pageOf(Db $db, string $url, string $locale): ?int
    {
        $group = PageLinks::reference($url);
        $row = $group === null ? null : $db->one('SELECT id FROM pages WHERE locale = ? AND (content_group_id = ? OR id = ?) ORDER BY id LIMIT 1', [$locale, $group, $group]);

        return $row === null ? null : (int) $row['id'];
    }

    private function group(Db $db, mixed $pageId, string $locale, string $where): int
    {
        $id = is_int($pageId) || (is_string($pageId) && ctype_digit($pageId)) ? (int) $pageId : 0;
        $row = $db->one('SELECT id, content_group_id FROM pages WHERE id = ? AND locale = ?', [$id, $locale]);
        if ($row === null) {
            throw new RuntimeException("{$where}: no page {$id} in {$locale}; list_pages gives them.");
        }

        return $row['content_group_id'] === null ? (int) $row['id'] : (int) $row['content_group_id'];
    }

    private function locale(mixed $locale): string
    {
        return (new McpSite($this->container))->locale(is_string($locale) ? trim($locale) : '');
    }

    /** @return list<string> */
    private function locales(): array
    {
        return array_values(array_map(static fn (array $l): string => (string) $l['code'], $this->container->get('locales')));
    }

    private function db(): Db
    {
        return $this->container->get('db');
    }
}
