<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Kernel;

use Drupal\canvas\Entity\Page;
use Drupal\canvas_view_template\Entity\ViewTemplate;
use Drupal\canvas_view_template\Plugin\Canvas\ComponentSource\ViewTemplatePlaceholder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests how a view template is sent to and read back from the Canvas editor.
 *
 * Canvas's editor creates and saves templates through these methods, so a key
 * left out of them loses what an editor typed.
 */
#[CoversClass(ViewTemplate::class)]
#[Group('canvas_view_template')]
#[RunTestsInSeparateProcesses]
final class ViewTemplateClientSideTest extends ViewTemplateKernelTestBase {

  /**
   * The editor gets the template's id, text, status and tree.
   */
  public function testNormalizeForClientSide(): void {
    $rows = $this->placeholderItem(ViewTemplatePlaceholder::VIEW_ROWS_LOCAL_ID);
    $template = ViewTemplate::create([
      'id' => 'sent',
      'label' => 'Sent',
      'description' => 'About it',
      'status' => FALSE,
      'component_tree' => [$rows],
    ]);

    $values = $template->normalizeForClientSide()->values;

    self::assertSame('sent', $values['id']);
    self::assertSame('Sent', $values['label']);
    self::assertSame('About it', $values['description']);
    self::assertFalse($values['status']);
    self::assertSame([$rows['uuid']], \array_column($values['component_tree'], 'uuid'));
    // The editor shows no live render of a template, and a save must not be
    // served a stale copy: the template's own cache tags travel with it.
    $representation = $template->normalizeForClientSide();
    self::assertNull($representation->preview);
    foreach ($template->getCacheTags() as $tag) {
      self::assertContains($tag, $representation->getCacheTags());
    }
  }

  /**
   * A template made by the editor takes everything the editor sent.
   */
  public function testCreateFromClientSide(): void {
    $rows = $this->placeholderItem(ViewTemplatePlaceholder::VIEW_ROWS_LOCAL_ID);

    $template = ViewTemplate::createFromClientSide([
      'id' => 'made',
      'label' => 'Made',
      'description' => 'By the editor',
      'status' => FALSE,
      'component_tree' => [$rows],
    ]);

    self::assertSame('made', $template->id());
    self::assertSame('Made', $template->label());
    self::assertSame('By the editor', $template->get('description'));
    self::assertFalse($template->status());
    self::assertSame([$rows['uuid']], \array_column($template->getComponentTree()->getValue(), 'uuid'));

    // Without a status, a new template is on.
    self::assertTrue(ViewTemplate::createFromClientSide(['id' => 'plain', 'label' => 'Plain'])->status());
  }

  /**
   * A save changes what it carries and leaves the rest alone.
   */
  public function testUpdateFromClientSide(): void {
    $rows = $this->placeholderItem(ViewTemplatePlaceholder::VIEW_ROWS_LOCAL_ID);
    $template = ViewTemplate::create([
      'id' => 'saved',
      'label' => 'Saved',
      'description' => 'Kept',
      'component_tree' => [$rows],
    ]);

    $template->updateFromClientSide(['label' => 'Renamed']);
    self::assertSame('Renamed', $template->label());
    self::assertSame('Kept', $template->get('description'));
    self::assertTrue($template->status());
    self::assertSame([$rows['uuid']], \array_column($template->getComponentTree()->getValue(), 'uuid'), 'The tree stays when none was sent.');

    $pager = $this->placeholderItem(ViewTemplatePlaceholder::VIEW_PAGER_LOCAL_ID);
    $template->updateFromClientSide(['status' => FALSE, 'description' => 'Changed', 'component_tree' => [$pager]]);
    self::assertFalse($template->status());
    self::assertSame('Changed', $template->get('description'));
    self::assertSame([$pager['uuid']], \array_column($template->getComponentTree()->getValue(), 'uuid'));

    $template->updateFromClientSide(['component_tree' => NULL]);
    self::assertSame([], $template->getComponentTree()->getValue(), 'An empty tree is a tree.');
  }

  /**
   * Trees have no host entity, so an empty canvas page stands in.
   */
  public function testEmptyTargetEntityIsAnEmptyPage(): void {
    $this->installEntitySchema('canvas_page');
    $entity = ViewTemplate::create(['id' => 'host', 'label' => 'Host'])->createEmptyTargetEntity();
    self::assertInstanceOf(Page::class, $entity);
    self::assertTrue($entity->isNew());
  }

}
