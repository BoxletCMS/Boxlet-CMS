<?php

namespace App\Modules\Mcp;

use App\Core\Container;
use App\Core\Db;
use App\Modules\Admin\Activity;
use App\Modules\Snippets\Snippets;
use App\Support\PageCache;
use RuntimeException;

/**
 * SNIPPETS FOR AN AI CLIENT (PLAN.md D-306; the owner, 2026-12-08: every key reads them, only a
 * key that publishes makes or changes them). A snippet has no draft: its words are on every page
 * that names it the moment they are saved, as a menu's are (D-303). Nothing is deleted, and a
 * name is never changed, as in the admin (D-201).
 */
final class McpSnippets
{
    public function __construct(private readonly Container $container)
    {
    }

    /**
     * Every snippet with its words in each language and the tag that places it.
     *
     * @return array<string, mixed>
     */
    public function read(): array
    {
        $snippets = [];
        foreach (Snippets::all($this->db()) as $name => $values) {
            $snippets[] = ['name' => $name, 'tag' => '{{snippet:' . $name . '}}', 'values' => $values];
        }

        return [
            'snippets' => $snippets,
            'note' => 'A tag in a page\'s rich text shows the snippet in the page\'s language, else in the main one. {{year}} is the current year.',
        ];
    }

    /**
     * A snippet made, or its words changed in the languages given; the others are left as they are.
     *
     * @param array<mixed> $arguments
     * @return array<string, mixed>
     */
    public function save(array $arguments): array
    {
        $db = $this->db();
        $name = is_string($arguments['name'] ?? null) ? strtolower(trim($arguments['name'])) : '';
        $values = $arguments['values'] ?? null;
        if (!is_array($values) || $values === []) {
            throw new RuntimeException('values must be an object of language code => words, at least one.');
        }
        $locales = array_values(array_map(static fn (array $l): string => (string) $l['code'], $this->container->get('locales')));
        $clean = [];
        foreach ($values as $locale => $words) {
            if (!in_array((string) $locale, $locales, true)) {
                throw new RuntimeException("values.{$locale}: not a language of this site. Its languages: " . implode(', ', $locales) . '.');
            }
            if (!is_string($words) || mb_strlen($words) > 2000) {
                throw new RuntimeException("values.{$locale}: the words, as text or short HTML (strong, em, a, br), 2000 characters at most.");
            }
            $clean[(string) $locale] = $words;
        }

        $made = $db->one('SELECT id FROM snippets WHERE name = ?', [$name]) === null;
        if ($made) {
            $problem = Snippets::nameProblem($db, $name);
            if ($problem !== null) {
                throw new RuntimeException($problem . ' A name is lower case letters, digits and hyphens.');
            }
        }
        Snippets::save($db, $name, $clean);
        $id = (int) ($db->one('SELECT MIN(id) AS id FROM snippets WHERE name = ?', [$name])['id'] ?? 0);
        Activity::record($db, 'snippet', $made ? 'ai_created' : 'ai_saved', $id, $name);
        PageCache::clear();

        return [
            'snippet' => ['name' => $name, 'tag' => '{{snippet:' . $name . '}}', 'values' => Snippets::all($db)[$name] ?? [], 'made' => $made],
            'shown' => 'on the site now, wherever a page names it',
        ];
    }

    private function db(): Db
    {
        return $this->container->get('db');
    }
}
