<?php

namespace Workbench\App\Providers;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Rias\LinkIt\ServiceProvider as LinkItServiceProvider;
use Statamic\Addons\Manifest;
use Statamic\Console\Processes\Composer;
use Statamic\Facades\User;
use Statamic\Http\Middleware\CheckComposerJsonScripts;

class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Statamic discovers addons from vendor/composer/installed.json, which
        // doesn't list the root package, so register Link It by hand.
        $composer = json_decode(file_get_contents(__DIR__.'/../../../composer.json'), true);

        $this->app->make(Manifest::class)->manifest = [
            $composer['name'] => [
                'id' => $composer['name'],
                'slug' => null,
                'editions' => [],
                'version' => 'dev-main',
                'raw_version' => 'dev-main',
                'namespace' => 'Rias\\LinkIt',
                'autoload' => 'src',
                'provider' => LinkItServiceProvider::class,
                'name' => $composer['extra']['statamic']['name'],
                'description' => $composer['extra']['statamic']['description'],
            ],
        ];

        // Statamic reads its own version from the app's composer.lock, which
        // Testbench's skeleton doesn't have. Read the addon's lock instead.
        $this->app->instance(Composer::class, new Composer(dirname(__DIR__, 3).'/'));

        $workbench = dirname(__DIR__, 2);
        $content = "{$workbench}/content";

        config([
            'auth.providers.users' => ['driver' => 'statamic'],
            'statamic.users.repository' => 'file',
            'statamic.stache.watcher' => true,
            'statamic.system.blueprints_path' => "{$workbench}/resources/blueprints",
            'statamic.system.fieldsets_path' => "{$workbench}/resources/fieldsets",
            'statamic.stache.stores.collections.directory' => "{$content}/collections",
            'statamic.stache.stores.entries.directory' => "{$content}/collections",
            'statamic.stache.stores.collection-trees.directory' => "{$content}/trees/collections",
            'statamic.stache.stores.taxonomies.directory' => "{$content}/taxonomies",
            'statamic.stache.stores.terms.directory' => "{$content}/taxonomies",
            'statamic.stache.stores.asset-containers.directory' => "{$content}/assets",
            'statamic.stache.stores.navigation.directory' => "{$content}/navigation",
            'statamic.stache.stores.nav-trees.directory' => "{$content}/trees/navigation",
            'statamic.stache.stores.globals.directory' => "{$content}/globals",
            'statamic.stache.stores.global-variables.directory' => "{$content}/globals",
            'statamic.stache.stores.form-submissions.directory' => "{$workbench}/storage/forms",
            'statamic.stache.stores.users.directory' => "{$workbench}/users",
            'filesystems.disks.assets' => [
                'driver' => 'local',
                'root' => "{$workbench}/storage/assets",
            ],
        ]);
    }

    public function boot(): void
    {
        // Amp portals and other dev proxies terminate HTTPS in front of the
        // server, so trust their forwarded headers to build https:// URLs.
        TrustProxies::at('*');

        // This middleware expects Statamic's pre-update-cmd in the app's
        // composer.json, but the app here is Testbench's bare skeleton.
        $kernel = $this->app->make(Kernel::class);
        $kernel->setGlobalMiddleware(array_values(array_diff(
            $kernel->getGlobalMiddleware(),
            [CheckComposerJsonScripts::class],
        )));

        Route::get('/workbench/login', function () {
            Auth::login(User::findByEmail('admin@example.com'));

            return redirect('/cp');
        })->middleware('web');
    }
}
