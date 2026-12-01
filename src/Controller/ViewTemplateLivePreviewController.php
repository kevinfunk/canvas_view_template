<?php

declare(strict_types=1);

namespace Drupal\canvas_view_template\Controller;

use Drupal\canvas\Render\ImportMapResponseAttachmentsProcessor;
use Drupal\canvas_view_template\Entity\ViewTemplate;
use Drupal\canvas_view_template\Preview\ViewTemplateLivePreview;
use Drupal\Component\Serialization\Json;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Asset\AttachedAssets;
use Drupal\Core\Asset\AssetResolverInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\HtmlResponse;
use Drupal\Core\Render\RendererInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-renders the live preview of a view template for the full-width preview.
 *
 * The query string is the exposed filter and pager input, plus the page's
 * `ajax_page_state` as Drupal's own AJAX sends it. The response is the HTML
 * plus the CSS, JS and settings of the libraries the page does not have yet.
 */
final class ViewTemplateLivePreviewController extends ControllerBase {

  public function __construct(
    private readonly ViewTemplateLivePreview $livePreview,
    private readonly RendererInterface $renderer,
    private readonly AssetResolverInterface $assetResolver,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(ViewTemplateLivePreview::class),
      $container->get('renderer'),
      $container->get('asset.resolver'),
      $container->get('file_url_generator'),
    );
  }

  /**
   * Returns the live preview's HTML, with the assets it needs.
   */
  public function render(ViewTemplate $view_template, Request $request): Response {
    // Decompressed by the AjaxPageState middleware. Removed from the query so
    // Views doesn't take it as exposed input or put it in pager links.
    $page_state = $request->attributes->get('ajax_page_state') ?? [];
    $request->query->remove('ajax_page_state');

    // Views renders fields while the View is built. Under the controller's own
    // render context their metadata (libraries included) would be discarded,
    // since a JsonResponse carries none.
    $context = new RenderContext();
    $built = $this->renderer->executeInRenderContext($context, fn() => $this->livePreview->build($view_template));
    $build = $built ?? ['#markup' => ''];
    if (!$context->isEmpty()) {
      BubbleableMetadata::createFromRenderArray($build)->merge($context->pop())->applyTo($build);
    }
    $html = (string) $this->renderer->renderInIsolation($build);

    $response = new JsonResponse($this->payload($build, $html, $built === NULL, (string) ($page_state['libraries'] ?? '')));
    $response->headers->set('Cache-Control', 'no-store, private');
    return $response;
  }

  /**
   * What the response carries for content that has been rendered.
   *
   * @param array<string, mixed> $build
   *   The render array, after rendering, so that it holds what its elements
   *   attached.
   * @param string $html
   *   The rendered content.
   * @param bool $unavailable
   *   Whether there was nothing to show: no View chosen, or one that this user
   *   cannot see.
   * @param string $loaded_libraries
   *   The libraries the page already has, comma separated, as `ajax_page_state`
   *   gives them.
   *
   * @return array<string, mixed>
   *   The HTML and what the browser needs to show it: the files and settings
   *   the page lacks, how to load them, and the import map.
   */
  public function payload(array $build, string $html, bool $unavailable, string $loaded_libraries = ''): array {
    $assets = AttachedAssets::createFromRenderArray($build);
    $assets->setAlreadyLoadedLibraries($loaded_libraries === '' ? [] : \explode(',', $loaded_libraries));
    $css = $this->assetResolver->getCssAssets($assets, FALSE);
    [$header_js, $footer_js] = $this->assetResolver->getJsAssets($assets, FALSE);
    // Read after getJsAssets(), which merges in the libraries' settings.
    $settings = $assets->getSettings();
    // The page's path is the editor preview's, not this route's.
    unset($settings['path']);
    if (isset($settings['ajaxPageState']['libraries'])) {
      $settings['ajaxPageState']['libraries'] = UrlHelper::compressQueryParameter($settings['ajaxPageState']['libraries']);
    }

    return [
      'html' => $html,
      // No View chosen, or it cannot be shown to this user.
      'unavailable' => $unavailable,
      'css' => $this->urls($css),
      'js' => $this->urls(\array_merge($header_js, $footer_js)),
      // What the browser needs to know to load a file as the page would: that
      // a script is a module, that a stylesheet is for print.
      'scriptOptions' => $this->options(\array_merge($header_js, $footer_js), TRUE) ?: new \stdClass(),
      'styleOptions' => $this->options($css, FALSE) ?: new \stdClass(),
      'importMap' => self::importMapFrom($build['#attached'] ?? []) ?: new \stdClass(),
      'settings' => $settings ?: new \stdClass(),
    ];
  }

  /**
   * The import map the rendered content asks for.
   *
   * Canvas's code components (islands) attach their scoped imports to the
   * render array, and Canvas prints them as one `importmap` script in the page
   * head. The preview page's own map covers only what the template's editor
   * view placed, so the components that rows bring in need theirs sent along.
   *
   * @param array<string, mixed> $attachments
   *   The render array's `#attached`.
   *
   * @return array<string, array<string, mixed>>
   *   Canvas's `imports` and `scopes`, or an empty array.
   */
  public static function importMapFrom(array $attachments): array {
    $tag = ImportMapResponseAttachmentsProcessor::buildHtmlTagForAttachedImportMaps((new HtmlResponse())->setAttachments($attachments));
    $map = $tag === NULL ? [] : Json::decode((string) $tag['#value']);
    return \is_array($map) ? $map : [];
  }

  /**
   * Turns resolved assets into the URLs to load them from.
   *
   * @param array<int|string, array<string, mixed>> $assets
   *   Assets as the asset resolver returns them.
   *
   * @return list<string>
   *   URLs, in order.
   */
  private function urls(array $assets): array {
    $urls = [];
    foreach ($assets as $asset) {
      $url = $this->url($asset);
      if ($url !== NULL) {
        $urls[] = $url;
      }
    }
    return $urls;
  }

  /**
   * The URL of one resolved asset, or NULL when it has none.
   *
   * @param array<string, mixed> $asset
   *   An asset as the asset resolver returns it.
   */
  private function url(array $asset): ?string {
    if (!isset($asset['data']) || !\is_string($asset['data'])) {
      return NULL;
    }
    return ($asset['type'] ?? 'file') === 'external' ? $asset['data'] : $this->fileUrlGenerator->generateString($asset['data']);
  }

  /**
   * The loading options of the assets that have any, by URL.
   *
   * @param array<int|string, array<string, mixed>> $assets
   *   Assets as the asset resolver returns them.
   * @param bool $script
   *   TRUE for scripts, FALSE for stylesheets.
   *
   * @return array<string, array<string, string|true>>
   *   Options by URL; assets with none are left out.
   */
  private function options(array $assets, bool $script): array {
    $options = [];
    foreach ($assets as $asset) {
      $url = $this->url($asset);
      $found = $url === NULL ? [] : self::optionsOf($asset, $script);
      if ($found !== []) {
        $options[$url] = $found;
      }
    }
    return $options;
  }

  /**
   * The options that change how a browser loads one asset.
   *
   * @param array<string, mixed> $asset
   *   An asset as the asset resolver returns it.
   * @param bool $script
   *   TRUE for a script, FALSE for a stylesheet.
   *
   * @return array<string, string|true>
   *   For a script, the attributes `type`, `defer`, `async`, `nomodule` and
   *   `crossorigin`; for a stylesheet, `media` unless it is for all media.
   */
  public static function optionsOf(array $asset, bool $script): array {
    if (!$script) {
      $media = $asset['media'] ?? 'all';
      return \is_string($media) && $media !== '' && $media !== 'all' ? ['media' => $media] : [];
    }
    $attributes = \is_array($asset['attributes'] ?? NULL) ? $asset['attributes'] : [];
    $found = \array_intersect_key($attributes, \array_flip(['type', 'defer', 'async', 'nomodule', 'crossorigin']));
    return \array_filter($found, static fn (mixed $value): bool => \is_string($value) || $value === TRUE);
  }

}
