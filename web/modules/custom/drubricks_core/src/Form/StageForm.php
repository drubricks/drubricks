<?php

declare(strict_types=1);

namespace Drupal\drubricks_core\Form;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Htmx\HtmxRequestInfoTrait;
use Drupal\Core\Url;
use Drupal\drubricks_core\Htmx\HtmxResponses;
use Drupal\drubricks_core\Htmx\Swap;
use Drupal\drubricks_core\Screen\ScreenHandler;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Moves a record to another stage of its board (the stage path).
 *
 * One submit button per stage. The lane field is validated with the record
 * (field access, entity constraints) like a board move: a refused move keeps
 * the stage and shows why. Submitted with HTMX, a saved move reloads the page
 * it was made on; without JS the form redirects to the record.
 */
final class StageForm extends FormBase {

  use HtmxRequestInfoTrait;

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'drubricks_stage_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?ContentEntityInterface $entity = NULL): array {
    $handler = $this->handler($entity);
    $board = $handler->board() ?? throw new NotFoundHttpException();
    if (!$entity->get($board['field'])->access('edit')) {
      throw new AccessDeniedHttpException();
    }
    $form_state->set('entity', $entity);
    $form_state->set('field', $board['field']);

    $form['#theme'] = 'drubricks_stage_form';
    $form['#steps'] = $handler->steps($entity);
    $form['#label'] = (string) $entity->get($board['field'])->getFieldDefinition()->getLabel();
    $form['stages'] = [];
    foreach ($form['#steps'] as $step) {
      if ($step['state'] === 'current') {
        continue;
      }
      $form['stages'][$step['value']] = [
        '#type' => 'submit',
        '#name' => 'stage_' . $step['value'],
        '#value' => $step['label'],
        '#stage' => $step['value'],
        '#attributes' => ['aria-label' => $this->t('Move to @stage', ['@stage' => $step['label']])],
      ];
    }
    Swap::form($form, 'drubricks-stage-' . $entity->getEntityTypeId() . '-' . $entity->id(), Url::fromRoute('drubricks_core.stage', [
      'entity_type_id' => $entity->getEntityTypeId(),
      'entity' => $entity->id(),
    ]));
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $entity = clone $form_state->get('entity');
    $entity->set($form_state->get('field'), $form_state->getTriggeringElement()['#stage']);
    $form_state->set('moved', $entity);
    $violations = $entity->validate();
    $violations->filterByFieldAccess();
    foreach ($violations as $violation) {
      $form_state->setErrorByName('stages', $violation->getMessage());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $entity = $form_state->get('moved');
    $entity->save();
    $message = $this->t('Moved %label to %stage.', [
      '%label' => $entity->label(),
      '%stage' => $form_state->getTriggeringElement()['#value'],
    ]);
    $page = HtmxResponses::currentPage($this->getRequest());
    if ($this->isHtmxRequest() && $page !== NULL) {
      $form_state->setResponse(HtmxResponses::navigate(Url::fromUserInput($page), [
        'drubricks:saved' => ['message' => strip_tags((string) $message)],
      ]));
      return;
    }
    $this->messenger()->addStatus($message);
    $form_state->setRedirectUrl($entity->toUrl());
  }

  /**
   * The screen handler of the record's entity type.
   */
  private function handler(ContentEntityInterface $entity): ScreenHandler {
    return $this->entityTypeManager->getHandler($entity->getEntityTypeId(), 'drubricks_screen');
  }

}
