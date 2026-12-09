<?php

use App\Core\Router;
use App\Modules\Admin\ActivityController;
use App\Modules\Admin\ThemeController;
use App\Modules\Admin\DashboardController;
use App\Modules\Admin\RequireAdmin;
use App\Modules\Admin\SearchController;
use App\Modules\Auth\AccountController;
use App\Modules\Auth\AuthController;
use App\Modules\Auth\ForgotController;
use App\Modules\Auth\TwoFactorController;
use App\Modules\Appearance\AppearanceController;
use App\Modules\Appearance\AppearancePreview;
use App\Modules\Backup\BackupsController;
use App\Modules\Design\Design;
use App\Modules\Forms\FormsController;
use App\Modules\Forms\FormSubmitController;
use App\Modules\Forms\MessagesController;
use App\Modules\Languages\LanguagesController;
use App\Modules\Mailer\MailController;
use App\Modules\Media\MediaBulkController;
use App\Modules\Media\MediaController;
use App\Modules\Media\MediaCropController;
use App\Modules\Media\MediaPickController;
use App\Modules\Media\MediaItemController;
use App\Modules\Media\MediaRemakeController;
use App\Modules\Menus\MenusController;
use App\Modules\Menus\NavigationController;
use App\Modules\Pages\PageBuilderApi;
use App\Modules\Pages\PageBuilderController;
use App\Modules\Pages\PageController;
use App\Modules\Pages\PageDraftController;
use App\Modules\Pages\PageEditorController;
use App\Modules\Pages\PagesBulkController;
use App\Modules\Pages\PagesController;
use App\Modules\Pages\PatternController;
use App\Modules\Pages\Slug;
use App\Modules\Pages\TranslationController;
use App\Modules\Redirects\RedirectsController;
use App\Modules\Snippets\Snippets;
use App\Modules\Snippets\SnippetsController;
use App\Modules\Settings\CacheController;
use App\Modules\Settings\LogoController;
use App\Modules\Settings\SettingsController;
use App\Modules\Stats\StatsController;
use App\Modules\Stats\StatsDataController;
use App\Modules\Stats\StatsSettingsController;
use App\Modules\Update\Maintenance;
use App\Modules\Update\MaintenanceController;
use App\Modules\Update\UpdateController;
use App\Modules\Update\UpdatesController;
use App\Support\PageCache;

/*
 * EVERY ROUTE (SPEC §5.1), registered on the router app/bootstrap.php makes, in the order they
 * must be matched. Split from bootstrap.php (PLAN.md D-306), which had grown past the 500 lines
 * a file may have; the seam is the one already there, the router's own table.
 */
return static function (Router $router): void {
    // Admin routes never carry a locale prefix (SPEC §5.1). They are registered before
    // the page route, whose variable pattern would otherwise shadow them.
    $requireAdmin = [[RequireAdmin::class, 'handle']];
    $router->get('/admin/login', [AuthController::class, 'showLogin']);
    // A forgotten password (D-132): a link by email, good for an hour and once.
    $router->get('/admin/forgot', [ForgotController::class, 'show']);
    $router->post('/admin/forgot', [ForgotController::class, 'send']);
    $router->get('/admin/reset/{token:[0-9a-f]{64}}', [ForgotController::class, 'showReset']);
    $router->post('/admin/reset/{token:[0-9a-f]{64}}', [ForgotController::class, 'reset']);
    $router->post('/admin/login', [AuthController::class, 'login']);
    // The second step of logging in, when two-step login is on (D-050).
    $router->get('/admin/login/code', [AuthController::class, 'showCode']);
    $router->post('/admin/login/code', [AuthController::class, 'code']);
    $router->post('/admin/logout', [AuthController::class, 'logout'], $requireAdmin);
    $router->get('/admin', [DashboardController::class, 'index'], $requireAdmin);
    // The only route that applies a migration, and the only admin screen the update gate
    // lets through while one is pending (D-019).
    $router->get('/admin/update', [UpdateController::class, 'show'], $requireAdmin);
    $router->post('/admin/update', [UpdateController::class, 'run'], $requireAdmin);
    // A new version of Boxlet (D-140): from GitHub when asked, or from a ZIP, after a backup.
    $router->get('/admin/updates', [UpdatesController::class, 'index'], $requireAdmin);
    $router->post('/admin/updates/check', [UpdatesController::class, 'check'], $requireAdmin);
    $router->post('/admin/updates/github', [UpdatesController::class, 'github'], $requireAdmin);
    $router->post('/admin/updates/upload', [UpdatesController::class, 'upload'], $requireAdmin);
    $router->post('/admin/updates/step', [UpdatesController::class, 'step'], $requireAdmin);
    $router->post('/admin/updates/roll-back', [UpdatesController::class, 'rollBack'], $requireAdmin);
    // Maintenance mode (D-021). The GET is where the bar's link goes; it only brings the
    // owner back to the dashboard, because switching off is a POST with a token.
    $router->get('/admin/maintenance', [MaintenanceController::class, 'show'], $requireAdmin);
    $router->post('/admin/maintenance', [MaintenanceController::class, 'toggle'], $requireAdmin);
    $router->get('/admin/pages', [PagesController::class, 'index'], $requireAdmin);
    $router->get('/admin/pages/new', [PagesController::class, 'create'], $requireAdmin);
    $router->post('/admin/pages', [PagesController::class, 'store'], $requireAdmin);
    // The visual editor is the page editor; the plain form stays reachable as the
    // fallback for a browser without JavaScript or a canvas that will not load.
    $router->get('/admin/pages/{id:\d+}', [PageBuilderController::class, 'edit'], $requireAdmin);
    $router->get('/admin/pages/{id:\d+}/canvas', [PageBuilderController::class, 'canvas'], $requireAdmin);
    // The page's draft as one JSON document: what the builder autosaves and reads (D-173).
    $router->get('/admin/pages/{id:\d+}/draft', [PageDraftController::class, 'show'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/draft', [PageDraftController::class, 'save'], $requireAdmin);
    // The builder's own (D-175): publish, discard and restore as JSON, the draft as a page,
    // and what the server draws and cleans for the document the browser holds.
    $router->post('/admin/pages/{id:\d+}/publish', [PageDraftController::class, 'publish'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/discard', [PageDraftController::class, 'discard'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/restore', [PageDraftController::class, 'restore'], $requireAdmin);
    $router->get('/admin/pages/{id:\d+}/preview', [PageDraftController::class, 'preview'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/render', [PageBuilderApi::class, 'render'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/inspect', [PageBuilderApi::class, 'inspect'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/fields', [PageBuilderApi::class, 'fields'], $requireAdmin);
    $router->get('/admin/patterns', [PatternController::class, 'show'], $requireAdmin);
    $router->post('/admin/patterns', [PatternController::class, 'store'], $requireAdmin);
    $router->get('/admin/pages/{id:\d+}/form', [PageEditorController::class, 'edit'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}', [PageEditorController::class, 'update'], $requireAdmin);
    $router->post('/admin/pages/order', [PagesController::class, 'reorder'], $requireAdmin);
    // Under another page, or out of one (D-133): → and ←, the drag, and Undo.
    $router->post('/admin/pages/{id:\d+}/place', [PagesController::class, 'place'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/status', [PagesController::class, 'status'], $requireAdmin);
    // A page's version in another language, made as a draft copy (D-043).
    $router->post('/admin/pages/{id:\d+}/translate', [TranslationController::class, 'create'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/blocks/{block:\d+}/current', [TranslationController::class, 'current'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/delete', [PagesController::class, 'delete'], $requireAdmin);
    // The pages ticked in the list, deleted together (D-218).
    $router->post('/admin/pages/delete', [PagesBulkController::class, 'delete'], $requireAdmin);
    $router->post('/admin/pages/copy', [PagesBulkController::class, 'copy'], $requireAdmin);
    $router->post('/admin/pages/publish', [PagesBulkController::class, 'publish'], $requireAdmin);
    $router->post('/admin/pages/unpublish', [PagesBulkController::class, 'unpublish'], $requireAdmin);

    // Pictures (SPEC §5.5). The generated variants live under /m/ and are served from
    // disk by the web server; no route here ever answers for one.
    $router->get('/admin/media', [MediaController::class, 'index'], $requireAdmin);
    $router->post('/admin/media', [\App\Modules\Media\MediaStoreController::class, 'store'], $requireAdmin);
    // The media browser a picture field opens (D-145): a page of cards, and an upload from
    // inside the editor, cropped on the way in if asked.
    $router->get('/admin/media/pick', [MediaPickController::class, 'index'], $requireAdmin);
    $router->post('/admin/media/pick', [MediaPickController::class, 'store'], $requireAdmin);
    $router->post('/admin/media/pick/{id:\d+}/finish', [MediaPickController::class, 'finish'], $requireAdmin);
    // An Embed block's cover, taken from the video it shows (D-147).
    $router->post('/admin/media/pick/poster', [MediaPickController::class, 'poster'], $requireAdmin);
    // Making every picture's sizes again, a step per request (D-048).
    $router->post('/admin/media/remake', [MediaRemakeController::class, 'start'], $requireAdmin);
    $router->post('/admin/media/remake/step', [MediaRemakeController::class, 'step'], $requireAdmin);
    $router->get('/admin/media/{id:\d+}', [MediaItemController::class, 'show'], $requireAdmin);
    $router->post('/admin/media/{id:\d+}', [MediaItemController::class, 'save'], $requireAdmin);
    $router->post('/admin/media/{id:\d+}/crop', [MediaCropController::class, 'crop'], $requireAdmin);
    $router->post('/admin/media/{id:\d+}/focal', [MediaItemController::class, 'focal'], $requireAdmin);
    $router->post('/admin/media/{id:\d+}/replace', [MediaItemController::class, 'replace'], $requireAdmin);
    $router->post('/admin/media/{id:\d+}/delete', [MediaItemController::class, 'delete'], $requireAdmin);
    // The pictures and files ticked in the list, deleted together (D-218).
    $router->post('/admin/media/delete', [MediaBulkController::class, 'delete'], $requireAdmin);
    $router->post('/admin/media/{id:\d+}/finish', [\App\Modules\Media\MediaStoreController::class, 'finish'], $requireAdmin);

    // Menus (D-028, resolving O-7). One ordering route takes both paths, D-011: a drag
    // posts a whole sibling order, a button posts one move.
    $router->get('/admin/navigation', [NavigationController::class, 'show'], $requireAdmin);
    $router->get('/admin/navigation/header-footer', [NavigationController::class, 'chrome'], $requireAdmin);
    $router->post('/admin/navigation', [NavigationController::class, 'save'], $requireAdmin);
    $router->post('/admin/navigation/match', [NavigationController::class, 'match'], $requireAdmin);
    $router->get('/admin/menus', [MenusController::class, 'index'], $requireAdmin);
    $router->post('/admin/menus', [MenusController::class, 'store'], $requireAdmin);
    $router->get('/admin/menus/{id:\d+}', [MenusController::class, 'edit'], $requireAdmin);
    $router->post('/admin/menus/{id:\d+}/rename', [MenusController::class, 'rename'], $requireAdmin);
    $router->post('/admin/menus/{id:\d+}/delete', [MenusController::class, 'delete'], $requireAdmin);
    $router->post('/admin/menus/{id:\d+}/items', [MenusController::class, 'addItem'], $requireAdmin);
    $router->post('/admin/menus/{id:\d+}/items/{item:\d+}', [MenusController::class, 'updateItem'], $requireAdmin);
    $router->post('/admin/menus/{id:\d+}/items/{item:\d+}/delete', [MenusController::class, 'deleteItem'], $requireAdmin);
    $router->post('/admin/menus/{id:\d+}/order', [MenusController::class, 'order'], $requireAdmin);

    // Redirects (D-129): the owner's rules for old addresses, and the ones Boxlet kept.
    $router->get('/admin/redirects', [RedirectsController::class, 'index'], $requireAdmin);
    $router->post('/admin/redirects', [RedirectsController::class, 'store'], $requireAdmin);
    $router->post('/admin/redirects/{id:\d+}/delete', [RedirectsController::class, 'delete'], $requireAdmin);
    // The owner's scripts and the cookies they set (O-73).
    $router->get('/admin/scripts', [\App\Modules\Scripts\ScriptsController::class, 'index'], $requireAdmin);
    $router->post('/admin/scripts', [\App\Modules\Scripts\ScriptsController::class, 'store'], $requireAdmin);
    $router->get('/admin/scripts/{id:\d+}', [\App\Modules\Scripts\ScriptsController::class, 'edit'], $requireAdmin);
    $router->post('/admin/scripts/{id:\d+}', [\App\Modules\Scripts\ScriptsController::class, 'update'], $requireAdmin);
    $router->post('/admin/scripts/{id:\d+}/delete', [\App\Modules\Scripts\ScriptsController::class, 'delete'], $requireAdmin);

    // Snippets (D-201): a few words per language, placed in rich text as {{snippet:name}}.
    $snippetName = '{name:' . Snippets::NAME . '}';
    $router->get('/admin/snippets', [SnippetsController::class, 'index'], $requireAdmin);
    $router->post('/admin/snippets', [SnippetsController::class, 'store'], $requireAdmin);
    $router->post('/admin/snippets/' . $snippetName, [SnippetsController::class, 'update'], $requireAdmin);
    $router->post('/admin/snippets/' . $snippetName . '/delete', [SnippetsController::class, 'delete'], $requireAdmin);

    // Backups (D-139): made and restored in steps, downloaded, deleted. The name is a
    // backup's own (Backups::validName), checked again by everything it reaches.
    $backupName = '{name:\d{4}-\d{2}-\d{2}-\d{6}-(?:manual|update|restore)}';
    $router->get('/admin/backups', [BackupsController::class, 'index'], $requireAdmin);
    $router->post('/admin/backups', [BackupsController::class, 'start'], $requireAdmin);
    $router->post('/admin/backups/step', [BackupsController::class, 'step'], $requireAdmin);
    $router->get('/admin/backups/' . $backupName . '/download', [BackupsController::class, 'download'], $requireAdmin);
    $router->get('/admin/backups/' . $backupName . '/restore', [BackupsController::class, 'confirm'], $requireAdmin);
    $router->post('/admin/backups/' . $backupName . '/restore', [BackupsController::class, 'restore'], $requireAdmin);
    $router->post('/admin/backups/' . $backupName . '/delete', [BackupsController::class, 'delete'], $requireAdmin);

    // Forms (D-046): the list, a new one, and its edit screen, where every button saves.
    $router->get('/admin/forms', [FormsController::class, 'index'], $requireAdmin);
    $router->post('/admin/forms', [FormsController::class, 'store'], $requireAdmin);
    $router->get('/admin/forms/{id:\d+}', [FormsController::class, 'edit'], $requireAdmin);
    $router->post('/admin/forms/{id:\d+}', [FormsController::class, 'update'], $requireAdmin);
    $router->post('/admin/forms/{id:\d+}/delete', [FormsController::class, 'delete'], $requireAdmin);
    $router->post('/admin/forms/{id:\d+}/webhook-test', [FormsController::class, 'testWebhook'], $requireAdmin);
    $router->post('/admin/forms/{id:\d+}/messages/{message:\d+}/resend', [MessagesController::class, 'resend'], $requireAdmin);
    $router->get('/admin/forms/{id:\d+}/messages', [MessagesController::class, 'index'], $requireAdmin);
    $router->get('/admin/forms/{id:\d+}/messages/{message:\d+}', [MessagesController::class, 'show'], $requireAdmin);
    $router->post('/admin/forms/{id:\d+}/messages/{message:\d+}/delete', [MessagesController::class, 'delete'], $requireAdmin);
    $router->get('/admin/forms/{id:\d+}/export', [MessagesController::class, 'export'], $requireAdmin);

    // Site settings (D-028): the one screen that edits what the installer wrote, plus the
    // maintenance message and its switch, which moved off the dashboard.
    // Search across the admin (D-052): the screen, and the ⌘K palette's fragment of it.
    $router->get('/admin/search', [SearchController::class, 'index'], $requireAdmin);
    // The activity log in full (D-052); the Overview shows its start.
    $router->get('/admin/activity', [ActivityController::class, 'index'], $requireAdmin);
    // Light, dark or the machine's own (D-054): the switch in the strip posts here.
    $router->post('/admin/theme', [ThemeController::class, 'save'], $requireAdmin);
    $router->get('/admin/settings', [SettingsController::class, 'show'], $requireAdmin);
    // Settings in tabs (D-294), each its own address: General above, these beside it, and AI in three.
    $router->get('/admin/settings/{tab:maintenance|languages|mail|forms|account}', [SettingsController::class, 'tab'], $requireAdmin);
    $router->get('/admin/settings/ai', [SettingsController::class, 'ai'], $requireAdmin);
    $router->get('/admin/settings/ai/{sub:access|search}', [SettingsController::class, 'ai'], $requireAdmin);
    $router->post('/admin/settings', [SettingsController::class, 'save'], $requireAdmin);
    $router->post('/admin/settings/maintenance-message', [SettingsController::class, 'saveMessage'], $requireAdmin);
    $router->post('/admin/settings/cache', [CacheController::class, 'save'], $requireAdmin);
    $router->post('/admin/settings/forms', [\App\Modules\Forms\TurnstileController::class, 'save'], $requireAdmin);
    // Not under /admin/settings: /admin/cache is a POST that leaves the other kept pages (PageCache::NOT_CHANGES).
    $router->post('/admin/cache/forget', [CacheController::class, 'forget'], $requireAdmin);
    $router->post('/admin/settings/llms', [\App\Modules\Settings\LlmsController::class, 'save'], $requireAdmin);
    // An SVG logo, cleaned on upload (D-142).
    $router->post('/admin/settings/logo-svg', [LogoController::class, 'save'], $requireAdmin);
    // Mail (D-045): how the site sends, and a test message to prove it does.
    $router->post('/admin/settings/mail', [MailController::class, 'save'], $requireAdmin);
    $router->post('/admin/settings/mail/test', [MailController::class, 'test'], $requireAdmin);
    // AI translation (D-248): its panel, the screen that runs it, and Translate again on a block.
    $router->post('/admin/settings/ai', [\App\Modules\Ai\AiController::class, 'save'], $requireAdmin);
    $router->post('/admin/settings/ai/test', [\App\Modules\Ai\AiController::class, 'test'], $requireAdmin);
    // AI access over MCP (O-78): its keys, and whether an AI client may publish.
    $router->post('/admin/settings/mcp/keys', [\App\Modules\Mcp\McpSettingsController::class, 'create'], $requireAdmin);
    $router->post('/admin/settings/mcp/keys/{id:\d+}/revoke', [\App\Modules\Mcp\McpSettingsController::class, 'revoke'], $requireAdmin);
    $router->post('/admin/settings/mcp/keys/{id:\d+}/remove', [\App\Modules\Mcp\McpSettingsController::class, 'remove'], $requireAdmin);
    $router->get('/admin/translate', [\App\Modules\Ai\AiController::class, 'progress'], $requireAdmin);
    $router->post('/admin/translate/step', [\App\Modules\Ai\AiController::class, 'step'], $requireAdmin);
    $router->post('/admin/translate/retry', [\App\Modules\Ai\AiController::class, 'retry'], $requireAdmin);
    $router->post('/admin/translate/stop', [\App\Modules\Ai\AiController::class, 'stop'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/blocks/{block:\d+}/ai', [\App\Modules\Ai\AiController::class, 'block'], $requireAdmin);
    $router->post('/admin/pages/{id:\d+}/ai', [\App\Modules\Ai\AiController::class, 'page'], $requireAdmin);
    // Two-step login (D-050): set up, confirm, new recovery codes, off.
    // Your login (D-132): the admin's own email and password, each behind the current one.
    $router->post('/admin/account/email', [AccountController::class, 'email'], $requireAdmin);
    $router->post('/admin/account/password', [AccountController::class, 'password'], $requireAdmin);
    $router->get('/admin/two-step', [TwoFactorController::class, 'setup'], $requireAdmin);
    $router->post('/admin/two-step', [TwoFactorController::class, 'confirm'], $requireAdmin);
    $router->post('/admin/two-step/codes', [TwoFactorController::class, 'renew'], $requireAdmin);
    $router->post('/admin/two-step/off', [TwoFactorController::class, 'off'], $requireAdmin);
    // Visit statistics (D-051): the screen, the Settings panel's settings, and deleting
    // every count.
    $router->get('/admin/statistics', [StatsController::class, 'index'], $requireAdmin);
    // Its Settings tab (D-294), moved here from the Settings screen; their saves keep their addresses.
    $router->get('/admin/statistics/settings', [StatsSettingsController::class, 'show'], $requireAdmin);
    // Taking the counts out and putting them back (O-20).
    $router->get('/admin/statistics/export', [StatsDataController::class, 'export'], $requireAdmin);
    $router->post('/admin/settings/statistics', [StatsSettingsController::class, 'save'], $requireAdmin);
    $router->post('/admin/settings/statistics/erase', [StatsSettingsController::class, 'erase'], $requireAdmin);
    $router->post('/admin/settings/statistics/countries', [StatsSettingsController::class, 'geoDownload'], $requireAdmin);
    $router->post('/admin/settings/statistics/countries/upload', [StatsSettingsController::class, 'geoUpload'], $requireAdmin);
    // The city database, which comes down in pieces (D-055): begin, carry on, give up.
    $router->post('/admin/settings/statistics/cities', [StatsSettingsController::class, 'cityStart'], $requireAdmin);
    $router->post('/admin/settings/statistics/cities/step', [StatsSettingsController::class, 'cityStep'], $requireAdmin);
    $router->post('/admin/settings/statistics/cities/cancel', [StatsSettingsController::class, 'cityCancel'], $requireAdmin);
    // The site's languages (D-043), a panel on the Settings screen with its own forms. A
    // code is two letters, the ISO 639-1 list the installer offers.
    $router->post('/admin/languages', [LanguagesController::class, 'add'], $requireAdmin);
    $router->post('/admin/languages/{code:[a-z]{2}}/enabled', [LanguagesController::class, 'enabled'], $requireAdmin);
    $router->post('/admin/languages/{code:[a-z]{2}}/move', [LanguagesController::class, 'move'], $requireAdmin);
    $router->post('/admin/languages/{code:[a-z]{2}}/delete', [LanguagesController::class, 'remove'], $requireAdmin);

    // HOW THE SITE LOOKS, ON ONE SCREEN (D-059): the character, the ten decisions, the
    // header and the footer, with a picture of all of it. Design and Header & footer were
    // one screen cut in half — one had the choices and no picture, the other a picture that
    // deliberately drew no chrome.
    $router->get('/admin/appearance', [AppearanceController::class, 'show'], $requireAdmin);
    $router->post('/admin/appearance', [AppearanceController::class, 'save'], $requireAdmin);
    $router->get('/admin/appearance/preview', [AppearancePreview::class, 'page'], $requireAdmin);
    $router->get('/admin/appearance/stylesheet', [AppearancePreview::class, 'stylesheet'], $requireAdmin);
    $router->get('/admin/appearance/check', [AppearancePreview::class, 'check'], $requireAdmin);
    // The design set format's schema (D-152): JSON, at an address without an extension.
    $router->get('/admin/appearance/schema', [\App\Modules\Appearance\DesignTransferController::class, 'schema'], $requireAdmin);
    // A design as a file, out and in (D-152); every address without an extension.
    $router->get('/admin/appearance/export/character/{id:[a-z0-9][a-z0-9-]{0,31}}', [\App\Modules\Appearance\DesignTransferController::class, 'exportCharacter'], $requireAdmin);
    $router->get('/admin/appearance/export/library/{id:\d+}', [\App\Modules\Appearance\DesignTransferController::class, 'exportLibrary'], $requireAdmin);
    $router->post('/admin/appearance/import', [\App\Modules\Appearance\DesignTransferController::class, 'import'], $requireAdmin);
    $router->post('/admin/appearance/import/add', [\App\Modules\Appearance\DesignTransferController::class, 'add'], $requireAdmin);
    // The sets Boxlet ships to add as characters (D-195), each one by its file's id.
    $router->get('/admin/appearance/browse', [\App\Modules\Appearance\SetLibraryController::class, 'browse'], $requireAdmin);
    $router->post('/admin/appearance/browse/{id:' . \App\Modules\Design\SetLibrary::ID . '}', [\App\Modules\Appearance\SetLibraryController::class, 'add'], $requireAdmin);
    // The six typefaces, for the cards that choose between them (D-065).
    $router->get('/admin/appearance/typefaces', [AppearancePreview::class, 'typefaces'], $requireAdmin);

    // Pages: the home page of a locale has the empty slug. A page under a parent is
    // addressed by the slugs above it too, /usluge/web-dizajn (D-129); the last one finds it.
    // A visitor sending a form (D-046). Unprefixed: the form knows its own language.
    $router->visitorPost('/form/{id:\d+}', [FormSubmitController::class, 'submit']);
    // An AI client's calls (O-78): no session, guarded by its key, its Origin and its limit.
    $router->visitorPost('/mcp', [\App\Modules\Mcp\McpController::class, 'handle']);
    $router->get('/mcp', [\App\Modules\Mcp\McpController::class, 'refuse']);
    // One picture from the owner's computer, to the address start_upload made (D-303): guarded
    // by that one-time token, its key and its limit, as /mcp is by the key.
    $router->visitorPost('/mcp/upload/{token:bxu_[0-9a-f]{48}}', [\App\Modules\Mcp\McpUploadController::class, 'store']);
    // The sitemap for a host where public/sitemap.xml cannot be written (D-049).
    // A file from the library, to save (D-126). Registered before the pages, whose nested
    // addresses (D-129) would otherwise be able to claim /download/{id}/{name}; 'download'
    // is a system word no page may take as its slug.
    $router->get('/download/{id:\d+}/{name:[^/]+}', [\App\Modules\Media\DownloadController::class, 'download']);
    $router->get('/sitemap', [PageController::class, 'sitemap']);
    $router->get('/', [PageController::class, 'show']);
    // Never under a system word: /admin/anything that no admin route answers stays the
    // admin's 404, and a POST to it is not turned into "method not allowed" by this route.
    $system = implode('|', array_map(static fn (string $word): string => preg_quote($word, '~'), Slug::SYSTEM));
    $router->get('/{slug:(?!(?:' . $system . ')(?:/|$))[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*}', [PageController::class, 'show']);
    $router->setNotFound([PageController::class, 'notFound']);
};
