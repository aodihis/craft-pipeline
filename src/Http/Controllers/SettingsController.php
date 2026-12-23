<?php

declare(strict_types=1);

namespace aodihis\craftpipeline\Http\Controllers;

use aodihis\craftpipeline\Plugin;
use CraftCms\Cms\Config\GeneralConfig;
use CraftCms\Cms\Http\Controllers\PluginsController;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Plugin\PluginSettingsUi;
use CraftCms\Cms\Support\Url;

/**
 * Renders the plugin settings.
 */
final class SettingsController
{
    public function __invoke(GeneralConfig $generalConfig, PluginSettingsUi $settingsUi): CpScreenResponse
    {
        $plugin = Plugin::getInstance();
        $readOnly = !$generalConfig->allowAdminChanges;

        $props = ['readOnly' => $readOnly];

        if (!$readOnly) {
            $props['submit'] = [
                'method' => 'post',
                'url' => Url::cpUrl("settings/plugins/{$plugin->handle}"),
            ];

            $props['refreshUrl'] = action([PluginsController::class, 'renderSettingsUi'], [$plugin->handle]);
        }

        return new CpScreenResponse()
            ->title('Settings')
            ->selectedSubnavItem('settings')
            ->redirectUrl('pipeline/settings')
            ->ui($settingsUi->render($plugin, $readOnly), props: $props);
    }
}
