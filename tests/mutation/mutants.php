<?php

/**
 * @file
 * The changes the mutation runner makes, one at a time.
 *
 * Each entry breaks the module in one way that a test should notice. This is a
 * curated list of behaviours that matter, not every change a tool could make.
 *
 * Keys:
 * - description: What the change breaks.
 * - file: The file to change, relative to the module.
 * - find: The exact text to replace. Single line.
 * - replace: What to put there.
 * - count: How many times `find` must occur (default 1). The runner stops if
 *   the file no longer matches, so a refactor cannot leave a change unapplied.
 * - tests: Test files that must fail, relative to the module.
 */

declare(strict_types=1);

$kernel = 'tests/src/Kernel/';

return [
  'rowset-ignores-offset' => [
    'description' => "A repeater's offset is ignored.",
    'file' => 'src/Render/RowSet.php',
    'find' => '\array_slice($this->renders, $offset, $limit)',
    'replace' => '\array_slice($this->renders, 0, $limit)',
    'tests' => [$kernel . 'ViewTemplateRendererEdgeCasesTest.php'],
  ],
  'rowset-ignores-limit' => [
    'description' => "A repeater's limit is ignored.",
    'file' => 'src/Render/RowSet.php',
    'find' => '\array_slice($this->renders, $offset, $limit)',
    'replace' => '\array_slice($this->renders, $offset)',
    'tests' => [$kernel . 'ViewTemplateRendererEdgeCasesTest.php'],
  ],
  'limit-zero-is-a-limit' => [
    'description' => 'A limit of 0 shows nothing instead of meaning no limit.',
    'file' => 'src/Plugin/Canvas/ComponentSource/ViewTemplateRepeater.php',
    'find' => '$limit !== NULL && $limit > 0 ? $limit : NULL',
    'replace' => '$limit !== NULL && $limit >= 0 ? $limit : NULL',
    'tests' => [$kernel . 'ViewTemplateRendererEdgeCasesTest.php'],
  ],
  'page-condition-mode-ignored' => [
    'description' => "A repeater's page condition never applies.",
    'file' => 'src/Plugin/Canvas/ComponentSource/ViewTemplateRepeater.php',
    'find' => "'mode' => \\in_array(\$mode, [self::PAGE_CONDITION_ONLY, self::PAGE_CONDITION_EXCEPT], TRUE) ? \$mode : self::PAGE_CONDITION_ALL,",
    'replace' => "'mode' => self::PAGE_CONDITION_ALL,",
    'tests' => [$kernel . 'ViewTemplateRendererEdgeCasesTest.php'],
  ],
  'nested-repeater-allowed' => [
    'description' => 'A repeater inside another repeater is no longer reported.',
    'file' => 'src/Plugin/Validation/Constraint/ViewTemplateNoNestedRepeaterConstraintValidator.php',
    'find' => '$component_id === self::VIEW_REPEATER_COMPONENT_ID',
    'replace' => '$component_id !== self::VIEW_REPEATER_COMPONENT_ID',
    'tests' => [$kernel . 'ViewTemplateRepeaterContentsTest.php'],
  ],
  'not-first-page-inverted' => [
    'description' => '"Not the first page" shows on the first page.',
    'file' => 'src/Render/ViewConditions.php',
    'find' => "self::NOT_FIRST_PAGE => empty(\$facts['first_page']),",
    'replace' => "self::NOT_FIRST_PAGE => !empty(\$facts['first_page']),",
    'tests' => [$kernel . 'ViewTemplateConditionTest.php'],
  ],
  'attachments-need-both' => [
    'description' => '"Has attachments" needs both attachments, not either.',
    'file' => 'src/Render/ViewConditions.php',
    'find' => "!empty(\$areas['attachment_before']) || !empty(\$areas['attachment_after'])",
    'replace' => "!empty(\$areas['attachment_before']) && !empty(\$areas['attachment_after'])",
    'tests' => [$kernel . 'ViewTemplateConditionTest.php'],
  ],
  'grouped-filter-identifier' => [
    'description' => 'A grouped exposed filter is looked up under the wrong name.',
    'file' => 'src/Render/ViewConditions.php',
    'find' => '$filter->isAGroup()',
    'replace' => 'FALSE',
    'tests' => [$kernel . 'ViewTemplateHardeningTest.php'],
  ],
  'item-links-ignore-access' => [
    'description' => 'Items link to pages the visitor cannot view.',
    'file' => 'src/Render/ViewItemUrls.php',
    'find' => 'if (!$access->isAllowed()) {',
    'replace' => 'if (FALSE) {',
    'tests' => [$kernel . 'ViewTemplateHardeningTest.php'],
  ],
  'summary-text-unescaped' => [
    'description' => 'The result summary format is output as markup, not text.',
    'file' => 'src/Plugin/Canvas/ComponentSource/ViewTemplateSummary.php',
    'find' => "\$text = ['#plain_text' => ",
    'replace' => "\$text = ['#markup' => ",
    'tests' => [$kernel . 'ViewTemplateSummaryTest.php'],
  ],
  'template-cache-tag-dropped' => [
    'description' => "A View's output no longer depends on its view template.",
    'file' => 'src/Hook/ViewTemplateThemeHooks.php',
    'find' => '? CacheableMetadata::createFromObject($view_template)',
    'replace' => '? new CacheableMetadata()',
    'tests' => [
      $kernel . 'ViewTemplateFrontEndCacheTest.php',
      $kernel . 'ViewTemplateHardeningTest.php',
    ],
  ],
  'delete-lock-never-forbids' => [
    'description' => 'A template that Views use can be deleted.',
    'file' => 'src/Entity/ViewTemplateAccessControlHandler.php',
    'find' => 'return AccessResult::forbidden(PlainTextOutput',
    'replace' => 'return AccessResult::allowed(); return AccessResult::forbidden(PlainTextOutput',
    'tests' => [$kernel . 'ViewTemplatePanelBackendTest.php'],
  ],
  'delete-lock-reason-escaped' => [
    'description' => 'View names in the delete-lock message are HTML-escaped.',
    'file' => 'src/Entity/ViewTemplateAccessControlHandler.php',
    'find' => 'PlainTextOutput::renderFromHtml(',
    'replace' => '(string) (',
    'tests' => [$kernel . 'ViewTemplateMarkupSafetyTest.php'],
  ],
  'usage-shows-restricted-views' => [
    'description' => 'Views a user cannot access are named in the usage list.',
    'file' => 'src/ViewTemplateUsage.php',
    'find' => 'return $view->getExecutable()->access($displays, $account);',
    'replace' => 'return TRUE;',
    'tests' => [$kernel . 'ViewTemplatePanelBackendTest.php'],
  ],
  'usage-routes-cacheable' => [
    'description' => 'The usage routes can be cached by the browser or a proxy.',
    'file' => 'src/Controller/ViewTemplateUsageController.php',
    'find' => "'no-store, private'",
    'replace' => "'private'",
    'count' => 2,
    'tests' => [$kernel . 'ViewTemplatePanelBackendTest.php'],
  ],
  'duplicate-conflict-status' => [
    'description' => 'A taken machine name returns 422 instead of 409.',
    'file' => 'src/Controller/ViewTemplateDuplicateController.php',
    'find' => "['@id' => \$id]), 409)",
    'replace' => "['@id' => \$id]), 422)",
    'tests' => [$kernel . 'ViewTemplatePanelBackendTest.php'],
  ],
  'duplicate-without-csrf' => [
    'description' => 'Duplicating a template no longer needs a CSRF token.',
    'file' => 'canvas_view_template.routing.yml',
    'find' => "    _csrf_request_header_token: 'TRUE'",
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplateRouteAccessTest.php'],
  ],
  'schema-hook-adds-nothing' => [
    'description' => "Canvas's schema is not told about this module's sources.",
    'file' => 'src/Hook/ViewTemplateSchemaHooks.php',
    'find' => '...self::sourcePluginIds(),',
    'replace' => '',
    'tests' => [
      'tests/src/Unit/ViewTemplateSchemaHooksTest.php',
      $kernel . 'ViewTemplateWithoutDevModeTest.php',
    ],
  ],
  'items-wrapped-by-default' => [
    'description' => 'A repeater wraps its items although the setting is off.',
    'file' => 'src/Plugin/Canvas/ComponentSource/ViewTemplateRepeater.php',
    'find' => "'wrap' => \\filter_var(\$settings[self::INPUT_WRAP_ITEMS] ?? FALSE,",
    'replace' => "'wrap' => \\filter_var(\$settings[self::INPUT_WRAP_ITEMS] ?? TRUE,",
    'tests' => [$kernel . 'ViewTemplateRendererTest.php'],
  ],
  'last-item-not-marked' => [
    'description' => 'The last wrapped item is not marked as last.',
    'file' => 'src/Render/ViewTemplateRenderer.php',
    'find' => 'if ($position === $count) {',
    'replace' => 'if (FALSE) {',
    'tests' => [$kernel . 'ViewTemplateRendererTest.php'],
  ],
  'install-leaves-source-list-stale' => [
    'description' => "Installing no longer refreshes Canvas's cached list of sources.",
    'file' => 'src/Hook/ViewTemplateInstallHooks.php',
    'find' => '$this->componentSourceManager->clearCachedDefinitions();',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplateLifecycleTest.php'],
  ],
  'page-template-disabled-still-used' => [
    'description' => 'A disabled page template is used for a display.',
    'file' => 'src/EventSubscriber/ViewTemplatePageVariantSelectorSubscriber.php',
    'find' => 'if (!$variant instanceof PageVariant || !$variant->status()) {',
    'replace' => 'if (!$variant instanceof PageVariant) {',
    'tests' => [$kernel . 'ViewTemplatePageVariantSelectorSubscriberTest.php'],
  ],
  'page-template-applied-on-admin-routes' => [
    'description' => 'A display\'s page template is applied on admin routes too.',
    'file' => 'src/EventSubscriber/ViewTemplatePageVariantSelectorSubscriber.php',
    'find' => 'if ($this->adminContext->isAdminRoute($route)) {',
    'replace' => 'if (FALSE) {',
    'tests' => [$kernel . 'ViewTemplatePageVariantSelectorSubscriberTest.php'],
  ],
  'preview-with-any-display' => [
    'description' => 'A feed or attachment can be chosen to preview with.',
    'file' => 'src/Preview/ViewTemplatePreviewSelection.php',
    'find' => '&& \\in_array($display[\'display_plugin\'] ?? NULL, self::PREVIEWABLE_DISPLAY_PLUGINS, TRUE)',
    'replace' => '&& TRUE',
    'tests' => [$kernel . 'ViewTemplateHardeningTest.php'],
  ],
  'page-condition-only-ignored' => [
    'description' => 'A repeater set to show on one page shows on all.',
    'file' => 'src/Render/ViewTemplateRenderer.php',
    'find' => '$excluded_by_only = $mode === ViewTemplateRepeater::PAGE_CONDITION_ONLY && $current_page_1_based !== $page;',
    'replace' => '$excluded_by_only = FALSE;',
    'tests' => [$kernel . 'ViewTemplateRendererTest.php'],
  ],
  'uninstall-never-blocked' => [
    'description' => 'Uninstalling is allowed while a display uses a template.',
    'file' => 'src/ViewTemplateUninstallValidator.php',
    'find' => 'if ($module !== \'canvas_view_template\') {',
    'replace' => 'if (TRUE) {',
    'tests' => [$kernel . 'ViewTemplateUsageTest.php'],
  ],
  'style-without-flag-counts-as-own' => [
    'description' => 'A style set without turning off inheritance counts as the display\'s own.',
    'file' => 'src/ViewTemplateUsage.php',
    'find' => '$inherits = (bool) ($options[\'defaults\'][\'style\'] ?? TRUE);',
    'replace' => '$inherits = (bool) ($options[\'defaults\'][\'style\'] ?? !isset($options[\'style\']));',
    'tests' => [$kernel . 'ViewTemplateUsageTest.php'],
  ],
  'json-settings-ignored' => [
    'description' => 'Settings that come back as a JSON string are read as none.',
    'file' => 'src/Render/TreeItemInputs.php',
    'find' => '$inputs = \\json_decode($inputs, TRUE);',
    'replace' => '$inputs = [];',
    'tests' => ['tests/src/Unit/TreeItemInputsTest.php'],
  ],
  'delete-lock-reason-shared-between-users' => [
    'description' => 'The delete lock\'s reason is cached for every user alike.',
    'file' => 'src/Entity/ViewTemplateAccessControlHandler.php',
    'find' => '->cachePerUser()',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplatePanelBackendTest.php'],
  ],
  'page-condition-except-ignored' => [
    'description' => 'A repeater set to hide on one page shows there.',
    'file' => 'src/Render/ViewTemplateRenderer.php',
    'find' => '$excluded_by_except = $mode === ViewTemplateRepeater::PAGE_CONDITION_EXCEPT && $current_page_1_based === $page;',
    'replace' => '$excluded_by_except = FALSE;',
    'tests' => [$kernel . 'ViewTemplateRendererTest.php'],
  ],
  'usage-not-sorted-by-label' => [
    'description' => 'Displays using a template come back in config order.',
    'file' => 'src/ViewTemplateUsage.php',
    'find' => '\\usort($list, static fn (array $a, array $b): int => \\strcmp($a[\'label\'], $b[\'label\']));',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplateUsageTest.php'],
  ],
  'duplicate-response-cacheable' => [
    'description' => 'The duplicate response can be cached.',
    'file' => 'src/Controller/ViewTemplateDuplicateController.php',
    'find' => '$response->headers->set(\'Cache-Control\', \'no-store, private\');',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplatePanelBackendTest.php'],
  ],
  'duplicate-loses-status' => [
    'description' => 'Duplicating a disabled template gives an enabled copy.',
    'file' => 'src/Controller/ViewTemplateDuplicateController.php',
    'find' => '\'status\' => $source->status(),',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplatePanelBackendTest.php'],
  ],
  'summary-title-trusts-config' => [
    'description' => 'The Views Format summary loads whatever is saved as the template.',
    'file' => 'src/Plugin/views/style/ViewTemplateStyle.php',
    'find' => '$template = \\is_string($id) && $id !== \'\' ? $this->entityTypeManager->getStorage(ViewTemplate::ENTITY_TYPE_ID)->load($id) : NULL;',
    'replace' => '$template = $id !== NULL ? $this->entityTypeManager->getStorage(ViewTemplate::ENTITY_TYPE_ID)->load($id) : NULL;',
    'tests' => [$kernel . 'ViewTemplateStyleTest.php'],
  ],
  'panel-link-for-everyone' => [
    'description' => 'Everyone who edits Views sees the link to the panel and the dot before it.',
    'file' => 'src/Plugin/views/style/ViewTemplateStyle.php',
    'find' => '\'#access\' => $this->currentUser->hasPermission(ViewTemplate::ADMIN_PERMISSION),',
    'replace' => '\'#access\' => TRUE,',
    'count' => 2,
    'tests' => [$kernel . 'ViewTemplateStyleTest.php'],
  ],
  'wrapper-stylesheet-dropped' => [
    'description' => 'A wrapped item no longer brings the stylesheet that gives it no box.',
    'file' => 'src/Render/ViewTemplateRenderer.php',
    'find' => '\'#attached\' => [\'library\' => [\'canvas_view_template/item\']],',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplateRendererTest.php'],
  ],
  'preview-lists-disabled-displays' => [
    'description' => 'A disabled display is offered to preview with.',
    'file' => 'src/Form/ViewTemplatePreviewForm.php',
    'find' => '&& ($display[\'display_options\'][\'enabled\'] ?? TRUE) !== FALSE',
    'replace' => '&& TRUE',
    'tests' => [$kernel . 'ViewTemplateHardeningTest.php'],
  ],
  'client-save-ignores-the-tree' => [
    'description' => 'Saving from the editor drops the component tree.',
    'file' => 'src/Entity/ViewTemplate.php',
    'find' => '$this->setComponentTree($data[\'component_tree\'] ?? []);',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplateClientSideTest.php'],
  ],
  'uninstall-ignores-a-format-without-template' => [
    'description' => 'Uninstall is allowed while a display uses the Format with no template.',
    'file' => 'src/ViewTemplateUninstallValidator.php',
    'find' => 'return $this->reasons($this->usage->displaysWithStyle(), $this->otherTreesUsingTheComponents());',
    'replace' => 'return $this->reasons(\\array_merge(...\\array_values($this->usage->displaysByTemplate())), $this->otherTreesUsingTheComponents());',
    'tests' => [$kernel . 'ViewTemplateUsageTest.php'],
  ],
  'uninstall-ignores-other-trees' => [
    'description' => 'Uninstall is allowed while a page template places these components.',
    'file' => 'src/ViewTemplateUninstallValidator.php',
    'find' => '$this->usage->displaysWithStyle(), $this->otherTreesUsingTheComponents());',
    'replace' => '$this->usage->displaysWithStyle(), []);',
    'tests' => [$kernel . 'ViewTemplateUsageTest.php'],
  ],
  'uninstall-blocks-config-import-of-removed-views' => [
    'description' => 'A config import that removes the module and its Views is refused.',
    'file' => 'src/ViewTemplateUninstallValidator.php',
    'find' => 'displaysWithStyleIn($source_storage)',
    'replace' => 'displaysWithStyle()',
    'tests' => [$kernel . 'ViewTemplateUsageTest.php'],
  ],
  'uninstall-blocks-during-config-import' => [
    'description' => 'The module cannot be uninstalled by a config import, because the Views still exist then.',
    'file' => 'src/ViewTemplateUninstallValidator.php',
    'find' => ' || $this->configInstaller->isSyncing()',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplateUsageTest.php'],
  ],
  'live-preview-drops-view-libraries' => [
    'description' => 'The live preview forgets the libraries the view attached.',
    'file' => 'src/Controller/ViewTemplateLivePreviewController.php',
    'find' => '->merge($context->pop())->applyTo($build);',
    'replace' => '->applyTo($build);',
    'tests' => [$kernel . 'ViewTemplateLivePreviewAssetsTest.php', $kernel . 'ViewTemplatePreviewTest.php'],
  ],
  'live-preview-style-options-lost' => [
    'description' => 'The live preview sends stylesheets without their media.',
    'file' => 'src/Controller/ViewTemplateLivePreviewController.php',
    'find' => '\'styleOptions\' => $this->options($css, FALSE) ?: new \\stdClass(),',
    'replace' => '\'styleOptions\' => new \\stdClass(),',
    'tests' => [$kernel . 'ViewTemplateLivePreviewAssetsTest.php'],
  ],
  'style-always-needs-fields' => [
    'description' => 'The Format demands fields even with a Rendered entity row.',
    'file' => 'src/Plugin/views/style/ViewTemplateStyle.php',
    'find' => 'protected $usesRowPlugin = TRUE;',
    'replace' => 'protected $usesRowPlugin = TRUE; protected $usesFields = TRUE;',
    'tests' => [$kernel . 'ViewTemplateStyleTest.php'],
  ],
  'live-preview-import-map-not-sent' => [
    'description' => 'The live preview sends no import map with its content.',
    'file' => 'src/Controller/ViewTemplateLivePreviewController.php',
    'find' => '\'importMap\' => self::importMapFrom($build[\'#attached\'] ?? []) ?: new \\stdClass(),',
    'replace' => '\'importMap\' => new \\stdClass(),',
    'tests' => [$kernel . 'ViewTemplateLivePreviewAssetsTest.php'],
  ],
  'live-preview-script-options-lost' => [
    'description' => 'The live preview sends scripts without their module type.',
    'file' => 'src/Controller/ViewTemplateLivePreviewController.php',
    'find' => '\'scriptOptions\' => $this->options(\\array_merge($header_js, $footer_js), TRUE) ?: new \\stdClass(),',
    'replace' => '\'scriptOptions\' => new \\stdClass(),',
    'tests' => [$kernel . 'ViewTemplateLivePreviewAssetsTest.php'],
  ],
  'preview-choice-not-remembered' => [
    'description' => 'The View chosen in Page data is not saved when the editor posts it.',
    'file' => 'src/EventSubscriber/ViewTemplatePreviewSubscriber.php',
    'find' => '$this->selection->set((string) $entity->id(), $fields[ViewTemplatePreviewForm::FIELD]);',
    'replace' => '',
    'tests' => [$kernel . 'ViewTemplateEntityFormSubscribersTest.php'],
  ],
  'route-requirement-left-unbalanced' => [
    'description' => 'A route requirement without parentheses gets an unbalanced pattern.',
    'file' => 'src/Routing/ViewTemplateRouteSubscriber.php',
    'find' => '($wrapped ? \\substr($requirement, 0, -1) : \'(\' . $requirement)',
    'replace' => '\\rtrim($requirement, \')\')',
    'tests' => [$kernel . 'ViewTemplateRouteSubscriberTest.php'],
  ],
];
