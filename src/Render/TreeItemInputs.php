<?php

declare(strict_types=1);

namespace Drupal\canvas_view_template\Render;

/**
 * Reads the stored settings of a component tree item.
 *
 * `ComponentTreeItemList::getValue()` gives an item's `inputs` as an array
 * until Canvas has made that property an object, and as a JSON string after.
 * Settings read as an array when a string came back would silently fall back
 * to their defaults, so every reader goes through here.
 */
final class TreeItemInputs {

  /**
   * The settings of a tree item.
   *
   * @param array<string, mixed> $item
   *   A tree item, as `getValue()` returns it.
   *
   * @return array<string, mixed>
   *   The settings, or an empty array when there are none or they are junk.
   */
  public static function of(array $item): array {
    $inputs = $item['inputs'] ?? [];
    if (\is_string($inputs)) {
      $inputs = \json_decode($inputs, TRUE);
    }
    return \is_array($inputs) ? $inputs : [];
  }

}
