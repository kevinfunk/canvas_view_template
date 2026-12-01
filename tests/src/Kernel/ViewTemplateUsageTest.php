<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Kernel;

use Drupal\canvas_view_template\Entity\ViewTemplate;
use Drupal\canvas_view_template\Plugin\views\style\ViewTemplateStyle;
use Drupal\canvas_view_template\ViewTemplateUninstallValidator;
use Drupal\canvas_view_template\ViewTemplateUsage;
use Drupal\Core\Config\MemoryStorage;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests how usage is read from the Views' raw config, and the uninstall block.
 */
#[CoversClass(ViewTemplateUsage::class)]
#[CoversClass(ViewTemplateUninstallValidator::class)]
#[Group('canvas_view_template')]
#[RunTestsInSeparateProcesses]
final class ViewTemplateUsageTest extends ViewTemplateKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    ...CanvasKernelTestBase::CANVAS_KERNEL_TEST_MINIMAL_MODULES,
    'canvas_dev_mode',
    'canvas_view_template',
    'node',
    'views',
  ];

  /**
   * The style option of a template.
   */
  private static function style(string $template_id): array {
    return ['type' => ViewTemplateStyle::PLUGIN_ID, 'options' => [ViewTemplateStyle::OPTION_KEY => $template_id]];
  }

  /**
   * A page display that sets its own style.
   *
   * @param string $path
   *   The page path.
   * @param array<string, mixed>|null $style
   *   The style option, or NULL for the default style.
   */
  private static function own(string $path, ?array $style = NULL): array {
    return [
      'path' => $path,
      'defaults' => ['style' => FALSE, 'row' => FALSE],
      'style' => $style ?? ['type' => 'default', 'options' => []],
      'row' => ['type' => 'fields'],
    ];
  }

  /**
   * Creates a View from display definitions.
   *
   * @param string $id
   *   The View id.
   * @param array<string, array<string, mixed>> $displays
   *   The `display_options` by display id; `default` is always added.
   * @param bool $status
   *   Whether the View is enabled.
   */
  private function createView(string $id, array $displays, bool $status = TRUE): void {
    $config = [];
    foreach ($displays as $display_id => $options) {
      $config[$display_id] = [
        'display_plugin' => $display_id === 'default' ? 'default' : 'page',
        'id' => $display_id,
        'display_title' => \ucfirst($display_id),
        'display_options' => $options,
      ];
    }
    View::create([
      'id' => $id,
      'label' => \ucfirst($id),
      'status' => $status,
      'base_table' => 'node_field_data',
      'display' => $config,
    ])->save();
  }

  /**
   * Displays inheriting the default's style are reported, not the default.
   */
  public function testInheritedAndOverriddenStyles(): void {
    $this->createView('mixed', [
      'default' => ['style' => self::style('first')],
      // No `defaults` key: Views inherits the default display's style.
      'page_1' => ['path' => 'one'],
      'page_2' => ['path' => 'two', 'defaults' => ['style' => TRUE, 'row' => TRUE]],
      'page_3' => self::own('three', self::style('second')),
      'page_4' => self::own('four'),
    ]);

    $usage = $this->container->get(ViewTemplateUsage::class);
    self::assertSame(['Mixed: Page_1', 'Mixed: Page_2'], \array_column($usage->displaysUsing('first'), 'label'));
    self::assertSame(['Mixed: Page_3'], \array_column($usage->displaysUsing('second'), 'label'));
    $first = $usage->displaysUsing('first')[0];
    self::assertSame(['mixed', 'page_1'], [$first['view'], $first['display']]);
  }

  /**
   * The displays using a template are listed by label, not in config order.
   */
  public function testDisplaysAreListedByLabel(): void {
    // Config comes back in id order: `aaa` first, though its label is last.
    $this->createView('zzz', ['default' => ['style' => self::style('first')]]);
    $this->createView('aaa', ['default' => ['style' => self::style('first')]]);
    View::load('aaa')->set('label', 'Zulu')->save();
    View::load('zzz')->set('label', 'Alpha')->save();

    $usage = $this->container->get(ViewTemplateUsage::class);
    self::assertSame(['Alpha: Default', 'Zulu: Default'], \array_column($usage->displaysUsing('first'), 'label'));
  }

  /**
   * A style set without turning off inheritance is ignored, as Views does.
   *
   * Hand-written or imported config can leave out `defaults.style`. Views then
   * renders the default display's style, so that is the template in use.
   */
  public function testStyleWithoutTheDefaultsFlagIsInherited(): void {
    $this->createView('flagless', [
      'default' => ['style' => self::style('first')],
      'page_1' => ['path' => 'one', 'style' => self::style('second')],
    ]);

    $usage = $this->container->get(ViewTemplateUsage::class);
    self::assertSame(['Flagless: Page_1'], \array_column($usage->displaysUsing('first'), 'label'));
    self::assertSame([], $usage->displaysUsing('second'));
  }

  /**
   * A default display nobody inherits from still counts.
   */
  public function testDefaultDisplayCountsWhenNothingInheritsIt(): void {
    $this->createView('only_default', ['default' => ['style' => self::style('first')]]);
    $this->createView('hidden_default', [
      'default' => ['style' => self::style('second')],
      'page_1' => self::own('one'),
    ]);

    $usage = $this->container->get(ViewTemplateUsage::class);
    self::assertSame(['Only_default: Default'], \array_column($usage->displaysUsing('first'), 'label'));
    self::assertSame(['Hidden_default: Default'], \array_column($usage->displaysUsing('second'), 'label'));
  }

  /**
   * A disabled View still counts: enabling it again would render the template.
   */
  public function testDisabledViewStillCounts(): void {
    $this->createView('off', [
      'default' => ['style' => self::style('first')],
      'page_1' => ['path' => 'one'],
    ], FALSE);
    self::assertSame(['Off: Page_1'], \array_column($this->container->get(ViewTemplateUsage::class)->displaysUsing('first'), 'label'));
  }

  /**
   * Views with other styles, or no template chosen, are ignored.
   */
  public function testOtherStylesAreIgnored(): void {
    $plain = ['type' => 'default', 'options' => []];
    $unset = ['type' => ViewTemplateStyle::PLUGIN_ID, 'options' => []];
    $this->createView('plain', ['default' => ['style' => $plain], 'page_1' => ['path' => 'one']]);
    $this->createView('unset', ['default' => ['style' => $unset], 'page_1' => ['path' => 'two']]);
    $this->createView('bare', ['default' => [], 'page_1' => ['path' => 'three']]);
    // "- None -" is saved as an empty template id.
    $this->createView('blank', ['default' => ['style' => self::style('')], 'page_1' => ['path' => 'four']]);
    self::assertSame([], $this->container->get(ViewTemplateUsage::class)->displaysByTemplate());
  }

  /**
   * A display on this Format with no template still blocks uninstall.
   *
   * The View depends on the module that provides the style, template or not,
   * and uninstalling deletes the View with its other displays. The delete lock
   * has nothing to protect there, so it ignores the display.
   */
  public function testUninstallIsBlockedForFormatWithoutTemplate(): void {
    $this->installEntitySchema('canvas_page');
    $this->createView('blank_format', [
      'default' => ['style' => self::style('')],
      'page_1' => ['path' => 'one'],
    ]);
    $page_template_only = [
      'type' => ViewTemplateStyle::PLUGIN_ID,
      'options' => [ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY => 'any'],
    ];
    $this->createView('page_template_only', ['default' => [], 'page_1' => self::own('two', $page_template_only)]);
    $plain = ['type' => 'default', 'options' => []];
    $this->createView('plain', ['default' => ['style' => $plain], 'page_1' => ['path' => 'three']]);

    self::assertSame([], $this->container->get(ViewTemplateUsage::class)->displaysByTemplate(), 'No template is in use.');
    $reasons = $this->container->get(ViewTemplateUninstallValidator::class)->validate('canvas_view_template');
    self::assertCount(1, $reasons);
    self::assertStringContainsString('Blank_format: Page_1', (string) $reasons[0]);
    self::assertStringContainsString('Page_template_only: Page_1', (string) $reasons[0]);
    self::assertStringNotContainsString('Plain', (string) $reasons[0]);
  }

  /**
   * Uninstall is blocked while another Canvas tree places these components.
   *
   * The components are ordinary Library components, so an editor can drop one
   * into a page template. Deleting them would leave that tree pointing at
   * components that are gone. Canvas's own validator covers content; this
   * covers the config entities that hold trees of their own.
   */
  public function testUninstallIsBlockedForOtherTreesUsingTheComponents(): void {
    $this->installEntitySchema('canvas_page');
    $validator = $this->container->get(ViewTemplateUninstallValidator::class);
    $variant = $this->createPageVariant('uses_title', 'Uses the title');
    self::assertSame([], $validator->validate('canvas_view_template'), 'A tree without them is no reason.');

    $tree = $variant->getComponentTree()->getValue();
    $tree[] = $this->treeItem('canvas_view_template_title.view_title');
    $variant->setComponentTree($tree)->save();

    $reasons = $validator->validate('canvas_view_template');
    self::assertCount(1, $reasons);
    self::assertStringContainsString('Uses the title', (string) $reasons[0]);

    // A view template is made of these components, and is removed with them.
    $title = $this->treeItem('canvas_view_template_title.view_title');
    ViewTemplate::create(['id' => 'own', 'label' => 'Own', 'component_tree' => [$title]])->save();
    self::assertCount(1, $validator->validate('canvas_view_template'));
  }

  /**
   * Uninstall is blocked while a display uses a template, and only then.
   */
  public function testUninstallValidator(): void {
    // Canvas's own uninstall validator queries Canvas pages.
    $this->installEntitySchema('canvas_page');
    $validator = $this->container->get(ViewTemplateUninstallValidator::class);
    self::assertSame([], $validator->validate('canvas_view_template'));

    ViewTemplate::create(['id' => 'first', 'label' => 'First'])->save();
    $this->createView('used', [
      'default' => ['style' => self::style('first')],
      'page_1' => ['path' => 'one'],
    ]);

    $reasons = $validator->validate('canvas_view_template');
    self::assertCount(1, $reasons);
    self::assertStringContainsString('Used: Page_1', (string) $reasons[0]);
    self::assertSame([], $validator->validate('views'));
    // The service is registered with core's uninstall validators.
    $core = $this->container->get('module_installer')->validateUninstall(['canvas_view_template']);
    self::assertStringContainsString('Used: Page_1', \implode(' ', \array_map('strval', $core['canvas_view_template'] ?? [])));

    View::load('used')->delete();
    self::assertSame([], $validator->validate('canvas_view_template'));
  }

  /**
   * A config import that removes the module is judged by the incoming config.
   *
   * The Views and page templates go in the same import, so they are no reason
   * to refuse; ones the import keeps are.
   */
  public function testConfigImportIsJudgedByIncomingConfig(): void {
    $this->installEntitySchema('canvas_page');
    $validator = $this->container->get(ViewTemplateUninstallValidator::class);
    $this->createView('kept', ['default' => ['style' => self::style('')], 'page_1' => ['path' => 'one']]);
    $variant = $this->createPageVariant('uses_title', 'Uses the title');
    $tree = $variant->getComponentTree()->getValue();
    $tree[] = $this->treeItem('canvas_view_template_title.view_title');
    $variant->setComponentTree($tree)->save();

    $source = new MemoryStorage();
    foreach ($this->container->get('config.storage')->listAll() as $name) {
      $source->write($name, $this->container->get('config.storage')->read($name));
    }
    $reasons = $validator->validateConfigImport('canvas_view_template', $source);
    self::assertCount(2, $reasons);
    self::assertStringContainsString('Kept: Page_1', (string) $reasons[0]);
    self::assertStringContainsString('Uses the title', (string) $reasons[1]);
    self::assertSame([], $validator->validateConfigImport('views', $source));

    $source->delete('views.view.kept');
    $source->delete($variant->getConfigDependencyName());
    self::assertSame([], $validator->validateConfigImport('canvas_view_template', $source));

    // The module itself is uninstalled first in an import, while the Views are
    // still active, so that step must not refuse.
    self::assertNotSame([], $validator->validate('canvas_view_template'));
    $this->container->get('config.installer')->setSyncing(TRUE);
    self::assertSame([], $validator->validate('canvas_view_template'));
  }

  /**
   * Odd config in a View does not break the scan.
   */
  public function testScanSurvivesMalformedViewConfig(): void {
    $this->container->get('config.storage')->write('views.view.junk', [
      'id' => 'junk',
      'label' => 'Junk',
      'display' => ['default' => 'x', 'page_1' => 'y'],
    ]);
    $this->container->get('config.storage')->write('views.view.junk2', [
      'id' => 'junk2',
      'label' => 'Junk 2',
      'display' => [
        'default' => ['display_options' => 'x'],
        'page_1' => ['display_options' => 'y'],
        'page_2' => 'z',
      ],
    ]);
    $usage = $this->container->get(ViewTemplateUsage::class);
    self::assertSame([], $usage->displaysByTemplate());
    self::assertSame([], $usage->displaysWithStyle());
  }

  /**
   * A long list of displays is cut short.
   */
  public function testUninstallReasonIsShortened(): void {
    for ($i = 1; $i <= 12; $i++) {
      $this->createView('view_' . \str_pad((string) $i, 2, '0', STR_PAD_LEFT), [
        'default' => ['style' => self::style('first')],
        'page_1' => ['path' => 'p' . $i],
      ]);
    }
    $reasons = $this->container->get(ViewTemplateUninstallValidator::class)->validate('canvas_view_template');
    self::assertStringContainsString('and 2 more', (string) $reasons[0]);
  }

  /**
   * A View that does not exist is not visible to anyone who is not an admin.
   */
  public function testMissingViewIsNotVisible(): void {
    $usage = $this->container->get(ViewTemplateUsage::class);
    $account = new AnonymousUserSession();
    self::assertFalse($usage->canSee('no_such_view', NULL, $account));
    self::assertFalse($usage->canSee('no_such_view', 'page_1', $account));
  }

}
