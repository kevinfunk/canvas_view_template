# Canvas View Template

Build the layout of a Drupal Views display visually, in Canvas's editor.

## Table of contents

- Introduction
- Requirements
- Recommended modules
- Installation
- Configuration
- Uninstalling
- Troubleshooting
- Known limitations
- More documentation

## Introduction

Canvas View Template lets you build the layout of a Drupal Views
display — rows, exposed filters, pager — visually, using Canvas's
drag-and-drop editor, the same way you'd design any other page in
Canvas.

Without this module, a View's rows render as one opaque block: Canvas
has no way to reposition the exposed filter form or pager relative to
the rows, and no way to control what wraps each individual row. This
module adds:

- A new `View template` entity, edited in Canvas's own editor.
- Sixteen new Library components for use inside a view template:
  - The view's output, each placed where you want it: `View rows`,
    `View exposed filters`, `View pager`, `View header`, `View footer`,
    `View more link`, `View attachments`, `View feed icons`, `View title`
    and `View result summary` ("Displaying 1 - 10 of 54").
  - Containers shown only in some cases: `View condition` (when a condition
    is met) and `View no results` (when the view has no results).
  - Per-item components: `View repeater` (repeats its contents once per item,
    with its own number of items, offset and optional page condition, for example "only
    on page 1"), `View item` (a single item, meant to be repeated), `View
    field` (one field of the current item) and `View item link` (a container
    linking its contents to the current item's page).
- A `Canvas view template` option in the Views UI's Format list, to
  select which view template a display renders through.
- A `Page template` option alongside it, to override which Canvas page
  template wraps that specific display when it renders as a page.

How each component behaves, and how to combine them, is in
[Using the components](docs/using-components.md).

It works with Canvas 1.13.x on Drupal 11.4 or later 11.x (see Requirements).

## Requirements

This module requires the following modules:

- [Views](https://www.drupal.org/docs/8/core/modules/views) (Drupal core)
- [Canvas](https://www.drupal.org/project/canvas) 1.13.x, on Drupal 11.4 or later 11.x.
  The info file allows only `>=1.13, <1.14`, because this module uses Canvas
  internals that have no stability promise yet (see
  [Coupling to Canvas](docs/canvas-coupling.md)).
  The constraint matches releases only: a git checkout or `1.x-dev` of Canvas
  does not satisfy it, so to test against one, change the constraint in a
  local copy of `canvas_view_template.info.yml`.

`canvas_dev_mode` is not needed, and is not for production. The module's
components pass config validation without it (see
[Component config and Canvas's schema](docs/canvas-coupling.md#component-config-and-canvass-schema)).

## Recommended modules

- [View Pager Plugin](https://www.drupal.org/project/view_pager_plugin):
  when a view template uses "View repeater" with a page condition (e.g.
  featured items on page 1, everything else on later pages), the
  standard Views pager always fetches the same number of rows per page.
  View Pager Plugin's "Page Control" pager lets the first page fetch a
  different number of rows than every page after it, so nothing is ever
  dropped or duplicated at the page boundary.

## Installation

Install it with Composer, then enable it:

```bash
composer require drupal/canvas_view_template
drush en canvas_view_template
```

Enabling installs the module's Library components and the "View template"
library folder.

### Moving between environments (config sync)

Enable the module once, on the environment whose config you export, and let
every other environment get it through `drush config:import`, which enables the
module because it is listed in `core.extension`. Do not also run `drush en` on
each environment before importing: that creates the components and the library
folder there with their own UUIDs, and the import then fails on every one of
them with "different UUID" errors. A new site built from exported config uses
`drush site:install --existing-config`.

Do not put `canvas.component.canvas_view_template_*` or `canvas.folder.*` in
`config_ignore`: with those ignored, an environment can end up with two "View
template" folders or with components that differ from the code.

### Not an API for other modules

The module's classes are not extension points, and it has no hooks, events or
plugin types of its own for other modules to use. Customize with your own Canvas components, or
with a theme override of `views-view--canvas-view-template.html.twig`.

## Configuration

1. Enable the module.
2. Give the roles that build templates the **Administer view templates**
   permission. It is restricted, because a template changes the markup of
   every Views display that uses it. Without it the **View templates** tool
   does not appear in the editor. These roles also need access to the Canvas
   editor itself, which Canvas grants to people who can edit Canvas pages or
   hold one of its own administer permissions.
3. In the Canvas editor, open the **View templates** tool in the left
   rail (`/canvas/app/view_templates`) and choose **New view template**.
   Give it a label (the machine name is filled in from it) and you'll be taken
   straight into the editor.
4. In the editor, drag components in from the Library, where they are in the
   "View template" folder. Use `View rows` to show the items as the view
   formats them (at most one per template), or a `View repeater` with a
   `View item` inside to lay out each item yourself. Optionally add `View
   exposed filters` and `View pager`. Publish the template: the site renders
   the published version, and unpublished changes only show in the previews.
5. Edit the View you want to template, and under its display's
   **Format**, choose **Canvas view template**. Select the view
   template you built, and optionally a **Page template** override. Choosing
   a template is part of editing the View, so it needs Views' own permission,
   not the one above.

The components, conditions, previews and the View templates panel are described
in [Using the components](docs/using-components.md).

## Uninstalling

Drupal deletes any View that depends on a module being uninstalled, and a View
depends on the module providing its style. So uninstall is blocked while a
display uses the **Canvas view template** format, whether or not a template is
chosen, with a message listing those displays. Switch their **Format** to
another style first. It is also blocked while a page template, pattern or other
Canvas tree places one of this module's components, or a Canvas page does. Take
the components out of those first. Then uninstalling deletes the view templates
and this module's components, along with the empty "View template" library
folder.

A config import that removes the module is checked against the incoming
config: it goes through when the Views and trees that use the module are
removed in the same import, and is refused when the import keeps them.

## Troubleshooting

- **"Different UUID" errors on `drush config:import`.** The module was enabled
  on that environment before the import. See
  [Moving between environments](#moving-between-environments-config-sync).
- **The module will not uninstall.** A View display still uses the
  **Canvas view template** format. Switch its **Format** first (see
  [Uninstalling](#uninstalling)).
- **A template will not publish: "View repeater" inside another one.** Move the
  inner repeater beside the first, or use `View item` and `View field` inside
  the first.
- **`View field` shows nothing, or its field list is empty.** It needs a view
  whose Format uses the **Fields** row style. Choose a view under Page data,
  Preview with view, to pick the field from a list.
- **`View header`, `View footer`, `View more link` or `View attachments` show
  nothing.** The view has to have them turned on in its own settings.
- **I changed a template, but the site looks the same.** The site shows the
  published version. Publish the template in the Canvas editor; the preview
  shows the draft.
- **A template cannot be deleted.** Displays still use it. Choose another
  template in their Format settings first.
- **A display shows its normal Views markup, not the template.** Its template
  is disabled or missing (for example after a config import that removed it).
  The site log has a warning naming the view and template. Choose another
  template in the display's Format settings, or restore the missing one by
  importing its config again. Nothing stops a config import from removing a
  template a display still names.
- **The preview shows placeholders, not content.** The view chosen under Page
  data, Preview with view, cannot be shown: you may not have access to it, it
  may need a contextual filter, or it is disabled. Only page, block, embed and
  default displays can be previewed. Choose another display there.
- **The module will not install: Canvas version.** It supports only Canvas
  1.13.x. Install that with `composer require drupal/canvas:~1.13.0`.

## Known limitations

- **View templates don't appear in Canvas's own "Templates" sidebar
  panel**, alongside content templates and page templates. That panel
  is hardcoded in Canvas's own compiled UI bundle to exactly those two
  entity types, with no extension point for a third. View templates get
  their own **View templates** tool in the editor's left rail instead
  (a Canvas page extension, `canvas_view_template.canvas_extension.yml`),
  styled to match, which lists, creates, edits, duplicates and deletes them and opens
  Canvas's real, generic editor for the actual visual building. There is
  no separate Drupal admin listing.
- **It extends Canvas classes marked `@internal`**, and the component settings
  form is a copy of Canvas's. A Canvas release could change either without a
  deprecation cycle, which is why the info file allows only Canvas 1.13.x. See
  [Coupling to Canvas](docs/canvas-coupling.md).
- **No linking of Canvas components to an item's fields.** Use `View field`,
  `View item` or `View item link` instead. The reasoning is in
  [Not built](docs/not-built.md).

## More documentation

- [Using the components](docs/using-components.md): how each component
  behaves and how to combine them.
- [Coupling to Canvas](docs/canvas-coupling.md): the Canvas internals this
  module uses, and what to check after a Canvas update.
- [Changing a component](docs/changing-a-component.md): version hashes and
  update hooks.
- [Testing and CI](docs/testing.md): running the suites and the checks.
- [Not built](docs/not-built.md): features left out, and why.
