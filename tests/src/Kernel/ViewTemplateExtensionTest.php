<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Kernel;

use Drupal\canvas\Extension\CanvasExtensionPluginManager;
use Drupal\canvas\Extension\CanvasExtensionTypeEnum;
use Drupal\canvas_view_template\Controller\ViewTemplateDuplicateController;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "View templates" Canvas editor extension.
 */
#[Group('canvas_view_template')]
#[RunTestsInSeparateProcesses]
final class ViewTemplateExtensionTest extends ViewTemplateKernelTestBase {

  /**
   * The panel and the server accept the same machine names.
   *
   * The panel checks a name before it asks; a difference would let the panel
   * send what the server refuses, or refuse what the server takes.
   */
  public function testMachineNamePatternMatchesThePanels(): void {
    $names = (string) \file_get_contents(\dirname(__DIR__, 3) . '/extension/names.js');
    self::assertSame(1, \preg_match('~export const MACHINE_NAME = (/.+/);~', $names, $found), 'names.js defines MACHINE_NAME.');
    self::assertSame(ViewTemplateDuplicateController::MACHINE_NAME_PATTERN, $found[1]);
  }

  /**
   * The module's page extension is discovered and points at real files.
   */
  public function testPageExtensionIsDiscovered(): void {
    $extension = $this->container->get(CanvasExtensionPluginManager::class)->getDefinitions()['view_templates'] ?? NULL;
    self::assertNotNull($extension);

    self::assertSame(CanvasExtensionTypeEnum::Page, $extension->getType());
    self::assertSame(['administer view templates'], $extension->getPermissions());
    $module_path = \dirname(__DIR__, 3);
    self::assertStringEndsWith('/canvas_view_template/extension/index.html', $extension->getUrl());
    self::assertStringEndsWith('/canvas_view_template/extension/icon.svg', $extension->getIcon());
    // Everything the page and the scripts load is there: a script or stylesheet
    // named in index.html, and each module one script imports from another.
    $directory = $module_path . '/extension/';
    $files = ['index.html', 'icon.svg'];
    $index = (string) \file_get_contents($directory . 'index.html');
    \preg_match_all('/(?:src|href)="\.?\/?([\w.\/-]+\.(?:js|css))"/', $index, $loaded);
    $files = \array_merge($files, $loaded[1]);
    foreach (\glob($directory . '*.js') ?: [] as $script) {
      $files[] = \basename($script);
      \preg_match_all('/from \'\.\/([\w.-]+\.js)\'/', (string) \file_get_contents($script), $imported);
      $files = \array_merge($files, $imported[1]);
    }
    self::assertGreaterThan(8, \count(\array_unique($files)), 'The panel has its scripts and styles.');
    foreach (\array_unique($files) as $file) {
      self::assertFileExists($directory . $file);
    }
  }

}
