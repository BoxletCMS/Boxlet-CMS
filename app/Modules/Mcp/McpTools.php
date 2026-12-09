<?php

namespace App\Modules\Mcp;

use App\Core\Container;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * WHAT AN AI CLIENT MAY DO (PLAN.md O-78; the owner, 2026-10-23: "popis je ok", a design set kept
 * and never applied, "po tvojoj preporuki").
 *
 * Reading: the site, its pages and each page's document, the block types, the pictures, the
 * design and the design set format, the menus, header and footer, and the snippets (D-306). Writing, with a key that writes: a new page, a page's
 * document saved as its DRAFT, a picture fetched into the library or sent from the client's own
 * computer, a design set kept for the owner to try. With a key that publishes: a page published,
 * and the menus, the header's menu and button and the footer changed (D-303), and snippets made
 * or changed (D-306), none of which has a draft. A menu saved again has its items replaced; nothing else is deleted.
 *
 * The tools a key may use are the ones listed to it (the protocol lets the list follow the
 * credentials), so a model is never offered what it would be refused.
 *
 * A tool that cannot do what it was asked says why in its result (isError), in words a model can
 * correct itself from; the protocol's own errors are McpServer's.
 *
 * @phpstan-import-type Key from McpKeys
 */
final class McpTools
{
    private const EMPTY = ['type' => 'object', 'additionalProperties' => false];
    private const DOCUMENT = 'Sections and blocks as get_page gives them. sections: [{key, id, layout, stack, style}], blocks: '
        . '[{key, id, type, content, layout, options, style, section, column}]. Keep key and id of what exists; a new section has '
        . 'key m1, m2…, a new block n1, n2… and no id. A block names its section by key and its column from 0. Content follows '
        . 'list_block_types. A section or block left out of the document is removed from the draft.';

    public function __construct(private readonly Container $container)
    {
    }

    /**
     * The tools this key may use, in a fixed order.
     *
     * @param Key $key
     * @return list<array<string, mixed>>
     */
    public function definitions(array $key): array
    {
        $read = ['readOnlyHint' => true, 'openWorldHint' => false];
        $write = ['readOnlyHint' => false, 'destructiveHint' => false, 'openWorldHint' => false];
        $tools = [
            self::tool('get_site', 'The site', 'The site: its name, languages (the main one first), design character, counts, what this key may do.', self::EMPTY, $read),
            self::tool('list_pages', 'Pages', 'Every page, or one language\'s: id, language, title, address, published or not, parent, whether it has a draft.', ['type' => 'object', 'properties' => ['locale' => ['type' => 'string', 'description' => 'A language code from get_site']], 'additionalProperties' => false], $read),
            self::tool('get_page', 'One page', 'One page as a document, its draft where it has one (version > 0), else the page as published. Edit this and give it to update_page.', self::object(['id' => ['type' => 'integer']], ['id']), $read),
            self::tool('list_block_types', 'Block types', 'Every block type: its fields (text, textarea, richtext as HTML, media as a picture id, link as {label, url} where url may be page:ID, select with its options, repeater with its item fields), layouts and options; and the section layouts and styles.', self::EMPTY, $read),
            self::tool('list_media', 'Pictures and files', 'The library, newest first: id, kind, file name, size in pixels, the alt text in each language, the picture\'s address.', ['type' => 'object', 'properties' => ['search' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200]], 'additionalProperties' => false], $read),
            self::tool('get_design', 'The design', 'The design the site is published with, as a boxlet-design-set file; the characters it could start from; and the designs saved in its library, by_ai for one an AI client kept.', self::EMPTY, $read),
            self::tool('get_design_set_schema', 'Design set format', 'The JSON Schema of a boxlet-design-set file: every key a design may hold and every value it may take.', self::EMPTY, $read),
            // D-303: menus, the header's menu and button, the footer.
            // D-306: the snippets, as the owner's Snippets screen lists them.
            self::tool('get_snippets', 'Snippets', 'Every snippet: its name, the tag that places it in a page\'s rich text ({{snippet:name}}) and its words in each language.', self::EMPTY, $read),
            self::tool('get_navigation', 'Menus, header and footer', 'Every language\'s menus with their items (label, page_id or url, one level of children); the menu the header shows and each footer column\'s; per language the header\'s button and the footer\'s columns and small print.', self::EMPTY, $read),
        ];
        if ($key['can_write']) {
            $document = ['sections' => ['type' => 'array', 'items' => ['type' => 'object']], 'blocks' => ['type' => 'array', 'items' => ['type' => 'object']]];
            array_push(
                $tools,
                self::tool('create_page', 'New page', 'A new page in the site\'s MAIN language, unpublished, its blocks saved as its draft. A page in another language is made only by translate_pages. ' . self::DOCUMENT, self::object(['locale' => ['type' => 'string'], 'title' => ['type' => 'string'], 'slug' => ['type' => 'string', 'description' => 'The address; made from the title when left out'], 'parent_id' => ['type' => 'integer']] + $document, ['locale', 'title']), $write),
                self::tool('update_page', 'Change a page', 'Saves the whole document as the page\'s draft; the published page is unchanged until the owner publishes. Problems a field has are listed in the answer. ' . self::DOCUMENT, self::object(['id' => ['type' => 'integer'], 'version' => ['type' => 'integer', 'description' => 'get_page\'s version, so a change made meanwhile is not written over'], 'title' => ['type' => 'string']] + $document, ['id', 'sections', 'blocks']), $write),
                self::tool('start_upload', 'Upload a picture from this computer', 'An address to send ONE picture file (JPEG, PNG, WebP, GIF, AVIF) from the computer you run on, with the command that sends it: run the command in your shell; its answer is the picture as list_media gives it. The address works once, for ' . McpUploads::MINUTES . ' minutes. Call again for each further picture.', self::object(['filename' => ['type' => 'string', 'description' => 'The file\'s name, for the library'], 'alt' => ['type' => 'string', 'description' => 'What the picture shows, for people who cannot see it'], 'locale' => ['type' => 'string', 'description' => 'The alt text\'s language; the main one when left out']], ['filename']), $write),
                self::tool('add_media_from_url', 'Add a picture', 'Fetches a picture (JPEG, PNG, WebP, GIF, AVIF) from a public https address into the library, its sizes made as for an upload. The same picture twice is kept once.', self::object(['url' => ['type' => 'string'], 'alt' => ['type' => 'string', 'description' => 'What the picture shows, for people who cannot see it'], 'locale' => ['type' => 'string', 'description' => 'The alt text\'s language; the main one when left out']], ['url']), $write),
                // D-299: the site's own translation, as the owner's Copy into language with AI.
                self::tool('translate_pages', 'Translate pages', 'THE WAY TO TRANSLATE ON THIS SITE. Copies each page into the language as its linked translation (its forms and its place in the menus go with it) and queues it for Boxlet\'s own AI translation, with the owner\'s API key; a page with a translation there already is translated again from its original. The translations are drafts for the owner to review. Then call translation_progress until pending is 0. Never translate by writing pages with create_page: they would not be linked as translations.', self::object(['pages' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'description' => 'Ids of the pages to translate, from list_pages'], 'locale' => ['type' => 'string', 'description' => 'The language to translate into, a code from get_site']], ['pages', 'locale']), $write),
                self::tool('translation_progress', 'Translation progress', 'Translates the waiting parts of what translate_pages queued, as many as fit in about twenty seconds, and says how far it is: done, failed and pending parts, and each page. Call again while pending is more than 0. When it stops with a sentence (no API key, no credit), tell the owner.', self::EMPTY, $write),
                self::tool('create_design_set', 'Keep a design set', 'Checks a boxlet-design-set file as an import is checked and keeps it: as a character when it has a composition, else as a saved design. Never applied to the site: the owner tries it in Appearance; the answer says where. A saved design is kept under its name, so the same name again writes over it rather than adding a second; a character always gets an id of its own, so sending one again adds another. get_design lists both.', self::object(['set' => ['type' => 'object']], ['set']), $write),
            );
            if ($key['can_publish']) {
                $item = ['type' => 'object', 'properties' => ['label' => ['type' => 'string', 'description' => 'Left out for a page: its title'], 'page_id' => ['type' => 'integer', 'description' => 'A page of the menu\'s language, from list_pages'], 'url' => ['type' => 'string', 'description' => 'https, mailto:, tel: or a path, when not a page']]];
                // Neither has a draft: saved is shown. Allowed only where a key publishes (D-303).
                $tools[] = self::tool('save_menu', 'Make or change a menu', 'Makes the menu of this name in this language, or REPLACES all of its items with the ones given, in order; one level of children. Shown at once wherever the header or a footer column shows a menu of that name; set_header_footer puts it there.', self::object(['locale' => ['type' => 'string'], 'name' => ['type' => 'string'], 'items' => ['type' => 'array', 'items' => $item + ['properties' => $item['properties'] + ['children' => ['type' => 'array', 'items' => $item]]]]], ['locale', 'name', 'items']), ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false]);
                $tools[] = self::tool('set_header_footer', 'Header menu, button and footer', 'Changes only what is given, shown at once. header_menu and footer_menus are the same in every language; the button, footer_columns and small_print are the language\'s given as locale. Footer text is short HTML: p, a, strong, em, br. The header\'s layout and look are Appearance\'s, not here.', ['type' => 'object', 'properties' => [
                    'header_menu' => ['type' => 'string', 'description' => 'A menu\'s name, or empty for none'],
                    'footer_menus' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'string'], 'description' => 'Per column: header, none, or a menu\'s name'],
                    'locale' => ['type' => 'string'],
                    'button' => ['type' => 'object', 'properties' => ['label' => ['type' => 'string'], 'page_id' => ['type' => 'integer'], 'url' => ['type' => 'string']], 'description' => 'Empty label: no button'],
                    'footer_columns' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string'], 'text' => ['type' => 'string']]]],
                    'small_print' => ['type' => 'string'],
                ], 'additionalProperties' => false], ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false]);
                $tools[] = self::tool('save_snippet', 'Make or change a snippet', 'Makes the snippet of this name, or changes its words in the languages given; the others keep theirs. Shown at once on every page whose rich text has its tag. A name is lower case letters, digits and hyphens, and never changes. Words are short inline HTML: strong, em, a, br.', self::object(['name' => ['type' => 'string'], 'values' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Language code => words']], ['name', 'values']), ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false]);
                $tools[] = self::tool('publish_page', 'Publish a page', 'Publishes the page\'s draft, or the page as it is. Allowed by the owner for this key.', self::object(['id' => ['type' => 'integer']], ['id']), ['readOnlyHint' => false, 'destructiveHint' => true, 'openWorldHint' => false]);
            }
        }

        return $tools;
    }

    /**
     * @param Key $key
     */
    public function offers(string $name, array $key): bool
    {
        return in_array($name, array_column($this->definitions($key), 'name'), true);
    }

    /**
     * The tool's result: its data as JSON text and as structured content, or why it could not.
     *
     * @param array<mixed> $arguments
     * @param Key $key
     * @return array<string, mixed>
     */
    public function call(string $name, array $arguments, array $key): array
    {
        $pages = new McpPages($this->container);
        $site = new McpSite($this->container);
        try {
            $data = match ($name) {
                'get_site' => $site->site($key),
                // A list is given inside an object: a result's structured content is an object in
                // the legacy revisions, and the SDKs drop anything else.
                'list_pages' => ['pages' => $pages->all(self::text($arguments, 'locale'))],
                'get_page' => $pages->one(self::integer($arguments, 'id')),
                'list_block_types' => $pages->blockTypes(),
                'list_media' => ['media' => $site->media(self::text($arguments, 'search'), max(1, min(200, (int) ($arguments['limit'] ?? 50))))],
                'get_design' => $site->design(),
                'get_design_set_schema' => $site->designSchema(),
                'create_page' => $pages->create($arguments),
                'update_page' => $pages->update($arguments),
                'publish_page' => $pages->publish(self::integer($arguments, 'id')),
                'add_media_from_url' => $site->addPicture(self::text($arguments, 'url'), self::text($arguments, 'alt'), self::text($arguments, 'locale')),
                'create_design_set' => $site->keepDesignSet($arguments['set'] ?? null),
                'translate_pages' => (new McpTranslate($this->container))->pages($arguments),
                'get_navigation' => (new McpNavigation($this->container))->read(),
                'get_snippets' => (new McpSnippets($this->container))->read(),
                'save_snippet' => (new McpSnippets($this->container))->save($arguments),
                'save_menu' => (new McpNavigation($this->container))->saveMenu($arguments),
                'set_header_footer' => (new McpNavigation($this->container))->saveChrome($arguments),
                'start_upload' => McpUploads::offer($this->container, $key, self::text($arguments, 'filename'), self::text($arguments, 'alt'), self::text($arguments, 'locale')),
                'translation_progress' => (new McpTranslate($this->container))->progress(),
                default => throw new RuntimeException('Unknown tool: ' . $name),
            };
        } catch (PDOException $e) {
            // A PDOException is a RuntimeException too, and its words are the database's: never
            // a model's to read. Logged for the owner, as anything else unforeseen.
            error_log('Boxlet MCP ' . $name . ': ' . $e->getMessage());

            return ['content' => [['type' => 'text', 'text' => 'The site could not do this just now.']], 'isError' => true];
        } catch (RuntimeException $e) {
            return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
        } catch (Throwable $e) {
            // Logged for the owner; the model is told only that it failed here.
            error_log('Boxlet MCP ' . $name . ': ' . $e->getMessage());

            return ['content' => [['type' => 'text', 'text' => 'The site could not do this just now.']], 'isError' => true];
        }

        return [
            'content' => [['type' => 'text', 'text' => (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
            'structuredContent' => $data,
            'isError' => false,
        ];
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<string, bool> $annotations
     * @return array<string, mixed>
     */
    private static function tool(string $name, string $title, string $description, array $schema, array $annotations): array
    {
        return ['name' => $name, 'title' => $title, 'description' => $description, 'inputSchema' => $schema, 'annotations' => $annotations];
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string> $required
     * @return array<string, mixed>
     */
    private static function object(array $properties, array $required): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => $required];
    }

    /** @param array<mixed> $arguments */
    private static function text(array $arguments, string $name): string
    {
        return is_string($arguments[$name] ?? null) ? trim($arguments[$name]) : '';
    }

    /** @param array<mixed> $arguments */
    private static function integer(array $arguments, string $name): int
    {
        $value = $arguments[$name] ?? null;
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new RuntimeException("{$name} must be a whole number.");
        }

        return (int) $value;
    }
}
