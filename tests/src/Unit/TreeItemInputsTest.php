<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Unit;

use Drupal\canvas_view_template\Render\TreeItemInputs;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reading a tree item's settings, whichever form Canvas gives them in.
 */
#[CoversClass(TreeItemInputs::class)]
#[Group('canvas_view_template')]
final class TreeItemInputsTest extends UnitTestCase {

  /**
   * Settings come back as an array, whatever form they were stored in.
   *
   * @param array<string, mixed> $item
   *   The tree item.
   * @param array<string, mixed> $expected
   *   The settings.
   */
  #[DataProvider('items')]
  public function testOf(array $item, array $expected): void {
    self::assertSame($expected, TreeItemInputs::of($item));
  }

  /**
   * Tree items and their settings.
   *
   * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
   *   The cases.
   */
  public static function items(): array {
    return [
      'an array' => [['inputs' => ['limit' => 3]], ['limit' => 3]],
      'a JSON string' => [['inputs' => '{"limit":3,"offset":1}'], ['limit' => 3, 'offset' => 1]],
      'no settings' => [[], []],
      'null' => [['inputs' => NULL], []],
      'a string that is not JSON' => [['inputs' => 'junk'], []],
      'JSON that is not an object' => [['inputs' => '3'], []],
      'an empty string' => [['inputs' => ''], []],
    ];
  }

}
