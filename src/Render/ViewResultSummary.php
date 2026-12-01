<?php

declare(strict_types=1);

namespace Drupal\canvas_view_template\Render;

use Drupal\canvas_view_template\Plugin\Canvas\ComponentSource\ViewTemplateSummary;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\views\ViewExecutable;

/**
 * Works out the numbers for a "View result summary".
 *
 * Uses the same tokens as the Views "Result summary" area.
 *
 * @see \Drupal\views\Plugin\views\area\Result::render()
 * @see \Drupal\canvas_view_template\Plugin\Canvas\ComponentSource\ViewTemplateSummary
 */
final class ViewResultSummary {

  /**
   * The tokens a summary's format can use, with what each means.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Descriptions, keyed by token.
   */
  public static function tokens(): array {
    return [
      '@start' => new TranslatableMarkup('the first item shown on this page'),
      '@end' => new TranslatableMarkup('the last item shown on this page'),
      '@total' => new TranslatableMarkup('the total number of items'),
      '@label' => new TranslatableMarkup('the name of the view'),
      '@per_page' => new TranslatableMarkup('the number of items per page'),
      '@current_page' => new TranslatableMarkup('the current page number'),
      '@current_record_count' => new TranslatableMarkup('the number of items on this page'),
      '@page_count' => new TranslatableMarkup('the number of pages'),
    ];
  }

  /**
   * Whether a tree places a summary whose format needs the total row count.
   *
   * Only @total, @end and @page_count do; counting costs a COUNT query.
   *
   * @param array<int, array<string, mixed>> $tree
   *   The component tree items.
   */
  public static function needsTotal(array $tree): bool {
    foreach ($tree as $item) {
      if (($item['component_id'] ?? NULL) !== ViewTemplateRenderer::VIEW_SUMMARY_COMPONENT_ID) {
        continue;
      }
      $format = TreeItemInputs::of($item)[ViewTemplateSummary::INPUT_FORMAT] ?? ViewTemplateSummary::DEFAULT_FORMAT;
      if (!\is_string($format)) {
        $format = ViewTemplateSummary::DEFAULT_FORMAT;
      }
      foreach (['@total', '@end', '@page_count'] as $token) {
        if (\str_contains($format, $token)) {
          return TRUE;
        }
      }
    }
    return FALSE;
  }

  /**
   * The values of each token for a View that has been executed.
   *
   * @return array<string, string>
   *   Values keyed by token. Empty if the View has no results to summarize.
   */
  public static function collect(ViewExecutable $view): array {
    $current_page = (int) $view->getCurrentPage() + 1;
    $per_page = (int) $view->getItemsPerPage();
    // Not every pager counts the total: fall back to this page's results.
    $total = (int) ($view->total_rows ?? \count($view->result));
    if ($total === 0) {
      return [];
    }
    if ($per_page === 0) {
      $page_count = 1;
      $start = 1;
      $end = $total;
    }
    else {
      $page_count = (int) \ceil($total / $per_page);
      $start = ($current_page - 1) * $per_page + 1;
      $end = \min($current_page * $per_page, $total);
    }
    return [
      '@start' => (string) $start,
      '@end' => (string) $end,
      '@total' => (string) $total,
      '@label' => (string) $view->storage->label(),
      '@per_page' => (string) $per_page,
      '@current_page' => (string) $current_page,
      '@current_record_count' => (string) ($end - $start + 1),
      '@page_count' => (string) $page_count,
    ];
  }

}
