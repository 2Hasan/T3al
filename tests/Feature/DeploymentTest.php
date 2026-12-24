<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Guards the steps a server depends on after each pull. Without the panel's published
 * scripts, every menu in the panel stays open and no button responds.
 */
class DeploymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_composer_publishes_the_panel_scripts_after_every_install(): void
    {
        $composer = json_decode(file_get_contents(base_path('composer.json')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertContains('@php artisan filament:upgrade', $composer['scripts']['post-autoload-dump']);
    }

    public function test_the_deploy_script_publishes_the_panel_scripts(): void
    {
        $script = file_get_contents(base_path('deploy/plesk-deploy.sh'));

        $this->assertStringContainsString('artisan filament:assets', $script);
    }

    public function test_the_site_opens_with_the_styles_of_an_older_build(): void
    {
        $public = storage_path('framework/testing/older-build');
        File::ensureDirectoryExists("{$public}/build");
        File::put("{$public}/build/manifest.json", json_encode([
            'resources/css/app.css' => ['file' => 'assets/app-older.css', 'src' => 'resources/css/app.css', 'isEntry' => true],
        ]));
        $this->app->usePublicPath($public);

        $response = $this->get('/');

        File::deleteDirectory($public);
        $response->assertOk()->assertSee('assets/app-older.css');
    }
}
