<?php

declare(strict_types=1);

namespace Drupal\Tests\canvas_view_template\Kernel;

use Drupal\canvas\Render\PreviewEnvelope;
use Drupal\canvas_view_template\Entity\ViewTemplate;
use Drupal\canvas_view_template\EventSubscriber\ViewTemplateEntityFormControllerSubscriber;
use Drupal\canvas_view_template\EventSubscriber\ViewTemplateEntityFormFieldsSubscriber;
use Drupal\canvas_view_template\EventSubscriber\ViewTemplatePreviewSubscriber;
use Drupal\canvas_view_template\Form\ViewTemplatePreviewForm;
use Drupal\canvas_view_template\Preview\ViewTemplatePreviewSelection;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormState;
use Drupal\Tests\user\Traits\UserCreationTrait;
use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests the two subscribers that make Canvas's "Page data" form work here.
 *
 * Canvas's route for the form takes a fieldable entity, and its layout
 * response only fills in the form's fields for pages and content, so a view
 * template would otherwise get an error and a spinner that never ends.
 */
#[CoversClass(ViewTemplateEntityFormControllerSubscriber::class)]
#[CoversClass(ViewTemplateEntityFormFieldsSubscriber::class)]
#[CoversClass(ViewTemplatePreviewSubscriber::class)]
#[Group('canvas_view_template')]
#[RunTestsInSeparateProcesses]
final class ViewTemplateEntityFormSubscribersTest extends ViewTemplateKernelTestBase {

  use UserCreationTrait;

  /**
   * Runs the controller subscriber for a request.
   *
   * @param array<string, mixed> $attributes
   *   The request attributes.
   *
   * @return callable
   *   The controller after the subscriber has run.
   */
  private function controllerFor(array $attributes): callable {
    $original = static fn (): array => ['#markup' => 'original'];
    $event = new ControllerEvent(
      $this->container->get('http_kernel'),
      $original,
      new Request(attributes: $attributes),
      HttpKernelInterface::MAIN_REQUEST,
    );
    (new ViewTemplateEntityFormControllerSubscriber($this->container->get('form_builder')))->onController($event);
    $controller = $event->getController();
    self::assertIsCallable($controller);
    return $controller;
  }

  /**
   * Other routes keep their controller.
   */
  public function testOtherRoutesAreLeftAlone(): void {
    $entity = ViewTemplate::create(['id' => 'a', 'label' => 'A']);
    $controller = $this->controllerFor(['_route' => 'canvas.api.layout.get', 'entity' => $entity]);
    self::assertSame(['#markup' => 'original'], $controller());
  }

  /**
   * A fieldable entity keeps Canvas's own controller.
   */
  public function testFieldableEntityKeepsCanvasController(): void {
    $entity = $this->createStub(FieldableEntityInterface::class);
    $controller = $this->controllerFor(['_route' => 'canvas.api.form.content_entity', 'entity' => $entity]);
    self::assertSame(['#markup' => 'original'], $controller());
  }

  /**
   * A view template gets its own form, not Canvas's.
   */
  public function testViewTemplateGetsThePreviewForm(): void {
    $entity = ViewTemplate::create(['id' => 'a', 'label' => 'A']);
    $controller = $this->controllerFor(['_route' => 'canvas.api.form.content_entity', 'entity' => $entity]);
    $build = $controller();
    self::assertIsArray($build);
    self::assertNotSame(['#markup' => 'original'], $build);
    $form_state = new FormState();
    $expected_id = $this->container->get('form_builder')->getFormId(ViewTemplatePreviewForm::class, $form_state);
    self::assertSame($expected_id, $build['#form_id'], 'The form is the preview form.');
  }

  /**
   * Runs the preview subscriber's controller hook for a request.
   *
   * @param string $method
   *   The HTTP method.
   * @param array<string, mixed>|string $body
   *   The request body, as an array to send as JSON or a raw string.
   * @param mixed $entity
   *   The request's entity attribute.
   */
  private function postTo(string $method, array|string $body, mixed $entity): void {
    $content = \is_string($body) ? $body : (string) \json_encode($body);
    $request = new Request([], [], ['entity' => $entity], [], [], ['REQUEST_METHOD' => $method], $content);
    $event = new ControllerEvent(
      $this->container->get('http_kernel'),
      static fn (): array => [],
      $request,
      HttpKernelInterface::MAIN_REQUEST,
    );
    $this->container->get('canvas_view_template.preview_subscriber')->onController($event);
  }

  /**
   * The View chosen in Page data is remembered when the editor posts it.
   *
   * Only a POST for a view template that names the field counts.
   */
  public function testPreviewChoiceRidesOnThePost(): void {
    // Listing the displays that use a template builds their edit URLs.
    $this->installEntitySchema('path_alias');
    $this->setUpCurrentUser(['uid' => 2], ['access content']);
    View::create([
      'id' => 'post_view',
      'label' => 'Post view',
      'base_table' => 'node_field_data',
      'display' => [
        'default' => [
          'display_plugin' => 'default',
          'id' => 'default',
          'display_title' => 'Default',
          'display_options' => [],
        ],
        'page_1' => [
          'display_plugin' => 'page',
          'id' => 'page_1',
          'display_title' => 'Page',
          'display_options' => ['path' => 'post-view'],
        ],
      ],
    ])->save();
    $template = ViewTemplate::create(['id' => 'chooser', 'label' => 'Chooser']);
    $template->save();
    $selection = $this->container->get(ViewTemplatePreviewSelection::class);
    $field = ViewTemplatePreviewForm::FIELD;
    self::assertNull($selection->get('chooser'));

    $this->postTo('GET', ['entity_form_fields' => [$field => 'post_view/page_1']], $template);
    self::assertNull($selection->get('chooser'), 'Only a POST carries the choice.');
    $this->postTo('POST', ['entity_form_fields' => [$field => 'post_view/page_1']], $this->createStub(EntityInterface::class));
    self::assertNull($selection->get('chooser'), 'Only for a view template.');
    $this->postTo('POST', ['entity_form_fields' => ['label' => 'No choice here']], $template);
    $this->postTo('POST', 'not json', $template);
    self::assertNull($selection->get('chooser'), 'A body without the field changes nothing.');

    $this->postTo('POST', ['entity_form_fields' => [$field => 'post_view/page_1']], $template);
    self::assertSame(['view' => 'post_view', 'display' => 'page_1'], $selection->get('chooser'));
  }

  /**
   * Any other entity that is not fieldable gets an empty, renderable form.
   */
  public function testOtherEntityGetsAnEmptyMarkup(): void {
    $entity = $this->createStub(EntityInterface::class);
    $controller = $this->controllerFor(['_route' => 'canvas.api.form.content_entity', 'entity' => $entity]);
    self::assertSame(['#markup' => ''], $controller());
  }

  /**
   * Runs the fields subscriber on a controller result.
   *
   * @param mixed $result
   *   The controller result.
   * @param mixed $entity
   *   The request's entity attribute.
   *
   * @return mixed
   *   The controller result after the subscriber has run.
   */
  private function resultFor(mixed $result, mixed $entity): mixed {
    $event = new ViewEvent(
      $this->container->get('http_kernel'),
      new Request(attributes: ['entity' => $entity]),
      HttpKernelInterface::MAIN_REQUEST,
      $result,
    );
    (new ViewTemplateEntityFormFieldsSubscriber())->onView($event);
    return $event->getControllerResult();
  }

  /**
   * A view template's layout response gets the fields Page data needs.
   */
  public function testViewTemplateGetsFormFields(): void {
    $entity = ViewTemplate::create(['id' => 'a', 'label' => 'A', 'description' => 'About A', 'status' => FALSE]);
    $envelope = new PreviewEnvelope(['#markup' => 'x'], ['other' => 1], 201);

    $result = $this->resultFor($envelope, $entity);

    self::assertInstanceOf(PreviewEnvelope::class, $result);
    self::assertSame(['#markup' => 'x'], $result->previewRenderArray);
    self::assertSame(201, $result->statusCode);
    self::assertSame([
      'other' => 1,
      'isPublished' => FALSE,
      'entity_form_fields' => ['id' => 'a', 'label' => 'A', 'description' => 'About A'],
    ], $result->additionalData);
  }

  /**
   * Fields Canvas already filled in, other entities and other results stay.
   */
  public function testNothingElseIsTouched(): void {
    $entity = ViewTemplate::create(['id' => 'a', 'label' => 'A']);
    $filled = new PreviewEnvelope(['#markup' => 'x'], ['entity_form_fields' => ['id' => 'canvas']]);
    self::assertSame($filled, $this->resultFor($filled, $entity));

    $plain = new PreviewEnvelope(['#markup' => 'x']);
    self::assertSame($plain, $this->resultFor($plain, $this->createStub(EntityInterface::class)));
    self::assertSame($plain, $this->resultFor($plain, NULL));

    $notEnvelope = ['#markup' => 'not an envelope'];
    self::assertSame($notEnvelope, $this->resultFor($notEnvelope, $entity));
  }

}
