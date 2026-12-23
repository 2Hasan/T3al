<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Guards the steps a server depends on after each pull. Without the panel's published
 * scripts, every menu in the panel stays open and no button responds.
 */
class DeploymentTest extends TestCase
{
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
}
