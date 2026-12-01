<?php

declare(strict_types=1);

namespace Drupal\canvas_view_template;

use Drupal\canvas_view_template\Plugin\views\style\ViewTemplateStyle;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * Finds the View displays that render through a view template.
 *
 * A display has no config dependency on its template (that would delete the
 * View with the template), so usage is found by reading each display's
 * effective Format settings from the Views' config. No View is built: this
 * runs for the panel, the delete check and several forms.
 */
class ViewTemplateUsage {

  public function __construct(
    private readonly ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Whether an account may see a View display, or any display of a View.
   *
   * Used to keep names of Views the account cannot access out of lists.
   *
   * @param string $view_id
   *   The View.
   * @param string|null $display_id
   *   The display, or NULL for "any display of the View".
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account.
   */
  public function canSee(string $view_id, ?string $display_id, AccountInterface $account): bool {
    if ($account->hasPermission('administer views')) {
      return TRUE;
    }
    $view = $this->entityTypeManager->getStorage('view')->load($view_id);
    if ($view === NULL) {
      return FALSE;
    }
    // ViewExecutable::access() treats NULL as "no displays".
    $displays = $display_id !== NULL ? [$display_id] : \array_keys($view->get('display'));
    // getExecutable() is on View, not the entity interface phpstan sees.
    // @phpstan-ignore-next-line method.notFound
    return $view->getExecutable()->access($displays, $account);
  }

  /**
   * Drops the entries the account cannot see, and Views UI links it cannot use.
   *
   * @param list<array{view: string, display: string, label: string, url: string}> $entries
   *   Entries from ::displaysUsing() or ::displaysByTemplate().
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The account.
   *
   * @return list<array{view: string, display: string, label: string, url: string}>
   *   The entries for the account.
   */
  public function visibleTo(array $entries, AccountInterface $account): array {
    $visible = [];
    foreach ($entries as $entry) {
      if (!$this->canSee($entry['view'], $entry['display'], $account)) {
        continue;
      }
      if (!$account->hasPermission('administer views')) {
        $entry['url'] = '';
      }
      $visible[] = $entry;
    }
    return $visible;
  }

  /**
   * The View displays using a view template.
   *
   * @return list<array{view: string, display: string, label: string, url: string}>
   *   Each display's ids, label and Views UI edit URL (empty without Views UI).
   */
  public function displaysUsing(string $template_id): array {
    return $this->displaysByTemplate()[$template_id] ?? [];
  }

  /**
   * The View displays using each view template, in one pass over the Views.
   *
   * Not memoized: a View saved earlier in the request must count. Disabled
   * Views count too. A display that does not override the Format uses the
   * default display's. The default display is listed only when no other
   * display inherits its Format, so a template is never hidden from the delete
   * lock and inheriting displays are not listed twice.
   *
   * @return array<string, list<array{view: string, display: string, label: string, url: string}>>
   *   Keyed by template id; templates no display uses are absent.
   */
  public function displaysByTemplate(): array {
    return $this->scan(FALSE);
  }

  /**
   * The View displays whose Format is this module's, whatever template it has.
   *
   * A View depends on the module that provides its style whether or not a
   * template is chosen, so uninstalling deletes these Views even when the
   * template is "- None -". Not memoized, for the same reason as
   * ::displaysByTemplate().
   *
   * @return list<array{view: string, display: string, label: string, url: string}>
   *   Each display's ids, label and Views UI edit URL (empty without Views UI).
   */
  public function displaysWithStyle(): array {
    return $this->scan(TRUE)[''] ?? [];
  }

  /**
   * The same as ::displaysWithStyle(), for config that is about to be imported.
   *
   * @param \Drupal\Core\Config\StorageInterface $source
   *   The storage a config import reads from.
   *
   * @return list<array{view: string, display: string, label: string, url: string}>
   *   Each display's ids, label and Views UI edit URL (empty without Views UI).
   */
  public function displaysWithStyleIn(StorageInterface $source): array {
    $views = [];
    foreach ($source->listAll('views.view.') as $name) {
      $data = $source->read($name);
      if (\is_array($data)) {
        $views[] = $data;
      }
    }
    return $this->scanViews($views, TRUE)[''] ?? [];
  }

  /**
   * One pass over the Views, for either of the two questions above.
   *
   * @param bool $any_template
   *   TRUE to key every display with this module's style under '', FALSE to key
   *   those with a template chosen by that template's id.
   *
   * @return array<string, list<array{view: string, display: string, label: string, url: string}>>
   *   The displays, sorted by label.
   */
  private function scan(bool $any_template): array {
    $views = [];
    foreach ($this->configFactory->loadMultiple($this->configFactory->listAll('views.view.')) as $config) {
      $views[] = $config->getRawData();
    }
    return $this->scanViews($views, $any_template);
  }

  /**
   * Finds the displays in the given Views' raw config, as ::scan() describes.
   *
   * @param list<array<mixed>> $views
   *   Raw View config; anything may be in it, it can come from an import.
   * @param bool $any_template
   *   As for ::scan().
   *
   * @return array<string, list<array{view: string, display: string, label: string, url: string}>>
   *   The displays, sorted by label.
   */
  private function scanViews(array $views, bool $any_template): array {
    $found = [];
    foreach ($views as $view) {
      $displays = $view['display'] ?? NULL;
      if (!\is_array($displays) || !\is_array($displays['default'] ?? NULL)) {
        continue;
      }
      $view_id = (string) ($view['id'] ?? '');
      $view_label = (string) ($view['label'] ?? '');
      $default_template = $this->styleKey($displays['default']['display_options']['style'] ?? NULL, $any_template);
      $inherited = FALSE;
      foreach ($displays as $display_id => $display) {
        if ($display_id === 'default' || !\is_array($display)) {
          continue;
        }
        $options = \is_array($display['display_options'] ?? NULL) ? $display['display_options'] : [];
        // As in core's DisplayPluginBase, `defaults.style` is TRUE unless the
        // config says otherwise: a style set without turning that off is
        // ignored, and the default display's is used.
        $inherits = (bool) ($options['defaults']['style'] ?? TRUE);
        $template_id = $inherits ? $default_template : $this->styleKey($options['style'] ?? NULL, $any_template);
        $inherited = $inherited || ($inherits && $default_template !== NULL);
        if ($template_id !== NULL) {
          $found[$template_id][] = $this->entry($view_id, $view_label, (string) $display_id, $display);
        }
      }
      if ($default_template !== NULL && !$inherited) {
        $found[$default_template][] = $this->entry($view_id, $view_label, 'default', $displays['default']);
      }
    }
    return \array_map(static function (array $list): array {
      \usort($list, static fn (array $a, array $b): int => \strcmp($a['label'], $b['label']));
      return $list;
    }, $found);
  }

  /**
   * What to file a display under: its template id, or '' for any template.
   */
  private function styleKey(mixed $style, bool $any_template): ?string {
    if ($any_template) {
      return \is_array($style) && ($style['type'] ?? NULL) === ViewTemplateStyle::PLUGIN_ID ? '' : NULL;
    }
    return $this->templateId($style);
  }

  /**
   * The template a style option names, if it is this module's style.
   */
  private function templateId(mixed $style): ?string {
    if (!\is_array($style) || ($style['type'] ?? NULL) !== ViewTemplateStyle::PLUGIN_ID) {
      return NULL;
    }
    $template_id = $style['options'][ViewTemplateStyle::OPTION_KEY] ?? NULL;
    return \is_string($template_id) && $template_id !== '' ? $template_id : NULL;
  }

  /**
   * One display's entry in the usage list.
   *
   * @return array{view: string, display: string, label: string, url: string}
   *   The ids, label and edit URL.
   */
  private function entry(string $view_id, string $view_label, string $display_id, array $display): array {
    return [
      'view' => $view_id,
      'display' => $display_id,
      'label' => $view_label . ': ' . ($display['display_title'] ?? $display_id),
      'url' => $this->editUrl($view_id, $display_id),
    ];
  }

  /**
   * The Views UI edit page of a display, or an empty string.
   */
  private function editUrl(string $view_id, string $display_id): string {
    try {
      return Url::fromRoute('entity.view.edit_display_form', ['view' => $view_id, 'display_id' => $display_id])->toString();
    }
    catch (RouteNotFoundException) {
      return '';
    }
  }

}
