<?php

declare(strict_types=1);

namespace Drupal\canvas_view_template;

use Drupal\canvas\Entity\Component;
use Drupal\canvas\Entity\Folder;
use Drupal\canvas_view_template\Entity\ViewTemplate;
use Drupal\Core\Config\ConfigInstallerInterface;
use Drupal\Core\Config\ConfigManagerInterface;
use Drupal\Core\Config\Entity\ConfigEntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Config\StorageInterface;
use Drupal\Core\Extension\ConfigImportModuleUninstallValidatorInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Blocks uninstall while something still depends on what this module adds.
 *
 * Two things do. Views depend on the module that provides their style, with a
 * template chosen or not, so uninstalling would delete those Views with all
 * their other displays. And the module's components are ordinary Library
 * components, which an editor can place in a page template or a pattern;
 * deleting them would leave those trees pointing at nothing. Canvas's own
 * validator covers content that places them.
 *
 * A config import that removes the module is checked against the incoming
 * config instead: it is fine when the Views and trees go too.
 */
final class ViewTemplateUninstallValidator implements ConfigImportModuleUninstallValidatorInterface {

  use StringTranslationTrait;

  private const LISTED = 10;

  public function __construct(
    private readonly ViewTemplateUsage $usage,
    private readonly ConfigManagerInterface $configManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigInstallerInterface $configInstaller,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function validate($module): array {
    // During a config import the incoming config was checked already, by
    // ::validateConfigImport(), and the Views are deleted after the module.
    if ($module !== 'canvas_view_template' || $this->configInstaller->isSyncing()) {
      return [];
    }
    return $this->reasons($this->usage->displaysWithStyle(), $this->otherTreesUsingTheComponents());
  }

  /**
   * {@inheritdoc}
   */
  public function validateConfigImport(string $module, StorageInterface $source_storage): array {
    if ($module !== 'canvas_view_template') {
      return [];
    }
    return $this->reasons($this->usage->displaysWithStyleIn($source_storage), $this->otherTreesUsingTheComponents($source_storage));
  }

  /**
   * The messages for the Views and trees that would be left behind.
   *
   * @param list<array{view: string, display: string, label: string, url: string}> $displays
   *   Displays whose Format is this module's.
   * @param list<string> $trees
   *   Labels of other config that uses the components.
   *
   * @return list<string>
   *   The reasons, empty when nothing is in the way.
   */
  private function reasons(array $displays, array $trees): array {
    $reasons = [];
    $labels = \array_values(\array_unique(\array_column($displays, 'label')));
    if ($labels !== []) {
      $reasons[] = (string) $this->t('Uninstalling would delete the Views whose Format is Canvas view template. Change the Format of these displays first: @displays.', ['@displays' => $this->shorten($labels)]);
    }
    if ($trees !== []) {
      $reasons[] = (string) $this->t('Uninstalling would delete components that these also place. Remove them there first: @trees.', ['@trees' => $this->shorten($trees)]);
    }
    return $reasons;
  }

  /**
   * Labels of the config entities, other than view templates, that use them.
   *
   * @param \Drupal\Core\Config\StorageInterface|null $source
   *   Incoming config of an import, or NULL for the active config.
   *
   * @return list<string>
   *   Labels, sorted; empty when none does.
   */
  private function otherTreesUsingTheComponents(?StorageInterface $source = NULL): array {
    $names = [];
    foreach ($this->entityTypeManager->getStorage(Component::ENTITY_TYPE_ID)->loadByProperties(['provider' => 'canvas_view_template']) as $component) {
      $names[] = $component->getConfigDependencyName();
    }
    if ($names === []) {
      return [];
    }
    $components_prefix = $this->configPrefix(Component::ENTITY_TYPE_ID);
    $templates_prefix = $this->configPrefix(ViewTemplate::ENTITY_TYPE_ID);
    $folders_prefix = $this->configPrefix(Folder::ENTITY_TYPE_ID);
    // The components themselves, view templates, and the library folder that
    // lists the components all go with the module.
    $goes_too = static fn (string $name): bool => \str_starts_with($name, $components_prefix) || \str_starts_with($name, $templates_prefix) || \str_starts_with($name, $folders_prefix);
    $labels = [];
    if ($source !== NULL) {
      foreach ($source->listAll() as $name) {
        $data = $source->read($name);
        if ($goes_too($name) || !\is_array($data) || !\is_array($data['dependencies']['config'] ?? NULL) || \array_intersect($names, $data['dependencies']['config']) === []) {
          continue;
        }
        $labels[] = \is_string($data['label'] ?? NULL) ? $data['label'] : $name;
      }
    }
    else {
      foreach ($this->configManager->findConfigEntityDependencies('config', $names) as $dependency) {
        $name = $dependency->getConfigDependencyName();
        if ($goes_too($name)) {
          continue;
        }
        $entity = $this->configManager->loadConfigEntityByName($name);
        $labels[] = (string) ($entity?->label() ?? $name);
      }
    }
    $labels = \array_values(\array_unique($labels));
    \sort($labels);
    return $labels;
  }

  /**
   * The start of the config names of a config entity type, dot included.
   */
  private function configPrefix(string $entity_type_id): string {
    $definition = $this->entityTypeManager->getDefinition($entity_type_id);
    \assert($definition instanceof ConfigEntityTypeInterface);
    return $definition->getConfigPrefix() . '.';
  }

  /**
   * Joins the first few labels and counts the rest.
   *
   * @param list<string> $labels
   *   The labels.
   */
  private function shorten(array $labels): string {
    $shown = \implode(', ', \array_slice($labels, 0, self::LISTED));
    $more = \count($labels) - self::LISTED;
    return $more > 0 ? $shown . ' ' . $this->t('and @count more', ['@count' => $more]) : $shown;
  }

}
