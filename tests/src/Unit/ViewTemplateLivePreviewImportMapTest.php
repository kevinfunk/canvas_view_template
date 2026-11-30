<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Unit;

use Drupal\canvas_view_template\Controller\ViewTemplateLivePreviewController;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the import map the live preview sends with its content.
 */
#[CoversClass(ViewTemplateLivePreviewController::class)]
#[Group('canvas_view_template')]
final class ViewTemplateLivePreviewImportMapTest extends UnitTestCase {

  /**
   * Content without code components sends no import map.
   */
  public function testNothingAttached(): void {
    self::assertSame([], ViewTemplateLivePreviewController::importMapFrom([]));
    self::assertSame([], ViewTemplateLivePreviewController::importMapFrom(['library' => ['core/drupal']]));
  }

  /**
   * Scoped and global imports come through as one map.
   */
  public function testScopedAndGlobalImports(): void {
    $map = ViewTemplateLivePreviewController::importMapFrom([
      'library' => ['core/drupal'],
      'import_maps' => [
        'imports' => ['preact' => '/preact.js'],
        'scopes' => ['/card.js' => ['@/components/commerce_library' => '/library.js']],
      ],
    ]);
    self::assertSame([
      'imports' => ['preact' => '/preact.js'],
      'scopes' => ['/card.js' => ['@/components/commerce_library' => '/library.js']],
    ], $map);
  }

  /**
   * An import attached by several components is sent once, the first path.
   *
   * Drupal merges duplicate attachments into a list of paths.
   */
  public function testDuplicateImportsKeepTheFirstPath(): void {
    $map = ViewTemplateLivePreviewController::importMapFrom([
      'import_maps' => [
        'imports' => ['preact' => ['/first.js', '/second.js']],
        'scopes' => ['/card.js' => ['@/lib' => ['/a.js', '/a.js']]],
      ],
    ]);
    self::assertSame('/first.js', $map['imports']['preact']);
    self::assertSame('/a.js', $map['scopes']['/card.js']['@/lib']);
  }

}
