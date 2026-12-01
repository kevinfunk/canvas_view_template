<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Kernel;

use Drupal\canvas\Entity\Component;
use Drupal\canvas_view_template\Plugin\Canvas\ComponentSource\ViewTemplateRepeater;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests what the editor shows in place of each component while editing.
 *
 * Nothing is rendered from a View in the editor; each component draws a box
 * that says what it is, and the repeater says which items it covers. An empty
 * box would leave an editor with nothing to select or read.
 */
#[CoversClass(ViewTemplateRepeater::class)]
#[Group('canvas_view_template')]
#[RunTestsInSeparateProcesses]
final class ViewTemplateEditorPreviewTest extends ViewTemplateKernelTestBase {

  /**
   * Renders a component's editor preview to text.
   *
   * @param string $component_id
   *   The Canvas component id.
   * @param array<string, mixed>|null $settings
   *   The settings, or NULL for the defaults.
   */
  private function previewOf(string $component_id, ?array $settings = NULL): string {
    $component = Component::load($component_id);
    self::assertNotNull($component, $component_id);
    $source = $component->getComponentSource();
    $slots = \method_exists($source, 'getSlotDefinitions') ? $source->getSlotDefinitions() : [];
    $build = $source->renderComponent(['settings' => $settings ?? $source->getDefaultExplicitInput()], $slots, 'preview-uuid', TRUE);
    return \trim(\preg_replace('/\\s+/', ' ', \strip_tags((string) $this->renderer->renderInIsolation($build))) ?? '');
  }

  /**
   * Every component of the module draws something readable in the editor.
   */
  public function testEveryComponentHasPreview(): void {
    $ids = \array_filter(\array_keys(Component::loadMultiple()), static fn (string $id): bool => \str_starts_with($id, 'canvas_view_template'));
    self::assertCount(16, $ids);
    foreach ($ids as $id) {
      $component = Component::load($id);
      self::assertNotNull($component);
      self::assertStringContainsString((string) $component->label(), $this->previewOf($id), "$id does not say what it is in the editor.");
    }
  }

  /**
   * The repeater says which items it covers, and on which pages, and no more.
   *
   * @param array<string, mixed> $settings
   *   The repeater's settings.
   * @param list<string> $expected
   *   Text the preview must show.
   * @param list<string> $absent
   *   Text it must not show: a chip for something the settings do not say.
   */
  #[DataProvider('repeaterSettings')]
  public function testRepeaterSaysWhatItCovers(array $settings, array $expected, array $absent): void {
    $text = $this->previewOf(ViewTemplateRepeater::SOURCE_PLUGIN_ID . '.' . ViewTemplateRepeater::LOCAL_ID, $settings);
    foreach ($expected as $part) {
      self::assertStringContainsString($part, $text);
    }
    foreach ($absent as $part) {
      self::assertStringNotContainsString($part, $text);
    }
  }

  /**
   * Settings and the chips they give.
   *
   * @return array<string, array{0: array<string, mixed>, 1: list<string>, 2: list<string>}>
   *   The cases.
   */
  public static function repeaterSettings(): array {
    $offset = ViewTemplateRepeater::INPUT_OFFSET;
    $limit = ViewTemplateRepeater::INPUT_LIMIT;
    $mode = ViewTemplateRepeater::INPUT_PAGE_CONDITION_MODE;
    $page = ViewTemplateRepeater::INPUT_PAGE_CONDITION_PAGE;
    return [
      'all items' => [[$offset => 0, $mode => 'all'], ['All items'], ['Page', 'From item', 'Items ']],
      'from an item' => [[$offset => 2, $mode => 'all'], ['From item 3'], ['All items', 'Page']],
      'one item' => [[$offset => 0, $limit => 1, $mode => 'all'], ['Item 1'], ['Items 1', 'From item', 'All items']],
      'a later single item' => [[$offset => 2, $limit => 1, $mode => 'all'], ['Item 3'], ['Items ', 'From item']],
      'a range' => [[$offset => 1, $limit => 2, $mode => 'all'], ['Items 2–3'], ['From item', 'All items']],
      'a limit of zero is no limit' => [
        [$offset => 0, $limit => 0, $mode => 'all'],
        ['All items'],
        ['Item 0', 'Items '],
      ],
      'one page only' => [
        [$offset => 0, $mode => 'only', $page => 1],
        ['All items', 'Page 1 only'],
        ['Not on page'],
      ],
      'every page but one' => [
        [$offset => 1, $mode => 'except', $page => 2],
        ['From item 2', 'Not on page 2'],
        ['Page 2 only'],
      ],
      'a page set while all pages are chosen' => [
        [$offset => 0, $mode => 'all', $page => 3],
        ['All items'],
        ['Page 3', 'Not on page'],
      ],
      'junk settings read as the defaults' => [
        [$limit => 'abc', $offset => [1], $mode => 'bogus', $page => 'x'],
        ['All items'],
        ['Page', 'From item'],
      ],
    ];
  }

}
