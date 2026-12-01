<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Unit;

use Drupal\canvas_view_template\Controller\ViewTemplateLivePreviewController;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests which loading options the live preview passes on for an asset.
 *
 * The first render of the page loads a script as a module, or a stylesheet for
 * print only; a later render in the preview must load them the same way.
 */
#[CoversClass(ViewTemplateLivePreviewController::class)]
#[Group('canvas_view_template')]
final class ViewTemplateLivePreviewAssetOptionsTest extends UnitTestCase {

  /**
   * An asset's options come from its attributes or media, and only those.
   *
   * @param array<string, mixed> $asset
   *   The resolved asset.
   * @param bool $script
   *   Whether it is a script.
   * @param array<string, string|true> $expected
   *   The options.
   */
  #[DataProvider('assets')]
  public function testOptionsOf(array $asset, bool $script, array $expected): void {
    self::assertSame($expected, ViewTemplateLivePreviewController::optionsOf($asset, $script));
  }

  /**
   * Assets and the options they give.
   *
   * @return array<string, array{0: array<string, mixed>, 1: bool, 2: array<string, string|true>}>
   *   The cases.
   */
  public static function assets(): array {
    return [
      'a module script' => [['attributes' => ['type' => 'module']], TRUE, ['type' => 'module']],
      'defer and crossorigin' => [
        ['attributes' => ['defer' => TRUE, 'crossorigin' => 'anonymous', 'data-x' => 'ignored']],
        TRUE,
        ['defer' => TRUE, 'crossorigin' => 'anonymous'],
      ],
      'an attribute switched off' => [['attributes' => ['defer' => FALSE, 'async' => TRUE]], TRUE, ['async' => TRUE]],
      'a script with no attributes' => [['data' => 'a.js'], TRUE, []],
      'attributes that are not an array' => [['attributes' => 'junk'], TRUE, []],
      'a print stylesheet' => [['media' => 'print'], FALSE, ['media' => 'print']],
      'a stylesheet for all media' => [['media' => 'all'], FALSE, []],
      'a stylesheet with no media' => [['data' => 'a.css'], FALSE, []],
      'media that is not a string' => [['media' => ['print']], FALSE, []],
      'a stylesheet ignores script attributes' => [['attributes' => ['type' => 'module']], FALSE, []],
    ];
  }

}
