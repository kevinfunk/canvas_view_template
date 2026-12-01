<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Kernel;

use Drupal\canvas_view_template\Entity\ViewTemplate;
use Drupal\canvas_view_template\Plugin\views\style\ViewTemplateStyle;
use Drupal\Core\Form\FormState;
use Drupal\Tests\canvas\Kernel\CanvasKernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use Drupal\views\Views;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the "Canvas view template" Views style plugin.
 */
#[CoversClass(ViewTemplateStyle::class)]
#[Group('canvas_view_template')]
#[RunTestsInSeparateProcesses]
final class ViewTemplateStyleTest extends ViewTemplateKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    ...CanvasKernelTestBase::CANVAS_KERNEL_TEST_MINIMAL_MODULES,
    'canvas_dev_mode',
    'canvas_view_template',
    'node',
  ];

  use UserCreationTrait;

  /**
   * The style plugin under test.
   */
  private ViewTemplateStyle $style;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('node');
    $this->installEntitySchema('canvas_page');
    $this->installEntitySchema('path_alias');

    View::create([
      'id' => 'style_test_view',
      'label' => 'Style test view',
      'base_table' => 'node_field_data',
      'display' => [
        'default' => [
          'display_plugin' => 'default',
          'id' => 'default',
          'display_options' => [
            'style' => ['type' => ViewTemplateStyle::PLUGIN_ID],
            'row' => ['type' => 'fields'],
          ],
        ],
      ],
    ])->save();

    $view = Views::getView('style_test_view');
    self::assertNotNull($view);
    self::assertTrue($view->setDisplay('default'));
    $style = $view->display_handler->getPlugin('style');
    self::assertInstanceOf(ViewTemplateStyle::class, $style);
    $this->style = $style;
  }

  /**
   * The "View template" and "Page template" selects list existing entities.
   */
  public function testBuildOptionsFormReflectsRealEntities(): void {
    ViewTemplate::create(['id' => 'vt_one', 'label' => 'VT One'])->save();
    $this->createPageVariant('pv_one', 'PV One');

    $form = [];
    $form_state = new FormState();
    $this->style->buildOptionsForm($form, $form_state);

    self::assertArrayHasKey(ViewTemplateStyle::OPTION_KEY, $form);
    self::assertArrayHasKey('vt_one', $form[ViewTemplateStyle::OPTION_KEY]['#options']);

    self::assertArrayHasKey(ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY, $form);
    $page_variant_options = $form[ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY]['#options'];
    self::assertArrayHasKey('pv_one', $page_variant_options);
    // The "site default" and "no page template" options are always present.
    self::assertArrayHasKey('', $page_variant_options);
    self::assertArrayHasKey(ViewTemplateStyle::NO_PAGE_VARIANT_OPTION_VALUE, $page_variant_options);
  }

  /**
   * Submitting an empty selection stores NULL (unset).
   */
  public function testSubmitOptionsFormStoresNullForUnset(): void {
    $form = [];
    $form_state = new FormState();
    $form_state->setValues([
      ViewTemplateStyle::OPTION_KEY => '',
      ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY => '',
    ]);
    $this->style->submitOptionsForm($form, $form_state);

    self::assertNull($this->style->options[ViewTemplateStyle::OPTION_KEY]);
    self::assertNull($this->style->options[ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY]);
  }

  /**
   * Submitting real selections stores them verbatim.
   */
  public function testSubmitOptionsFormStoresSelections(): void {
    $form = [];
    $form_state = new FormState();
    $form_state->setValues([
      ViewTemplateStyle::OPTION_KEY => 'vt_one',
      ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY => ViewTemplateStyle::NO_PAGE_VARIANT_OPTION_VALUE,
    ]);
    $this->style->submitOptionsForm($form, $form_state);

    self::assertSame('vt_one', $this->style->options[ViewTemplateStyle::OPTION_KEY]);
    self::assertSame(ViewTemplateStyle::NO_PAGE_VARIANT_OPTION_VALUE, $this->style->options[ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY]);
  }

  /**
   * The helper links point at Canvas, and the summary names the template.
   */
  public function testHelperLinksAndSummaryTitle(): void {
    ViewTemplate::create(['id' => 'vt_link', 'label' => 'VT Link'])->save();
    ViewTemplate::create(['id' => 'vt_other', 'label' => 'VT Other'])->save();

    // Nothing saved yet: the edit link is rendered but hidden, for the JS.
    $form = [];
    $this->style->buildOptionsForm($form, new FormState());
    $links = $form['template_links'];
    self::assertTrue($links['edit']['#attributes']['hidden']);
    self::assertSame('canvas.boot.app', $links['create']['#url']->getRouteName());
    self::assertSame(['extension_id' => 'view_templates'], $links['create']['#url']->getRouteParameters());
    // The new-tab hint is inside the link, with no trailing whitespace.
    self::assertStringEndsWith('</span>', (string) $links['create']['#title']);
    self::assertStringContainsString('opens in a new tab', (string) $links['create']['#title']);

    // The JS gets an edit URL for every template, to follow the select.
    $edit_urls = $form['#attached']['drupalSettings']['canvasViewTemplate']['editUrls'];
    self::assertSame('/canvas/editor/canvas_view_template/vt_other', $edit_urls['vt_other']);
    self::assertContains('canvas_view_template/style_options', $form['#attached']['library']);
    self::assertArrayHasKey('data-cvt-template-select', $form[ViewTemplateStyle::OPTION_KEY]['#attributes']);

    // With a saved template, the edit link is shown and points at it.
    $this->style->options[ViewTemplateStyle::OPTION_KEY] = 'vt_link';
    $form = [];
    $this->style->buildOptionsForm($form, new FormState());
    $edit = $form['template_links']['edit'];
    self::assertFalse($edit['#attributes']['hidden']);
    self::assertSame('canvas.boot.entity', $edit['link']['#url']->getRouteName());
    self::assertSame(['entity_type' => 'canvas_view_template', 'entity' => 'vt_link'], $edit['link']['#url']->getRouteParameters());
    self::assertSame('VT Link', (string) $this->style->summaryTitle());
  }

  /**
   * The summary names the template, or a plain label when there is none.
   *
   * Imported config can hold anything as the saved template.
   */
  public function testSummaryTitleToleratesJunkConfig(): void {
    foreach ([NULL, '', 123, ['x']] as $saved) {
      $this->style->options[ViewTemplateStyle::OPTION_KEY] = $saved;
      self::assertSame('Canvas view template', (string) $this->style->summaryTitle(), \var_export($saved, TRUE));
    }
    $this->style->options[ViewTemplateStyle::OPTION_KEY] = 'vt_missing';
    self::assertSame('Canvas view template (missing: vt_missing)', (string) $this->style->summaryTitle());
  }

  /**
   * The link to the panel, and the dot before it, are for those who may use it.
   *
   * Anyone who can edit Views sees the edit link; only template managers can
   * open the panel, and a dot with nothing after it would be left behind.
   */
  public function testPanelLinkAndSeparatorNeedThePermission(): void {
    $this->installEntitySchema('user');
    $this->setCurrentUser($this->createUser(['access content'], NULL, FALSE, ['uid' => 5]));
    $form = [];
    $this->style->buildOptionsForm($form, new FormState());
    self::assertFalse($form['template_links']['create']['#access']);
    self::assertFalse($form['template_links']['edit']['separator']['#access']);

    $this->setCurrentUser($this->createUser([ViewTemplate::ADMIN_PERMISSION], NULL, FALSE, ['uid' => 6]));
    $form = [];
    $this->style->buildOptionsForm($form, new FormState());
    self::assertTrue($form['template_links']['create']['#access']);
    self::assertTrue($form['template_links']['edit']['separator']['#access']);
  }

  /**
   * A display needs fields only when its row plugin does.
   *
   * Views refuses to save a display that "uses fields" and has none, so a
   * View with Rendered entity rows could not switch to this Format.
   */
  public function testDisplayNeedsFieldsOnlyForTheFieldsRowPlugin(): void {
    $display = $this->style->displayHandler;
    $display->setOption('fields', []);
    $display->setOption('row', ['type' => 'entity:node', 'options' => ['view_mode' => 'teaser']]);
    $this->style->view->setDisplay('default');
    self::assertFalse($this->style->usesFields());
    self::assertSame([], $display->validate());

    $display->setOption('row', ['type' => 'fields', 'options' => []]);
    self::assertTrue($this->style->usesFields());
    self::assertNotSame([], $display->validate());
  }

  /**
   * Selected templates are not config dependencies.
   *
   * Otherwise deleting a template would delete the whole View.
   */
  public function testTemplatesAreNotConfigDependencies(): void {
    $view_template = ViewTemplate::create(['id' => 'vt_dep', 'label' => 'VT Dep']);
    $view_template->save();
    $page_variant = $this->createPageVariant('pv_dep', 'PV Dep');

    $this->style->options[ViewTemplateStyle::OPTION_KEY] = 'vt_dep';
    $this->style->options[ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY] = 'pv_dep';
    $dependencies = $this->style->calculateDependencies();

    self::assertNotContains($view_template->getConfigDependencyName(), $dependencies[$view_template->getConfigDependencyKey()] ?? []);
    self::assertNotContains($page_variant->getConfigDependencyName(), $dependencies[$page_variant->getConfigDependencyKey()] ?? []);
  }

  /**
   * The "no page template" sentinel is not recorded as a dependency.
   */
  public function testCalculateDependenciesOmitsNoPageTemplateSentinel(): void {
    $this->style->options[ViewTemplateStyle::PAGE_VARIANT_OPTION_KEY] = ViewTemplateStyle::NO_PAGE_VARIANT_OPTION_VALUE;
    $dependencies = $this->style->calculateDependencies();

    foreach ($dependencies as $items) {
      self::assertNotContains('canvas.page_variant.' . ViewTemplateStyle::NO_PAGE_VARIANT_OPTION_VALUE, $items);
    }
  }

  /**
   * Templates are sorted, disabled ones marked, a deleted one warns.
   */
  public function testTemplateSelectIsSortedMarkedAndWarns(): void {
    ViewTemplate::create(['id' => 'vt_b', 'label' => 'banana'])->save();
    ViewTemplate::create(['id' => 'vt_a', 'label' => 'Cherry'])->save();
    ViewTemplate::create(['id' => 'vt_c', 'label' => 'Apple', 'status' => FALSE])->save();

    $form = [];
    $this->style->buildOptionsForm($form, new FormState());
    $element = $form[ViewTemplateStyle::OPTION_KEY];
    self::assertSame(['', 'vt_c', 'vt_b', 'vt_a'], \array_keys($element['#options']));
    self::assertSame('Apple (disabled)', (string) $element['#options']['vt_c']);
    self::assertStringStartsWith('The Canvas layout this display renders through.', (string) $element['#description']);
    self::assertStringContainsString('With - None -, Views renders the display with its own format.', (string) $element['#description']);

    // A stored id with no template stays selectable and says what happened.
    $this->style->options[ViewTemplateStyle::OPTION_KEY] = 'vt_gone';
    $form = [];
    $this->style->buildOptionsForm($form, new FormState());
    $element = $form[ViewTemplateStyle::OPTION_KEY];
    self::assertSame('- Missing: vt_gone -', (string) $element['#options']['vt_gone']);
    self::assertSame('vt_gone', $element['#default_value']);
    self::assertStringContainsString('no longer exists', (string) $element['#description']);
    self::assertTrue($form['template_links']['edit']['#attributes']['hidden']);
  }

}
