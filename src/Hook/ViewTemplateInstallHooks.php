<?php

declare(strict_types=1);

namespace Drupal\canvas_view_template\Hook;

use Drupal\canvas\ComponentSource\ComponentSourceManager;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Makes Canvas see this module's component sources while it installs.
 *
 * Canvas keeps its list of component source plugins in the cache. Core clears
 * the plugin caches during an install, but only for services named
 * `plugin.manager.*`, and Canvas's manager is not. On a site where that list is
 * already cached, installing this module then fails saving its first
 * component: the "canvas_view_template_title" plugin does not exist.
 */
final class ViewTemplateInstallHooks {

  public function __construct(
    private readonly ComponentSourceManager $componentSourceManager,
  ) {}

  /**
   * Implements hook_module_preinstall().
   */
  #[Hook('module_preinstall')]
  public function modulePreinstall(string $module): void {
    if ($module === 'canvas_view_template') {
      $this->componentSourceManager->clearCachedDefinitions();
    }
  }

}
