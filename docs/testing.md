# Testing and CI

Run every command from the project root. The PHP commands go through
`ddev exec`; the Node tests run on the host. The paths assume the module is in
`web/modules/custom/canvas_view_template`; for a Composer-installed copy use
`web/modules/contrib/canvas_view_template`.

Kernel tests (fast, no browser):

```bash
ddev exec vendor/bin/phpunit -c web/core/phpunit.xml.dist web/modules/custom/canvas_view_template/tests/src/Kernel
```

The unit tests are in `tests/src/Unit`; they do not need a browser. One of them,
`CanvasCopiesTest::testRowMenuCssCopyIsCurrent`, is skipped, not failed, where
Canvas's UI is not built (`ui/dist`), so it checks nothing there:

```bash
ddev exec vendor/bin/phpunit -c web/core/phpunit.xml.dist web/modules/custom/canvas_view_template/tests/src/Unit
```

Browser tests drive the Canvas editor in a real browser: the view select in
Page data, the full-width preview and its pager, the nested repeater
warning, and the View templates panel (usage line, Duplicate, the delete lock,
keyboard focus and menu placement). They need a WebDriver browser. With DDEV's selenium-standalone-chrome
add-on the environment is already set up:

```bash
ddev exec "vendor/bin/phpunit -c web/core/phpunit.xml.dist web/modules/custom/canvas_view_template/tests/src/FunctionalJavascript"
```

The scripts in `js/` and the panel in `extension/` also have dependency-free
Node tests against a small DOM stub. They need only Node 24 and run on the host:

```bash
node web/modules/custom/canvas_view_template/tests/js/live-preview.test.js
node web/modules/custom/canvas_view_template/tests/js/style-options.test.js
node web/modules/custom/canvas_view_template/tests/js/panel.test.mjs
node web/modules/custom/canvas_view_template/tests/js/panel-smoke.test.mjs
node web/modules/custom/canvas_view_template/tests/js/dialog.test.mjs
```

## Development checks

The drupal.org pipeline (`.gitlab-ci.yml`) runs PHPCS, PHPStan, cspell and the
PHPUnit tests. The same checks run locally:

```bash
# Coding standards (Drupal and DrupalPractice, see phpcs.xml.dist)
ddev exec vendor/bin/phpcs --standard=web/modules/custom/canvas_view_template/phpcs.xml.dist web/modules/custom/canvas_view_template

# Static analysis: level 6, with the findings that exist today in
# phpstan-baseline.neon so that only new ones fail
ddev exec vendor/bin/phpstan analyze -c web/modules/custom/canvas_view_template/phpstan.neon --memory-limit=1G
```

What `phpstan-baseline.neon` holds: 39 entries, 21 in `src/` and 18 in tests.
In `src/`:
- Views types that differ from runtime: `ViewExecutable::$total_rows`, `$filter`,
  `$pager` and `$display_handler`, and `ResultRow::$_entity`, are declared
  non-nullable but can be unset.
- Missing array shapes: `buildOptionsForm()`, `submitOptionsForm()` and
  `summaryTitle()` in the style plugin have no declared types, and
  `getDefaultExplicitInput()` of the Condition, Feed icons, Field, Item link,
  Summary and Title sources returns a shape wider than Canvas's interface.
- `DependencySerializationTrait` does not support private or read-only
  properties, so the access handler's are flagged.
- Two `\Drupal` calls in `ViewTemplateField` that cannot be injected.
- `ViewTemplateRenderer` and `ViewTemplateUninstallValidator` each have one
  parameter or return type that PHPStan cannot narrow.

In the tests the entries are mostly narrow types in Canvas and core APIs, such
as `AccessResultInterface::getReason()` (it exists only on the forbidden
result) and Canvas's client-model array shape. A new finding fails the check,
and fixing one means deleting its entry.

The pipeline also runs cspell and eslint, which the DDEV project does not
have. The spell check reads `.cspell-project-words.txt` (one word per line);
`.eslintrc.json` tells the eslint job which files are ES modules.

## Drupal 12

The module declares Drupal `^11.4` only. Canvas 1.13 itself requires `^11.3`, so
Canvas 1.13 and Drupal 12 cannot be installed together, and a wider constraint
here could not be tested. Widen `core_version_requirement` and `composer.json`
once a Canvas release supports Drupal 12, then run the suites on Drupal 12.

The kernel suite has been run on Drupal 12.0.0-beta2 in a separate copy of the
site, with Canvas 1.13's core constraint overridden and two patches to Canvas:
its test base class and its install hooks, which Drupal 12 does not accept.
All of them passed. Two things in the output are Canvas's, not this module's: its install
hooks, and a PHP warning where Canvas unsets `$typedData` on its entities.
Browser tests were not run. A failure on Drupal 12 may be Canvas's, so check
which side it is on first.

Meanwhile the code is kept free of Drupal 12 deprecations. Check with
[Upgrade Status](https://www.drupal.org/project/upgrade_status):

```bash
ddev drush upgrade-status:analyze canvas_view_template
```

Expected warnings today: the two `^11.4` constraints, and the two
`DependencySerializationTrait` notes on the access handler (also in the PHPStan
baseline). A kernel run also shows deprecations from Canvas itself
(`canvas_requirements` without `#[LegacyRequirementsHook]`); those are not this
module's. Every concrete kernel test class needs
`#[RunTestsInSeparateProcesses]`, which PHPUnit does not inherit from a base
class.

## Mutation checks

Passing tests show that code works, not that the tests would notice if it
stopped working. `tests/mutation/run.php` checks that: it breaks the module one
way at a time, runs the tests named for that change, and expects a failure.

```bash
ddev exec php web/modules/custom/canvas_view_template/tests/mutation/run.php
ddev exec php web/modules/custom/canvas_view_template/tests/mutation/run.php --only=rowset-ignores-limit
```

`tests/mutation/mutants.php` lists 49 changes, each with what it breaks and
the test files that must fail. Examples: a repeater ignoring its limit, a
delete lock that never forbids, a duplicate route without its CSRF token, and
Canvas's schema not being told about this module's sources.

- This is a hand-picked list of behaviours that matter, not every change a
  tool such as Infection could make. It does not give a coverage percentage.
- The runner first runs each test file unchanged and stops if one fails.
- It stops if a change no longer matches its file, so a refactor cannot leave a
  change silently unapplied. Update `mutants.php` then.
- A change that no test fails on "survived": a test is missing. One whose tests
  crash without a result is "inconclusive". Either makes the script exit 1.
- It takes a long time, and edits module files while it runs (it puts them
  back, also when interrupted). Do not run it next to other test runs, and
  check `git status` afterwards. It is not part of the pipeline.

To add a change, add an entry to `mutants.php` and run it with `--only=`. A new
check on behaviour that matters should come with one.

## Continuous integration

`.gitlab-ci.yml` uses the drupal.org GitLab templates (phpcs, phpstan, PHPUnit
with the kernel and browser tests, and the lint jobs) on the current and next
minor core. It adds two jobs: `node tests`, which runs the five Node tests on
Node 24 and fails the pipeline, and `phpunit slow`, described below. `.eslintrc.json` tells the templates' eslint job
that `extension/*.js` are ES modules and `tests/js` runs in Node; without it
core's config reads them as scripts and reports a parse error on `import`.
`CanvasCopiesTest` compares against the Canvas that `composer` installs there.
Its CSS check is skipped where Canvas's UI is not built.

The timing and memory tests (`ViewTemplateRenderCostTest`,
`ViewTemplateScaleTest`, group `canvas_view_template_slow`) depend on how busy
the runner is. The blocking PHPUnit jobs skip them with `_PHPUNIT_EXTRA`, and
the `phpunit slow` job runs them on current core with `allow_failure`. Locally
they run with the rest of the suite. This setup has not yet run on GitLab; check
that the job name in `extends:` matches the template's.
