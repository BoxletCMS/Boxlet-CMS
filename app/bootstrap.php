<?php

use App\Core\Blocks;
use App\Core\Config;
use App\Core\Container;
use App\Core\Db;
use App\Core\Request;
use App\Core\Router;
use App\Core\Session;
use App\Modules\Backup\Backup;
use App\Modules\Backup\Restore;
use App\Modules\Design\Design;
use App\Modules\Mailer\MailSettings;
use App\Modules\Media\EmbedPoster;
use App\Modules\Media\MediaEncoder;
use App\Modules\Media\MediaLibrary;
use App\Modules\Media\MediaRemake;
use App\Modules\Media\MediaUpload;
use App\Modules\Media\MediaVariants;
use App\Modules\Media\MediaWriter;
use App\Modules\Pages\PagePaths;
use App\Modules\Update\Maintenance;
use App\Modules\Update\Update;
use App\Modules\Update\Releases;
use App\Modules\Update\Upgrade;
use App\Support\PageCache;
use App\Support\Url;
use App\Support\Version;

/**
 * Builds the container for the current request and registers routes. Expects
 * vendor/autoload.php and .env to be loaded already. Shared by public/index.php and
 * tests/support.php, so tests dispatch exactly as production does.
 */

$root = dirname(__DIR__);
$config = new Config($root . '/config');
$storage = (string) $config->get('app.storage_path');
$cache = (string) $config->get('app.cache_path');

// Loaded eagerly: a malformed block definition must fail at boot, not at render.
$blocks = Blocks::discover($root . '/app/Blocks');

// The site's header and footer: the SAME machine over a different directory (PLAN.md
// D-030), so they inherit the design tokens and the section style layers. Two registries
// rather than one directory with a scope flag, because the page editor's library IS
// $blocks — so a header cannot be offered as page content by construction, rather than by
// a check somebody has to remember. Eager for the same reason as above.
$chrome = Blocks::discover($root . '/app/Chrome');

$request = Request::fromGlobals();
Url::configure($request->basePath, '');
Url::usePublicPath($root . '/public');
// Where visitors' pages are kept (D-053): beside the compiled stylesheet. public/index.php
// sets the same before it boots, to answer from it; this is for emptying and counting.
PageCache::use($cache);

$container = new Container();
// Every character, wherever it comes from (D-152): read once a request, when first asked.
\App\Modules\Design\Characters::use((string) $config->get('app.custom_designs_path'), fn (): Blocks => $blocks, fn (): Db => $container->get('db'));
$container->set('config', fn () => $config);
$container->set('request', fn () => $request);
$container->set('blocks', fn () => $blocks);
$container->set('chrome', fn () => $chrome);
$container->set('installed', fn () => is_file($storage . '/install.lock'));
$container->set('db', fn () => Db::fromConfig($config->get('database', [])));
$container->set('session', fn () => Session::start($storage . '/sessions', $request->https, \App\Modules\Auth\AdminLogin::IDLE));
$container->set('locales', fn (Container $c) => $c->get('db')->all(
    'SELECT code, label, is_primary FROM locales WHERE enabled = 1 ORDER BY sort, code'
));
// Updating an existing install (D-019). The SQLite path is passed in rather than read
// back out of the connection: only MySQL sites have nothing to copy.
// Fetched as ['path'] rather than by the dotted key 'database.path': a guard scrapes
// this file for ->get('...') and ->post('...') and rejects any that ends in a file
// extension, because managed nginx answers such a URL from disk and never passes the
// miss to PHP. The dotted key is not a route, but it is indistinguishable from one here.
$databasePath = (string) (($config->get('database', []))['path'] ?? '');
// Maintenance mode (D-021): a file, not a settings row, so it still works when the
// database is unavailable or mid-update.
$container->set('maintenance', fn () => new Maintenance($storage));
// How the site sends mail (D-045), built from its settings when first asked for. Tests
// replace it with one that keeps what it is given.
// The key is fetched as ['key'] rather than by the dotted 'app.key', for the reason
// $databasePath gives above: the route guard reads any get('...') ending in an extension.
// One question to the AI provider (D-248), with the owner's own key and model: Claude, over
// HTTPS. Tests replace it, so no request leaves them.
$container->set('ai_ask', fn (Container $c) => static function (string $system, string $user) use ($c): array {
    $settings = \App\Modules\Ai\AiSettings::forRequest($c->get('db'), (string) (($c->get('config')->get('app', []))['key'] ?? ''))
        ?? throw new \App\Modules\Ai\AiFailure(t('ai.error.not_ready'));

    return \App\Modules\Ai\ClaudeClient::ask($settings['key'], $settings['model'], $system, $user);
});
// The models the owner's key may use, from Anthropic (D-255). Tests replace it too.
$container->set('ai_models', fn (Container $c) => static function () use ($c): array {
    $settings = \App\Modules\Ai\AiSettings::forRequest($c->get('db'), (string) (($c->get('config')->get('app', []))['key'] ?? ''))
        ?? throw new \App\Modules\Ai\AiFailure(t('ai.error.not_ready'));

    return \App\Modules\Ai\ClaudeClient::models($settings['key']);
});
// A form's message sent on to the owner's web address (O-77): checked, pinned, sent. Tests
// replace it, so no request leaves them.
// Turnstile's siteverify (D-306), the same pinned POST; a test answers in its place.
$container->set('turnstile_post', fn () => static fn (string $url, array $headers, string $body): array => \App\Modules\Forms\FormWebhook::post($url, array_values(array_map('strval', $headers)), $body));
$container->set('form_webhook', fn () => static fn (string $url, array $headers, string $body): array => \App\Modules\Forms\FormWebhook::post($url, array_values(array_map('strval', $headers)), $body));
// A picture an AI client asks the site to fetch (O-78): checked, pinned, read. Tests replace it.
$container->set('mcp_fetch', fn () => static fn (string $url): array => \App\Modules\Mcp\McpSite::fetch($url));
$container->set('mail_transport', fn (Container $c) => MailSettings::transport($c->get('db'), (string) (($c->get('config')->get('app', []))['key'] ?? '')));
// Media (SPEC §5.5). The encoder probes what this server can actually write, so a host
// without a WebP delegate refuses clearly instead of writing files nobody can open.
$container->set('media_encoder', fn () => new MediaEncoder());
$container->set('media_writer', fn (Container $c) => new MediaWriter($c->get('media_encoder')));
$container->set('media_upload', fn (Container $c) => new MediaUpload($c->get('db'), $storage, $c->get('media_encoder')));
// A video's cover picture, fetched once from YouTube or Vimeo by the server (D-147).
$container->set('embed_poster', fn () => new EmbedPoster());
// Backups and restoring one (D-139): the site's own folders, and the key that seals its
// secrets, which a backup records a print of. Read as ['key'] and so on rather than by
// dotted keys, for the route guard's reason above.
$app = (array) $config->get('app', []);
$container->set('backups_path', fn () => $storage . '/backups');
$container->set('backup', fn (Container $c) => new Backup(
    $c->get('db'),
    $root,
    $storage . '/backups',
    $storage . '/uploads',
    (string) ($app['public_path'] ?? '') . '/m',
    (string) ($app['env_path'] ?? ''),
    (string) ($app['key'] ?? ''),
    (string) ($app['custom_designs_path'] ?? ''),
));
$container->set('restore', fn (Container $c) => new Restore(
    $c->get('db'),
    $root,
    $storage . '/backups',
    $storage . '/uploads',
    (string) ($app['public_path'] ?? '') . '/m',
    (string) ($app['env_path'] ?? ''),
    (string) ($app['key'] ?? ''),
    $storage,
    $cache,
    (string) ($app['public_path'] ?? ''),
    (string) ($app['custom_designs_path'] ?? ''),
));
// Updating to a new version (D-140): which version this is, where releases come from, and
// the update itself, which puts the new code where the running code is.
$container->set('version', fn () => Version::current($root));
$container->set('releases', fn () => new Releases());
// Whether the files beside public/ can be downloaded, asked of the site over HTTP as the
// installer asks it (D-138), for Overview to ask again now and then (O-38). Tests replace it.
$container->set('private_hidden', fn () => static fn (): bool => \App\Modules\Install\PrivateCheck::hidden(
    $root,
    rtrim(Url::withOrigin(Url::asset('')), '/'),
    $request->basePath,
    3.0,
));
$container->set('upgrade', fn (Container $c) => new Upgrade(
    $c->get('db'),
    $root,
    $storage,
    $cache,
    (string) ($app['public_path'] ?? ''),
));
// Making every picture's sizes again, step by step (D-048).
$container->set('media_remake', fn (Container $c) => new MediaRemake(
    $c->get('db'),
    $c->get('media_encoder'),
    $c->get('media_writer'),
    $c->get('media_variants'),
    $storage,
    $root . '/public',
));
$container->set('media_variants', fn (Container $c) => new MediaVariants(
    $c->get('db'),
    $c->get('media_encoder'),
    $c->get('media_writer'),
    $storage,
    $root . '/public',
));
// The library needs the block registry as well as the database: which fields can hold a
// picture is declared by the blocks, so a block added later is covered without editing it.
// How a piece of a location database is asked for (D-055, D-237): a service, so the tests of
// the settings' download steps answer it themselves and never reach DB-IP.
$container->set('geo_fetch', fn () => \App\Support\RangeDownload::piece(...));
$container->set('media_library', fn (Container $c) => new MediaLibrary(
    $c->get('db'),
    $c->get('blocks'),
    $storage,
    $root . '/public',
));
$container->set('update', fn (Container $c) => new Update(
    $c->get('db'),
    $root . '/migrations',
    $storage,
    $c->get('db')->driver === 'sqlite' ? $databasePath : null,
));

$container->set('router', function (Container $c) use ($request, $cache): Router {
    $locales = $c->get('locales');
    $primary = '';
    foreach ($locales as $locale) {
        if ((int) $locale['is_primary'] === 1) {
            $primary = (string) $locale['code'];
        }
    }
    $origin = Url::origin($request->https, (string) ($_SERVER['SERVER_NAME'] ?? 'localhost'), (int) ($_SERVER['SERVER_PORT'] ?? 0));
    Url::configure($request->basePath, $primary, $origin);
    // A page's address is its slug under its parents' (D-129), worked out on first use.
    Url::usePaths(PagePaths::resolver(static fn () => $c->get('db')));
    // The compiled design stylesheet; its hashed name changes whenever the design is saved.
    Url::useStylesheet(Url::asset('cache/' . Design::stylesheet($c->get('db'), $cache)));
    $router = new Router($c, array_column($locales, 'code'), $primary);

    // Every route, in its own file (D-306): this one had grown past the 500 lines a file may have.
    (require __DIR__ . '/routes.php')($router);

    return $router;
});

return $container;
