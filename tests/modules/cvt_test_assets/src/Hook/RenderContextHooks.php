<?php

declare(strict_types=1);

namespace Drupal\cvt_test_assets\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\State\StateInterface;
use Drupal\views\ViewExecutable;

/**
 * Attaches a library while a View renders, when the test asks for it.
 */
final class RenderContextHooks {

  public function __construct(
    private readonly RendererInterface $renderer,
    private readonly StateInterface $state,
  ) {}

  /**
   * Renders a build with a library, so it bubbles into the render context.
   */
  #[Hook('views_pre_render')]
  public function preRender(ViewExecutable $view): void {
    if ($this->state->get('cvt_test_assets.attach_in_context')) {
      $libraries = ['cvt_test_assets/from_render_context', 'cvt_test_assets/external'];
      $build = ['#markup' => '', '#attached' => ['library' => $libraries]];
      $this->renderer->render($build);
    }
  }

}
